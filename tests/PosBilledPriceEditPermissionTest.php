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
echo "  TEST: POS BILLED PRICE EDIT PERMISSION VERIFICATION\n";
echo "======================================================\n\n";

$staffCreateView = file_get_contents(__DIR__ . '/../app/views/concern/staff_create.php');
$staffModalView = file_get_contents(__DIR__ . '/../app/views/concern/_staff_crud_modals.php');
$staffRolesView = file_get_contents(__DIR__ . '/../app/views/concern/staff_roles.php');
$roleCreateView = file_get_contents(__DIR__ . '/../app/views/concern/role_create.php');
$billingView = file_get_contents(__DIR__ . '/../app/views/concern/billing.php');
$salesController = file_get_contents(__DIR__ . '/../app/controllers/SalesController.php');

$check(str_contains($staffCreateView, 'Billed Price Edit in POS Billing') && str_contains($staffCreateView, 'm_edit_price_'), 'staff_create.php renders Billed Price Edit switch toggle');
$check(str_contains($staffModalView, 'Billed Price Edit in POS Billing') && str_contains($staffModalView, 'edit_m_edit_price_'), '_staff_crud_modals.php renders Billed Price Edit switch toggle');
$check(str_contains($staffRolesView, 'Billed Price Edit in POS Billing') && str_contains($staffRolesView, 'matrix_edit_price_'), 'staff_roles.php renders Billed Price Edit switch toggle');
$check(str_contains($roleCreateView, 'Billed Price Edit in POS Billing') && str_contains($roleCreateView, 'role_create_edit_price_'), 'role_create.php renders Billed Price Edit switch toggle');
$check(
    str_contains($billingView, 'const canEditBilledPrice = <?= $canEditBilledPrice')
    && str_contains($billingView, 'You do not have permission to edit billed prices in POS Billing.'),
    'billing.php wires canEditBilledPrice lock and client-side guard'
);
$check(
    str_contains($salesController, "Auth::can('billing', 'edit_price')")
    && str_contains($salesController, 'You do not have permission to edit billed prices in POS Billing.'),
    'SalesController enforces server-side POS billed price permission check'
);

$concernId = null;
$roleId = null;
$userId = null;

