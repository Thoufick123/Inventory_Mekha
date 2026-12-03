<?php

$adminController = file_get_contents(__DIR__ . '/../app/controllers/AdminController.php');
$updateConcernStart = strpos($adminController, 'public function updateConcern(): void {');
$updateConcernEnd = strpos($adminController, 'public function ', $updateConcernStart + 1);
$updateConcernMethod = substr($adminController, $updateConcernStart, $updateConcernEnd - $updateConcernStart);
$staffController = file_get_contents(__DIR__ . '/../app/controllers/StaffController.php');
$staffRolesView = file_get_contents(__DIR__ . '/../app/views/concern/staff_roles.php');
$staffCreateView = file_get_contents(__DIR__ . '/../app/views/concern/staff_create.php');
$roleCreateView = file_get_contents(__DIR__ . '/../app/views/concern/role_create.php');
$staffCrudModals = file_get_contents(__DIR__ . '/../app/views/concern/_staff_crud_modals.php');
$mainLayout = file_get_contents(__DIR__ . '/../app/views/layouts/main.php');
$coreController = file_get_contents(__DIR__ . '/../app/core/Controller.php');
$schema = file_get_contents(__DIR__ . '/../database/schema.sql');
$storeRoleStart = strpos($staffController, 'public function storeRole(): void {');
$storeRoleEnd = strpos($staffController, 'public function updateRole(): void {', $storeRoleStart);
$storeRoleMethod = substr($staffController, $storeRoleStart, $storeRoleEnd - $storeRoleStart);
$staffCreateStart = strpos($staffController, 'public function create(): void {');
$staffCreateEnd = strpos($staffController, 'public function ', $staffCreateStart + 1);
$staffCreateMethod = substr($staffController, $staffCreateStart, $staffCreateEnd - $staffCreateStart);

