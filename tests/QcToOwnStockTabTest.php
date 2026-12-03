<?php
require_once __DIR__ . '/../app/core/Autoloader.php';

$checks = [];

// 1. Check StockController SQL recognizes 'Production QC' as 'own'
$controllerSource = file_get_contents(__DIR__ . '/../app/controllers/StockController.php');
$checks['StockController maps Production QC to own stock source'] =
    strpos($controllerSource, "WHEN 'Production QC' THEN 'own'") !== false;

$checks['StockController includes Production QC in latest_inbound subquery'] =
    preg_match("/ref_module\s+IN\s*\([^)]*'Production QC'[^)]*\)/", $controllerSource) === 1;

$checks['StockController includes fallback for qc_inspection_items, stitching_items and batches'] =
    strpos($controllerSource, "FROM qc_inspection_items") !== false
    && strpos($controllerSource, "FROM stitching_items") !== false
    && strpos($controllerSource, "FROM batches") !== false;

$productionSource = file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
$checks['QC resolves missing variant IDs through shared matching and persists them to stitching items'] =
    strpos($productionSource, 'VariantService::findOrCreate') !== false
    && strpos($productionSource, 'UPDATE stitching_items') !== false
    && strpos($productionSource, 'LEFT JOIN program_rolls pr ON pr.id = ci.program_roll_id') !== false
    && strpos($productionSource, 'resolved_sub_sub_category_id') !== false
    && strpos($productionSource, '$qcId, $catalogId, $variantId, $stitchingItemId') !== false;

// 2. Check stockAdjustmentModule handles Production QC
$reflection = new ReflectionClass(\App\Controllers\StockController::class);
$method = $reflection->getMethod('stockAdjustmentModule');
$method->setAccessible(true);
$controllerInstance = $reflection->newInstanceWithoutConstructor();

$adjustmentModule = $method->invoke($controllerInstance, 'Production QC');
$checks['stockAdjustmentModule converts Production QC to Production Stock Adjustment'] =
    ($adjustmentModule === 'Production Stock Adjustment');

// 3. Check DamageController includes Production QC in 'own' filter
$damageSource = file_get_contents(__DIR__ . '/../app/controllers/DamageController.php');
$checks['DamageController includes Production QC in own source filter'] =
    strpos($damageSource, "'Production QC'") !== false;

// 4. View Rendering Test: Ensure QC stocks with stock_source = 'own' render in "Own Products" tab
$isSuperAdmin = false;
$selectedCid = 1;
$canEditStock = true;
$csrfToken = 'test-token';
$stocks = [
    [
        'stock_source' => 'own',
        'product_code' => 'COT-B-MI-Free Size',
        'variant_name' => '',
        'product_name' => 'Product',
        'sub_subcategory_name' => 'QC Tunic',
        'subcategory_name' => 'Tops',
        'variant_attributes' => json_encode(['color' => 'brown', 'size' => 'Free Size']),
        'size' => 'Free Size',
        'weight' => 0.4,
        'weight_unit' => 'pcs',
        'category_name' => 'General Raw Materials',
        'subcategory_name' => '-',
        'location' => 'Main Store',
        'qty' => 70,
        'cost_price' => 0,
        'price' => 250,
        'mrp' => 500,
        'concern_id' => 1,
        'variant_id' => 101,
    ],
    [
        'stock_source' => 'own',
        'product_code' => 'COT-B-MI-XXL',
        'variant_name' => 'Product',
        'product_name' => 'Product',
        'sub_subcategory_name' => '-',
        'subcategory_name' => 'QC Shirts',
        'variant_attributes' => json_encode(['color' => 'brown', 'size' => 'XXL']),
        'size' => 'XXL',
        'weight' => 0.4,
        'weight_unit' => 'pcs',
        'category_name' => 'General Raw Materials',
        'subcategory_name' => '-',
        'location' => 'Main Store',
        'qty' => 60,
        'cost_price' => 0,
        'price' => 250,
        'mrp' => 500,
        'concern_id' => 1,
        'variant_id' => 102,
    ],
];
$totalUnits = 130;
$totalValuation = 0;
$exportTitle = 'Stock Export';
$exportSubtitle = 'Test';
$exportUrl = '/m/stocks/export';
$prefix = 'stock_test';

ob_start();
include __DIR__ . '/../app/views/concern/stocks.php';
$html = ob_get_clean();

$checks['Own and purchase products use one combined stock list without tabs'] =
    strpos($html, 'data-stock-source-tab') === false
    && strpos($html, 'data-stock-source="own"') !== false
    && strpos($html, 'data-stock-source="purchase"') !== false;

$checks['QC stock without a product name falls back to sub-subcategory, then subcategory'] =
    strpos($html, '>QC Tunic</span>') !== false
    && strpos($html, '>QC Shirts</span>') !== false;

$allPassed = true;
foreach ($checks as $name => $passed) {
    if ($passed) {
        echo "[PASS] {$name}\n";
    } else {
        echo "[FAIL] {$name}\n";
        $allPassed = false;
    }
}

if (!$allPassed) {
    exit(1);
}
echo "\nAll QC -> Own Products stock tests passed successfully.\n";
