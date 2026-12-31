<?php
// app/controllers/StaffController.php - Staff Management Module Controller

namespace App\Controllers;

use App\Core\Controller;
use App\Core\DB;
use App\Core\Auth;
use App\Core\ModuleGuard;
use App\Services\NumberSeries;
use App\Services\ExportService;
use App\Services\AuditLog;
use Exception;

class StaffController extends Controller {
    private static bool $schemaEnsured = false;

    public function __construct() {
        $this->ensureSchema();
    }

    protected function ensureSchema(): void {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('staff_v2')) {
            self::$schemaEnsured = true;
            return;
        }

        try {
            DB::query("CREATE TABLE IF NOT EXISTS `user_concerns` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `concern_id` INT NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_user_concern` (`user_id`, `concern_id`),
                INDEX `idx_uc_user` (`user_id`),
                INDEX `idx_uc_concern` (`concern_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            DB::query("CREATE TABLE IF NOT EXISTS `user_permissions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `concern_id` INT NULL,
                `module_id` INT NOT NULL,
                `can_view` TINYINT(1) NOT NULL DEFAULT 1,
                `can_add` TINYINT(1) NOT NULL DEFAULT 0,
                `can_edit` TINYINT(1) NOT NULL DEFAULT 0,
                `can_delete` TINYINT(1) NOT NULL DEFAULT 0,
                `can_edit_price` TINYINT(1) DEFAULT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_user_concern_module` (`user_id`, `concern_id`, `module_id`),
                INDEX `idx_up_user` (`user_id`),
                INDEX `idx_up_concern` (`concern_id`),
                INDEX `idx_up_module` (`module_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $upCols = array_column(DB::fetchAll("DESCRIBE `user_permissions`"), 'Field');
            if (!in_array('concern_id', $upCols)) {
                DB::query("ALTER TABLE `user_permissions` ADD COLUMN `concern_id` INT NULL AFTER `user_id`");
            }
            if (!in_array('can_edit_price', $upCols, true)) {
                DB::query("ALTER TABLE `user_permissions` ADD COLUMN `can_edit_price` TINYINT(1) DEFAULT NULL AFTER `can_delete`");
            }
            $rpCols = array_column(DB::fetchAll("DESCRIBE `role_permissions`"), 'Field');
            if (!in_array('can_edit_price', $rpCols, true)) {
                DB::query("ALTER TABLE `role_permissions` ADD COLUMN `can_edit_price` TINYINT(1) NOT NULL DEFAULT 0 AFTER `can_delete`");
            }

            $indexRows = DB::fetchAll("SHOW INDEX FROM `user_permissions`");
            $indexColumns = [];
            $uniqueIndexes = [];
            foreach ($indexRows as $indexRow) {
                $keyName = (string)$indexRow['Key_name'];
                $sequence = (int)$indexRow['Seq_in_index'];
                $indexColumns[$keyName][$sequence] = (string)$indexRow['Column_name'];
                if ((int)$indexRow['Non_unique'] === 0) {
                    $uniqueIndexes[$keyName] = true;
                }
            }
            foreach ($indexColumns as &$columns) {
                ksort($columns);
                $columns = array_values($columns);
            }
            unset($columns);

            $expectedColumns = ['user_id', 'concern_id', 'module_id'];
            $hasExpectedUnique = false;
            foreach ($uniqueIndexes as $keyName => $_) {
                $columns = $indexColumns[$keyName] ?? [];
                if ($columns === $expectedColumns) {
                    $hasExpectedUnique = true;
                    continue;
                }
                if (array_slice($columns, 0, 2) === ['user_id', 'module_id'] || $keyName === 'uk_user_concern_module') {
                    DB::query("ALTER TABLE `user_permissions` DROP INDEX `" . str_replace('`', '``', $keyName) . "`");
                }
            }
            if (!$hasExpectedUnique) {
                DB::query("ALTER TABLE `user_permissions` ADD UNIQUE KEY `uk_user_concern_module` (`user_id`, `concern_id`, `module_id`)");
            }

            if (!isset($indexColumns['idx_up_concern'])) {
                DB::query("ALTER TABLE `user_permissions` ADD INDEX `idx_up_concern` (`concern_id`)");
            }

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
            $roleCols = array_column(DB::fetchAll('DESCRIBE `roles`'), 'Field');
            if (!in_array('status', $roleCols, true)) {
                DB::query("ALTER TABLE `roles` ADD COLUMN `status` ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER `description`");
            }

            $userCols = array_column(DB::fetchAll('DESCRIBE `users`'), 'Field');
            if (!in_array('employee_id', $userCols, true)) {
                DB::query("ALTER TABLE `users` ADD COLUMN `employee_id` VARCHAR(50) NULL DEFAULT NULL AFTER `name`");
            }
            $emailColInfo = DB::fetch("SHOW COLUMNS FROM `users` LIKE 'email'");
            if ($emailColInfo && strtoupper((string)($emailColInfo['Null'] ?? 'NO')) !== 'YES') {
                DB::query("ALTER TABLE `users` MODIFY COLUMN `email` VARCHAR(120) NULL DEFAULT NULL");
            }
            $userIndexes = array_column(DB::fetchAll('SHOW INDEX FROM `users`'), 'Key_name');
            if (!in_array('idx_users_employee_id', $userIndexes, true)) {
                DB::query("ALTER TABLE `users` ADD INDEX `idx_users_employee_id` (`employee_id`)");
            }
            DB::query("UPDATE `users` u INNER JOIN `staff` s ON s.user_id = u.id SET u.employee_id = s.staff_code WHERE (u.employee_id IS NULL OR u.employee_id = '') AND s.staff_code IS NOT NULL AND s.staff_code != ''");

            // Ensure Super Admin modules are strictly super admin only and removed from concern modules
            DB::query("UPDATE modules SET is_super_admin_only = 1, group_name = 'Super Admin' WHERE code IN ('admin_dashboard', 'admin_concerns')");
            DB::query("DELETE cm FROM concern_modules cm JOIN modules m ON cm.module_id = m.id WHERE m.is_super_admin_only = 1");
            DB::query("DELETE rp FROM role_permissions rp JOIN modules m ON rp.module_id = m.id WHERE m.is_super_admin_only = 1 AND rp.role_id > 1");
            DB::query("DELETE up FROM user_permissions up JOIN modules m ON up.module_id = m.id WHERE m.is_super_admin_only = 1 AND m.code != 'backup'");
            $this->ensureBackupModule();

            // Purge obsolete modules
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

            // Ensure all current master modules exist in modules table
            foreach (\App\Core\ModuleRegistry::masterModules() as $mm) {
                DB::query(
                    "INSERT INTO modules (code, name, icon, sort_order, group_name, is_super_admin_only)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE name = VALUES(name), icon = VALUES(icon), sort_order = VALUES(sort_order), group_name = VALUES(group_name), is_super_admin_only = VALUES(is_super_admin_only)",
                    [$mm['code'], $mm['name'], $mm['icon'], $mm['sort_order'], $mm['group_name'], $mm['is_super_admin_only']]
                );
            }

            // Self-heal: link staff to user accounts where matching by email/phone
            try {
                DB::query("UPDATE staff s JOIN users u ON (s.email = u.email AND s.email != '') OR (s.phone = u.phone AND s.phone != '') SET s.user_id = u.id WHERE s.user_id IS NULL");
            } catch (\Throwable $e) {}

            // Self-heal: ensure user permissions are mirrored to all authorized user concerns
            try {
                DB::query("INSERT IGNORE INTO user_permissions (user_id, concern_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
                           SELECT up.user_id, uc.concern_id, up.module_id, up.can_view, up.can_add, up.can_edit, up.can_delete, up.can_edit_price
                           FROM user_permissions up
                           JOIN user_concerns uc ON up.user_id = uc.user_id
                           WHERE up.concern_id IS NULL");
            } catch (\Throwable $e) {}

            // Self-heal: mirror permissions between multiple staff accounts belonging to the same person (matching phone number)
            try {
                DB::query("INSERT IGNORE INTO user_permissions (user_id, concern_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
                           SELECT u2.id, up.concern_id, up.module_id, up.can_view, up.can_add, up.can_edit, up.can_delete, up.can_edit_price
                           FROM user_permissions up
                           JOIN users u1 ON up.user_id = u1.id
                           JOIN users u2 ON (u1.phone = u2.phone AND u1.phone != '' AND u1.phone IS NOT NULL)
                           WHERE u1.id != u2.id
                             AND u2.id NOT IN (SELECT DISTINCT user_id FROM user_permissions)");
            } catch (\Throwable $e) {}

            self::$schemaEnsured = true;
            \App\Core\SchemaGuard::markReady('staff_v2');
        } catch (\Throwable $e) {
            error_log('StaffController ensureSchema error: ' . $e->getMessage());
            throw $e;
        }
    }

    public function index(): void {
        ModuleGuard::enforce('staff', 'view');
        $this->ensureSchema();
        $allConcerns = DB::fetchAll(
            "SELECT c.id, c.name, c.code, c.status,
                    (SELECT COUNT(*) FROM staff s WHERE s.concern_id = c.id) AS staff_count
             FROM concerns c
             WHERE c.status = 'active'
             ORDER BY c.name ASC"
        );

        // A selected workspace is the maximum scope for the staff list.
        $workspaceConcernId = Auth::concernId();
        $concernScopeLocked = $workspaceConcernId !== null;
        $selectedCid = null;
        if ($concernScopeLocked) {
            $selectedCid = $workspaceConcernId;
        } elseif (isset($_GET['concern_id'])) {
            if ($_GET['concern_id'] === '' || $_GET['concern_id'] === 'all' || $_GET['concern_id'] === '0') {
                $selectedCid = null;
                unset($_SESSION['staff_selected_concern_id']);
            } else {
                $selectedCid = (int)$_GET['concern_id'];
                $_SESSION['staff_selected_concern_id'] = $selectedCid;
            }
        } elseif (Auth::isSuperAdmin() || Auth::concernId() === null) {
            $selectedCid = null;
        }

        $staffConcernOptions = $allConcerns;
        if ($concernScopeLocked) {
            $staffConcernOptions = array_values(array_filter(
                $allConcerns,
                static fn(array $concern): bool => (int)$concern['id'] === (int)$workspaceConcernId
            ));
        }

        // Show roles actively assigned to existing staff in the selected concern (excluding system default roles)
        if ($selectedCid) {
            $allRoles = DB::fetchAll(
                "SELECT MIN(r.id) AS id, MAX(r.name) AS name
                 FROM staff s
                 JOIN users u ON s.user_id = u.id
                 JOIN roles r ON u.role_id = r.id
                 WHERE s.concern_id = ?
                   AND r.name NOT IN ('Super Admin', 'Concern Administrator')
                 GROUP BY LOWER(TRIM(r.name))
                 ORDER BY MIN(r.id) ASC",
                [$selectedCid]
            );
        } else {
            $allRoles = DB::fetchAll(
                "SELECT MIN(r.id) AS id, MAX(r.name) AS name
                 FROM staff s
                 JOIN users u ON s.user_id = u.id
                 JOIN roles r ON u.role_id = r.id
                 WHERE r.name NOT IN ('Super Admin', 'Concern Administrator')
                 GROUP BY LOWER(TRIM(r.name))
                 ORDER BY MIN(r.id) ASC"
            );
        }
        $staffRoles = DB::fetchAll(
            "SELECT r.id, r.name, r.description, r.concern_id,
                    c.name AS concern_name, c.code AS concern_code
             FROM roles r
             LEFT JOIN concerns c ON r.concern_id = c.id
             WHERE r.name NOT IN ('Super Admin', 'Concern Administrator')
             ORDER BY r.name ASC, r.id ASC"
        );
        $allRolePerms = [];
        $rolePermissionRows = DB::fetchAll(
            "SELECT role_id, module_id, MAX(can_view) AS can_view, MAX(can_add) AS can_add,
                    MAX(can_edit) AS can_edit, MAX(can_delete) AS can_delete, MAX(can_edit_price) AS can_edit_price
             FROM role_permissions
             GROUP BY role_id, module_id"
        );
        foreach ($rolePermissionRows as $rp) {
            $allRolePerms[(int)$rp['role_id']][(int)$rp['module_id']] = [
                'view'       => (int)$rp['can_view'],
                'add'        => (int)$rp['can_add'],
                'edit'       => (int)$rp['can_edit'],
                'delete'     => (int)$rp['can_delete'],
                'edit_price' => (int)($rp['can_edit_price'] ?? 0),
            ];
        }
        $allDepartments = DB::fetchAll("SELECT DISTINCT department FROM staff WHERE department IS NOT NULL AND department != '' ORDER BY department ASC");

        // Only show concern modal if explicitly requested with ?choose=1
        $showConcernModal = isset($_GET['choose']);

        $activeConcern = null;
        if ($selectedCid) {
            $activeConcern = DB::fetch("SELECT id, name, code FROM concerns WHERE id = ?", [$selectedCid]);
        }

        // Filters: search, role_id, department, status
        $search = trim($_GET['search'] ?? '');
        $roleFilter = isset($_GET['role_id']) && $_GET['role_id'] !== '' ? (int)$_GET['role_id'] : null;
        $deptFilter = trim($_GET['department'] ?? '');
        $statusFilter = trim($_GET['status'] ?? '');

        $sql = "SELECT s.*, c.name AS concern_name, c.code AS concern_code,
                       u.email AS user_email, u.employee_id AS user_employee_id, u.role_id, u.status AS user_status,
                       r.name AS role_name
                FROM staff s
                JOIN concerns c ON s.concern_id = c.id
                LEFT JOIN users u ON s.user_id = u.id
                LEFT JOIN roles r ON u.role_id = r.id
                WHERE 1=1";
        $params = [];

        if ($selectedCid) {
            $sql .= " AND s.concern_id = ?";
            $params[] = $selectedCid;
        }
        if ($search !== '') {
            $sql .= " AND (s.name LIKE ? OR s.staff_code LIKE ? OR COALESCE(u.employee_id, '') LIKE ? OR s.phone LIKE ? OR s.email LIKE ? OR s.designation LIKE ?)";
            $term = "%{$search}%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }
        if ($roleFilter) {
            $sql .= " AND (u.role_id = ? OR LOWER(TRIM(r.name)) = LOWER(TRIM((SELECT name FROM roles WHERE id = ? LIMIT 1))))";
            $params[] = $roleFilter;
            $params[] = $roleFilter;
        }
        if ($deptFilter !== '') {
            $sql .= " AND s.department = ?";
            $params[] = $deptFilter;
        }
        if ($statusFilter !== '') {
            $sql .= " AND s.status = ?";
            $params[] = $statusFilter;
        }

        $sql .= " ORDER BY s.id DESC";
        $staffMembers = DB::fetchAll($sql, $params);
        $this->attachResolvedRoleDisplay($staffMembers);

        $matrixCtx = $this->buildStaffModuleMatrixContext();

        $openAddModal = !empty($_GET['action']) && $_GET['action'] === 'add';

        $this->render('concern/staff', [
            'pageTitle'        => 'Staff Management & Register',
            'currentModule'    => 'staff',
            'currentSubModule' => 'all',
            'allConcerns'      => $allConcerns,
            'allRoles'         => $allRoles,
            'staffRoles'       => $staffRoles,
            'allRolePerms'     => $allRolePerms,
            'allDepartments'   => $allDepartments,
            'selectedCid'      => $selectedCid,
            'staffConcernOptions' => $staffConcernOptions,
            'concernScopeLocked' => $concernScopeLocked,
            'activeConcern'    => $activeConcern,
            'staffMembers'     => $staffMembers,
            'modules'          => $matrixCtx['modules'],
            'groupedModules'   => $matrixCtx['groupedModules'],
            'groupOrder'       => $matrixCtx['groupOrder'],
            'concernModules'   => $matrixCtx['concernModules'],
            'showConcernModal' => $showConcernModal,
            'openAddModal'     => $openAddModal,
            'filters'          => [
                'search'     => $search,
                'role_id'    => $roleFilter,
                'department' => $deptFilter,
                'status'     => $statusFilter,
            ],
        ]);
    }

    private function ensureBackupModule(): void {
        try {
            $exists = DB::fetchValue("SELECT id FROM modules WHERE code = 'backup' LIMIT 1");
            if (!$exists) {
                DB::query(
                    "INSERT INTO modules (code, name, icon, sort_order, group_name, is_super_admin_only)
                     VALUES ('backup', 'Backup', 'bi-gear', 3, 'Super Admin', 1)"
                );
            }
        } catch (\Throwable $e) {
            // Non-fatal if modules table is read-only
        }
    }

    private function buildStaffModuleMatrixContext(): array {
        $this->ensureBackupModule();
        $modules = DB::fetchAll(
            "SELECT * FROM modules WHERE code NOT IN ('cash', 'expense') ORDER BY sort_order ASC, id ASC"
        );
        $groupOrder = ['Super Admin', 'Purchase', 'Production', 'Stock', 'Shop', 'Sales', 'Finance', 'Administration', 'Staff'];
        $groupedModules = [];
        foreach ($modules as &$m) {
            if (in_array($m['code'], ['cash', 'expense'], true)) continue;
            if ($m['code'] === 'concern_dashboard' || ($m['group_name'] ?? '') === 'Dashboard') continue;
            if ($m['code'] === 'variants' || ($m['group_name'] ?? '') === 'Masters') continue;
            if (in_array($m['code'], ['label_generation', 'batch', 'dispatch', 'suppliers', 'purchase_damage', 'staff_create', 'staff_roles', 'admin_reports'], true)) continue;
            if ($m['code'] === 'catalog_mapping') {
                $m['name'] = 'Catalog Management';
            }
            $grp = $m['group_name'] ?: 'General';
            $groupedModules[$grp][] = $m;
        }
        unset($m);

        $orderedGrouped = [];
        foreach ($groupOrder as $grpKey) {
            if (!empty($groupedModules[$grpKey])) {
                $orderedGrouped[$grpKey] = $groupedModules[$grpKey];
                unset($groupedModules[$grpKey]);
            }
        }
        foreach ($groupedModules as $grpKey => $grpMods) {
            $groupOrder[] = $grpKey;
            $orderedGrouped[$grpKey] = $grpMods;
        }
        $groupedModules = $orderedGrouped;

        $concernModules = [];
        $cmRows = DB::fetchAll("SELECT concern_id, module_id FROM concern_modules WHERE enabled = 1");
        foreach ($cmRows as $cm) {
            $concernModules[(int)$cm['concern_id']][] = (int)$cm['module_id'];
        }

        return [
            'modules'        => $modules,
            'groupOrder'     => $groupOrder,
            'groupedModules' => $groupedModules,
            'concernModules' => $concernModules,
        ];
    }

    private function resolveStaffRedirectUrl(?int $cid = null): string {
        if (($_POST['return_to'] ?? '') === 'roles') {
            $filterCid = isset($_POST['return_concern_id']) && $_POST['return_concern_id'] !== '' ? (int)$_POST['return_concern_id'] : null;
            return '/m/staff/roles' . ($filterCid ? '?concern_id=' . $filterCid : '');
        }
        $retCid = $_POST['return_concern_id'] ?? null;
        if ($retCid === 'all') {
            return '/m/staff?concern_id=all';
        }
        return '/m/staff' . ($cid ? '?concern_id=' . $cid : '');
    }

    public function create(): void {
        ModuleGuard::enforce('staff', 'create');
        $allConcerns = DB::fetchAll(
            "SELECT c.id, c.name, c.code, c.status
             FROM concerns c
             WHERE c.status = 'active'
             ORDER BY c.name ASC"
        );

        $selectedCid = null;
        if (!empty($_GET['concern_id'])) {
            $selectedCid = (int)$_GET['concern_id'];
            $_SESSION['staff_selected_concern_id'] = $selectedCid;
        } elseif (!empty($_SESSION['staff_selected_concern_id'])) {
            $selectedCid = (int)$_SESSION['staff_selected_concern_id'];
        } else {
            $selectedCid = Auth::concernId();
        }

        $activeConcern = null;
        if ($selectedCid) {
            $activeConcern = DB::fetch("SELECT id, name, code FROM concerns WHERE id = ?", [$selectedCid]);
        }

        // Fetch all configured system roles available for staff assignment across concerns
        $roles = DB::fetchAll(
            "SELECT r.id, r.name, r.description, r.concern_id,
                    c.name AS concern_name, c.code AS concern_code
             FROM roles r
             LEFT JOIN concerns c ON r.concern_id = c.id
             WHERE r.name NOT IN ('Super Admin', 'Concern Administrator')
             ORDER BY r.name ASC, r.id ASC"
        );

        // All modules (Super Admin modules are only exposed in UI when "Admin" concern option is selected)
        $this->ensureBackupModule();
        $modules = DB::fetchAll(
            "SELECT * FROM modules WHERE code NOT IN ('cash', 'expense') ORDER BY sort_order ASC, id ASC"
        );
        $moduleCodes = array_column($modules, 'code');
        if (!in_array('backup', $moduleCodes, true)) {
            $maxModId = !empty($modules) ? max(array_map('intval', array_column($modules, 'id'))) : 0;
            $modules[] = [
                'id'                  => max(100001, $maxModId + 1),
                'code'                => 'backup',
                'name'                => 'Backup',
                'icon'                => 'bi-gear',
                'sort_order'          => 3,
                'group_name'          => 'Super Admin',
                'is_super_admin_only' => 1,
            ];
        }

        // Concern enabled modules mapping
        $concernModules = [];
        $cmRows = DB::fetchAll("SELECT concern_id, module_id FROM concern_modules WHERE enabled = 1");
        foreach ($cmRows as $cm) {
            $concernModules[(int)$cm['concern_id']][] = (int)$cm['module_id'];
        }

        // Role permissions map for instant pre-fill upon role selection
        $allRolePerms = [];
        $rpRows = DB::fetchAll(
            "SELECT role_id, module_id, MAX(can_view) AS can_view, MAX(can_add) AS can_add,
                    MAX(can_edit) AS can_edit, MAX(can_delete) AS can_delete, MAX(can_edit_price) AS can_edit_price
             FROM role_permissions
             GROUP BY role_id, module_id"
        );
        foreach ($rpRows as $rp) {
            $allRolePerms[(int)$rp['role_id']][(int)$rp['module_id']] = [
                'view'       => (int)$rp['can_view'],
                'add'        => (int)$rp['can_add'],
                'edit'       => (int)$rp['can_edit'],
                'delete'     => (int)$rp['can_delete'],
                'edit_price' => (int)($rp['can_edit_price'] ?? 0),
            ];
        }

        $oldInput = $_SESSION['_old_input'] ?? [];
        $fieldErrors = $_SESSION['_staff_create_field_errors'] ?? [];
        unset($_SESSION['_old_input']);
        unset($_SESSION['_staff_create_field_errors']);

        $canAssignAdmin = Auth::isSuperAdmin();
        $superAdminRoleId = (int)(DB::fetchValue("SELECT id FROM roles WHERE name = 'Super Admin' LIMIT 1") ?: 1);

        $this->render('concern/staff_create', [
            'pageTitle'        => 'Add New Staff Member',
            'currentModule'    => 'staff',
            'currentSubModule' => 'create',
            'allConcerns'      => $allConcerns,
            'selectedCid'      => $selectedCid,
            'activeConcern'    => $activeConcern,
            'roles'            => $roles,
            'modules'          => $modules,
            'concernModules'   => $concernModules,
            'allRolePerms'     => $allRolePerms,
            'canAssignAdmin'   => $canAssignAdmin,
            'superAdminRoleId' => $superAdminRoleId,
            'oldInput'         => $oldInput,
            'fieldErrors'      => $fieldErrors,
        ]);
    }

    public function store(): void {
        ModuleGuard::enforce('staff', 'create');
        $this->validateCsrf();
        $isAdminAccess = !empty($_POST['is_admin_access']) && Auth::isSuperAdmin();
        $concernIds = array_map('intval', (array)($_POST['concern_ids'] ?? []));
        if ($isAdminAccess) {
            $allActiveCids = array_map('intval', array_column(
                DB::fetchAll("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC"),
                'id'
            ));
            if (!empty($allActiveCids)) {
                $concernIds = array_values(array_unique(array_merge($concernIds, $allActiveCids)));
            }
        }
        $cid = (int)($_POST['concern_id'] ?? 0);
        if (!$cid && !empty($concernIds)) {
            $cid = $concernIds[0];
        }
        if (!$cid) {
            $cid = Auth::concernId() ?: (int)($_SESSION['staff_selected_concern_id'] ?? 0);
        }

        if (empty($concernIds) && !$cid) {
            $_SESSION['_old_input'] = $_POST;
            $_SESSION['_staff_create_field_errors'] = [
                'concern_ids' => 'Please select at least one business concern for this staff member.',
            ];
            $this->redirect('/m/staff/create');
        }

        // Verify concern exists and is active
        $concern = DB::fetch("SELECT id, name FROM concerns WHERE id = ? AND status = 'active'", [$cid]);
        if (!$concern) {
            $this->flash('error', 'Invalid or inactive business concern selected.');
            $this->redirect('/m/staff?choose=1');
        }

        $name        = trim($_POST['name'] ?? '');
        $employeeIdInput = trim((string)($_POST['employee_id'] ?? $_POST['staff_code'] ?? ''));
        $username    = trim($_POST['username'] ?? '');
        $email       = trim($_POST['email'] ?? '');
        $password    = trim($_POST['password'] ?? '');
        $phone       = trim($_POST['phone'] ?? '');
        $designation = trim($_POST['designation'] ?? '');
        $roleNameInput = trim($_POST['role_name'] ?? '');
        $status      = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $department  = trim($_POST['department'] ?? 'General');
        $salaryType  = trim($_POST['salary_type'] ?? 'monthly');
        $baseSalary  = (float)($_POST['base_salary'] ?? 0);
        $joiningDate = !empty($_POST['joining_date']) ? $_POST['joining_date'] : null;
        $address     = trim($_POST['address'] ?? '');
        $selectedRole = !empty($_POST['role_id']) ? (int)$_POST['role_id'] : null;

        // Resolve role from editable role input or role_id
        if (!$selectedRole && $roleNameInput !== '') {
            $matchedRole = DB::fetch(
                "SELECT id, name FROM roles WHERE LOWER(name) = LOWER(?) AND (concern_id = ? OR concern_id IS NULL) LIMIT 1",
                [$roleNameInput, $cid]
            );
            if ($matchedRole) {
                $selectedRole = (int)$matchedRole['id'];
            } else {
                // Create custom role for this concern
                try {
                    DB::query("INSERT INTO roles (concern_id, name, description, created_at) VALUES (?, ?, ?, NOW())", [
                        $cid,
                        $roleNameInput,
                        'Standard operational permissions.'
                    ]);
                    $selectedRole = (int)DB::lastInsertId();
                    
                    // Provision default unchecked rights (strict deny) for active concern modules
                    $stmtRolePerm = DB::pdo()->prepare(
                        "INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price) VALUES (?, ?, 0, 0, 0, 0, 0)"
                    );
                    $availMods = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0 AND code != 'cash'");
                    foreach ($availMods as $am) {
                        $stmtRolePerm->execute([$selectedRole, (int)$am['id']]);
                    }
                } catch (\Throwable $e) {
                    error_log('Error creating role on the fly: ' . $e->getMessage());
                }
            }
        }

        // If designation is empty but role is selected or typed, populate designation
        if ($designation === '') {
            if ($roleNameInput !== '') {
                $designation = $roleNameInput;
            } elseif ($selectedRole) {
                $designation = (string)DB::fetchValue("SELECT name FROM roles WHERE id = ?", [$selectedRole]);
            }
        }

        // If email is empty but username is given, generate a consistent internal login email
        if ($email === '' && $username !== '') {
            $email = preg_replace('/[^a-zA-Z0-9._-]/', '', strtolower($username)) . '@invento.com';
        }

        // Server-side validation
        if (mb_strlen($name) < 2) {
            $_SESSION['_old_input'] = $_POST;
            $_SESSION['_staff_create_field_errors'] = [
                'name' => 'Staff member full name is required (minimum 2 characters).',
            ];
            $this->redirect('/m/staff/create?concern_id=' . $cid);
        }

        $existingStaffId = null;
        $existingUserId = null;
        if ($username !== '') {
            $userByUsername = DB::fetch("SELECT id, concern_id FROM users WHERE name = ?", [$username]);
            if ($userByUsername) {
                if ((int)$userByUsername['concern_id'] === $cid) {
                    $existingUserId = (int)$userByUsername['id'];
                } else {
                    $_SESSION['_old_input'] = $_POST;
                    $this->flash('error', "The username '{$username}' is already in use by another user.");
                    $this->redirect('/m/staff/create?concern_id=' . $cid);
                }
            }
        }
        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['_old_input'] = $_POST;
                $_SESSION['_staff_create_field_errors'] = [
                    'email' => 'Please provide a valid email address.',
                ];
                $this->redirect('/m/staff/create?concern_id=' . $cid);
            }
            $dupStaff = DB::fetch("SELECT id, concern_id, user_id FROM staff WHERE email = ?", [$email]);
            if ($dupStaff) {
                if ((int)$dupStaff['concern_id'] === $cid) {
                    // This staff member already exists in THIS concern; update them seamlessly
                    $existingStaffId = (int)$dupStaff['id'];
                    if (!empty($dupStaff['user_id'])) {
                        $existingUserId = (int)$dupStaff['user_id'];
                    }
                } else {
                    $_SESSION['_old_input'] = $_POST;
                    $_SESSION['_staff_create_field_errors'] = [
                        'email' => "The email '{$email}' is already registered with another account.",
                    ];
                    $this->redirect('/m/staff/create?concern_id=' . $cid);
                }
            }
            $dupUser = DB::fetch("SELECT id, concern_id FROM users WHERE email = ?", [$email]);
            if ($dupUser) {
                if ((int)$dupUser['concern_id'] === $cid) {
                    $existingUserId = (int)$dupUser['id'];
                } else {
                    $_SESSION['_old_input'] = $_POST;
                    $_SESSION['_staff_create_field_errors'] = [
                        'email' => "The email '{$email}' is already registered with another account.",
                    ];
                    $this->redirect('/m/staff/create?concern_id=' . $cid);
                }
            }
        }

        if ($employeeIdInput !== '') {
            if (!preg_match('/^[A-Za-z0-9._\-\/]{2,50}$/', $employeeIdInput)) {
                $_SESSION['_old_input'] = $_POST;
                $_SESSION['_staff_create_field_errors'] = [
                    'employee_id' => 'Employee ID must be 2 to 50 characters (letters, numbers, -, _, ., / without spaces).',
                ];
                $this->redirect('/m/staff/create?concern_id=' . $cid);
            }
            $dupEmpStaff = DB::fetch(
                "SELECT id FROM staff WHERE LOWER(TRIM(staff_code)) = LOWER(?) AND (? IS NULL OR id != ?) LIMIT 1",
                [$employeeIdInput, $existingStaffId, $existingStaffId]
            );
            $dupEmpUser = DB::fetch(
                "SELECT id FROM users WHERE LOWER(TRIM(COALESCE(employee_id, ''))) = LOWER(?) AND (? IS NULL OR id != ?) LIMIT 1",
                [$employeeIdInput, $existingUserId, $existingUserId]
            );
            if ($dupEmpStaff || $dupEmpUser) {
                $_SESSION['_old_input'] = $_POST;
                $_SESSION['_staff_create_field_errors'] = [
                    'employee_id' => "Employee ID '{$employeeIdInput}' is already assigned to another staff account.",
                ];
                $this->redirect('/m/staff/create?concern_id=' . $cid);
            }
        }

        if ($phone !== '') {
            $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
            if (strlen($cleanPhone) < 10 || strlen($cleanPhone) > 15) {
                $_SESSION['_old_input'] = $_POST;
                $_SESSION['_staff_create_field_errors'] = [
                    'phone' => 'Phone / mobile number must be 10 digits.',
                ];
                $this->redirect('/m/staff/create?concern_id=' . $cid);
            }
            $dupPhone = DB::fetch("SELECT id FROM staff WHERE phone = ? AND concern_id = ?", [$phone, $cid]);
            if ($dupPhone && (!$existingStaffId || (int)$dupPhone['id'] !== $existingStaffId)) {
                $_SESSION['_old_input'] = $_POST;
                $_SESSION['_staff_create_field_errors'] = [
                    'phone' => "A staff member with phone number '{$phone}' already exists in this concern.",
                ];
                $this->redirect('/m/staff/create?concern_id=' . $cid);
            }
            $phoneLast10 = substr($cleanPhone, -10);
            $dupUserPhone = DB::fetch(
                "SELECT id FROM users
                 WHERE (? IS NULL OR id != ?)
                   AND COALESCE(phone, '') != ''
                   AND (phone = ? OR RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', ''), '(', ''), ')', ''), 10) = ?)
                 LIMIT 1",
                [$existingUserId, $existingUserId, $phone, $phoneLast10]
            );
            if ($dupUserPhone) {
                $_SESSION['_old_input'] = $_POST;
                $_SESSION['_staff_create_field_errors'] = [
                    'phone' => "The mobile number '{$phone}' is already registered with another login account.",
                ];
                $this->redirect('/m/staff/create?concern_id=' . $cid);
            }
        }

        if ($password !== '' && strlen($password) < 6) {
            $_SESSION['_old_input'] = $_POST;
            $_SESSION['_staff_create_field_errors'] = [
                'password' => 'Password must be at least 6 characters long.',
            ];
            $this->redirect('/m/staff/create?concern_id=' . $cid);
        }

        DB::beginTransaction();
        try {
            $passwordHash = $password !== '' ? password_hash($password, PASSWORD_BCRYPT) : null;
            $staffCode = $employeeIdInput;
            if ($staffCode === '') {
                $staffCode = NumberSeries::getNext($cid, 'STAFF');
            }
            $employeeId = $staffCode;

            $userId = null;
            $concernIds = array_map('intval', (array)($_POST['concern_ids'] ?? []));
            if (!in_array($cid, $concernIds, true)) {
                $concernIds[] = $cid;
            }

            $userConcernId = $isAdminAccess ? null : $cid;
            $adminRoleId = $isAdminAccess ? (int)(DB::fetchValue("SELECT id FROM roles WHERE name = 'Super Admin' LIMIT 1") ?: 1) : 0;

            // If user already exists in this concern without staff link (e.g. concern admin), update and reuse
            if ($existingUserId) {
                $userId = $existingUserId;
                if ($isAdminAccess) {
                    $roleId = $adminRoleId;
                } else {
                    $roleId = $selectedRole ?: (int)DB::fetchValue("SELECT role_id FROM users WHERE id = ?", [$userId]);
                    if (!$roleId) {
                        $roleId = (int)DB::fetchValue("SELECT id FROM roles WHERE concern_id = ? LIMIT 1", [$cid]);
                    }
                    if (!$roleId) {
                        $roleId = (int)DB::fetchValue("SELECT id FROM roles WHERE id != 1 LIMIT 1") ?: 3;
                    }
                }
                $uSql = "UPDATE users SET name = ?, employee_id = ?, concern_id = ?, phone = ?, status = ?, role_id = ?";
                $userNameToSave = $username !== '' ? $username : $name;
                $uParams = [$userNameToSave, $employeeId, $userConcernId, $phone, $status, $roleId];
                if ($passwordHash) {
                    $uSql .= ", password_hash = ?";
                    $uParams[] = $passwordHash;
                }
                $uSql .= " WHERE id = ?";
                $uParams[] = $userId;
                DB::query($uSql, $uParams);

                $stmtUc = DB::pdo()->prepare("INSERT IGNORE INTO user_concerns (user_id, concern_id) VALUES (?, ?)");
                foreach ($concernIds as $authCid) {
                    if ($authCid > 0) {
                        $stmtUc->execute([$userId, $authCid]);
                    }
                }

                // Save module-level CRUD permissions (View, Create, Edit, Delete) for this staff account
                if (!empty($_POST['perms']) || $isAdminAccess) {
                    $this->persistUserPermissions($userId, (array)($_POST['perms'] ?? []), $concernIds);
                }
            } elseif ($email !== '' || $passwordHash || $selectedRole || $isAdminAccess) {
                $passHash = $passwordHash ?: password_hash('password123', PASSWORD_BCRYPT);
                if ($isAdminAccess) {
                    $roleId = $adminRoleId;
                } else {
                    $roleId = $selectedRole ?: (int)DB::fetchValue("SELECT id FROM roles WHERE concern_id = ? LIMIT 1", [$cid]);
                    if (!$roleId) {
                        $roleId = (int)DB::fetchValue("SELECT id FROM roles WHERE id != 1 LIMIT 1") ?: 3;
                    }
                }

                $userNameToSave = $username !== '' ? $username : $name;
                $userEmailToSave = $email !== '' ? $email : null;
                DB::query(
                    "INSERT INTO users (concern_id, role_id, name, employee_id, email, password_hash, phone, status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$userConcernId, $roleId, $userNameToSave, $employeeId, $userEmailToSave, $passHash, $phone, $status]
                );
                $userId = (int)DB::lastInsertId();

                $stmtUc = DB::pdo()->prepare("INSERT IGNORE INTO user_concerns (user_id, concern_id) VALUES (?, ?)");
                foreach ($concernIds as $authCid) {
                    if ($authCid > 0) {
                        $stmtUc->execute([$userId, $authCid]);
                    }
                }

                // Save module-level CRUD permissions (View, Create, Edit, Delete) for this staff account
                if (!empty($_POST['perms']) || $isAdminAccess) {
                    $this->persistUserPermissions($userId, (array)($_POST['perms'] ?? []), $concernIds);
                }
            }

            if ($existingStaffId) {
                $sSql = "UPDATE staff SET concern_id = ?, user_id = ?, name = ?, email = ?, phone = ?, designation = ?, department = ?, salary_type = ?, base_salary = ?, address = ?, status = ?, joining_date = ?";
                $sParams = [$cid, $userId, $name, $email, $phone, $designation, $department, $salaryType, $baseSalary, $address, $status, $joiningDate];
                if ($passwordHash) {
                    $sSql .= ", password_hash = ?";
                    $sParams[] = $passwordHash;
                }
                if ($staffCode) {
                    $sSql .= ", staff_code = ?";
                    $sParams[] = $staffCode;
                }
                $sSql .= " WHERE id = ?";
                $sParams[] = $existingStaffId;
                DB::query($sSql, $sParams);
                $staffId = $existingStaffId;

                AuditLog::record(
                    $cid,
                    'staff',
                    $staffId,
                    'STAFF_UPDATE',
                    null,
                    ['name' => $name, 'staff_code' => $staffCode, 'email' => $email, 'phone' => $phone, 'status' => $status, 'user_id' => $userId],
                    "Updated staff member {$name} [{$staffCode}]"
                );

                DB::commit();
                unset($_SESSION['_old_input']);
                $this->flash('success', "Staff member '{$name}' [{$staffCode}] updated successfully.");
                $this->redirect('/m/staff?concern_id=' . $cid);
            } else {
                DB::query(
                    "INSERT INTO staff (concern_id, user_id, staff_code, name, email, password_hash, phone, designation, department, salary_type, base_salary, address, status, joining_date, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$cid, $userId, $staffCode, $name, $email, $passwordHash, $phone, $designation, $department, $salaryType, $baseSalary, $address, $status, $joiningDate, Auth::id()]
                );
                $staffId = (int)DB::lastInsertId();

                AuditLog::record(
                    $cid,
                    'staff',
                    $staffId,
                    'STAFF_CREATE',
                    null,
                    ['name' => $name, 'staff_code' => $staffCode, 'email' => $email, 'phone' => $phone, 'status' => $status, 'user_id' => $userId],
                    "Registered staff member {$name} [{$staffCode}]"
                );

                DB::commit();
                unset($_SESSION['_old_input']);
                $this->flash('success', "Staff member '{$name}' [{$staffCode}] registered successfully.");
                $this->redirect('/m/staff?concern_id=' . $cid);
            }
        } catch (Exception $e) {
            DB::rollBack();
            $_SESSION['_old_input'] = $_POST;
            $this->flash('error', 'Failed to register staff: ' . $e->getMessage());
            $this->redirect('/m/staff/create?concern_id=' . $cid);
        }
    }

    public function update(): void {
        ModuleGuard::enforce('staff', 'edit');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $staff = DB::fetch("SELECT * FROM staff WHERE id = ?", [$id]);
        if (!$staff) {
            $this->flash('error', 'Staff record not found.');
            $this->redirect($this->resolveStaffRedirectUrl());
        }

        $cid         = (int)($_POST['concern_id'] ?? $staff['concern_id']);
        $name        = trim($_POST['name'] ?? $staff['name']);
        $employeeId  = trim((string)($_POST['employee_id'] ?? $_POST['staff_code'] ?? ($staff['staff_code'] ?? '')));
        if ($employeeId === '') {
            $employeeId = (string)($staff['staff_code'] ?? '');
        }
        $email       = trim($_POST['email'] ?? ($staff['email'] ?? ''));
        $password    = trim($_POST['password'] ?? '');
        $phone       = trim($_POST['phone'] ?? ($staff['phone'] ?? ''));
        $designation = trim($_POST['designation'] ?? ($staff['designation'] ?? ''));
        $status      = ($_POST['status'] ?? $staff['status']) === 'inactive' ? 'inactive' : 'active';
        $department  = trim($_POST['department'] ?? ($staff['department'] ?? 'General'));
        $salaryType  = trim($_POST['salary_type'] ?? ($staff['salary_type'] ?? 'monthly'));
        $baseSalary  = (float)($_POST['base_salary'] ?? $staff['base_salary']);
        $joiningDate = !empty($_POST['joining_date']) ? $_POST['joining_date'] : $staff['joining_date'];
        $address     = trim($_POST['address'] ?? ($staff['address'] ?? ''));
        $roleId      = !empty($_POST['role_id']) ? (int)$_POST['role_id'] : null;
        $isAdminAccess = !empty($_POST['is_admin_access']) && Auth::isSuperAdmin();
        if ($isAdminAccess) {
            $roleId = (int)(DB::fetchValue("SELECT id FROM roles WHERE name = 'Super Admin' LIMIT 1") ?: 1);
            if (!$cid) {
                $cid = (int)(DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: $staff['concern_id']);
            }
        }

        // Server-side validation
        if (mb_strlen($name) < 2) {
            $this->flash('error', 'Staff member full name is required (minimum 2 characters).');
            $this->redirect($this->resolveStaffRedirectUrl($cid));
        }

        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->flash('error', 'Please provide a valid email address.');
                $this->redirect($this->resolveStaffRedirectUrl($cid));
            }
            $existingUser = DB::fetch("SELECT id FROM users WHERE email = ? AND id != ?", [$email, (int)($staff['user_id'] ?? 0)]);
            $existingStaff = DB::fetch("SELECT id FROM staff WHERE email = ? AND id != ?", [$email, $id]);
            if ($existingUser || $existingStaff) {
                $this->flash('error', "The email '{$email}' is already in use by another account.");
                $this->redirect($this->resolveStaffRedirectUrl($cid));
            }
        }

        if ($employeeId !== '') {
            if (!preg_match('/^[A-Za-z0-9._\-\/]{2,50}$/', $employeeId)) {
                $this->flash('error', 'Employee ID must be 2 to 50 characters (letters, numbers, -, _, ., / without spaces).');
                $this->redirect($this->resolveStaffRedirectUrl($cid));
            }
            $linkedUid = (int)($staff['user_id'] ?? 0);
            $dupEmpStaff = DB::fetch(
                "SELECT id FROM staff WHERE LOWER(TRIM(staff_code)) = LOWER(?) AND id != ? LIMIT 1",
                [$employeeId, $id]
            );
            $dupEmpUser = DB::fetch(
                "SELECT id FROM users WHERE LOWER(TRIM(COALESCE(employee_id, ''))) = LOWER(?) AND id != ? LIMIT 1",
                [$employeeId, $linkedUid]
            );
            if ($dupEmpStaff || $dupEmpUser) {
                $this->flash('error', "Employee ID '{$employeeId}' is already assigned to another staff account.");
                $this->redirect($this->resolveStaffRedirectUrl($cid));
            }
        }

        if ($phone !== '') {
            $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
            if (strlen($cleanPhone) < 10 || strlen($cleanPhone) > 15) {
                $this->flash('error', 'Phone / mobile number must be 10 digits.');
                $this->redirect($this->resolveStaffRedirectUrl($cid));
            }
            $dupPhone = DB::fetch("SELECT id FROM staff WHERE phone = ? AND concern_id = ? AND id != ?", [$phone, $cid, $id]);
            if ($dupPhone) {
                $this->flash('error', "A staff member with phone number '{$phone}' already exists in this concern.");
                $this->redirect($this->resolveStaffRedirectUrl($cid));
            }
            $linkedUid = (int)($staff['user_id'] ?? 0);
            $phoneLast10 = substr($cleanPhone, -10);
            $dupUserPhone = DB::fetch(
                "SELECT id FROM users
                 WHERE id != ?
                   AND COALESCE(phone, '') != ''
                   AND (phone = ? OR RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', ''), '(', ''), ')', ''), 10) = ?)
                 LIMIT 1",
                [$linkedUid, $phone, $phoneLast10]
            );
            if ($dupUserPhone) {
                $this->flash('error', "The mobile number '{$phone}' is already registered with another login account.");
                $this->redirect($this->resolveStaffRedirectUrl($cid));
            }
        }

        if ($password !== '' && strlen($password) < 6) {
            $this->flash('error', 'Password must be at least 6 characters long.');
            $this->redirect($this->resolveStaffRedirectUrl($cid));
        }

        DB::beginTransaction();
        try {
            $passwordHash = $password !== '' ? password_hash($password, PASSWORD_BCRYPT) : $staff['password_hash'];

            // Sync with users login table
            $userId = !empty($staff['user_id']) ? (int)$staff['user_id'] : null;
            if (!$userId && $email !== '') {
                $foundUid = DB::fetchValue("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
                if ($foundUid) {
                    $userId = (int)$foundUid;
                }
            }
            if (!$userId && $phone !== '') {
                $foundUid = DB::fetchValue("SELECT id FROM users WHERE phone = ? LIMIT 1", [$phone]);
                if ($foundUid) {
                    $userId = (int)$foundUid;
                }
            }

            $userConcernId = $isAdminAccess ? null : $cid;
            $userEmailToSave = $email !== '' ? $email : null;
            if ($userId) {
                $uSql = "UPDATE users SET name = ?, employee_id = ?, email = ?, concern_id = ?, phone = ?, status = ?";
                $uParams = [$name, $employeeId !== '' ? $employeeId : null, $userEmailToSave, $userConcernId, $phone, $status];
                if ($password !== '') {
                    $uSql .= ", password_hash = ?";
                    $uParams[] = $passwordHash;
                }
                if ($roleId) {
                    $uSql .= ", role_id = ?";
                    $uParams[] = $roleId;
                }
                $uSql .= " WHERE id = ?";
                $uParams[] = $userId;
                DB::query($uSql, $uParams);
            } elseif ($email !== '' || $password !== '' || $roleId || $isAdminAccess || !empty($_POST['perms']) || !empty($_POST['has_perms_matrix'])) {
                $assignedRole = $roleId ?: (int)DB::fetchValue("SELECT id FROM roles WHERE (concern_id = ? OR concern_id IS NULL) AND name != 'Super Admin' LIMIT 1", [$cid]) ?: 3;
                $passHash = $passwordHash ?: password_hash('password123', PASSWORD_BCRYPT);
                DB::query(
                    "INSERT INTO users (concern_id, role_id, name, employee_id, email, password_hash, phone, status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$userConcernId, $assignedRole, $name, $employeeId !== '' ? $employeeId : null, $userEmailToSave, $passHash, $phone, $status]
                );
                $userId = (int)DB::lastInsertId();
            }

            DB::query(
                "UPDATE staff SET concern_id = ?, user_id = ?, staff_code = ?, name = ?, email = ?, password_hash = ?, phone = ?, designation = ?, department = ?, salary_type = ?, base_salary = ?, address = ?, status = ?, joining_date = ?
                 WHERE id = ?",
                [$cid, $userId, $employeeId !== '' ? $employeeId : $staff['staff_code'], $name, $email, $passwordHash, $phone, $designation, $department, $salaryType, $baseSalary, $address, $status, $joiningDate, $id]
            );

            if ($userId) {
                if (isset($_POST['concern_ids']) || $isAdminAccess) {
                    $updCids = isset($_POST['concern_ids']) ? array_map('intval', (array)$_POST['concern_ids']) : [];
                    if ($isAdminAccess) {
                        $allActiveCids = array_map('intval', array_column(
                            DB::fetchAll("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC"),
                            'id'
                        ));
                        $updCids = array_values(array_unique(array_merge($updCids, $allActiveCids)));
                    }
                    if ($cid > 0 && !in_array($cid, $updCids, true)) {
                        $updCids[] = $cid;
                    }
                    DB::query("DELETE FROM user_concerns WHERE user_id = ?", [$userId]);
                    $stmtUc = DB::pdo()->prepare("INSERT IGNORE INTO user_concerns (user_id, concern_id) VALUES (?, ?)");
                    foreach ($updCids as $authCid) {
                        if ($authCid > 0) {
                            $stmtUc->execute([$userId, $authCid]);
                        }
                    }
                } elseif ($cid) {
                    DB::query("INSERT IGNORE INTO user_concerns (user_id, concern_id) VALUES (?, ?)", [$userId, $cid]);
                }

                if (!empty($_POST['has_perms_matrix']) || isset($_POST['perms'])) {
                    $activePermCids = isset($updCids) ? $updCids : [$cid];
                    $postedPerms = isset($_POST['perms']) && is_array($_POST['perms']) ? $_POST['perms'] : [];
                    $this->persistUserPermissions($userId, $postedPerms, $activePermCids);
                }
            }

            AuditLog::record(
                $cid,
                'staff',
                $id,
                'STAFF_UPDATE',
                $staff,
                ['name' => $name, 'email' => $email, 'phone' => $phone, 'designation' => $designation, 'department' => $department, 'status' => $status, 'user_id' => $userId],
                "Updated staff record {$name}"
            );

            DB::commit();
            $this->flash('success', "Staff member '{$name}' updated successfully.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to update staff: ' . $e->getMessage());
        }

        $this->redirect($this->resolveStaffRedirectUrl($cid));
    }

    public function toggleStatus(): void {
        ModuleGuard::enforce('staff', 'edit');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $staff = DB::fetch("SELECT * FROM staff WHERE id = ?", [$id]);
        if (!$staff) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Staff record not found.'], 404);
                return;
            }
            $this->flash('error', 'Staff record not found.');
            $this->redirect($this->resolveStaffRedirectUrl());
        }

        $newStatus = $staff['status'] === 'active' ? 'inactive' : 'active';

        DB::beginTransaction();
        try {
            DB::query("UPDATE staff SET status = ? WHERE id = ?", [$newStatus, $id]);

            if (!empty($staff['user_id'])) {
                DB::query("UPDATE users SET status = ? WHERE id = ?", [$newStatus, (int)$staff['user_id']]);
            }

            AuditLog::record(
                (int)$staff['concern_id'],
                'staff',
                $id,
                'STAFF_STATUS_CHANGE',
                ['status' => $staff['status']],
                ['status' => $newStatus],
                "Staff member '{$staff['name']}' status changed from {$staff['status']} to {$newStatus}"
            );

            DB::commit();

            $msg = "Staff member '{$staff['name']}' has been " . ($newStatus === 'active' ? 'activated' : 'deactivated') . ".";
            if ($this->isAjax()) {
                $this->json(['success' => true, 'new_status' => $newStatus, 'message' => $msg]);
                return;
            }
            $this->flash('success', $msg);
        } catch (Exception $e) {
            DB::rollBack();
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $e->getMessage()], 500);
                return;
            }
            $this->flash('error', 'Failed to change staff status: ' . $e->getMessage());
        }

