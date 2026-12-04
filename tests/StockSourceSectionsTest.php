<?php
require_once __DIR__ . '/../app/core/Autoloader.php';

$isSuperAdmin = false;
$selectedCid = 1;
$canEditStock = true;
$csrfToken = 'stock-view-test-token';
$stocks = [
    [
        'stock_source' => 'own',
        'product_code' => 'OWN-S',
        'variant_name' => 'Shirt - Red - S',
        'variant_attributes' => json_encode(['color' => 'red', 'custom_attributes' => ['memory' => '4GB']]),
        'size' => 'S',
        'weight' => 0.2,
        'weight_unit' => 'kg',
        'category_name' => 'Womens',
        'subcategory_name' => 'Feedfin',
        'location' => 'Main Store',
        'qty' => 4,
        'cost_price' => 250,
        'price' => 350,
        'mrp' => 400,
        'concern_id' => 1,
        'variant_id' => 11,
    ],
    [
        'stock_source' => 'own',
        'product_code' => 'OWN-S',
        'variant_name' => 'Shirt - Red - S',
        'variant_attributes' => json_encode(['color' => 'red', 'custom_attributes' => ['memory' => '4GB']]),
        'size' => 'S',
        'weight' => 0.2,
        'weight_unit' => 'kg',
        'category_name' => 'Womens',
        'subcategory_name' => 'Feedfin',
        'location' => 'Shop Floor',
        'qty' => 19,
        'cost_price' => 250,
        'price' => 350,
        'mrp' => 400,
        'concern_id' => 1,
        'variant_id' => 11,
    ],
    [
        'stock_source' => 'purchase',
        'product_code' => 'BUY-M',
        'variant_name' => 'Shirt - Blue - M',
        'variant_attributes' => json_encode(['color' => 'blue']),
        'size' => 'M',
        'weight' => 0.25,
        'weight_unit' => 'kg',
        'category_name' => 'Womens',
        'subcategory_name' => 'Feedfin',
        'location' => 'Main Store',
        'qty' => 2,
        'cost_price' => 260,
        'price' => 360,
        'mrp' => 420,
        'concern_id' => 1,
        'variant_id' => 12,
        'purchase_item_id' => 31,
    ],
    [
        'stock_source' => 'other',
        'product_code' => 'RET-L',
        'variant_name' => 'Shirt - Red - L',
        'variant_attributes' => json_encode(['color' => 'red']),
        'size' => 'L',
        'weight' => 0.3,
        'weight_unit' => 'kg',
        'category_name' => 'Womens',
        'subcategory_name' => 'Feedfin',
        'location' => 'Main Store:DAMAGED',
        'qty' => 1,
        'cost_price' => 0,
        'price' => 350,
        'mrp' => 400,
        'concern_id' => 1,
        'variant_id' => 13,
    ],
];
$totalUnits = 26;
$totalValuation = 6270;
$uniqueVariantCount = 3;
$stockSourceMetrics = [
    'own' => ['units' => 23, 'valuation' => 5750, 'variant_count' => 1],
    'purchase' => ['units' => 2, 'valuation' => 520, 'variant_count' => 1],
    'other' => ['units' => 1, 'valuation' => 0, 'variant_count' => 1],
];
$exportTitle = 'Stock Export';
$exportSubtitle = 'Test';
$exportUrl = '/m/stocks/export';
$prefix = 'stock_test';
$expiryAlertDays = 30;
$stockExpiryByKey = [
    '1:11' => ['days_to_expiry' => 60, 'expiry_date' => '2030-01-01'],
    '1:12' => ['days_to_expiry' => 20, 'expiry_date' => '2030-01-01'],
];

ob_start();
include __DIR__ . '/../app/views/concern/stocks.php';
$html = ob_get_clean();

