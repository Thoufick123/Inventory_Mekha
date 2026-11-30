<?php
require_once __DIR__ . '/../app/core/Autoloader.php';

use App\Services\QrService;

function renderFinishedGoodsLabel(array $labelData, string $labelType, array $multiLabels, int $qty, string $qrCodeText): string {
    $pageTitle = 'Finished Goods Product Code Test';
    $viewOnly = true;
    $jobId = 1;
    $variantCount = count($multiLabels);
    $batchNo = 'TEST-BATCH';
    ob_start();
    include __DIR__ . '/../app/views/concern/label_print_sheet.php';
    return ob_get_clean();
}

$checks = [
    'Numeric QR value parses as a stored variant ID' => QrService::parseVariantId('27') === 27,
    'Zero is rejected as a variant ID' => QrService::parseVariantId('0') === null,
    'Legacy descriptive tag is not parsed as a variant ID' => QrService::parseVariantId('SHI-R-0L') === null,
    'Hierarchy code uses compact keys and a two-digit variant ID' =>
        QrService::formatFinishedGoodsCode(1, 'AP', 'SH', 'RL') === 'GRMAPSHRL01',
    'Composite label code parses its variant ID' =>
        (QrService::parseFinishedGoodsCode('GRMAPSHRL01')['variant_id'] ?? null) === 1,
    'Screenshot product code parses variant ID 8' =>
        (QrService::parseFinishedGoodsCode('GRMWOFENS08')['variant_id'] ?? null) === 8,
    'Variant IDs longer than two digits are not truncated' =>
        QrService::formatFinishedGoodsCode(123, 'AP', 'SH', 'RL') === 'GRMAPSHRL123',
    'Finished-goods codes remain unique for different variant IDs' =>
        QrService::formatFinishedGoodsCode(1, 'AP', 'SH', 'RL') !== QrService::formatFinishedGoodsCode(2, 'AP', 'SH', 'RL')
        && (QrService::parseFinishedGoodsCode(QrService::formatFinishedGoodsCode(1, 'AP', 'SH', 'RL'))['variant_id'] ?? null) === 1
        && (QrService::parseFinishedGoodsCode(QrService::formatFinishedGoodsCode(2, 'AP', 'SH', 'RL'))['variant_id'] ?? null) === 2,
];

$singleLabel = [
    'concern_name' => 'GRM Garments',
    'ref_no' => 'PO-TEST',
    'header_title' => 'Shirt - Red - L',
    'label_1_name' => 'Product',
    'label_1_val' => 'Shirt - Red - L',
    'label_2_name' => 'Color',
    'label_2_val' => 'Red',
    'label_3_name' => 'Design',
    'label_3_val' => 'L',
    'design' => 'L',
    'variant_size' => 'L',
    'price' => 400,
    'price_mrp' => 400,
    'brand_name' => 'MEKHA',
    'variant_id' => 2147483647,
    'main_category_code' => 'AP',
    'sub_category_code' => 'SH',
    'sub_sub_category_code' => 'RL',
    'tag_code' => 'GRMAPSHRL2147483647',
    'qr_payload' => 'GRMAPSHRL2147483647',
    'stock_tab' => 'finished_goods',
    'section_title' => 'PURCHASE FINISHED GOODS',
    'section_badge' => 'READY-MADE GARMENT',
    'item_title' => 'Shirt - Red - L',
];
$singleHtml = renderFinishedGoodsLabel($singleLabel, 'purchase_fg', [], 1, 'SHI-R-0L');
$checks['Finished-goods label displays and encodes the formatted product code'] =
    strpos($singleHtml, 'Product Code:') !== false
    && strpos($singleHtml, 'Product:</span>') !== false
    && strpos($singleHtml, '>Shirt - Red - L</span>') !== false
    && strpos($singleHtml, 'Size:</span>') !== false
    && strpos($singleHtml, 'Design:</span>') === false
    && strpos($singleHtml, '>GRMAPSHRL2147483647</span>') !== false
    && strpos($singleHtml, 'data-code="GRMAPSHRL2147483647"') !== false
    && strpos($singleHtml, 'data-code="SHI-R-0L"') === false;

$secondLabel = $singleLabel;
$secondLabel['variant_id'] = 2147483646;
$secondLabel['tag_code'] = 'GRMAPSHRL2147483646';
$secondLabel['qr_payload'] = 'GRMAPSHRL2147483646';
$multiHtml = renderFinishedGoodsLabel(
    $singleLabel,
    'production',
    [$singleLabel, $secondLabel],
    2,
    'OLD-TAG'
);
$checks["Multi-variant labels encode each variant's own ID"] =
    strpos($multiHtml, 'data-code="GRMAPSHRL2147483647"') !== false
    && strpos($multiHtml, 'data-code="GRMAPSHRL2147483646"') !== false
    && strpos($multiHtml, '>GRMAPSHRL2147483647</span>') !== false
    && strpos($multiHtml, '>GRMAPSHRL2147483646</span>') !== false
    && strpos($multiHtml, 'data-code="OLD-TAG"') === false;
$singleProductionHtml = renderFinishedGoodsLabel(
    $singleLabel,
    'production',
    [],
    1,
    'GRMAPSHRL2147483647'
);
$checks['Single and batch production labels both display the product brand'] =
    strpos($singleProductionHtml, '>MEKHA</span>') !== false
    && strpos($multiHtml, '>MEKHA</span>') !== false;

