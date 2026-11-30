<?php

$adminController = file_get_contents(__DIR__ . '/../app/controllers/AdminController.php');
$updateConcernStart = strpos($adminController, 'public function updateConcern(): void {');
$updateConcernEnd = strpos($adminController, 'public function ', $updateConcernStart + 1);
$updateConcernMethod = substr($adminController, $updateConcernStart, $updateConcernEnd - $updateConcernStart);
$staffController = file_get_contents(__DIR__ . '/../app/controllers/StaffController.php');
$staffRolesView = file_get_contents(__DIR__ . '/../app/views/concern/staff_roles.php');
$mainLayout = file_get_contents(__DIR__ . '/../app/views/layouts/main.php');
$schema = file_get_contents(__DIR__ . '/../database/schema.sql');

$checks = [
    'Concern module updates grant selected modules to all concern administrator roles' =>
        strpos($updateConcernMethod, "WHERE concern_id = ? AND (name LIKE '%Administrator%' OR name LIKE '%Admin%')") !== false
        && strpos($updateConcernMethod, 'foreach ($adminRoles as $adminRole)') !== false
        && strpos($updateConcernMethod, 'foreach ($pickedModuleIds as $modId)') !== false,
    'Concern module updates restore existing administrator role permissions' =>
        strpos($updateConcernMethod, 'ON DUPLICATE KEY UPDATE can_view = 1, can_add = 1, can_edit = 1, can_delete = 1') !== false,
    'Role edit modal reads the modules array published by the page' =>
        strpos($staffRolesView, '(window.allModules || []).forEach') !== false
        && strpos($staffRolesView, '(window.modules || []).forEach') === false,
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
