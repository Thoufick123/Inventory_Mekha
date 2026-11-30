<?php

$view = file_get_contents(__DIR__ . '/../app/views/concern/purchase_billing_create.php');

$checks = [
    'Edit hydration restores the stored GST rate when component values are absent' =>
        strpos($view, 'function getSavedSimpleTaxComponents(item) {') !== false
        && strpos($view, "parseFloat(item.gst_rate) || 0") !== false
        && strpos($view, "parseFloat(item.tax_amount) || 0") !== false
        && strpos($view, "parseFloat(item.total_price) || 0") !== false,
    'Both GST components are split from the saved total rate' =>
        strpos($view, "case 'Both (CGST and SGST)'") !== false
        && strpos($view, 'sgst = Math.round((gstRate / 2) * 100) / 100;') !== false
        && strpos($view, 'cgst = Math.round((gstRate - sgst) * 100) / 100;') !== false,
    'Simple edit hydration applies saved GST components to every item section' =>
        substr_count($view, 'getSavedSimpleTaxComponents(') >= 4
        && strpos($view, '...taxComponents') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
