<?php

$cashFlowView = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');
$expenseView = file_get_contents(__DIR__ . '/../app/views/concern/expense.php');
$mainLayout = file_get_contents(__DIR__ . '/../app/views/layouts/main.php');
$financeController = file_get_contents(__DIR__ . '/../app/controllers/FinanceController.php');
$ledgerStart = strpos($cashFlowView, '<!-- 1. CASH FLOW STATEMENT & LEDGER TAB -->');
$ledgerEnd = $ledgerStart === false
    ? false
    : strpos($cashFlowView, '<!-- 2. CASH & BANK ACCOUNTS TAB -->', $ledgerStart);
$cashFlowLedger = $ledgerStart !== false && $ledgerEnd !== false
    ? substr($cashFlowView, $ledgerStart, $ledgerEnd - $ledgerStart)
    : '';

$checks = [
    'Cash Flow overview removes the Expenses tab and register section' =>
        strpos($cashFlowView, 'id="tab-expenses-btn"') === false
        && strpos($cashFlowView, 'id="tab-expenses"') === false,
    'Top Record Expense action remains and opens the standalone modal' =>
        strpos($cashFlowView, 'if ($activeShift && !empty($canRecordExpenses))') !== false
        && strpos($cashFlowView, 'onclick="openTopExpenseModal()"') !== false
        && strpos($cashFlowView, 'bootstrap.Modal.getOrCreateInstance(modalEl).show()') !== false
        && strpos($cashFlowView, "\$expenseModalData['expenseRecordOnly'] = true") !== false
        && strpos($expenseView, 'id="modalAddExpense"') !== false,
    'Cash Flow add permission allows recording expenses from the top action' =>
        strpos($expenseView, '($expenseEmbedded && \App\Core\Auth::can(\'cash_flow\', \'add\'))') !== false
        && strpos($financeController, "Auth::can('cash_flow', \$action)") !== false,
    'Record-only expense include hides the section and keeps the add modal' =>
        strpos($expenseView, 'if (!$expenseRecordOnly):') !== false
        && strpos($expenseView, 'id="modalAddExpense"') !== false,
    'Embedded expense submissions return to Cash Flow without a removed tab' =>
        strpos($expenseView, 'name="return_to_cash_flow" value="1"') !== false
        && strpos($financeController, "? '/m/cash_flow'") !== false,
    'Sidebar links to Cash & Cash Flow without a separate Expenses entry' =>
        strpos($mainLayout, "Controller::url('/m/expense')") === false
        && strpos($mainLayout, "Controller::url('/m/cash_flow')") !== false,
    'Standalone expense route remains available' =>
        strpos($financeController, "\$this->render('concern/expense'") !== false,
    'Cash flow ledger hides Account and displays Warehouse Expense as Expense' =>
        strpos($cashFlowLedger, '<th>Account</th>') === false
        && strpos($cashFlowLedger, 'account_name') === false
        && strpos($cashFlowLedger, "=== 'Warehouse Expense' ? 'Expense'") !== false
        && strpos($cashFlowLedger, 'colspan="7"') !== false
        && strpos($financeController, '$sqlFeed = "SELECT ct.*,') !== false
        && strpos($financeController, 'si.payment_method AS billing_payment_method') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
