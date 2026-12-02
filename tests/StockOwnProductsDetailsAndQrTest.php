<?php
require_once __DIR__ . '/../app/core/Autoloader.php';

$checks = [];

// 1. Controller Code Inspection
$controllerSource = file_get_contents(__DIR__ . '/../app/controllers/StockController.php');

$checks['StockController exposes saved label prices and preserves them on bulk price edits'] =
    strpos($controllerSource, 'COALESCE(v.label_price_snapshot, v.price) AS label_price_snapshot') !== false
    && strpos($controllerSource, 'COALESCE(v.label_mrp_snapshot, v.mrp) AS label_mrp_snapshot') !== false
    && strpos($controllerSource, 'VariantLabelPriceSnapshotService::preservePrintedVariantPrices($concernId, (int)$variantId)') !== false;

$checks['StockController resolves MRP from the matching finished-goods purchase item'] =
    strpos($controllerSource, 'pbi_selected.mrp AS purchase_item_mrp') !== false
    && strpos($controllerSource, 'NULLIF(pbi_selected.mrp, 0)') !== false
    && strpos($controllerSource, 'LEFT JOIN purchase_bill_items pbi_selected') !== false;

$checks['StockController resolves production MRP from the matching stitching item'] =
    strpos($controllerSource, 'si_mrp.base_price') !== false
    && strpos($controllerSource, "\$stitchingRecord['item_base_price']") !== false;

$checks['StockController generates QR payload in details()'] =
    strpos($controllerSource, "generateFinishedGoodsCode") !== false
    && strpos($controllerSource, "'qr'                 => \$qrData") !== false;

$checks['StockController includes production_journey in details()'] =
    strpos($controllerSource, "'production_journey' => \$productionJourney") !== false
    && strpos($controllerSource, "qc_inspections") !== false
    && strpos($controllerSource, "stitching_logs") !== false
    && strpos($controllerSource, "cutting_logs") !== false;

$detailsStart = strpos($controllerSource, 'public function details(): void');
$detailsEnd = strpos($controllerSource, 'public function updateDetails(): void', $detailsStart === false ? 0 : $detailsStart);
$detailsSource = ($detailsStart !== false && $detailsEnd !== false)
    ? substr($controllerSource, $detailsStart, $detailsEnd - $detailsStart)
    : '';
$checks['Stock details use schema-valid cutting columns and production-program fields'] =
    strpos($detailsSource, 'ci.cut_pieces AS item_cut_qty') !== false
    && strpos($detailsSource, 'ci.cut_qty AS item_cut_qty') === false
    && strpos($detailsSource, '$programRecord[\'planned_qty\']') !== false
    && strpos($detailsSource, '$programRecord[\'target_date\']') !== false;

$checks['Stock details return matching purchase and production history with HSN/pricing fallbacks'] =
    strpos($detailsSource, "'purchase_invoices' => \$purchaseInvoiceHistory") !== false
    && strpos($detailsSource, "'production_records' => \$productionHistory") !== false
    && strpos($detailsSource, "pbi.hsn_code, pbi.gst_rate, pbi.selling_price, pbi.mrp") !== false;

$totalStockQueryPosition = strpos($controllerSource, '$totalStock = DB::fetch(');
$totalStockQuery = $totalStockQueryPosition === false
    ? ''
    : substr($controllerSource, $totalStockQueryPosition, 500);
$checks['StockController total stock excludes non-available locations'] =
    strpos($totalStockQuery, "location NOT LIKE '%:DAMAGED%'") !== false
    && strpos($totalStockQuery, "location NOT LIKE '%:QUARANTINE%'") !== false
    && strpos($totalStockQuery, "location NOT LIKE '%:RESERVED%'") !== false
    && strpos($totalStockQuery, "location NOT LIKE '%:IN_TRANSIT%'") !== false;

