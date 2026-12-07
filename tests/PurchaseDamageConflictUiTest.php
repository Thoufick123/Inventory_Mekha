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
$damageExchangeProducts = [
    'rolls' => [[
        'id' => 12,
        'name' => 'Replacement Roll',
        'code' => 'ROLL-12',
        'details' => 'Blue | Floral',
    ]],
    'garment_other' => [[
        'id' => 34,
        'name' => 'Replacement Garment',
        'code' => 'GAR-34',
        'details' => 'Size M',
    ]],
];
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
    'exchange_item_name' => 'Replacement Roll',
    'exchange_item_code' => 'ROLL-12',
    'exchange_qty' => 1,
    'exchange_weight' => 2.5,
    'photo_url' => 'https://res.cloudinary.com/demo/image/upload/test.jpg',
    'damaged_weight' => 1,
    'estimated_loss' => 1,
    'action_taken' => 'Quarantined',
    'created_at' => '2026-01-01 10:00:00',
]];
$purchaseDamageSource = file_get_contents(__DIR__ . '/../app/views/concern/purchase_damage.php');
$purchaseStocksSource = file_get_contents(__DIR__ . '/../app/views/concern/purchase_stocks.php');
$purchaseDamageService = file_get_contents(__DIR__ . '/../app/services/PurchaseDamageService.php');
$purchaseController = file_get_contents(__DIR__ . '/../app/controllers/PurchaseController.php');
$databaseSchema = file_get_contents(__DIR__ . '/../database/schema.sql');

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
    'Exchange controls include available replacement products and raw-roll weight' =>
        strpos($html, 'Supplier exchange received') !== false
        && strpos($html, 'Select replacement product') !== false
        && strpos($html, 'Total received weight') !== false
        && strpos($html, 'Replacement Roll') !== false
        && strpos($html, 'Replacement Garment') !== false
        && strpos($purchaseDamageSource, 'const code = product.code') !== false,
    'Exchange details are visible in quarantine history' =>
        strpos($html, 'Exchange: Replacement Roll') !== false
        && strpos($html, '2.50 kg') !== false,
    'Obsolete duplicate damage row is not rendered' =>
        strpos($html, 'openViewPurchaseDamageModal') === false
        && strpos($html, '$d[\'qty\']') === false,
    'Selected concern is carried to the export endpoint' =>
        strpos($purchaseDamageSource, "purchase_damage/export' . " . '$exportQuery') !== false
        && strpos($purchaseDamageSource, "'?concern_id='") !== false
        && strpos($purchaseDamageSource, '$selectedCid') !== false,
    'Purchase damage image fields are attached to each scanned product and match its quantity' =>
        strpos($html, 'enctype="multipart/form-data"') !== false
        && strpos($purchaseDamageSource, 'name="damage_images[${index}][]"') !== false
        && strpos($purchaseDamageSource, 'multiple aria-label="Damage images') !== false
        && strpos($purchaseDamageSource, 'entry.images.length !== entry.qty') !== false
        && strpos($purchaseDamageSource, 'name="damage_image"') === false
        && strpos($html, 'View damage image') !== false,
    'Each per-unit image is uploaded and stored against its quarantine record' =>
        strpos($purchaseDamageService, 'count($rowPhotoFiles) !== $unitQty') !== false
        && strpos($purchaseDamageService, 'uploadImageToCloudinary($photoFile, \'purchase-damage\')') !== false
        && strpos($purchaseDamageService, 'purchase_damage_quarantine_photos') !== false
        && strpos($purchaseController, '$_FILES[\'damage_images\']') !== false
        && strpos($databaseSchema, 'CREATE TABLE IF NOT EXISTS `purchase_damage_quarantine_photos`') !== false,
    'Exchange quantities and received stock are reconciled on damage edits and deletes' =>
        strpos($purchaseDamageService, 'CREATE TABLE IF NOT EXISTS `purchase_damage_exchanges`') !== false
        && strpos($purchaseDamageService, 'exchange_weight_missing') !== false
        && strpos($purchaseDamageService, 'self::adjustExchangeStock(') !== false
        && strpos($purchaseDamageService, 'replacement_qty = ?, replacement_weight = ?') !== false
        && strpos($purchaseController, 'LEFT JOIN purchase_damage_exchanges ex') !== false,
    'Purchase Damage tab hides the duplicate concern filter' =>
        strpos($purchaseStocksSource, 'App\\Core\\Auth::isSuperAdmin() && $activeTab !== \'damage\' && !empty($allConcerns)') !== false,
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . "\n";
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
