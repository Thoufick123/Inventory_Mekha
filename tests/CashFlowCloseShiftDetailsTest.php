<?php

$cashFlowView = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');
$financeController = file_get_contents(__DIR__ . '/../app/controllers/FinanceController.php');
require_once __DIR__ . '/../app/services/CashDenominationService.php';

$validCustomDenomination = \App\Services\CashDenominationService::normalizeValue('50.5') === '50.50';
$invalidCustomDenominationRejected = false;
try {
    \App\Services\CashDenominationService::normalizeValue('0');
} catch (\InvalidArgumentException $exception) {
    $invalidCustomDenominationRejected = true;
}

$checks = [
    'Close Shift form collects a cash amount, denomination counts, and mismatch reason' =>
        strpos($cashFlowView, 'name="closing_float"') !== false
        && strpos($cashFlowView, 'Closing Denominations Count (Optional)') !== false
        && strpos($cashFlowView, 'name="close_denom_coin_<?= $coinValue ?>"') !== false
        && strpos($cashFlowView, 'name="close_custom_coin_count[<?= (int)$coinDenomination[\'id\'] ?>]"') !== false
        && strpos($cashFlowView, 'name="closing_variance_reason"') !== false,
    'Shift register exposes standard coin values and saved custom denomination management' =>
        strpos($cashFlowView, '$fixedCoinDenominations = [100, 20, 10, 5, 2, 1]') !== false
        && strpos($cashFlowView, 'id="modalManageCoinDenominations"') !== false
        && strpos($cashFlowView, '/m/cash_flow/coin-denomination/store') !== false
        && strpos($cashFlowView, '/m/cash_flow/coin-denomination/update') !== false
        && strpos($cashFlowView, '/m/cash_flow/coin-denomination/delete') !== false,
    'Custom coin denomination values are normalized and invalid amounts are rejected' =>
        $validCustomDenomination && $invalidCustomDenominationRejected,
    'Close Shift updates the counted amount and requires a reason on mismatch' =>
        strpos($cashFlowView, 'updateClosingDenominationTotal()') !== false
        && strpos($cashFlowView, 'closingMismatchReason.required = true') !== false
        && strpos($cashFlowView, 'closeExpectedFloat') !== false,
    'Close Shift validates and saves denomination details and mismatch reason' =>
        strpos($financeController, '$hasClosingDenominations') !== false
        && strpos($financeController, '$closingFloat = round($denomTotal, 2)') !== false
        && strpos($financeController, 'if (abs($variance) >= 0.01 && $closingVarianceReason === \'\')') !== false
        && strpos($financeController, 'Closing float variance reason: ') !== false
        && strpos($financeController, "'closing_denominations' => \$closingDenoms") !== false
        && strpos($financeController, '$coinCounts[(string)$value] = $count;') !== false
        && strpos($financeController, '$customCoins[$coinId] = [\'denomination\' => $value, \'count\' => $count];') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