$checks['StockController resolves color via cascade fallback'] =
    strpos($controllerSource, "FROM qc_inspection_items WHERE variant_id = ?") !== false
    && strpos($controllerSource, "FROM stitching_items WHERE variant_id = ?") !== false
    && strpos($controllerSource, "FROM cutting_items WHERE") !== false
    && strpos($controllerSource, "preg_match('/\(([^)]+)\)/', \$variant['name'], \$m)") !== false;

$checks['StockController resolves HSN via cascade fallback'] =
    strpos($controllerSource, "catalog_hsn") !== false
    && strpos($controllerSource, "SELECT hsn_code FROM categories") !== false;

$checks['StockController resolves unit weight from the matching finished-goods purchase item'] =
    strpos($controllerSource, "section_type = 'finished_goods' AND net_weight > 0") !== false
    && strpos($controllerSource, "LOWER(TRIM(COALESCE(specification, ''))) = LOWER(TRIM(?))") !== false
    && strpos($controllerSource, "pbi.specification, ''))) = LOWER(TRIM(COALESCE(v.size, ''))") !== false;

// 2. View Template Inspection
$viewSource = file_get_contents(__DIR__ . '/../app/views/concern/stocks.php');

$checks['Stock rows and edit modal use the resolved MRP'] =
    strpos($viewSource, 'data-mrp="<?= (float)($s[\'resolved_mrp\'] ?? $s[\'mrp\']) ?>"') !== false
    && strpos($viewSource, '($s[\'resolved_mrp\'] ?? $s[\'mrp\'])') !== false;

$checks['Stock edit modal hydrates effective MRP from live details'] =
    strpos($viewSource, 'if (data.variant) applyStockEditVariant(data.variant);') !== false
    && strpos($viewSource, 'stockEditMrp.value = mrp.toFixed(2);') !== false;

$checks['Stock table supports subcategory, sub-subcategory, and attribute filters'] =
    strpos($viewSource, 'id="stockSubcategoryFilter"') !== false
    && strpos($viewSource, 'id="stockSubSubcategoryFilter"') !== false
    && strpos($viewSource, 'id="stockAttributeFilter"') !== false
    && strpos($viewSource, 'list="stockConcernOptions"') !== false
    && strpos($viewSource, 'list="stockCategoryOptions"') !== false
    && strpos($viewSource, 'list="stockSubcategoryOptions"') !== false
    && strpos($viewSource, 'list="stockSubSubcategoryOptions"') !== false
    && strpos($viewSource, 'list="stockAttributeOptions"') !== false
    && strpos($viewSource, 'list="stockStatusOptions"') !== false
    && strpos($viewSource, 'id="stockAttributeOptions"') !== false
    && strpos($viewSource, 'matchesStockAttribute(row.dataset.attributes || \'\', attributeVal)') !== false
    && strpos($viewSource, 'key.trim().startsWith(query) || value.startsWith(query)') !== false
    && strpos($viewSource, 'return value.startsWith(query);') !== false
    && strpos($viewSource, 'attributes.includes(selectedOption.value)') !== false
    && strpos($viewSource, 'matchesStockFilter((row.dataset.category || \'\').toLowerCase(), categoryVal)') !== false
    && strpos($viewSource, 'data-subcategory="<?= htmlspecialchars(strtolower($subcategoryFilterLabel)') !== false
    && strpos($viewSource, 'data-sub-subcategory="<?= htmlspecialchars(strtolower($subSubcategoryFilterLabel)') !== false
    && strpos($viewSource, 'data-attributes="<?= htmlspecialchars(implode(\'||\', $stockFilterAttributes)') !== false
    && strpos($viewSource, 'matchesAttribute') !== false;

$checks['View renders Product QR Code Card in details modal'] =
    strpos($viewSource, 'id="productQrCard"') !== false
    && strpos($viewSource, 'id="detailProductQrBox"') !== false
    && strpos($viewSource, 'id="detailQrTagCode"') !== false
    && strpos($viewSource, 'id="detailQrSkuCode"') !== false
    && strpos($viewSource, 'id="detailQrStyleCode"') === false
    && strpos($viewSource, 'id="detailQrWholeCode"') === false;

