<?php
// app/controllers/FinanceController.php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\DB;
use App\Core\Auth;
use App\Core\ModuleGuard;
use App\Services\CashService;
use App\Services\CashDenominationService;
use Exception;

class FinanceController extends Controller {
    // 1. WAREHOUSE OPERATIONAL EXPENSES & PETTY CASH
    public function expense(): void {
        ModuleGuard::enforce('expense', 'view');
        $cid = Auth::concernId();
        $expenseViewData = $this->expenseViewData($cid);

        $this->render('concern/expense', array_merge($expenseViewData, [
            'pageTitle'     => 'Warehouse Operational Expenses & Petty Cash',
            'currentModule' => 'expense',
        ]));
    }

    private function expenseViewData(?int $cid, bool $syncUnlinked = true): array {
        $filterConcernId = isset($_GET['concern_id']) && $_GET['concern_id'] !== '' ? (int)$_GET['concern_id'] : ($cid ?: null);
        $fromDate = !empty($_GET['from_date']) ? $_GET['from_date'] : date('Y-m-01');
        $toDate   = !empty($_GET['to_date']) ? $_GET['to_date'] : date('Y-m-d');
        $category = trim($_GET['category'] ?? '');
        $payMode  = trim($_GET['payment_mode'] ?? '');
        $search   = trim($_GET['search'] ?? '');

        if ($syncUnlinked) {
            self::syncUnlinkedExpenses($filterConcernId);
        }

        $sql = "SELECT e.*, ca.name AS account_name, u.name AS user_name,
                       con.name AS concern_name, con.code AS concern_code
                FROM expenses e
                LEFT JOIN cash_accounts ca ON e.account_id = ca.id
                LEFT JOIN users u ON e.created_by = u.id
                LEFT JOIN concerns con ON e.concern_id = con.id
                WHERE 1=1";
        $params = [];

        if ($filterConcernId) {
            $sql .= " AND e.concern_id = ?";
            $params[] = $filterConcernId;
        }

        if (!empty($fromDate)) {
            $sql .= " AND e.expense_date >= ?";
            $params[] = $fromDate;
        }

        if (!empty($toDate)) {
            $sql .= " AND e.expense_date <= ?";
            $params[] = $toDate;
        }

        if (!empty($category) && $category !== 'All Categories') {
            $sql .= " AND e.category = ?";
            $params[] = $category;
        }

        if (!empty($payMode) && $payMode !== 'All Modes') {
            $sql .= " AND e.payment_mode = ?";
            $params[] = $payMode;
        }

        if (!empty($search)) {
            $sql .= " AND (e.expense_no LIKE ? OR e.paid_to LIKE ? OR e.item_particulars LIKE ? OR e.description LIKE ?)";
            $term = "%{$search}%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " ORDER BY e.expense_date DESC, e.id DESC";
        $expenses = DB::fetchAll($sql, $params);

        $totalOutflow = 0.00;
        $cashDisbursed = 0.00;
        $bankDisbursed = 0.00;
        $pendingPayables = 0.00;

        foreach ($expenses as $exp) {
            $amt = (float)$exp['amount'];
            $st  = strtolower($exp['status'] ?? 'paid');
            $pm  = strtolower($exp['payment_mode'] ?? 'cash');

            if ($st === 'pending') {
                $pendingPayables += $amt;
            } else {
                $totalOutflow += $amt;
                if (str_contains($pm, 'cash') || str_contains($pm, 'petty')) {
                    $cashDisbursed += $amt;
                } elseif (str_contains($pm, 'upi') || str_contains($pm, 'bank') || str_contains($pm, 'neft') || str_contains($pm, 'online') || str_contains($pm, 'card')) {
                    $bankDisbursed += $amt;
                } else {
                    $cashDisbursed += $amt;
                }
            }
        }

        $allConcerns = $cid
            ? DB::fetchAll("SELECT * FROM concerns WHERE id = ? AND status = 'active' ORDER BY id ASC", [$cid])
            : DB::fetchAll("SELECT * FROM concerns WHERE status = 'active' ORDER BY id ASC");
        if ($filterConcernId) {
            $accounts = DB::fetchAll("SELECT * FROM cash_accounts WHERE concern_id = ? AND status = 'active'", [$filterConcernId]);
        } else {
            $accounts = DB::fetchAll("SELECT * FROM cash_accounts WHERE status = 'active'");
        }

        $catRows = DB::fetchAll("SELECT name FROM expense_categories WHERE status = 'active' ORDER BY name ASC");
        $categoriesList = array_values(array_unique(array_filter(array_column($catRows, 'name'))));

        $paymentModes = [
            'Cash',
            'UPI / QR',
            'Bank Transfer / NEFT',
            'Card / POS',
            'Pending / Credit'
        ];

        return [
            'expenses'         => $expenses,
            'accounts'         => $accounts,
            'allConcerns'      => $allConcerns,
            'totalOutflow'     => $totalOutflow,
            'cashDisbursed'    => $cashDisbursed,
            'bankDisbursed'    => $bankDisbursed,
            'pendingPayables'  => $pendingPayables,
            'filterConcernId'  => $filterConcernId,
            'fromDate'         => $fromDate,
            'toDate'           => $toDate,
            'category'         => $category,
            'payMode'          => $payMode,
            'search'           => $search,
            'categoriesList'   => $categoriesList,
            'paymentModes'     => $paymentModes,
            'selectedCid'      => $cid,
        ];
    }

    private function expenseReturnUrl(): string {
        return ($_POST['return_to_cash_flow'] ?? '') === '1'
            ? '/m/cash_flow'
            : '/m/expense';
    }

    private function enforceExpensePermission(string $action): void {
        ModuleGuard::enforceAny(['expense', 'cash_flow'], $action);
    }

    private function ensureExpenseSchema(): void {
        if (\App\Core\SchemaGuard::isReady('finance_expense_schema')) {
            return;
        }
        try {
            DB::query("CREATE TABLE IF NOT EXISTS `expense_categories` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `concern_id` INT NOT NULL,
                `name` VARCHAR(100) NOT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )");
            $cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `expenses`"), 'Field');
            if (!in_array('expense_category_id', $cols, true)) {
                DB::query("ALTER TABLE `expenses` ADD COLUMN `expense_category_id` INT NULL AFTER `category`");
            }
            if (!in_array('item_particulars', $cols, true)) {
                DB::query("ALTER TABLE `expenses` ADD COLUMN `item_particulars` VARCHAR(255) NULL AFTER `paid_to`");
            }
            \App\Core\SchemaGuard::markReady('finance_expense_schema');
        } catch (\Throwable $e) {
            // Non-fatal: allow query to surface any permission/DB error
        }
    }

    public function storeExpense(): void {
        $this->enforceExpensePermission('add');
        $this->validateCsrf();
        $this->ensureExpenseSchema();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: 1;
        }

        if (!$cid) {
            $this->flash('error', 'Please choose a warehouse / concern.');
            $this->redirect($this->expenseReturnUrl());
            return;
        }

        $expDate         = $_POST['expense_date'] ?: date('Y-m-d');
        $category        = trim($_POST['category'] ?? 'Miscellaneous');
        $desc            = trim($_POST['description'] ?? '');
        $particulars     = trim($_POST['item_particulars'] ?? ($desc ?: $category));
        $paidTo          = trim($_POST['paid_to'] ?? '');
        $amount          = (float)($_POST['amount'] ?? 0);
        $payMode         = trim($_POST['payment_mode'] ?? 'Cash');
        $status          = trim($_POST['status'] ?? 'Paid');
        $accountId       = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : null;

        if ($amount <= 0) {
            $this->flash('error', 'Expense amount must be greater than zero.');
            $this->redirect($this->expenseReturnUrl());
            return;
        }

        // Auto-resolve account if not explicitly specified
        if (!$accountId && $cid) {
            $payModeLower = strtolower($payMode);
            if (str_contains($payModeLower, 'bank') || str_contains($payModeLower, 'neft') || str_contains($payModeLower, 'upi') || str_contains($payModeLower, 'card') || str_contains($payModeLower, 'online')) {
                $acc = DB::fetch(
                    "SELECT id FROM cash_accounts WHERE concern_id = ? AND account_type IN ('bank', 'upi') AND status = 'active' ORDER BY id ASC LIMIT 1",
                    [$cid]
                );
                if ($acc) $accountId = (int)$acc['id'];
            }
            if (!$accountId) {
                $acc = DB::fetch(
                    "SELECT id FROM cash_accounts WHERE concern_id = ? AND account_type IN ('cash', 'petty_cash') AND status = 'active' ORDER BY id ASC LIMIT 1",
                    [$cid]
                ) ?: DB::fetch("SELECT id FROM cash_accounts WHERE concern_id = ? AND status = 'active' ORDER BY id ASC LIMIT 1", [$cid]);
                if ($acc) $accountId = (int)$acc['id'];
            }
            if (!$accountId) {
                DB::query(
                    "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                     VALUES (?, 'Main Cash Drawer', 'cash', 'DRAWER-01', 0.00, 'active', NOW())",
                    [$cid]
                );
                $accountId = (int)DB::lastInsertId();
            }
        }

        DB::beginTransaction();
        try {
            $expNo = \App\Services\DocumentNumberService::generate('EXPENSE', $cid, 'WH-EXP');

            // Ensure category exists in expense_categories table and capture FK ID
            $expenseCategoryId = null;
            if (!empty($category)) {
                $catExists = DB::fetch(
                    "SELECT id FROM expense_categories WHERE concern_id = ? AND LOWER(name) = LOWER(?) LIMIT 1",
                    [$cid, $category]
                );
                if ($catExists) {
                    $expenseCategoryId = (int)$catExists['id'];
                } else {
                    DB::query(
                        "INSERT INTO expense_categories (concern_id, name, status, created_at) VALUES (?, ?, 'active', NOW())",
                        [$cid, $category]
                    );
                    $expenseCategoryId = (int)DB::lastInsertId();
                }
            }

            DB::query(
                "INSERT INTO expenses (concern_id, expense_no, expense_date, category, expense_category_id, item_particulars, paid_to, amount, payment_mode, status, account_id, description, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$cid, $expNo, $expDate, $category, $expenseCategoryId, $particulars, $paidTo, $amount, $payMode, $status, $accountId, $desc, Auth::id()]
            );
            $expId = (int)DB::lastInsertId();

            // If Paid and linked to cash account, post debit transaction to Cash Flow
            if (strtolower($status) !== 'pending' && $accountId) {
                CashService::postTransaction(
                    $cid,
                    $accountId,
                    $expDate,
                    'debit',
                    $amount,
                    'Warehouse Expense',
                    $expId,
                    "Voucher #{$expNo} [{$category}]: {$particulars}" . ($paidTo ? " ({$paidTo})" : ''),
                    Auth::id()
                );
            }

            DB::commit();
            $this->flash('success', "Warehouse Expense Voucher '{$expNo}' recorded for ₹" . number_format($amount, 2) . ".");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to record expense voucher: ' . $e->getMessage());
        }

        $this->redirect($this->expenseReturnUrl());
    }

