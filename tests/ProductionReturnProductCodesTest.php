<?php

$controller = file_get_contents(__DIR__ . '/../app/controllers/ProductionReturnController.php');
$registryView = file_get_contents(__DIR__ . '/../app/views/production/returns/index.php');
$detailView = file_get_contents(__DIR__ . '/../app/views/production/returns/view.php');
$printView = file_get_contents(__DIR__ . '/../app/views/production/returns/print.php');
$shopHistoryView = file_get_contents(__DIR__ . '/../app/views/concern/return_exchange.php');
$indexStart = strpos($controller, 'public function index(): void');
$exportStart = strpos($controller, 'public function export(): void');
$indexMethod = substr($controller, $indexStart, $exportStart - $indexStart);
$exportMethod = substr($controller, $exportStart);
$printStart = strpos($controller, 'public function print(int $id): void');
$cancelStart = strpos($controller, 'public function cancel(): void');
$printMethod = substr($controller, $printStart, $cancelStart - $printStart);

$checks = [
    'RMA registry lists product names without product codes' =>
        strpos($indexMethod, 'AS product_names') !== false
        && strpos($indexMethod, 'product_code') === false
        && strpos($registryView, '$r[\'product_names\']') !== false
        && strpos($registryView, '$r[\'product_codes\']') === false,
    'RMA exports retain product codes' =>
        strpos($exportMethod, 'AS product_codes') !== false
        && strpos($exportMethod, 'Products / Codes') !== false,
    'RMA detail supports selected A4 invoice and POS print formats' =>
        strpos($detailView, '?format=a4') !== false
        && strpos($detailView, '?format=pos') !== false
        && strpos($printMethod, "['a4', 'pos']") !== false
        && strpos($printView, '<main class="invoice">') !== false
        && strpos($printView, '<main class="pos">') !== false,
    'Return and exchange item details retain product codes' =>
        substr_count($detailView, 'Product Code: <?= htmlspecialchars($item[\'product_code\']) ?>') === 1
        && strpos($detailView, 'RETURNED PRODUCT') !== false
        && strpos($detailView, 'NEW PRODUCT / REPLACEMENT') !== false
        && strpos($printView, 'RETURNED PRODUCT') !== false
        && strpos($printView, 'NEW PRODUCT / REPLACEMENT') !== false,
    'Shop return history shows SKU codes for both returned and exchanged products' =>
        strpos($shopHistoryView, '$r[\'returned_product_code\']') !== false
        && strpos($shopHistoryView, '$r[\'exchange_product_code\']') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