preg_match('/<tr data-stock-source="own"[^>]*>.*?<\/tr>/s', $html, $ownRowMatch);
$ownRowHtml = $ownRowMatch[0] ?? '';
preg_match('/<tr data-stock-source="purchase"[^>]*>.*?<\/tr>/s', $html, $purchaseRowMatch);
$purchaseRowHtml = $purchaseRowMatch[0] ?? '';
preg_match('/<tr data-stock-source="other"[^>]*>.*?<\/tr>/s', $html, $otherRowMatch);
$otherRowHtml = $otherRowMatch[0] ?? '';
$checks = [
    'Own, purchase, and other stock lines render together without source tabs' =>
        strpos($html, 'data-stock-source-tab') === false
        && strpos($ownRowHtml, 'data-stock-source="own"') !== false
        && strpos($purchaseRowHtml, 'data-stock-source="purchase"') !== false
        && strpos($otherRowHtml, 'data-stock-source="other"') !== false,
    'Source-specific rows are visible in the combined stock list' =>
        preg_match('/<tr data-stock-source="(?:own|purchase|other)"[^>]*class="d-none"/', $html) === 0
        && strpos($otherRowHtml, 'RET-L') !== false,
    'Storage Location column is removed' => strpos($html, '<th>Storage Location</th>') === false,
    'Same variant stock lines show their separate locations' =>
        strpos($html, 'class="d-block text-muted stock-location">Location: Main Store</small>') !== false
        && strpos($html, 'class="d-block text-muted stock-location">Location: Shop Floor</small>') !== false,
    'Quantity and net value use the requested column labels' =>
        strpos($html, '<th>Qty</th>') !== false
        && strpos($html, '<th>Net Value</th>') !== false
        && strpos($html, 'Live On-Hand Qty') === false
        && strpos($html, 'Line Valuation') === false,
    'Finished-goods stock quantity is shown as a whole number in pieces' =>
        strpos($html, '4 pcs') !== false && strpos($html, '4.00 pcs') === false,
    'Mapped label attributes are visible in stock details' =>
        strpos($html, 'Color: red') !== false && strpos($html, 'Memory: 4GB') !== false,
    'Stock display distinguishes selling rate from label MRP' =>
        strpos($html, '₹350.00') !== false && strpos($html, 'MRP ₹400.00') !== false,
    'Expiry countdown appears beyond the alert window with neutral styling' =>
        strpos($ownRowHtml, 'In 60d') !== false
        && strpos($ownRowHtml, 'bg-light text-secondary border') !== false,
    'Expiry countdown inside the configured window uses warning styling' =>
        strpos($purchaseRowHtml, 'In 20d') !== false
        && strpos($purchaseRowHtml, 'bg-warning-subtle text-warning-emphasis border border-warning-subtle') !== false,
    'Stock row net value uses selling price multiplied by quantity' =>
        strpos($html, '₹1,400.00') !== false,
    'Stock display and edit modal separate cost, selling, and MRP values' =>
        strpos($html, 'Cost ₹250.00') !== false
        && strpos($html, 'Selling ₹350.00') !== false
        && strpos($html, 'id="stockEditCostPrice"') !== false
        && strpos($html, 'id="stockEditPrice"') !== false
        && strpos($html, 'id="stockEditMrp"') !== false
        && strpos($html, 'Cost Price &lt; Selling Price &lt; MRP') !== false,
    'Stock valuation uses cost price' =>
        strpos($html, 'Total Cost Valuation') !== false
        && strpos($html, '₹6,270.00') !== false,
    'Inventory analysis cards show unique variants and units by stock source' =>
        strpos($html, 'Unique In-Stock Variants') !== false
        && strpos($html, 'Own Product Units') !== false
        && strpos($html, 'Purchase Product Units') !== false
        && strpos($html, 'Other Source Units') !== false
        && strpos($html, '₹5,750.00') !== false
        && strpos($html, '₹520.00') !== false,
    'SKU column is removed while QR actions remain available' =>
        strpos($html, '<th>SKU Code</th>') === false
        && strpos($purchaseRowHtml, 'data-product-code="BUY-M"') !== false
        && strpos($purchaseRowHtml, 'stock-qr-trigger') !== false,
    'Stock actions include quantity edit and ledger-preserving removal' =>
        strpos($html, 'data-stock-edit') !== false
        && strpos($html, '/m/stocks/update-details') !== false
        && strpos($html, '/m/stocks/delete-line') !== false
        && strpos($html, 'stock ledger history will be preserved') !== false,
    'Stock CRUD row actions use accessible icon-only buttons' =>
        strpos($purchaseRowHtml, 'aria-label="View product details"') !== false
        && strpos($purchaseRowHtml, 'bi-eye" aria-hidden="true"') !== false
        && strpos($purchaseRowHtml, 'aria-label="Edit details for ') !== false
        && strpos($purchaseRowHtml, 'bi-pencil-square" aria-hidden="true"') !== false
        && strpos($purchaseRowHtml, 'aria-label="Remove stock for ') !== false
        && strpos($purchaseRowHtml, 'bi-trash" aria-hidden="true"') !== false
        && strpos($purchaseRowHtml, 'View Details</button>') === false
        && strpos($purchaseRowHtml, 'Edit</button>') === false
        && strpos($purchaseRowHtml, 'Remove</button>') === false,
    'Purchase stock actions omit label preview and provide quantity CRUD' =>
        strpos($purchaseRowHtml, 'View Label') === false
        && strpos($purchaseRowHtml, 'view-label?item_id=31') === false
        && strpos($purchaseRowHtml, 'Label Unavailable') === false
        && strpos($purchaseRowHtml, 'Print Labels') === false
        && strpos($purchaseRowHtml, 'View QR') === false
        && strpos($purchaseRowHtml, 'stock-qr-trigger') !== false
        && strpos($purchaseRowHtml, 'data-stock-edit') !== false
        && strpos($purchaseRowHtml, '/m/stocks/delete-line') !== false
        && strpos($purchaseRowHtml, 'bi-trash" aria-hidden="true"') !== false,
    'Own product stock actions omit Print Labels while other-source actions remain unchanged' =>
        strpos($ownRowHtml, 'Print Labels') === false
        && strpos($otherRowHtml, 'Print Labels') !== false,
];