$checks['View keeps QR previews without print or copy actions'] =
    strpos($viewSource, 'id="detailBtnPrintLabel"') === false
    && strpos($viewSource, 'id="detailBtnCopyQr"') === false
    && strpos($viewSource, 'id="quickQrPrintBtn"') === false
    && strpos($viewSource, 'id="quickQrCopyBtn"') === false
    && strpos($viewSource, "getElementById('detailBtnPrintLabel')") === false
    && strpos($viewSource, "getElementById('detailBtnCopyQr')") === false
    && strpos($viewSource, "getElementById('quickQrPrintBtn')") === false
    && strpos($viewSource, "getElementById('quickQrCopyBtn')") === false
    && strpos($viewSource, 'title="Print QR Stickers"') === false
    && strpos($viewSource, 'id="detailBtnDownloadQr"') === false;

$checks['View and edit modals render linked purchase and production history'] =
    strpos($viewSource, 'id="detailSourceHistory"') !== false
    && strpos($viewSource, 'id="stockEditSourceHistory"') !== false
    && strpos($viewSource, 'source_history') !== false
    && strpos($viewSource, 'purchase_invoices') !== false
    && strpos($viewSource, 'production_records') !== false
    && strpos($viewSource, 'id="detailSupplierInvoiceNo"') === false
    && strpos($viewSource, 'data.purchase_bill') === false;

$checks['View renders source history tables for invoice and production records'] =
    strpos($viewSource, 'Purchase Invoices') !== false
    && strpos($viewSource, 'Production Records') !== false
    && strpos($viewSource, 'function renderStockSourceHistory') !== false;

$checks['View does not report a false history error when valuation markup is absent'] =
    strpos($viewSource, "const detailValuationEl = document.getElementById('detailValuation');") !== false
    && strpos($viewSource, 'if (detailValuationEl) {') !== false;

$checks['View includes Quick QR modal and triggers'] =
    strpos($viewSource, 'id="quickStockQrModal"') !== false
    && strpos($viewSource, 'id="quickQrBox"') !== false
    && strpos($viewSource, 'class="btn btn-sm btn-outline-dark stock-qr-trigger"') !== false;

$checks['Stock QR preview matches finished-goods label prices and layout'] =
    strpos($viewSource, 'data-price="<?= number_format($stockLabelPrice, 2) ?>"') !== false
    && strpos($viewSource, '$stockLabelPrice = (float)($s[\'label_price_snapshot\'] ?? 0)') !== false
    && strpos($viewSource, 'if ($stockLabelPrice <= 0)') !== false
    && strpos($viewSource, 'data-mrp="<?= number_format((float)($s[\'resolved_mrp\'] ?? $s[\'mrp\']), 2) ?>"') !== false
    && strpos($viewSource, 'id="quickQrBrand"') !== false
    && strpos($viewSource, 'id="quickQrProduct"') !== false
    && strpos($viewSource, 'id="quickQrAttributes"') !== false
    && strpos($viewSource, '.stock-quick-label-mrp.is-discounted') !== false
    && strpos($viewSource, 'Discount Price: ₹${formatPrice(rawPrice)}') !== false;