try {
    Auth::startSession();

    $rpCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `role_permissions` LIKE 'can_edit_price'"), 'Field');
    $upCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `user_permissions` LIKE 'can_edit_price'"), 'Field');
    $check(in_array('can_edit_price', $rpCols, true), 'Column role_permissions.can_edit_price exists');
    $check(in_array('can_edit_price', $upCols, true), 'Column user_permissions.can_edit_price exists');

    $uniq = substr(bin2hex(random_bytes(4)), 0, 8);
    DB::query(
        "INSERT INTO concerns (name, code, status, created_at) VALUES (?, ?, 'active', NOW())",
        ["POS Price Test Concern {$uniq}", "PPT-{$uniq}"]
    );
    $concernId = (int)DB::lastInsertId();

    DB::query(
        "INSERT INTO roles (concern_id, name, description, created_at) VALUES (?, ?, 'Test Role', NOW())",
        [$concernId, "PosStaffRole_{$uniq}"]
    );
    $roleId = (int)DB::lastInsertId();

    $billingModId = (int)DB::fetchValue("SELECT id FROM modules WHERE code = 'billing' LIMIT 1");
    $check($billingModId > 0, 'Module billing exists in modules table');

    DB::query(
        "INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE enabled = 1",
        [$concernId, $billingModId]
    );
    DB::query(
        "INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
         VALUES (?, ?, 1, 1, 1, 0, 0)",
        [$roleId, $billingModId]
    );

    $email = "pos_price_{$uniq}@example.com";
    DB::query(
        "INSERT INTO users (concern_id, role_id, name, employee_id, email, password_hash, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())",
        [$concernId, $roleId, "POS Staff {$uniq}", "POS-{$uniq}", $email, password_hash('Pass@123', PASSWORD_BCRYPT)]
    );
    $userId = (int)DB::lastInsertId();

    DB::query(
        "INSERT INTO user_permissions (user_id, concern_id, module_id, can_view, can_add, can_edit, can_delete, can_edit_price)
         VALUES (?, ?, ?, 1, 1, 1, 0, 0)",
        [$userId, $concernId, $billingModId]
    );

    $_SESSION = [
        'user' => [
            'id' => $userId,
            'name' => "POS Staff {$uniq}",
            'email' => $email,
            'concern_id' => $concernId,
            'role_id' => $roleId,
            'role_name' => "PosStaffRole_{$uniq}",
            'phone' => '',
        ],
        'concern' => ['id' => $concernId, 'name' => "POS Price Test Concern {$uniq}", 'code' => "PPT-{$uniq}"],
        'enabled_modules' => ['billing'],
    ];

    Auth::loadPermissions($userId, $roleId);
    $check(Auth::can('billing', 'add') === true, 'Staff can create POS bills when view+add are granted');
    $check(Auth::can('billing', 'edit_price') === false, 'Billed Price Edit is DENIED by default when toggle is OFF');

    // Render billing.php view snippet check with canEditBilledPrice = false
    $renderBillingFlag = static function (bool $canEditPriceFlag): string {
        $concernName = 'Test Shop';
        $staffName = 'POS Staff';
        $invoices = [];
        $variants = [];
        $selectedCid = 1;
        $printInvoice = null;
        $printItems = [];
        $customerChannels = [];
        $activeCoupons = [];
        $editInvoice = null;
        $editData = null;
        $csrfToken = 'test_csrf';
        $canEditBilledPrice = $canEditPriceFlag;
        ob_start();
        include __DIR__ . '/../app/views/concern/billing.php';
        return (string)ob_get_clean();
    };

    $lockedHtml = $renderBillingFlag(false);
    $check(str_contains($lockedHtml, 'const canEditBilledPrice = false;'), 'billing.php outputs canEditBilledPrice = false when disabled');

    // Enable user-level Billed Price Edit override
    DB::query(
        "UPDATE user_permissions SET can_edit_price = 1 WHERE user_id = ? AND module_id = ?",
        [$userId, $billingModId]
    );
    Auth::loadPermissions($userId, $roleId);
    $check(Auth::can('billing', 'edit_price') === true, 'Billed Price Edit is ALLOWED when user toggle is ENABLED');

    $unlockedHtml = $renderBillingFlag(true);
    $check(str_contains($unlockedHtml, 'const canEditBilledPrice = true;'), 'billing.php outputs canEditBilledPrice = true when enabled');

    // View revoked must also block edit_price
    DB::query(
        "UPDATE user_permissions SET can_view = 0 WHERE user_id = ? AND module_id = ?",
        [$userId, $billingModId]
    );
    Auth::loadPermissions($userId, $roleId);
    $check(Auth::can('billing', 'edit_price') === false, 'Revoking view access blocks Billed Price Edit even if edit_price=1');

    // Inherit from role when user override is NULL
    DB::query("UPDATE role_permissions SET can_edit_price = 1 WHERE role_id = ? AND module_id = ?", [$roleId, $billingModId]);
    DB::query("UPDATE user_permissions SET can_view = 1, can_edit_price = NULL WHERE user_id = ? AND module_id = ?", [$userId, $billingModId]);
    Auth::loadPermissions($userId, $roleId);
    $check(Auth::can('billing', 'edit_price') === true, 'Staff inherits Billed Price Edit when enabled on role and user override is NULL');

    // Explicit user deny overrides role grant
    DB::query("UPDATE user_permissions SET can_edit_price = 0 WHERE user_id = ? AND module_id = ?", [$userId, $billingModId]);
    Auth::loadPermissions($userId, $roleId);
    $check(Auth::can('billing', 'edit_price') === false, 'Explicit user deny (0) blocks Billed Price Edit even if enabled on role');
} finally {
    if ($concernId) {
        if ($userId) {
            DB::query("DELETE FROM user_permissions WHERE user_id = ?", [$userId]);
            DB::query("DELETE FROM users WHERE id = ?", [$userId]);
        }
        if ($roleId) {
            DB::query("DELETE FROM role_permissions WHERE role_id = ?", [$roleId]);
            DB::query("DELETE FROM roles WHERE id = ?", [$roleId]);
        }
        DB::query("DELETE FROM concern_modules WHERE concern_id = ?", [$concernId]);
        DB::query("DELETE FROM concerns WHERE id = ?", [$concernId]);
    }
    $_SESSION = [];
}

echo "\nResults: {$passed} Passed, {$failed} Failed\n";
exit($failed > 0 ? 1 : 0);