    public function updateExpense(): void {
        $this->enforceExpensePermission('edit');
        $this->validateCsrf();
        $this->ensureExpenseSchema();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();

        $expense = DB::fetch("SELECT * FROM expenses WHERE id = ?", [$id]);
        if (!$expense) {
            $this->flash('error', 'Expense voucher not found.');
            $this->redirect($this->expenseReturnUrl());
            return;
        }

        if ($cid && (int)$expense['concern_id'] !== $cid && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized access to this voucher.');
            $this->redirect($this->expenseReturnUrl());
            return;
        }

        $concernId   = !empty($_POST['concern_id']) ? (int)$_POST['concern_id'] : (int)$expense['concern_id'];
        $expDate     = $_POST['expense_date'] ?: $expense['expense_date'];
        $category    = trim($_POST['category'] ?? $expense['category']);
        $paidTo      = trim($_POST['paid_to'] ?? '');
        $particulars = trim($_POST['item_particulars'] ?? $expense['item_particulars']);
        $amount      = (float)($_POST['amount'] ?? 0);
        $payMode     = trim($_POST['payment_mode'] ?? $expense['payment_mode']);
        $status      = trim($_POST['status'] ?? $expense['status']);
        $desc        = trim($_POST['description'] ?? '');
        $accountId   = !empty($_POST['account_id']) ? (int)$_POST['account_id'] : (int)($expense['account_id'] ?? 0);

        if ($amount <= 0) {
            $this->flash('error', 'Expense amount must be greater than zero.');
            $this->redirect($this->expenseReturnUrl());
            return;
        }

        // Auto-resolve account if still missing
        if (!$accountId && $concernId) {
            $payModeLower = strtolower($payMode);
            if (str_contains($payModeLower, 'bank') || str_contains($payModeLower, 'neft') || str_contains($payModeLower, 'upi') || str_contains($payModeLower, 'card') || str_contains($payModeLower, 'online')) {
                $acc = DB::fetch(
                    "SELECT id FROM cash_accounts WHERE concern_id = ? AND account_type IN ('bank', 'upi') AND status = 'active' ORDER BY id ASC LIMIT 1",
                    [$concernId]
                );
                if ($acc) $accountId = (int)$acc['id'];
            }
            if (!$accountId) {
                $acc = DB::fetch(
                    "SELECT id FROM cash_accounts WHERE concern_id = ? AND account_type IN ('cash', 'petty_cash') AND status = 'active' ORDER BY id ASC LIMIT 1",
                    [$concernId]
                ) ?: DB::fetch("SELECT id FROM cash_accounts WHERE concern_id = ? AND status = 'active' ORDER BY id ASC LIMIT 1", [$concernId]);
                if ($acc) $accountId = (int)$acc['id'];
            }
            if (!$accountId) {
                DB::query(
                    "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                     VALUES (?, 'Main Cash Drawer', 'cash', 'DRAWER-01', 0.00, 'active', NOW())",
                    [$concernId]
                );
                $accountId = (int)DB::lastInsertId();
            }
        }

        DB::beginTransaction();
        try {
            // Ensure category exists and capture FK ID
            $expenseCategoryId = null;
            if (!empty($category)) {
                $catExists = DB::fetch(
                    "SELECT id FROM expense_categories WHERE concern_id = ? AND LOWER(name) = LOWER(?) LIMIT 1",
                    [$concernId, $category]
                );
                if ($catExists) {
                    $expenseCategoryId = (int)$catExists['id'];
                } else {
                    DB::query("INSERT INTO expense_categories (concern_id, name, status, created_at) VALUES (?, ?, 'active', NOW())", [$concernId, $category]);
                    $expenseCategoryId = (int)DB::lastInsertId();
                }
            }

            DB::query(
                "UPDATE expenses SET concern_id = ?, expense_date = ?, category = ?, expense_category_id = ?, item_particulars = ?, paid_to = ?, amount = ?, payment_mode = ?, status = ?, account_id = ?, description = ? WHERE id = ?",
                [$concernId, $expDate, $category, $expenseCategoryId, $particulars, $paidTo, $amount, $payMode, $status, $accountId ?: null, $desc, $id]
            );

            // Reconcile linked cash transaction in Cash Flow
            $existingTx = DB::fetch(
                "SELECT * FROM cash_transactions WHERE ref_module IN ('Warehouse Expense', 'Expense') AND ref_id = ? LIMIT 1",
                [$id]
            );

            if (strtolower($status) === 'pending') {
                if ($existingTx) {
                    if ($existingTx['type'] === 'debit') {
                        DB::query("UPDATE cash_accounts SET balance = balance + ? WHERE id = ?", [(float)$existingTx['amount'], (int)$existingTx['account_id']]);
                    }
                    DB::query("DELETE FROM cash_transactions WHERE id = ?", [(int)$existingTx['id']]);
                }
            } else {
                // Status is Paid
                $descText = "Voucher #{$expense['expense_no']} [{$category}]: {$particulars}" . ($paidTo ? " ({$paidTo})" : '');
                if ($existingTx) {
                    if ($existingTx['type'] === 'debit') {
                        DB::query("UPDATE cash_accounts SET balance = balance + ? WHERE id = ?", [(float)$existingTx['amount'], (int)$existingTx['account_id']]);
                    }
                    DB::query("UPDATE cash_accounts SET balance = balance - ? WHERE id = ?", [$amount, $accountId]);
                    DB::query(
                        "UPDATE cash_transactions SET concern_id = ?, account_id = ?, txn_date = ?, amount = ?, description = ? WHERE id = ?",
                        [$concernId, $accountId, $expDate, $amount, $descText, (int)$existingTx['id']]
                    );
                } else {
                    CashService::postTransaction(
                        $concernId,
                        $accountId,
                        $expDate,
                        'debit',
                        $amount,
                        'Warehouse Expense',
                        $id,
                        $descText,
                        Auth::id()
                    );
                }
            }

            DB::commit();
            $this->flash('success', "Expense voucher '{$expense['expense_no']}' updated successfully.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to update expense voucher: ' . $e->getMessage());
        }

        $this->redirect($this->expenseReturnUrl());
    }

    public function deleteExpense(): void {
        $this->enforceExpensePermission('delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();

        $expense = DB::fetch("SELECT * FROM expenses WHERE id = ?", [$id]);
        if (!$expense) {
            $this->flash('error', 'Expense voucher not found.');
            $this->redirect($this->expenseReturnUrl());
            return;
        }

        if ($cid && (int)$expense['concern_id'] !== $cid && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized access to delete this voucher.');
            $this->redirect($this->expenseReturnUrl());
            return;
        }

        DB::beginTransaction();
        try {
            // Reconcile and delete linked cash transaction
            $linkedTx = DB::fetch(
                "SELECT * FROM cash_transactions WHERE ref_module IN ('Warehouse Expense', 'Expense') AND ref_id = ? LIMIT 1",
                [$id]
            );
            if ($linkedTx) {
                if ($linkedTx['type'] === 'debit') {
                    DB::query("UPDATE cash_accounts SET balance = balance + ? WHERE id = ?", [(float)$linkedTx['amount'], (int)$linkedTx['account_id']]);
                }
                DB::query("DELETE FROM cash_transactions WHERE id = ?", [(int)$linkedTx['id']]);
            }

            // Delete expense record
            DB::query("DELETE FROM expenses WHERE id = ?", [$id]);

            DB::commit();
            $this->flash('success', "Expense voucher '{$expense['expense_no']}' has been deleted.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete expense: ' . $e->getMessage());
        }

        $this->redirect($this->expenseReturnUrl());
    }

    public static function syncUnlinkedExpenses(?int $cid = null): void {
        $sql = "SELECT e.* FROM expenses e
                WHERE LOWER(e.status) != 'pending'
                  AND e.amount > 0
                  AND e.id NOT IN (
                      SELECT ref_id FROM cash_transactions 
                      WHERE ref_module IN ('Warehouse Expense', 'Expense')
                  )";
        $params = [];
        if ($cid) {
            $sql .= " AND e.concern_id = ?";
            $params[] = $cid;
        }
        $unlinked = DB::fetchAll($sql, $params);
        if (empty($unlinked)) return;

        foreach ($unlinked as $exp) {
            $concernId = (int)$exp['concern_id'];
            $accountId = !empty($exp['account_id']) ? (int)$exp['account_id'] : 0;

            if (!$accountId) {
                $payModeLower = strtolower($exp['payment_mode'] ?? '');
                if (str_contains($payModeLower, 'bank') || str_contains($payModeLower, 'neft') || str_contains($payModeLower, 'upi') || str_contains($payModeLower, 'card') || str_contains($payModeLower, 'online')) {
                    $acc = DB::fetch(
                        "SELECT id FROM cash_accounts WHERE concern_id = ? AND account_type IN ('bank', 'upi') AND status = 'active' ORDER BY id ASC LIMIT 1",
                        [$concernId]
                    );
                    if ($acc) $accountId = (int)$acc['id'];
                }
                if (!$accountId) {
                    $acc = DB::fetch(
                        "SELECT id FROM cash_accounts WHERE concern_id = ? AND account_type IN ('cash', 'petty_cash') AND status = 'active' ORDER BY id ASC LIMIT 1",
                        [$concernId]
                    ) ?: DB::fetch("SELECT id FROM cash_accounts WHERE concern_id = ? AND status = 'active' ORDER BY id ASC LIMIT 1", [$concernId]);
                    if ($acc) $accountId = (int)$acc['id'];
                }
                if (!$accountId) {
                    DB::query(
                        "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                         VALUES (?, 'Main Cash Drawer', 'cash', 'DRAWER-01', 0.00, 'active', NOW())",
                        [$concernId]
                    );
                    $accountId = (int)DB::lastInsertId();
                }

                DB::query("UPDATE expenses SET account_id = ? WHERE id = ?", [$accountId, (int)$exp['id']]);
            }

            try {
                $part = $exp['item_particulars'] ?: ($exp['description'] ?: $exp['category']);
                $paid = $exp['paid_to'] ? " ({$exp['paid_to']})" : '';
                CashService::postTransaction(
                    $concernId,
                    $accountId,
                    $exp['expense_date'] ?: date('Y-m-d'),
                    'debit',
                    (float)$exp['amount'],
                    'Warehouse Expense',
                    (int)$exp['id'],
                    "Voucher #{$exp['expense_no']} [{$exp['category']}]: {$part}{$paid}",
                    (int)($exp['created_by'] ?: 1)
                );
            } catch (\Throwable $e) {
                error_log("Failed to sync expense #{$exp['id']} to cash flow: " . $e->getMessage());
            }
        }
    }

    public function storeCategory(): void {
        $this->validateCsrf();
        $name = trim($_POST['name'] ?? '');
        $cid  = Auth::concernId();

        if (empty($name)) {
            $this->renderJson(['success' => false, 'message' => 'Category name cannot be empty.'], 400);
            return;
        }

        // Check if category already exists (case-insensitive)
        $exists = DB::fetch("SELECT id, name FROM expense_categories WHERE LOWER(name) = LOWER(?)", [$name]);
        if (!$exists) {
            DB::query(
                "INSERT INTO expense_categories (concern_id, name, status, created_at) VALUES (?, ?, 'active', NOW())",
                [$cid, $name]
            );
            $id = (int)DB::lastInsertId();
        } else {
            $id = (int)$exists['id'];
            $name = $exists['name'];
        }

        $this->renderJson([
            'success' => true,
            'id'      => $id,
            'name'    => $name,
            'message' => 'Category saved successfully.'
        ]);
    }

    public function exportExpenses(): void {
        $format          = strtolower(trim($_GET['format'] ?? 'excel'));
        $filterConcernId = Auth::exportConcernId();
        $period          = trim($_GET['period'] ?? '');
        $singleDate      = trim($_GET['single_date'] ?? '');
        $rawFromDate     = trim($_GET['from_date'] ?? '');
        $rawToDate       = trim($_GET['to_date'] ?? '');
        $category        = trim($_GET['category'] ?? '');
        $payMode         = trim($_GET['payment_mode'] ?? '');
        $search          = trim($_GET['search'] ?? '');

        if (!empty($period)) {
            $range = \App\Services\ExportService::resolveDateRange($period, $singleDate, $rawFromDate, $rawToDate);
            $fromDate = $range['start_date'];
            $toDate   = $range['end_date'];
            $periodLabel = $range['label'] ?? 'All Time';
        } else {
            $fromDate = !empty($rawFromDate) ? $rawFromDate : date('Y-m-01');
            $toDate   = !empty($rawToDate) ? $rawToDate : date('Y-m-d');
            $periodLabel = date('d M Y', strtotime($fromDate)) . ' to ' . date('d M Y', strtotime($toDate));
        }

        $sql = "SELECT e.*, ca.name AS account_name, u.name AS user_name,
                       con.name AS concern_name, con.code AS concern_code
                FROM expenses e
                LEFT JOIN cash_accounts ca ON e.account_id = ca.id
                LEFT JOIN users u ON e.created_by = u.id
                LEFT JOIN concerns con ON e.concern_id = con.id
                WHERE 1=1";
        $params = [];

        if ($filterConcernId) {
            $sql .= " AND e.concern_id = ?";
            $params[] = $filterConcernId;
        }
        if (!empty($fromDate)) {
            $sql .= " AND e.expense_date >= ?";
            $params[] = $fromDate;
        }
        if (!empty($toDate)) {
            $sql .= " AND e.expense_date <= ?";
            $params[] = $toDate;
        }
        if (!empty($category) && $category !== 'All Categories') {
            $sql .= " AND e.category = ?";
            $params[] = $category;
        }
        if (!empty($payMode) && $payMode !== 'All Modes') {
            $sql .= " AND e.payment_mode = ?";
            $params[] = $payMode;
        }
        if (!empty($search)) {
            $sql .= " AND (e.expense_no LIKE ? OR e.paid_to LIKE ? OR e.item_particulars LIKE ? OR e.description LIKE ?)";
            $term = "%{$search}%";
            $params[] = $term; $params[] = $term; $params[] = $term; $params[] = $term;
        }
        $sql .= " ORDER BY e.expense_date DESC, e.id DESC";
        $expenses = DB::fetchAll($sql, $params);

        $headers = [
            '#', 'Voucher #', 'Warehouse / Concern', 'Category', 'Particulars / Item', 'Paid To / Vendor', 'Payment Mode', 'Status', 'Amount (₹)', 'Date'
        ];

        $exportData = [];
        $totalAmount = 0.00;
        $sl = 1;
        foreach ($expenses as $e) {
            $amt = (float)$e['amount'];
            $totalAmount += $amt;
            $exportData[] = [
                $sl++,
                $e['expense_no'],
                $e['concern_name'] ?? 'Warehouse (WH-01)',
                $e['category'],
                $e['item_particulars'] ?: '-',
                $e['paid_to'] ?: '-',
                $e['payment_mode'],
                $e['status'] ?? 'Paid',
                '₹' . number_format($amt, 2),
                date('d M Y', strtotime($e['expense_date']))
            ];
        }

        $totalsRow = [
            'TOTAL EXPENSES', '', count($exportData) . ' Vouchers', '', '', '', '', '',
            '₹' . number_format($totalAmount, 2), ''
        ];

        $metadata = [
            'Report'       => 'Warehouse Operational Expenses & Petty Cash',
            'Period'       => $periodLabel,
            'Generated By' => Auth::user()['name'] ?? 'User',
            'Total Outflow'=> '₹' . number_format($totalAmount, 2)
        ];

        $filename = 'Warehouse_Expenses_' . date('Ymd_His');
        if ($format === 'excel' || $format === 'xls') {
            \App\Services\ExportService::downloadExcel($filename, 'Warehouse Operational Expenses & Petty Cash', $metadata, $headers, $exportData, $totalsRow);
        } elseif ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Warehouse Operational Expenses & Petty Cash', $metadata, $headers, $exportData, $totalsRow);
        } else {
            \App\Services\ExportService::downloadCsv($filename, $headers, $exportData, $totalsRow);
        }
    }

    // 2. CASH ACCOUNTS (Forward to unified Cash & Cash Flow module)
    public function cash(): void {
        $this->cashFlow();
    }

    public function storeAccount(): void {
        ModuleGuard::enforce('cash_flow', 'add');
        $this->validateCsrf();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);

        if (!$cid) {
            $this->flash('error', 'Please choose a concern.');
            $this->redirect('/m/cash_flow?tab=accounts');
        }

        $name    = trim($_POST['name'] ?? '');
        $type    = $_POST['account_type'] ?? 'cash';
        $accNo   = trim($_POST['account_number'] ?? '');
        $opening = (float)($_POST['opening_balance'] ?? 0);

        if (empty($name)) {
            $this->flash('error', 'Account Name is required.');
            $this->redirect('/m/cash_flow?tab=accounts');
        }

        DB::query(
            "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
             VALUES (?, ?, ?, ?, ?, 'active', NOW())",
            [$cid, $name, $type, $accNo, $opening]
        );

        $this->flash('success', "Cash Account '{$name}' created with opening balance of ₹" . number_format($opening, 2) . ".");
        $this->redirect('/m/cash_flow?tab=accounts');
    }

    public function updateAccount(): void {
        ModuleGuard::enforce('cash_flow', 'edit');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $account = DB::fetch("SELECT * FROM cash_accounts WHERE id = ?", [$id]);
        if (!$account) {
            $this->flash('error', 'Account not found.');
            $this->redirect('/m/cash_flow?tab=accounts');
        }

        $name   = trim($_POST['name'] ?? '');
        $type   = $_POST['account_type'] ?? $account['account_type'];
        $accNo  = trim($_POST['account_number'] ?? $account['account_number']);
        $status = $_POST['status'] ?? $account['status'];

        if (empty($name)) {
            $this->flash('error', 'Account Name is required.');
            $this->redirect('/m/cash_flow?tab=accounts');
        }

        DB::query(
            "UPDATE cash_accounts SET name = ?, account_type = ?, account_number = ?, status = ? WHERE id = ?",
            [$name, $type, $accNo, $status, $id]
        );

        $this->flash('success', "Account '{$name}' updated successfully.");
        $this->redirect('/m/cash_flow?tab=accounts');
    }

    public function deleteAccount(): void {
        ModuleGuard::enforce('cash_flow', 'delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $account = DB::fetch("SELECT * FROM cash_accounts WHERE id = ?", [$id]);
        if (!$account) {
            $this->flash('error', 'Account not found.');
            $this->redirect('/m/cash_flow?tab=accounts');
        }

        $txCount = (int)DB::fetchValue("SELECT COUNT(*) FROM cash_transactions WHERE account_id = ?", [$id]);
        if ($txCount > 0) {
            DB::query("UPDATE cash_accounts SET status = 'inactive' WHERE id = ?", [$id]);
            $this->flash('warning', "Account '{$account['name']}' has {$txCount} historical transactions, so it has been set to Inactive instead of deleting.");
        } else {
            DB::query("DELETE FROM cash_accounts WHERE id = ?", [$id]);
            $this->flash('success', "Account '{$account['name']}' deleted successfully.");
        }

        $this->redirect('/m/cash_flow?tab=accounts');
    }

    // 3. UNIFIED CASH & CASH FLOW MODULE
    public function cashFlow(): void {
        ModuleGuard::enforce('cash_flow', 'view');
        CashDenominationService::ensureSchema();
        $cid = Auth::concernId();

        self::syncUnlinkedExpenses($cid);
        $canRecordExpenses = Auth::can('expense', 'add') || Auth::can('cash_flow', 'add');
        $canManageExpenseLedger = Auth::can('expense', 'view')
            || Auth::can('expense', 'edit')
            || Auth::can('expense', 'delete')
            || Auth::can('cash_flow', 'view')
            || Auth::can('cash_flow', 'edit')
            || Auth::can('cash_flow', 'delete');
        $expenseViewData = ($canRecordExpenses || $canManageExpenseLedger) ? $this->expenseViewData($cid, false) : [];

        // A. Cash Flow Metrics (with optional Card Period Filter: all, shift, today, week, month, custom)
        $cardPeriod = strtolower(trim((string)($_GET['card_period'] ?? 'all')));
        if (!in_array($cardPeriod, ['all', 'shift', 'today', 'week', 'month', 'custom'], true)) {
            $cardPeriod = 'all';
        }
        $todayStr = date('Y-m-d');
        $cardFrom = trim((string)($_GET['card_from'] ?? ''));
        $cardTo = trim((string)($_GET['card_to'] ?? ''));
        $cardDateFrom = null;
        $cardDateTo = null;
        if ($cardPeriod === 'today') {
            $cardDateFrom = $todayStr;
            $cardDateTo = $todayStr;
        } elseif ($cardPeriod === 'week') {
            $cardDateFrom = date('Y-m-d', strtotime('monday this week'));
            $cardDateTo = $todayStr;
        } elseif ($cardPeriod === 'month') {
            $cardDateFrom = date('Y-m-01');
            $cardDateTo = date('Y-m-t');
        } elseif ($cardPeriod === 'custom') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cardFrom)) {
                $cardDateFrom = $cardFrom;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cardTo)) {
                $cardDateTo = $cardTo;
            }
            if ($cardDateFrom && $cardDateTo && $cardDateFrom > $cardDateTo) {
                [$cardDateFrom, $cardDateTo] = [$cardDateTo, $cardDateFrom];
            }
        }

        $sqlIn = "SELECT COALESCE(SUM(amount), 0) FROM cash_transactions WHERE type = 'credit' AND ref_module != 'Shift Register'";
        $sqlOut = "SELECT COALESCE(SUM(amount), 0) FROM cash_transactions WHERE type = 'debit'";
        $sqlCashOnlyIn = "SELECT COALESCE(SUM(ct.amount), 0)
                          FROM cash_transactions ct
                          JOIN cash_accounts ca ON ca.id = ct.account_id
                          WHERE ct.type = 'credit'
                            AND ct.ref_module != 'Shift Register'
                            AND ca.account_type IN ('cash', 'petty_cash')
                            AND NOT (
                                ct.ref_module = 'Billing'
                                AND (ct.description LIKE '%[upi]%'
                                     OR ct.description LIKE '%[card]%'
                                     OR ct.description LIKE '%[bank_transfer]%')
                            )";
        $sqlOnlineOnlyIn = "SELECT COALESCE(SUM(ct.amount), 0)
                            FROM cash_transactions ct
                            JOIN cash_accounts ca ON ca.id = ct.account_id
                            WHERE ct.type = 'credit'
                              AND ct.ref_module != 'Shift Register'
                              AND (
                                  ca.account_type NOT IN ('cash', 'petty_cash')
                                  OR (
                                      ct.ref_module = 'Billing'
                                      AND (ct.description LIKE '%[upi]%'
                                           OR ct.description LIKE '%[card]%'
                                           OR ct.description LIKE '%[bank_transfer]%')
                                  )
                              )";
        $sqlFeed = "SELECT ct.*,
                           ca.name AS account_name,
                           cs.shift_no,
                           cs.starting_float,
                           cs.opening_notes,
                           cs.status AS shift_status,
                           e.id AS expense_id,
                           e.expense_no,
                           e.expense_date,
                           e.category,
                           e.item_particulars,
                           e.paid_to,
                           e.payment_mode,
                           e.status AS expense_status,
                           e.account_id AS expense_account_id,
                           e.description AS expense_description,
                           si.payment_method AS billing_payment_method,
                           CASE WHEN si.notes LIKE '%[Online Channel]%' THEN 1 ELSE 0 END AS billing_online_channel
                    FROM cash_transactions ct
                    LEFT JOIN cash_accounts ca ON ca.id = ct.account_id
                    LEFT JOIN cashier_shifts cs
                      ON ct.ref_id = cs.id
                     AND ct.ref_module = 'Shift Register'
                    LEFT JOIN expenses e
                      ON ct.ref_id = e.id
                     AND ct.ref_module IN ('Warehouse Expense', 'Expense')
                    LEFT JOIN sales_invoices si
                      ON ct.ref_module = 'Billing'
                     AND ct.ref_id = si.id
                     AND ct.concern_id = si.concern_id";
        
        $params = [];
        $cardParams = [];
        if ($cid) {
            $sqlIn .= " AND concern_id = ?";
            $sqlOut .= " AND concern_id = ?";
            $sqlCashOnlyIn .= " AND ct.concern_id = ?";
            $sqlOnlineOnlyIn .= " AND ct.concern_id = ?";
            $sqlFeed .= " WHERE ct.concern_id = ?";
            $params[] = $cid;
            $cardParams[] = $cid;
        }
        if ($cardDateFrom !== null) {
            $sqlIn .= " AND DATE(txn_date) >= ?";
            $sqlOut .= " AND DATE(txn_date) >= ?";
            $sqlCashOnlyIn .= " AND DATE(ct.txn_date) >= ?";
            $sqlOnlineOnlyIn .= " AND DATE(ct.txn_date) >= ?";
            $cardParams[] = $cardDateFrom;
        }
        if ($cardDateTo !== null) {
            $sqlIn .= " AND DATE(txn_date) <= ?";
            $sqlOut .= " AND DATE(txn_date) <= ?";
            $sqlCashOnlyIn .= " AND DATE(ct.txn_date) <= ?";
            $sqlOnlineOnlyIn .= " AND DATE(ct.txn_date) <= ?";
            $cardParams[] = $cardDateTo;
        }
        $sqlFeed .= " ORDER BY ct.txn_date DESC, ct.id DESC";

        $totalInflow = (float)DB::fetchValue($sqlIn, $cardParams);
        $cashOnlyInflow = (float)DB::fetchValue($sqlCashOnlyIn, $cardParams);
        $onlineOnlyInflow = (float)DB::fetchValue($sqlOnlineOnlyIn, $cardParams);
        $totalOutflow = (float)DB::fetchValue($sqlOut, $cardParams);
        $netFlow = $totalInflow - $totalOutflow;
        $feed = DB::fetchAll($sqlFeed, $params);

        // B. Cash & Bank Accounts
        $sqlAcc = "SELECT ca.*, con.name AS concern_name, con.code AS concern_code,
                          (SELECT COUNT(*) FROM cash_transactions ct WHERE ct.account_id = ca.id) AS tx_count
                   FROM cash_accounts ca
                   LEFT JOIN concerns con ON ca.concern_id = con.id";
        $accParams = [];
        if ($cid) {
            $sqlAcc .= " WHERE ca.concern_id = ?";
            $accParams[] = $cid;
        }
        $sqlAcc .= " ORDER BY ca.id ASC";
        $accounts = DB::fetchAll($sqlAcc, $accParams);

        $sqlTx = "SELECT ct.*, ca.name AS account_name, u.name AS user_name, con.name AS concern_name
                  FROM cash_transactions ct
                  JOIN cash_accounts ca ON ct.account_id = ca.id
                  LEFT JOIN concerns con ON ct.concern_id = con.id
                  LEFT JOIN users u ON ct.created_by = u.id";
        $txParams = [];
        if ($cid) {
            $sqlTx .= " WHERE ct.concern_id = ?";
            $txParams[] = $cid;
        }
        $sqlTx .= " ORDER BY ct.id DESC LIMIT 20";
        $accountTransactions = DB::fetchAll($sqlTx, $txParams);

        $totalCashInHand = array_reduce($accounts, fn($sum, $a) => $sum + $a['balance'], 0);
        $runningByAccount = [];
        foreach ($accounts as $accRow) {
            $runningByAccount[(int)$accRow['id']] = (float)$accRow['balance'];
        }
        foreach ($feed as &$feedRow) {
            $accId = (int)($feedRow['account_id'] ?? 0);
            $amt = (float)($feedRow['amount'] ?? 0);
            $currentAccBal = $runningByAccount[$accId] ?? 0.0;
            $feedRow['balance_after'] = $currentAccBal;
            $feedRow['balance_before'] = ($feedRow['type'] ?? '') === 'credit'
                ? ($currentAccBal - $amt)
                : ($currentAccBal + $amt);
            $runningByAccount[$accId] = $feedRow['balance_before'];
        }
        unset($feedRow);
        $pettyCashAvailable = array_reduce(
            $accounts,
            fn($sum, $a) => $sum + (in_array(strtolower((string)($a['account_type'] ?? '')), ['cash', 'petty_cash'], true) ? (float)$a['balance'] : 0.0),
            0.0
        );
        $bankOnlineAvailable = array_reduce(
            $accounts,
            fn($sum, $a) => $sum + (!in_array(strtolower((string)($a['account_type'] ?? '')), ['cash', 'petty_cash'], true) ? (float)$a['balance'] : 0.0),
            0.0
        );

        // C. Cashier Shift Register Management
        $activeShift = null;
        $shiftInflows = 0.00;
        $shiftOutflows = 0.00;
        $shiftExpectedFloat = 0.00;
        $prevClosedShift = null;
        $shiftsHistory = [];

        $shiftConcernFilter = $cid ?: (
            Auth::isSuperAdmin()
                ? (int)($_GET['concern_id'] ?? $_GET['coin_concern_id'] ?? Auth::superAdminSelectedConcernId() ?? 0)
                : 0
        );
        if ($shiftConcernFilter > 0) {
            $activeShift = DB::fetch(
                "SELECT cs.*, u.name as opener_name, COALESCE(u.name, 'System Administrator') AS cashier_name, con.name as concern_name 
                 FROM cashier_shifts cs 
                 LEFT JOIN users u ON cs.user_id = u.id 
                 LEFT JOIN concerns con ON cs.concern_id = con.id 
                 WHERE cs.concern_id = ? AND cs.status = 'open' 
                 ORDER BY cs.id DESC LIMIT 1",
                [$shiftConcernFilter]
            );

            $prevClosedShift = DB::fetch(
                "SELECT * FROM cashier_shifts 
                 WHERE concern_id = ? AND status = 'closed' 
                 ORDER BY id DESC LIMIT 1",
                [$shiftConcernFilter]
            );

            $shiftsHistory = DB::fetchAll(
                "SELECT cs.*, u.name as cashier_user_name, COALESCE(u.name, 'System Administrator') AS cashier_name, con.name as concern_name,
                        (SELECT previous_shift.closing_float
                         FROM cashier_shifts previous_shift
                         WHERE previous_shift.concern_id = cs.concern_id
                           AND previous_shift.status = 'closed'
                           AND previous_shift.closing_float IS NOT NULL
                           AND previous_shift.id < cs.id
                         ORDER BY previous_shift.id DESC
                         LIMIT 1) AS last_close_amount
                 FROM cashier_shifts cs 
                 LEFT JOIN users u ON cs.user_id = u.id 
                 LEFT JOIN concerns con ON cs.concern_id = con.id 
                 WHERE cs.concern_id = ? 
                 ORDER BY cs.id DESC LIMIT 20",
                [$shiftConcernFilter]
            );
        } else {
            // Super Admin consolidated view
            $activeShift = DB::fetch(
                "SELECT cs.*, u.name as opener_name, COALESCE(u.name, 'System Administrator') AS cashier_name, con.name as concern_name 
                 FROM cashier_shifts cs 
                 LEFT JOIN users u ON cs.user_id = u.id 
                 LEFT JOIN concerns con ON cs.concern_id = con.id 
                 WHERE cs.status = 'open' 
                 ORDER BY cs.id DESC LIMIT 1"
            );
            $prevClosedShift = DB::fetch(
                "SELECT * FROM cashier_shifts 
                 WHERE status = 'closed' 
                 ORDER BY id DESC LIMIT 1"
            );
            $shiftsHistory = DB::fetchAll(
                "SELECT cs.*, u.name as cashier_user_name, COALESCE(u.name, 'System Administrator') AS cashier_name, con.name as concern_name,
                        (SELECT previous_shift.closing_float
                         FROM cashier_shifts previous_shift
                         WHERE previous_shift.concern_id = cs.concern_id
                           AND previous_shift.status = 'closed'
                           AND previous_shift.closing_float IS NOT NULL
                           AND previous_shift.id < cs.id
                         ORDER BY previous_shift.id DESC
                         LIMIT 1) AS last_close_amount
                 FROM cashier_shifts cs 
                 LEFT JOIN users u ON cs.user_id = u.id 
                 LEFT JOIN concerns con ON cs.concern_id = con.id 
                 ORDER BY cs.id DESC LIMIT 20"
            );
        }

        if ($activeShift) {
            $shiftCid = (int)$activeShift['concern_id'];
            $shiftInflows = (float)DB::fetchValue(
                "SELECT COALESCE(SUM(ct.amount), 0)
                 FROM cash_transactions ct
                 JOIN cash_accounts ca ON ca.id = ct.account_id
                 WHERE ct.concern_id = ? AND ct.type = 'credit'
                   AND ct.ref_module != 'Shift Register'
                   AND ca.account_type IN ('cash', 'petty_cash')
                   AND NOT (
                       ct.ref_module = 'Billing'
                       AND (ct.description LIKE '%[upi]%'
                            OR ct.description LIKE '%[card]%'
                            OR ct.description LIKE '%[bank_transfer]%')
                   )
                   AND ct.created_at >= ?",
                [$shiftCid, $activeShift['opened_at']]
            );
            $shiftOutflows = (float)DB::fetchValue(
                "SELECT COALESCE(SUM(ct.amount), 0)
                 FROM cash_transactions ct
                 JOIN cash_accounts ca ON ca.id = ct.account_id
                 WHERE ct.concern_id = ? AND ct.type = 'debit'
                   AND ct.ref_module != 'Shift Register'
                   AND ca.account_type IN ('cash', 'petty_cash')
                   AND ct.created_at >= ?",
                [$shiftCid, $activeShift['opened_at']]
            );
            $shiftExpectedFloat = (float)$activeShift['starting_float'] + $shiftInflows - $shiftOutflows;
        }

        if ($cardPeriod === 'shift') {
            if ($activeShift) {
                $shiftCardCid = (int)$activeShift['concern_id'];
                $totalInflow = (float)DB::fetchValue(
                    "SELECT COALESCE(SUM(amount), 0) FROM cash_transactions WHERE concern_id = ? AND type = 'credit' AND ref_module != 'Shift Register' AND created_at >= ?",
                    [$shiftCardCid, $activeShift['opened_at']]
                );
                $cashOnlyInflow = (float)DB::fetchValue(
                    "SELECT COALESCE(SUM(ct.amount), 0)
                     FROM cash_transactions ct
                     JOIN cash_accounts ca ON ca.id = ct.account_id
                     WHERE ct.concern_id = ? AND ct.type = 'credit'
                       AND ct.ref_module != 'Shift Register'
                       AND ca.account_type IN ('cash', 'petty_cash')
                       AND NOT (
                           ct.ref_module = 'Billing'
                           AND (ct.description LIKE '%[upi]%'
                                OR ct.description LIKE '%[card]%'
                                OR ct.description LIKE '%[bank_transfer]%')
                       )
                       AND ct.created_at >= ?",
                    [$shiftCardCid, $activeShift['opened_at']]
                );
                $onlineOnlyInflow = (float)DB::fetchValue(
                    "SELECT COALESCE(SUM(ct.amount), 0)
                     FROM cash_transactions ct
                     JOIN cash_accounts ca ON ca.id = ct.account_id
                     WHERE ct.concern_id = ? AND ct.type = 'credit'
                       AND ct.ref_module != 'Shift Register'
                       AND (
                           ca.account_type NOT IN ('cash', 'petty_cash')
                           OR (
                               ct.ref_module = 'Billing'
                               AND (ct.description LIKE '%[upi]%'
                                    OR ct.description LIKE '%[card]%'
                                    OR ct.description LIKE '%[bank_transfer]%')
                           )
                       )
                       AND ct.created_at >= ?",
                    [$shiftCardCid, $activeShift['opened_at']]
                );
                $totalOutflow = (float)DB::fetchValue(
                    "SELECT COALESCE(SUM(amount), 0) FROM cash_transactions WHERE concern_id = ? AND type = 'debit' AND ref_module != 'Shift Register' AND created_at >= ?",
                    [$shiftCardCid, $activeShift['opened_at']]
                );
                $netFlow = $totalInflow - $totalOutflow;
            } else {
                $totalInflow = 0.00;
                $cashOnlyInflow = 0.00;
                $onlineOnlyInflow = 0.00;
                $totalOutflow = 0.00;
                $netFlow = 0.00;
            }
        }

        $defaultStartingFloat = round($pettyCashAvailable, 2);
        $concernLastClosedFloats = [];
        try {
            $pettyCashRows = DB::fetchAll(
                "SELECT concern_id, COALESCE(SUM(balance), 0) AS petty_cash
                 FROM cash_accounts
                 WHERE account_type IN ('cash', 'petty_cash')
                 GROUP BY concern_id"
            );
            foreach ($pettyCashRows as $pr) {
                $concernLastClosedFloats[(int)$pr['concern_id']] = round((float)$pr['petty_cash'], 2);
            }
        } catch (\Throwable $e) {
        }
        $currentUser = Auth::user();
        $currentCashierName = $currentUser['name'] ?? 'System Administrator';
        $denominationConcernId = $cid
            ?: (int)($_GET['coin_concern_id'] ?? 0)
            ?: (int)($activeShift['concern_id'] ?? 0)
            ?: (int)(Auth::superAdminSelectedConcernId() ?? 0);
        if ($denominationConcernId <= 0) {
            $denominationConcernId = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        }
        if (!$prevClosedShift && $denominationConcernId > 0) {
            $prevClosedShift = DB::fetch(
                "SELECT * FROM cashier_shifts WHERE concern_id = ? AND status = 'closed' ORDER BY id DESC LIMIT 1",
                [$denominationConcernId]
            );
        }
        if ($shiftConcernFilter <= 0 && $denominationConcernId > 0) {
            $defaultStartingFloat = round((float)($concernLastClosedFloats[$denominationConcernId] ?? 0.0), 2);
        }
        $managedCoinDenominations = $denominationConcernId > 0
            ? CashDenominationService::listForConcern($denominationConcernId)
            : [];
        $coinDenominations = $denominationConcernId > 0
            ? CashDenominationService::listForConcern($denominationConcernId, !empty($activeShift))
            : [];
        if ($activeShift && $denominationConcernId === (int)$activeShift['concern_id']) {
            $openingDenominations = json_decode((string)($activeShift['denominations_json'] ?? '{}'), true);
            if (is_array($openingDenominations) && array_key_exists('custom_coins', $openingDenominations) && is_array($openingDenominations['custom_coins'])) {
                $coinDenominations = [];
                foreach ($openingDenominations['custom_coins'] as $coinId => $openingCustomCoin) {
                    $coinId = (int)$coinId;
                    $value = (float)($openingCustomCoin['denomination'] ?? 0);
                    if ($coinId > 0 && $value > 0) {
                        $coinDenominations[] = [
                            'id' => $coinId,
                            'denomination_value' => $value,
                        ];
                    }
                }
            }
            usort($coinDenominations, static fn(array $a, array $b): int => (float)$b['denomination_value'] <=> (float)$a['denomination_value']);
        }

        $shiftVarianceTotal = 0.00;
        $shiftVarianceCount = 0;
        try {
            $varWhere = [];
            $varParams = [];
            if ($cid) {
                $varWhere[] = 'concern_id = ?';
                $varParams[] = $cid;
            }
            if ($cardPeriod === 'shift') {
                if ($activeShift) {
                    $varWhere[] = 'id = ?';
                    $varParams[] = (int)$activeShift['id'];
                } else {
                    $varWhere[] = '1 = 0';
                }
            } else {
                if (!empty($cardDateFrom)) {
                    $varWhere[] = 'DATE(COALESCE(closed_at, opened_at)) >= ?';
                    $varParams[] = $cardDateFrom;
                }
                if (!empty($cardDateTo)) {
                    $varWhere[] = 'DATE(COALESCE(closed_at, opened_at)) <= ?';
                    $varParams[] = $cardDateTo;
                }
            }
            $varSql = "SELECT
                           COALESCE(SUM(variance), 0) AS total_variance,
                           COALESCE(SUM(CASE WHEN ABS(variance) >= 0.01 THEN 1 ELSE 0 END), 0) AS variance_count
                       FROM cashier_shifts"
                    . (!empty($varWhere) ? (' WHERE ' . implode(' AND ', $varWhere)) : '');
            $varRow = DB::fetch($varSql, $varParams);
            $shiftVarianceTotal = round((float)($varRow['total_variance'] ?? 0), 2);
            $shiftVarianceCount = (int)($varRow['variance_count'] ?? 0);
        } catch (\Throwable $e) {
        }

        $shiftDetailsMap = [];
        try {
            $shiftIdsInFeed = [];
            foreach ($feed as $fRow) {
                if (($fRow['ref_module'] ?? '') === 'Shift Register' && (int)($fRow['ref_id'] ?? 0) > 0) {
                    $shiftIdsInFeed[(int)$fRow['ref_id']] = true;
                }
            }
            foreach ($shiftsHistory as $shRow) {
                if ((int)($shRow['id'] ?? 0) > 0) {
                    $shiftIdsInFeed[(int)$shRow['id']] = true;
                }
            }
            if (!empty($shiftIdsInFeed)) {
                $idList = array_keys($shiftIdsInFeed);
                $placeholders = implode(',', array_fill(0, count($idList), '?'));
                $shiftRows = DB::fetchAll(
                    "SELECT cs.*, COALESCE(u.name, 'System Administrator') AS cashier_name
                     FROM cashier_shifts cs
                     LEFT JOIN users u ON cs.user_id = u.id
                     WHERE cs.id IN ({$placeholders})",
                    $idList
                );
                $shiftDenomMap = [];
                try {
                    $denomRows = DB::fetchAll(
                        "SELECT shift_id, phase, denomination_kind, denomination_label, denomination_value, count_qty, amount
                         FROM cashier_shift_denominations
                         WHERE shift_id IN ({$placeholders})
                           AND (count_qty > 0 OR amount > 0)
                         ORDER BY phase ASC, denomination_value DESC, id ASC",
                        $idList
                    );
                    foreach ($denomRows as $dr) {
                        $dSid = (int)$dr['shift_id'];
                        $dPhase = strtoupper((string)($dr['phase'] ?? 'OPEN')) === 'CLOSE' ? 'CLOSE' : 'OPEN';
                        $shiftDenomMap[$dSid][$dPhase][] = [
                            'kind'  => (string)($dr['denomination_kind'] ?? 'NOTE'),
                            'label' => (string)($dr['denomination_label'] ?? ''),
                            'value' => (float)($dr['denomination_value'] ?? 0),
                            'qty'   => (int)($dr['count_qty'] ?? 0),
                            'amount'=> (float)($dr['amount'] ?? 0),
                        ];
                    }
                } catch (\Throwable $e) {
                }

                $parseJsonDenoms = static function (?string $rawJson): array {
                    if (!$rawJson) {
                        return [];
                    }
                    $decoded = json_decode($rawJson, true);
                    if (!is_array($decoded)) {
                        return [];
                    }
                    $items = [];
                    foreach ($decoded as $k => $v) {
                        if ($k === 'total' || $k === 'counted') {
                            continue;
                        }
                        if ($k === 'coins' && is_numeric($v) && (float)$v > 0) {
                            $items[] = ['kind' => 'COINS_LUMP', 'label' => 'Coins', 'value' => 1.0, 'qty' => 1, 'amount' => (float)$v];
                        } elseif ($k === 'coin_denominations' && is_array($v)) {
                            foreach ($v as $cLabel => $cQty) {
                                $q = (int)$cQty;
                                $u = is_numeric($cLabel) ? (float)$cLabel : 0.0;
                                if ($q > 0 && $u > 0) {
                                    $items[] = ['kind' => 'COIN', 'label' => (string)$cLabel, 'value' => $u, 'qty' => $q, 'amount' => round($q * $u, 2)];
                                }
                            }
                        } elseif (is_numeric($k) && is_numeric($v) && (int)$v > 0) {
                            $q = (int)$v;
                            $u = (float)$k;
                            $items[] = ['kind' => 'NOTE', 'label' => (string)$k, 'value' => $u, 'qty' => $q, 'amount' => round($q * $u, 2)];
                        }
                    }
                    usort($items, static fn(array $a, array $b): int => $b['value'] <=> $a['value']);
                    return $items;
                };

                foreach ($shiftRows as $sr) {
                    $sid = (int)$sr['id'];
                    $sCid = (int)$sr['concern_id'];
                    $shiftTxns = DB::fetchAll(
                        "SELECT ct.id, ct.txn_date, ct.created_at, ct.type, ct.amount, ct.ref_module, ct.ref_id, ct.description,
                                ca.name AS account_name, si.invoice_no
                         FROM cash_transactions ct
                         LEFT JOIN cash_accounts ca ON ca.id = ct.account_id
                         LEFT JOIN sales_invoices si ON ct.ref_module = 'Billing' AND ct.ref_id = si.id AND ct.concern_id = si.concern_id
                         WHERE ct.concern_id = ?
                           AND (
                               (ct.created_at >= ? AND ct.created_at <= COALESCE(?, NOW()))
                               OR (ct.ref_module = 'Shift Register' AND ct.ref_id = ?)
                           )
                         ORDER BY ct.created_at ASC, ct.id ASC",
                        [$sCid, $sr['opened_at'], $sr['closed_at'], $sid]
                    );
                    $shiftDetailsMap[$sid] = [
                        'id'                     => $sid,
                        'shift_no'               => (string)($sr['shift_no'] ?? ''),
                        'cashier_name'           => (string)($sr['cashier_name'] ?? 'Cashier'),
                        'status'                 => (string)($sr['status'] ?? 'closed'),
                        'opened_at'              => (string)($sr['opened_at'] ?? ''),
                        'closed_at'              => (string)($sr['closed_at'] ?? ''),
                        'starting_float'         => (float)($sr['starting_float'] ?? 0),
                        'closing_float'          => $sr['closing_float'] !== null ? (float)$sr['closing_float'] : null,
                        'expected_closing_float' => $sr['expected_closing_float'] !== null ? (float)$sr['expected_closing_float'] : null,
                        'variance'               => $sr['variance'] !== null ? (float)$sr['variance'] : 0.0,
                        'variance_reason'        => (string)($sr['variance_reason'] ?? ''),
                        'opening_notes'          => (string)($sr['opening_notes'] ?? ''),
                        'closing_notes'          => (string)($sr['closing_notes'] ?? ''),
                        'opening_denominations'  => !empty($shiftDenomMap[$sid]['OPEN'])
                            ? $shiftDenomMap[$sid]['OPEN']
                            : $parseJsonDenoms($sr['opening_denominations'] ?? null),
                        'closing_denominations'  => !empty($shiftDenomMap[$sid]['CLOSE'])
                            ? $shiftDenomMap[$sid]['CLOSE']
                            : $parseJsonDenoms($sr['closing_denominations'] ?? null),
                        'transactions'           => $shiftTxns,
                    ];
                }
            }
        } catch (\Throwable $e) {
        }

        $this->render('concern/cash_flow', [
            'pageTitle'            => 'Cash & Cash Flow Overview',
            'currentModule'        => 'cash_flow',
            'totalInflow'          => $totalInflow,
            'cashOnlyInflow'       => $cashOnlyInflow,
            'onlineOnlyInflow'     => $onlineOnlyInflow,
            'totalOutflow'         => $totalOutflow,
            'netFlow'              => $netFlow,
            'shiftVarianceTotal'   => $shiftVarianceTotal,
            'shiftVarianceCount'   => $shiftVarianceCount,
            'cardPeriod'           => $cardPeriod,
            'cardDateFrom'         => $cardDateFrom ?? $cardFrom,
            'cardDateTo'           => $cardDateTo ?? $cardTo,
            'feed'                 => $feed,
            'accounts'             => $accounts,
            'accountTransactions'  => $accountTransactions,
            'totalCashInHand'      => $totalCashInHand,
            'pettyCashAvailable'   => $pettyCashAvailable,
            'bankOnlineAvailable'  => $bankOnlineAvailable,
            'activeShift'          => $activeShift,
            'shiftInflows'         => $shiftInflows,
            'shiftOutflows'        => $shiftOutflows,
            'shiftExpectedFloat'   => $shiftExpectedFloat,
            'prevClosedShift'      => $prevClosedShift,
            'defaultStartingFloat' => $defaultStartingFloat,
            'concernLastClosedFloats' => $concernLastClosedFloats,
            'shiftsHistory'        => $shiftsHistory,
            'currentCashierName'   => $currentCashierName,
            'selectedCid'          => $cid,
            'denominationConcernId' => $denominationConcernId,
            'coinDenominations'    => $coinDenominations,
            'managedCoinDenominations' => $managedCoinDenominations,
            'canRecordExpenses'    => $canRecordExpenses,
            'canManageExpenseLedger' => $canManageExpenseLedger,
            'expenseViewData'      => $expenseViewData,
            'shiftDetailsMap'      => $shiftDetailsMap,
        ]);
    }

    private function resolveCoinDenominationConcernId(): ?int {
        $concernId = Auth::concernId();
        if ($concernId) {
            return (int)$concernId;
        }
        if (!Auth::isSuperAdmin()) {
            return null;
        }

        $concernId = (int)($_POST['concern_id'] ?? $_GET['concern_id'] ?? Auth::superAdminSelectedConcernId() ?? 0);
        if ($concernId <= 0 || !DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$concernId])) {
            return null;
        }

        return $concernId;
    }

    private function redirectToCoinDenominations(int $concernId): void {
        $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $concernId);
    }

    public function storeCoinDenomination(): void {
        ModuleGuard::enforce('cash_flow', 'add');
        $this->validateCsrf();
        CashDenominationService::ensureSchema();
        $concernId = $this->resolveCoinDenominationConcernId();
        if (!$concernId) {
            $this->flash('error', 'Choose an active concern before adding a coin denomination.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }

        try {
            CashDenominationService::create($concernId, (string)($_POST['denomination_value'] ?? ''), Auth::id());
            $this->flash('success', 'Custom coin denomination added.');
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirectToCoinDenominations($concernId);
    }

    public function updateCoinDenomination(): void {
        ModuleGuard::enforce('cash_flow', 'edit');
        $this->validateCsrf();
        CashDenominationService::ensureSchema();
        $concernId = $this->resolveCoinDenominationConcernId();
        if (!$concernId) {
            $this->flash('error', 'Choose an active concern before updating a coin denomination.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }

        try {
            CashDenominationService::update(
                $concernId,
                (int)($_POST['id'] ?? 0),
                (string)($_POST['denomination_value'] ?? '')
            );
            $this->flash('success', 'Custom coin denomination updated.');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirectToCoinDenominations($concernId);
    }

    public function deleteCoinDenomination(): void {
        ModuleGuard::enforce('cash_flow', 'delete');
        $this->validateCsrf();
        CashDenominationService::ensureSchema();
        $concernId = $this->resolveCoinDenominationConcernId();
        if (!$concernId) {
            $this->flash('error', 'Choose an active concern before deleting a coin denomination.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }

        try {
            CashDenominationService::delete($concernId, (int)($_POST['id'] ?? 0));
            $this->flash('success', 'Custom coin denomination removed. Existing shift records are preserved.');
        } catch (\RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirectToCoinDenominations($concernId);
    }

    private function parseShiftDenominationCount(string $rawCount): int {
        $rawCount = trim($rawCount);
        if ($rawCount === '') {
            return 0;
        }
        if (preg_match('/^\d+$/D', $rawCount) !== 1 || (float)$rawCount > 100000000) {
            throw new \InvalidArgumentException('Denomination counts must be whole, non-negative numbers within the allowed range.');
        }

        return (int)$rawCount;
    }

    // 4. OPEN CASHIER SHIFT REGISTER
    public function openShift(): void {
        ModuleGuard::enforce('cash_flow', 'add');
        $this->validateCsrf();
        $cid = Auth::concernId();

        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)($_POST['concern_id'] ?? 0) ?: Auth::superAdminSelectedConcernId();
        }

        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        }

        if (!$cid || !DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$cid])) {
            $this->flash('error', 'Please select an active concern before opening a shift.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }

        $cashierName   = trim((string)(Auth::user()['name'] ?? ''));
        if (empty($cashierName)) {
            $cashierName = trim($_POST['cashier_name'] ?? '') ?: 'Cashier';
        }
        $openingNotes  = trim($_POST['opening_notes'] ?? '');
        $isModified    = 0;
        CashDenominationService::ensureSchema();
        $customCoinDenominations = CashDenominationService::listForConcern($cid);
        $noteValues = ['500' => 500, '200' => 200, '100' => 100, '50' => 50, '20' => 20, '10' => 10, '5' => 5];
        $coinValues = [100, 20, 10, 5, 2, 1];
        $denoms = [];
        $coinCounts = [];
        $customCoins = [];
        $denomTotal = 0.0;
        try {
            foreach ($noteValues as $key => $value) {
                $count = $this->parseShiftDenominationCount((string)($_POST['denom_' . $key] ?? ''));
                $denoms[$key] = $count;
                $denomTotal += $count * $value;
            }
            foreach ($coinValues as $value) {
                $count = $this->parseShiftDenominationCount((string)($_POST['denom_coin_' . $value] ?? ''));
                $coinCounts[(string)$value] = $count;
                $denomTotal += $count * $value;
            }
            $postedCustomCoins = is_array($_POST['denom_custom_coin_count'] ?? null) ? $_POST['denom_custom_coin_count'] : [];
            foreach ($customCoinDenominations as $coinDenomination) {
                $coinId = (int)$coinDenomination['id'];
                $count = $this->parseShiftDenominationCount((string)($postedCustomCoins[$coinId] ?? ''));
                $value = (float)$coinDenomination['denomination_value'];
                $customCoins[$coinId] = ['denomination' => $value, 'count' => $count];
                $denomTotal += $count * $value;
            }
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect('/m/cash_flow?coin_concern_id=' . (int)$cid);
            return;
        }
        if (!is_finite($denomTotal) || $denomTotal > 9999999999.99) {
            $this->flash('error', 'Starting denomination total is too large.');
            $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . (int)$cid);
            return;
        }
        $denoms['coins'] = 0.00;
        $denoms['coin_denominations'] = $coinCounts;
        $denoms['custom_coins'] = $customCoins;
        $denomTotal = round($denomTotal, 2);
        $denoms['total'] = $denomTotal;

        $varianceReason = trim($_POST['variance_reason'] ?? '');
        $startingFloat = round($denomTotal, 2);

        DB::beginTransaction();
        try {
            // Lock concern row to serialize concurrent open-shift attempts for this concern
            $lockedConcern = DB::fetch("SELECT id FROM concerns WHERE id = ? AND status = 'active' FOR UPDATE", [$cid]);
            if (!$lockedConcern) {
                DB::rollBack();
                $this->flash('error', 'Please select an active concern before opening a shift.');
                $this->redirect('/m/cash_flow?tab=shift');
                return;
            }

            // Re-check open shift under lock
            $existing = DB::fetch("SELECT id, shift_no FROM cashier_shifts WHERE concern_id = ? AND status = 'open' FOR UPDATE", [$cid]);
            if ($existing) {
                DB::rollBack();
                $this->flash('error', "Shift #{$existing['shift_no']} is already currently OPEN. Please close it first before opening a new shift.");
                $this->redirect('/m/cash_flow?coin_concern_id=' . (int)$cid);
                return;
            }

            // Lock and read cash/petty-cash accounts to compute opening variance atomically
            $lockedCashAccounts = DB::fetchAll(
                "SELECT id, balance FROM cash_accounts WHERE concern_id = ? AND account_type IN ('cash', 'petty_cash') ORDER BY id ASC FOR UPDATE",
                [$cid]
            );
            $pettyCashAvailable = 0.0;
            foreach ($lockedCashAccounts as $lca) {
                $pettyCashAvailable += (float)$lca['balance'];
            }
            $pettyCashAvailable = round($pettyCashAvailable, 2);

            $variance = round($denomTotal - $pettyCashAvailable, 2);
            if (abs($variance) >= 0.01 && $varianceReason === '') {
                DB::rollBack();
                $this->flash('error', 'Please specify the reason for the cash float mismatch before starting the shift.');
                $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . (int)$cid);
                return;
            }
            if (abs($variance) >= 0.01 && !empty($varianceReason)) {
                $notesSuffix = " [Mismatch Variance: " . ($variance > 0 ? "+₹" : "-₹") . number_format(abs($variance), 2) . " | Reason: {$varianceReason}]";
                $openingNotes = $openingNotes ? ($openingNotes . $notesSuffix) : ltrim($notesSuffix);
            }

            $shiftNo = \App\Services\DocumentNumberService::generate('SHIFT', $cid, 'SHF');

            DB::query(
                "INSERT INTO cashier_shifts (concern_id, user_id, shift_no, opening_notes, starting_float, is_float_modified, denominations_json, variance, variance_reason, status, opened_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', NOW())",
                [$cid, Auth::id(), $shiftNo, $openingNotes, $startingFloat, $isModified, json_encode($denoms), $variance, $varianceReason]
            );

            $shiftId = (int)DB::lastInsertId();
            \App\Services\CashDenominationService::syncShiftDenominations($shiftId, 'OPEN', $denoms);

            if (abs($variance) >= 0.01) {
                if (!empty($lockedCashAccounts)) {
                    $cashAccountId = (int)$lockedCashAccounts[0]['id'];
                } else {
                    $fallbackAcc = DB::fetch("SELECT id FROM cash_accounts WHERE concern_id = ? ORDER BY id ASC LIMIT 1 FOR UPDATE", [$cid]);
                    if ($fallbackAcc) {
                        $cashAccountId = (int)$fallbackAcc['id'];
                    } else {
                        DB::query(
                            "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                             VALUES (?, 'Cashier Till Drawer', 'cash', 'TILL-MAIN', 0.00, 'active', NOW())",
                            [$cid]
                        );
                        $cashAccountId = (int)DB::lastInsertId();
                    }
                }

                $alreadyAdjusted = DB::fetch(
                    "SELECT id FROM cash_transactions
                     WHERE concern_id = ? AND ref_module = 'Shift Register' AND ref_id = ? AND description LIKE 'Shift #%Opening Variance Adjustment%'
                     LIMIT 1",
                    [$cid, $shiftId]
                );
                if (!$alreadyAdjusted) {
                    $txType = $variance > 0 ? 'credit' : 'debit';
                    $txAmount = abs($variance);
                    $txDesc = "Shift #{$shiftNo} Opening Variance Adjustment ({$varianceReason})";

                    CashService::postTransaction(
                        $cid,
                        $cashAccountId,
                        date('Y-m-d'),
                        $txType,
                        $txAmount,
                        'Shift Register',
                        $shiftId,
                        $txDesc,
                        Auth::id()
                    );
                }
            }

            \App\Services\AuditLog::log('SHIFT_OPEN', 'cashier_shifts', $shiftId, null, [
                'shift_no'           => $shiftNo,
                'cashier'            => $cashierName,
                'starting_float'     => $startingFloat,
                'denom_total'        => $denomTotal,
                'petty_cash_before'  => $pettyCashAvailable,
                'variance'           => $variance,
                'variance_reason'    => $varianceReason,
                'adjustment_posted'  => abs($variance) >= 0.01,
            ]);

            DB::commit();

            $adjMsg = abs($variance) >= 0.01
                ? (" Opening Variance Adjustment: " . ($variance > 0 ? "+₹" : "-₹") . number_format(abs($variance), 2) . ".")
                : "";
            $this->flash('success', "Cashier Shift '{$shiftNo}' opened successfully for {$cashierName} with starting cash float of ₹" . number_format($startingFloat, 2) . "!{$adjMsg} Till drawer is now OPEN.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', "Failed to open shift register: " . $e->getMessage());
        }

        $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . (int)$cid);
    }

    // 5. CLOSE CASHIER SHIFT REGISTER
    public function closeShift(): void {
        ModuleGuard::enforce('cash_flow', 'add');
        $this->validateCsrf();
        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)($_POST['concern_id'] ?? 0) ?: Auth::superAdminSelectedConcernId();
        }

        $activeShift = null;
        if ($cid) {
            $activeShift = DB::fetch(
                "SELECT * FROM cashier_shifts WHERE concern_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1",
                [$cid]
            );
        }
        if (!$activeShift && !$cid && Auth::isSuperAdmin()) {
            $activeShift = DB::fetch(
                "SELECT * FROM cashier_shifts WHERE status = 'open' ORDER BY id DESC LIMIT 1"
            );
        }

        if (!$activeShift) {
            $this->flash('error', 'No open shift register found to close.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }

        $shiftCid = (int)$activeShift['concern_id'];
        $closingNotes = trim($_POST['closing_notes'] ?? '');
        $closingFloatInput = trim((string)($_POST['closing_float'] ?? ''));
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $closingFloatInput) !== 1 || (float)$closingFloatInput > 9999999999.99) {
            $this->flash('error', 'Physical closing cash must be a non-negative amount with no more than two decimal places.');
            $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
            return;
        }
        $closingFloat = round((float)$closingFloatInput);
        $closingVarianceReason = trim($_POST['closing_variance_reason'] ?? '');

        CashDenominationService::ensureSchema();
        $noteValues = ['500' => 500, '200' => 200, '100' => 100, '50' => 50, '20' => 20, '10' => 10, '5' => 5];
        $coinValues = [100, 20, 10, 5, 2, 1];
        $closingDenoms = [];
        $coinCounts = [];
        $customCoins = [];
        $denomTotal = 0.0;
        $hasClosingDenominations = false;
        try {
            foreach ($noteValues as $key => $value) {
                $rawCount = trim((string)($_POST['close_denom_' . $key] ?? ''));
                $hasClosingDenominations = $hasClosingDenominations || $rawCount !== '';
                $count = $this->parseShiftDenominationCount($rawCount);
                $closingDenoms[$key] = $count;
                $denomTotal += $count * $value;
            }
            foreach ($coinValues as $value) {
                $rawCount = trim((string)($_POST['close_denom_coin_' . $value] ?? ''));
                $hasClosingDenominations = $hasClosingDenominations || $rawCount !== '';
                $count = $this->parseShiftDenominationCount($rawCount);
                $coinCounts[(string)$value] = $count;
                $denomTotal += $count * $value;
            }
            $legacyCoins = trim((string)($_POST['close_denom_coins'] ?? ''));
            if ($legacyCoins !== '' && preg_match('/^\d+(?:\.\d{1,2})?$/D', $legacyCoins) !== 1) {
                throw new \InvalidArgumentException('Closing denomination counts must be non-negative numbers.');
            }
            $legacyCoinAmount = (float)($legacyCoins === '' ? 0 : $legacyCoins);
            $hasClosingDenominations = $hasClosingDenominations || $legacyCoins !== '';
            $denomTotal += $legacyCoinAmount;

            $openingDenominations = json_decode((string)($activeShift['denominations_json'] ?? '{}'), true);
            $customCoinMap = [];
            if (is_array($openingDenominations) && array_key_exists('custom_coins', $openingDenominations) && is_array($openingDenominations['custom_coins'])) {
                foreach ($openingDenominations['custom_coins'] as $coinId => $openingCustomCoin) {
                    $coinId = (int)$coinId;
                    $value = (float)($openingCustomCoin['denomination'] ?? 0);
                    if ($coinId > 0 && $value > 0) {
                        $customCoinMap[$coinId] = [
                            'id' => $coinId,
                            'denomination_value' => $value,
                        ];
                    }
                }
            } else {
                foreach (CashDenominationService::listForConcern($shiftCid, true) as $coinDenomination) {
                    $customCoinMap[(int)$coinDenomination['id']] = $coinDenomination;
                }
            }
            $postedCustomCoins = is_array($_POST['close_custom_coin_count'] ?? null) ? $_POST['close_custom_coin_count'] : [];
            foreach ($customCoinMap as $coinId => $coinDenomination) {
                $rawCount = trim((string)($postedCustomCoins[$coinId] ?? ''));
                $hasClosingDenominations = $hasClosingDenominations || $rawCount !== '';
                $count = $this->parseShiftDenominationCount($rawCount);
                $value = (float)$coinDenomination['denomination_value'];
                $customCoins[$coinId] = ['denomination' => $value, 'count' => $count];
                $denomTotal += $count * $value;
            }
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
            return;
        }
        if (!is_finite($denomTotal) || $denomTotal > 9999999999.99) {
            $this->flash('error', 'Closing denomination total is too large.');
            $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
            return;
        }
        $closingDenoms['coins'] = $legacyCoinAmount;
        $closingDenoms['coin_denominations'] = $coinCounts;
        $closingDenoms['custom_coins'] = $customCoins;
        $closingDenoms['total'] = round($denomTotal, 2);
        $closingDenoms['counted'] = $hasClosingDenominations;

        // Calculate expected float (excluding opening shift float itself)
        $inflows = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(ct.amount), 0)
             FROM cash_transactions ct
             JOIN cash_accounts ca ON ca.id = ct.account_id
             WHERE ct.concern_id = ? AND ct.type = 'credit'
               AND ct.ref_module != 'Shift Register'
               AND ca.account_type IN ('cash', 'petty_cash')
               AND NOT (
                   ct.ref_module = 'Billing'
                   AND (ct.description LIKE '%[upi]%'
                        OR ct.description LIKE '%[card]%'
                        OR ct.description LIKE '%[bank_transfer]%')
               )
               AND ct.created_at >= ?",
            [$shiftCid, $activeShift['opened_at']]
        );
        $outflows = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(ct.amount), 0)
             FROM cash_transactions ct
             JOIN cash_accounts ca ON ca.id = ct.account_id
             WHERE ct.concern_id = ? AND ct.type = 'debit'
               AND ca.account_type IN ('cash', 'petty_cash')
               AND ct.created_at >= ?",
            [$shiftCid, $activeShift['opened_at']]
        );
        $pettyCashAvailable = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(balance), 0)
             FROM cash_accounts
             WHERE concern_id = ? AND account_type IN ('cash', 'petty_cash')",
            [$shiftCid]
        );
        $expected = round($pettyCashAvailable, 2);
        $closingFloat = round($denomTotal, 2);
        $variance = round($closingFloat - $expected, 2);

        if (abs($variance) >= 0.01 && $closingVarianceReason === '') {
            $this->flash('error', 'Please provide a reason for the closing cash variance.');
            $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
            return;
        }
        if (abs($variance) >= 0.01) {
            $reasonNote = 'Closing float variance reason: ' . $closingVarianceReason;
            $closingNotes = $closingNotes === '' ? $reasonNote : $closingNotes . "\n" . $reasonNote;
        }

        DB::beginTransaction();
        try {
            DB::query(
                "UPDATE cashier_shifts SET 
                    closing_notes = ?,
                    closing_float = ?,
                    closing_denominations_json = ?,
                    expected_closing_float = ?,
                    variance = ?,
                    variance_reason = ?,
                    status = 'closed',
                    closed_at = NOW()
                 WHERE id = ?",
                [$closingNotes, $closingFloat, json_encode($closingDenoms), $expected, $variance, $closingVarianceReason, $activeShift['id']]
            );
            \App\Services\CashDenominationService::syncShiftDenominations((int)$activeShift['id'], 'CLOSE', $closingDenoms);

            if (abs($variance) >= 0.01) {
                $cashAccount = DB::fetch(
                    "SELECT id FROM cash_accounts WHERE concern_id = ? AND account_type IN ('cash', 'petty_cash') ORDER BY id ASC LIMIT 1",
                    [$shiftCid]
                );
                if (!$cashAccount) {
                    $cashAccount = DB::fetch("SELECT id FROM cash_accounts WHERE concern_id = ? ORDER BY id ASC LIMIT 1", [$shiftCid]);
                }
                if (!$cashAccount) {
                    DB::query(
                        "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                         VALUES (?, 'Cashier Till Drawer', 'cash', 'TILL-MAIN', 0.00, 'active', NOW())",
                        [$shiftCid]
                    );
                    $cashAccountId = (int)DB::lastInsertId();
                } else {
                    $cashAccountId = (int)$cashAccount['id'];
                }

                $txType = $variance > 0 ? 'credit' : 'debit';
                $txAmount = abs($variance);
                $txDesc = "Shift #{$activeShift['shift_no']} Closing Variance Adjustment ({$closingVarianceReason})";

                CashService::postTransaction(
                    $shiftCid,
                    $cashAccountId,
                    date('Y-m-d'),
                    $txType,
                    $txAmount,
                    'Shift Register',
                    (int)$activeShift['id'],
                    $txDesc,
                    Auth::id()
                );
            }

            \App\Services\AuditLog::log('SHIFT_CLOSE', 'cashier_shifts', $activeShift['id'], null, [
                'shift_no'      => $activeShift['shift_no'],
                'closing_float' => $closingFloat,
                'expected'      => $expected,
                'variance'      => $variance,
                'variance_reason' => $closingVarianceReason,
                'closing_denominations' => $closingDenoms,
            ]);

            DB::commit();

            $varMsg = abs($variance) < 0.01 ? "Perfect Exact Match!" : ("Variance: " . ($variance > 0 ? "+₹" : "-₹") . number_format(abs($variance), 2));
            $this->flash('success', "Shift '{$activeShift['shift_no']}' closed successfully. {$varMsg}");
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', "Failed to close shift register: " . $e->getMessage());
        }
        $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
    }

    public function updateShiftRecord(): void {
        ModuleGuard::enforce('cash_flow', 'edit');
        $this->validateCsrf();

        $id = (int)($_POST['id'] ?? 0);
        $shift = DB::fetch("SELECT * FROM cashier_shifts WHERE id = ?", [$id]);
        if (!$shift) {
            $this->flash('error', 'Shift record not found.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }
        $cid = Auth::concernId();
        $shiftCid = (int)$shift['concern_id'];
        if ($cid && $shiftCid !== $cid && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized access to this shift record.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }

        $startRaw = trim((string)($_POST['starting_float'] ?? ''));
        $closeRaw = trim((string)($_POST['closing_float'] ?? ''));
        $varRaw   = trim((string)($_POST['variance'] ?? '0'));
        $reason   = trim((string)($_POST['variance_reason'] ?? ''));

        if (!is_numeric($startRaw) || (float)$startRaw < 0 || (float)$startRaw > 9999999999.99) {
            $this->flash('error', 'Please enter a valid non-negative Starting Float.');
            $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
            return;
        }
        $startingFloat = round((float)$startRaw, 2);

        $closingFloat = $shift['closing_float'] !== null ? (float)$shift['closing_float'] : null;
        if ($shift['status'] === 'closed' || $closeRaw !== '') {
            if (!is_numeric($closeRaw) || (float)$closeRaw < 0 || (float)$closeRaw > 9999999999.99) {
                $this->flash('error', 'Please enter a valid non-negative Closing Float.');
                $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
                return;
            }
            $closingFloat = round((float)$closeRaw, 2);
        }

        if (!is_numeric($varRaw) || abs((float)$varRaw) > 9999999999.99) {
            $this->flash('error', 'Please enter a valid Variance amount.');
            $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
            return;
        }
        $variance = round((float)$varRaw, 2);

        DB::query(
            "UPDATE cashier_shifts
             SET starting_float = ?,
                 closing_float = ?,
                 variance = ?,
                 variance_reason = ?
             WHERE id = ?",
            [$startingFloat, $closingFloat, $variance, $reason, $id]
        );

        \App\Services\AuditLog::log('SHIFT_EDIT', 'cashier_shifts', $id, [
            'starting_float'  => $shift['starting_float'],
            'closing_float'   => $shift['closing_float'],
            'variance'        => $shift['variance'],
            'variance_reason' => $shift['variance_reason'],
        ], [
            'starting_float'  => $startingFloat,
            'closing_float'   => $closingFloat,
            'variance'        => $variance,
            'variance_reason' => $reason,
        ]);

        $this->flash('success', "Shift '{$shift['shift_no']}' amounts updated successfully.");
        $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
    }

    public function deleteShiftRecord(): void {
        ModuleGuard::enforce('cash_flow', 'delete');
        $this->validateCsrf();

        $id = (int)($_POST['id'] ?? 0);
        $shift = DB::fetch("SELECT * FROM cashier_shifts WHERE id = ?", [$id]);
        if (!$shift) {
            $this->flash('error', 'Shift record not found.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }
        $cid = Auth::concernId();
        $shiftCid = (int)$shift['concern_id'];
        if ($cid && $shiftCid !== $cid && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized access to this shift record.');
            $this->redirect('/m/cash_flow?tab=shift');
            return;
        }

        DB::beginTransaction();
        try {
            $linkedTxs = DB::fetchAll(
                "SELECT id, account_id, type, amount FROM cash_transactions
                 WHERE concern_id = ? AND ref_module = 'Shift Register' AND ref_id = ?",
                [$shiftCid, $id]
            );
            foreach ($linkedTxs as $ltx) {
                $amt = (float)$ltx['amount'];
                $accId = (int)$ltx['account_id'];
                if ($ltx['type'] === 'credit') {
                    DB::query("UPDATE cash_accounts SET balance = balance - ? WHERE id = ?", [$amt, $accId]);
                } else {
                    DB::query("UPDATE cash_accounts SET balance = balance + ? WHERE id = ?", [$amt, $accId]);
                }
                DB::query("DELETE FROM cash_transactions WHERE id = ?", [(int)$ltx['id']]);
            }

            DB::query("DELETE FROM cashier_shifts WHERE id = ?", [$id]);

            \App\Services\AuditLog::log('SHIFT_DELETE', 'cashier_shifts', $id, [
                'shift_no'       => $shift['shift_no'],
                'starting_float' => $shift['starting_float'],
                'closing_float'  => $shift['closing_float'],
                'variance'       => $shift['variance'],
                'status'         => $shift['status'],
            ], null);

            DB::commit();
            $this->flash('success', "Shift '{$shift['shift_no']}' deleted successfully.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to delete shift record: ' . $e->getMessage());
        }

        $this->redirect('/m/cash_flow?tab=shift&coin_concern_id=' . $shiftCid);
    }

    public function updateLedgerTransaction(): void {
        ModuleGuard::enforce('cash_flow', 'edit');
        $this->validateCsrf();

        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();
        $transaction = DB::fetch("SELECT * FROM cash_transactions WHERE id = ?", [$id]);
        if (!$transaction) {
            $this->flash('error', 'Cash flow record not found.');
            $this->redirect('/m/cash_flow');
            return;
        }
        if ($cid && (int)$transaction['concern_id'] !== $cid && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized access to this cash flow record.');
            $this->redirect('/m/cash_flow');
            return;
        }
        $editableLedgerModules = ['Cash Top-Up', 'Shift Register'];
        if (!in_array($transaction['ref_module'] ?? '', $editableLedgerModules, true)) {
            $this->flash('error', 'This cash flow record is managed by its source module.');
            $this->redirect('/m/cash_flow');
            return;
        }

        $txnDate = trim($_POST['txn_date'] ?? '');
        $amountInput = trim((string)($_POST['amount'] ?? ''));
        $description = trim($_POST['description'] ?? '');
        $amount = (float)$amountInput;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $txnDate)
            || preg_match('/^\d+(?:\.\d{1,2})?$/D', $amountInput) !== 1
            || $amount <= 0
            || $amount > 9999999999.99) {
            $this->flash('error', 'Please provide a valid date and positive amount.');
            $this->redirect('/m/cash_flow');
            return;
        }

        DB::beginTransaction();
        try {
            $oldAccountId = (int)$transaction['account_id'];
            $oldAmount = (float)$transaction['amount'];
            $oldType = $transaction['type'];

            if ($oldType === 'credit') {
                DB::query("UPDATE cash_accounts SET balance = balance - ? WHERE id = ?", [$oldAmount, $oldAccountId]);
            } else {
                DB::query("UPDATE cash_accounts SET balance = balance + ? WHERE id = ?", [$oldAmount, $oldAccountId]);
            }

            DB::query(
                "UPDATE cash_transactions SET txn_date = ?, amount = ?, description = ? WHERE id = ?",
                [$txnDate, $amount, $description, $id]
            );
            if ($oldType === 'credit') {
                DB::query("UPDATE cash_accounts SET balance = balance + ? WHERE id = ?", [$amount, $oldAccountId]);
            } else {
                DB::query("UPDATE cash_accounts SET balance = balance - ? WHERE id = ?", [$amount, $oldAccountId]);
            }

            if (($transaction['ref_module'] ?? '') === 'Shift Register' && (int)$transaction['ref_id'] > 0) {
                if (str_contains((string)($transaction['description'] ?? ''), 'Variance Adjustment')) {
                    $signedVar = $oldType === 'credit' ? $amount : -$amount;
                    DB::query(
                        "UPDATE cashier_shifts SET variance = ? WHERE id = ?",
                        [$signedVar, (int)$transaction['ref_id']]
                    );
                } else {
                    DB::query(
                        "UPDATE cashier_shifts SET starting_float = ?, denominations_json = JSON_SET(COALESCE(denominations_json, '{}'), '$.total', ?) WHERE id = ?",
                        [$amount, $amount, (int)$transaction['ref_id']]
                    );
                }
            }

            DB::commit();
            $this->flash('success', 'Cash flow record updated successfully.');
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to update cash flow record: ' . $e->getMessage());
        }

        $this->redirect('/m/cash_flow');
    }

    public function deleteLedgerTransaction(): void {
        ModuleGuard::enforce('cash_flow', 'delete');
        $this->validateCsrf();

        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();
        $transaction = DB::fetch("SELECT * FROM cash_transactions WHERE id = ?", [$id]);
        if (!$transaction) {
            $this->flash('error', 'Cash flow record not found.');
            $this->redirect('/m/cash_flow');
            return;
        }
        if ($cid && (int)$transaction['concern_id'] !== $cid && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized access to this cash flow record.');
            $this->redirect('/m/cash_flow');
            return;
        }
        $isExpenseModule = in_array($transaction['ref_module'] ?? '', ['Warehouse Expense', 'Expense'], true);
        if ($isExpenseModule) {
            $this->flash('error', 'Expense records must be deleted from the Expense action.');
            $this->redirect('/m/cash_flow');
            return;
        }

        DB::beginTransaction();
        try {
            $amount = (float)$transaction['amount'];
            $accountId = (int)$transaction['account_id'];
            if ($transaction['type'] === 'credit') {
                DB::query("UPDATE cash_accounts SET balance = balance - ? WHERE id = ?", [$amount, $accountId]);
            } else {
                DB::query("UPDATE cash_accounts SET balance = balance + ? WHERE id = ?", [$amount, $accountId]);
            }
            if (($transaction['ref_module'] ?? '') === 'Shift Register' && (int)$transaction['ref_id'] > 0) {
                if (str_contains((string)($transaction['description'] ?? ''), 'Variance Adjustment')) {
                    DB::query(
                        "UPDATE cashier_shifts SET variance = 0.00 WHERE id = ?",
                        [(int)$transaction['ref_id']]
                    );
                } else {
                    DB::query(
                        "UPDATE cashier_shifts SET starting_float = 0.00, denominations_json = JSON_SET(COALESCE(denominations_json, '{}'), '$.total', 0) WHERE id = ?",
                        [(int)$transaction['ref_id']]
                    );
                }
            }
            DB::query("DELETE FROM cash_transactions WHERE id = ?", [$id]);
            \App\Services\AuditLog::log('LEDGER_DELETE', 'cash_transactions', $id, [
                'concern_id'  => $transaction['concern_id'],
                'account_id'  => $accountId,
                'type'        => $transaction['type'],
                'amount'      => $amount,
                'ref_module'  => $transaction['ref_module'],
                'ref_id'      => $transaction['ref_id'],
                'description' => $transaction['description'],
            ], null);
            DB::commit();
            $this->flash('success', 'Cash flow record deleted and account balance reversed.');
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete cash flow record: ' . $e->getMessage());
        }

        $this->redirect('/m/cash_flow');
    }

    public function cashTopUp(): void {
        ModuleGuard::enforce('cash_flow', 'add');
        $this->validateCsrf();

        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);
        $amountInput = trim((string)($_POST['amount'] ?? ''));
        $source = trim($_POST['source'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        $amount = (float)$amountInput;

        if (!$cid) {
            $this->flash('error', 'Please choose a concern before adding cash to the drawer.');
            $this->redirect('/m/cash_flow');
            return;
        }

        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $amountInput) !== 1 || !is_finite($amount) || $amount <= 0 || $amount > 9999999999.99) {
            $this->flash('error', 'Top-up amount must be greater than zero and have no more than two decimal places.');
            $this->redirect('/m/cash_flow');
            return;
        }

        if ($source === '') {
            $this->flash('error', 'Please enter who provided the cash top-up.');
            $this->redirect('/m/cash_flow');
            return;
        }

        DB::beginTransaction();
        try {
            $activeShift = DB::fetch(
                "SELECT id, shift_no FROM cashier_shifts WHERE concern_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1 FOR UPDATE",
                [$cid]
            );
            if (!$activeShift) {
                throw new Exception('Cash top-up is only available while a cashier shift is open.');
            }

            $cashAccount = DB::fetch(
                "SELECT id FROM cash_accounts
                 WHERE concern_id = ? AND status = 'active' AND account_type IN ('cash', 'petty_cash')
                 ORDER BY CASE account_type WHEN 'cash' THEN 0 ELSE 1 END, id ASC
                 LIMIT 1 FOR UPDATE",
                [$cid]
            );

            if (!$cashAccount) {
                DB::query(
                    "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                     VALUES (?, 'Cashier Till Drawer', 'cash', 'TILL-MAIN', 0.00, 'active', NOW())",
                    [$cid]
                );
                $cashAccountId = (int)DB::lastInsertId();
            } else {
                $cashAccountId = (int)$cashAccount['id'];
            }

            $description = "Cash top-up from {$source}";
            if ($reason !== '') {
                $description .= ": {$reason}";
            }

            CashService::postTransaction(
                $cid,
                $cashAccountId,
                date('Y-m-d'),
                'credit',
                $amount,
                'Cash Top-Up',
                (int)$activeShift['id'],
                $description,
                Auth::id()
            );

            \App\Services\AuditLog::log(
                'CASH_TOP_UP',
                'cash_transactions',
                (int)DB::lastInsertId(),
                null,
                [
                    'concern_id' => $cid,
                    'shift_no' => $activeShift['shift_no'],
                    'amount' => $amount,
                    'source' => $source,
                    'reason' => $reason,
                ]
            );

            DB::commit();
            $this->flash('success', '₹' . number_format($amount, 2) . ' cash top-up added to the till drawer.');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to add cash top-up: ' . $e->getMessage());
        }

        $this->redirect('/m/cash_flow');
    }

    // 6. EXPORT CASH & CASH FLOW (Excel, PDF, CSV)
    public function exportCashFlow(): void {
        $cid = Auth::concernId();
        $format     = strtolower(trim($_GET['format'] ?? 'excel'));
        $period     = trim($_GET['period'] ?? 'all');
        $singleDate = trim($_GET['single_date'] ?? '');
        $fromDate   = trim($_GET['from_date'] ?? '');
        $toDate     = trim($_GET['to_date'] ?? '');

        $range = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT ct.*, ca.name AS account_name, ca.account_type, u.name AS user_name, con.name AS concern_name,
                       e.payment_mode AS expense_payment_mode,
                       si.payment_method AS billing_payment_method
                FROM cash_transactions ct
                JOIN cash_accounts ca ON ct.account_id = ca.id
                LEFT JOIN concerns con ON ct.concern_id = con.id
                LEFT JOIN users u ON ct.created_by = u.id
                LEFT JOIN expenses e ON ct.ref_id = e.id AND ct.ref_module IN ('Warehouse Expense', 'Expense')
                LEFT JOIN sales_invoices si ON ct.ref_module = 'Billing' AND ct.ref_id = si.id AND ct.concern_id = si.concern_id
                WHERE 1=1";
        $params = [];

        if ($cid) {
            $sql .= " AND ct.concern_id = ?";
            $params[] = $cid;
        }

        if (!empty($range['start_date']) && !empty($range['end_date'])) {
            $sql .= " AND ct.txn_date >= ? AND ct.txn_date <= ?";
            $params[] = $range['start_date'];
            $params[] = $range['end_date'];
        }
        $extraWhere = [];
        \App\Services\ExportService::applySearchFilter($extraWhere, $params, ['ca.name', 'ct.ref_module', 'ct.description']);
        \App\Services\ExportService::applyExactFilter($extraWhere, $params, 'type', 'ct.type');
        $streamFilter = strtolower(trim((string)($_GET['stream'] ?? '')));
        if ($streamFilter !== '') {
            if ($streamFilter === 'expense') {
                $extraWhere[] = "ct.ref_module IN ('Warehouse Expense', 'Expense')";
            } else {
                $extraWhere[] = "LOWER(ct.ref_module) = ?";
                $params[] = $streamFilter;
            }
        }
        $dirFilter = strtolower(trim((string)($_GET['direction'] ?? '')));
        if ($dirFilter === 'inflow') {
            $extraWhere[] = "ct.type = 'credit'";
        } elseif ($dirFilter === 'outflow') {
            $extraWhere[] = "ct.type = 'debit'";
        }
        $cardPeriodExport = strtolower(trim((string)($_GET['card_period'] ?? '')));
        if ($period === 'all' && $cardPeriodExport !== '' && $cardPeriodExport !== 'all') {
            if ($cardPeriodExport === 'today') {
                $extraWhere[] = "DATE(ct.txn_date) = ?";
                $params[] = date('Y-m-d');
            } elseif ($cardPeriodExport === 'week') {
                $extraWhere[] = "DATE(ct.txn_date) >= ? AND DATE(ct.txn_date) <= ?";
                $params[] = date('Y-m-d', strtotime('monday this week'));
                $params[] = date('Y-m-d');
            } elseif ($cardPeriodExport === 'month') {
                $extraWhere[] = "DATE(ct.txn_date) >= ? AND DATE(ct.txn_date) <= ?";
                $params[] = date('Y-m-01');
                $params[] = date('Y-m-t');
            } elseif ($cardPeriodExport === 'shift') {
                $openShiftRow = $cid
                    ? DB::fetch("SELECT concern_id, opened_at FROM cashier_shifts WHERE concern_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$cid])
                    : DB::fetch("SELECT concern_id, opened_at FROM cashier_shifts WHERE status = 'open' ORDER BY id DESC LIMIT 1");
                if ($openShiftRow) {
                    $extraWhere[] = "ct.concern_id = ? AND ct.created_at >= ? AND ct.ref_module != 'Shift Register'";
                    $params[] = (int)$openShiftRow['concern_id'];
                    $params[] = $openShiftRow['opened_at'];
                } else {
                    $extraWhere[] = "1 = 0";
                }
            }
        }
        if (!empty($extraWhere)) {
            $sql .= " AND " . implode(" AND ", $extraWhere);
        }

        $sql .= " ORDER BY ct.txn_date DESC, ct.id DESC";
        $transactions = DB::fetchAll($sql, $params);

        // Compute exact per-account Before/After running balances from live account balances
        $accSql = "SELECT id, account_type, balance FROM cash_accounts";
        $accParams = [];
        if ($cid) {
            $accSql .= " WHERE concern_id = ?";
            $accParams[] = $cid;
        }
        $exportAccounts = DB::fetchAll($accSql, $accParams);
        $runningExportByAcc = [];
        $pettyCashTally = 0.00;
        $bankOnlineTally = 0.00;
        foreach ($exportAccounts as $ea) {
            $accBal = (float)$ea['balance'];
            $runningExportByAcc[(int)$ea['id']] = $accBal;
            if (in_array(strtolower((string)($ea['account_type'] ?? '')), ['cash', 'petty_cash'], true)) {
                $pettyCashTally += $accBal;
            } else {
                $bankOnlineTally += $accBal;
            }
        }
        $totalLiquidTally = $pettyCashTally + $bankOnlineTally;

        // Walk all transactions for the concern(s) newest->oldest so date-filtered exports keep exact historical balances
        $allTxSql = "SELECT id, account_id, type, amount FROM cash_transactions" . ($cid ? " WHERE concern_id = ?" : "") . " ORDER BY txn_date DESC, id DESC";
        $allTxRows = DB::fetchAll($allTxSql, $cid ? [$cid] : []);
        $txBalanceMap = [];
        foreach ($allTxRows as $allTx) {
            $txId = (int)$allTx['id'];
            $accId = (int)$allTx['account_id'];
            $amt = (float)$allTx['amount'];
            $afterBal = $runningExportByAcc[$accId] ?? 0.00;
            $beforeBal = ($allTx['type'] ?? '') === 'credit' ? ($afterBal - $amt) : ($afterBal + $amt);
            $txBalanceMap[$txId] = ['before' => $beforeBal, 'after' => $afterBal];
            $runningExportByAcc[$accId] = $beforeBal;
        }

        $headers = [
            '#', 'Transaction Date', 'Concern', 'Account Name', 'Flow Type', 'Payment / Channel', 'Ref Module', 'Description / Particulars', 'Cash In (+₹)', 'Cash Out (-₹)', 'Before Bal. (₹)', 'After Bal. (₹)', 'Handled By'
        ];

        $paymentModeLabels = [
            'cash' => 'Cash',
            'petty_cash' => 'Petty Cash',
            'upi' => 'UPI / QR',
            'card' => 'Card / POS',
            'bank_transfer' => 'Bank Transfer',
            'bank' => 'Bank',
            'online' => 'Online',
            'cheque' => 'Cheque',
            'split' => 'Cash + UPI',
        ];

        $exportData = [];
        $totalIn = 0.00;
        $totalOut = 0.00;
        $cashInTally = 0.00;
        $cashOutTally = 0.00;
        $onlineInTally = 0.00;
        $onlineOutTally = 0.00;
        $sl = 1;

        foreach ($transactions as $tx) {
            $amt = (float)$tx['amount'];
            $inStr = '-';
            $outStr = '-';
            $accTypeLower = strtolower((string)($tx['account_type'] ?? ''));
            $isCashAccount = in_array($accTypeLower, ['cash', 'petty_cash'], true);

            $payRaw = strtolower(trim((string)($tx['billing_payment_method'] ?? ($tx['expense_payment_mode'] ?? ''))));
            $descLower = strtolower((string)($tx['description'] ?? ''));
            $payLabel = $paymentModeLabels[$payRaw]
                ?? ($payRaw !== '' ? ucwords(str_replace('_', ' ', $payRaw)) : (string)($tx['account_name'] ?? '-'));
            if ($payRaw === 'split' && strpos($descLower, '[split cash]') !== false) {
                $payLabel = 'Cash';
            } elseif ($payRaw === 'split' && strpos($descLower, '[split upi]') !== false) {
                $payLabel = 'UPI / QR';
            }

            if ($tx['type'] === 'credit') {
                $totalIn += $amt;
                if ($isCashAccount && strpos($descLower, '[upi]') === false && strpos($descLower, '[card]') === false && strpos($descLower, '[bank_transfer]') === false) {
                    $cashInTally += $amt;
                } else {
                    $onlineInTally += $amt;
                }
                $inStr = '₹' . number_format($amt, 2);
            } else {
                $totalOut += $amt;
                if ($isCashAccount) {
                    $cashOutTally += $amt;
                } else {
                    $onlineOutTally += $amt;
                }
                $outStr = '₹' . number_format($amt, 2);
            }

            $balEntry = $txBalanceMap[(int)$tx['id']] ?? ['before' => 0.00, 'after' => 0.00];

            $exportData[] = [
                $sl++,
                date('d M Y', strtotime($tx['txn_date'])),
                $tx['concern_name'] ?? 'Primary Enterprise',
                $tx['account_name'],
                strtoupper($tx['type']) === 'CREDIT' ? 'CASH INFLOW' : 'CASH OUTFLOW',
                $payLabel,
                $tx['ref_module'],
                $tx['description'],
                $inStr,
                $outStr,
                '₹' . number_format($balEntry['before'], 2),
                '₹' . number_format($balEntry['after'], 2),
                $tx['user_name'] ?? 'System'
            ];
        }

        $netPosition = $totalIn - $totalOut;
        $totalsRow = [
            'TOTAL TALLY', '', count($exportData) . ' Entries', 'Petty Cash: ₹' . number_format($pettyCashTally, 2), 'NET: ₹' . number_format($netPosition, 2), 'Bank/UPI: ₹' . number_format($bankOnlineTally, 2), '', 'Combined Tally: ₹' . number_format($totalLiquidTally, 2),
            '₹' . number_format($totalIn, 2),
            '₹' . number_format($totalOut, 2),
            '', '', ''
        ];

        $concernName = $cid ? (Auth::concern()['name'] ?? 'Concern') : 'All Concerns (Consolidated)';
        $metadata = [
            'Scope'               => $concernName,
            'Period Scope'        => $range['label'],
            'Generated By'        => Auth::user()['name'] ?? 'Super Administrator',
            'Cash In / Out'       => '+₹' . number_format($cashInTally, 2) . ' / -₹' . number_format($cashOutTally, 2),
            'Online/Bank In/Out'  => '+₹' . number_format($onlineInTally, 2) . ' / -₹' . number_format($onlineOutTally, 2),
            'Net Period Flow'     => ($netPosition >= 0 ? '+₹' : '-₹') . number_format(abs($netPosition), 2),
            'Petty Cash Bal.'     => '₹' . number_format($pettyCashTally, 2),
            'Bank / UPI Bal.'     => '₹' . number_format($bankOnlineTally, 2),
            'Total Liquid Tally'  => '₹' . number_format($totalLiquidTally, 2),
        ];

        $cleanPeriod = preg_replace('/[^a-zA-Z0-9_-]/', '_', $range['period']);
        $filename = 'Cash_Flow_Statement_' . $cleanPeriod . '_' . date('Ymd_His');

        if ($format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            \App\Services\ExportService::downloadExcel($filename, 'Cash & Cash Flow Statement & Ledger', $metadata, $headers, $exportData, $totalsRow);
        } elseif ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Cash & Cash Flow Statement & Ledger', $metadata, $headers, $exportData, $totalsRow);
        } else {
            \App\Services\ExportService::downloadCsv($filename, $headers, $exportData, $totalsRow);
        }
    }
}