$checks = [
    'Staff creation allows an unassigned system role' =>
        strpos($staffCreateView, 'Assign System Role <span class="text-muted">(Optional)</span>') !== false
        && strpos($staffCreateView, 'name="role_id" id="staff_create_role_id"') !== false
        && strpos($staffCreateView, 'name="role_id" id="staff_create_role_id" class="form-select border-start-0" required') === false,
    'Concern module updates grant selected modules to all concern administrator roles' =>
        strpos($updateConcernMethod, "WHERE concern_id = ? AND (name LIKE '%Administrator%' OR name LIKE '%Admin%')") !== false
        && strpos($updateConcernMethod, 'foreach ($adminRoles as $adminRole)') !== false
        && strpos($updateConcernMethod, 'foreach ($pickedModuleIds as $modId)') !== false,
    'Concern module updates restore existing administrator role permissions' =>
        strpos($updateConcernMethod, 'ON DUPLICATE KEY UPDATE can_view = 1, can_add = 1, can_edit = 1, can_delete = 1') !== false,
    'Role view displays only modules with saved permissions' =>
        strpos($staffRolesView, 'grpMods.filter(m =>') !== false
        && strpos($staffRolesView, 'visiblePermissionCount === 0') !== false,
    'Role edit modal hydrates every rendered module row from saved permissions' =>
        strpos($staffRolesView, "document.querySelectorAll('.edit-matrix-mod-row').forEach") !== false
        && strpos($staffRolesView, 'populateEditRolePermissions(perms)') !== false
        && strpos($staffRolesView, 'Number(value || 0) === 1') !== false
        && strpos($staffRolesView, 'fetch(fetchUrl, { headers: { Accept: \'application/json\' } })') !== false,
    'Role permission reads merge legacy duplicate rows without losing grants' =>
        strpos($staffController, 'MAX(can_view) AS can_view') !== false
        && strpos($staffController, 'GROUP BY role_id, module_id') !== false,
    'Staff creation merges duplicate role permissions and normalizes checkbox values' =>
        strpos($staffCreateMethod, 'MAX(can_view) AS can_view') !== false
        && strpos($staffCreateMethod, 'GROUP BY role_id, module_id') !== false
        && strpos($staffCreateView, 'function isPermissionEnabled(permissions, action)') !== false
        && strpos($staffCreateView, 'Number(value || 0) === 1') !== false
        && strpos($staffCreateView, 'cb.checked = isPermissionEnabled(p, act)') !== false,
    'Staff CRUD overrides are not clipped to role defaults' =>
        strpos($staffCreateView, 'if (isPermissionEnabled(p, act))') !== false
        && strpos($staffCrudModals, 'checkbox.disabled = false;') !== false
        && strpos($staffCrudModals, 'const allowed = allowedConcern;') !== false
        && strpos($staffController, '$rolePermMap') === false,
    'Legacy user permission indexes are upgraded for concern-scoped rows' =>
        strpos($staffController, 'SHOW INDEX FROM `user_permissions`') !== false
        && strpos($staffController, "['user_id', 'concern_id', 'module_id']") !== false
        && strpos($staffController, "['user_id', 'module_id']") !== false
        && strpos(file_get_contents(__DIR__ . '/../database/migrate_all_tables.php'), 'SHOW INDEX FROM `user_permissions`') !== false,
    'Concern-scoped permission reads merge duplicate rows deterministically' =>
        strpos($staffController, 'MAX(can_view) AS can_view') !== false
        && strpos($staffController, 'GROUP BY module_id') !== false
        && strpos(file_get_contents(__DIR__ . '/../app/core/Auth.php'), 'MAX(up.can_add) AS can_add') !== false
        && strpos(file_get_contents(__DIR__ . '/../app/core/Auth.php'), 'up.concern_id = ?') !== false
        && strpos($staffController, 'SELECT scoped.user_id, NULL') === false,
    'Role view and edit only show modules enabled for their concern scope' =>
        strpos($staffRolesView, 'const availableModuleIds = getConcernAvailableModuleIds(role.concern_id)') !== false
        && strpos($staffRolesView, 'if (!availableModuleIds.has(Number(m.id))) return false;') !== false
        && strpos($staffRolesView, 'const isAllowed = allowed.has(mid);') !== false,
    'Super Admin sidebar uses only modules enabled for the selected concern' =>
        strpos($coreController, 'if ($selectedConcernId !== null) {') !== false
        && strpos($coreController, 'WHERE cm.concern_id = ? AND cm.enabled = 1 AND m.is_super_admin_only = 0') !== false
        && strpos($coreController, '$sidebarModules = array_values(array_filter(') !== false
        && strpos($coreController, "['admin_dashboard', 'admin_assets']") !== false
        && strpos($mainLayout, '$selectedConcernId === null || $hasEnabledStaffModule') !== false
        && strpos($mainLayout, '$isSuperAdmin && $selectedConcernId === null && $m[\'code\'] === \'admin_dashboard\'') !== false
        && strpos($mainLayout, '<?php if ($isSuperAdmin && $selectedConcernId === null): ?>') !== false
        && strpos($mainLayout, '<span>Concern Management</span>') !== false,
    'Role creation and staff editing scope module rows to enabled concerns' =>
        strpos($roleCreateView, 'const isAllowed = concernId > 0 && allowedModuleIds.has(mid);') !== false
        && strpos($staffCrudModals, 'const allowedConcern = (window.concernModules[cid] || []).map(Number);') !== false
        && strpos($staffCrudModals, 'const allowed = allowedConcern;') !== false,
    'Staff detail view hides department, salary, and address' =>
        strpos($staffCrudModals, 'id="view_staff_department"') === false
        && strpos($staffCrudModals, 'id="view_staff_salary"') === false
        && strpos($staffCrudModals, 'id="view_staff_address"') === false
        && strpos($staffCrudModals, "setTxt('view_staff_department'") === false
        && strpos($staffCrudModals, "setTxt('view_staff_salary'") === false
        && strpos($staffCrudModals, "setTxt('view_staff_address'") === false,
    'Role creation hides description and persists the default description' =>
        strpos($roleCreateView, 'name="description"') === false
        && strpos($roleCreateView, 'name="status"') !== false
        && strpos($storeRoleMethod, '$description = \'Standard operational permissions.\';') !== false
        && strpos($storeRoleMethod, 'INSERT INTO roles (concern_id, name, description, status, created_at)') !== false
        && strpos($storeRoleMethod, "'Standard operational permissions.'") !== false,
    'Role status exists in the schema and upgrades existing databases' =>
        strpos($schema, "`status` enum('active','inactive') NOT NULL DEFAULT 'active'") !== false
        && strpos($staffController, "ALTER TABLE `roles` ADD COLUMN `status` ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER `description`") !== false,
    'Role create and update reject duplicate names within the same concern' =>
        substr_count($staffController, '$this->roleNameExists($name, $concernId') >= 3,
    'Role permissions are unique per role and module and saved idempotently' =>
        strpos($schema, 'UNIQUE KEY `uk_role_module` (`role_id`,`module_id`)') !== false
        && strpos($staffController, 'ON DUPLICATE KEY UPDATE can_view = VALUES(can_view)') !== false,
    'Staff flash messages are hidden inline while popup notifications remain enabled' =>
        strpos($mainLayout, "if ((\$currentModule ?? '') !== 'staff')") !== false
        && strpos($mainLayout, 'FLASH ALERT POPUP MODAL') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