$productAddingLabel = [
    'concern_name' => 'GRM Maternity Store',
    'ref_no' => 'CON-PO-0102',
    'header_title' => 'Non Feeding Nighties - Pink - M',
    'label_1_name' => 'Product',
    'label_1_val' => 'Non Feeding Nighties - Pink - M',
    'label_2_name' => 'Color',
    'label_2_val' => 'Pink',
    'design' => 'Do not print',
    'variant_size' => 'M',
    'variant_attributes' => ['Size' => 'M', 'Material' => 'Cotton'],
    'price' => 299,
    'price_mrp' => 500,
    'variant_id' => 1,
    'tag_code' => 'GRMAPSHRL01',
    'qr_payload' => 'GRMAPSHRL01',
    'stock_tab' => 'finished_goods',
    'section_title' => 'PURCHASE FINISHED GOODS',
    'section_badge' => 'READY-MADE GARMENT',
];
$productAddingSecondVariant = $productAddingLabel;
$productAddingSecondVariant['variant_id'] = 2;
$productAddingSecondVariant['tag_code'] = 'GRMAPSHRL02';
$productAddingSecondVariant['qr_payload'] = 'GRMAPSHRL02';
$productAddingHtml = renderFinishedGoodsLabel(
    $productAddingLabel,
    'product_adding',
    [$productAddingLabel, $productAddingSecondVariant],
    2,
    'GRMAPSHRL01'
);
$productAddingNumericIdLabel = $productAddingLabel;
$productAddingNumericIdLabel['variant_id'] = 47;
$productAddingNumericIdLabel['product_code'] = '47';
$productAddingNumericIdLabel['tag_code'] = 'GRMV047';
$productAddingNumericIdLabel['qr_payload'] = 'GRMV047';
$productAddingNumericIdHtml = renderFinishedGoodsLabel(
    $productAddingNumericIdLabel,
    'product_adding',
    [$productAddingNumericIdLabel],
    1,
    'GRMV047'
);
$checks['Product Adding finished-goods labels show the reference fields without extra design attributes'] =
    strpos($productAddingHtml, 'finished-goods-label') !== false
    && strpos($productAddingHtml, 'CON-PO-0102') !== false
    && strpos($productAddingHtml, 'Product:</span>') !== false
    && strpos($productAddingHtml, '>Non Feeding Nighties - Pink - M</span>') !== false
    && strpos($productAddingHtml, 'Color:</span>') !== false
    && strpos($productAddingHtml, 'Size:</span>') !== false
    && strpos($productAddingHtml, '>M</span>') !== false
    && strpos($productAddingHtml, 'class="pa-label-mrp">MRP: ₹500</div>') !== false
    && strpos($productAddingHtml, 'class="pa-label-disc">Disc: ₹299</div>') !== false
    && strpos($productAddingHtml, '₹299.00') !== false
    && strpos($productAddingHtml, 'Product Code:</span>') !== false
    && strpos($productAddingHtml, '>GRMAPSHRL01</span>') !== false
    && strpos($productAddingHtml, '>GRMAPSHRL02</span>') !== false
    && strpos($productAddingHtml, 'data-code="GRMAPSHRL01"') !== false
    && strpos($productAddingHtml, 'data-code="GRMAPSHRL02"') !== false
    && strpos($productAddingHtml, 'Design:</span>') === false
    && strpos($productAddingHtml, 'Material:</span>') === false;
$checks['Product Adding finished-goods labels show the formatted GRMV variant code instead of the numeric product code'] =
    strpos($productAddingNumericIdHtml, '<div class="pa-label-code-text">GRMV047</div>') !== false
    && strpos($productAddingNumericIdHtml, '<div class="pa-label-code-text">47</div>') === false
    && strpos($productAddingNumericIdHtml, 'data-code="GRMV047"') !== false;

$rollProductAddingLabel = $productAddingLabel;
$rollProductAddingLabel['stock_tab'] = 'rolls';
$rollProductAddingHtml = renderFinishedGoodsLabel($rollProductAddingLabel, 'product_adding', [], 1, 'ROLL-01');
$checks['Product Adding rolls do not use finished-goods discount styling'] =
    strpos($rollProductAddingHtml, 'class="pa-label-mrp"') === false
    && strpos($rollProductAddingHtml, 'class="pa-label-disc">MRP: ₹299</div>') !== false;

$stockPreviewHtml = renderFinishedGoodsLabel(
    $productAddingLabel,
    'purchase_fg',
    [$productAddingLabel],
    1,
    'GRMAPSHRL01'
);
$checks['In-stock finished-goods previews use the same label as Product Adding'] =
    strpos($stockPreviewHtml, 'finished-goods-label') !== false
    && strpos($stockPreviewHtml, 'Product:</span>') !== false
    && strpos($stockPreviewHtml, '>Non Feeding Nighties - Pink - M</span>') !== false
    && strpos($stockPreviewHtml, 'Color:</span>') !== false
    && strpos($stockPreviewHtml, 'Size:</span>') !== false
    && strpos($stockPreviewHtml, 'Product Code:</span>') !== false
    && strpos($stockPreviewHtml, 'Design:</span>') === false;

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . "\n";
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
