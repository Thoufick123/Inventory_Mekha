<?php
// app/controllers/AdminController.php - Super Admin Features

namespace App\Controllers;

use App\Core\Controller;
use App\Core\DB;
use App\Core\Auth;
use App\Core\ModuleGuard;
use App\Core\ModuleRegistry;
use App\Models\Concern;
use App\Models\Asset;
use App\Services\AuditLog;
use Exception;

class AdminController extends Controller {
    private static bool $schemaEnsured = false;
    private static bool $assetCategorySchemaEnsured = false;

    private function syncMasterModules(): array
    {
        foreach (ModuleRegistry::masterModules() as $module) {
            DB::query(
                "INSERT INTO modules (code, name, icon, sort_order, group_name, is_super_admin_only)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    name = VALUES(name),
                    icon = VALUES(icon),
                    sort_order = VALUES(sort_order),
                    group_name = VALUES(group_name),
                    is_super_admin_only = VALUES(is_super_admin_only)",
                [
                    $module['code'],
                    $module['name'],
                    $module['icon'],
                    $module['sort_order'],
                    $module['group_name'],
                    $module['is_super_admin_only'],
                ]
            );
        }

        $obsoleteCodes = ['label_generation', 'batch', 'dispatch', 'suppliers', 'purchase_damage', 'staff_create', 'staff_roles', 'admin_reports'];
        foreach ($obsoleteCodes as $obsCode) {
            $obsMod = DB::fetch("SELECT id FROM modules WHERE code = ?", [$obsCode]);
            if ($obsMod) {
                $obsId = (int)$obsMod['id'];
                DB::query("DELETE FROM user_permissions WHERE module_id = ?", [$obsId]);
                DB::query("DELETE FROM role_permissions WHERE module_id = ?", [$obsId]);
                DB::query("DELETE FROM concern_modules WHERE module_id = ?", [$obsId]);
                DB::query("DELETE FROM modules WHERE id = ?", [$obsId]);
            }
        }

        // Auto-provision any newly synced concern modules for existing active concerns
        $concerns = DB::fetchAll("SELECT id FROM concerns WHERE status = 'active' OR status IS NULL OR status = ''");
        $allMods = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0 AND code != 'dispatch'");
        foreach ($concerns as $cn) {
            $existingCount = (int)DB::fetchValue("SELECT COUNT(*) FROM concern_modules WHERE concern_id = ?", [$cn['id']]);
            $defaultEnabled = $existingCount > 0 ? 0 : 1;
            foreach ($allMods as $m) {
                $has = DB::fetchValue("SELECT id FROM concern_modules WHERE concern_id = ? AND module_id = ?", [$cn['id'], $m['id']]);
                if (!$has) {
                    DB::query("INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, ?)", [$cn['id'], $m['id'], $defaultEnabled]);
                }
            }
        }

        return DB::fetchAll(
            "SELECT * FROM modules
             WHERE is_super_admin_only = 0
             ORDER BY sort_order ASC"
        );
    }

    protected function ensureSchema(): void {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('admin_controller_schema')) {
            self::$schemaEnsured = true;
            return;
        }

