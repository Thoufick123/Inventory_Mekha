<?php

$view = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');
$expenseView = file_get_contents(__DIR__ . '/../app/views/concern/expense.php');
$controller = file_get_contents(__DIR__ . '/../app/controllers/FinanceController.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');

$checks = [
    'Consolidated ledger has an Actions column' =>
        str_contains($view, '<th class="text-center">Actions</th>')
        && str_contains($view, '<td colspan="8"'),
    'Ledger supports view, edit and delete actions for expense and top-up records' =>
        str_contains($view, 'showLedgerTransaction')
        && str_contains($view, 'openEditLedgerTransaction')
        && str_contains($view, '/m/cash_flow/ledger/delete')
        && str_contains($view, '/m/expense/delete'),
    'Shift register ledger records support edit and delete actions' =>
        str_contains($view, "['Cash Top-Up', 'Shift Register']")
        && str_contains($controller, "['Cash Top-Up', 'Shift Register']")
        && str_contains($controller, 'UPDATE cashier_shifts SET starting_float')
        && str_contains($controller, 'cashier_shifts cs'),
    'Ledger update and delete routes are registered' =>
        str_contains($routes, "/m/cash_flow/ledger/update")
        && str_contains($routes, "/m/cash_flow/ledger/delete"),
    'Expense edit modal is available in embedded cash flow and matches create fields' =>
        str_contains($expenseView, 'id="modalEditExpense"')
        && str_contains($expenseView, 'name="concern_id" id="edit_expense_concern_id"')
        && str_contains($expenseView, '$canEditExpense')
        && str_contains($expenseView, 'Update Expense Voucher'),
    'Ledger controller reconciles transaction account balances' =>
        str_contains($controller, 'public function updateLedgerTransaction(): void')
        && str_contains($controller, 'public function deleteLedgerTransaction(): void')
        && str_contains($controller, 'balance = balance - ?')
        && str_contains($controller, 'balance = balance + ?'),
];

$failures = [];
foreach ($checks as $label => $passed) {
    if ($passed) {
        echo "[PASS] {$label}\n";
    } else {
        $failures[] = $label;
        echo "[FAIL] {$label}\n";
    }
}

exit($failures ? 1 : 0);