// 3. Render HTML Mock Test
$isSuperAdmin = false;
$selectedCid = 1;
$canEditStock = true;
$csrfToken = 'test-token-qr';
$stocks = [
    [
        'stock_source' => 'own',
        'product_code' => 'COT-B-MI-Free Size',
        'variant_name' => 'cotton (brown) - Free Size',
        'variant_attributes' => json_encode(['color' => 'brown', 'hsn' => '6109']),
        'size' => 'Free Size',
        'weight' => 0.4,
        'weight_unit' => 'pcs',
        'category_name' => 'General Raw Materials',
        'subcategory_name' => 'Cotton Fabric',
        'sub_subcategory_name' => 'Brown Cotton',
        'style_code' => 'COT-001',
        'whole_code' => 'COT-BRN-FS',
        'hierarchy_path' => 'General Raw Materials > Cotton Fabric > Brown Cotton',
        'location' => 'Main Store',
        'qty' => 70,
        'cost_price' => 150.00,
        'price' => 250.00,
        'mrp' => 0.00,
        'label_price_snapshot' => 200.00,
        'label_mrp_snapshot' => 400.00,
        'purchase_item_mrp' => 650.00,
        'resolved_mrp' => 650.00,
        'resolved_gst_rate' => 18.00,
        'resolved_weight' => 0.4,
        'resolved_weight_unit' => 'kg',
        'concern_id' => 1,
        'variant_id' => 201,
    ]
];
$totalUnits = 70;
$totalValuation = 10500;
$uniqueVariantCount = 1;
$stockSourceMetrics = [
    'own' => ['units' => 70, 'valuation' => 10500, 'variant_count' => 1],
    'purchase' => ['units' => 0, 'valuation' => 0, 'variant_count' => 0],
    'other' => ['units' => 0, 'valuation' => 0, 'variant_count' => 0],
];
$exportTitle = 'Stock Export';
$exportSubtitle = 'Test';
$exportUrl = '/m/stocks/export';
$prefix = 'stock_test';

ob_start();
include __DIR__ . '/../app/views/concern/stocks.php';
$html = ob_get_clean();

$checks['Rendered row has data-qr-payload and data-style-code'] =
    strpos($html, 'data-qr-payload="COT-BRN-FS"') !== false
    && strpos($html, 'data-style-code="COT-001"') !== false
    && strpos($html, 'data-color="brown"') !== false
    && strpos($html, 'data-hsn="6109"') !== false
    && strpos($html, 'data-gst-rate="18"') !== false
    && strpos($html, 'data-weight="0.400 kg"') !== false;

$checks['Rendered table contains interactive QR button in row'] =
    preg_match('/<button[^>]*class="[^"]*stock-qr-trigger[^"]*"[^>]*data-product-code="COT-B-MI-Free Size"/', $html) === 1;

$checks['Stock QR preview uses saved selling price and resolved MRP'] =
    preg_match('/<button[^>]*class="[^"]*stock-qr-trigger[^"]*"[^>]*data-price="200\.00"[^>]*data-mrp="650\.00"/', $html) === 1;

$checks['Rendered modal contains Product QR Code section'] =
    strpos($html, 'Product QR Code & Identification') !== false;

$checks['Stock view and edit modal display MRP from the matched purchase item'] =
    strpos($html, '(MRP ₹650)') !== false
    && preg_match('/<button[^>]*data-stock-edit[^>]*data-mrp="650"/', $html) === 1;

$checks['Rendered details and edit modals contain source-history sections'] =
    strpos($html, 'Purchase Invoice &amp; Production History') !== false
    && strpos($html, 'id="detailSourceHistory"') !== false
    && strpos($html, 'id="stockEditSourceHistory"') !== false;

echo "======================================================\n";
echo "  TEST SUITE: Stock Own Products View Details & QR    \n";
echo "======================================================\n\n";

$allPassed = true;
foreach ($checks as $name => $passed) {
    if ($passed) {
        echo "  [PASS] {$name}\n";
    } else {
        echo "  [FAIL] {$name}\n";
        $allPassed = false;
    }
}

echo "\n======================================================\n";
if ($allPassed) {
    echo "  RESULT: ALL " . count($checks) . " CHECKS PASSED!\n";
    echo "======================================================\n";
} else {
    echo "  RESULT: SOME CHECKS FAILED\n";
    echo "======================================================\n";
    exit(1);
}