        try {
            // 1. Ensure user_concerns table
            DB::query("CREATE TABLE IF NOT EXISTS `user_concerns` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `concern_id` INT NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_user_concern` (`user_id`, `concern_id`),
                INDEX `idx_uc_user` (`user_id`),
                INDEX `idx_uc_concern` (`concern_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // 2. Ensure user_permissions table
            DB::query("CREATE TABLE IF NOT EXISTS `user_permissions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `module_id` INT NOT NULL,
                `can_view` TINYINT(1) NOT NULL DEFAULT 1,
                `can_add` TINYINT(1) NOT NULL DEFAULT 0,
                `can_edit` TINYINT(1) NOT NULL DEFAULT 0,
                `can_delete` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_user_module` (`user_id`, `module_id`),
                INDEX `idx_up_user` (`user_id`),
                INDEX `idx_up_module` (`module_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // 3. Ensure staff table and columns
            DB::query("CREATE TABLE IF NOT EXISTS `staff` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `concern_id` INT NOT NULL,
                `staff_code` VARCHAR(50) NOT NULL,
                `name` VARCHAR(100) NOT NULL,
                `phone` VARCHAR(30) NULL,
                `email` VARCHAR(120) NULL,
                `designation` VARCHAR(100) NULL,
                `department` VARCHAR(100) NULL,
                `salary_type` ENUM('monthly','daily','piece_rate','hourly') NOT NULL DEFAULT 'monthly',
                `base_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `address` TEXT NULL,
                `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
                `joining_date` DATE NULL,
                `created_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_staff_concern` (`concern_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $staffCols = array_column(DB::fetchAll('DESCRIBE `staff`'), 'Field');
            if (!in_array('user_id', $staffCols, true)) {
                DB::query('ALTER TABLE `staff` ADD COLUMN `user_id` INT NULL AFTER `concern_id`');
                DB::query('ALTER TABLE `staff` ADD INDEX `idx_staff_user` (`user_id`)');
            }
            if (!in_array('password_hash', $staffCols, true)) {
                DB::query('ALTER TABLE `staff` ADD COLUMN `password_hash` VARCHAR(255) NULL AFTER `email`');
            }

            // Remove dispatch module if present in DB
            $dispatchMod = DB::fetch("SELECT id FROM modules WHERE code = 'dispatch'");
            if ($dispatchMod) {
                $did = (int)$dispatchMod['id'];
                DB::query("DELETE FROM user_permissions WHERE module_id = ?", [$did]);
                DB::query("DELETE FROM role_permissions WHERE module_id = ?", [$did]);
                DB::query("DELETE FROM concern_modules WHERE module_id = ?", [$did]);
                DB::query("DELETE FROM modules WHERE id = ?", [$did]);
            }

            // Ensure concern_dashboard is always enabled for all concerns and roles
            $dashMod = DB::fetch("SELECT id FROM modules WHERE code = 'concern_dashboard'");
            if ($dashMod) {
                $dashModId = (int)$dashMod['id'];
                DB::query("INSERT INTO concern_modules (concern_id, module_id, enabled)
                           SELECT id, ?, 1 FROM concerns
                           ON DUPLICATE KEY UPDATE enabled = 1", [$dashModId]);
                DB::query("INSERT IGNORE INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete)
                           SELECT id, ?, 1, 1, 1, 1 FROM roles", [$dashModId]);
            }

            // Ensure Super Admin modules are strictly super admin only and removed from concern modules
            DB::query("UPDATE modules SET is_super_admin_only = 1, group_name = 'Super Admin' WHERE code IN ('admin_dashboard', 'admin_concerns')");
            DB::query("DELETE cm FROM concern_modules cm JOIN modules m ON cm.module_id = m.id WHERE m.is_super_admin_only = 1");
            DB::query("DELETE rp FROM role_permissions rp JOIN modules m ON rp.module_id = m.id WHERE m.is_super_admin_only = 1 AND rp.role_id > 1");
            DB::query("DELETE up FROM user_permissions up JOIN modules m ON up.module_id = m.id WHERE m.is_super_admin_only = 1");

            // Purge obsolete modules
            $obsoleteCodes = ['label_generation', 'batch', 'dispatch', 'suppliers', 'purchase_damage', 'staff_create', 'staff_roles'];
            foreach ($obsoleteCodes as $obsCode) {
                $obsMod = DB::fetch("SELECT id FROM modules WHERE code = ?", [$obsCode]);
                if ($obsMod) {
                    $obsId = (int)$obsMod['id'];
                    DB::query("DELETE FROM user_permissions WHERE module_id = ?", [$obsId]);
                    DB::query("DELETE FROM role_permissions WHERE module_id = ?", [$obsId]);
                    DB::query("DELETE FROM concern_modules WHERE module_id = ?", [$obsId]);
                    DB::query("DELETE FROM modules WHERE id = ?", [$obsId]);
                }
            }

            self::$schemaEnsured = true;
            \App\Core\SchemaGuard::markReady('admin_controller_schema');
        } catch (\Throwable $e) {
            error_log('AdminController ensureSchema error: ' . $e->getMessage());
        }
    }

    public function switchConcern(): void {
        $concernId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        Auth::switchConcern($concernId > 0 ? $concernId : null);
        
        $this->flash('success', $concernId > 0 ? 'Switched active workspace view to concern.' : 'Switched to Consolidated View (All Concerns).');
        
        $referer = $_SERVER['HTTP_REFERER'] ?? self::url('/admin/dashboard');
        $refererParts = parse_url($referer);
        $refererPath = is_array($refererParts) ? (string)($refererParts['path'] ?? '') : '';
        if (preg_match('~(?:^|/)m/concern_damage(?:/|$)~', $refererPath)) {
            $refererQuery = [];
            parse_str((string)($refererParts['query'] ?? ''), $refererQuery);
            unset($refererQuery['concern_id']);

            $referer = $refererPath;
            if ($refererQuery) {
                $referer .= '?' . http_build_query($refererQuery);
            }
            if (!empty($refererParts['fragment'])) {
                $referer .= '#' . $refererParts['fragment'];
            }
        }
        header('Location: ' . $referer);
        exit;
    }

    public function dashboard(): void {
        ModuleGuard::enforce('admin_dashboard', 'view');
        // Scheduled backups are executed via OS scheduler (cron/daily_db_backup.ps1 or cron/backup.php),
        // not synchronously inside Super Admin dashboard HTTP requests.
        $concernsCount = DB::fetchValue("SELECT COUNT(*) FROM concerns WHERE status = 'active'");
        $usersCount = DB::fetchValue("SELECT COUNT(*) FROM users WHERE status = 'active'");
        $assetScopeSql = '';
        $assetScopeParams = [];
        if (!Auth::isSuperAdmin()) {
            $assetConcernId = Auth::concernId();
            if ($assetConcernId) {
                $assetScopeSql = ' AND concern_id = ?';
                $assetScopeParams[] = $assetConcernId;
            } else {
                $assetScopeSql = ' AND 1 = 0';
            }
        }
        $assetsCount = DB::fetchValue(
            "SELECT COUNT(*) FROM assets WHERE status = 'active'{$assetScopeSql}",
            $assetScopeParams
        );
        $assetsValuation = DB::fetchValue(
            "SELECT COALESCE(SUM(current_value), 0) FROM assets WHERE 1 = 1{$assetScopeSql}",
            $assetScopeParams
        );
        
        $concerns = DB::fetchAll(
            "SELECT c.id, c.code, c.name, c.gstin, c.status,
                    COALESCE(cm_agg.active_modules_count, 0) AS active_modules_count,
                    COALESCE(u_agg.users_count, 0) AS users_count
             FROM concerns c
             LEFT JOIN (
                 SELECT cm.concern_id, COUNT(*) AS active_modules_count
                 FROM concern_modules cm
                 JOIN modules m ON cm.module_id = m.id
                 WHERE cm.enabled = 1
                   AND m.code != 'concern_dashboard'
                   AND m.is_super_admin_only = 0
                   AND m.code != 'cash'
                 GROUP BY cm.concern_id
             ) cm_agg ON cm_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT u.concern_id, COUNT(*) AS users_count
                 FROM users u
                 WHERE u.concern_id IS NOT NULL
                 GROUP BY u.concern_id
             ) u_agg ON u_agg.concern_id = c.id
             ORDER BY c.id DESC"
        );

        $concernChartData = DB::fetchAll(
            "SELECT c.id, c.code, c.name,
                    COALESCE(v_agg.total_variants, 0) AS total_variants,
                    COALESCE(s_agg.total_stock_qty, 0) AS total_stock_qty,
                    COALESCE(s_agg.stock_valuation, 0) AS stock_valuation,
                    COALESCE(si_agg.total_sales, 0) AS total_sales,
                    COALESCE(pb_agg.total_purchases, 0) AS total_purchases
             FROM concerns c
             LEFT JOIN (
                 SELECT concern_id, COUNT(*) AS total_variants
                 FROM variants
                 GROUP BY concern_id
             ) v_agg ON v_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT s.concern_id,
                        COALESCE(SUM(s.qty), 0) AS total_stock_qty,
                        COALESCE(SUM(s.qty * v.price), 0) AS stock_valuation
                 FROM stocks s
                 JOIN variants v ON s.variant_id = v.id
                 GROUP BY s.concern_id
             ) s_agg ON s_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT concern_id, COALESCE(SUM(net_amount), 0) AS total_sales
                 FROM sales_invoices
                 WHERE voided_at IS NULL
                 GROUP BY concern_id
             ) si_agg ON si_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT concern_id, COALESCE(SUM(net_amount), 0) AS total_purchases
                 FROM purchase_bills
                 GROUP BY concern_id
             ) pb_agg ON pb_agg.concern_id = c.id
             WHERE c.status = 'active'
             ORDER BY c.id ASC"
        );

        $recentAudits = DB::fetchAll(
            "SELECT a.id, a.concern_id, a.user_id, a.action, a.table_name, a.row_id, a.created_at,
                    u.name AS user_name, c.name AS concern_name
             FROM audit_log a
             LEFT JOIN users u ON a.user_id = u.id
             LEFT JOIN concerns c ON a.concern_id = c.id
             ORDER BY a.id DESC LIMIT 10"
        );

        $this->render('admin/dashboard', [
            'pageTitle'        => 'Super Admin Dashboard',
            'currentModule'    => 'admin_dashboard',
            'concernsCount'    => (int)$concernsCount,
            'usersCount'       => (int)$usersCount,
            'assetsCount'      => (int)$assetsCount,
            'assetsValuation'  => (float)$assetsValuation,
            'concerns'         => $concerns,
            'concernChartData' => $concernChartData,
            'recentAudits'     => $recentAudits,
        ]);
    }

    public function concerns(): void {
        ModuleGuard::enforce('admin_concerns', 'view');
        $this->ensureSchema();
        $concerns = DB::fetchAll(
            "SELECT c.id, c.code, c.name, c.email, c.phone, c.address, c.gstin, c.logo, c.status, c.created_at,
                    COALESCE(cm_agg.active_modules_count, 0) AS active_modules_count,
                    COALESCE(u_agg.users_count, 0) AS users_count,
                    COALESCE(v_agg.variants_count, 0) AS variants_count
             FROM concerns c
             LEFT JOIN (
                 SELECT cm.concern_id, COUNT(*) AS active_modules_count
                 FROM concern_modules cm
                 JOIN modules m ON cm.module_id = m.id
                 WHERE cm.enabled = 1
                   AND m.code != 'concern_dashboard'
                   AND m.is_super_admin_only = 0
                   AND m.code != 'cash'
                 GROUP BY cm.concern_id
             ) cm_agg ON cm_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT u.concern_id, COUNT(*) AS users_count
                 FROM users u
                 WHERE u.concern_id IS NOT NULL
                 GROUP BY u.concern_id
             ) u_agg ON u_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT v.concern_id, COUNT(*) AS variants_count
                 FROM variants v
                 GROUP BY v.concern_id
             ) v_agg ON v_agg.concern_id = c.id
             ORDER BY c.id DESC"
        );

        $cmMap = [];
        $cmRows = DB::fetchAll("SELECT concern_id, module_id FROM concern_modules WHERE enabled = 1");
        foreach ($cmRows as $cm) {
            $cmMap[(int)$cm['concern_id']][] = (int)$cm['module_id'];
        }
        foreach ($concerns as &$c) {
            $c['enabled_module_ids'] = $cmMap[(int)$c['id']] ?? [];
        }
        unset($c);

        $allModules = $this->syncMasterModules();

        $this->render('admin/concerns', [
            'pageTitle'     => 'Concern Management',
            'currentModule' => 'admin_concerns',
            'concerns'      => $concerns,
            'allModules'    => $allModules,
        ]);
    }

    public function storeConcern(): void {
        ModuleGuard::enforce('admin_concerns', 'add');
        $this->ensureSchema();
        $this->validateCsrf();
        $this->syncMasterModules();

        $errors = [];
        $readField = static function (string $field, bool $trim = true) use (&$errors): string {
            $value = $_POST[$field] ?? '';
            if (!is_string($value)) {
                $errors[] = 'Invalid form value for ' . str_replace('_', ' ', $field) . '.';
                return '';
            }
            return $trim ? trim($value) : $value;
        };

        $name = $readField('name');
        $gstin = strtoupper($readField('gstin'));
        $phone = $readField('phone');
        $email = strtolower($readField('email'));
        $address = $readField('address');
        $adminName = $readField('admin_name');
        $adminEmail = strtolower($readField('admin_email'));
        $adminPass = $readField('admin_password', false);

        $textLength = static function (string $value): int {
            return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        };

        if ($textLength($name) < 2 || $textLength($name) > 150 || preg_match('/\p{L}/u', $name) !== 1) {
            $errors[] = 'Concern name must be 2 to 150 characters and contain a letter.';
        } else {
            $dupConcern = DB::fetch("SELECT id FROM concerns WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1", [$name]);
            if ($dupConcern) {
                $errors[] = 'A business concern named "' . htmlspecialchars($name) . '" already exists. Concern names must be unique.';
            }
        }
        if ($gstin !== '' && !preg_match('/^[0-9A-Z]{15}$/D', $gstin)) {
            $errors[] = 'A valid 15-character alphanumeric GSTIN is required.';
        }
        if ($phone === '') {
            $errors[] = 'Phone number is required (10 digits starting with 6, 7, 8, or 9, or prefixed with +91).';
        } else {
            $cleanDigits = ltrim($phone, '+');
            if (!ctype_digit($cleanDigits)) {
                $errors[] = 'Phone number can only contain digits with an optional leading +.';
            } else {
                $len = strlen($cleanDigits);
                if ($len === 10) {
                    $firstDigit = $cleanDigits[0];
                    if (!in_array($firstDigit, ['6', '7', '8', '9'], true)) {
                        $errors[] = 'Phone number must start with 6, 7, 8, or 9. Numbers starting with ' . $firstDigit . ' are not allowed.';
                    }
                } elseif ($len === 12 && substr($cleanDigits, 0, 2) === '91') {
                    $mobileFirstDigit = $cleanDigits[2] ?? '';
                    if (!in_array($mobileFirstDigit, ['6', '7', '8', '9'], true)) {
                        $errors[] = 'Phone number must start with 6, 7, 8, or 9. Numbers starting with ' . $mobileFirstDigit . ' are not allowed.';
                    }
                } else {
                    if ($len === 12) {
                        $errors[] = '12-digit phone numbers must begin with country code 91 or +91.';
                    } else {
                        $errors[] = 'Phone number must be exactly 10 digits (or prefixed with +91). Entered ' . $len . ' digits.';
                    }
                }
            }
        }
        if ($textLength($address) < 5 || $textLength($address) > 1000) {
            $errors[] = 'Registered physical address is required (minimum 5 characters).';
        }
        if ($adminEmail !== '') {
            if ($textLength($adminName) < 2 || $textLength($adminName) > 100 || preg_match('/\p{L}/u', $adminName) !== 1) {
                $errors[] = 'Admin name must be 2 to 100 characters and contain a letter.';
            }
            if (strlen($adminEmail) > 120 || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Enter a valid admin login email address.';
            }
            if (strlen($adminPass) < 8 || strlen($adminPass) > 72 || !preg_match('/[A-Za-z]/', $adminPass) || !preg_match('/[0-9]/', $adminPass)) {
                $errors[] = 'Admin password must be 8 to 72 characters and include at least one letter and one number.';
            }
            if (DB::fetch("SELECT id FROM users WHERE email = ? LIMIT 1", [$adminEmail])) {
                $errors[] = 'That admin login email is already in use.';
            }
        }

        $allConcernModules = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0 AND code != 'dispatch'");
        $allowedModuleIds = array_fill_keys(array_map('strval', array_column($allConcernModules, 'id')), true);
        $rawModuleIds = $_POST['modules'] ?? [];
        $pickedModuleIds = [];
        if (!is_array($rawModuleIds) || empty($rawModuleIds)) {
            $errors[] = 'Please select at least one module for the concern from the Module Picker Checklist.';
        } else {
            foreach ($rawModuleIds as $moduleId) {
                if ((!is_string($moduleId) && !is_int($moduleId))
                    || !preg_match('/^[1-9][0-9]*$/D', (string)$moduleId)
                    || !isset($allowedModuleIds[(string)$moduleId])) {
                    $errors[] = 'The selected module list contains an invalid module.';
                    break;
                }
                $pickedModuleIds[] = (int)$moduleId;
            }
            $dashMod = DB::fetch("SELECT id FROM modules WHERE code = 'concern_dashboard'");
            if ($dashMod) {
                $pickedModuleIds[] = (int)$dashMod['id'];
            }
            $pickedModuleIds = array_values(array_unique($pickedModuleIds));
        }
        if (!$pickedModuleIds) {
            $errors[] = 'Select at least one module for the concern.';
        }

        $logoUrl = null;
        if (isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (($_FILES['logo']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $errors[] = 'Failed to upload concern logo image.';
            } else {
                $logoExt = strtolower(pathinfo((string)($_FILES['logo']['name'] ?? ''), PATHINFO_EXTENSION));
                if (!in_array($logoExt, ['jpg', 'jpeg', 'png', 'webp', 'avif', 'svg'], true)) {
                    $errors[] = 'Concern logo must be a JPG, PNG, WEBP, AVIF, or SVG image.';
                } else {
                    $logoUrl = \App\Services\CloudinaryService::saveUploadedFile($_FILES['logo'], 'concerns', ['jpg', 'jpeg', 'png', 'webp', 'avif', 'svg']);
                    if (!$logoUrl) {
                        $errors[] = 'Unable to store concern logo image.';
                    }
                }
            }
        }

        if ($errors) {
            $this->flash('error', implode(' ', array_unique($errors)));
            $this->redirect('/admin/concerns');
            return;
        }

        DB::beginTransaction();
        try {
            $code = $this->generateConcernCode($name);

            // 1. Create Concern
            DB::query(
                "INSERT INTO concerns (code, name, address, gstin, phone, email, logo, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')",
                [
                    $code,
                    $name,
                    $address !== '' ? $address : null,
                    $gstin !== '' ? $gstin : null,
                    $phone !== '' ? $phone : null,
                    $email !== '' ? $email : null,
                    $logoUrl,
                ]
            );
            $concernId = (int)DB::lastInsertId();

            // 2. Assign Chosen Modules
            $insertCm = DB::pdo()->prepare("INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, ?)");
            foreach ($allConcernModules as $m) {
                $enabled = in_array((int)$m['id'], $pickedModuleIds, true) ? 1 : 0;
                $insertCm->execute([$concernId, $m['id'], $enabled]);
            }

            // 3. Create Default Concern Admin Role
            DB::query(
                "INSERT INTO roles (concern_id, name, description) VALUES (?, 'Concern Administrator', 'Full concern access')",
                [$concernId]
            );
            $roleId = (int)DB::lastInsertId();

            // 4. Assign permissions to role for enabled modules
            $insertRp = DB::pdo()->prepare("INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete) VALUES (?, ?, 1, 1, 1, 1)");
            foreach ($pickedModuleIds as $modId) {
                $insertRp->execute([$roleId, (int)$modId]);
            }

            // 5. Create Admin User (if provided)
            if ($adminEmail !== '' && $adminName !== '' && $adminPass !== '') {
                $passwordHash = password_hash($adminPass, PASSWORD_BCRYPT);
                DB::query(
                    "INSERT INTO users (concern_id, role_id, name, email, password_hash, phone, status) VALUES (?, ?, ?, ?, ?, ?, 'active')",
                    [$concernId, $roleId, $adminName, $adminEmail, $passwordHash, $phone !== '' ? $phone : null]
                );
                $adminUserId = (int)DB::lastInsertId();

                DB::query("INSERT IGNORE INTO user_concerns (user_id, concern_id) VALUES (?, ?)", [$adminUserId, $concernId]);

                // 5b. Create Initial Staff Profile for Concern Admin
                $staffCode = 'STF-' . str_pad((string)$concernId, 3, '0', STR_PAD_LEFT) . '-001';
                DB::query(
                    "INSERT INTO staff (concern_id, user_id, staff_code, name, email, password_hash, phone, designation, department, salary_type, base_salary, address, status, joining_date, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'Concern Administrator', 'Management', 'monthly', 0.00, ?, 'active', CURDATE(), NOW())",
                    [$concernId, $adminUserId, $staffCode, $adminName, $adminEmail, $passwordHash, $phone !== '' ? $phone : null, $address !== '' ? $address : null]
                );

                // 5c. Assign user_permissions for enabled modules
                $insertUp = DB::pdo()->prepare(
                    "INSERT INTO user_permissions (user_id, module_id, can_view, can_add, can_edit, can_delete)
                     VALUES (?, ?, 1, 1, 1, 1)
                     ON DUPLICATE KEY UPDATE can_view = 1, can_add = 1, can_edit = 1, can_delete = 1"
                );
                foreach ($pickedModuleIds as $modId) {
                    $insertUp->execute([$adminUserId, (int)$modId]);
                }
            }

            // 6. Seed Default Document Series
            $prefix = strtoupper(substr($code, 0, 3));
            $docTypes = ['INVOICE', 'PO', 'BATCH', 'INWARD', 'OUTWARD', 'REQ', 'DAMAGE'];
            $insertDs = DB::pdo()->prepare("INSERT INTO doc_series (concern_id, doc_type, prefix, next_no) VALUES (?, ?, ?, ?)");
            foreach ($docTypes as $dt) {
                $startNo = ($dt === 'INVOICE') ? 1 : 101;
                $insertDs->execute([$concernId, $dt, "{$prefix}-{$dt}-", $startNo]);
            }

            // 7. Seed Default Cash Accounts
            DB::query(
                "INSERT INTO cash_accounts (concern_id, name, account_type, balance) VALUES (?, 'Main Cash Drawer', 'cash', 0.00)",
                [$concernId]
            );

            DB::commit();

            AuditLog::log('CREATE_CONCERN', 'concerns', $concernId, null, ['name' => $name, 'code' => $code]);

            $this->flash('success', "Concern '{$name}' ({$code}) successfully created with " . count($pickedModuleIds) . " active modules!");
            $this->redirect('/admin/concerns');
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to create concern: ' . $e->getMessage());
            $this->redirect('/admin/concerns');
        }
    }

    private function generateConcernCode(string $name): string {
        $words = preg_split('/[^A-Z0-9]+/', strtoupper($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $token = '';
        foreach (array_slice($words, 0, 3) as $word) {
            $token .= $word[0];
        }
        if (strlen($token) < 2) {
            $token = substr(implode('', $words), 0, 3);
        }
        if ($token === '') {
            $token = 'NEW';
        }

        $baseCode = 'CON-' . $token;
        $code = $baseCode;
        $suffix = 2;
        while (DB::fetch("SELECT id FROM concerns WHERE code = ? LIMIT 1", [$code])) {
            $code = $baseCode . '-' . $suffix;
            $suffix++;
        }
        return $code;
    }

    public function toggleModule(): void {
        ModuleGuard::enforce('admin_concerns', 'edit');
        $this->validateCsrf();

        $concernId = (int)($_POST['concern_id'] ?? 0);
        $moduleId  = (int)($_POST['module_id'] ?? 0);
        $enabled   = (int)($_POST['enabled'] ?? 0);

        if (!$concernId || !$moduleId) {
            $this->renderJson(['success' => false, 'message' => 'Invalid parameters'], 400);
        }

        DB::query(
            "INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)",
            [$concernId, $moduleId, $enabled]
        );

        AuditLog::log('TOGGLE_MODULE', 'concern_modules', $concernId, null, ['module_id' => $moduleId, 'enabled' => $enabled]);

        $this->renderJson(['success' => true, 'message' => 'Module status updated successfully!']);
    }

    public function updateConcern(): void {
        ModuleGuard::enforce('admin_concerns', 'edit');
        $this->ensureSchema();
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $concern = DB::fetch("SELECT * FROM concerns WHERE id = ?", [$id]);
        if (!$concern) {
            $this->flash('error', 'Concern not found.');
            $this->redirect('/admin/concerns');
            return;
        }

        $name    = trim($_POST['name'] ?? $concern['name']);
        $code    = strtoupper(trim($_POST['code'] ?? $concern['code']));
        $gstin   = strtoupper(trim($_POST['gstin'] ?? $concern['gstin']));
        $phone   = trim($_POST['phone'] ?? $concern['phone']);
        $email   = trim($_POST['email'] ?? $concern['email']);
        $address = trim($_POST['address'] ?? $concern['address']);
        $status  = trim($_POST['status'] ?? $concern['status']);

        if ($name === '') {
            $this->flash('error', 'Concern name is required.');
            $this->redirect('/admin/concerns');
            return;
        }
        $dupConcern = DB::fetch("SELECT id FROM concerns WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) AND id != ? LIMIT 1", [$name, $id]);
        if ($dupConcern) {
            $this->flash('error', 'A business concern named "' . htmlspecialchars($name) . '" already exists. Concern names must be unique.');
            $this->redirect('/admin/concerns');
            return;
        }
        if ($gstin !== '' && !preg_match('/^[0-9A-Z]{15}$/D', $gstin)) {
            $this->flash('error', 'A valid 15-character alphanumeric GSTIN is required.');
            $this->redirect('/admin/concerns');
            return;
        }
        if ($email !== '' && (strlen($email) > 120 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $this->flash('error', 'Enter a valid corporate email address or leave the field blank.');
            $this->redirect('/admin/concerns');
            return;
        }
        if ($phone === '') {
            $this->flash('error', 'Phone number is required (10 digits starting with 6, 7, 8, or 9, or prefixed with +91).');
            $this->redirect('/admin/concerns');
            return;
        } else {
            $cleanDigits = ltrim($phone, '+');
            if (!ctype_digit($cleanDigits)) {
                $this->flash('error', 'Phone number can only contain digits with an optional leading +.');
                $this->redirect('/admin/concerns');
                return;
            }
            $len = strlen($cleanDigits);
            if ($len === 10) {
                $firstDigit = $cleanDigits[0];
                if (!in_array($firstDigit, ['6', '7', '8', '9'], true)) {
                    $this->flash('error', 'Phone number must start with 6, 7, 8, or 9. Numbers starting with ' . $firstDigit . ' are not allowed.');
                    $this->redirect('/admin/concerns');
                    return;
                }
            } elseif ($len === 12 && substr($cleanDigits, 0, 2) === '91') {
                $mobileFirstDigit = $cleanDigits[2] ?? '';
                if (!in_array($mobileFirstDigit, ['6', '7', '8', '9'], true)) {
                    $this->flash('error', 'Phone number must start with 6, 7, 8, or 9. Numbers starting with ' . $mobileFirstDigit . ' are not allowed.');
                    $this->redirect('/admin/concerns');
                    return;
                }
            } else {
                if ($len === 12) {
                    $this->flash('error', '12-digit phone numbers must begin with country code 91 or +91.');
                } else {
                    $this->flash('error', 'Phone number must be exactly 10 digits (or prefixed with +91). Entered ' . $len . ' digits.');
                }
                $this->redirect('/admin/concerns');
                return;
            }
        }
        $addrLen = function_exists('mb_strlen') ? mb_strlen($address, 'UTF-8') : strlen($address);
        if ($addrLen < 5 || $addrLen > 1000) {
            $this->flash('error', 'Registered physical address is required (minimum 5 characters).');
            $this->redirect('/admin/concerns');
            return;
        }

        $rawModuleIds = $_POST['modules'] ?? [];
        $hasModulePicker = isset($_POST['modules_present']);
        if ($hasModulePicker && (empty($rawModuleIds) || !is_array($rawModuleIds))) {
            $this->flash('error', 'Please select at least one module for the concern from the Module Picker Checklist.');
            $this->redirect('/admin/concerns');
            return;
        }
        $allConcernModules = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0 AND code != 'dispatch'");
        $allowedModuleIds = [];
        foreach ($allConcernModules as $m) {
            $allowedModuleIds[(int)$m['id']] = true;
        }

        $pickedModuleIds = [];
        if (is_array($rawModuleIds)) {
            foreach ($rawModuleIds as $modId) {
                $mid = (int)$modId;
                if (isset($allowedModuleIds[$mid])) {
                    $pickedModuleIds[] = $mid;
                }
            }
        }

        $dashMod = DB::fetch("SELECT id FROM modules WHERE code = 'concern_dashboard'");
        if ($dashMod) {
            $pickedModuleIds[] = (int)$dashMod['id'];
        }
        $pickedModuleIds = array_values(array_unique($pickedModuleIds));

        if ($hasModulePicker && empty($pickedModuleIds)) {
            $this->flash('error', 'Select at least one module for the concern.');
            $this->redirect('/admin/concerns');
            return;
        }

        $logoUrl = $concern['logo'] ?? null;
        if (isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (($_FILES['logo']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $this->flash('error', 'Failed to upload concern logo image.');
                $this->redirect('/admin/concerns');
                return;
            }
            $logoExt = strtolower(pathinfo((string)($_FILES['logo']['name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($logoExt, ['jpg', 'jpeg', 'png', 'webp', 'avif', 'svg'], true)) {
                $this->flash('error', 'Concern logo must be a JPG, PNG, WEBP, AVIF, or SVG image.');
                $this->redirect('/admin/concerns');
                return;
            }
            $uploadedLogo = \App\Services\CloudinaryService::saveUploadedFile($_FILES['logo'], 'concerns', ['jpg', 'jpeg', 'png', 'webp', 'avif', 'svg']);
            if (!$uploadedLogo) {
                $this->flash('error', 'Unable to store concern logo image.');
                $this->redirect('/admin/concerns');
                return;
            }
            $logoUrl = $uploadedLogo;
        }

        DB::beginTransaction();
        try {
            DB::query(
                "UPDATE concerns SET name = ?, code = ?, gstin = ?, phone = ?, email = ?, address = ?, logo = ?, status = ? WHERE id = ?",
                [
                    $name,
                    $code,
                    $gstin !== '' ? $gstin : null,
                    $phone !== '' ? $phone : null,
                    $email !== '' ? $email : null,
                    $address !== '' ? $address : null,
                    $logoUrl,
                    $status,
                    $id
                ]
            );
            if (!empty($_SESSION['concern']['id']) && (int)$_SESSION['concern']['id'] === $id) {
                $_SESSION['concern']['logo'] = $logoUrl;
                $_SESSION['concern']['name'] = $name;
                $_SESSION['concern']['code'] = $code;
            }

            if ($hasModulePicker) {
                $upsertCm = DB::pdo()->prepare(
                    "INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)"
                );
                foreach ($allConcernModules as $m) {
                    $enabled = in_array((int)$m['id'], $pickedModuleIds, true) ? 1 : 0;
                    $upsertCm->execute([$id, $m['id'], $enabled]);
                }

                // Prune disabled modules from all roles and user_permissions scoped to this concern
                $disabledModuleIds = [];
                foreach ($allConcernModules as $m) {
                    $mid = (int)$m['id'];
                    if (!in_array($mid, $pickedModuleIds, true)) {
                        $disabledModuleIds[] = $mid;
                    }
                }
                if (!empty($disabledModuleIds)) {
                    $placeholders = implode(',', array_fill(0, count($disabledModuleIds), '?'));
                    $concernRoles = DB::fetchAll("SELECT id FROM roles WHERE concern_id = ? AND id > 1", [$id]);
                    foreach ($concernRoles as $cr) {
                        DB::query(
                            "DELETE FROM role_permissions WHERE role_id = ? AND module_id IN ($placeholders)",
                            array_merge([(int)$cr['id']], $disabledModuleIds)
                        );
                    }
                    DB::query(
                        "DELETE FROM user_permissions WHERE concern_id = ? AND module_id IN ($placeholders)",
                        array_merge([$id], $disabledModuleIds)
                    );
                }

                $adminRoles = DB::fetchAll(
                    "SELECT id FROM roles
                     WHERE concern_id = ? AND (name LIKE '%Administrator%' OR name LIKE '%Admin%')",
                    [$id]
                );
                $upsertRolePermission = DB::pdo()->prepare(
                    "INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete)
                     VALUES (?, ?, 1, 1, 1, 1)
                     ON DUPLICATE KEY UPDATE can_view = 1, can_add = 1, can_edit = 1, can_delete = 1"
                );
                foreach ($adminRoles as $adminRole) {
                    foreach ($pickedModuleIds as $modId) {
                        $upsertRolePermission->execute([(int)$adminRole['id'], $modId]);
                    }
                }

                if (!empty($_SESSION['concern']['id']) && (int)$_SESSION['concern']['id'] === $id) {
                    $activeMods = DB::fetchAll(
                        "SELECT m.code FROM concern_modules cm 
                         JOIN modules m ON cm.module_id = m.id 
                         WHERE cm.concern_id = ? AND cm.enabled = 1",
                        [$id]
                    );
                    $_SESSION['enabled_modules'] = array_column($activeMods, 'code');
                }
            }

            DB::commit();
            $this->flash('success', "Concern '{$name}' updated successfully.");
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to update concern: ' . $e->getMessage());
        }

        $this->redirect('/admin/concerns');
    }

    public function deleteConcern(): void {
        ModuleGuard::enforce('admin_concerns', 'delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $concern = DB::fetch("SELECT * FROM concerns WHERE id = ?", [$id]);
        if (!$concern) {
            $this->flash('error', 'Concern not found.');
            $this->redirect('/admin/concerns');
        }

        DB::beginTransaction();
        try {
            // Explicit clean deletion of all concern data in proper child -> parent order
            $childTables = [
                'stock_ledger',
                'stocks',
                'inward_items',
                'inwards',
                'outward_items',
                'outwards',
                'dispatches',
                'purchase_bill_items',
                'purchase_bills',
                'purchase_damages',
                'damages',
                'returns_exchanges',
                'cutting_logs',
                'stitching_logs',
                'qc_inspections',
                'label_jobs',
                'production_programs',
                'catalogs',
                'customer_requests',
                'sales_invoice_items',
                'sales_invoices',
                'batches',
                'variants',
                'subcategories',
                'categories',
                'brands',
                'customers',
                'suppliers',
                'assets',
                'expenses',
                'cash_transactions',
                'cashier_shifts',
                'cash_accounts',
                'doc_series',
                'concern_modules',
                'users',
                'roles'
            ];

            foreach ($childTables as $tbl) {
                DB::query("DELETE FROM {$tbl} WHERE concern_id = ?", [$id]);
            }

            DB::query("DELETE FROM concerns WHERE id = ?", [$id]);

            // If the user's active session was pinned to this deleted concern, reset to Consolidated view
            if (Auth::concernId() === $id) {
                Auth::switchConcern(null);
            }

            DB::commit();

            AuditLog::log('DELETE_CONCERN', 'concerns', $id, ['name' => $concern['name'], 'code' => $concern['code']]);

            $this->flash('success', "Concern '{$concern['name']}' ({$concern['code']}) and all associated records deleted successfully.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete concern: ' . $e->getMessage());
        }

        $this->redirect('/admin/concerns');
    }

    public function assets(): void {
        \App\Services\AssetTransferSchema::ensure();
        $this->ensureAssetCategorySchema();
        $isSuperAdmin = Auth::isSuperAdmin();
        $cid = Auth::concernId();
        if ($cid) {
            $assets = DB::fetchAll(
                "SELECT a.*, c.name AS concern_name,
                        COALESCE(NULLIF(a.label_concern_name, ''), c.name) AS label_concern_name,
                        EXISTS(
                            SELECT 1
                            FROM outward_asset_items oai
                            LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                            WHERE oai.asset_id = a.id AND iai.id IS NULL AND COALESCE(oai.is_partial, 0) = 0
                        ) AS transfer_pending
                 FROM assets a
                 LEFT JOIN concerns c ON a.concern_id = c.id
                 WHERE a.concern_id = ?
                   AND NOT EXISTS (
                       SELECT 1
                       FROM outward_asset_items pending_oai
                       LEFT JOIN inward_asset_items pending_iai ON pending_iai.outward_asset_item_id = pending_oai.id
                       WHERE pending_oai.asset_id = a.id AND pending_iai.id IS NULL AND COALESCE(pending_oai.is_partial, 0) = 0
                   )
                 ORDER BY a.id DESC",
                [$cid]
            );
            $concerns = DB::fetchAll("SELECT id, name FROM concerns WHERE id = ? AND status = 'active'", [$cid]);
        } elseif ($isSuperAdmin) {
            $assets = DB::fetchAll(
                "SELECT a.*, c.name AS concern_name,
                        COALESCE(NULLIF(a.label_concern_name, ''), c.name) AS label_concern_name,
                        EXISTS(
                            SELECT 1
                            FROM outward_asset_items oai
                            LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                            WHERE oai.asset_id = a.id AND iai.id IS NULL AND COALESCE(oai.is_partial, 0) = 0
                        ) AS transfer_pending
                 FROM assets a
                 LEFT JOIN concerns c ON a.concern_id = c.id
                 ORDER BY a.id DESC"
            );
            $concerns = DB::fetchAll("SELECT id, name FROM concerns WHERE status = 'active'");
        } else {
            $assets = [];
            $concerns = [];
        }
        $assetTransferConcerns = DB::fetchAll("SELECT id, name, code FROM concerns WHERE status = 'active' ORDER BY name ASC");
        $assetTransferSourceConcerns = ($isSuperAdmin && !$cid) ? $assetTransferConcerns : $concerns;

        $assetCategories = array_column(
            DB::fetchAll("SELECT name FROM asset_categories WHERE is_active = 1 ORDER BY name ASC"),
            'name'
        );
        $nextAssetId = max(1, (int)DB::fetchValue("SELECT COALESCE(MAX(id), 0) + 1 FROM assets"));

        // Attach unit label & staff assignments to each asset
        $assetIds = array_map(static fn($row) => (int)$row['id'], $assets);
        $unitsByAsset = [];
        if (!empty($assetIds)) {
            $placeholders = implode(',', array_fill(0, count($assetIds), '?'));
            $unitRows = DB::fetchAll(
                "SELECT aua.*, u.name AS user_name, u.employee_id AS user_employee_id
                 FROM asset_unit_assignments aua
                 LEFT JOIN users u ON u.id = aua.staff_user_id
                 WHERE aua.asset_id IN ({$placeholders})
                 ORDER BY aua.asset_id ASC, aua.unit_no ASC",
                $assetIds
            );
            foreach ($unitRows as $ur) {
                $aid = (int)$ur['asset_id'];
                $unitsByAsset[$aid][] = [
                    'unit_no'       => (int)$ur['unit_no'],
                    'label_code'    => (string)$ur['label_code'],
                    'staff_user_id' => $ur['staff_user_id'] !== null ? (int)$ur['staff_user_id'] : null,
                    'staff_name'    => (string)($ur['staff_name'] ?: ($ur['user_name'] ?? '')),
                    'status'        => (string)($ur['status'] ?? 'active'),
                    'employee_id'   => (string)($ur['user_employee_id'] ?? ''),
                ];
            }
        }
        $staffHistoryByAsset = [];
        $allHistoryAssetIds = $assetIds;
        $sourceMap = [];
        foreach ($assets as $ar) {
            $srcAid = (int)($ar['source_asset_id'] ?? 0);
            if ($srcAid > 0) {
                $allHistoryAssetIds[] = $srcAid;
                $sourceMap[$srcAid][] = (int)$ar['id'];
            }
        }
        $allHistoryAssetIds = array_values(array_unique(array_filter($allHistoryAssetIds)));
        if (!empty($allHistoryAssetIds)) {
            $placeholders = implode(',', array_fill(0, count($allHistoryAssetIds), '?'));
            $histRows = DB::fetchAll(
                "SELECT al.asset_id, al.event_type, al.details, al.reason, al.created_at, u.name AS performed_by_name
                 FROM asset_ledger al
                 LEFT JOIN users u ON u.id = al.performed_by
                 WHERE al.asset_id IN ({$placeholders})
                   AND al.event_type IN ('STAFF CHANGED', 'STAFF ASSIGNED')
                 ORDER BY al.id DESC",
                $allHistoryAssetIds
            );
            foreach ($histRows as $hr) {
                $entry = [
                    'event_type'   => (string)$hr['event_type'],
                    'details'      => (string)($hr['details'] ?? ''),
                    'reason'       => (string)($hr['reason'] ?? ''),
                    'performed_by' => (string)($hr['performed_by_name'] ?? 'System'),
                    'created_at'   => date('d M Y H:i', strtotime((string)$hr['created_at'])),
                ];
                $hAid = (int)$hr['asset_id'];
                $staffHistoryByAsset[$hAid][] = $entry;
                if (!empty($sourceMap[$hAid])) {
                    foreach ($sourceMap[$hAid] as $childAid) {
                        $staffHistoryByAsset[$childAid][] = $entry;
                    }
                }
            }
        }
        foreach ($assets as &$assetRow) {
            $aid = (int)$assetRow['id'];
            $qty = max(1, (int)($assetRow['quantity'] ?? 1));
            $existingUnits = $unitsByAsset[$aid] ?? [];
            if (empty($existingUnits)) {
                $this->syncAssetUnitAssignments($aid, (string)$assetRow['asset_code'], $qty, null, null, (string)$assetRow['status']);
                $existingUnits = array_map(static function ($ur) {
                    return [
                        'unit_no'       => (int)$ur['unit_no'],
                        'label_code'    => (string)$ur['label_code'],
                        'staff_user_id' => $ur['staff_user_id'] !== null ? (int)$ur['staff_user_id'] : null,
                        'staff_name'    => (string)($ur['staff_name'] ?? ''),
                        'status'        => (string)($ur['status'] ?? 'active'),
                        'employee_id'   => '',
                    ];
                }, DB::fetchAll("SELECT * FROM asset_unit_assignments WHERE asset_id = ? ORDER BY unit_no ASC", [$aid]));
            }
            $assetRow['unit_assignments'] = $existingUnits;
            $assetRow['staff_history'] = $staffHistoryByAsset[$aid] ?? [];
        }
        unset($assetRow);

        $staffUsers = $cid
            ? DB::fetchAll("SELECT id, concern_id, name, employee_id FROM users WHERE status = 'active' AND (concern_id = ? OR concern_id IS NULL) ORDER BY name ASC", [$cid])
            : DB::fetchAll("SELECT id, concern_id, name, employee_id FROM users WHERE status = 'active' ORDER BY name ASC");

        $ledgerWhere = $cid
            ? "WHERE (al.concern_id = ? OR a.concern_id = ? OR al.asset_id IN (SELECT id FROM assets WHERE concern_id = ?) OR al.asset_id IN (SELECT source_asset_id FROM assets WHERE concern_id = ? AND source_asset_id IS NOT NULL))"
            : "";
        $ledgerParams = $cid ? [$cid, $cid, $cid, $cid] : [];
        $assetLedger = DB::fetchAll(
            "SELECT al.*,
                    COALESCE(a.asset_code, al.asset_code) AS asset_code,
                    a.category AS asset_category,
                    a.location AS asset_location,
                    a.purchase_date AS asset_purchase_date,
                    a.purchase_cost AS asset_purchase_cost,
                    a.current_value AS asset_current_value,
                    a.status AS asset_status,
                    c.name AS concern_name,
                    u.name AS performed_by_name
             FROM asset_ledger al
             LEFT JOIN assets a ON a.id = al.asset_id
             LEFT JOIN concerns c ON c.id = COALESCE(al.concern_id, a.concern_id)
             LEFT JOIN users u ON u.id = al.performed_by
             {$ledgerWhere}
             ORDER BY al.id DESC
             LIMIT 250",
            $ledgerParams
        );

        $this->render('admin/assets', [
            'pageTitle'                   => 'Asset Management',
            'currentModule'               => 'admin_assets',
            'assets'                      => $assets,
            'concerns'                    => $concerns,
            'staffUsers'                  => $staffUsers,
            'assetLedger'                 => $assetLedger,
            'assetCategories'             => $assetCategories,
            'assetTransferConcerns'       => $assetTransferConcerns,
            'assetTransferSourceConcerns' => $assetTransferSourceConcerns,
            'nextAssetId'                 => $nextAssetId,
        ]);
    }

    private function ensureAssetCategorySchema(): void {
        if (!\App\Core\SchemaGuard::isReady('asset_procurement_details_schema')) {
            $assetCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `assets`"), 'Field');
            $assetDetailColumns = [
                'manufacturer_brand' => "VARCHAR(150) NULL",
                'model_number' => "VARCHAR(100) NULL",
                'supplier_name' => "VARCHAR(150) NULL",
                'supplier_contact_number' => "VARCHAR(30) NULL",
                'bill_number' => "VARCHAR(100) NULL",
                'warranty_expiry_date' => "DATE NULL",
            ];
            foreach ($assetDetailColumns as $column => $definition) {
                if (!in_array($column, $assetCols, true)) {
                    DB::query("ALTER TABLE `assets` ADD COLUMN `{$column}` {$definition}");
                }
            }
            \App\Core\SchemaGuard::markReady('asset_procurement_details_schema');
        }
        if (!\App\Core\SchemaGuard::isReady('asset_quantity_schema')) {
            $cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `assets`"), 'Field');
            if (!in_array('quantity', $cols, true)) {
                DB::query("ALTER TABLE `assets` ADD COLUMN `quantity` INT NOT NULL DEFAULT 1 AFTER `name`");
            }
            \App\Core\SchemaGuard::markReady('asset_quantity_schema');
        }
        if (!\App\Core\SchemaGuard::isReady('asset_ledger_and_units_schema')) {
            DB::query("
                CREATE TABLE IF NOT EXISTS `asset_unit_assignments` (
                    `id` INT NOT NULL AUTO_INCREMENT,
                    `asset_id` INT NOT NULL,
                    `unit_no` INT NOT NULL,
                    `label_code` VARCHAR(80) NOT NULL,
                    `staff_user_id` INT NULL,
                    `staff_name` VARCHAR(120) NULL,
                    `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_asset_unit` (`asset_id`, `unit_no`),
                    KEY `idx_aua_staff` (`staff_user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            DB::query("
                CREATE TABLE IF NOT EXISTS `asset_ledger` (
                    `id` INT NOT NULL AUTO_INCREMENT,
                    `asset_id` INT NOT NULL,
                    `concern_id` INT NULL,
                    `event_type` VARCHAR(40) NOT NULL,
                    `asset_code` VARCHAR(50) NOT NULL,
                    `asset_name` VARCHAR(150) NOT NULL,
                    `quantity` INT NOT NULL DEFAULT 1,
                    `details` TEXT NULL,
                    `reason` VARCHAR(255) NULL,
                    `performed_by` INT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_al_asset` (`asset_id`),
                    KEY `idx_al_concern` (`concern_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $ledgerCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `asset_ledger`"), 'Field');
            if (!in_array('reason', $ledgerCols, true)) {
                DB::query("ALTER TABLE `asset_ledger` ADD COLUMN `reason` VARCHAR(255) NULL AFTER `details`");
            }
            // Seed initial ledger entries for any existing assets without ledger history
            DB::query("
                INSERT INTO `asset_ledger` (`asset_id`, `concern_id`, `event_type`, `asset_code`, `asset_name`, `quantity`, `details`, `performed_by`, `created_at`)
                SELECT a.id, a.concern_id, 'REGISTERED', a.asset_code, a.name, GREATEST(1, COALESCE(a.quantity, 1)),
                       CONCAT('Initial asset record | Qty: ', GREATEST(1, COALESCE(a.quantity, 1)), ' | Cost: ₹', FORMAT(a.purchase_cost, 2)),
                       NULL, a.created_at
                FROM `assets` a
                WHERE NOT EXISTS (SELECT 1 FROM `asset_ledger` al WHERE al.asset_id = a.id)
            ");
            \App\Core\SchemaGuard::markReady('asset_ledger_and_units_schema');
        }
        \App\Services\AssetTransferSchema::ensureUnitStatusSchema();
        if (!\App\Core\SchemaGuard::isReady('asset_label_concern_schema')) {
            $aCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `assets`"), 'Field');
            if (!in_array('label_concern_name', $aCols, true)) {
                DB::query("ALTER TABLE `assets` ADD COLUMN `label_concern_name` VARCHAR(150) NULL AFTER `concern_id`");
            }
            if (!in_array('source_asset_id', $aCols, true)) {
                DB::query("ALTER TABLE `assets` ADD COLUMN `source_asset_id` INT NULL AFTER `label_concern_name`");
            }
            $uqIdx = DB::fetchAll("SHOW INDEX FROM `assets` WHERE Key_name = 'asset_code' AND Non_unique = 0");
            if (!empty($uqIdx)) {
                DB::query("ALTER TABLE `assets` DROP INDEX `asset_code`, ADD INDEX `idx_assets_code` (`asset_code`)");
            }
            \App\Core\SchemaGuard::markReady('asset_label_concern_schema');
        }
        if (self::$assetCategorySchemaEnsured || \App\Core\SchemaGuard::isReady('asset_category_schema')) {
            self::$assetCategorySchemaEnsured = true;
            return;
        }

        DB::query("
            CREATE TABLE IF NOT EXISTS `asset_categories` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(100) NOT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_asset_categories_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        DB::query("
            INSERT IGNORE INTO `asset_categories` (`name`)
            VALUES ('Building'), ('Furniture'), ('IT Equipment'), ('Machinery'), ('Vehicles')
        ");
        DB::query("
            INSERT IGNORE INTO `asset_categories` (`name`)
            SELECT DISTINCT TRIM(`category`)
            FROM `assets`
            WHERE `category` IS NOT NULL AND TRIM(`category`) <> ''
        ");

        self::$assetCategorySchemaEnsured = true;
        \App\Core\SchemaGuard::markReady('asset_category_schema');
    }

    private function saveAssetCategoryOption(string $category): void {
        if ($category === '') {
            return;
        }
        DB::query(
            "INSERT INTO asset_categories (name, is_active) VALUES (?, 1)
             ON DUPLICATE KEY UPDATE is_active = 1",
            [$category]
        );
    }

    private function assetCodePrefix(string $category): string {
        $knownPrefixes = [
            'MACHINERY' => 'MCH',
            'IT EQUIPMENT' => 'ITE',
            'VEHICLES' => 'VEH',
            'FURNITURE' => 'FUR',
            'BUILDING' => 'BLD',
            'BUILDING & FIXTURES' => 'BLD',
        ];
        $key = strtoupper(trim($category));
        if (isset($knownPrefixes[$key])) {
            return $knownPrefixes[$key];
        }

        $prefix = preg_replace('/[^A-Z0-9]/', '', $key);
        return substr($prefix !== '' ? $prefix : 'GEN', 0, 3);
    }

    private function generatedAssetCode(string $category, int $assetId): string {
        $prefix = 'AST-' . $this->assetCodePrefix($category) . '-';
        $sequence = max(1, $assetId);
        do {
            $code = $prefix . str_pad((string)$sequence, 3, '0', STR_PAD_LEFT);
            $existingAsset = DB::fetchValue("SELECT id FROM assets WHERE asset_code = ? LIMIT 1", [$code]);
            $sequence++;
        } while ($existingAsset);

        return $code;
    }

    public function storeAsset(): void {
        $this->validateCsrf();
        $this->ensureAssetCategorySchema();

        $name      = trim($_POST['name'] ?? '');
        $quantity  = max(1, (int)($_POST['quantity'] ?? 1));
        $category  = trim($_POST['category'] ?? '');
        $cost      = (float)($_POST['purchase_cost'] ?? 0);
        $value     = (float)($_POST['current_value'] ?? $cost);
        $date      = $_POST['purchase_date'] ?: date('Y-m-d');
        $location  = trim($_POST['location'] ?? '');
        $manufacturerBrand = trim((string)($_POST['manufacturer_brand'] ?? ''));
        $modelNumber = trim((string)($_POST['model_number'] ?? ''));
        $supplierName = trim((string)($_POST['supplier_name'] ?? ''));
        $supplierContactNumber = trim((string)($_POST['supplier_contact_number'] ?? ''));
        $billNumber = trim((string)($_POST['bill_number'] ?? ''));
        $warrantyExpiryDate = trim((string)($_POST['warranty_expiry_date'] ?? '')) ?: null;
        $concernId = Auth::isSuperAdmin()
            ? ((int)($_POST['concern_id'] ?? 0) ?: (int)(Auth::concernId() ?? 0))
            : (int)(Auth::concernId() ?? 0);
        $notes     = trim($_POST['notes'] ?? '');
        $unitStatusInput = is_array($_POST['unit_status'] ?? null) ? $_POST['unit_status'] : [];

        if ($name === '') {
            $this->flash('error', 'Asset Name is required.');
            $this->redirect('/admin/assets');
            return;
        }
        if ($category === '__add_new__') {
            $this->flash('error', 'Enter a category name for a new asset category.');
            $this->redirect('/admin/assets');
            return;
        }
        if (strlen($category) > 100) {
            $this->flash('error', 'Asset category must be 100 characters or fewer.');
            $this->redirect('/admin/assets');
            return;
        }
        if ($concernId <= 0 || !DB::fetchValue(
            "SELECT id FROM concerns WHERE id = ? AND status = 'active' LIMIT 1",
            [$concernId]
        )) {
            $this->flash('error', 'Select an active concern for this asset.');
            $this->redirect('/admin/assets');
            return;
        }

        try {
            $unitStatusMap = $this->resolveAssetUnitStatuses($unitStatusInput, $quantity, 'active');
            $assetStatus = $this->summarizeAssetUnitStatuses($unitStatusMap);
            DB::beginTransaction();
            $this->saveAssetCategoryOption($category);
            $concernNameForLabel = (string)DB::fetchValue("SELECT name FROM concerns WHERE id = ? LIMIT 1", [$concernId]);
            DB::query(
                "INSERT INTO assets (concern_id, label_concern_name, asset_code, name, quantity, category, purchase_date, purchase_cost, current_value, location, manufacturer_brand, model_number, supplier_name, supplier_contact_number, bill_number, warranty_expiry_date, status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$concernId, $concernNameForLabel !== '' ? $concernNameForLabel : null, 'AST-PENDING-' . strtoupper(bin2hex(random_bytes(12))), $name, $quantity, $category, $date, $cost, $value, $location, $manufacturerBrand, $modelNumber, $supplierName, $supplierContactNumber, $billNumber, $warrantyExpiryDate, $assetStatus, $notes]
            );
            $assetId = (int)DB::lastInsertId();
            if ($assetId <= 0) {
                throw new \RuntimeException('The asset record could not be created.');
            }
            $code = $this->generatedAssetCode($category, $assetId);
            DB::query("UPDATE assets SET asset_code = ? WHERE id = ?", [$code, $assetId]);
            $unitStaffInput = is_array($_POST['unit_staff'] ?? null) ? $_POST['unit_staff'] : null;
            $this->syncAssetUnitAssignments($assetId, $code, $quantity, $unitStaffInput, $unitStatusMap, $assetStatus);
            $regDetails = "Registered {$quantity} unit(s) | Cost: ₹" . number_format($cost, 2) . ($location !== '' ? " | Location: {$location}" : '');
            $this->recordAssetLedger(
                $assetId,
                $concernId,
                'REGISTERED',
                $code,
                $name,
                $quantity,
                $regDetails
            );
            if ($unitStaffInput !== null) {
                for ($u = 1; $u <= $quantity; $u++) {
                    $sName = trim((string)($unitStaffInput[(string)$u] ?? $unitStaffInput[$u] ?? ''));
                    if ($sName !== '') {
                        $this->recordAssetLedger(
                            $assetId,
                            $concernId,
                            'STAFF ASSIGNED',
                            $code,
                            $name,
                            $quantity,
                            "{$code} - {$u}/{$quantity}: Unassigned -> {$sName}",
                            'Initial assignment'
                        );
                    }
                }
            }
            DB::commit();
            $this->flash('success', "Asset '{$name}' ({$code}) recorded successfully.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to save asset: ' . $e->getMessage());
        }

        $this->redirect('/admin/assets');
    }

    public function updateAsset(): void {
        $this->validateCsrf();
        $this->ensureAssetCategorySchema();
        \App\Services\AssetTransferSchema::ensure();
        $id = (int)($_POST['id'] ?? 0);
        $isSuperAdmin = Auth::isSuperAdmin();
        $cid = Auth::concernId();
        $asset = ($isSuperAdmin && !$cid)
            ? DB::fetch("SELECT * FROM assets WHERE id = ?", [$id])
            : DB::fetch("SELECT * FROM assets WHERE id = ? AND concern_id = ?", [$id, $cid]);
        if (!$asset) {
            $this->flash('error', 'Asset not found.');
            $this->redirect('/admin/assets');
        }

        $code      = trim($_POST['asset_code'] ?? $asset['asset_code']);
        $name      = trim($_POST['name'] ?? $asset['name']);
        $quantity  = max(1, (int)($_POST['quantity'] ?? ($asset['quantity'] ?? 1)));
        $category  = trim($_POST['category'] ?? $asset['category']);
        $cost      = (float)($_POST['purchase_cost'] ?? $asset['purchase_cost']);
        $value     = (float)($_POST['current_value'] ?? $asset['current_value']);
        $date      = $_POST['purchase_date'] ?: $asset['purchase_date'];
        $location  = trim($_POST['location'] ?? $asset['location']);
        $manufacturerBrand = trim((string)($_POST['manufacturer_brand'] ?? ($asset['manufacturer_brand'] ?? '')));
        $modelNumber = trim((string)($_POST['model_number'] ?? ($asset['model_number'] ?? '')));
        $supplierName = trim((string)($_POST['supplier_name'] ?? ($asset['supplier_name'] ?? '')));
        $supplierContactNumber = trim((string)($_POST['supplier_contact_number'] ?? ($asset['supplier_contact_number'] ?? '')));
        $billNumber = trim((string)($_POST['bill_number'] ?? ($asset['bill_number'] ?? '')));
        $warrantyExpiryDate = trim((string)($_POST['warranty_expiry_date'] ?? ($asset['warranty_expiry_date'] ?? ''))) ?: null;
        $concernId = $isSuperAdmin
            ? (int)($_POST['concern_id'] ?? 0)
            : (int)(Auth::concernId() ?? 0);
        $notes     = trim($_POST['notes'] ?? $asset['notes']);

        try {
            if ($category === '__add_new__') {
                throw new \RuntimeException('Enter a category name for a new asset category.');
            }
            if (strlen($category) > 100) {
                throw new \RuntimeException('Asset category must be 100 characters or fewer.');
            }
            if ($concernId <= 0 || !DB::fetchValue(
                "SELECT id FROM concerns WHERE id = ? AND status = 'active' LIMIT 1",
                [$concernId]
            )) {
                throw new \RuntimeException('Select an active concern for this asset.');
            }
            $hasPendingTransfer = DB::fetchValue(
                "SELECT oai.id
                 FROM outward_asset_items oai
                 LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                 WHERE oai.asset_id = ? AND iai.id IS NULL
                 LIMIT 1",
                [$id]
            );
            $originalConcernId = $asset['concern_id'] === null ? null : (int)$asset['concern_id'];
            if ($hasPendingTransfer && $concernId !== $originalConcernId) {
                throw new \RuntimeException('The assigned concern cannot be changed while this asset is awaiting inward receipt.');
            }
            $unitStaffInput = is_array($_POST['unit_staff'] ?? null) ? $_POST['unit_staff'] : null;
            $unitStatusInput = is_array($_POST['unit_status'] ?? null) ? $_POST['unit_status'] : [];
            $staffChangeReason = trim((string)($_POST['staff_change_reason'] ?? ''));
            $existingUnitRows = DB::fetchAll("SELECT unit_no, label_code, staff_name, status FROM asset_unit_assignments WHERE asset_id = ? ORDER BY unit_no ASC", [$id]);
            $oldStaffMap = [];
            $oldLabelMap = [];
            $oldUnitStatusMap = [];
            foreach ($existingUnitRows as $eur) {
                $oldStaffMap[(int)$eur['unit_no']] = trim((string)($eur['staff_name'] ?? ''));
                $oldLabelMap[(int)$eur['unit_no']] = trim((string)($eur['label_code'] ?? ''));
                $oldUnitStatusMap[(int)$eur['unit_no']] = trim((string)($eur['status'] ?? $asset['status']));
            }
            $unitStatusMap = $this->resolveAssetUnitStatuses(
                $unitStatusInput,
                $quantity,
                (string)$asset['status'],
                $oldUnitStatusMap
            );
            $status = $this->summarizeAssetUnitStatuses($unitStatusMap);

            $staffChanges = [];
            if ($unitStaffInput !== null) {
                for ($u = 1; $u <= $quantity; $u++) {
                    $oldS = $oldStaffMap[$u] ?? '';
                    $newS = trim((string)($unitStaffInput[(string)$u] ?? $unitStaffInput[$u] ?? ''));
                    if ($oldS !== $newS) {
                        $labelCode = $oldLabelMap[$u] ?? "{$code} - {$u}/{$quantity}";
                        $staffChanges[] = $labelCode . ': ' . ($oldS !== '' ? $oldS : 'Unassigned') . ' -> ' . ($newS !== '' ? $newS : 'Unassigned');
                    }
                }
            }
            if (!empty($staffChanges) && $staffChangeReason === '') {
                throw new \RuntimeException('Please provide a reason for changing the assigned staff name.');
            }

            $fieldChanges = [];
            if ((string)$asset['asset_code'] !== $code) {
                $fieldChanges[] = "Code: {$asset['asset_code']} -> {$code}";
            }
            if ((string)$asset['name'] !== $name) {
                $fieldChanges[] = "Name: {$asset['name']} -> {$name}";
            }
            $oldQty = max(1, (int)($asset['quantity'] ?? 1));
            if ($oldQty !== $quantity) {
                $fieldChanges[] = "Qty: {$oldQty} -> {$quantity}";
            }
            if ((string)($asset['category'] ?? '') !== $category) {
                $fieldChanges[] = 'Category: ' . ($asset['category'] ?: '-') . ' -> ' . ($category ?: '-');
            }
            if ($originalConcernId !== $concernId) {
                $oldCon = $originalConcernId ? (string)DB::fetchValue("SELECT name FROM concerns WHERE id = ?", [$originalConcernId]) : '-';
                $newCon = (string)DB::fetchValue("SELECT name FROM concerns WHERE id = ?", [$concernId]);
                $fieldChanges[] = "Concern: {$oldCon} -> {$newCon}";
            }
            if (round((float)$asset['purchase_cost'], 2) !== round($cost, 2)) {
                $fieldChanges[] = 'Purchase Cost: ₹' . number_format((float)$asset['purchase_cost'], 2) . ' -> ₹' . number_format($cost, 2);
            }
            if (round((float)$asset['current_value'], 2) !== round($value, 2)) {
                $fieldChanges[] = 'Selling Value: ₹' . number_format((float)$asset['current_value'], 2) . ' -> ₹' . number_format($value, 2);
            }
            foreach ([
                'Manufacturer / Brand' => [$asset['manufacturer_brand'] ?? '', $manufacturerBrand],
                'Model Number' => [$asset['model_number'] ?? '', $modelNumber],
                'Supplier Name' => [$asset['supplier_name'] ?? '', $supplierName],
                'Supplier Contact Number' => [$asset['supplier_contact_number'] ?? '', $supplierContactNumber],
                'Bill Number' => [$asset['bill_number'] ?? '', $billNumber],
                'Warranty Expiry Date' => [$asset['warranty_expiry_date'] ?? '', $warrantyExpiryDate ?? ''],
            ] as $fieldLabel => [$oldFieldValue, $newFieldValue]) {
                if ((string)$oldFieldValue !== (string)$newFieldValue) {
                    $fieldChanges[] = $fieldLabel . ': ' . ($oldFieldValue !== '' ? $oldFieldValue : '-') . ' -> ' . ($newFieldValue !== '' ? $newFieldValue : '-');
                }
            }
            if ((string)($asset['purchase_date'] ?? '') !== (string)$date) {
                $fieldChanges[] = 'Purchase Date: ' . ($asset['purchase_date'] ?: '-') . ' -> ' . ($date ?: '-');
            }
            if ((string)($asset['location'] ?? '') !== $location) {
                $fieldChanges[] = 'Location: ' . ($asset['location'] ?: '-') . ' -> ' . ($location ?: '-');
            }
            if ((string)$asset['status'] !== $status) {
                $fieldChanges[] = 'Status: ' . ucfirst((string)$asset['status']) . ' -> ' . ucfirst($status);
            }
            foreach ($existingUnitRows as $eur) {
                $unitNo = (int)$eur['unit_no'];
                if ($unitNo > $quantity || !isset($unitStatusMap[$unitNo])) {
                    continue;
                }
                $oldUnitStatus = $oldUnitStatusMap[$unitNo] ?? (string)$asset['status'];
                if ($oldUnitStatus !== $unitStatusMap[$unitNo]) {
                    $unitLabel = $oldLabelMap[$unitNo] ?? "{$code} - {$unitNo}/{$quantity}";
                    $fieldChanges[] = "{$unitLabel}: Status " . ucfirst($oldUnitStatus) . ' -> ' . ucfirst($unitStatusMap[$unitNo]);
                }
            }
            if (trim((string)($asset['notes'] ?? '')) !== $notes) {
                $fieldChanges[] = 'Notes updated';
            }

            DB::beginTransaction();
            $this->saveAssetCategoryOption($category);
            DB::query(
                "UPDATE assets SET concern_id = ?, asset_code = ?, name = ?, quantity = ?, category = ?, purchase_cost = ?, current_value = ?, purchase_date = ?, location = ?, manufacturer_brand = ?, model_number = ?, supplier_name = ?, supplier_contact_number = ?, bill_number = ?, warranty_expiry_date = ?, status = ?, notes = ? WHERE id = ?",
                [$concernId, $code, $name, $quantity, $category, $cost, $value, $date, $location, $manufacturerBrand, $modelNumber, $supplierName, $supplierContactNumber, $billNumber, $warrantyExpiryDate, $status, $notes, $id]
            );
            $this->syncAssetUnitAssignments($id, $code, $quantity, $unitStaffInput, $unitStatusMap, $status);
            if (!empty($fieldChanges)) {
                $this->recordAssetLedger(
                    $id,
                    $concernId,
                    'UPDATED',
                    $code,
                    $name,
                    $quantity,
                    implode(' | ', $fieldChanges)
                );
            }
            foreach ($staffChanges as $singleStaffChange) {
                $this->recordAssetLedger(
                    $id,
                    $concernId,
                    'STAFF CHANGED',
                    $code,
                    $name,
                    $quantity,
                    $singleStaffChange,
                    substr($staffChangeReason, 0, 255)
                );
            }
            DB::commit();
            $this->flash('success', "Asset '{$name}' updated successfully.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to update asset: ' . $e->getMessage());
        }

        $this->redirect('/admin/assets');
    }

    public function updateAssetCategory(): void {
        $this->validateCsrf();
        $this->ensureAssetCategorySchema();
        $category = trim((string)($_POST['category'] ?? ''));
        $newCategory = trim((string)($_POST['new_category'] ?? ''));

        if ($category === '' || $newCategory === '' || strlen($newCategory) > 100) {
            $this->flash('error', 'Enter a category name of 1 to 100 characters.');
            $this->redirect('/admin/assets');
            return;
        }

        try {
            DB::beginTransaction();
            $existing = DB::fetch(
                "SELECT id FROM asset_categories WHERE name = ? AND is_active = 1 FOR UPDATE",
                [$category]
            );
            if (!$existing) {
                throw new \RuntimeException('The selected asset category no longer exists.');
            }
            if (DB::fetchValue(
                "SELECT id FROM asset_categories WHERE name = ? AND id <> ? LIMIT 1",
                [$newCategory, (int)$existing['id']]
            )) {
                throw new \RuntimeException('An asset category with that name already exists.');
            }

            DB::query("UPDATE asset_categories SET name = ? WHERE id = ?", [$newCategory, (int)$existing['id']]);
            DB::query("UPDATE assets SET category = ? WHERE TRIM(category) = ?", [$newCategory, $category]);
            DB::commit();
            $this->flash('success', "Asset category '{$category}' renamed to '{$newCategory}'.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to rename asset category: ' . $e->getMessage());
        }

        $this->redirect('/admin/assets');
    }

    public function deleteAssetCategory(): void {
        $this->validateCsrf();
        $this->ensureAssetCategorySchema();
        $category = trim((string)($_POST['category'] ?? ''));
        if ($category === '') {
            $this->flash('error', 'Select a valid asset category to delete.');
            $this->redirect('/admin/assets');
            return;
        }

        try {
            DB::beginTransaction();
            $existing = DB::fetch(
                "SELECT id FROM asset_categories WHERE name = ? AND is_active = 1 FOR UPDATE",
                [$category]
            );
            if (!$existing) {
                throw new \RuntimeException('The selected asset category no longer exists.');
            }

            DB::query("UPDATE assets SET category = NULL WHERE TRIM(category) = ?", [$category]);
            DB::query("UPDATE asset_categories SET is_active = 0 WHERE id = ?", [(int)$existing['id']]);
            DB::commit();
            $this->flash('success', "Asset category '{$category}' deleted. Assets were kept and their category cleared.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to delete asset category: ' . $e->getMessage());
        }

        $this->redirect('/admin/assets');
    }

    public function deleteAsset(): void {
        $this->validateCsrf();
        $this->ensureAssetCategorySchema();
        \App\Services\AssetTransferSchema::ensure();
        $id = (int)($_POST['id'] ?? 0);
        $isSuperAdmin = Auth::isSuperAdmin();
        $cid = Auth::concernId();

        try {
            DB::beginTransaction();
            $asset = ($isSuperAdmin && !$cid)
                ? DB::fetch("SELECT * FROM assets WHERE id = ? FOR UPDATE", [$id])
                : DB::fetch("SELECT * FROM assets WHERE id = ? AND concern_id = ? FOR UPDATE", [$id, $cid]);
            if (!$asset) {
                throw new \RuntimeException('Asset not found.');
            }

            $pendingTransfer = DB::fetchValue(
                "SELECT oai.id
                 FROM outward_asset_items oai
                 LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                 WHERE oai.asset_id = ? AND iai.id IS NULL
                 LIMIT 1",
                [$id]
            );
            if ($pendingTransfer) {
                throw new \RuntimeException('This asset has an outward transfer awaiting inward receipt. Receive the transfer before deleting or disposing of the asset.');
            }

            $hasTransferHistory = DB::fetchValue(
                "SELECT EXISTS (
                    SELECT 1 FROM outward_asset_items WHERE asset_id = ?
                    UNION ALL
                    SELECT 1 FROM inward_asset_items WHERE asset_id = ?
                )",
                [$id, $id]
            );
            if ($hasTransferHistory) {
                DB::query("UPDATE assets SET status = 'disposed' WHERE id = ?", [$id]);
                DB::query("UPDATE asset_unit_assignments SET status = 'disposed' WHERE asset_id = ?", [$id]);
                $this->recordAssetLedger(
                    $id,
                    $asset['concern_id'] !== null ? (int)$asset['concern_id'] : null,
                    'DISPOSED',
                    (string)$asset['asset_code'],
                    (string)$asset['name'],
                    max(1, (int)($asset['quantity'] ?? 1)),
                    'Asset marked as disposed (transfer history preserved).'
                );
                DB::commit();
                $this->flash('success', "Asset '{$asset['name']}' ({$asset['asset_code']}) has transfer history and was marked as disposed. Its transfer records were preserved.");
            } else {
                $this->recordAssetLedger(
                    $id,
                    $asset['concern_id'] !== null ? (int)$asset['concern_id'] : null,
                    'DELETED',
                    (string)$asset['asset_code'],
                    (string)$asset['name'],
                    max(1, (int)($asset['quantity'] ?? 1)),
                    'Asset deleted from register.'
                );
                DB::query("DELETE FROM asset_unit_assignments WHERE asset_id = ?", [$id]);
                DB::query("DELETE FROM assets WHERE id = ?", [$id]);
                DB::commit();
                $this->flash('success', "Asset '{$asset['name']}' ({$asset['asset_code']}) deleted successfully.");
            }
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            if ($e instanceof \RuntimeException && $e->getMessage() === 'Asset not found.') {
                $this->flash('error', $e->getMessage());
            } else {
                $this->flash('error', 'Failed to delete asset: ' . $e->getMessage());
            }
        }

        $this->redirect('/admin/assets');
    }

    public function updateAssetLabels(): void {
        $this->validateCsrf();
        $this->ensureAssetCategorySchema();
        $id = (int)($_POST['asset_id'] ?? 0);
        $isSuperAdmin = Auth::isSuperAdmin();
        $cid = Auth::concernId();
        $asset = ($isSuperAdmin && !$cid)
            ? DB::fetch("SELECT * FROM assets WHERE id = ?", [$id])
            : DB::fetch("SELECT * FROM assets WHERE id = ? AND concern_id = ?", [$id, $cid]);
        if (!$asset) {
            $this->flash('error', 'Asset not found.');
            $this->redirect('/admin/assets');
            return;
        }

        $newCode = strtoupper(trim((string)($_POST['asset_code'] ?? $asset['asset_code'])));
        $newName = trim((string)($_POST['name'] ?? $asset['name']));
        $newCategory = trim((string)($_POST['category'] ?? $asset['category']));
        $newLocation = trim((string)($_POST['location'] ?? $asset['location']));
        $newLabelConcern = trim((string)($_POST['label_concern_name'] ?? ''));
        if ($newLabelConcern === '') {
            $newLabelConcern = (string)DB::fetchValue("SELECT name FROM concerns WHERE id = ?", [(int)$asset['concern_id']]);
        }
        $unitLabels = is_array($_POST['unit_label'] ?? null) ? $_POST['unit_label'] : [];
        $printAfter = !empty($_POST['print_after_save']);

        try {
            if ($newCode === '' || $newName === '') {
                throw new \RuntimeException('Asset code and name are required for label regeneration.');
            }
            if ($newCode !== (string)$asset['asset_code']) {
                $rootId = (int)($asset['source_asset_id'] ?? 0) ?: $id;
                $dup = DB::fetchValue(
                    "SELECT id FROM assets WHERE asset_code = ? AND id <> ? AND id <> ? AND COALESCE(source_asset_id, 0) <> ? LIMIT 1",
                    [$newCode, $id, $rootId, $rootId]
                );
                if ($dup) {
                    throw new \RuntimeException("Asset code '{$newCode}' is already used by another asset.");
                }
            }
            DB::beginTransaction();
            $this->saveAssetCategoryOption($newCategory);
            DB::query(
                "UPDATE assets SET asset_code = ?, label_concern_name = ?, name = ?, category = ?, location = ? WHERE id = ?",
                [$newCode, $newLabelConcern !== '' ? $newLabelConcern : null, $newName, $newCategory, $newLocation, $id]
            );
            $rows = DB::fetchAll("SELECT id, unit_no, label_code FROM asset_unit_assignments WHERE asset_id = ? ORDER BY unit_no ASC", [$id]);
            $total = max(1, count($rows));
            foreach ($rows as $row) {
                $uNo = (int)$row['unit_no'];
                $postedLabel = trim((string)($unitLabels[(string)$uNo] ?? $unitLabels[$uNo] ?? ''));
                $finalLabel = $postedLabel !== '' ? substr($postedLabel, 0, 80) : "{$newCode} - {$uNo}/{$total}";
                DB::query("UPDATE asset_unit_assignments SET label_code = ? WHERE id = ?", [$finalLabel, (int)$row['id']]);
            }
            $this->recordAssetLedger(
                $id,
                $asset['concern_id'] !== null ? (int)$asset['concern_id'] : null,
                'LABEL REGENERATED',
                $newCode,
                $newName,
                max(1, (int)($asset['quantity'] ?? 1)),
                "Label details updated & regenerated ({$newCode} | {$newName})"
            );
            DB::commit();
            if ($printAfter) {
                $_SESSION['auto_print_asset_id'] = $id;
            }
            $this->flash('success', "Labels updated and regenerated for '{$newName}' ({$newCode}).");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to update labels: ' . $e->getMessage());
        }

        $this->redirect('/admin/assets');
    }

    public function assignAssetStaff(): void {
        $this->validateCsrf();
        $this->ensureAssetCategorySchema();
        $id = (int)($_POST['asset_id'] ?? 0);
        $isSuperAdmin = Auth::isSuperAdmin();
        $cid = Auth::concernId();
        $asset = ($isSuperAdmin && !$cid)
            ? DB::fetch("SELECT * FROM assets WHERE id = ?", [$id])
            : DB::fetch("SELECT * FROM assets WHERE id = ? AND concern_id = ?", [$id, $cid]);
        if (!$asset) {
            $this->flash('error', 'Asset not found.');
            $this->redirect('/admin/assets');
            return;
        }

        $quantity = max(1, (int)($asset['quantity'] ?? 1));
        $unitStaffInput = is_array($_POST['unit_staff'] ?? null) ? $_POST['unit_staff'] : [];
        try {
            DB::beginTransaction();
            $this->syncAssetUnitAssignments($id, (string)$asset['asset_code'], $quantity, $unitStaffInput, null, (string)$asset['status']);
            $assignedRows = DB::fetchAll(
                "SELECT label_code, staff_name FROM asset_unit_assignments WHERE asset_id = ? AND COALESCE(TRIM(staff_name), '') <> '' ORDER BY unit_no ASC",
                [$id]
            );
            $summary = !empty($assignedRows)
                ? implode(', ', array_map(static fn($r) => $r['label_code'] . ' -> ' . $r['staff_name'], $assignedRows))
                : 'All units unassigned';
            $this->recordAssetLedger(
                $id,
                $asset['concern_id'] !== null ? (int)$asset['concern_id'] : null,
                'STAFF ASSIGNED',
                (string)$asset['asset_code'],
                (string)$asset['name'],
                $quantity,
                $summary
            );
            DB::commit();
            $this->flash('success', "Staff assignments saved for '{$asset['name']}' ({$asset['asset_code']}).");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to save staff assignments: ' . $e->getMessage());
        }

        $this->redirect('/admin/assets');
    }

    private function resolveAssetUnitStatuses(array $input, int $quantity, string $fallback, array $existing = []): array {
        $allowedStatuses = ['active', 'maintenance', 'disposed'];
        $fallback = strtolower(trim($fallback));
        if (!in_array($fallback, $allowedStatuses, true)) {
            $fallback = 'active';
        }

        $statuses = [];
        for ($unitNo = 1; $unitNo <= max(1, $quantity); $unitNo++) {
            $rawStatus = array_key_exists((string)$unitNo, $input)
                ? $input[(string)$unitNo]
                : (array_key_exists($unitNo, $input) ? $input[$unitNo] : ($existing[$unitNo] ?? $fallback));
            $unitStatus = strtolower(trim((string)$rawStatus));
            if (!in_array($unitStatus, $allowedStatuses, true)) {
                throw new \RuntimeException("Select a valid status for asset unit {$unitNo}.");
            }
            $statuses[$unitNo] = $unitStatus;
        }

        return $statuses;
    }

    private function summarizeAssetUnitStatuses(array $unitStatuses): string {
        $uniqueStatuses = array_values(array_unique(array_values($unitStatuses)));
        if (count($uniqueStatuses) === 1 && in_array($uniqueStatuses[0], ['active', 'maintenance', 'disposed'], true)) {
            return $uniqueStatuses[0];
        }
        if (in_array('active', $uniqueStatuses, true)) {
            return 'active';
        }
        if (in_array('maintenance', $uniqueStatuses, true)) {
            return 'maintenance';
        }
        return 'disposed';
    }

    private function syncAssetUnitAssignments(
        int $assetId,
        string $assetCode,
        int $quantity,
        ?array $unitStaffMap = null,
        ?array $unitStatusMap = null,
        string $defaultStatus = 'active'
    ): void {
        $quantity = max(1, $quantity);
        $defaultStatus = strtolower(trim($defaultStatus));
        if (!in_array($defaultStatus, ['active', 'maintenance', 'disposed'], true)) {
            $defaultStatus = 'active';
        }
        $existingRows = DB::fetchAll("SELECT id, unit_no, label_code, staff_user_id, staff_name FROM asset_unit_assignments WHERE asset_id = ? ORDER BY unit_no ASC", [$assetId]);

        // If quantity was reduced, remove only trailing excess rows
        if (count($existingRows) > $quantity) {
            $toRemove = array_slice($existingRows, $quantity);
            $removeIds = array_map(static fn($r) => (int)$r['id'], $toRemove);
            if (!empty($removeIds)) {
                $ph = implode(',', array_fill(0, count($removeIds), '?'));
                DB::query("DELETE FROM asset_unit_assignments WHERE id IN ({$ph})", $removeIds);
            }
            $existingRows = array_slice($existingRows, 0, $quantity);
        }

        // Update staff on existing units without ever altering their immutable label_code
        $maxUnitNo = 0;
        foreach ($existingRows as $ex) {
            $u = (int)$ex['unit_no'];
            if ($u > $maxUnitNo) {
                $maxUnitNo = $u;
            }
            if ($unitStaffMap !== null && (array_key_exists((string)$u, $unitStaffMap) || array_key_exists($u, $unitStaffMap))) {
                $rawName = $unitStaffMap[(string)$u] ?? $unitStaffMap[$u] ?? '';
                $cleanName = substr(trim((string)$rawName), 0, 120);
                $staffId = null;
                $staffName = $cleanName !== '' ? $cleanName : null;
                DB::query(
                    "UPDATE asset_unit_assignments SET staff_user_id = ?, staff_name = ? WHERE id = ?",
                    [$staffId, $staffName, (int)$ex['id']]
                );
            }
            if ($unitStatusMap !== null && (array_key_exists((string)$u, $unitStatusMap) || array_key_exists($u, $unitStatusMap))) {
                $unitStatus = strtolower(trim((string)($unitStatusMap[(string)$u] ?? $unitStatusMap[$u])));
                if (!in_array($unitStatus, ['active', 'maintenance', 'disposed'], true)) {
                    throw new \RuntimeException("Select a valid status for asset unit {$u}.");
                }
                DB::query(
                    "UPDATE asset_unit_assignments SET status = ? WHERE id = ?",
                    [$unitStatus, (int)$ex['id']]
                );
            }
        }

        // Add new units if quantity increased beyond existing count
        $needed = $quantity - count($existingRows);
        for ($i = 1; $i <= $needed; $i++) {
            $u = $maxUnitNo + $i;
            $labelCode = "{$assetCode} - {$u}/" . max($quantity, $u);
            $staffId = null;
            $staffName = null;
            if ($unitStaffMap !== null && (array_key_exists((string)$u, $unitStaffMap) || array_key_exists($u, $unitStaffMap))) {
                $rawName = $unitStaffMap[(string)$u] ?? $unitStaffMap[$u] ?? '';
                $cleanName = substr(trim((string)$rawName), 0, 120);
                $staffName = $cleanName !== '' ? $cleanName : null;
            }
            $unitStatus = $unitStatusMap !== null
                ? strtolower(trim((string)($unitStatusMap[(string)$u] ?? $unitStatusMap[$u] ?? $defaultStatus)))
                : $defaultStatus;
            if (!in_array($unitStatus, ['active', 'maintenance', 'disposed'], true)) {
                throw new \RuntimeException("Select a valid status for asset unit {$u}.");
            }
            DB::query(
                "INSERT INTO asset_unit_assignments (asset_id, unit_no, label_code, staff_user_id, staff_name, status) VALUES (?, ?, ?, ?, ?, ?)",
                [$assetId, $u, $labelCode, $staffId, $staffName, $unitStatus]
            );
        }
    }

    private function recordAssetLedger(int $assetId, ?int $concernId, string $eventType, string $assetCode, string $assetName, int $quantity, string $details, ?string $reason = null): void {
        DB::query(
            "INSERT INTO asset_ledger (asset_id, concern_id, event_type, asset_code, asset_name, quantity, details, reason, performed_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$assetId, $concernId, $eventType, $assetCode, $assetName, max(1, $quantity), $details, $reason, Auth::id()]
        );
    }

    private function parseRequestedConcernIds(): array {
        if (!empty($_GET['concern_ids']) && is_array($_GET['concern_ids'])) {
            return array_values(array_unique(array_map('intval', array_filter($_GET['concern_ids']))));
        }
        if (!empty($_GET['concern_id'])) {
            if (is_array($_GET['concern_id'])) {
                return array_values(array_unique(array_map('intval', array_filter($_GET['concern_id']))));
            }
            $parts = explode(',', (string)$_GET['concern_id']);
            return array_values(array_unique(array_map('intval', array_filter($parts))));
        }
        return [];
    }

    public function exportCenter(): void {
        ModuleGuard::enforce('export_center', 'view');
        (new ExportController())->index(true);
    }

    public function exportCenterCounts(): void {
        ModuleGuard::enforce('export_center', 'view');
        (new ExportController())->ajaxConcernSummary(true);
    }

    public function previewExportCenter(): void {
        ModuleGuard::enforce('export_center', 'view');
        (new ExportController())->preview(true);
    }

    public function downloadExportCenter(): void {
        ModuleGuard::enforce('export_center', 'view');
        (new ExportController())->download(true);
    }

    public function exportReports(): void {
        ModuleGuard::enforce('admin_dashboard', 'export');
        $format            = strtolower(trim($_GET['format'] ?? 'excel'));
        $period            = trim($_GET['period'] ?? 'all');
        $singleDate        = trim($_GET['single_date'] ?? '');
        $fromDate          = trim($_GET['from_date'] ?? '');
        $toDate            = trim($_GET['to_date'] ?? '');

        // Resolve concern IDs (supports single ID, array of IDs, or comma-separated string)
        $selectedConcernIds = [];
        if (!empty($_GET['concern_ids']) && is_array($_GET['concern_ids'])) {
            $selectedConcernIds = array_values(array_unique(array_map('intval', array_filter($_GET['concern_ids']))));
        } elseif (!empty($_GET['concern_id'])) {
            if (is_array($_GET['concern_id'])) {
                $selectedConcernIds = array_values(array_unique(array_map('intval', array_filter($_GET['concern_id']))));
            } else {
                $parts = explode(',', (string)$_GET['concern_id']);
                $selectedConcernIds = array_values(array_unique(array_map('intval', array_filter($parts))));
            }
        }

        if (!Auth::isSuperAdmin()) {
            $userCid = Auth::concernId();
            if ($userCid) {
                $selectedConcernIds = [$userCid];
            }
        } elseif (empty($selectedConcernIds) && Auth::concernId()) {
            $selectedConcernIds = [(int)Auth::concernId()];
        }

        $range = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $salesDateFilter = "";
        $purchaseDateFilter = "";
        $salesDateParams = [];
        $purchaseDateParams = [];

        if (!empty($range['start_date']) && !empty($range['end_date'])) {
            $salesDateFilter = " AND si.invoice_date >= ? AND si.invoice_date <= ?";
            $salesDateParams = [$range['start_date'], $range['end_date']];
            $purchaseDateFilter = " AND pb.bill_date >= ? AND pb.bill_date <= ?";
            $purchaseDateParams = [$range['start_date'], $range['end_date']];
        }

        $concernWhere = "";
        $concernParams = [];
        $targetConcern = null;
        $selectedConcernsList = [];

        if (!empty($selectedConcernIds)) {
            $placeholders = implode(',', array_fill(0, count($selectedConcernIds), '?'));
            $concernWhere = " WHERE c.id IN ({$placeholders}) ";
            $concernParams = $selectedConcernIds;

            if (count($selectedConcernIds) === 1) {
                $targetConcern = DB::fetch("SELECT name, code FROM concerns WHERE id = ?", [$selectedConcernIds[0]]);
            } else {
                $selectedConcernsList = DB::fetchAll("SELECT name, code FROM concerns WHERE id IN ({$placeholders}) ORDER BY name ASC", $selectedConcernIds);
            }
        }

        $statsParams = array_merge($salesDateParams, $purchaseDateParams, $concernParams);
        $stats = DB::fetchAll(
            "SELECT c.id, c.code, c.name,
                    COALESCE(v_agg.total_variants, 0) AS total_variants,
                    COALESCE(s_agg.total_stock_qty, 0) AS total_stock_qty,
                    COALESCE(s_agg.stock_valuation, 0) AS stock_valuation,
                    COALESCE(si_agg.total_sales, 0) AS total_sales,
                    COALESCE(pb_agg.total_purchases, 0) AS total_purchases
             FROM concerns c
             LEFT JOIN (
                 SELECT concern_id, COUNT(*) AS total_variants
                 FROM variants
                 GROUP BY concern_id
             ) v_agg ON v_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT s.concern_id,
                        COALESCE(SUM(s.qty), 0) AS total_stock_qty,
                        COALESCE(SUM(s.qty * v.price), 0) AS stock_valuation
                 FROM stocks s
                 JOIN variants v ON s.variant_id = v.id
                 GROUP BY s.concern_id
             ) s_agg ON s_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT si.concern_id, COALESCE(SUM(si.net_amount), 0) AS total_sales
                 FROM sales_invoices si
                 WHERE si.voided_at IS NULL {$salesDateFilter}
                 GROUP BY si.concern_id
             ) si_agg ON si_agg.concern_id = c.id
             LEFT JOIN (
                 SELECT pb.concern_id, COALESCE(SUM(pb.net_amount), 0) AS total_purchases
                 FROM purchase_bills pb
                 WHERE 1=1 {$purchaseDateFilter}
                 GROUP BY pb.concern_id
             ) pb_agg ON pb_agg.concern_id = c.id
             {$concernWhere}
             ORDER BY c.id ASC",
            $statsParams
        );

        $headers = [
            '#', 'Concern Code', 'Concern Name', 'Variants Cataloged', 'Stock Qty In Hand',
            'Live Inventory Valuation (₹)', 'Gross Purchases in Period (₹)', 'Gross Sales in Period (₹)'
        ];

        $exportData = [];
        $grandStockQty = 0;
        $grandValuation = 0.00;
        $grandPurchases = 0.00;
        $grandSales = 0.00;
        $sl = 1;

        foreach ($stats as $cs) {
            $stockQty = (float)$cs['total_stock_qty'];
            $val = (float)$cs['stock_valuation'];
            $purch = (float)$cs['total_purchases'];
            $sales = (float)$cs['total_sales'];

            $grandStockQty += $stockQty;
            $grandValuation += $val;
            $grandPurchases += $purch;
            $grandSales += $sales;

            $exportData[] = [
                $sl++,
                $cs['code'],
                $cs['name'],
                number_format($cs['total_variants']) . ' items',
                number_format($stockQty, 2),
                '₹' . number_format($val, 2),
                '₹' . number_format($purch, 2),
                '₹' . number_format($sales, 2)
            ];
        }

        if ($targetConcern) {
            $scopeLabel = "Concern: {$targetConcern['name']} ({$targetConcern['code']})";
            $reportTitle = "Performance Report - {$targetConcern['name']}";
            $cleanCode = preg_replace('/[^a-zA-Z0-9_-]/', '_', $targetConcern['code']);
            $prefixFileName = 'Report_' . $cleanCode . '_';
        } elseif (!empty($selectedConcernsList)) {
            $codes = array_column($selectedConcernsList, 'code');
            $scopeLabel = "Selected Concerns (" . count($selectedConcernsList) . "): " . implode(', ', $codes);
            $reportTitle = "Multi-Concern Performance Report (" . count($selectedConcernsList) . " Selected Concerns)";
            $prefixFileName = 'Performance_Report_' . implode('_', array_slice($codes, 0, 3)) . '_';
        } else {
            $scopeLabel = 'Consolidated All Registered Concerns';
            $reportTitle = 'Consolidated Multi-Concern Performance Report';
            $prefixFileName = 'Consolidated_Performance_Report_';
        }

        $totalsRow = [
            'TOTAL CONSOLIDATED', '', count($exportData) . ' Concern(s)', '', number_format($grandStockQty, 2),
            '₹' . number_format($grandValuation, 2), '₹' . number_format($grandPurchases, 2), '₹' . number_format($grandSales, 2)
        ];

        $metadata = [
            'Scope'        => $scopeLabel,
            'Period Scope' => $range['label'],
            'Generated By' => Auth::user()['name'] ?? 'Super Administrator',
        ];

        $cleanPeriodName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $range['period']);
        $filename = $prefixFileName . $cleanPeriodName . '_' . date('Ymd_His');

        if ($format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            \App\Services\ExportService::downloadExcel($filename, $reportTitle, $metadata, $headers, $exportData, $totalsRow);
        } elseif ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView($reportTitle, $metadata, $headers, $exportData, $totalsRow);
        } else {
            \App\Services\ExportService::downloadCsv($filename, $headers, $exportData, $totalsRow);
        }
        exit;
    }

    public function exportConcerns(): void {
        ModuleGuard::enforce('admin_concerns', 'export');
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT c.*, 
                       (SELECT COUNT(*) 
                        FROM concern_modules cm 
                        JOIN modules m ON cm.module_id = m.id 
                        WHERE cm.concern_id = c.id 
                          AND cm.enabled = 1 
                          AND m.code != 'concern_dashboard' 
                          AND m.is_super_admin_only = 0 
                          AND m.code != 'cash') AS active_modules_count,
                       (SELECT COUNT(*) FROM users u WHERE u.concern_id = c.id) AS users_count,
                       (SELECT COUNT(*) FROM variants v WHERE v.concern_id = c.id) AS variants_count
                FROM concerns c";
        $params = [];
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $sql .= " WHERE DATE(c.created_at) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        $sql .= " ORDER BY c.id DESC";
        $concerns = DB::fetchAll($sql, $params);

        $headers = [
            'Concern Code', 'Business Name', 'GSTIN', 'Phone', 'Email', 
            'Active Modules', 'Assigned Users', 'Total Products', 'Status', 'Registered Date'
        ];

        $rows = [];
        foreach ($concerns as $c) {
            $rows[] = [
                $c['code'],
                $c['name'],
                $c['gstin'] ?: '-',
                $c['phone'] ?: '-',
                $c['email'] ?: '-',
                (int)$c['active_modules_count'],
                (int)$c['users_count'],
                (int)$c['variants_count'],
                strtoupper($c['status'] ?? 'ACTIVE'),
                date('d M Y', strtotime($c['created_at']))
            ];
        }

        $totals = ['Total Registered Concerns: ' . count($concerns), '', '', '', '', '', '', '', '', ''];
        $metadata = [
            'Report Title' => 'Registered Enterprise Concerns & Tenant Directory',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Tenants' => count($concerns)
        ];

        $filename = 'concerns_directory_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Enterprise Concerns Directory Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Enterprise Concerns Directory Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function downloadConcernDossier(): void {
        ModuleGuard::enforce('admin_concerns', 'view');
        $id = (int)($_GET['id'] ?? 0);
        $format = strtolower(trim($_GET['format'] ?? 'pdf'));

        $concern = DB::fetch("SELECT * FROM concerns WHERE id = ?", [$id]);
        if (!$concern) {
            $this->flash('error', 'Concern not found for dossier generation.');
            $this->redirect('/admin/concerns');
            return;
        }

        // 1. Fetch Primary Admin User
        $adminUser = DB::fetch(
            "SELECT u.name, u.email, u.phone, u.status, u.created_at, r.name as role_name
             FROM users u
             LEFT JOIN roles r ON u.role_id = r.id
             WHERE u.concern_id = ?
             ORDER BY u.id ASC LIMIT 1",
            [$id]
        );

        // 2. Fetch Modules with enabled status
        $modules = DB::fetchAll(
            "SELECT m.id, m.code, m.name, m.group_name, m.icon, COALESCE(cm.enabled, 0) as enabled
             FROM modules m
             LEFT JOIN concern_modules cm ON m.id = cm.module_id AND cm.concern_id = ?
             WHERE m.is_super_admin_only = 0
             ORDER BY m.sort_order ASC",
            [$id]
        );

        // 3. Fetch Document Series
        $docSeries = DB::fetchAll(
            "SELECT doc_type, prefix, next_no FROM doc_series WHERE concern_id = ? ORDER BY doc_type ASC",
            [$id]
        );

        // 4. Fetch Cash Accounts
        $cashAccounts = DB::fetchAll(
            "SELECT name, account_type, balance FROM cash_accounts WHERE concern_id = ? ORDER BY id ASC",
            [$id]
        );

        // 5. Fetch Categories
        $categories = DB::fetchAll(
            "SELECT c.name as category_name, s.name as subcategory_name
             FROM categories c
             LEFT JOIN subcategories s ON c.id = s.category_id
             WHERE c.concern_id = ?
             ORDER BY c.id ASC",
            [$id]
        );

        if ($format === 'pdf') {
            $this->renderConcernDossierPdf($concern, $adminUser, $modules, $docSeries, $cashAccounts, $categories);
            return;
        }

        $activeModulesCount = 0;
        foreach ($modules as $m) {
            if (!empty($m['enabled'])) {
                $activeModulesCount++;
            }
        }

        $headers = ['Section', 'Attribute / Parameter', 'Configured Value', 'System Provisioning Status'];
        $rows = [
            ['1. Concern Business Profile', 'Concern Business Legal Name', $concern['name'], 'CONFIRMED'],
            ['1. Concern Business Profile', 'Concern Reference Code', $concern['code'], 'SYSTEM ALLOCATED'],
            ['1. Concern Business Profile', 'GSTIN / Tax Registration', $concern['gstin'] ?: 'Unregistered / Exempted', $concern['gstin'] ? 'REGISTERED' : 'UNREGISTERED'],
            ['1. Concern Business Profile', 'Primary Contact Phone', $concern['phone'] ?: 'Not specified', '-'],
            ['1. Concern Business Profile', 'Corporate Email', $concern['email'] ?: 'Not specified', '-'],
            ['1. Concern Business Profile', 'Registered Business Address', $concern['address'] ?: 'Not specified', '-'],
            ['1. Concern Business Profile', 'Concern Operating Status', strtoupper($concern['status']), strtoupper($concern['status'])],
            ['1. Concern Business Profile', 'Creation & Provisioning Timestamp', date('d M Y, h:i A', strtotime($concern['created_at'])), 'AUDITED'],

            ['2. Initial Tenant Admin Account', 'Administrator Full Name', $adminUser['name'] ?? 'Not Provisioned', 'ACTIVE'],
            ['2. Initial Tenant Admin Account', 'Admin Login Email', $adminUser['email'] ?? 'Not Provisioned', 'CREDENTIAL SEEDED'],
            ['2. Initial Tenant Admin Account', 'Admin Contact Phone', $adminUser['phone'] ?? '-', '-'],
            ['2. Initial Tenant Admin Account', 'Assigned Security Role', $adminUser['role_name'] ?? 'Concern Administrator', 'SUPER PRIVILEGED'],
            ['2. Initial Tenant Admin Account', 'Tenant Sign-in URL', \App\Core\Controller::url('/login'), 'ONLINE'],

            ['3. Baseline Document Series', 'Total Series Initialized', count($docSeries) . ' Series Configured', 'ACTIVE'],
        ];

        foreach ($docSeries as $ds) {
            $rows[] = [
                '3. Baseline Document Series',
                'Series: ' . $ds['doc_type'],
                'Prefix: ' . $ds['prefix'] . ' (Starts at #' . $ds['next_no'] . ')',
                'INITIALIZED'
            ];
        }

        foreach ($cashAccounts as $ca) {
            $rows[] = [
                '4. Seeded Financial Accounts',
                $ca['name'] . ' (' . ucfirst($ca['account_type']) . ')',
                'Initial Balance: ₹' . number_format((float)$ca['balance'], 2),
                'OPEN'
            ];
        }

        foreach ($categories as $cat) {
            $rows[] = [
                '5. Master Inventory Classification',
                $cat['category_name'],
                'Subcategory: ' . ($cat['subcategory_name'] ?? 'Default'),
                'SEEDED'
            ];
        }

        foreach ($modules as $mod) {
            $isEn = !empty($mod['enabled']);
            $rows[] = [
                '6. Module Entitlements (' . $mod['group_name'] . ')',
                $mod['name'] . ' [' . $mod['code'] . ']',
                $mod['group_name'] . ' Functional Unit',
                $isEn ? 'PROVISIONED & ACTIVE' : 'RESTRICTED / DISABLED'
            ];
        }

        $metadata = [
            'Dossier Type' => 'Business Unit Creation & Tenant Provisioning Dossier',
            'Concern Code' => $concern['code'],
            'Business Name' => $concern['name'],
            'GSTIN' => $concern['gstin'] ?: 'Unregistered',
            'Tenant Admin' => ($adminUser['name'] ?? '-') . ' (' . ($adminUser['email'] ?? '-') . ')',
            'Provisioned Modules' => $activeModulesCount . ' of ' . count($modules) . ' Modules Active',
            'Dossier Generated' => date('d M Y, h:i A'),
        ];

        $totals = ['Total Modules Evaluated: ' . count($modules), $activeModulesCount . ' Provisioned & Active', '', ''];
        $cleanCode = preg_replace('/[^a-zA-Z0-9]+/', '_', $concern['code']);
        $filename = 'concern_creation_dossier_' . strtolower($cleanCode) . '_' . date('Ymd_His');

        if ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Concern Creation & Tenant Provisioning Dossier: ' . $concern['name'], $metadata, $headers, $rows, $totals);
        }
    }

    private function renderConcernDossierPdf(array $concern, ?array $adminUser, array $modules, array $docSeries, array $cashAccounts, array $categories): void {
        $activeModulesCount = 0;
        $groupedModules = [];
        foreach ($modules as $m) {
            if (!empty($m['enabled'])) {
                $activeModulesCount++;
            }
            $grp = $m['code'] === 'catalog_mapping' ? 'Purchase' : $m['group_name'];
            $groupedModules[$grp][] = $m;
        }

        $dossierRef = 'DOS-' . preg_replace('/[^A-Z0-9]/', '', strtoupper($concern['code'])) . '-' . date('Ymd');
        $backUrl = \App\Core\Controller::url('/admin/concerns');
        $excelUrl = \App\Core\Controller::url('/admin/concerns/download?id=' . $concern['id'] . '&format=excel');
        $csvUrl = \App\Core\Controller::url('/admin/concerns/download?id=' . $concern['id'] . '&format=csv');
        $loginUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . \App\Core\Controller::url('/login');
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title><?= htmlspecialchars($concern['name']) ?> (<?= htmlspecialchars($concern['code']) ?>) - Concern Creation Dossier</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
            <style>
                @page {
                    size: A4 portrait;
                    margin: 10mm 12mm 12mm 12mm;
                }
                body {
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                    background: #f1f5f9;
                    color: #0f172a;
                    font-size: 12px;
                    line-height: 1.5;
                }
                .dossier-wrapper {
                    max-width: 900px;
                    margin: 20px auto 40px auto;
                    background: #ffffff;
                    padding: 36px 42px;
                    border-radius: 14px;
                    box-shadow: 0 10px 25px -5px rgba(0,0,0,0.08), 0 8px 10px -6px rgba(0,0,0,0.04);
                    border: 1px solid #e2e8f0;
                }
                .action-bar {
                    background: #0f172a;
                    color: #ffffff;
                    padding: 14px 24px;
                    border-radius: 12px;
                    margin-bottom: 24px;
                    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
                }
                .dossier-header {
                    border-bottom: 2px solid #2563eb;
                    padding-bottom: 18px;
                    margin-bottom: 22px;
                }
                .section-header {
                    background: #f8fafc;
                    border-left: 4px solid #2563eb;
                    padding: 8px 14px;
                    font-weight: 700;
                    font-size: 12.5px;
                    color: #1e3a8a;
                    margin-bottom: 12px;
                    margin-top: 18px;
                    border-radius: 0 6px 6px 0;
                }
                .prop-label {
                    color: #64748b;
                    font-size: 11px;
                    font-weight: 600;
                    text-transform: uppercase;
                    letter-spacing: 0.04em;
                    margin-bottom: 2px;
                }
                .prop-value {
                    color: #0f172a;
                    font-weight: 600;
                    font-size: 12.5px;
                }
                .table-dossier th {
                    background: #1e293b !important;
                    color: #ffffff !important;
                    font-size: 10.5px;
                    font-weight: 600;
                    text-transform: uppercase;
                    letter-spacing: 0.04em;
                    padding: 7px 10px !important;
                }
                .table-dossier td {
                    padding: 6px 10px !important;
                    font-size: 11.5px;
                    border-color: #e2e8f0 !important;
                    vertical-align: middle;
                }
                .sign-box {
                    border: 1px dashed #94a3b8;
                    border-radius: 8px;
                    padding: 16px;
                    min-height: 110px;
                    background: #fafafa;
                }
                @media print {
                    body {
                        background: #ffffff !important;
                    }
                    .dossier-wrapper {
                        box-shadow: none !important;
                        padding: 0 !important;
                        margin: 0 !important;
                        max-width: 100% !important;
                        border: none !important;
                    }
                    .no-print {
                        display: none !important;
                    }
                }
            </style>
        </head>
        <body>
            <div class="dossier-wrapper">
                <!-- Action Toolbar for Browser Screen -->
                <div class="no-print action-bar d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                        <div style="width: 40px; height: 40px; border-radius: 8px; background: rgba(37,99,235,0.2); display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                            <i class="bi bi-file-earmark-lock text-info"></i>
                        </div>
                        <div>
                            <div class="fw-bold fs-6">Concern Creation Dossier Ready</div>
                            <div class="small text-light text-opacity-75">Print to PDF, export to Excel, or save for tenant onboarding records.</div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-sm btn-outline-light px-3">
                            <i class="bi bi-arrow-left me-1"></i> Back
                        </a>
                        <a href="<?= htmlspecialchars($excelUrl) ?>" class="btn btn-sm btn-success px-3 fw-semibold">
                            <i class="bi bi-file-earmark-excel me-1"></i> Download Excel
                        </a>
                        <a href="<?= htmlspecialchars($csvUrl) ?>" class="btn btn-sm btn-secondary px-3 fw-semibold">
                            <i class="bi bi-file-earmark-text me-1"></i> Download CSV
                        </a>
                        <button type="button" class="btn btn-sm btn-primary px-4 fw-bold shadow-sm" onclick="window.print()" style="background: #2563eb; border: none;">
                            <i class="bi bi-printer me-1"></i> Print / Save as PDF
                        </button>
                    </div>
                </div>

                <!-- Document Header -->
                <div class="dossier-header d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-uppercase tracking-wider small fw-bold text-primary mb-1">
                            <i class="bi bi-shield-check me-1"></i> GRM Inventory
                        </div>
                        <h3 class="fw-bold text-dark mb-1">Concern Creation & Onboarding Dossier</h3>
                        <p class="text-muted small mb-0">Official Business Unit Provisioning Certificate & Tenant Configuration Record</p>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-dark font-monospace fs-6 px-3 py-2"><?= htmlspecialchars($concern['code']) ?></span>
                        <div class="small text-muted mt-1">Ref: <span class="font-monospace text-dark fw-semibold"><?= htmlspecialchars($dossierRef) ?></span></div>
                        <div class="small text-muted">Created: <?= date('d M Y, h:i A', strtotime($concern['created_at'])) ?></div>
                    </div>
                </div>

                <!-- Section 1: Business Unit Profile -->
                <div class="section-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-building me-2"></i> 1. Legal Entity & Business Profile</span>
                    <span class="badge <?= $concern['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?> text-uppercase"><?= htmlspecialchars($concern['status']) ?></span>
                </div>
                <div class="card border rounded-3 p-3 mb-3 bg-white">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <div class="prop-label">Business Legal Name</div>
                            <div class="prop-value fs-6 text-primary"><?= htmlspecialchars($concern['name']) ?></div>
                        </div>
                        <div class="col-md-5">
                            <div class="prop-label">Concern System Code</div>
                            <div class="prop-value font-monospace"><?= htmlspecialchars($concern['code']) ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="prop-label">GSTIN / Tax ID</div>
                            <div class="prop-value font-monospace"><?= htmlspecialchars($concern['gstin'] ?: 'Unregistered / Exempt') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="prop-label">Primary Contact Phone</div>
                            <div class="prop-value"><?= htmlspecialchars($concern['phone'] ?: 'Not specified') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="prop-label">Corporate Email</div>
                            <div class="prop-value"><?= htmlspecialchars($concern['email'] ?: 'Not specified') ?></div>
                        </div>
                        <div class="col-12">
                            <div class="prop-label">Registered Business Address</div>
                            <div class="prop-value text-secondary fw-normal"><?= htmlspecialchars($concern['address'] ?: 'No physical address specified') ?></div>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Tenant Admin Account -->
                <div class="section-header">
                    <i class="bi bi-person-badge me-2"></i> 2. Initial Tenant Administrator Credentials & Access
                </div>
                <div class="card border rounded-3 p-3 mb-3 bg-white">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="prop-label">Designated Administrator</div>
                            <div class="prop-value text-dark"><?= htmlspecialchars($adminUser['name'] ?? 'Not Provisioned') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="prop-label">Login Email Address</div>
                            <div class="prop-value font-monospace text-primary"><?= htmlspecialchars($adminUser['email'] ?? 'Not Provisioned') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="prop-label">Security Role</div>
                            <div class="prop-value"><?= htmlspecialchars($adminUser['role_name'] ?? 'Concern Administrator') ?></div>
                        </div>
                        <div class="col-md-8">
                            <div class="prop-label">Tenant Login Portal URL</div>
                            <div class="prop-value font-monospace small text-muted"><?= htmlspecialchars($loginUrl) ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="prop-label">Credential Status</div>
                            <div class="prop-value text-success"><i class="bi bi-check-circle-fill me-1"></i> Provisioned (bcrypt)</div>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Module Licensing Matrix -->
                <div class="section-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-grid-3x3-gap me-2"></i> 3. Module Licensing & Feature Provisioning Matrix</span>
                    <span class="badge bg-primary"><?= $activeModulesCount ?> / <?= count($modules) ?> Active</span>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered table-dossier mb-0">
                        <thead>
                            <tr>
                                <th style="width: 22%;">Functional Group</th>
                                <th style="width: 38%;">Module Name</th>
                                <th style="width: 20%;">Identifier Code</th>
                                <th style="width: 20%; text-align: center;">Provisioning Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($groupedModules as $grp => $mods): ?>
                                <?php foreach ($mods as $idx => $m): ?>
                                    <tr>
                                        <?php if ($idx === 0): ?>
                                            <td rowspan="<?= count($mods) ?>" class="fw-bold bg-light align-middle text-dark">
                                                <?= htmlspecialchars($grp) ?>
                                            </td>
                                        <?php endif; ?>
                                        <td>
                                            <i class="bi <?= htmlspecialchars($m['icon']) ?> text-muted me-1"></i>
                                            <?= htmlspecialchars($m['name']) ?>
                                        </td>
                                        <td class="font-monospace text-muted small"><?= htmlspecialchars($m['code']) ?></td>
                                        <td class="text-center">
                                            <?php if (!empty($m['enabled'])): ?>
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1">
                                                    <i class="bi bi-check-circle-fill me-1"></i> PROVISIONED
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary border px-2 py-1">
                                                    <i class="bi bi-slash-circle me-1"></i> RESTRICTED
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Section 4: Document Series & Baseline Financial Setup -->
                <div class="section-header">
                    <i class="bi bi-receipt me-2"></i> 4. Baseline Document Series & Initial Master Setup
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="card border rounded-3 p-3 h-100 bg-white">
                            <h6 class="fw-bold text-dark mb-2 small"><i class="bi bi-123 text-primary me-1"></i> Document Numbering Series</h6>
                            <table class="table table-sm table-borderless small mb-0">
                                <thead>
                                    <tr class="text-muted border-bottom">
                                        <th>Series Type</th>
                                        <th>Prefix Pattern</th>
                                        <th class="text-end">Next No</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($docSeries as $ds): ?>
                                        <tr>
                                            <td class="fw-semibold text-dark"><?= htmlspecialchars($ds['doc_type']) ?></td>
                                            <td class="font-monospace text-muted"><?= htmlspecialchars($ds['prefix']) ?></td>
                                            <td class="font-monospace text-end text-primary">#<?= (int)$ds['next_no'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card border rounded-3 p-3 h-100 bg-white">
                            <h6 class="fw-bold text-dark mb-2 small"><i class="bi bi-wallet2 text-success me-1"></i> Seeded Financial & Master Setup</h6>
                            <div class="mb-3">
                                <div class="prop-label">Initial Cash Drawer</div>
                                <?php if (!empty($cashAccounts)): ?>
                                    <?php foreach ($cashAccounts as $ca): ?>
                                        <div class="prop-value small text-dark d-flex justify-content-between">
                                            <span><?= htmlspecialchars($ca['name']) ?> (<?= htmlspecialchars(ucfirst($ca['account_type'])) ?>)</span>
                                            <span class="font-monospace text-success">₹<?= number_format((float)$ca['balance'], 2) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-muted small">Main Cash Drawer provisioned</div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <div class="prop-label">Master Raw Material Classification</div>
                                <?php if (!empty($categories)): ?>
                                    <?php foreach ($categories as $cat): ?>
                                        <div class="prop-value small text-dark">
                                            <i class="bi bi-tag text-muted me-1"></i> <?= htmlspecialchars($cat['category_name']) ?>
                                            <span class="badge bg-light text-secondary border ms-1"><?= htmlspecialchars($cat['subcategory_name'] ?? 'Default') ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-muted small">General Raw Materials (Default)</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 5: Authorization & Handover Sign-off -->
                <div class="section-header">
                    <i class="bi bi-pen me-2"></i> 5. Enterprise Verification, Authorization & Handover Sign-off
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="sign-box d-flex flex-column justify-content-between">
                            <div>
                                <div class="prop-label">Provisioned & Authorized By</div>
                                <div class="fw-bold text-dark mt-1">Enterprise Super Administrator</div>
                                <div class="small text-muted">GRM Inventory Central Management</div>
                            </div>
                            <div class="pt-4 border-top mt-3 d-flex justify-content-between small text-muted">
                                <span>Signature: ______________________</span>
                                <span>Date: <?= date('d M Y') ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="sign-box d-flex flex-column justify-content-between">
                            <div>
                                <div class="prop-label">Received & Accepted By</div>
                                <div class="fw-bold text-dark mt-1"><?= htmlspecialchars($adminUser['name'] ?? $concern['name']) ?></div>
                                <div class="small text-muted">Authorized Concern Signatory & Administrator</div>
                            </div>
                            <div class="pt-4 border-top mt-3 d-flex justify-content-between small text-muted">
                                <span>Signature: ______________________</span>
                                <span>Seal / Date: _________________</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Document Footer Note -->
                <div class="border-top pt-3 text-center text-muted small">
                    <span>GRM Inventory &bull; Confidential Business Unit Provisioning Dossier &bull; Generated <?= date('d M Y, h:i A') ?></span>
                </div>
            </div>
        </body>
        </html>
        <?php
        if (php_sapi_name() !== 'cli') {
            exit;
        }
    }

    public function downloadConcernTemplate(): void {
        ModuleGuard::enforce('admin_concerns', 'view');
        $format = strtolower(trim($_GET['format'] ?? 'excel'));

        $headers = [
            'Concern Legal Name *',
            'Code Prefix (2-5 Uppercase Chars)',
            'GSTIN (15 Alphanumeric)',
            'Primary Phone *',
            'Corporate Email',
            'Registered Business Address',
            'Admin Full Name *',
            'Admin Login Email *',
            'Admin Initial Password *',
            'Initial Cash Account Name',
            'Master Raw Material Category',
            'Assigned Module Codes (Comma-separated or ALL)'
        ];

        $sampleRow1 = [
            'Apex Apparel Mills',
            'APEX',
            '33AAAAA0000A1Z5',
            '9876543210',
            'info@apexapparel.com',
            'Plot 45, SIPCOT Industrial Park, Tirupur - 641603',
            'Rajesh Sharma',
            'admin@apexapparel.com',
            'ApexSecure#2026',
            'Main Cash Drawer',
            'General Raw Materials',
            'ALL'
        ];

        $sampleRow2 = [
            'Sundaram Spinning Co',
            'SSC',
            '33BBBBB1111B2Z6',
            '9842100055',
            'admin@sundaramspinning.com',
            '12 Weavers Colony, Coimbatore - 641001',
            'Suresh Kumar',
            'suresh@sundaram.com',
            'SpinMaster@2026',
            'Main Cash Drawer',
            'General Raw Materials',
            'purchase_billing, purchase_stocks, catalog_mapping, stocks, inward'
        ];

        $blankTemplateRow = [
            '[Enter Business Legal Name]',
            '[e.g. GRM]',
            '[15-digit GSTIN or leave blank]',
            '[10 to 15 digits]',
            '[Email address or leave blank]',
            '[Full street address]',
            '[Administrator Name]',
            '[Unique Admin Email]',
            '[Minimum 8 chars with letter & number]',
            'Main Cash Drawer',
            'General Raw Materials',
            'ALL'
        ];

        $allModules = DB::fetchAll("SELECT code, name, group_name FROM modules WHERE is_super_admin_only = 0 ORDER BY sort_order ASC");
        $moduleListStr = implode(', ', array_column($allModules, 'code'));

        $rows = [
            $sampleRow1,
            $sampleRow2,
            $blankTemplateRow,
            ['', '', '', '', '', '', '', '', '', '', '', ''],
            ['--- MODULE CODE REFERENCE DIRECTORY ---', '', '', '', '', '', '', '', '', '', '', ''],
            ['Specify individual module codes separated by comma or specify ALL to grant all modules.', '', '', '', '', '', '', '', '', '', '', ''],
            ['All Available Module Codes:', $moduleListStr, '', '', '', '', '', '', '', '', '', '']
        ];

        foreach ($allModules as $mod) {
            $rows[] = [
                'Module Code: ' . $mod['code'],
                'Name: ' . $mod['name'],
                'Functional Group: ' . $mod['group_name'],
                'Valid input for Assigned Module Codes column',
                '', '', '', '', '', '', '', ''
            ];
        }

        $metadata = [
            'Template' => 'GRM Inventory - Concern Creation & Tenant Onboarding Specification Sheet',
            'Purpose' => 'Offline concern setup data collection, drafting and onboarding specification',
            'Instructions' => 'Fill the required fields marked with *. For Assigned Module Codes, enter ALL or comma-separated module codes from the directory below.',
            'Available Modules Count' => count($allModules) . ' Modules available for provisioning',
            'Generated On' => date('d M Y, h:i A')
        ];

        $totals = ['Module Codes Available: ' . count($allModules), 'Ready for Super Admin Provisioning', '', '', '', '', '', '', '', '', '', ''];
        $filename = 'concern_creation_template_' . date('Ymd_His');

        if ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, array_slice($rows, 0, 3), []);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'GRM Inventory - Concern Creation Onboarding Template', $metadata, $headers, $rows, $totals);
        }
    }

    public function exportAssets(): void {
        \App\Services\AssetTransferSchema::ensure();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT a.*, c.name AS concern_name 
                FROM assets a
                LEFT JOIN concerns c ON a.concern_id = c.id";
        $params = [];
        $whereClauses = [];
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $whereClauses[] = "DATE(COALESCE(a.purchase_date, a.created_at)) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        $exportCid = Auth::exportConcernId();
        if ($exportCid) {
            $whereClauses[] = "a.concern_id = ?";
            $params[] = $exportCid;
            $whereClauses[] = "NOT EXISTS (
                SELECT 1
                FROM outward_asset_items pending_oai
                LEFT JOIN inward_asset_items pending_iai ON pending_iai.outward_asset_item_id = pending_oai.id
                WHERE pending_oai.asset_id = a.id AND pending_iai.id IS NULL AND COALESCE(pending_oai.is_partial, 0) = 0
            )";
        } elseif (!Auth::isSuperAdmin()) {
            $whereClauses[] = "1 = 0";
        }
        \App\Services\ExportService::applySearchFilter($whereClauses, $params, ['a.asset_code', 'a.name', 'a.category', 'a.location', 'a.notes']);
        \App\Services\ExportService::applyExactFilter($whereClauses, $params, 'status', 'a.status');
        \App\Services\ExportService::applyExactFilter($whereClauses, $params, 'category', 'a.category');
        if (!empty($whereClauses)) {
            $sql .= " WHERE " . implode(" AND ", $whereClauses);
        }
        $sql .= " ORDER BY a.id DESC";
        $assets = DB::fetchAll($sql, $params);

        $assetIds = array_map(static fn($row) => (int)$row['id'], $assets);
        $unitsByAsset = [];
        if (!empty($assetIds)) {
            $placeholders = implode(',', array_fill(0, count($assetIds), '?'));
            $unitRows = DB::fetchAll(
                "SELECT aua.asset_id, aua.unit_no, aua.label_code, aua.status,
                        COALESCE(NULLIF(aua.staff_name, ''), u.name, '') AS resolved_staff_name
                 FROM asset_unit_assignments aua
                 LEFT JOIN users u ON u.id = aua.staff_user_id
                 WHERE aua.asset_id IN ({$placeholders})
                 ORDER BY aua.asset_id ASC, aua.unit_no ASC",
                $assetIds
            );
            foreach ($unitRows as $ur) {
                $unitsByAsset[(int)$ur['asset_id']][] = $ur;
            }
        }

        $headers = [
            'Asset Code', 'Qty', 'Asset Name', 'Description', 'Category',
            'Assigned Concern', 'Purchase Date', 'Purchase Cost (₹)', 'Selling Value (₹)',
            'Location', 'Assigned Staff', 'Status'
        ];

        $rows = [];
        $totCost = 0; $totCurrent = 0; $totQty = 0;
        foreach ($assets as $a) {
            $aid = (int)$a['id'];
            $rowQty = max(1, (int)($a['quantity'] ?? 1));
            $uAssigns = $unitsByAsset[$aid] ?? [];
            $baseCode = $a['asset_code'] ?? ('AST-' . str_pad((string)$aid, 4, '0', STR_PAD_LEFT));
            if (!empty($uAssigns)) {
                $firstLbl = (string)($uAssigns[0]['label_code'] ?? $baseCode);
                $lastLbl = (string)($uAssigns[count($uAssigns) - 1]['label_code'] ?? $baseCode);
                $dispCode = $rowQty === 1 ? $firstLbl : ($firstLbl . ' .. ' . preg_replace('/^.*-\s*/', '', $lastLbl));
            } else {
                $dispCode = $baseCode;
            }

            $staffNames = [];
            $unitStatusCounts = [];
            foreach ($uAssigns as $ua) {
                $stName = trim((string)($ua['resolved_staff_name'] ?? ''));
                if ($stName !== '') {
                    $staffNames[] = $stName;
                }
                $uStatus = strtoupper((string)($ua['status'] ?? $a['status'] ?? 'ACTIVE'));
                $unitStatusCounts[$uStatus] = ($unitStatusCounts[$uStatus] ?? 0) + 1;
            }
            $staffText = !empty($staffNames) ? implode(', ', array_values(array_unique($staffNames))) : '-';
            if (!empty($unitStatusCounts)) {
                $stParts = [];
                foreach ($unitStatusCounts as $stKey => $stCnt) {
                    $stParts[] = count($unitStatusCounts) === 1 && $stCnt === 1 ? $stKey : ($stCnt . ' ' . ucfirst(strtolower($stKey)));
                }
                $statusText = implode(', ', $stParts);
            } else {
                $statusText = strtoupper((string)($a['status'] ?? 'ACTIVE'));
            }

            $cost = (float)($a['purchase_cost'] ?? ($a['cost_value'] ?? 0));
            $curr = (float)($a['current_value'] ?? 0);
            $totCost += $cost; $totCurrent += $curr; $totQty += $rowQty;

            $rows[] = [
                $dispCode,
                $rowQty,
                $a['name'],
                $a['notes'] ?: '-',
                $a['category'] ?: 'General',
                $a['concern_name'] ?: 'Concern assignment required',
                $a['purchase_date'] ? date('d M Y', strtotime($a['purchase_date'])) : '-',
                '₹' . number_format($cost, 2),
                '₹' . number_format($curr, 2),
                $a['location'] ?: '-',
                $staffText,
                $statusText
            ];
        }

        $totals = ['Total: ' . count($assets) . ' Assets', $totQty, '', '', '', '', '', '₹' . number_format($totCost, 2), '₹' . number_format($totCurrent, 2), '', '', ''];
        $metadata = [
            'Report Title' => 'Corporate Capital Assets & Plant Equipment Register',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Assets Count' => count($assets),
            'Total Units' => $totQty,
            'Total Capital Cost' => '₹' . number_format($totCost, 2),
            'Total Book Valuation' => '₹' . number_format($totCurrent, 2)
        ];

        $filename = 'assets_register_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Corporate Asset Register Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Corporate Asset Register Report', $metadata, $headers, $rows, $totals);
        }
    }
}
