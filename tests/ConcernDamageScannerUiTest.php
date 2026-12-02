<?php
require_once __DIR__ . '/../app/core/Autoloader.php';

$isSuperAdmin = false;
$canAddDamage = true;
$canEditDamage = true;
$canDeleteDamage = true;
$selectedCid = 1;
$csrfToken = 'concern-damage-test-token';
$concernName = 'GRM Garments';
$allConcerns = [];
$search = '';
$sourceType = '';
$selectedLocation = '';
$status = '';
$metrics = [
    'damaged_qty' => 8,
    'rework_qty' => 0,
    'estimated_loss' => 670,
    'recovered_qty' => 0,
    'recovered_value' => 0,
];
$locations = ['Main Store'];
$damages = [[
    'id' => 1,
    'damage_no' => 'DMG-20261113-0001',
    'variant_name' => 'Red Shirt',
    'product_code' => 'SKU-RED-M',
    'size' => 'M',
    'category_name' => 'Shirts',
    'location' => 'Main Store',
    'qty' => 2,
    'unit_price' => 335,
    'mrp' => 400,
    'loss_amount' => 0,
    'reason' => 'Handling fall',
    'user_name' => 'Staff',
    'created_at' => '2026-11-13 12:00:00',
    'current_status' => 'LOGGED',
    'has_quarantine' => 1,
    'origin_module' => 'Purchase Inward Item',
    'origin_ref_id' => 17,
]];

ob_start();
include __DIR__ . '/../app/views/concern/concern_damage.php';
$listHtml = ob_get_clean();

$checks = [
    'Damage list mirrors the dashboard and case table structure' =>
        strpos($listHtml, 'Damaged Units (Quarantine)') !== false
        && strpos($listHtml, 'Factory Rework Units') !== false
        && strpos($listHtml, 'Estimated Loss Valuation') !== false
        && strpos($listHtml, 'Salvaged / Repaired') !== false
        && strpos($listHtml, 'Source &amp; Origin Batch') !== false
        && strpos($listHtml, 'Loss / Valuation') !== false,
    'Damage list links to the dedicated scan-entry page' =>
        strpos($listHtml, '/m/concern_damage/new') !== false
        && strpos($listHtml, 'Scan &amp; Log Damage / Rework') !== false
        && strpos($listHtml, '/m/concern_damage/outward') !== false,
];

$canAddDamage = false;
$canEditDamage = false;
$canDeleteDamage = false;
ob_start();
include __DIR__ . '/../app/views/concern/concern_damage.php';
$restrictedListHtml = ob_get_clean();
$checks['Damage list hides actions the user cannot access'] =
    strpos($restrictedListHtml, 'Scan &amp; Log Damage / Rework') === false
    && strpos($restrictedListHtml, 'title="Edit reason"') === false
    && strpos($restrictedListHtml, 'title="Resolve / rework"') === false
    && strpos($restrictedListHtml, '/m/concern_damage/delete') === false
    && strpos($restrictedListHtml, 'openViewConcernDamageModal') !== false;

$locations = ['1', 'Main Store', 'WAREHOUSE:1:AVAILABLE'];
ob_start();
include __DIR__ . '/../app/views/concern/concern_damage_entry.php';
$entryHtml = ob_get_clean();
$checks['Damage entry provides concern-scoped QR scanning and a queue without a location selector'] =
    strpos($entryHtml, 'Live Concern QR Scanner') !== false
    && strpos($entryHtml, 'Source Warehouse / Location') === false
    && strpos($entryHtml, 'damageSourceLocation') === false
    && strpos($entryHtml, 'locationSelect') === false
    && strpos($entryHtml, 'name="location"') === false
    && strpos($entryHtml, 'data-scan-url=') !== false
    && strpos($entryHtml, 'Damaged / Rework Items Queue') !== false
    && strpos($entryHtml, 'GRMAPSHRL01') !== false
    && strpos($entryHtml, 'Damage Reason *') !== false
    && strpos($entryHtml, 'Available') !== false
    && strpos($entryHtml, 'scanned_items') !== false
    && strpos($entryHtml, 'Products and available stock are checked within the selected concern.') !== false;
$checks['Concern damage image input is attached to each queued scanned product'] =
    strpos($entryHtml, 'concern_damage_images[${item.variant_id}]') !== false
    && strpos($entryHtml, 'Damage image for ${item.variant_name}') !== false
    && strpos($entryHtml, 'name="damage_image"') === false;
$checks['Concern users see their fixed concern name instead of a concern selector'] =
    strpos($entryHtml, 'GRM Garments') !== false
    && strpos($entryHtml, 'id="entryConcernId"') === false;

