<?php
// app/core/Auth.php

namespace App\Core;

class Auth {
    private static bool $permissionsRefreshed = false;
    private static bool $permissionsSchemaEnsured = false;
    private static ?bool $checkedInRequest = null;

    public static function ensurePermissionsSchema(): void {
        if (self::$permissionsSchemaEnsured || SchemaGuard::isReady('auth_permissions')) {
            self::$permissionsSchemaEnsured = true;
            return;
        }

        try {
            // Link unlinked staff to user accounts by email or phone
            DB::query("UPDATE staff s JOIN users u ON (s.email = u.email AND s.email != '') OR (s.phone = u.phone AND s.phone != '') SET s.user_id = u.id WHERE s.user_id IS NULL");

            $rpCols = array_column(DB::fetchAll("DESCRIBE `role_permissions`"), 'Field');
            if (!in_array('can_edit_price', $rpCols, true)) {
                DB::query("ALTER TABLE `role_permissions` ADD COLUMN `can_edit_price` TINYINT(1) NOT NULL DEFAULT 0 AFTER `can_delete`");
            }
            $upCols = array_column(DB::fetchAll("DESCRIBE `user_permissions`"), 'Field');
            if (!in_array('can_edit_price', $upCols, true)) {
                DB::query("ALTER TABLE `user_permissions` ADD COLUMN `can_edit_price` TINYINT(1) DEFAULT NULL AFTER `can_delete`");
            }

            // 1. Ensure all master modules from ModuleRegistry exist in modules table
            foreach (ModuleRegistry::masterModules() as $mod) {
                DB::query(
                    "INSERT INTO modules (code, name, icon, sort_order, group_name, is_super_admin_only)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE 
                        name = VALUES(name),
                        icon = VALUES(icon),
                        sort_order = VALUES(sort_order),
                        group_name = VALUES(group_name),
                        is_super_admin_only = VALUES(is_super_admin_only)",
                    [$mod['code'], $mod['name'], $mod['icon'], $mod['sort_order'], $mod['group_name'], $mod['is_super_admin_only']]
                );
            }

            // 2. Ensure all active concerns have rows in concern_modules for all standard modules (disabled by default if concern already has modules configured)
            $concerns = DB::fetchAll("SELECT id FROM concerns WHERE status = 'active' OR status IS NULL OR status = ''");
            $allConcernMods = DB::fetchAll("SELECT id FROM modules WHERE is_super_admin_only = 0 AND code != 'dispatch'");
            foreach ($concerns as $cn) {
                $existingCount = (int)DB::fetchValue("SELECT COUNT(*) FROM concern_modules WHERE concern_id = ?", [$cn['id']]);
                $defaultEnabled = $existingCount > 0 ? 0 : 1;
                foreach ($allConcernMods as $m) {
                    $has = DB::fetchValue("SELECT id FROM concern_modules WHERE concern_id = ? AND module_id = ?", [$cn['id'], $m['id']]);
                    if (!$has) {
                        DB::query("INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, ?)", [$cn['id'], $m['id'], $defaultEnabled]);
                    }
                }
            }

            // 3. Ensure Concern Administrator roles only have permissions for modules enabled in their concern
            $adminRoles = DB::fetchAll("SELECT id, concern_id FROM roles WHERE (name LIKE '%Administrator%' OR name LIKE '%Admin%') AND id > 1");
            foreach ($adminRoles as $ar) {
                $arCid = (int)($ar['concern_id'] ?? 0);
                if ($arCid > 0) {
                    $enabledMods = DB::fetchAll(
                        "SELECT cm.module_id FROM concern_modules cm
                         JOIN modules m ON cm.module_id = m.id
                         WHERE cm.concern_id = ? AND cm.enabled = 1 AND m.is_super_admin_only = 0 AND m.code != 'dispatch'",
                        [$arCid]
                    );
                    foreach ($enabledMods as $em) {
                        $hasRp = DB::fetchValue("SELECT id FROM role_permissions WHERE role_id = ? AND module_id = ?", [$ar['id'], $em['module_id']]);
                        if (!$hasRp) {
                            DB::query("INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete) VALUES (?, ?, 1, 1, 1, 1)", [$ar['id'], $em['module_id']]);
                        }
                    }
                } else {
                    foreach ($allConcernMods as $m) {
                        $hasRp = DB::fetchValue("SELECT id FROM role_permissions WHERE role_id = ? AND module_id = ?", [$ar['id'], $m['id']]);
                        if (!$hasRp) {
                            DB::query("INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete) VALUES (?, ?, 1, 1, 1, 1)", [$ar['id'], $m['id']]);
                        }
                    }
                }
            }

            self::$permissionsSchemaEnsured = true;
            SchemaGuard::markReady('auth_permissions');
        } catch (\Throwable $e) {
            error_log('Auth ensurePermissionsSchema error: ' . $e->getMessage());
        }
    }