$controllerSource = file_get_contents(__DIR__ . '/../app/controllers/StockController.php');
$checks['Production and purchase inward ledger entries determine stock source'] =
    strpos($controllerSource, "WHEN 'Production Inward' THEN 'own'") !== false
    && strpos($controllerSource, "WHEN 'Production Stock Adjustment' THEN 'own'") !== false
    && strpos($controllerSource, "WHEN 'Purchase Inward' THEN 'purchase'") !== false
    && strpos($controllerSource, "WHEN 'Purchase Inward Item' THEN 'purchase'") !== false
    && strpos($controllerSource, "WHEN 'Purchase Stock Adjustment' THEN 'purchase'") !== false
    && strpos($controllerSource, "WHERE s.qty > 0") !== false
    && strpos($controllerSource, 'COALESCE(latest_inbound.ref_module, latest_variant_source.ref_module)') !== false
    && strpos($controllerSource, 'latest_variant_source') !== false
    && strpos($controllerSource, 'AND latest_inbound.ref_module IN (') === false
    && strpos($controllerSource, "pbi.id = latest_purchase.ref_id") !== false
    && strpos($controllerSource, "WHERE qty_in > 0 AND ref_module IN ('Purchase Inward', 'Purchase Inward Item')") !== false
    && strpos($controllerSource, "'Purchase Inward Item'") !== false;

$canEditStock = false;
ob_start();
include __DIR__ . '/../app/views/concern/stocks.php';
$readOnlyHtml = ob_get_clean();
$checks['Quantity CRUD controls are hidden without stock edit permission'] =
    strpos($readOnlyHtml, 'aria-label="Edit details for') === false
    && strpos($readOnlyHtml, 'delete-line') === false;
$checks['Purchase label preview action is removed in read-only mode'] =
    strpos($readOnlyHtml, 'View Label') === false;

$pageTitle = 'Finished Goods Label';
$viewOnly = true;
$labelType = 'purchase_fg';
$labelData = [
    'concern_name' => 'Example Concern',
    'ref_no' => 'BILL-1',
    'header_title' => 'Shirt - Blue - M',
    'label_1_name' => 'Product',
    'label_1_val' => 'Shirt',
    'label_2_name' => 'Color',
    'label_2_val' => 'Blue',
    'variant_size' => 'M',
    'variant_attributes' => ['Fabric' => 'Cotton'],
    'design' => 'STANDARD',
    'price' => 420,
    'tag_code' => 'VAR-M-1',
    'qr_payload' => 'VAR-M-1',
    'section_title' => 'PURCHASE FINISHED GOODS',
    'section_badge' => 'READY-MADE GARMENT',
];
$multiLabels = [[
    'concern_name' => 'Example Concern',
    'ref_no' => 'BILL-1',
    'header_title' => 'Shirt - Blue - M',
    'label_1_name' => 'Product',
    'label_1_val' => 'Shirt',
    'label_2_name' => 'Color',
    'label_2_val' => 'Blue',
    'variant_size' => 'M',
    'variant_attributes' => ['Fabric' => 'Cotton'],
    'design' => 'STANDARD',
    'price' => 420,
    'tag_code' => 'VAR-M-1',
    'qr_payload' => 'VAR-M-1',
]];
$qty = 1;
$jobId = 0;
$variantCount = 1;
$batchNo = 'BILL-1';
$qrCodeText = 'VAR-M-1';
ob_start();
include __DIR__ . '/../app/views/concern/label_print_sheet.php';
$labelPreviewHtml = ob_get_clean();
$checks['View-only label preview keeps one exact sticker without print-job controls'] =
    substr_count($labelPreviewHtml, 'class="label-sticker"') === 1
    && strpos($labelPreviewHtml, 'VAR-M-1') !== false
    && strpos($labelPreviewHtml, 'Cotton') !== false
    && strpos($labelPreviewHtml, 'Print Labels Now') === false
    && strpos($labelPreviewHtml, 'Job #') === false;

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . "\n";
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
