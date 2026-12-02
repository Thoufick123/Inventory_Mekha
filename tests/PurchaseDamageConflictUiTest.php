<?php
require_once __DIR__ . '/../app/core/Autoloader.php';

$isSuperAdmin = true;
$selectedCid = 1;
$allConcerns = [['id' => 1, 'name' => 'Test Concern']];
$csrfToken = 'purchase-damage-test-token';
$damageReasons = [];
$canAddDamage = true;
$canEditDamage = true;
$canDeleteDamage = true;
$damages = [[
    'history_source' => 'quarantine',
    'record_id' => 1,
    'damage_no' => 'PD-TEST-1',
    'concern_id' => 1,
    'concern_name' => 'Test Concern',
    'supplier_name' => 'Test Supplier',
    'item_name' => 'Test Fabric',
    'item_code' => 'TEST-1',
    'item_type' => 'rolls',
    'tag_code' => 'TEST-TAG',
    'qty' => 1,
    'location' => 'Main Store',
    'reason' => 'Tear',
    'notes' => '',
    'photo_url' => 'https://res.cloudinary.com/demo/image/upload/test.jpg',
    'damaged_weight' => 1,
    'estimated_loss' => 1,
    'action_taken' => 'Quarantined',
    'created_at' => '2026-01-01 10:00:00',
]];
$purchaseDamageSource = file_get_contents(__DIR__ . '/../app/views/concern/purchase_damage.php');

ob_start();
include __DIR__ . '/../app/views/concern/purchase_damage.php';
$html = ob_get_clean();

$checks = [
    'Purchase damage page renders without merge-conflict markers' =>
        strpos($html, '<<<<<<<') === false
        && strpos($html, '=======') === false
        && strpos($html, '>>>>>>>') === false,
    'Purchase damage scanner, export card, and history table render together' =>
        strpos($html, 'Scan Purchase Stock Label') !== false
        && strpos($html, 'Quarantine history') !== false
        && strpos($html, 'Damage No.') !== false
        && strpos($purchaseDamageSource, "include __DIR__ . '/../partials/export_card.php';") !== false,
    'Obsolete duplicate damage row is not rendered' =>
        strpos($html, 'openViewPurchaseDamageModal') === false
        && strpos($html, '$d[\'qty\']') === false,
    'Selected concern is carried to the export endpoint' =>
        strpos($purchaseDamageSource, "purchase_damage/export' . " . '$exportQuery') !== false
        && strpos($purchaseDamageSource, "'?concern_id='") !== false
        && strpos($purchaseDamageSource, '$selectedCid') !== false,
    'Purchase damage image uploads with the quarantine form and displays in history' =>
        strpos($html, 'enctype="multipart/form-data"') !== false
        && strpos($html, 'name="damage_image"') !== false
        && strpos($html, 'View damage image') !== false,
    'Purchase damage image URL is persisted in the quarantine schema and save flow' =>
        strpos(file_get_contents(__DIR__ . '/../app/services/PurchaseDamageService.php'), '`photo_url` VARCHAR(1000) NULL') !== false
        && strpos(file_get_contents(__DIR__ . '/../app/services/PurchaseDamageService.php'), 'uploadImageToCloudinary($photoFile') !== false
        && strpos(file_get_contents(__DIR__ . '/../app/controllers/PurchaseController.php'), '$_FILES[\'damage_image\']') !== false
        && strpos(file_get_contents(__DIR__ . '/../database/schema.sql'), '`photo_url` varchar(1000) DEFAULT NULL') !== false,
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . "\n";
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