    public static function startSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            $config = require __DIR__ . '/../../config/app.php';
            $sessionDirectory = dirname(__DIR__, 2) . '/storage/sessions';
            if (!is_dir($sessionDirectory)) {
                @mkdir($sessionDirectory, 0775, true);
            }
            if (!headers_sent() && is_dir($sessionDirectory) && is_writable($sessionDirectory)) {
                @ini_set('session.save_path', $sessionDirectory);
                @session_save_path($sessionDirectory);
            }
            if (!headers_sent()) {
                session_name($config['session']['name'] ?? 'GRM_INVENTORY_SESSID');
                session_set_cookie_params([
                    'lifetime' => $config['session']['lifetime'] ?? 86400,
                    'path'     => $config['session']['path'] ?? '/',
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
                session_start();
            } else {
                @session_start();
            }
        }
    }

    /**
     * Release the PHP session file lock early for verified read-only GET routes
     * after authentication, permissions, and CSRF initialization have completed.
     */
    public static function releaseSessionLock(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public static function check(): bool {
        self::startSession();
        if (!isset($_SESSION['user']) || empty($_SESSION['user']['id'])) {
            self::$checkedInRequest = false;
            return false;
        }
        if (self::$checkedInRequest === true && (self::isSuperAdmin() || self::$permissionsRefreshed)) {
            return true;
        }

        // Real-time active status check to immediately evict deactivated users
        try {
            $userId = (int)$_SESSION['user']['id'];
            $freshUser = DB::fetch("SELECT role_id, concern_id, status FROM users WHERE id = ?", [$userId]);
            if (!$freshUser || $freshUser['status'] !== 'active') {
                self::logout();
                return false;
            }

            $concernId = $_SESSION['user']['concern_id'] ?? null;
            if ($concernId !== null) {
                $concernStatus = DB::fetchValue("SELECT status FROM concerns WHERE id = ?", [(int)$concernId]);
                if ($concernStatus !== 'active') {
                    self::logout();
                    return false;
                }
            }

            // Real-time user state & permission refresh so permission/role changes take effect immediately without re-login
            if (!self::isSuperAdmin()) {
                self::ensurePermissionsSchema();
                $_SESSION['user']['role_id'] = (int)$freshUser['role_id'];
                if (!empty($_SESSION['concern']['id'])) {
                    $_SESSION['user']['concern_id'] = (int)$_SESSION['concern']['id'];
                }
                self::loadPermissions($userId, (int)($_SESSION['user']['role_id'] ?? 0));
                self::$permissionsRefreshed = true;

                $activeCid = (int)($_SESSION['user']['concern_id'] ?? 0);
                if ($activeCid > 0) {
                    $mods = DB::fetchAll(
                        "SELECT m.code FROM concern_modules cm 
                         JOIN modules m ON cm.module_id = m.id 
                         WHERE cm.concern_id = ? AND cm.enabled = 1",
                        [$activeCid]
                    );
                    $registeredModuleCount = (int)DB::fetchValue("SELECT COUNT(*) FROM modules");
                    $enabledList = $registeredModuleCount < 5
                        ? array_values(array_unique(array_merge(array_column($mods, 'code'), ModuleRegistry::concernCodes())))
                        : array_column($mods, 'code');

                    // Automatically include modules where active user or role has explicit CRUD rights
                    foreach ($_SESSION['user_permissions'] ?? [] as $mCode => $p) {
                        if (!empty($p['view']) || !empty($p['add']) || !empty($p['edit']) || !empty($p['delete'])) {
                            $enabledList[] = $mCode;
                        }
                    }
                    foreach ($_SESSION['role_permissions'] ?? [] as $mCode => $p) {
                        if (!empty($p['view']) || !empty($p['add']) || !empty($p['edit']) || !empty($p['delete'])) {
                            $enabledList[] = $mCode;
                        }
                    }
                    $_SESSION['enabled_modules'] = array_values(array_unique($enabledList));
                }
            }

            // Ensure Super Admin has super_admin_concern_id initialized to 0 (ALL CONCERNS) if not set
            if (self::isSuperAdmin() && !isset($_SESSION['super_admin_concern_id'])) {
                $_SESSION['super_admin_concern_id'] = 0;
            }
            self::$checkedInRequest = true;
        } catch (\Throwable $e) {
            // In case of DB disconnection during check, fall back to false
            return false;
        }

        return true;
    }

    public static function user(): ?array {
        self::startSession();
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int {
        return self::user()['id'] ?? null;
    }

    public static function isSuperAdmin(): bool {
        $u = self::user();
        return $u !== null && $u['concern_id'] === null;
    }

    public static function isRestrictedAdmin(): bool {
        if (!self::isSuperAdmin()) {
            return false;
        }
        $uid = self::id();
        if (!$uid) {
            return false;
        }
        static $cache = [];
        if (!array_key_exists($uid, $cache)) {
            $cache[$uid] = (int)DB::fetchValue("SELECT COUNT(*) FROM user_permissions WHERE user_id = ?", [$uid]) > 0;
        }
        return $cache[$uid];
    }

    /**
     * Session tenant identifier.
     * For concern users: fixed to their own concern_id.
     * For super admin: can be switched to a specific concern or null (all concerns).
     */
    public static function concernId(): ?int {
        $u = self::user();
        if (!$u) {
            return null;
        }
        if ($u['concern_id'] !== null) {
            return (int)$u['concern_id'];
        }
        // Super admin selected concern
        if (isset($_SESSION['super_admin_concern_id'])) {
            return $_SESSION['super_admin_concern_id'] > 0 ? (int)$_SESSION['super_admin_concern_id'] : null;
        }
        // Super Admin default: null (ALL CONCERNS - consolidated view across all concerns)
        return null;
    }

    public static function superAdminSelectedConcernId(): ?int {
        return self::concernId();
    }

    /**
     * Resolve the effective concern ID for module exports.
     * - Non-super-admin users are strictly locked to their assigned Auth::concernId().
     * - Super Admins are scoped to their active top-nav selected concern (Auth::concernId()),
     *   falling back to an explicit positive $_GET['concern_id'] filter only when in ALL CONCERNS mode.
     */
    public static function exportConcernId(): ?int {
        $cid = self::concernId();
        if (!self::isSuperAdmin()) {
            return $cid;
        }
        if ($cid !== null && $cid > 0) {
            return $cid;
        }
        $reqCid = $_GET['concern_id'] ?? null;
        if (is_scalar($reqCid) && trim((string)$reqCid) !== '') {
            $parsed = (int)$reqCid;
            return $parsed > 0 ? $parsed : null;
        }
        return null;
    }

    /**
     * Get active scoped production unit ID
     */
    public static function productionUnitId(): ?int {
        $u = self::user();
        if (!$u) {
            return null;
        }
        if (self::isSuperAdmin() || in_array($u['role'] ?? '', ['admin', 'owner'])) {
            return !empty($_SESSION['active_unit_id']) 
                ? (int)$_SESSION['active_unit_id'] 
                : (!empty($u['production_unit_id']) ? (int)$u['production_unit_id'] : null);
        }
        return !empty($u['production_unit_id']) ? (int)$u['production_unit_id'] : null;
    }

    /**
     * Switch active production unit in session
     */
    public static function switchProductionUnit(?int $unitId): void {
        self::startSession();
        if ($unitId && $unitId > 0) {
            $_SESSION['active_unit_id'] = (int)$unitId;
        } else {
            unset($_SESSION['active_unit_id']);
        }
    }

    public static function switchConcern(?int $concernId): void {
        self::startSession();
        if (!self::isSuperAdmin()) {
            return;
        }
        if ($concernId && $concernId > 0) {
            $_SESSION['super_admin_concern_id'] = (int)$concernId;
        } else {
            $_SESSION['super_admin_concern_id'] = 0;
        }
    }

    public static function currentConcernId(): ?int {
        return self::concernId();
    }

    public static function currentWarehouseId(): int {
        return (int)($_SESSION['active_warehouse_id'] ?? 1);
    }

    public static function currentShopId(): int {
        return (int)($_SESSION['active_shop_id'] ?? 1);
    }

    public static function currentProductionUnitId(): ?int {
        return self::productionUnitId() ?: 1;
    }

    public static function allConcerns(): array {
        static $cache = null;
        if ($cache === null) {
            $cache = DB::fetchAll("SELECT id, name, code, status FROM concerns WHERE status = 'active' OR status IS NULL OR status = '' ORDER BY name ASC");
        }
        return $cache;
    }

    /**
     * Get all active concerns a specific user is authorized to access.
     */
    public static function getUserConcerns(int $userId): array {
        return DB::fetchAll(
            "SELECT DISTINCT c.id, c.name, c.code, c.status, c.logo
             FROM concerns c
             WHERE c.status = 'active'
               AND c.id IN (
                   SELECT concern_id FROM user_concerns WHERE user_id = ?
                   UNION
                   SELECT concern_id FROM users WHERE id = ? AND concern_id IS NOT NULL AND status = 'active'
               )
             ORDER BY c.name ASC",
            [$userId, $userId]
        );
    }

    /**
     * Check if a concern is a retail shop / store
     */
    public static function isShopConcern(?int $concernId): bool {
        if (!$concernId) {
            return false;
        }
        $c = DB::fetch("SELECT name, code FROM concerns WHERE id = ?", [$concernId]);
        if (!$c) {
            return false;
        }
        $nameLower = strtolower($c['name']);
        $codeLower = strtolower($c['code']);
        return str_contains($nameLower, 'shop') || str_contains($nameLower, 'store') || str_contains($nameLower, 'retail') || str_contains($codeLower, 'sh');
    }

    /**
     * Set active concern context for current session
     */
    public static function setSessionConcern(int $concernId): bool {
        self::startSession();
        $c = DB::fetch("SELECT id, name, code, status, logo FROM concerns WHERE id = ? AND status = 'active'", [$concernId]);
        if (!$c) {
            return false;
        }

        if (isset($_SESSION['user'])) {
            $_SESSION['user']['concern_id'] = (int)$c['id'];
        }

        $_SESSION['concern'] = [
            'id'   => (int)$c['id'],
            'name' => $c['name'],
            'code' => $c['code'],
            'logo' => $c['logo'],
        ];

        // Cache role permissions and user-specific overrides
        $userId = (int)($_SESSION['user']['id'] ?? 0);
        $roleId = (int)($_SESSION['user']['role_id'] ?? 0);
        self::loadPermissions($userId, $roleId);

        // Cache enabled modules for fast checking
        $mods = DB::fetchAll(
            "SELECT m.code, m.id FROM concern_modules cm 
             JOIN modules m ON cm.module_id = m.id 
             WHERE cm.concern_id = ? AND cm.enabled = 1",
            [(int)$c['id']]
        );
        $registeredModuleCount = (int)DB::fetchValue("SELECT COUNT(*) FROM modules");
        $enabledList = $registeredModuleCount < 5
            ? array_values(array_unique(array_merge(array_column($mods, 'code'), ModuleRegistry::concernCodes())))
            : array_column($mods, 'code');

        foreach ($_SESSION['user_permissions'] ?? [] as $mCode => $p) {
            if (!empty($p['view']) || !empty($p['add']) || !empty($p['edit']) || !empty($p['delete'])) {
                $enabledList[] = $mCode;
            }
        }
        foreach ($_SESSION['role_permissions'] ?? [] as $mCode => $p) {
            if (!empty($p['view']) || !empty($p['add']) || !empty($p['edit']) || !empty($p['delete'])) {
                $enabledList[] = $mCode;
            }
        }
        $_SESSION['enabled_modules'] = array_values(array_unique($enabledList));

        return true;
    }

    private static function hasEditPricePermissionColumns(): bool {
        static $hasCols = false;
        if ($hasCols || SchemaGuard::isReady('auth_edit_price_cols')) {
            $hasCols = true;
            return true;
        }
        try {
            $rpCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `role_permissions` LIKE 'can_edit_price'"), 'Field');
            $upCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `user_permissions` LIKE 'can_edit_price'"), 'Field');
            $hasCols = in_array('can_edit_price', $rpCols, true) && in_array('can_edit_price', $upCols, true);
            if ($hasCols) {
                SchemaGuard::markReady('auth_edit_price_cols');
            }
        } catch (\Throwable $e) {
            $hasCols = false;
        }
        return $hasCols;
    }

    /**
     * Load role defaults and user-specific granular overrides
     */
    public static function loadPermissions(int $userId, int $roleId): void {
        $hasEditPriceCols = self::hasEditPricePermissionColumns();
        $rpEditPriceSelect = $hasEditPriceCols ? ', rp.can_edit_price' : '';
        $upEditPriceSelect = $hasEditPriceCols ? ', MAX(up.can_edit_price) AS can_edit_price' : '';

        // 1. Role-level permissions (defaults)
        $roleMap = [];
        if ($roleId > 0) {
            $perms = DB::fetchAll(
                "SELECT m.code, rp.can_view, rp.can_add, rp.can_edit, rp.can_delete{$rpEditPriceSelect} 
                 FROM role_permissions rp
                 JOIN modules m ON rp.module_id = m.id
                 WHERE rp.role_id = ?",
                [$roleId]
            );
            foreach ($perms as $p) {
                $roleMap[$p['code']] = [
                    'view'       => (bool)$p['can_view'],
                    'add'        => (bool)$p['can_add'],
                    'edit'       => (bool)$p['can_edit'],
                    'delete'     => (bool)$p['can_delete'],
                    'edit_price' => !empty($p['can_edit_price']),
                ];
            }
        }

        // If seeded role/module permissions have been cleared, keep Concern
        // Administrators usable by granting the hardcoded master module set.
        $roleName = (string)($_SESSION['user']['role_name'] ?? '');
        if (empty($roleMap) && (stripos($roleName, 'Administrator') !== false || stripos($roleName, 'Admin') !== false)) {
            foreach (ModuleRegistry::concernCodes() as $moduleCode) {
                $roleMap[$moduleCode] = [
                    'view'       => true,
                    'add'        => true,
                    'edit'       => true,
                    'delete'     => true,
                    'edit_price' => false,
                ];
            }
        }
        $_SESSION['role_permissions'] = $roleMap;

        // 2. User-level permission overrides (NULL = inherit, 1 = grant, 0 = deny)
        $userMap = [];
        if ($userId > 0) {
            $cid = (int)($_SESSION['user']['concern_id'] ?? ($_SESSION['concern']['id'] ?? 0));
            $hasConcernCol = SchemaGuard::isReady('auth_up_concern_col');
            if (!$hasConcernCol) {
                $upCols = array_column(DB::fetchAll("DESCRIBE user_permissions"), 'Field');
                $hasConcernCol = in_array('concern_id', $upCols, true);
                if ($hasConcernCol) {
                    SchemaGuard::markReady('auth_up_concern_col');
                }
            }
            $userPerms = [];

            if ($hasConcernCol && $cid > 0) {
                $globalPerms = DB::fetchAll(
                    "SELECT m.code, MAX(up.can_view) AS can_view, MAX(up.can_add) AS can_add,
                            MAX(up.can_edit) AS can_edit, MAX(up.can_delete) AS can_delete{$upEditPriceSelect}
                     FROM user_permissions up
                     JOIN modules m ON up.module_id = m.id
                     WHERE up.user_id = ? AND up.concern_id IS NULL
                     GROUP BY m.code",
                    [$userId]
                );
                $concernPerms = DB::fetchAll(
                    "SELECT m.code, MAX(up.can_view) AS can_view, MAX(up.can_add) AS can_add,
                            MAX(up.can_edit) AS can_edit, MAX(up.can_delete) AS can_delete{$upEditPriceSelect}
                     FROM user_permissions up
                     JOIN modules m ON up.module_id = m.id
                     WHERE up.user_id = ? AND up.concern_id = ?
                     GROUP BY m.code",
                    [$userId, $cid]
                );
                $userPerms = array_merge($globalPerms, $concernPerms);
            } elseif ($hasConcernCol) {
                $userPerms = DB::fetchAll(
                    "SELECT m.code, MAX(up.can_view) AS can_view, MAX(up.can_add) AS can_add,
                            MAX(up.can_edit) AS can_edit, MAX(up.can_delete) AS can_delete{$upEditPriceSelect}
                     FROM user_permissions up
                     JOIN modules m ON up.module_id = m.id
                     WHERE up.user_id = ? AND up.concern_id IS NULL
                     GROUP BY m.code",
                    [$userId]
                );
            } else {
                $userPerms = DB::fetchAll(
                    "SELECT m.code, MAX(up.can_view) AS can_view, MAX(up.can_add) AS can_add,
                            MAX(up.can_edit) AS can_edit, MAX(up.can_delete) AS can_delete{$upEditPriceSelect}
                     FROM user_permissions up
                     JOIN modules m ON up.module_id = m.id
                     WHERE up.user_id = ?
                     GROUP BY m.code",
                    [$userId]
                );
            }

            // Legacy fallback: look up a matching staff account only if this account has no scoped/global overrides.
            if (empty($userPerms)) {
                $userPhone = DB::fetchValue("SELECT phone FROM users WHERE id = ?", [$userId]);
                if (empty($userPhone)) {
                    $userPhone = DB::fetchValue("SELECT phone FROM staff WHERE user_id = ?", [$userId]);
                }
                if (!empty($userPhone)) {
                    $userPerms = DB::fetchAll(
                        "SELECT m.code, MAX(up.can_view) AS can_view, MAX(up.can_add) AS can_add,
                                MAX(up.can_edit) AS can_edit, MAX(up.can_delete) AS can_delete{$upEditPriceSelect}
                         FROM user_permissions up
                         JOIN users u ON up.user_id = u.id
                         JOIN modules m ON up.module_id = m.id
                         WHERE u.phone = ? AND u.id != ?
                         GROUP BY m.code",
                        [$userPhone, $userId]
                    );

                    // Self-heal: persist mirrored permissions to user_permissions immediately
                    if (!empty($userPerms)) {
                        try {
                            $upSyncCols = $hasEditPriceCols
                                ? 'user_id, concern_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price'
                                : 'user_id, concern_id, module_id, can_view, can_add, can_edit, can_delete';
                            $upSyncSel = $hasEditPriceCols
                                ? '?, up.concern_id, up.module_id, MAX(up.can_view), MAX(up.can_add), MAX(up.can_edit), MAX(up.can_delete), MAX(up.can_edit_price)'
                                : '?, up.concern_id, up.module_id, MAX(up.can_view), MAX(up.can_add), MAX(up.can_edit), MAX(up.can_delete)';
                            $stmtSync = DB::pdo()->prepare(
                                "INSERT IGNORE INTO user_permissions ({$upSyncCols})
                                 SELECT {$upSyncSel}
                                 FROM user_permissions up
                                 JOIN users u ON up.user_id = u.id
                                 WHERE u.phone = ? AND u.id != ?"
                                 . " GROUP BY up.concern_id, up.module_id"
                            );
                            $stmtSync->execute([$userId, $userPhone, $userId]);
                        } catch (\Throwable $e) {}
                    }
                }
            }

            foreach ($userPerms as $up) {
                $userMap[$up['code']] = [
                    'view'       => $up['can_view'] === null ? null : (int)$up['can_view'],
                    'add'        => $up['can_add'] === null ? null : (int)$up['can_add'],
                    'edit'       => $up['can_edit'] === null ? null : (int)$up['can_edit'],
                    'delete'     => $up['can_delete'] === null ? null : (int)$up['can_delete'],
                    'edit_price' => !isset($up['can_edit_price']) || $up['can_edit_price'] === null ? null : (int)$up['can_edit_price'],
                ];
                if ($up['code'] === 'cash_flow') {
                    $userMap['cash'] = $userMap['cash_flow'];
                }
            }
        }
        $_SESSION['user_permissions'] = $userMap;
    }

    public static function concern(): ?array {
        if (!self::isSuperAdmin()) {
            return $_SESSION['concern'] ?? null;
        }
        $selectedId = self::concernId();
        if ($selectedId) {
            static $cache = [];
            if (!array_key_exists($selectedId, $cache)) {
                $cache[$selectedId] = DB::fetch("SELECT id, name, code, logo FROM concerns WHERE id = ?", [$selectedId]);
            }
            return $cache[$selectedId];
        }
        return null;
    }

    private static function hasUsersEmployeeIdColumn(): bool {
        static $hasCol = false;
        if ($hasCol || SchemaGuard::isReady('auth_users_employee_id_col')) {
            $hasCol = true;
            return true;
        }
        try {
            $cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `users` LIKE 'employee_id'"), 'Field');
            $hasCol = in_array('employee_id', $cols, true);
            if ($hasCol) {
                SchemaGuard::markReady('auth_users_employee_id_col');
            }
        } catch (\Throwable $e) {
            $hasCol = false;
        }
        return $hasCol;
    }

    public static function login(string $email, string $password): bool {
        self::startSession();

        $identifier = trim($email);
        if ($identifier === '' || $password === '') {
            return false;
        }
        if (strtolower($identifier) === 'root') {
            $identifier = 'superadmin';
        }

        $hasEmpCol = self::hasUsersEmployeeIdColumn();
        $empSelect = $hasEmpCol ? 'u.employee_id,' : 'NULL AS employee_id,';

        $whereParts = [
            "LOWER(u.email) = LOWER(?)",
            "u.email = CONCAT(?, '@invento.com')",
            "u.name = ?",
            "LOWER(TRIM(COALESCE(s.staff_code, ''))) = LOWER(?)",
        ];
        $params = [$identifier, $identifier, $identifier, $identifier];

        if ($hasEmpCol) {
            $whereParts[] = "LOWER(TRIM(COALESCE(u.employee_id, ''))) = LOWER(?)";
            $params[] = $identifier;
        }

        $digits = preg_replace('/[^0-9]/', '', $identifier);
        if ($digits !== '' && preg_match('/^[+\d\s\-().]+$/', $identifier) === 1 && strlen($digits) >= 10) {
            $last10 = substr($digits, -10);
            $normUserPhone = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(u.phone, ''), '+', ''), ' ', ''), '-', ''), '(', ''), ')', '')";
            $normStaffPhone = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(s.phone, ''), '+', ''), ' ', ''), '-', ''), '(', ''), ')', '')";
            $whereParts[] = "(u.phone = ? OR s.phone = ? OR (CHAR_LENGTH({$normUserPhone}) >= 10 AND RIGHT({$normUserPhone}, 10) = ?) OR (CHAR_LENGTH({$normStaffPhone}) >= 10 AND RIGHT({$normStaffPhone}, 10) = ?))";
            $params[] = $identifier;
            $params[] = $identifier;
            $params[] = $last10;
            $params[] = $last10;
        }

        $sql = "SELECT u.*, {$empSelect} s.staff_code,
                       r.name AS role_name, c.name AS concern_name, c.code AS concern_code, c.status AS concern_status, c.logo AS concern_logo
                FROM users u
                LEFT JOIN roles r ON u.role_id = r.id
                LEFT JOIN concerns c ON u.concern_id = c.id
                LEFT JOIN staff s ON s.user_id = u.id
                WHERE (" . implode(' OR ', $whereParts) . ") AND u.status = 'active'
                ORDER BY (LOWER(u.email) = LOWER(?)) DESC,
                         (" . ($hasEmpCol ? "LOWER(TRIM(COALESCE(u.employee_id, ''))) = LOWER(?)" : "0") . ") DESC,
                         (LOWER(TRIM(COALESCE(s.staff_code, ''))) = LOWER(?)) DESC,
                         u.id ASC";
        $params[] = $identifier;
        if ($hasEmpCol) {
            $params[] = $identifier;
        }
        $params[] = $identifier;

        $candidates = DB::fetchAll($sql, $params);
        $user = null;
        foreach ($candidates as $candidate) {
            // If user belongs to a concern, ensure concern is active
            if ($candidate['concern_id'] !== null && ($candidate['concern_status'] ?? '') !== 'active') {
                continue;
            }
            if (password_verify($password, (string)($candidate['password_hash'] ?? ''))) {
                $user = $candidate;
                break;
            }
        }
        if (!$user) {
            return false;
        }

        // Prevent session fixation
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_regenerate_id(true);
        }

        $_SESSION['user'] = [
            'id'           => (int)$user['id'],
            'employee_id'  => $user['employee_id'] ?? ($user['staff_code'] ?? null),
            'name'         => $user['name'],
            'email'        => $user['email'],
            'concern_id'   => $user['concern_id'] !== null ? (int)$user['concern_id'] : null,
            'role_id'      => (int)$user['role_id'],
            'role_name'    => $user['role_name'],
            'phone'        => $user['phone'],
        ];

        if ($user['concern_id'] !== null) {
            $_SESSION['concern'] = [
                'id'     => (int)$user['concern_id'],
                'name'   => $user['concern_name'],
                'code'   => $user['concern_code'],
                'logo'   => $user['concern_logo'],
            ];

            // Cache enabled modules for fast checking
            $mods = DB::fetchAll(
                "SELECT m.code, m.id FROM concern_modules cm 
                 JOIN modules m ON cm.module_id = m.id 
                 WHERE cm.concern_id = ? AND cm.enabled = 1",
                [(int)$user['concern_id']]
            );
            $registeredModuleCount = (int)DB::fetchValue("SELECT COUNT(*) FROM modules");
            $_SESSION['enabled_modules'] = $registeredModuleCount < 5
                ? array_values(array_unique(array_merge(array_column($mods, 'code'), ModuleRegistry::concernCodes())))
                : array_column($mods, 'code');

            // Cache permissions (role defaults + individual user overrides)
            self::loadPermissions((int)$user['id'], (int)$user['role_id']);
        } else {
            $_SESSION['concern'] = null;
            $_SESSION['enabled_modules'] = [];
            $_SESSION['role_permissions'] = [];
            $_SESSION['user_permissions'] = [];
            $_SESSION['super_admin_concern_id'] = 0; // Default to ALL CONCERNS for Super Admin
        }

        // Update last login
        DB::query("UPDATE users SET last_login = NOW() WHERE id = ?", [$user['id']]);

        // Audit log
        \App\Services\AuditLog::log('LOGIN', 'users', $user['id'], null, ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);

        return true;
    }

    public static function logout(): void {
        self::startSession();
        self::$checkedInRequest = false;
        self::$permissionsRefreshed = false;
        if (isset($_SESSION['user']['id'])) {
            \App\Services\AuditLog::log('LOGOUT', 'users', $_SESSION['user']['id'], null, null);
        }
        $_SESSION = [];
        if (!headers_sent() && ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_destroy();
        }
    }

    private static function hasExplicitAdminModuleRestriction(string $moduleCode): ?bool {
        if (!self::isRestrictedAdmin()) {
            return null;
        }
        return true;
    }

    public static function hasModule(string $moduleCode): bool {
        if ($moduleCode === 'cash') {
            $moduleCode = 'cash_flow';
        }
        if ($moduleCode === 'variants' || $moduleCode === 'stock_ledger') {
            $moduleCode = 'stocks';
        }
        if (self::isSuperAdmin()) {
            if (self::hasExplicitAdminModuleRestriction($moduleCode)) {
                $uid = self::id();
                $cid = self::concernId();
                if ($cid !== null && $cid > 0) {
                    $val = DB::fetchValue(
                        "SELECT up.can_view FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = ? AND m.code = ? AND up.concern_id = ? LIMIT 1",
                        [$uid, $moduleCode, $cid]
                    );
                    if ($val !== false && $val !== null) {
                        return (int)$val === 1;
                    }
                } else {
                    $val = DB::fetchValue(
                        "SELECT up.can_view FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = ? AND m.code = ? AND up.concern_id IS NULL LIMIT 1",
                        [$uid, $moduleCode]
                    );
                    if ($val !== false && $val !== null) {
                        return (int)$val === 1;
                    }
                }
                $val = DB::fetchValue(
                    "SELECT MAX(up.can_view) FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = ? AND m.code = ?",
                    [$uid, $moduleCode]
                );
                return (int)$val === 1;
            }
            return true;
        }
        $mods = $_SESSION['enabled_modules'] ?? [];
        if (in_array($moduleCode, $mods, true)) {
            return true;
        }

        // Check if registered concern module is enabled in concern_modules
        $cid = self::concernId();
        if ($cid > 0) {
            $isEnabled = (int)DB::fetchValue(
                "SELECT COUNT(*) FROM concern_modules cm
                 JOIN modules m ON cm.module_id = m.id
                 WHERE cm.concern_id = ? AND m.code = ? AND cm.enabled = 1",
                [$cid, $moduleCode]
            );
            if ($isEnabled > 0) {
                $_SESSION['enabled_modules'][] = $moduleCode;
                return true;
            }
        }

        return false;
    }

    public static function healConcernModule(string $moduleCode): void {
        try {
            $cid = self::concernId();
            if (!$cid) return;
            $modId = DB::fetchValue("SELECT id FROM modules WHERE code = ?", [$moduleCode]);
            if ($modId) {
                DB::query(
                    "INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, 1)
                     ON DUPLICATE KEY UPDATE enabled = 1",
                    [$cid, $modId]
                );
            }
        } catch (\Throwable $e) {}
    }

    public static function can(string $moduleCode, string $action = 'view'): bool {
        if ($moduleCode === 'cash') {
            $moduleCode = 'cash_flow';
        }
        if ($moduleCode === 'variants' || $moduleCode === 'stock_ledger') {
            $moduleCode = 'stocks';
        }
        if (self::isSuperAdmin()) {
            if (self::hasExplicitAdminModuleRestriction($moduleCode)) {
                if (str_contains($action, '|')) {
                    foreach (explode('|', $action) as $subAction) {
                        if (self::can($moduleCode, trim($subAction))) {
                            return true;
                        }
                    }
                    return false;
                }
                $act = strtolower($action);
                if ($act === 'export') {
                    return self::can($moduleCode, 'add') || self::can($moduleCode, 'edit');
                }
                if ($act === 'edit_price' && !self::can($moduleCode, 'view')) {
                    return false;
                }
                $colMap = ['view' => 'can_view', 'add' => 'can_add', 'create' => 'can_add', 'edit' => 'can_edit', 'update' => 'can_edit', 'delete' => 'can_delete', 'edit_price' => 'can_edit_price'];
                $col = $colMap[$act] ?? 'can_view';
                $uid = self::id();
                $cid = self::concernId();
                if ($cid !== null && $cid > 0) {
                    $val = DB::fetchValue(
                        "SELECT up.{$col} FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = ? AND m.code = ? AND up.concern_id = ? LIMIT 1",
                        [$uid, $moduleCode, $cid]
                    );
                    if ($val !== false && $val !== null) {
                        return (int)$val === 1;
                    }
                } else {
                    $val = DB::fetchValue(
                        "SELECT up.{$col} FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = ? AND m.code = ? AND up.concern_id IS NULL LIMIT 1",
                        [$uid, $moduleCode]
                    );
                    if ($val !== false && $val !== null) {
                        return (int)$val === 1;
                    }
                }
                $val = DB::fetchValue(
                    "SELECT MAX(up.{$col}) FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = ? AND m.code = ?",
                    [$uid, $moduleCode]
                );
                return (int)$val === 1;
            }
            return true;
        }
        if (!self::hasModule($moduleCode)) {
            return false;
        }

        // Support alternative actions separated by '|' (e.g. 'add|edit')
        if (str_contains($action, '|')) {
            $actions = explode('|', $action);
            foreach ($actions as $subAction) {
                if (self::can($moduleCode, trim($subAction))) {
                    return true;
                }
            }
            return false;
        }

        $act = strtolower($action);

        // concern_dashboard is a base shell/dashboard module for every tenant concern.
        // It should inherit the user's operational level: if user can add/edit anywhere or has general access, allow view/export.
        if ($moduleCode === 'concern_dashboard') {
            if ($act === 'view') {
                return true;
            }
            if ($act === 'export' || $act === 'add' || $act === 'edit') {
                // If user has create/edit access in any operational business module, allow exporting the operations dashboard
                $userPerms = $_SESSION['user_permissions'] ?? [];
                foreach ($userPerms as $mCode => $p) {
                    if ($mCode === 'concern_dashboard') continue;
                    if (!empty($p['add']) || !empty($p['edit'])) {
                        return true;
                    }
                }
                $rolePerms = $_SESSION['role_permissions'] ?? [];
                foreach ($rolePerms as $mCode => $p) {
                    if ($mCode === 'concern_dashboard') continue;
                    if (!empty($p['add']) || !empty($p['edit'])) {
                        return true;
                    }
                }
                return false;
            }
        }

        // Action normalization: support 'view', 'add'/'create', 'edit', 'delete', plus operational actions
        $actionAlias = null;
        if ($act === 'create') {
            $act = 'add';
        } elseif (in_array($act, ['process', 'dispatch', 'receive', 'inward', 'resolve', 'inspect'], true)) {
            $actionAlias = in_array($act, ['dispatch', 'receive', 'resolve', 'process']) ? 'edit' : 'add';
        } elseif (in_array($act, ['cancel', 'reverse', 'reject'], true)) {
            $actionAlias = 'delete';
        } elseif ($act === 'export') {
            // View-only users cannot export data. Exporting requires create (add) or edit permissions.
            return self::can($moduleCode, 'add') || self::can($moduleCode, 'edit');
        } elseif ($act === 'edit_price') {
            if (!self::can($moduleCode, 'view')) {
                return false;
            }
        }

        // 1. Check user-specific granular overrides
        // NULL = inherit from role, 1 = explicitly granted, 0 = explicitly denied
        $userPerms = $_SESSION['user_permissions'] ?? [];
        if (isset($userPerms[$moduleCode]) && array_key_exists($act, $userPerms[$moduleCode])) {
            $val = $userPerms[$moduleCode][$act];
            if ($val !== null) {
                return ((int)$val === 1);
            }
        }
        if ($actionAlias && isset($userPerms[$moduleCode]) && array_key_exists($actionAlias, $userPerms[$moduleCode])) {
            $val = $userPerms[$moduleCode][$actionAlias];
            if ($val !== null) {
                return ((int)$val === 1);
            }
        }

        // 2. Check role-level default permissions
        $rolePerms = $_SESSION['role_permissions'] ?? [];
        if (isset($rolePerms[$moduleCode]) && !empty($rolePerms[$moduleCode][$act])) {
            return true;
        }
        if ($actionAlias && isset($rolePerms[$moduleCode]) && !empty($rolePerms[$moduleCode][$actionAlias])) {
            return true;
        }

        // 3. Strict Default Deny: access is denied unless explicitly granted
        return false;
    }

    /**
     * Check permission for a specific concern row (useful in Super Admin All-Concerns views).
     */
    public static function canForConcern(?int $concernId, string $moduleCode, string $action = 'view'): bool {
        return self::can($moduleCode, $action);
    }

    public static function csrfToken(): string {
        self::startSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrfToken(?string $token): bool {
        self::startSession();
        if (empty($token) || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}