        $this->redirect($this->resolveStaffRedirectUrl((int)$staff['concern_id']));
    }

    public function delete(): void {
        ModuleGuard::enforce('staff', 'delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $staff = DB::fetch("SELECT * FROM staff WHERE id = ?", [$id]);
        if (!$staff) {
            $this->flash('error', 'Staff record not found.');
            $this->redirect($this->resolveStaffRedirectUrl());
        }

        $cid = (int)$staff['concern_id'];
        try {
            DB::query("DELETE FROM staff WHERE id = ?", [$id]);
            $this->flash('success', "Staff record '{$staff['name']}' [{$staff['staff_code']}] deleted successfully.");
        } catch (Exception $e) {
            $this->flash('error', 'Failed to delete staff: ' . $e->getMessage());
        }

        $this->redirect($this->resolveStaffRedirectUrl($cid));
    }

    public function export(): void {
        ModuleGuard::enforce('staff', 'view');
        $selectedCid = Auth::exportConcernId();
        $format = strtolower($_GET['format'] ?? 'excel');

        $sql = "SELECT s.*, c.name AS concern_name, c.code AS concern_code
                FROM staff s
                JOIN concerns c ON s.concern_id = c.id";
        $params = [];
        if ($selectedCid) {
            $sql .= " WHERE s.concern_id = ?";
            $params[] = $selectedCid;
        }
        $sql .= " ORDER BY s.id DESC";
        $staffList = DB::fetchAll($sql, $params);

        $headers = [
            'Staff Code', 'Name', 'Department', 'Designation', 'Phone / Mobile', 'Email', 
            'Salary Type', 'Base Salary (INR)', 'Status', 'Joining Date', 'Concern'
        ];

        $rows = [];
        $totSalary = 0;
        foreach ($staffList as $stf) {
            $sal = (float)($stf['base_salary'] ?? 0);
            $totSalary += $sal;
            $rows[] = [
                $stf['staff_code'],
                $stf['name'],
                $stf['department'] ?: 'General',
                $stf['designation'] ?: '-',
                $stf['phone'] ?: '-',
                $stf['email'] ?: '-',
                ucfirst($stf['salary_type'] ?: 'Monthly'),
                number_format($sal, 2),
                strtoupper($stf['status'] ?? 'ACTIVE'),
                $stf['joining_date'] ? date('d M Y', strtotime($stf['joining_date'])) : '-',
                $stf['concern_name'] ?? 'Consolidated'
            ];
        }

        $totals = ['Total Staff: ' . count($staffList), '', '', '', '', '', 'Total Payroll:', number_format($totSalary, 2), '', '', ''];

        $metadata = [
            'Report Title' => 'Staff Directory Register Report',
            'Generated At' => date('d M Y, h:i A'),
            'Total Staff'  => count($staffList),
            'Concern'      => $selectedCid ? ($staffList[0]['concern_name'] ?? 'Concern #' . $selectedCid) : 'All Concerns'
        ];

        $filename = 'staff_register_' . date('Ymd_His');

        if ($format === 'pdf') {
            ExportService::renderPdfView('Staff Directory Register Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            ExportService::downloadCsv($filename, $headers, $rows);
        } else {
            ExportService::downloadExcel($filename, 'Staff Directory Register Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function exportRoles(): void {
        ModuleGuard::enforce('staff', 'view');
        $selectedCid = Auth::exportConcernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = is_scalar($_GET['period'] ?? null) ? (string)$_GET['period'] : 'all';
        $singleDate = is_scalar($_GET['single_date'] ?? null) ? (string)$_GET['single_date'] : null;
        $fromDate = is_scalar($_GET['from_date'] ?? null) ? (string)$_GET['from_date'] : null;
        $toDate = is_scalar($_GET['to_date'] ?? null) ? (string)$_GET['to_date'] : null;
        $dateScope = ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT s.*, c.name AS concern_name, c.code AS concern_code,
                       u.email AS user_email, u.role_id, u.status AS user_status,
                       r.name AS role_name
                FROM staff s
                JOIN concerns c ON s.concern_id = c.id
                LEFT JOIN users u ON s.user_id = u.id
                LEFT JOIN roles r ON u.role_id = r.id
                WHERE 1=1";
        $params = [];
        if ($selectedCid) {
            $sql .= " AND s.concern_id = ?";
            $params[] = $selectedCid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $sql .= " AND DATE(s.created_at) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        $sql .= " ORDER BY s.id DESC";
        $staffMembers = DB::fetchAll($sql, $params);
        $this->attachResolvedRoleDisplay($staffMembers);

        // Fetch authorized concerns per user
        $userConcernsMap = [];
        $userConcerns = DB::fetchAll("SELECT uc.user_id, c.name, c.code FROM user_concerns uc JOIN concerns c ON uc.concern_id = c.id WHERE c.status = 'active'");
        foreach ($userConcerns as $uc) {
            $userConcernsMap[$uc['user_id']][] = "{$uc['name']} ({$uc['code']})";
        }

        $headers = [
            'Staff Code', 'Name', 'Home Concern', 'Designation / Dept', 'Login Account',
            'System Role', 'Authorized Concerns', 'Status'
        ];

        $rows = [];
        foreach ($staffMembers as $stf) {
            $uid = $stf['user_id'] ?? null;
            $authConcerns = ($uid && !empty($userConcernsMap[$uid])) ? implode(', ', $userConcernsMap[$uid]) : ($stf['concern_name'] ?? '-');
            $rows[] = [
                $stf['staff_code'],
                $stf['name'],
                $stf['concern_name'] ?? 'Consolidated',
                $stf['designation'] ?: ($stf['department'] ?: 'General'),
                $stf['user_email'] ?: ($stf['email'] ?: 'No Login'),
                $stf['role_name'] ?: 'None (Staff Only)',
                $authConcerns,
                strtoupper($stf['status'] ?? 'ACTIVE')
            ];
        }

        $totals = ['Total Records: ' . count($staffMembers), '', '', '', '', '', '', ''];
        $metadata = [
            'Report Title' => 'Staff Role & Module Access Assignment Register',
            'Scope / Period' => $dateScope['label'] ?? 'All Time',
            'Generated At' => date('d M Y, h:i A'),
            'Total Staff'  => count($staffMembers),
            'Concern'      => $selectedCid ? ($staffMembers[0]['concern_name'] ?? 'Concern #' . $selectedCid) : 'All Concerns'
        ];

        $filename = 'staff_roles_permissions_' . date('Ymd_His');

        if ($format === 'pdf') {
            ExportService::renderPdfView('Staff Role & Access Assignments', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            ExportService::downloadExcel($filename, 'Staff Role & Access Assignments', $metadata, $headers, $rows, $totals);
        }
    }

    public function roles(): void {
        ModuleGuard::enforce('staff', 'view');
        $this->ensureSchema();
        $allConcerns = DB::fetchAll("SELECT id, name, code, status FROM concerns WHERE status = 'active' ORDER BY name ASC");
        $concernFilter = isset($_GET['concern_id']) && $_GET['concern_id'] !== '' ? (int)$_GET['concern_id'] : null;

        $roleSql = "SELECT r.id, r.name, r.description, r.status, r.concern_id, r.created_at,
                           c.name AS concern_name, c.code AS concern_code,
                           COUNT(DISTINCT u.id) AS assigned_users_count,
                           COUNT(DISTINCT s.id) AS assigned_staff_count,
                           GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') AS assigned_staff_names
                    FROM roles r
                    LEFT JOIN concerns c ON r.concern_id = c.id
                    LEFT JOIN users u ON u.role_id = r.id
                    LEFT JOIN staff s ON s.user_id = u.id
                    WHERE r.name NOT IN ('Super Admin', 'Concern Administrator')";
        $roleParams = [];
        if ($concernFilter) {
            $roleSql .= " AND (r.concern_id = ? OR r.concern_id IS NULL)";
            $roleParams[] = $concernFilter;
        }
        $roleSql .= " GROUP BY r.id ORDER BY (r.concern_id IS NULL) DESC, r.id ASC";
        $allRoles = DB::fetchAll($roleSql, $roleParams);

        $assignedRolesCount = 0;
        foreach ($allRoles as $r) {
            if ((int)($r['assigned_staff_count'] ?? 0) > 0 || (int)($r['assigned_users_count'] ?? 0) > 0) {
                $assignedRolesCount++;
            }
        }
        $unassignedRolesCount = max(0, count($allRoles) - $assignedRolesCount);

        $search = trim($_GET['search'] ?? '');

        $sql = "SELECT s.*, c.name AS concern_name, c.code AS concern_code,
                       u.email AS user_email, u.role_id, u.status AS user_status,
                       r.name AS role_name
                FROM staff s
                JOIN concerns c ON s.concern_id = c.id
                LEFT JOIN users u ON s.user_id = u.id
                LEFT JOIN roles r ON u.role_id = r.id
                WHERE 1=1";
        $params = [];

        if ($concernFilter) {
            $sql .= " AND s.concern_id = ?";
            $params[] = $concernFilter;
        }

        if ($search !== '') {
            $sql .= " AND (s.name LIKE ? OR s.staff_code LIKE ? OR s.phone LIKE ? OR s.email LIKE ? OR s.designation LIKE ?)";
            $term = "%{$search}%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " ORDER BY s.id DESC";
        $staffMembers = DB::fetchAll($sql, $params);
        $this->attachResolvedRoleDisplay($staffMembers);
        $staffWithRolesCount = count(array_filter($staffMembers, fn($s) => !empty($s['role_name'])));

        // Map user concerns for users
        $userConcernsMap = [];
        $userIds = array_values(array_filter(array_unique(array_column($staffMembers, 'user_id'))));
        if (!empty($userIds)) {
            $inClause = implode(',', array_map('intval', $userIds));
            $ucRows = DB::fetchAll("SELECT uc.user_id, uc.concern_id, c.name AS concern_name, c.code AS concern_code
                                    FROM user_concerns uc
                                    JOIN concerns c ON uc.concern_id = c.id
                                    WHERE uc.user_id IN ({$inClause})");
            foreach ($ucRows as $row) {
                $userConcernsMap[$row['user_id']][] = [
                    'id'   => (int)$row['concern_id'],
                    'name' => $row['concern_name'],
                    'code' => $row['concern_code']
                ];
            }
        }

        $matrixCtx = $this->buildStaffModuleMatrixContext();
        $modules = $matrixCtx['modules'];

        $activeTab = ($_GET['tab'] ?? 'staff') === 'matrix' ? 'matrix' : 'staff';
        $selectedRoleId = (int)($_GET['matrix_role_id'] ?? 0);
        if (!$selectedRoleId && !empty($allRoles)) {
            $selectedRoleId = (int)$allRoles[0]['id'];
        }

        $matrixPerms = [];
        if ($selectedRoleId) {
            $rpRows = DB::fetchAll("SELECT * FROM role_permissions WHERE role_id = ?", [$selectedRoleId]);
            foreach ($rpRows as $rp) {
                $matrixPerms[$rp['module_id']] = [
                    'can_view'       => (int)$rp['can_view'],
                    'can_add'        => (int)$rp['can_add'],
                    'can_edit'       => (int)$rp['can_edit'],
                    'can_delete'     => (int)$rp['can_delete'],
                    'can_edit_price' => (int)($rp['can_edit_price'] ?? 0),
                ];
            }
        }

        // All roles permissions map for instant view and modal editing
        $allRolePerms = [];
        $rpAllRows = DB::fetchAll(
            "SELECT role_id, module_id, MAX(can_view) AS can_view, MAX(can_add) AS can_add,
                    MAX(can_edit) AS can_edit, MAX(can_delete) AS can_delete, MAX(can_edit_price) AS can_edit_price
             FROM role_permissions
             GROUP BY role_id, module_id"
        );
        foreach ($rpAllRows as $rp) {
            $allRolePerms[(int)$rp['role_id']][(int)$rp['module_id']] = [
                'view'       => (int)$rp['can_view'],
                'add'        => (int)$rp['can_add'],
                'edit'       => (int)$rp['can_edit'],
                'delete'     => (int)$rp['can_delete'],
                'edit_price' => (int)($rp['can_edit_price'] ?? 0),
            ];
        }

        $this->render('concern/staff_roles', [
            'pageTitle'            => 'Staff Role & Access Assignment',
            'currentModule'        => 'staff',
            'currentSubModule'     => 'roles',
            'allConcerns'          => $allConcerns,
            'allRoles'             => $allRoles,
            'allRolePerms'         => $allRolePerms,
            'assignedRolesCount'   => $assignedRolesCount,
            'unassignedRolesCount' => $unassignedRolesCount,
            'staffWithRolesCount'  => $staffWithRolesCount,
            'modules'              => $modules,
            'groupedModules'       => $matrixCtx['groupedModules'],
            'groupOrder'           => $matrixCtx['groupOrder'],
            'concernModules'       => $matrixCtx['concernModules'],
            'staffMembers'         => $staffMembers,
            'userConcernsMap'      => $userConcernsMap,
            'concernFilter'        => $concernFilter,
            'search'               => $search,
            'activeTab'            => $activeTab,
            'selectedRoleId'       => $selectedRoleId,
            'matrixPerms'          => $matrixPerms,
        ]);
    }

    public function assignRole(): void {
        $this->validateCsrf();

        $staffId = (int)($_POST['staff_id'] ?? 0);
        $roleId = (int)($_POST['role_id'] ?? 0);
        $concernIds = array_map('intval', (array)($_POST['concern_ids'] ?? []));
        $email = trim($_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? '');

        $staff = DB::fetch("SELECT * FROM staff WHERE id = ?", [$staffId]);
        if (!$staff) {
            $this->flash('error', 'Staff record not found.');
            $this->redirect('/m/staff/roles');
        }

        DB::beginTransaction();
        try {
            $userId = !empty($staff['user_id']) ? (int)$staff['user_id'] : null;

            if (!$userId) {
                if (!$email) {
                    $email = $staff['email'] ?: ('staff_' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $staff['staff_code'])) . '@invento.com');
                }
                $existingUser = DB::fetch("SELECT id, role_id FROM users WHERE email = ?", [$email]);
                if ($existingUser) {
                    $userId = (int)$existingUser['id'];
                    $effectiveRoleId = $roleId > 0 ? $roleId : ((int)($existingUser['role_id'] ?? 0) ?: 3);
                    $updateSql = "UPDATE users SET role_id = ?, status = 'active'";
                    $uParams = [$effectiveRoleId];
                    if ($password) {
                        $updateSql .= ", password_hash = ?";
                        $uParams[] = password_hash($password, PASSWORD_BCRYPT);
                    }
                    $updateSql .= " WHERE id = ?";
                    $uParams[] = $userId;
                    DB::query($updateSql, $uParams);
                } else {
                    $pass = $password ?: 'password123';
                    $passwordHash = password_hash($pass, PASSWORD_BCRYPT);
                    DB::query(
                        "INSERT INTO users (concern_id, role_id, name, email, password_hash, phone, status, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())",
                        [$staff['concern_id'], $roleId ?: 3, $staff['name'], $email, $passwordHash, $staff['phone']]
                    );
                    $userId = (int)DB::lastInsertId();
                }

                DB::query("UPDATE staff SET user_id = ?, email = ? WHERE id = ?", [$userId, $email, $staffId]);
            } else {
                $setClauses = [];
                $uParams = [];
                if ($roleId > 0) {
                    $setClauses[] = "role_id = ?";
                    $uParams[] = $roleId;
                }
                if ($email) {
                    $setClauses[] = "email = ?";
                    $uParams[] = $email;
                }
                if ($password) {
                    $setClauses[] = "password_hash = ?";
                    $uParams[] = password_hash($password, PASSWORD_BCRYPT);
                }
                if (!empty($setClauses)) {
                    $uParams[] = $userId;
                    DB::query("UPDATE users SET " . implode(', ', $setClauses) . " WHERE id = ?", $uParams);
                }

                if ($email) {
                    DB::query("UPDATE staff SET email = ? WHERE id = ?", [$email, $staffId]);
                }
            }

            if ($userId) {
                // If custom permissions submitted for this staff member, save to user_permissions
                if (!empty($_POST['is_custom_perms']) && !empty($_POST['custom_perms'])) {
                    $this->persistUserPermissions($userId, (array)$_POST['custom_perms'], $concernIds);
                }

                DB::query("DELETE FROM user_concerns WHERE user_id = ?", [$userId]);

                if (empty($concernIds)) {
                    $concernIds = [(int)$staff['concern_id']];
                }

                $stmt = DB::pdo()->prepare("INSERT IGNORE INTO user_concerns (user_id, concern_id) VALUES (?, ?)");
                foreach ($concernIds as $cid) {
                    if ($cid > 0) {
                        $stmt->execute([$userId, $cid]);
                    }
                }
            }

            AuditLog::record(
                (int)$staff['concern_id'],
                'users',
                $userId,
                'ROLE_ASSIGN',
                null,
                ['staff_id' => $staffId, 'role_id' => $roleId, 'concern_ids' => $concernIds],
                "Assigned role #{$roleId} and location access for staff {$staff['name']}"
            );

            DB::commit();
            $this->flash('success', "Role and concern access updated successfully for '{$staff['name']}'.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to assign role: ' . $e->getMessage());
        }

        $this->redirect('/m/staff/roles');
    }

    public function apiGetUserPermissions(): void {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        try {
            $this->ensureSchema();
            $staffId = (int)($_GET['staff_id'] ?? 0);
            $userId = (int)($_GET['user_id'] ?? 0);
            $requestedConcernId = (int)($_GET['concern_id'] ?? 0);

            $staff = null;
            if ($staffId) {
                $staff = DB::fetch("SELECT s.*, c.name AS concern_name, c.code AS concern_code FROM staff s JOIN concerns c ON s.concern_id = c.id WHERE s.id = ?", [$staffId]);
                if ($staff && !empty($staff['user_id'])) {
                    $userId = (int)$staff['user_id'];
                } elseif ($staff) {
                    if (!empty($staff['email'])) {
                        $userId = (int)DB::fetchValue("SELECT id FROM users WHERE email = ? LIMIT 1", [$staff['email']]);
                    }
                    if (!$userId && !empty($staff['phone'])) {
                        $userId = (int)DB::fetchValue("SELECT id FROM users WHERE phone = ? LIMIT 1", [$staff['phone']]);
                    }
                    if ($userId > 0) {
                        DB::query("UPDATE staff SET user_id = ? WHERE id = ?", [$userId, $staffId]);
                    }
                }
            }

            $user = null;
            if ($userId) {
                $user = DB::fetch("SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.id = ?", [$userId]);
                if (!$staff && $user) {
                    $staff = DB::fetch("SELECT * FROM staff WHERE user_id = ?", [$userId]);
                }
            }

            if (!$user) {
                echo json_encode([
                    'success' => true,
                    'has_user_account' => false,
                    'staff' => $staff,
                    'concern_ids' => !empty($staff['concern_id']) ? [(int)$staff['concern_id']] : [],
                    'message' => 'This staff member does not have an active system login account yet. Please assign a role first.'
                ], JSON_INVALID_UTF8_SUBSTITUTE);
                exit;
            }

            $roleId = (int)$user['role_id'];
            $authorizedConcernIds = array_map(
                'intval',
                array_column(
                    DB::fetchAll("SELECT concern_id FROM user_concerns WHERE user_id = ?", [$userId]),
                    'concern_id'
                )
            );
            $staffConcernId = (int)($staff['concern_id'] ?? 0);
            if ($staffConcernId > 0 && !in_array($staffConcernId, $authorizedConcernIds, true)) {
                $authorizedConcernIds[] = $staffConcernId;
            }
            $authorizedConcernIds = array_values(array_unique(array_filter($authorizedConcernIds)));
            $staffCid = in_array($requestedConcernId, $authorizedConcernIds, true)
                ? $requestedConcernId
                : $staffConcernId;

            // 1. Role permissions
            $rolePerms = [];
            $rpRows = DB::fetchAll(
                "SELECT module_id, MAX(can_view) AS can_view, MAX(can_add) AS can_add,
                        MAX(can_edit) AS can_edit, MAX(can_delete) AS can_delete, MAX(can_edit_price) AS can_edit_price
                 FROM role_permissions
                 WHERE role_id = ?
                 GROUP BY module_id",
                [$roleId]
            );
            foreach ($rpRows as $rp) {
                $rolePerms[(int)$rp['module_id']] = [
                    'view'       => (int)$rp['can_view'],
                    'add'        => (int)$rp['can_add'],
                    'edit'       => (int)$rp['can_edit'],
                    'delete'     => (int)$rp['can_delete'],
                    'edit_price' => (int)($rp['can_edit_price'] ?? 0),
                ];
            }

            // 2. User specific overrides (null = inherit, 1 = grant, 0 = deny)
            $userOverrides = [];
            $upCols = array_column(DB::fetchAll("DESCRIBE user_permissions"), 'Field');
            $hasConcernCol = in_array('concern_id', $upCols, true);
            $overrideQuery = static function (string $scopeClause, array $params): array {
                return DB::fetchAll(
                    "SELECT module_id, MAX(can_view) AS can_view, MAX(can_add) AS can_add,
                            MAX(can_edit) AS can_edit, MAX(can_delete) AS can_delete, MAX(can_edit_price) AS can_edit_price
                     FROM user_permissions
                     WHERE user_id = ? {$scopeClause}
                     GROUP BY module_id",
                    $params
                );
            };
            $globalRows = $hasConcernCol
                ? $overrideQuery("AND concern_id IS NULL", [$userId])
                : $overrideQuery('', [$userId]);
            foreach ($globalRows as $up) {
                $userOverrides[(int)$up['module_id']] = [
                    'view'       => $up['can_view'] === null ? null : (int)$up['can_view'],
                    'add'        => $up['can_add'] === null ? null : (int)$up['can_add'],
                    'edit'       => $up['can_edit'] === null ? null : (int)$up['can_edit'],
                    'delete'     => $up['can_delete'] === null ? null : (int)$up['can_delete'],
                    'edit_price' => !isset($up['can_edit_price']) || $up['can_edit_price'] === null ? null : (int)$up['can_edit_price'],
                ];
            }
            if ($hasConcernCol && $staffCid > 0) {
                $concernRows = $overrideQuery("AND concern_id = ?", [$userId, $staffCid]);
                foreach ($concernRows as $up) {
                    $userOverrides[(int)$up['module_id']] = [
                        'view'       => $up['can_view'] === null ? null : (int)$up['can_view'],
                        'add'        => $up['can_add'] === null ? null : (int)$up['can_add'],
                        'edit'       => $up['can_edit'] === null ? null : (int)$up['can_edit'],
                        'delete'     => $up['can_delete'] === null ? null : (int)$up['can_delete'],
                        'edit_price' => !isset($up['can_edit_price']) || $up['can_edit_price'] === null ? null : (int)$up['can_edit_price'],
                    ];
                }
            }

            // 3. Compute effective permissions
            $this->ensureBackupModule();
            $modules = DB::fetchAll("SELECT id, name, code, group_name FROM modules WHERE code NOT IN ('cash', 'expense') ORDER BY group_name, sort_order, id");
            $effective = [];
            foreach ($modules as $m) {
                $mid = (int)$m['id'];
                $r = $rolePerms[$mid] ?? ['view' => 0, 'add' => 0, 'edit' => 0, 'delete' => 0, 'edit_price' => 0];
                $u = $userOverrides[$mid] ?? ['view' => null, 'add' => null, 'edit' => null, 'delete' => null, 'edit_price' => null];

                $actions = ['view', 'add', 'edit', 'delete', 'edit_price'];
                $eff = [];
                foreach ($actions as $act) {
                    if (isset($u[$act]) && $u[$act] !== null) {
                        $eff[$act] = [
                            'allowed' => (bool)$u[$act],
                            'source'  => $u[$act] == 1 ? 'granted_override' : 'denied_override',
                        ];
                    } else {
                        $eff[$act] = [
                            'allowed' => !empty($r[$act]),
                            'source'  => 'inherited_role',
                        ];
                    }
                }

                // Enforce CRUD hierarchy: without view permission, add/edit/delete/edit_price cannot be granted
                if (empty($eff['view']['allowed'])) {
                    $eff['add']['allowed'] = false;
                    $eff['edit']['allowed'] = false;
                    $eff['delete']['allowed'] = false;
                    $eff['edit_price']['allowed'] = false;
                }

                $effective[$mid] = $eff;
            }

        $displayRoleName = $this->resolveStaffDisplayRole((int)$user['id'], (string)($user['role_name'] ?? ''));

            echo json_encode([
                'success'          => true,
                'has_user_account' => true,
                'csrf_token'       => Auth::csrfToken(),
                'staff'            => $staff,
                'concern_ids'      => $authorizedConcernIds,
                'is_admin_access'  => ($user['concern_id'] === null),
                'user'             => [
                    'id'        => (int)$user['id'],
                    'name'      => $user['name'],
                    'email'     => $user['email'],
                    'role_id'   => $roleId,
                    'role_name' => $displayRoleName,
                    'status'    => $user['status'],
                ],
                'modules'          => $modules,
                'role_permissions' => $rolePerms,
                'user_overrides'   => $userOverrides,
                'effective'        => $effective,
            ], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Throwable $e) {
            error_log('apiGetUserPermissions error: ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'error'   => 'Failed to load permissions.'
            ]);
        }
        exit;
    }

    public function saveUserPermissions(): void {
        $this->validateCsrf();

        $userId = (int)($_POST['user_id'] ?? 0);
        $staffId = (int)($_POST['staff_id'] ?? 0);

        if (!$userId && $staffId) {
            $userId = (int)DB::fetchValue("SELECT user_id FROM staff WHERE id = ?", [$staffId]);
        }

        if (!$userId) {
            if ($this->isAjax()) {
                if (!headers_sent()) header('Content-Type: application/json');
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'A valid user login account is required to assign custom permissions.']);
                exit;
            }
            $this->flash('error', 'A valid user login account is required to assign custom permissions.');
            $this->redirect('/m/staff/roles');
        }

        $overrides = (array)($_POST['overrides'] ?? []);

        DB::beginTransaction();
        try {
            $this->persistUserPermissions($userId, $overrides, []);

            AuditLog::record(
                Auth::concernId(),
                'user_permissions',
                $userId,
                'PERMISSIONS_UPDATE',
                null,
                $overrides,
                "Updated individual permission overrides for user #{$userId}"
            );

            DB::commit();

            // If the current user's own permissions were modified, refresh session
            if ($userId === Auth::id()) {
                $roleId = (int)($_SESSION['user']['role_id'] ?? 0);
                Auth::loadPermissions($userId, $roleId);
            }

            $msg = "Individual permissions updated successfully.";
            if ($this->isAjax()) {
                if (!headers_sent()) header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => $msg]);
                exit;
            }
            $this->flash('success', $msg);
        } catch (Exception $e) {
            DB::rollBack();
            if ($this->isAjax()) {
                if (!headers_sent()) header('Content-Type: application/json');
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                exit;
            }
            $this->flash('error', 'Failed to save individual permissions: ' . $e->getMessage());
        }

        $this->redirect('/m/staff/roles');
    }

    public static function parseOverrideValue($val): ?int {
        if ($val === null || $val === '' || $val === 'inherit') {
            return null;
        }
        if ($val === 1 || $val === '1' || $val === 'grant') {
            return 1;
        }
        if ($val === 0 || $val === '0' || $val === 'deny') {
            return 0;
        }
        return null;
    }

    private function isAjax(): bool {
        return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
    }

    private function roleNameExists(string $name, ?int $concernId, ?int $excludeRoleId = null): bool {
        $sql = "SELECT id FROM roles WHERE LOWER(name) = LOWER(?) AND concern_id <=> ?";
        $params = [$name, $concernId];
        if ($excludeRoleId !== null) {
            $sql .= " AND id != ?";
            $params[] = $excludeRoleId;
        }
        return (bool)DB::fetch($sql . " LIMIT 1", $params);
    }

    public function apiGetRolePermissions(): void {
        $roleId = (int)($_GET['role_id'] ?? 0);
        $perms = [];
        if ($roleId) {
            $rows = DB::fetchAll(
                "SELECT module_id, MAX(can_view) AS can_view, MAX(can_add) AS can_add,
                        MAX(can_edit) AS can_edit, MAX(can_delete) AS can_delete, MAX(can_edit_price) AS can_edit_price
                 FROM role_permissions
                 WHERE role_id = ?
                 GROUP BY module_id",
                [$roleId]
            );
            foreach ($rows as $r) {
                $perms[(int)$r['module_id']] = [
                    'view'       => (int)$r['can_view'],
                    'add'        => (int)$r['can_add'],
                    'edit'       => (int)$r['can_edit'],
                    'delete'     => (int)$r['can_delete'],
                    'edit_price' => (int)($r['can_edit_price'] ?? 0),
                ];
            }
        }
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['success' => true, 'role_id' => $roleId, 'permissions' => $perms]);
        exit;
    }

    public function saveRolePermissions(): void {
        ModuleGuard::enforce('staff', 'edit');
        $this->validateCsrf();
        $roleId = (int)($_POST['role_id'] ?? 0);
        $permissions = $_POST['perms'] ?? [];

        if (!$roleId) {
            $this->flash('error', 'Please select a valid role to configure.');
            $this->redirect('/m/staff/roles?tab=matrix');
        }

        DB::beginTransaction();
        try {
            $roleRow = DB::fetch("SELECT name, concern_id FROM roles WHERE id = ?", [$roleId]);
            $roleConcernId = (int)($roleRow['concern_id'] ?? 0);
            $allowedConcernMods = null;
            if ($roleConcernId > 0) {
                $cmRows = DB::fetchAll("SELECT module_id FROM concern_modules WHERE concern_id = ? AND enabled = 1", [$roleConcernId]);
                $allowedConcernMods = array_fill_keys(array_map('intval', array_column($cmRows, 'module_id')), true);
            }

            $modules = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0");
            $stmt = DB::pdo()->prepare(
                "INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE can_view = VALUES(can_view), can_add = VALUES(can_add), can_edit = VALUES(can_edit), can_delete = VALUES(can_delete), can_edit_price = VALUES(can_edit_price)"
            );

            foreach ($modules as $m) {
                $mid = (int)$m['id'];
                if ($allowedConcernMods !== null && !isset($allowedConcernMods[$mid])) {
                    $canView = $canAdd = $canEdit = $canDelete = $canEditPrice = 0;
                } else {
                    $canView = !empty($permissions[$mid]['view']) ? 1 : 0;
                    $canAdd = !empty($permissions[$mid]['add']) ? 1 : 0;
                    $canEdit = !empty($permissions[$mid]['edit']) ? 1 : 0;
                    $canDelete = !empty($permissions[$mid]['delete']) ? 1 : 0;
                    $canEditPrice = !empty($permissions[$mid]['edit_price']) ? 1 : 0;
                    if (!$canView) {
                        $canAdd = $canEdit = $canDelete = $canEditPrice = 0;
                    }
                }

                $stmt->execute([$roleId, $mid, $canView, $canAdd, $canEdit, $canDelete, $canEditPrice]);
            }

            $roleName = ($roleRow['name'] ?? '') ?: "Role #{$roleId}";

            AuditLog::record(
                Auth::concernId(),
                'role_permissions',
                $roleId,
                'ROLE_PERMISSIONS_UPDATE',
                null,
                ['role_id' => $roleId, 'permissions' => $permissions],
                "Updated CRUD permissions for role {$roleName}"
            );

            DB::commit();

            // If the current user has this role, refresh session
            if ((int)($_SESSION['user']['role_id'] ?? 0) === $roleId) {
                Auth::loadPermissions((int)Auth::id(), $roleId);
            }

            $this->flash('success', "CRUD permissions updated successfully for '{$roleName}'.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to update permissions: ' . $e->getMessage());
        }

        $this->redirect('/m/staff/roles?tab=matrix&matrix_role_id=' . $roleId);
    }

    public function createRoleView(): void {
        ModuleGuard::enforce('staff', 'create');
        $this->ensureSchema();
        $allConcerns = DB::fetchAll("SELECT id, name, code, status FROM concerns WHERE status = 'active' ORDER BY name ASC");

        // Determine active concern context
        $selectedCid = null;
        if (!empty($_GET['concern_id'])) {
            $selectedCid = (int)$_GET['concern_id'];
            $_SESSION['staff_selected_concern_id'] = $selectedCid;
        } elseif (!empty($_SESSION['staff_selected_concern_id'])) {
            $selectedCid = (int)$_SESSION['staff_selected_concern_id'];
        } else {
            $selectedCid = Auth::concernId();
        }

        // If no concern selected, default to the first active concern
        if (!$selectedCid && !empty($allConcerns)) {
            $selectedCid = (int)$allConcerns[0]['id'];
        }

        $matrixCtx = $this->buildStaffModuleMatrixContext();
        
        $oldInput = $_SESSION['_old_input'] ?? [];
        unset($_SESSION['_old_input']);

        $this->render('concern/role_create', [
            'pageTitle'        => 'Add New Role',
            'currentModule'    => 'staff',
            'currentSubModule' => 'roles',
            'allConcerns'      => $allConcerns,
            'selectedCid'      => $selectedCid,
            'concernModules'   => $matrixCtx['concernModules'],
            'modules'          => $matrixCtx['modules'],
            'groupedModules'   => $matrixCtx['groupedModules'],
            'groupOrder'       => $matrixCtx['groupOrder'],
            'oldInput'         => $oldInput,
        ]);
    }

    public function storeRole(): void {
        ModuleGuard::enforce('staff', 'create');
        $this->validateCsrf();
        $name = trim($_POST['name'] ?? '');
        $description = 'Standard operational permissions.';
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $concernId = Auth::concernId() ?: (!empty($_POST['concern_id']) ? (int)$_POST['concern_id'] : null);
        $perms = (array)($_POST['perms'] ?? []);

        if ($name === '') {
            $nextRoleNum = (int)DB::fetchValue("SELECT COUNT(*) FROM roles WHERE name NOT IN ('Super Admin', 'Concern Administrator')") + 1;
            $name = 'Role #' . $nextRoleNum;
        }

        if ($this->roleNameExists($name, $concernId)) {
            $_SESSION['_old_input'] = $_POST;
            $this->flash('error', "A role named '{$name}' already exists for this concern.");
            $this->redirect('/m/staff/roles/create');
        }

        DB::beginTransaction();
        try {
            DB::query(
                "INSERT INTO roles (concern_id, name, description, status, created_at) VALUES (?, ?, ?, ?, NOW())",
                [$concernId, $name, $description, $status]
            );
            $newRoleId = (int)DB::lastInsertId();

            $allowedConcernMods = null;
            if ($concernId && $concernId > 0) {
                $cmRows = DB::fetchAll("SELECT module_id FROM concern_modules WHERE concern_id = ? AND enabled = 1", [$concernId]);
                $allowedConcernMods = array_fill_keys(array_map('intval', array_column($cmRows, 'module_id')), true);
            }

            $modules = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0 AND group_name != 'Super Admin' AND code != 'cash'");
            $stmt = DB::pdo()->prepare(
                "INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE can_view = VALUES(can_view), can_add = VALUES(can_add), can_edit = VALUES(can_edit), can_delete = VALUES(can_delete), can_edit_price = VALUES(can_edit_price)"
            );

            foreach ($modules as $m) {
                $mid = (int)$m['id'];
                if ($allowedConcernMods !== null && !isset($allowedConcernMods[$mid])) {
                    $canView = $canAdd = $canEdit = $canDelete = $canEditPrice = 0;
                } else {
                    $canView = !empty($perms[$mid]['view']) ? 1 : 0;
                    $canAdd = !empty($perms[$mid]['add']) ? 1 : 0;
                    $canEdit = !empty($perms[$mid]['edit']) ? 1 : 0;
                    $canDelete = !empty($perms[$mid]['delete']) ? 1 : 0;
                    $canEditPrice = !empty($perms[$mid]['edit_price']) ? 1 : 0;
                    if (!$canView) {
                        $canAdd = 0;
                        $canEdit = 0;
                        $canDelete = 0;
                        $canEditPrice = 0;
                    }
                }
                $stmt->execute([$newRoleId, $mid, $canView, $canAdd, $canEdit, $canDelete, $canEditPrice]);
            }

            AuditLog::record(
                $concernId,
                'roles',
                $newRoleId,
                'ROLE_CREATE',
                null,
                ['name' => $name, 'description' => $description, 'status' => $status, 'concern_id' => $concernId],
                "Created role {$name}"
            );

            DB::commit();

            $this->flash('success', "Role '{$name}' created and permissions provisioned successfully.");
            $this->redirect('/m/staff/roles');
        } catch (\Throwable $e) {
            DB::rollBack();
            error_log('StaffController storeRole error: ' . $e->getMessage());
            $_SESSION['_old_input'] = $_POST;
            $this->flash('error', 'Failed to create role: ' . $e->getMessage());
            $this->redirect('/m/staff/roles/create');
        }
    }

    public function updateRole(): void {
        ModuleGuard::enforce('staff', 'edit');
        $this->validateCsrf();

        $roleId = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '') ?: 'Standard operational permissions.';
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $concernId = isset($_POST['concern_id']) && $_POST['concern_id'] !== '' ? (int)$_POST['concern_id'] : null;
        if ($concernId === 0) {
            $concernId = null;
        }
        $perms = (array)($_POST['perms'] ?? []);

        if ($roleId <= 1) {
            $this->flash('error', 'The primary Master Super Admin role cannot be modified.');
            $this->redirect('/m/staff/roles');
        }

        if (!$name) {
            $this->flash('error', 'Role name cannot be empty.');
            $this->redirect('/m/staff/roles');
        }

        if ($this->roleNameExists($name, $concernId, $roleId)) {
            $this->flash('error', "A role named '{$name}' already exists for this concern.");
            $this->redirect('/m/staff/roles');
        }

        DB::beginTransaction();
        try {
            DB::query(
                "UPDATE roles SET name = ?, description = ?, status = ?, concern_id = ? WHERE id = ?",
                [$name, $description, $status, $concernId, $roleId]
            );

            // Update role permissions (scoped to concern's enabled modules)
            $allowedConcernMods = null;
            if ($concernId && $concernId > 0) {
                $cmRows = DB::fetchAll("SELECT module_id FROM concern_modules WHERE concern_id = ? AND enabled = 1", [$concernId]);
                $allowedConcernMods = array_fill_keys(array_map('intval', array_column($cmRows, 'module_id')), true);
            }

            $modules = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0 AND group_name != 'Super Admin' AND code != 'cash'");
            $stmt = DB::pdo()->prepare(
                "INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE can_view = VALUES(can_view), can_add = VALUES(can_add), can_edit = VALUES(can_edit), can_delete = VALUES(can_delete), can_edit_price = VALUES(can_edit_price)"
            );

            foreach ($modules as $m) {
                $mid = (int)$m['id'];
                if ($allowedConcernMods !== null && !isset($allowedConcernMods[$mid])) {
                    $canView = $canAdd = $canEdit = $canDelete = $canEditPrice = 0;
                } else {
                    $canView = !empty($perms[$mid]['view']) ? 1 : 0;
                    $canAdd = !empty($perms[$mid]['add']) ? 1 : 0;
                    $canEdit = !empty($perms[$mid]['edit']) ? 1 : 0;
                    $canDelete = !empty($perms[$mid]['delete']) ? 1 : 0;
                    $canEditPrice = !empty($perms[$mid]['edit_price']) ? 1 : 0;
                    if (!$canView) {
                        $canAdd = 0;
                        $canEdit = 0;
                        $canDelete = 0;
                        $canEditPrice = 0;
                    }
                }
                $stmt->execute([$roleId, $mid, $canView, $canAdd, $canEdit, $canDelete, $canEditPrice]);
            }

            AuditLog::record(
                $concernId,
                'roles',
                $roleId,
                'ROLE_UPDATE',
                null,
                ['name' => $name, 'description' => $description, 'status' => $status, 'concern_id' => $concernId],
                "Updated role {$name} (ID: {$roleId})"
            );

            DB::commit();

            // If the current logged-in user has this role, refresh session permissions
            if ((int)($_SESSION['user']['role_id'] ?? 0) === $roleId) {
                Auth::loadPermissions((int)Auth::id(), $roleId);
            }

            $this->flash('success', "Role '{$name}' updated successfully.");
        } catch (\Throwable $e) {
            DB::rollBack();
            error_log('StaffController updateRole error: ' . $e->getMessage());
            $this->flash('error', 'Failed to update role: ' . $e->getMessage());
        }

        $this->redirect('/m/staff/roles');
    }

    public function deleteRole(): void {
        ModuleGuard::enforce('staff', 'delete');
        $this->validateCsrf();

        $roleId = (int)($_POST['id'] ?? 0);
        if ($roleId <= 1) {
            $this->flash('error', 'The primary Master Super Admin role cannot be deleted.');
            $this->redirect('/m/staff/roles');
        }

        $role = DB::fetch("SELECT * FROM roles WHERE id = ?", [$roleId]);
        if (!$role) {
            $this->flash('error', 'Role not found.');
            $this->redirect('/m/staff/roles');
        }

        DB::beginTransaction();
        try {
            // If users are assigned to this role, reassign them to an available fallback role to satisfy foreign keys
            $assignedUsers = (int)DB::fetchValue("SELECT COUNT(*) FROM users WHERE role_id = ?", [$roleId]);
            if ($assignedUsers > 0) {
                $fallbackRoleId = (int)DB::fetchValue(
                    "SELECT id FROM roles WHERE id != ? AND (concern_id = ? OR concern_id IS NULL) AND id != 1 ORDER BY id ASC LIMIT 1",
                    [$roleId, $role['concern_id']]
                );
                if (!$fallbackRoleId) {
                    $fallbackRoleId = (int)DB::fetchValue("SELECT id FROM roles WHERE id != ? AND id != 1 ORDER BY id ASC LIMIT 1", [$roleId]);
                }
                if ($fallbackRoleId) {
                    DB::query("UPDATE users SET role_id = ? WHERE role_id = ?", [$fallbackRoleId, $roleId]);
                }
            }

            DB::query("DELETE FROM role_permissions WHERE role_id = ?", [$roleId]);
            DB::query("DELETE FROM roles WHERE id = ?", [$roleId]);
            DB::commit();

            AuditLog::record(
                $role['concern_id'],
                'roles',
                $roleId,
                'ROLE_DELETE',
                $role,
                null,
                "Deleted role '{$role['name']}'"
            );

            $this->flash('success', "Role '{$role['name']}' deleted successfully.");
        } catch (\Throwable $e) {
            DB::rollBack();
            error_log('deleteRole error: ' . $e->getMessage());
            $this->flash('error', 'Failed to delete role: ' . $e->getMessage());
        }

        $this->redirect('/m/staff/roles');
    }

    public function createRole(): void {
        ModuleGuard::enforce('staff', 'create');
        $this->validateCsrf();
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '') ?: 'Standard operational permissions.';
        $concernId = !empty($_POST['concern_id']) ? (int)$_POST['concern_id'] : null;

        if (!$name) {
            $this->flash('error', 'Role name is required.');
            $this->redirect('/m/staff/roles?tab=matrix');
        }

        if ($this->roleNameExists($name, $concernId)) {
            $this->flash('error', "A role named '{$name}' already exists for this concern.");
            $this->redirect('/m/staff/roles?tab=matrix');
        }

        DB::beginTransaction();
        try {
            DB::query(
                "INSERT INTO roles (concern_id, name, description, created_at) VALUES (?, ?, ?, NOW())",
                [$concernId, $name, $description]
            );
            $newRoleId = (int)DB::lastInsertId();

            // Default all modules to unchecked (0, 0, 0, 0)
            $modules = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0");
            $stmt = DB::pdo()->prepare(
                "INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
                 VALUES (?, ?, 0, 0, 0, 0, 0)
                 ON DUPLICATE KEY UPDATE can_view = 0, can_add = 0, can_edit = 0, can_delete = 0, can_edit_price = 0"
            );
            foreach ($modules as $m) {
                $stmt->execute([$newRoleId, (int)$m['id']]);
            }

            AuditLog::record(
                $concernId,
                'roles',
                $newRoleId,
                'ROLE_CREATE',
                null,
                ['name' => $name, 'description' => $description, 'status' => 'active', 'concern_id' => $concernId],
                "Created role {$name}"
            );

            DB::commit();

            $this->flash('success', "Role '{$name}' created successfully. Now configure its CRUD permissions below.");
            $this->redirect('/m/staff/roles?tab=matrix&matrix_role_id=' . $newRoleId);
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to create role: ' . $e->getMessage());
            $this->redirect('/m/staff/roles?tab=matrix');
        }
    }

    /**
     * Persist module-level CRUD permissions for specific authorized concerns
     */
    private function resolveStaffDisplayRole(int $userId, string $rawRoleName, ?array $permSummary = null): string {
        $raw = trim($rawRoleName);
        if ($userId <= 0) {
            return 'No Role Assigned';
        }
        if ($raw !== '' && !in_array($raw, ['Concern Administrator', 'Super Admin'], true)) {
            return $raw;
        }
        if ($permSummary === null) {
            $permSummary = DB::fetch(
                "SELECT COUNT(*) AS override_count,
                        COALESCE(SUM(CASE
                            WHEN m.code != 'concern_dashboard'
                             AND (up.can_view = 1 OR up.can_add = 1 OR up.can_edit = 1 OR up.can_delete = 1)
                            THEN 1 ELSE 0
                        END), 0) AS granted_count
                 FROM user_permissions up
                 JOIN modules m ON m.id = up.module_id
                 WHERE up.user_id = ?",
                [$userId]
            ) ?: ['override_count' => 0, 'granted_count' => 0];
        }
        $overrideCount = (int)($permSummary['override_count'] ?? 0);
        $grantedCount = (int)($permSummary['granted_count'] ?? 0);
        if ($raw === 'Concern Administrator' && $overrideCount === 0) {
            return 'Concern Administrator';
        }
        if ($raw === 'Super Admin' && $overrideCount === 0) {
            return 'Super Admin';
        }
        return $grantedCount > 0 ? 'Custom Permissions' : 'No Role Assigned';
    }

    private function attachResolvedRoleDisplay(array &$staffMembers): void {
        if (empty($staffMembers)) {
            return;
        }
        $userIds = array_values(array_unique(array_filter(array_map(
            static fn(array $s): int => (int)($s['user_id'] ?? 0),
            $staffMembers
        ))));
        $summaryByUser = [];
        if (!empty($userIds)) {
            $ph = implode(',', array_fill(0, count($userIds), '?'));
            $rows = DB::fetchAll(
                "SELECT up.user_id,
                        COUNT(*) AS override_count,
                        COALESCE(SUM(CASE
                            WHEN m.code != 'concern_dashboard'
                             AND (up.can_view = 1 OR up.can_add = 1 OR up.can_edit = 1 OR up.can_delete = 1)
                            THEN 1 ELSE 0
                        END), 0) AS granted_count
                 FROM user_permissions up
                 JOIN modules m ON m.id = up.module_id
                 WHERE up.user_id IN ({$ph})
                 GROUP BY up.user_id",
                $userIds
            );
            foreach ($rows as $r) {
                $summaryByUser[(int)$r['user_id']] = $r;
            }
        }
        foreach ($staffMembers as &$stf) {
            $uid = (int)($stf['user_id'] ?? 0);
            $raw = (string)($stf['role_name'] ?? '');
            $stf['system_role_name'] = $raw;
            $stf['role_name'] = $this->resolveStaffDisplayRole($uid, $raw, $uid > 0 ? ($summaryByUser[$uid] ?? ['override_count' => 0, 'granted_count' => 0]) : null);
        }
        unset($stf);
    }

    private function persistUserPermissions(int $userId, array $postedPerms, array $concernIds): void {
        if ($userId <= 0) {
            return;
        }

        $stmtUp = DB::pdo()->prepare(
            "INSERT INTO user_permissions (user_id, concern_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE can_view = VALUES(can_view), can_add = VALUES(can_add), can_edit = VALUES(can_edit), can_delete = VALUES(can_delete), can_edit_price = VALUES(can_edit_price)"
        );

        $this->ensureBackupModule();
        $isAdminUser = DB::fetchValue("SELECT concern_id FROM users WHERE id = ?", [$userId]) === null;
        $allMods = $isAdminUser
            ? DB::fetchAll("SELECT id, code, group_name, is_super_admin_only FROM modules")
            : DB::fetchAll("SELECT id, code, group_name, is_super_admin_only FROM modules WHERE (is_super_admin_only = 0 AND group_name != 'Super Admin') OR code = 'backup'");
        $cashModId = null;
        $cashFlowModId = null;
        $dashModId = null;
        $backupModId = null;
        foreach ($allMods as $m) {
            if ($m['code'] === 'cash') $cashModId = (int)$m['id'];
            if ($m['code'] === 'cash_flow') $cashFlowModId = (int)$m['id'];
            if ($m['code'] === 'concern_dashboard') $dashModId = (int)$m['id'];
            if ($m['code'] === 'backup') $backupModId = (int)$m['id'];
        }

        // Clean existing permissions for this user to avoid stale permissions
        DB::query("DELETE FROM user_permissions WHERE user_id = ?", [$userId]);

        // Normalize posted permissions (handle single-concern vs multi-concern keyed formats)
        $normalizedPerms = [];
        if (!empty($postedPerms)) {
            $firstKey = array_key_first($postedPerms);
            if (isset($postedPerms[$firstKey]['view']) || isset($postedPerms[$firstKey]['add']) || isset($postedPerms[$firstKey]['edit']) || isset($postedPerms[$firstKey]['delete']) || isset($postedPerms[$firstKey]['edit_price'])) {
                $normalizedPerms = $postedPerms;
            } elseif (is_array($postedPerms[$firstKey])) {
                $normalizedPerms = $postedPerms[$firstKey];
            } else {
                $normalizedPerms = $postedPerms;
            }
        }

        if ($cashModId && $cashFlowModId && isset($normalizedPerms[$cashFlowModId])) {
            $normalizedPerms[$cashModId] = $normalizedPerms[$cashFlowModId];
        }

        // Resolve all authorized concern IDs for this user
        $ucRows = DB::fetchAll("SELECT concern_id FROM user_concerns WHERE user_id = ?", [$userId]);
        $existingCids = array_filter(array_map('intval', array_column($ucRows, 'concern_id')));
        $uCid = (int)DB::fetchValue("SELECT concern_id FROM users WHERE id = ?", [$userId]);
        $sCid = (int)DB::fetchValue("SELECT concern_id FROM staff WHERE user_id = ?", [$userId]);
        
        $targetCids = array_unique(array_filter(array_merge($concernIds, $existingCids, [$uCid, $sCid])));

        // Load enabled concern_modules for each target concern and union across target concerns
        $concernEnabledMap = [];
        $unionEnabledMods = [];
        foreach ($targetCids as $authCid) {
            if ($authCid <= 0) continue;
            $cmRows = DB::fetchAll("SELECT module_id FROM concern_modules WHERE concern_id = ? AND enabled = 1", [$authCid]);
            $modSet = array_fill_keys(array_map('intval', array_column($cmRows, 'module_id')), true);
            $concernEnabledMap[$authCid] = $modSet;
            foreach ($modSet as $midKey => $_) {
                $unionEnabledMods[$midKey] = true;
            }
        }

        $clampPerm = static function (int $mid, array $rawPerm, ?array $allowedConcernSet) use ($dashModId, $backupModId, $isAdminUser): array {
            if ($dashModId && $mid === $dashModId) {
                return [1, 0, 0, 0, 0];
            }
            if ($isAdminUser || ($backupModId && $mid === $backupModId)) {
                $allowedConcernSet = null;
            }
            if ($allowedConcernSet !== null && !isset($allowedConcernSet[$mid])) {
                return [0, 0, 0, 0, 0];
            }
            $resolveAct = static function (string $key) use ($rawPerm): ?int {
                if (array_key_exists($key, $rawPerm)) {
                    $val = $rawPerm[$key];
                    if ($val === '' || $val === null) {
                        return null;
                    }
                    return ((string)$val !== '0' && !empty($val)) ? 1 : 0;
                }
                return 0;
            };
            $v = $resolveAct('view');
            $a = $resolveAct('add');
            $e = $resolveAct('edit');
            $d = $resolveAct('delete');
            $ep = $resolveAct('edit_price');
            if ($v === 0) {
                $a = $e = $d = $ep = 0;
            }
            return [$v, $a, $e, $d, $ep];
        };

        // Compute whether user has any operational add/edit access for concern_dashboard alignment
        $hasAnyAdd = false;
        $hasAnyEdit = false;
        $fallbackConcernSet = !empty($targetCids) ? $unionEnabledMods : null;
        foreach ($allMods as $m) {
            $mid = (int)$m['id'];
            if ($dashModId && $mid === $dashModId) continue;
            [, $a, $e, , ] = $clampPerm($mid, $normalizedPerms[$mid] ?? [], $fallbackConcernSet);
            if ($a) $hasAnyAdd = true;
            if ($e) $hasAnyEdit = true;
        }

        // 1. Insert global fallback row (concern_id = NULL) for each module
        foreach ($allMods as $m) {
            $mid = (int)$m['id'];
            if ($dashModId && $mid === $dashModId) {
                $v = 1;
                $a = $hasAnyAdd ? 1 : 0;
                $e = $hasAnyEdit ? 1 : 0;
                $d = 0;
                $ep = 0;
            } else {
                [$v, $a, $e, $d, $ep] = $clampPerm($mid, $normalizedPerms[$mid] ?? [], $fallbackConcernSet);
            }
            $stmtUp->execute([$userId, null, $mid, $v, $a, $e, $d, $ep]);
        }

        // 2. Insert concern-specific rows for each authorized concern
        foreach ($targetCids as $authCid) {
            if ($authCid <= 0) continue;

            $concernPerms = (!$isAdminUser && isset($postedPerms[$authCid]) && is_array($postedPerms[$authCid]))
                ? $postedPerms[$authCid]
                : $normalizedPerms;
            $allowedSet = $concernEnabledMap[$authCid] ?? [];

            foreach ($allMods as $m) {
                $mid = (int)$m['id'];
                if ($dashModId && $mid === $dashModId) {
                    $v = 1;
                    $a = $hasAnyAdd ? 1 : 0;
                    $e = $hasAnyEdit ? 1 : 0;
                    $d = 0;
                    $ep = 0;
                } else {
                    [$v, $a, $e, $d, $ep] = $clampPerm($mid, $concernPerms[$mid] ?? [], $allowedSet);
                }
                $stmtUp->execute([$userId, $authCid, $mid, $v, $a, $e, $d, $ep]);
            }
        }
    }
}
