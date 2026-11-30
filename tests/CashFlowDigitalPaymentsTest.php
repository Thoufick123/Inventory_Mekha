<?php

$salesController = file_get_contents(__DIR__ . '/../app/controllers/SalesController.php');
$financeController = file_get_contents(__DIR__ . '/../app/controllers/FinanceController.php');
$cashFlowView = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');
$billingView = file_get_contents(__DIR__ . '/../app/views/concern/billing.php');
$schema = file_get_contents(__DIR__ . '/../database/schema.sql');
$migration = file_get_contents(__DIR__ . '/../database/migrate_all_tables.php');

$checks = [
    'Card, UPI and online channel appear in the Cash Flow ledger' =>
        strpos($financeController, 'si.payment_method AS billing_payment_method') !== false
        && strpos($financeController, "si.notes LIKE '%[Online Channel]%'") !== false
        && strpos($cashFlowView, '<th>Payment / Channel</th>') !== false
        && strpos($cashFlowView, "'card' => 'Card / POS'") !== false
        && strpos($cashFlowView, "'upi' => 'UPI / QR'") !== false
        && strpos($cashFlowView, 'Online Channel</span>') !== false,
    'POS digital receipts post to bank and split receipts are separated' =>
        strpos($salesController, "in_array(\$paymentMethod, ['upi', 'card', 'bank_transfer'], true) ? 'bank' : 'cash'") !== false
        && strpos($salesController, "'split cash'") !== false
        && strpos($salesController, "'split upi'") !== false
        && strpos($billingView, 'name="split_cash_amount"') !== false
        && strpos($billingView, 'name="split_upi_amount"') !== false
        && strpos($salesController, 'Cash and UPI split amounts must add up to the amount paid.') !== false,
    'Digital receipts do not increase expected physical shift cash' =>
        substr_count($financeController, "ca.account_type IN ('cash', 'petty_cash')") >= 2
        && substr_count($financeController, "ct.description LIKE '%[card]%'") >= 2
        && substr_count($financeController, "ct.description LIKE '%[upi]%'") >= 2,
    'Database schema and migration allow Card and split payment methods' =>
        strpos($schema, "enum('cash','bank_transfer','upi','credit','card','split')") !== false
        && strpos($migration, "ENUM('cash','bank_transfer','upi','credit','card','split')") !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
