<?php

$billingView = file_get_contents(__DIR__ . '/../app/views/concern/billing.php');
$checks = [
    'Thermal receipt keeps the selling price and discount on one line' =>
        strpos($billingView, 'class="text-end thermal-receipt-selling-price"') !== false
        && preg_match(
            '/#thermal_receipt_print_area \.thermal-receipt-items td\.thermal-receipt-selling-price\{[^}]*white-space:nowrap!important[^}]*overflow-wrap:normal!important[^}]*word-break:normal!important/',
            $billingView
        ) === 1,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
