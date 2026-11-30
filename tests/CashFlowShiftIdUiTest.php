<?php

$cashFlowView = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');

$checks = [
    'Shift IDs are hidden throughout the Cash Flow UI' =>
        strpos($cashFlowView, 'shift_no') === false
        && strpos($cashFlowView, '<th>Shift #</th>') === false,
    'Active shift exposes only one Close Shift button' =>
        substr_count($cashFlowView, 'data-bs-target="#modalCloseShift"') === 1,
    'Shift history empty state matches the eight visible columns' =>
        strpos($cashFlowView, 'colspan="8"') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
