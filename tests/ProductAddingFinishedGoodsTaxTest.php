<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';

$view = file_get_contents(__DIR__ . '/../app/views/concern/purchase_billing_create.php');
$controllerSource = file_get_contents(__DIR__ . '/../app/controllers/PurchaseController.php');

$purchaseController = (new ReflectionClass(\App\Controllers\PurchaseController::class))
    ->newInstanceWithoutConstructor();
$calculateLineTax = new ReflectionMethod(\App\Controllers\PurchaseController::class, 'calculateLineTax');
$calculateLineTax->setAccessible(true);
$lineTax = $calculateLineTax->invoke(
    $purchaseController,
    500.0,
    900.0,
    'Exclude GST',
    'Both (CGST and SGST)',
    'Percentage',
    9.0,
    9.0,
    0.0,
    18.0
);

$checks = [
    'Product Adding finished goods use each variant HSN GST rate in live calculations' =>
        str_contains($view, "const usesVariantGstRate = prefix === 'fg'")
        && str_contains($view, 'isProductAddingForm')
        && str_contains($view, 'line.gstRateField ? line.gstRateField.value : undefined')
        && str_contains($view, 'recalcOverallSummary();'),
    'New Product Adding bills calculate GST from the verified HSN rate' =>
        str_contains($controllerSource, 'if ($isProductAddingInvoice && $catalogGstRate > 0)')
        && str_contains($controllerSource, '$gstType = \'Both (CGST and SGST)\''),
    'Editing Product Adding bills recalculates GST from the variant rate' =>
        str_contains($controllerSource, '$isProductAddingEdit && $fallback > 0 && $fallback <= 100'),
    'A 500-piece line at ₹900 and 18% GST totals ₹81,000 tax' =>
        $lineTax['itemBase'] === 450000.0
        && $lineTax['itemTax'] === 81000.0
        && $lineTax['total'] === 531000.0,
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
