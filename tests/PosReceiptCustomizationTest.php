<?php

declare(strict_types=1);

$settingsService = file_get_contents(__DIR__ . '/../app/services/SettingsService.php');
$settingsView = file_get_contents(__DIR__ . '/../app/views/system/settings.php');
$billingView = file_get_contents(__DIR__ . '/../app/views/concern/billing.php');

$optionKeys = [
    'receipt_show_customer',
    'receipt_show_invoice_meta',
    'receipt_show_payment',
    'receipt_show_mrp',
    'receipt_show_selling',
    'receipt_show_gst',
    'receipt_show_quantity',
    'receipt_show_discounts',
    'receipt_show_tax_breakdown',
    'receipt_show_shipping',
    'receipt_show_balance',
    'receipt_show_footer',
];

$checks = [
    'POS settings include the live thermal receipt preview' =>
        str_contains($settingsView, 'id="posReceiptPreview"')
        && str_contains($settingsView, 'updateReceiptPreview')
        && str_contains($settingsView, 'data-receipt-option='),
    'Receipt field switches are saved as POS settings' =>
        str_contains($settingsService, "foreach ([")
        && str_contains($settingsService, '$values[$receiptOption] = !empty($input[$receiptOption]) ? \'1\' : \'0\';'),
    'POS billing receipt uses configurable display options' =>
        str_contains($billingView, '$receiptOptions[$receiptOptionKey]')
        && str_contains($billingView, 'thermal_receipt_print_area'),
];

foreach ($optionKeys as $optionKey) {
    $checks["{$optionKey} is defaulted, configurable, and rendered"] =
        str_contains($settingsService, "'{$optionKey}'")
        && str_contains($settingsView, "'{$optionKey}'")
        && str_contains($billingView, "'{$optionKey}'");
}

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
