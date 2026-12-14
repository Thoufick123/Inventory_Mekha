<?php
// tests/phase8_regression_suite.php - Isolated Phase 8 Regression & Integration Suite
// Runs against an isolated temporary database (`invento_db_phase8_test`) and cleans up afterward.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Core\Auth;
use App\Core\DB;
use App\Models\Supplier;
use App\Services\BackupService;
use App\Services\DocumentNumberService;
use App\Services\NumberSeries;
use App\Services\RollRegistryService;
use App\Services\StockService;

$passed = 0;
$failed = 0;
$results = [];

function assertTrue(bool $cond, string $name, string $detail = ''): void {
    global $passed, $failed, $results;
    if ($cond) {
        $passed++;
        $results[] = "[PASS] {$name}" . ($detail !== '' ? " ({$detail})" : '');
    } else {
        $failed++;
        $results[] = "[FAIL] {$name}" . ($detail !== '' ? " ({$detail})" : '');
    }
}

$cfg = require __DIR__ . '/../config/db.php';
$dsnBase = "mysql:host={$cfg['host']};port={$cfg['port']};charset={$cfg['charset']}";
$rootPdo = new PDO($dsnBase, $cfg['username'], $cfg['password'], $cfg['options']);
$testDb = 'invento_db_phase8_test';

// Point Env & DB singleton to isolated test DB cleanly via reflection after creating it
$rootPdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
$rootPdo->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$rootPdo->exec("USE `{$testDb}`");

$schemaSql = file_get_contents(__DIR__ . '/../database/schema.sql');
assertTrue($schemaSql !== false && trim($schemaSql) !== '', 'Load schema.sql');
$rootPdo->exec((string)$schemaSql);

// Verify 87 tables created
$tableCount = (int)$rootPdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$testDb}' AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
assertTrue($tableCount === 87, 'Schema import creates all 87 tables', "count={$tableCount}");

// Bind App\Core\DB::$instance to isolated test DB
$testPdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname={$testDb};charset={$cfg['charset']}", $cfg['username'], $cfg['password'], $cfg['options']);
$testPdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
$refDb = new ReflectionClass(DB::class);
$prop = $refDb->getProperty('instance');
$prop->setAccessible(true);
$prop->setValue(null, $testPdo);

