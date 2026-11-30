<?php

$cashFlowView = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');
$financeController = file_get_contents(__DIR__ . '/../app/controllers/FinanceController.php');

$checks = [
    'Close Shift form collects a cash amount, denomination counts, and mismatch reason' =>
        strpos($cashFlowView, 'name="closing_float"') !== false
        && strpos($cashFlowView, 'Closing Denominations Count (Optional)') !== false
        && strpos($cashFlowView, 'name="close_denom_coins"') !== false
        && strpos($cashFlowView, 'name="closing_variance_reason"') !== false,
    'Close Shift updates the counted amount and requires a reason on mismatch' =>
        strpos($cashFlowView, 'updateClosingDenominationTotal()') !== false
        && strpos($cashFlowView, 'closingMismatchReason.required = true') !== false
        && strpos($cashFlowView, 'closeExpectedFloat') !== false,
    'Close Shift validates and saves denomination details and mismatch reason' =>
        strpos($financeController, '$hasClosingDenominations') !== false
        && strpos($financeController, '$closingFloat = round($denomTotal, 2)') !== false
        && strpos($financeController, 'if (abs($variance) >= 0.01 && $closingVarianceReason === \'\')') !== false
        && strpos($financeController, 'Closing float variance reason: ') !== false
        && strpos($financeController, "'closing_denominations' => \$closingDenoms") !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
