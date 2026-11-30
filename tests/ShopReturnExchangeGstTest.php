<?php

require_once __DIR__ . '/../app/core/Autoloader.php';

use App\Services\ShopReturnTax;

$salesController = file_get_contents(__DIR__ . '/../app/controllers/SalesController.php');
$returnController = file_get_contents(__DIR__ . '/../app/controllers/ProductionReturnController.php');
$returnView = file_get_contents(__DIR__ . '/../app/views/concern/return_exchange.php');

$exclusive = ShopReturnTax::calculateLine(500.00, 1, 18.00, 'both', 'exclude');
$inclusive = ShopReturnTax::calculateLine(500.00, 1, 18.00, 'both', 'include');
$exempt = ShopReturnTax::calculateLine(500.00, 1, 18.00, 'exempt', 'exclude');
$invoiceSettings = ShopReturnTax::settingsFromInvoiceNotes('GST Type: igst. GST Price Mode: include.');

$checks = [
    'GST-exclusive replacement adds GST to the exchange amount' =>
        $exclusive['tax_amount'] === 90.00
        && $exclusive['total_amount'] === 590.00,
    'GST-inclusive replacement extracts GST without increasing its price' =>
        $inclusive['tax_amount'] === 76.27
        && $inclusive['total_amount'] === 500.00,
    'Exempt invoices do not charge replacement GST' =>
        $exempt['tax_amount'] === 0.00
        && $exempt['total_amount'] === 500.00,
    'Replacement pricing reuses the invoice GST type and price mode' =>
        $invoiceSettings === ['gst_type' => 'igst', 'price_mode' => 'include'],
    'Replacement scan resolves the product GST rate and the form displays it' =>
        str_contains($salesController, 'ShopReturnTax::resolveGstRate($variant, $invoiceConcernId)')
        && str_contains($returnView, 'shop-replacement-gst-rate')
        && str_contains($returnView, 'Replacement Product Amount (incl. GST)'),
    'Exchange processing recalculates and persists replacement tax server-side' =>
        substr_count($returnController, 'ShopReturnTax::calculateLine(') >= 2
        && substr_count($returnController, 'unit_price, tax_amount, total_amount') >= 2,
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