// Mark SchemaGuard keys ready in memory? No, tables exist cleanly!
try {
    // Seed 2 tenants, roles, users, categories, variants, suppliers, customers
    DB::query("INSERT INTO concerns (id, code, name, status) VALUES (1, 'CON-A', 'Tenant Alpha', 'active'), (2, 'CON-B', 'Tenant Beta', 'active')");
    DB::query("INSERT INTO roles (id, concern_id, name, status) VALUES (1, 1, 'Manager', 'active'), (2, 2, 'Cashier', 'active')");
    DB::query("INSERT INTO modules (id, code, name, sort_order, group_name, is_super_admin_only) VALUES (1, 'pos_billing', 'POS Billing', 1, 'SALES', 0), (2, 'admin_dashboard', 'Admin Dashboard', 2, 'ADMIN', 1)");
    DB::query("INSERT INTO role_permissions (role_id, module_id, can_view, can_add, can_edit, can_delete) VALUES (1, 1, 1, 1, 1, 0), (2, 1, 1, 0, 0, 0)");
    DB::query("INSERT INTO users (id, concern_id, role_id, name, email, password_hash, status) VALUES (1, 1, 1, 'Alice', 'alice@test.local', 'x', 'active'), (2, 2, 2, 'Bob', 'bob@test.local', 'x', 'active')");

    DB::query("INSERT INTO categories (id, concern_id, name, status) VALUES (1, 1, 'Apparel', 'active'), (2, 2, 'Apparel', 'active')");
    DB::query("INSERT INTO variants (id, concern_id, category_id, product_code, name, cost_price, price, mrp, status) VALUES
        (1, 1, 1, 'SKU-A1', 'Alpha Shirt M', 200.00, 500.00, 600.00, 'active'),
        (2, 1, 1, 'SKU-A2', 'Alpha Pant L', 300.00, 700.00, 800.00, 'active'),
        (3, 2, 2, 'SKU-B1', 'Beta Tee S', 150.00, 400.00, 500.00, 'active')");
    DB::query("INSERT INTO suppliers (id, concern_id, name, status) VALUES (1, 1, 'Sup Alpha', 'active'), (2, 2, 'Sup Beta', 'active')");
    DB::query("INSERT INTO customers (id, concern_id, code, name, phone, status) VALUES (1, 1, 'CUST-1', 'Cust Alpha', '9000000001', 'active'), (2, 2, 'CUST-2', 'Cust Beta', '9000000002', 'active')");

    // 1. Auth & Role Permissions check
    Auth::startSession();
    $_SESSION['user'] = ['id' => 1, 'concern_id' => 1, 'role_id' => 1, 'name' => 'Alice'];
    $_SESSION['enabled_modules'] = ['pos_billing'];
    $_SESSION['user_permissions'] = ['pos_billing' => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0, 'edit_price' => 0]];
    assertTrue(
        Auth::id() === 1 && Auth::concernId() === 1 && !Auth::isSuperAdmin()
        && Auth::can('pos_billing', 'add') && !Auth::can('pos_billing', 'delete') && !Auth::can('admin_dashboard', 'view'),
        'Auth tenant & role permission isolation'
    );
    $supplierModel = new Supplier();
    assertTrue(
        count($supplierModel->all('id ASC')) === 2
        && (int)($supplierModel->find(2)['concern_id'] ?? 0) === 2,
        'Supplier master is globally visible across concerns'
    );

    // 2. StockService::move(), cross-tenant isolation, negative prevention & CHECK constraint
    $newQty1 = StockService::move(1, 1, 'Main Store', 10.0, 0.0, 'Inward', 101, 'Initial stock', 1);
    $newQty2 = StockService::move(1, 2, 'Main Store', 5.0, 0.0, 'Inward', 101, 'Initial stock', 1);
    assertTrue($newQty1 === 10.0 && $newQty2 === 5.0, 'StockService::move() credits stocks and ledger');

    $crossTenantBlocked = false;
    try {
        StockService::move(2, 1, 'Main Store', 1.0, 0.0, 'Inward', 102, 'Cross tenant attempt', 2);
    } catch (\Throwable $e) {
        $crossTenantBlocked = str_contains($e->getMessage(), 'does not belong to concern');
    }
    assertTrue($crossTenantBlocked, 'Multi-tenant StockService rejects cross-concern variant');

    $negBlocked = false;
    try {
        StockService::move(1, 1, 'Main Store', 0.0, 25.0, 'Billing', 201, 'Oversell attempt', 1);
    } catch (\Throwable $e) {
        $negBlocked = str_contains($e->getMessage(), 'Insufficient stock');
    }
    assertTrue($negBlocked, 'StockService::move() blocks negative stock');

    $checkEnforced = false;
    try {
        DB::query("UPDATE stocks SET qty = -5.00 WHERE concern_id = 1 AND variant_id = 1 AND location = 'Main Store'");
    } catch (PDOException $e) {
        $checkEnforced = ((int)($e->errorInfo[1] ?? 0) === 4025);
    }
    assertTrue($checkEnforced, 'MariaDB CHECK (qty >= 0) rejects direct negative stock');

    // 3. StockService::transferBatch() canonical lock ordering & atomicity
    $tRes = StockService::transferBatch(1, [
        ['variant_id' => 2, 'from_location' => 'Main Store', 'to_location' => 'SHOP:1', 'qty' => 2.0],
        ['variant_id' => 1, 'from_location' => 'Main Store', 'to_location' => 'SHOP:1', 'qty' => 3.0],
    ], 'Outward', 301, 'Multi-line transfer', 1);
    assertTrue(count($tRes) === 2 && StockService::getQty(1, 1, 'Main Store') === 7.0 && StockService::getQty(1, 1, 'SHOP:1') === 3.0, 'StockService::transferBatch() atomic double-entry');

    // 4. Two-connection concurrency contention test (InnoDB FOR UPDATE serialization)
    $pdo2 = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname={$testDb};charset={$cfg['charset']}", $cfg['username'], $cfg['password'], $cfg['options']);
    $pdo2->exec("SET innodb_lock_wait_timeout = 2");
    $testPdo->beginTransaction();
    $lockedRow = DB::fetch("SELECT qty FROM stocks WHERE concern_id = 1 AND variant_id = 1 AND location = 'Main Store' FOR UPDATE");
    $lockBlocked = false;
    try {
        $pdo2->beginTransaction();
        $pdo2->query("SELECT qty FROM stocks WHERE concern_id = 1 AND variant_id = 1 AND location = 'Main Store' FOR UPDATE")->fetch();
        $pdo2->commit();
    } catch (PDOException $e) {
        $pdo2->rollBack();
        $lockBlocked = ((int)($e->errorInfo[1] ?? 0) === 1205);
    }
    $testPdo->commit();
    assertTrue($lockedRow !== null && $lockBlocked, 'Concurrent FOR UPDATE lock contention properly serializes competing sessions');

    // 5. DB::transaction() full-transaction deadlock retry (SQLSTATE 40001 / 1213)
    $retryCount = 0;
    $retryOut = DB::transaction(function () use (&$retryCount): string {
        $retryCount++;
        if ($retryCount < 3) {
            $ex = new PDOException('Deadlock', 0);
            $ex->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];
            throw $ex;
        }
        return 'OK';
    }, 3, 5);
    assertTrue($retryCount === 3 && $retryOut === 'OK', 'DB::transaction() retries full closure on SQLSTATE 40001 / 1213');

    // 6. Document sequence locking & Duplicate document prevention (per concern_id)
    $inv1 = NumberSeries::getNext(1, 'INVOICE');
    $inv2 = NumberSeries::getNext(1, 'INVOICE');
    assertTrue($inv1 !== $inv2, 'NumberSeries::getNext() generates distinct sequential invoice numbers', "{$inv1}, {$inv2}");

    DB::query("INSERT INTO sales_invoices (concern_id, invoice_no, customer_id, invoice_date, total_amount, net_amount, payment_status) VALUES (1, ?, 1, '2026-12-08', 100, 100, 'paid')", [$inv1]);
    $dupBlocked = false;
    try {
        DB::query("INSERT INTO sales_invoices (concern_id, invoice_no, customer_id, invoice_date, total_amount, net_amount, payment_status) VALUES (1, ?, 1, '2026-12-08', 100, 100, 'paid')", [$inv1]);
    } catch (PDOException $e) {
        $dupBlocked = ((int)($e->errorInfo[1] ?? 0) === 1062);
    }
    assertTrue($dupBlocked, 'UNIQUE uq_si_concern_invoice_no blocks duplicate invoice_no in same concern');

    // Same invoice_no in Concern 2 is allowed (tenant isolation)
    DB::query("INSERT INTO sales_invoices (concern_id, invoice_no, customer_id, invoice_date, total_amount, net_amount, payment_status) VALUES (2, ?, 2, '2026-12-08', 100, 100, 'paid')", [$inv1]);
    assertTrue(true, 'Multi-tenant invoice_no allows independent sequences across concerns');

    // 7. Purchase, RollRegistry incremental sync, and Tenant isolation
    $billNo = NumberSeries::getNext(1, 'PO');
    DB::query("INSERT INTO purchase_bills (id, concern_id, bill_no, supplier_id, bill_date, total_amount, net_amount, payment_status, inward_status) VALUES (1, 1, ?, 1, '2026-12-08', 5000, 5000, 'paid', 'completed')", [$billNo]);
    DB::query("INSERT INTO purchase_bill_items (id, concern_id, purchase_bill_id, section_type, item_name, color, pattern, qty, rq_qty, net_weight, unit, unit_price, total_price, inward_status, purchase_date) VALUES
        (1, 1, 1, 'rolls', 'Floral Print', 'RED', 'FLORAL', 4.00, 1.00, 10.00, 'Rolls', 1250.00, 5000.00, 'completed', '2026-12-08')");
    RollRegistryService::syncForBill(1, 1);
    $specsA = RollRegistryService::getConsolidatedStock(1);
    $specsB = RollRegistryService::getConsolidatedStock(2);
    assertTrue(count($specsA) === 1 && (float)$specsA[0]['qty'] === 4.0 && count($specsB) === 0, 'RollRegistryService incremental sync & concern isolation');

    // 8. Expenses FK to expense_categories
    DB::query("INSERT INTO expense_categories (id, concern_id, name, status) VALUES (1, 1, 'Transport', 'active')");
    $expNo = DocumentNumberService::generate('EXPENSE', 1, 'WH-EXP');
    DB::query("INSERT INTO expenses (concern_id, expense_no, expense_date, category, expense_category_id, amount, payment_mode, status) VALUES (1, ?, '2026-12-08', 'Transport', 1, 250.00, 'cash', 'paid')", [$expNo]);
    $expRow = DB::fetch("SELECT expense_category_id FROM expenses WHERE expense_no = ?", [$expNo]);
    assertTrue((int)($expRow['expense_category_id'] ?? 0) === 1, 'expenses.expense_category_id FK links cleanly');

    // 9. BackupService unbuffered streaming export
    $tmpDump = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p8_test_dump_' . uniqid() . '.sql';
    $rm = new ReflectionMethod(BackupService::class, 'exportPurePhp');
    $rm->setAccessible(true);
    $rm->invoke(null, $tmpDump);
    $dumpOk = is_file($tmpDump) && filesize($tmpDump) > 10000;
    if (is_file($tmpDump)) unlink($tmpDump);
    assertTrue($dumpOk, 'BackupService::exportPurePhp() streams valid SQL dump');

    // 10. EXPLAIN verification on key optimized queries
    $expOutw = DB::fetch("EXPLAIN SELECT id, outward_no FROM outwards WHERE destination_concern_id = 1 ORDER BY id DESC");
    $expSi = DB::fetch("EXPLAIN SELECT id, invoice_no FROM sales_invoices WHERE concern_id = 1 AND voided_at IS NULL ORDER BY invoice_date DESC, id DESC LIMIT 20");
    assertTrue(($expOutw['key'] ?? '') === 'idx_outw_dest_concern', 'EXPLAIN outwards(destination_concern_id, id) uses idx_outw_dest_concern', "key=" . ($expOutw['key'] ?? 'NULL'));
    assertTrue(($expSi['key'] ?? '') === 'idx_si_concern_void_date_id', 'EXPLAIN sales_invoices list uses idx_si_concern_void_date_id', "key=" . ($expSi['key'] ?? 'NULL'));
} finally {
    // Cleanup isolated test DB and restore normal connection handle
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
    unset($_SESSION['user']);
}

foreach ($results as $line) {
    fwrite(STDOUT, $line . "\n");
}
fwrite(STDOUT, "SUMMARY: passed={$passed} failed={$failed}\n");
exit($failed > 0 ? 1 : 0);