$allConcerns = [
    ['id' => 1, 'name' => 'GRM Garments', 'code' => 'GRM'],
    ['id' => 2, 'name' => 'Apex Fashion', 'code' => 'APX'],
];
$outwards = [];
ob_start();
include __DIR__ . '/../app/views/concern/concern_damage_outward.php';
$damageOutwardHtml = ob_get_clean();
$checks['Damage outward scans stock, displays damaged availability, and selects a destination concern'] =
    strpos($damageOutwardHtml, 'id="damageOutwardScanButton"') !== false
    && strpos($damageOutwardHtml, 'Available Damaged Qty') !== false
    && strpos($damageOutwardHtml, 'name="destination_concern_id"') !== false
    && strpos($damageOutwardHtml, 'name="scanned_items_json"') !== false
    && strpos($damageOutwardHtml, 'enctype="multipart/form-data"') !== false
    && strpos($damageOutwardHtml, 'damage_images[${item.variant_id}]') !== false
    && strpos($damageOutwardHtml, 'Damage image for ${item.variant_name}') !== false
    && strpos($damageOutwardHtml, 'id="damageOutwardImage"') === false
    && strpos($damageOutwardHtml, '/m/concern_damage/outward/scan') !== false
    && strpos($damageOutwardHtml, '/m/concern_damage/outward/store') !== false;

$damageController = file_get_contents(__DIR__ . '/../app/controllers/DamageController.php');
$damageEntryHtml = $entryHtml;
$damageSchema = file_get_contents(__DIR__ . '/../database/schema.sql');
$damageMigration = file_get_contents(__DIR__ . '/../database/migrate_all_tables.php');
$inwardItemSchemaRepair = strpos($damageController, 'ADD COLUMN `damage_photo_url` VARCHAR(1000) NULL AFTER `qty`') !== false;
$outwardItemsSchemaStart = strpos($damageSchema, 'CREATE TABLE IF NOT EXISTS `outward_items`');
$outwardItemsSchemaEnd = strpos($damageSchema, ') ENGINE=', $outwardItemsSchemaStart === false ? 0 : $outwardItemsSchemaStart);
$outwardItemsSchema = ($outwardItemsSchemaStart !== false && $outwardItemsSchemaEnd !== false)
    ? substr($damageSchema, $outwardItemsSchemaStart, $outwardItemsSchemaEnd - $outwardItemsSchemaStart)
    : '';
$checks['Concern damage image uploads to Cloudinary and appears in damage details'] =
    strpos($damageEntryHtml, 'enctype="multipart/form-data"') !== false
    && strpos($damageController, "getDamageImageUpload('concern_damage_images', \$variantId)") !== false
    && strpos($damageController, "uploadImageToCloudinary(\$damageImage, 'concern-damage')") !== false
    && strpos($damageController, '$photoUrlsByVariant[$item[\'variant_id\']] ?? null') !== false
    && strpos($damageSchema, '`photo_url` varchar(1000) DEFAULT NULL,') !== false
    && strpos($damageMigration, 'MODIFY COLUMN `photo_url` VARCHAR(1000) NULL') !== false
    && strpos(file_get_contents(__DIR__ . '/../app/views/concern/concern_damage.php'), 'view_cdamage_photo') !== false;
$checks['Damage outward scanner and dispatch accept only stock in DAMAGED locations'] =
    strpos($damageController, 'private function getVariantDamagedStockRows') !== false
    && strpos($damageController, "location LIKE '%:DAMAGED'") !== false
    && strpos($damageController, "'damage_transfer'") !== false
    && strpos($damageController, 'damage_photo_url') !== false
    && strpos($damageController, "'Outward Transit'") !== false;
$checks['Damage outward stores a separate Cloudinary image on each queued product'] =
    strpos($damageController, "getDamageImageUpload('damage_images', (int)\$variantId)") !== false
    && strpos($damageController, 'uploadImageToCloudinary($damageImage, \'damage-outward\')') !== false
    && strpos($damageController, 'INSERT INTO outward_items (concern_id, outward_id, variant_id, qty, damage_photo_url)') !== false
    && $inwardItemSchemaRepair
    && strpos($outwardItemsSchema, '`damage_photo_url` varchar(1000) DEFAULT NULL,') !== false
    && strpos($damageMigration, 'ALTER TABLE `outward_items` ADD COLUMN `damage_photo_url`') !== false;
$warehouseService = file_get_contents(__DIR__ . '/../app/services/WarehouseService.php');
$checks['Damage outward receipt is always recorded as quarantined damaged stock'] =
    strpos($warehouseService, '$isDamageTransfer') !== false
    && strpos($warehouseService, 'DamageService::recordTransferredDamage(') !== false;
