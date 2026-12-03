<?php

declare(strict_types=1);

$layoutView = file_get_contents(__DIR__ . '/../app/views/layouts/main.php');
$staffView = file_get_contents(__DIR__ . '/../app/views/concern/staff.php');
$staffCreateView = file_get_contents(__DIR__ . '/../app/views/concern/staff_create.php');
$staffRolesView = file_get_contents(__DIR__ . '/../app/views/concern/staff_roles.php');
$roleCreateView = file_get_contents(__DIR__ . '/../app/views/concern/role_create.php');
$staffController = file_get_contents(__DIR__ . '/../app/controllers/StaffController.php');

$checks = [
    'Staff flash messages render inline without the popup modal' =>
        !str_contains($layoutView, '<?php if (($currentModule ?? \'\') !== \'staff\'): ?>')
        && str_contains($layoutView, '($currentModule ?? \'\') !== \'staff\' &&')
        && str_contains($layoutView, 'window.showStaffInlineNotification'),
    'Staff creation shows inline field feedback instead of browser alerts' =>
        str_contains($staffCreateView, 'novalidate')
        && str_contains($staffCreateView, 'staff_create_name_error')
        && str_contains($staffCreateView, 'staff_create_email_error')
        && str_contains($staffCreateView, 'staff_create_password_error')
        && str_contains($staffCreateView, 'staff_concern_error')
        && str_contains($staffCreateView, 'setFieldError')
        && str_contains($staffCreateView, "input.addEventListener('blur'")
        && str_contains($staffCreateView, 'validateField(inputId, errorId)')
        && !preg_match('/\balert\s*\(/', $staffCreateView),
    'Staff creation server validation errors are mapped to their fields' =>
        str_contains($staffController, "'name' => 'Staff member full name is required")
        && str_contains($staffController, "'email' => 'Please provide a valid email address.'")
        && str_contains($staffController, "'phone' => 'Phone / mobile number must be 10 digits.'")
        && str_contains($staffController, "'password' => 'Password must be at least 6 characters long.'"),
    'Staff role errors use inline feedback' =>
        str_contains($staffRolesView, 'window.showStaffInlineNotification')
        && !preg_match('/\balert\s*\(/', $staffRolesView),
    'Staff directory and role creation avoid blocking browser alerts' =>
        !preg_match('/\balert\s*\(/', $staffView)
        && !preg_match('/\balert\s*\(/', $roleCreateView),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
