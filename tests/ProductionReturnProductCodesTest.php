<?php

$controller = file_get_contents(__DIR__ . '/../app/controllers/ProductionReturnController.php');
$registryView = file_get_contents(__DIR__ . '/../app/views/production/returns/index.php');
$detailView = file_get_contents(__DIR__ . '/../app/views/production/returns/view.php');
$shopHistoryView = file_get_contents(__DIR__ . '/../app/views/concern/return_exchange.php');
$indexStart = strpos($controller, 'public function index(): void');
$exportStart = strpos($controller, 'public function export(): void');
$indexMethod = substr($controller, $indexStart, $exportStart - $indexStart);
$exportMethod = substr($controller, $exportStart);

$checks = [
    'RMA registry lists product names without product codes' =>
        strpos($indexMethod, 'AS product_names') !== false
        && strpos($indexMethod, 'product_code') === false
        && strpos($registryView, '$r[\'product_names\']') !== false
        && strpos($registryView, '$r[\'product_codes\']') === false,
    'RMA exports retain product codes' =>
        strpos($exportMethod, 'AS product_codes') !== false
        && strpos($exportMethod, 'Products / Codes') !== false,
    'Return and exchange item details retain product codes' =>
        substr_count($detailView, 'Product Code: <?= htmlspecialchars($item[\'product_code\']) ?>') === 2,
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
