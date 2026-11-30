<?php

$cashFlowView = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');
$financeController = file_get_contents(__DIR__ . '/../app/controllers/FinanceController.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');
$cashTopUpStart = strpos($financeController, 'public function cashTopUp(): void {');
$cashTopUpEnd = $cashTopUpStart === false
    ? false
    : strpos($financeController, 'public function exportCashFlow(): void {', $cashTopUpStart);
$cashTopUpMethod = $cashTopUpStart !== false && $cashTopUpEnd !== false
    ? substr($financeController, $cashTopUpStart, $cashTopUpEnd - $cashTopUpStart)
    : '';

$checks = [
    'Open shift shows a cash top-up action and form' =>
        strpos($cashFlowView, 'data-bs-target="#modalCashTopUp"') !== false
        && strpos($cashFlowView, 'name="amount"') !== false
        && strpos($cashFlowView, 'name="source"') !== false
        && strpos($cashFlowView, 'name="reason"') !== false,
    'Cash top-up route requires cash-flow add permission' =>
        strpos($routes, "'/m/cash_flow/shift/top-up', [FinanceController::class, 'cashTopUp'], 'cash_flow', 'add'") !== false,
    'Cash top-up validates amount and posts a credit to the till ledger' =>
        strpos($cashTopUpMethod, 'preg_match(') !== false
        && strpos($cashTopUpMethod, "CashService::postTransaction(") !== false
        && strpos($cashTopUpMethod, "'credit'") !== false
        && strpos($cashTopUpMethod, "'Cash Top-Up'") !== false,
    'Cash top-up is included in active-shift inflows and expected till cash' =>
        strpos($financeController, "ct.type = 'credit'") !== false
        && strpos($financeController, "ct.ref_module != 'Shift Register'") !== false
        && strpos($financeController, "ct.created_at >= ?") !== false
        && strpos($financeController, '$shiftExpectedFloat = (float)$activeShift[\'starting_float\'] + $shiftInflows - $shiftOutflows;') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