$inwardController = file_get_contents(__DIR__ . '/../app/controllers/InwardController.php');
$inwardScanView = file_get_contents(__DIR__ . '/../app/views/concern/inward_scan.php');
$inwardListView = file_get_contents(__DIR__ . '/../app/views/concern/inward.php');
$checks['Damage inward shows the transfer manifest and keeps label-generation actions hidden'] =
    strpos($inwardController, 'source_concern_name') !== false
    && strpos($inwardController, 'o.damage_photo_url') !== false
    && strpos($inwardController, 'oi.damage_photo_url') !== false
    && strpos($inwardController, '$receivedQtyForMatch = $isDamageTransfer ? $totalDamaged : $totalCredited') !== false
    && strpos($inwardScanView, 'Damage Transfer Manifest') !== false
    && strpos($inwardScanView, '$isDamageTransfer && !$hasItemDamagePhotos && !empty($outward[\'damage_photo_url\'])') !== false
    && strpos($inwardScanView, '$isDamageTransfer && !empty($it[\'damage_photo_url\'])') !== false
    && strpos($inwardListView, '$ib[\'damage_item_photo_urls\']') !== false
    && strpos($inwardScanView, "isDamageTransfer ? 'Receive Damage Outward' : 'Complete Inward Shipment'") !== false
    && strpos($inwardScanView, 'Receive Damaged Stock') !== false;

$isSuperAdmin = true;
$allConcerns = [
    ['id' => 1, 'name' => 'GRM Garments', 'code' => 'GRM'],
    ['id' => 2, 'name' => 'Apex Fashion', 'code' => 'APX'],
];
ob_start();
include __DIR__ . '/../app/views/concern/concern_damage_entry.php';
$adminEntryHtml = ob_get_clean();
$checks['Super admins can select a concern and scan on the same entry page'] =
    strpos($adminEntryHtml, 'id="entryConcernId"') !== false
    && strpos($adminEntryHtml, 'value="1" selected') !== false
    && strpos($adminEntryHtml, 'Live Concern QR Scanner') !== false
    && strpos($adminEntryHtml, 'Continue') === false;

$locationMethod = new ReflectionMethod(App\Services\DamageService::class, 'locationWithState');
$locationMethod->setAccessible(true);
$checks['Quarantine location mapping preserves the exact available location'] =
    $locationMethod->invoke(null, 'Main Store', 'DAMAGED') === 'Main Store:DAMAGED'
    && $locationMethod->invoke(null, 'Main Store', 'AVAILABLE') === 'Main Store'
    && $locationMethod->invoke(null, 'WAREHOUSE:1:AVAILABLE', 'DAMAGED') === 'WAREHOUSE:1:DAMAGED'
    && $locationMethod->invoke(null, 'WAREHOUSE:1:AVAILABLE', 'AVAILABLE') === 'WAREHOUSE:1:AVAILABLE';

$damageController = file_get_contents(__DIR__ . '/../app/controllers/DamageController.php');
$checks['Finished-goods damage labels resolve by embedded variant ID within the selected concern'] =
    strpos($damageController, 'QrService::parseFinishedGoodsCode($tagCode)') !== false
    && strpos($damageController, '$finishedGoodsCode[\'variant_id\']') !== false
    && strpos($damageController, 'WHERE v.id = ? AND v.concern_id = ?') !== false;
$checks['Damage scanning accepts stocked inactive variants and checks all usable concern locations'] =
    strpos($damageController, 'private function getVariantAvailableStockRows') !== false
    && strpos($damageController, 'AND location NOT LIKE \'%:DAMAGED\'') !== false
    && strpos($damageController, '$availableStockRows = $this->getVariantAvailableStockRows') !== false
    && strpos($damageController, '$this->getVariantAvailableStockRows($cid, $item[\'variant_id\'], true)') !== false
    && strpos($damageController, '$damageQty = min($remainingQty, (float)$stock[\'qty\'])') !== false
    && strpos($damageController, 'DamageService::log(') !== false
    && strpos($damageController, 'WHERE id = ? AND concern_id = ?') !== false
    && strpos($damageController, 'StockService::getQty($concernId') === false;
$damageView = file_get_contents(__DIR__ . '/../app/views/concern/concern_damage.php');
$adminController = file_get_contents(__DIR__ . '/../app/controllers/AdminController.php');
$checks['Concern damage inherits active workspace scope and preserves explicit All Concerns for export'] =
    strpos($damageController, "array_key_exists('concern_id', \$_GET) || array_key_exists('concern_id', \$_POST)") !== false
    && strpos($damageController, '$concernId = Auth::concernId();') !== false
    && strpos($damageController, '$cid = $this->requestConcernId();') !== false
    && strpos($damageView, "'?concern_id=' . (int)(\$selectedCid ?? 0)") !== false;
$checks['Switching workspaces clears stale Concern Damage concern filters'] =
    strpos($adminController, "m/concern_damage(?:/|$)") !== false
    && strpos($adminController, "unset(\$refererQuery['concern_id']);") !== false;

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . "\n";
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
