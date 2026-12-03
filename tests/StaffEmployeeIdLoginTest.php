<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(__DIR__ . '/../.env');

use App\Core\Auth;
use App\Core\DB;

$passed = 0;
$failed = 0;

$check = function (bool $condition, string $label) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
};

echo "\n======================================================\n";
echo "  TEST: STAFF EMPLOYEE ID & MULTI-LOGIN VERIFICATION\n";
echo "======================================================\n\n";

$staffCreateView = file_get_contents(__DIR__ . '/../app/views/concern/staff_create.php');
$staffModalView = file_get_contents(__DIR__ . '/../app/views/concern/_staff_crud_modals.php');
$loginView = file_get_contents(__DIR__ . '/../app/views/auth/login.php');
$staffController = file_get_contents(__DIR__ . '/../app/controllers/StaffController.php');

$check(
    str_contains($staffCreateView, 'name="employee_id"')
    && str_contains($staffCreateView, 'id="staff_create_employee_id"')
    && str_contains($staffCreateView, 'staff_create_employee_id_error'),
    'Staff create form exposes the Employee ID input and inline feedback container'
);
$check(
    str_contains($staffModalView, 'name="employee_id"')
    && str_contains($staffModalView, 'id="edit_staff_employee_id"'),
    'Edit staff modal exposes editable Employee ID input'
);
$check(
    str_contains($loginView, 'Employee ID, Email, or Mobile Number'),
    'Login screen prompts for Employee ID, Email, or Mobile Number'
);
$check(
    str_contains($staffController, "employee_id")
    && str_contains($staffController, "staff_code"),
    'StaffController validates and persists Employee ID on create and update'
);

$concernId = null;
$roleId = null;
$userId = null;
$legacyUserId = null;

try {
    Auth::startSession();

    $cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `users` LIKE 'employee_id'"), 'Field');
    $check(in_array('employee_id', $cols, true), 'Column users.employee_id exists after migration');

    $uniq = substr(bin2hex(random_bytes(4)), 0, 8);
    DB::query(
        "INSERT INTO concerns (name, code, status, created_at) VALUES (?, ?, 'active', NOW())",
        ["Auth Test Concern {$uniq}", "ATC-{$uniq}"]
    );
    $concernId = (int)DB::lastInsertId();

    DB::query(
        "INSERT INTO roles (concern_id, name, description, created_at) VALUES (?, ?, 'Test Role', NOW())",
        [$concernId, "TestStaffRole_{$uniq}"]
    );
    $roleId = (int)DB::lastInsertId();

    $empId = "EMP-{$uniq}";
    $email = "emp_{$uniq}@example.com";
    $phone = '98' . substr(str_pad((string)random_int(10000000, 99999999), 8, '0'), 0, 8);
    $password = 'Secret@123';
    $hash = password_hash($password, PASSWORD_BCRYPT);

    DB::query(
        "INSERT INTO users (concern_id, role_id, name, employee_id, email, password_hash, phone, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
        [$concernId, $roleId, "Staff {$uniq}", $empId, $email, $hash, $phone]
    );
    $userId = (int)DB::lastInsertId();

    DB::query(
        "INSERT INTO staff (concern_id, user_id, staff_code, name, email, password_hash, phone, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
        [$concernId, $userId, $empId, "Staff {$uniq}", $email, $hash, $phone]
    );

    $_SESSION = [];
    $check(Auth::login($empId, $password) === true, "Login succeeds with Employee ID ({$empId})");
    $check((($_SESSION['user']['employee_id'] ?? '') === $empId), 'Session stores Employee ID on login');

    $_SESSION = [];
    $check(Auth::login(strtolower($empId), $password) === true, 'Login succeeds with case-insensitive Employee ID');

    $_SESSION = [];
    $check(Auth::login($email, $password) === true, 'Login succeeds with Email address');

    $_SESSION = [];
    $check(Auth::login($phone, $password) === true, 'Login succeeds with 10-digit Mobile Number');

    $_SESSION = [];
    $formattedPhone = '+91 ' . substr($phone, 0, 5) . '-' . substr($phone, 5);
    $check(Auth::login($formattedPhone, $password) === true, 'Login succeeds with +91 formatted Mobile Number');

    $_SESSION = [];
    $check(Auth::login($empId, 'WrongPass') === false, 'Login rejects incorrect password with Employee ID');
    $check(Auth::login($phone, 'WrongPass') === false, 'Login rejects incorrect password with Mobile Number');
    $check(Auth::login($email, 'WrongPass') === false, 'Login rejects incorrect password with Email');

    // Legacy user without users.employee_id populated should still authenticate via staff.staff_code
    $legacyEmpId = "STF-LEG-{$uniq}";
    $legacyEmail = "legacy_{$uniq}@example.com";
    DB::query(
        "INSERT INTO users (concern_id, role_id, name, employee_id, email, password_hash, phone, status, created_at)
         VALUES (?, ?, ?, NULL, ?, ?, NULL, 'active', NOW())",
        [$concernId, $roleId, "Legacy {$uniq}", $legacyEmail, $hash]
    );
    $legacyUserId = (int)DB::lastInsertId();
    DB::query(
        "INSERT INTO staff (concern_id, user_id, staff_code, name, email, password_hash, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())",
        [$concernId, $legacyUserId, $legacyEmpId, "Legacy {$uniq}", $legacyEmail, $hash]
    );

    $_SESSION = [];
    $check(Auth::login($legacyEmpId, $password) === true, 'Login falls back to linked staff.staff_code when users.employee_id is NULL');

    // Inactive staff must not sign in using Employee ID, Email, or Mobile
    DB::query("UPDATE users SET status = 'inactive' WHERE id = ?", [$userId]);
    $_SESSION = [];
    $check(Auth::login($empId, $password) === false, 'Inactive staff cannot sign in via Employee ID');
    $check(Auth::login($email, $password) === false, 'Inactive staff cannot sign in via Email');
    $check(Auth::login($phone, $password) === false, 'Inactive staff cannot sign in via Mobile Number');
} finally {
    if ($concernId) {
        DB::query("DELETE FROM staff WHERE concern_id = ?", [$concernId]);
        DB::query("DELETE FROM users WHERE concern_id = ?", [$concernId]);
        DB::query("DELETE FROM roles WHERE concern_id = ?", [$concernId]);
        DB::query("DELETE FROM concerns WHERE id = ?", [$concernId]);
    }
    $_SESSION = [];
}

echo "\nResults: {$passed} Passed, {$failed} Failed\n";
exit($failed > 0 ? 1 : 0);
