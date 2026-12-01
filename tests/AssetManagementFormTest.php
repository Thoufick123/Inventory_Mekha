<?php

$assetView = file_get_contents(__DIR__ . '/../app/views/admin/assets.php');
$adminController = file_get_contents(__DIR__ . '/../app/controllers/AdminController.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');
$outwardController = file_get_contents(__DIR__ . '/../app/controllers/OutwardController.php');
$inwardController = file_get_contents(__DIR__ . '/../app/controllers/InwardController.php');
$inwardView = file_get_contents(__DIR__ . '/../app/views/concern/inward.php');
$assetTransferSchema = file_get_contents(__DIR__ . '/../app/services/AssetTransferSchema.php');
$databaseSchema = file_get_contents(__DIR__ . '/../database/schema.sql');
$seedSql = file_get_contents(__DIR__ . '/../database/seed.sql');
$deleteAssetStart = strpos($adminController, 'public function deleteAsset(): void {');
$deleteAssetEnd = strpos($adminController, 'private function parseRequestedConcernIds(): array {', $deleteAssetStart);
$deleteAssetMethod = substr($adminController, $deleteAssetStart, $deleteAssetEnd - $deleteAssetStart);

$checks = [
    'Asset categories include saved values and allow adding a custom category' =>
        strpos($adminController, 'SELECT DISTINCT TRIM(`category`)') !== false
        && strpos($adminController, 'SELECT name FROM asset_categories WHERE is_active = 1') !== false
        && strpos($assetView, 'value="__add_new__">+ Add New Category</option>') !== false
        && strpos($assetView, 'name="category" id="add_asset_category"') !== false
        && strpos($assetView, 'name="category" id="edit_asset_category"') !== false,
    'Asset categories can be edited and deleted while preserving assets' =>
        strpos($assetView, "openAssetCategoryManager('add_asset_category_select', 'edit', this.dataset.category)") !== false
        && strpos($assetView, "openAssetCategoryManager('add_asset_category_select', 'delete', this.dataset.category)") !== false
        && strpos($assetView, 'class="dropdown-menu w-100 shadow-sm"') !== false
        && strpos($assetView, '/admin/assets/category/update') !== false
        && strpos($assetView, '/admin/assets/category/delete') !== false
        && strpos($routes, "AdminController::class, 'updateAssetCategory'") !== false
        && strpos($routes, "AdminController::class, 'deleteAssetCategory'") !== false
        && strpos($adminController, 'public function updateAssetCategory(): void') !== false
        && strpos($adminController, 'public function deleteAssetCategory(): void') !== false
        && strpos($adminController, 'UPDATE assets SET category = NULL WHERE TRIM(category) = ?') !== false
        && strpos($adminController, '$this->saveAssetCategoryOption($category)') !== false
        && strpos($adminController, 'UPDATE asset_categories SET is_active = 0') !== false
        && strpos($databaseSchema, 'CREATE TABLE IF NOT EXISTS `asset_categories`') !== false
        && strpos($seedSql, 'CREATE TABLE IF NOT EXISTS `asset_categories`') !== false,
    'Asset code is previewed from category and generated from the saved asset ID' =>
        strpos($assetView, 'id="add_asset_code"') !== false
        && strpos($assetView, 'updateAssetCodePreview') !== false
        && strpos($adminController, '$this->generatedAssetCode($category, $assetId)') !== false
        && strpos($adminController, "'MACHINERY' => 'MCH'") !== false,
    'Assets require an active concern and legacy unassigned assets can be assigned' =>
        strpos($assetView, 'name="concern_id" class="form-select" required') !== false
        && strpos($assetView, 'id="edit_asset_concern_id" class="form-select" required') !== false
        && strpos($assetView, 'Not a Particular Concern') === false
        && strpos($adminController, 'Select an active concern for this asset.') !== false
        && strpos($adminController, 'UPDATE assets SET concern_id = ?, asset_code = ?') !== false
        && strpos($assetView, 'if (\\App\\Core\\Auth::isSuperAdmin()):') !== false
        && strpos($assetView, 'Login Concern') !== false
        && strpos($assetView, "htmlspecialchars(\$concerns[0]['name'] ?? '')") !== false
        && strpos($adminController, 'WHERE a.concern_id = ?') !== false
        && strpos($adminController, '$assetScopeSql') !== false
        && strpos($adminController, 'AND 1 = 0') !== false
        && strpos($databaseSchema, '`concern_id` int(11) NOT NULL') !== false
        && strpos($databaseSchema, 'ON DELETE RESTRICT') !== false,
    'Asset actions provide a printable label with the saved asset details' =>
        strpos($assetView, 'title="Print Asset Label"') !== false
        && strpos($assetView, 'printAssetLabel(') !== false
        && strpos($assetView, 'size:60mm 40mm') !== false
        && strpos($assetView, 'grid-template-columns:22mm minmax(0,1fr)') !== false
        && strpos($assetView, 'label.append(qr, details)') !== false
        && strpos($assetView, 'id = \'asset-label-qr\'') !== false
        && strpos($assetView, '/assets/js/qrcode.min.js') !== false
        && strpos($assetView, 'text: String(asset.id || \'\')') !== false
        && strpos($assetView, "element.textContent = text") !== false,
    'Asset outward requires an active source and destination and blocks pending transfers' =>
        strpos($assetView, '/admin/assets/outward') !== false
        && strpos($assetView, 'onclick="openAssetTransferModal()"') !== false
        && strpos($assetView, 'name="asset_id" id="asset_transfer_id"') !== false
        && strpos($assetView, 'title="Outward Asset"') === false
        && strpos($assetView, 'name="source_concern_id"') !== false
        && strpos($assetView, 'data-fixed-concern-id=') !== false
        && strpos($assetView, "source.value = source.dataset.fixedConcernId || '';") !== false
        && strpos($outwardController, '$sourceConcernId = Auth::isSuperAdmin()') !== false
        && strpos($outwardController, 'public function storeAssetTransfer(): void') !== false
        && strpos($outwardController, 'already has an outward transfer awaiting inward receipt') !== false
        && strpos($outwardController, 'must be assigned to the selected source concern before dispatch') !== false
        && strpos($outwardController, "SELECT id FROM concerns WHERE id = ? AND status = 'active'") !== false,
    'Awaiting asset transfers disappear from source inventory and are assigned to destination on receipt' =>
        strpos($adminController, 'WHERE pending_oai.asset_id = a.id AND pending_iai.id IS NULL') !== false
        && strpos($inwardController, 'UPDATE assets SET concern_id = ? WHERE id = ?') !== false
        && strpos($inwardController, 'public function receiveAssetTransfer(): void') !== false,
    'Asset management removes the marked subtitle' =>
        strpos($assetView, 'Track fixed equipment, machinery, factory fixtures, and company assets across all concerns.') === false,
    'Asset outward scanning is limited to eligible assets for the selected concern' =>
        strpos($assetView, 'id="asset_transfer_scan"') !== false
        && strpos($assetView, 'id="asset_transfer_reader"') !== false
        && strpos($assetView, 'function processAssetTransferScan(') !== false
        && strpos($assetView, 'function filterAssetTransferOptions()') !== false
        && strpos($assetView, "assetConcernId !== sourceId") !== false
        && strpos($assetView, 'Only assets assigned to the selected source concern can be dispatched.') !== false
        && strpos($assetView, 'option.value === scannedCode || option.dataset.assetCode === scannedCode') !== false
        && strpos($assetView, 'No active asset with that code is available for the selected concern.') !== false,
    'Asset outward captures and validates driver details' =>
        strpos($assetView, 'name="driver_name"') !== false
        && strpos($assetView, 'name="driver_contact"') !== false
        && strpos($assetView, 'maxlength="150" autocomplete="name" required') !== false
        && strpos($assetView, 'maxlength="10" pattern="[6-9][0-9]{9}"') !== false
        && strpos($assetView, 'pattern="[6-9][0-9]{9}"') !== false
        && strpos($outwardController, 'Enter a valid driver name (2-150 letters') !== false
        && strpos($outwardController, "preg_match('/^[6-9][0-9]{9}$/D', \$driverContact)") !== false
        && strpos($outwardController, 'vehicle_number, driver_name, driver_contact, total_boxes') !== false,
    'Asset inward records receipt and assigns the asset to the destination concern' =>
        strpos($inwardController, 'public function receiveAssetTransfer(): void') !== false
        && strpos($inwardController, 'INSERT INTO inward_asset_items') !== false
        && strpos($inwardController, 'UPDATE assets SET concern_id = ? WHERE id = ?') !== false
        && strpos($inwardView, '/m/inward/receive-assets') !== false
        && strpos($inwardView, 'FIXED ASSET OUTWARD') !== false,
    'Inward consignment edit shows source instead of warehouse location' =>
        strpos($inwardView, 'id="editInwardSource" class="form-control" readonly') !== false
        && strpos($inwardView, 'Warehouse / Location') === false
        && strpos($inwardView, 'data-source-concern=') !== false
        && strpos($inwardController, '$locationSubmitted = array_key_exists(\'location\', $_POST)') !== false,
    'Fixed asset inward ledger provides a detail view action' =>
        strpos($inwardView, 'title="View Asset Inward Details"') !== false
        && strpos($inwardView, 'onclick="openAssetInwardView(this)"') !== false
        && strpos($inwardView, 'id="modalViewAssetInward"') !== false
        && strpos($inwardView, 'id="viewAssetInwardCodes"') !== false
        && strpos($inwardView, 'data-asset-codes=') !== false
        && strpos($inwardView, 'data-assets=') !== false
        && strpos($inwardController, 'SELECT oai.outward_id, a.id, a.name, a.asset_code, a.category, a.location') !== false
        && strpos($inwardView, "addLine('small text-muted', asset.category || 'General')") !== false
        && strpos($inwardView, 'text: String(asset.id)') !== false
        && strpos($inwardView, 'new QRCode(qr, {') !== false
        && strpos($inwardView, 'qrError.textContent = \'The QR code generator could not be loaded.\'') !== false,
    'Production Inward delete submits the linked receipt and safely reverses asset assignment' =>
        strpos($inwardController, 'AS received_inward_id') !== false
        && strpos($inwardView, 'action="<?= \\App\\Core\\Controller::url(\'/m/inward/delete\') ?>"') !== false
        && strpos($inwardView, 'name="id" value="<?= (int)$ib[\'received_inward_id\'] ?>"') !== false
        && strpos($inwardController, 'COALESCE(oai.asset_source_concern_id, inw.from_concern_id) AS source_concern_id') !== false
        && strpos($inwardController, 'later transfer; its earlier inward record cannot be deleted.') !== false
        && strpos($inwardController, 'UPDATE assets SET concern_id = ? WHERE id = ?') !== false
        && strpos($inwardController, 'DELETE FROM inwards WHERE id = ?') !== false,
    'Asset deletion preserves completed transfer history and blocks pending transfers' =>
        strpos($deleteAssetMethod, 'FOR UPDATE') !== false
        && strpos($deleteAssetMethod, 'awaiting inward receipt') !== false
        && strpos($deleteAssetMethod, "UPDATE assets SET status = 'disposed'") !== false
        && strpos($deleteAssetMethod, 'DELETE FROM assets WHERE id = ?') !== false
        && strpos($deleteAssetMethod, 'inward_asset_items') !== false
        && strpos($assetView, 'transfer history will be marked as disposed') !== false,
    'Asset transfer schema is created for both outward and inward tracking' =>
        strpos($assetTransferSchema, 'CREATE TABLE IF NOT EXISTS `outward_asset_items`') !== false
        && strpos($assetTransferSchema, 'CREATE TABLE IF NOT EXISTS `inward_asset_items`') !== false
        && strpos($inwardView, '<<<<<<<') === false
        && strpos($inwardView, '>>>>>>>') === false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
