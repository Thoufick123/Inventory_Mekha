<?php

require_once __DIR__ . '/../app/core/Autoloader.php';

use App\Services\StockLowStockAlertService;

$validThreshold = StockLowStockAlertService::normalizeThreshold('12') === 12;
$invalidThresholdRejected = [];
foreach (['0', '-1', '1.5', '1000001', ''] as $value) {
    try {
        StockLowStockAlertService::normalizeThreshold($value);
        $invalidThresholdRejected[] = false;
    } catch (InvalidArgumentException $exception) {
        $invalidThresholdRejected[] = true;
    }
}

$stockView = file_get_contents(__DIR__ . '/../app/views/concern/stocks.php');
$catalogView = file_get_contents(__DIR__ . '/../app/views/concern/catalog_mapping.php');
$stockController = file_get_contents(__DIR__ . '/../app/controllers/StockController.php');
$dashboardController = file_get_contents(__DIR__ . '/../app/controllers/ConcernDashboardController.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');
$alertService = file_get_contents(__DIR__ . '/../app/services/StockLowStockAlertService.php');

$checks = [
    'Threshold accepts valid positive whole quantities and rejects invalid values' =>
        $validThreshold && !in_array(false, $invalidThresholdRejected, true),
    'Catalog Management exposes a per-concern low-stock threshold setting' =>
        strpos($catalogView, 'update-low-stock-alert-threshold') !== false
        && strpos($catalogView, 'name="low_stock_threshold"') !== false
        && strpos($catalogView, 'name="concern_id"') !== false
        && strpos($routes, 'updateLowStockAlertThreshold') !== false
        && strpos($alertService, 'low_stock_threshold_') !== false,
    'Stocks rows and low-stock filtering use each concern threshold' =>
        strpos($stockController, 'StockLowStockAlertService::getThresholds(array_column($stocks, \'concern_id\'))') !== false
        && strpos($stockView, 'data-low-stock-threshold=') !== false
        && strpos($stockView, '$s[\'qty\'] <= $rowLowStockThreshold') !== false
        && strpos($stockView, 'rowQty <= rowLowStockThreshold') !== false
        && strpos($stockView, 'rowQty <= 5') === false,
    'Stocks page provides a low-stock drawer using configured concern thresholds' =>
        strpos($stockController, '$stock[\'qty\'] <= $threshold') !== false
        && strpos($stockController, '\'lowStockAlertProducts\' => $lowStockAlertProducts') !== false
        && strpos($stockView, 'data-bs-target="#stockLowStockAlertOffcanvas"') !== false
        && strpos($stockView, 'id="stockLowStockAlertOffcanvas"') !== false
        && strpos($stockView, 'foreach ($lowStockAlertProducts as $lowStockProduct)') !== false
        && strpos($stockView, '$lowStockProduct[\'low_stock_threshold\']') !== false,
    'Expiry and low-stock drawers export their own alert lists' =>
        strpos($routes, "'/m/stocks/export-alerts'") !== false
        && strpos($stockController, 'public function exportAlerts(): void') !== false
        && strpos($stockView, 'openExportPreview(\'excel\'') !== false
        && strpos($stockView, 'alert=expiry&format=excel') !== false
        && strpos($stockView, 'alert=low_stock&format=excel') !== false
        && strpos($stockView, '<th>Variant ID</th>') !== false
        && strpos($stockController, "'Variant ID', 'Alert Type'") !== false
        && strpos($stockController, 'StockExpiryAlertService::getExpiringProducts($cid, $alertDays)') !== false
        && strpos($stockController, 'StockLowStockAlertService::getThresholds(array_column($stockRows, \'concern_id\'))') !== false,
    'Dashboard low-stock alerts use concern-specific thresholds' =>
        strpos($dashboardController, 'StockLowStockAlertService::getThresholds') !== false
        && strpos($dashboardController, 's.qty <= ?') !== false
        && strpos($dashboardController, 's.qty < 50') === false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
