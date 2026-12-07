<?php
// tests/ExportCenterEnhancementTest.php

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Core\Auth;
use App\Services\ExportCenterService;

$passed = 0;
$failed = 0;

function check(string $name, callable $fn): void {
    global $passed, $failed;
    try {
        $fn();
        echo "[PASS] {$name}\n";
        $passed++;
    } catch (\Throwable $e) {
        echo "[FAIL] {$name}: " . $e->getMessage() . "\n";
        $failed++;
    }
}

if (!Auth::login('superadmin@invento.com', 'admin123') && !Auth::login('superadmin@invento.com', 'password123')) {
    Auth::startSession();
    $_SESSION['user'] = ['id' => 1, 'name' => 'Master Super Admin', 'concern_id' => null, 'role_id' => 1];
}

check('CSV formula-injection escaping & unformatted numeric decimals', function () {
    if (ExportCenterService::sanitizeCsvCell('=1+1') !== "'=1+1") {
        throw new Exception('Failed to escape leading =');
    }
    if (ExportCenterService::sanitizeCsvCell('+cmd') !== "'+cmd") {
        throw new Exception('Failed to escape leading +');
    }
    if (ExportCenterService::sanitizeCsvCell('@SUM(A1)') !== "'@SUM(A1)") {
        throw new Exception('Failed to escape leading @');
    }
    if (ExportCenterService::sanitizeCsvCell('1234.50') !== '1234.50') {
        throw new Exception('Numeric decimal was altered');
    }
    if (ExportCenterService::sanitizeCsvCell(-42.5) !== '-42.5') {
        throw new Exception('Negative float was altered');
    }
});

check('P/L amount columns format as currency in exports', function () {
    foreach (['UNIT P/L', 'EXPECTED P/L', 'REALIZED P/L'] as $header) {
        if (\App\Core\MoneyFormatter::formatExportCell(1250, $header) !== '₹1,250') {
            throw new Exception("Currency formatting failed for {$header}.");
        }
    }
});

check('Validation rejects empty modules, invalid format, invalid detail_level, and bad dates', function () {
    $res = ExportCenterService::validateExportRequest([
        'format'       => 'invalid',
        'detail_level' => 'BOGUS',
        'period_mode'  => 'custom',
        'from_date'    => '2026-02-30',
        'to_date'      => '2026-02-01',
        'modules'      => [],
    ]);
    if ($res['valid']) {
        throw new Exception('Expected invalid request to fail validation');
    }
    if (count($res['errors']) < 4) {
        throw new Exception('Expected at least 4 validation errors, got: ' . implode(' | ', $res['errors']));
    }
});

check('Validation rejects from_date > to_date', function () {
    $res = ExportCenterService::validateExportRequest([
        'format'       => 'csv',
        'detail_level' => 'SUMMARY',
        'period_mode'  => 'custom',
        'from_date'    => '2026-05-10',
        'to_date'      => '2026-05-01',
        'modules'      => ['stocks'],
    ]);
    if ($res['valid']) {
        throw new Exception('Expected from_date > to_date to fail');
    }
});

check('Validation rejects unauthorized concern and unit IDs', function () {
    $res = ExportCenterService::validateExportRequest([
        'format'       => 'print',
        'detail_level' => 'VARIANT',
        'period_mode'  => 'month',
        'concern_ids'  => [999999],
        'unit_ids'     => [999999],
        'modules'      => ['stocks'],
    ]);
    if ($res['valid']) {
        throw new Exception('Expected unauthorized concern/unit IDs to fail');
    }
});

check('Admin Export Center defaults to the active concern', function () {
    $concerns = Auth::allConcerns();
    if (empty($concerns)) {
        throw new Exception('Expected at least one concern for the scope test.');
    }

    $selectedConcernId = (int)$concerns[0]['id'];
    $originalGet = $_GET;
    $hadSelectedConcern = array_key_exists('super_admin_concern_id', $_SESSION);
    $originalSelectedConcern = $_SESSION['super_admin_concern_id'] ?? null;

    try {
        $_SESSION['super_admin_concern_id'] = $selectedConcernId;
        $_GET = [];
        ob_start();
        (new \App\Controllers\ExportController())->index(true);
        $html = ob_get_clean();

        $checkboxPattern = '/<input type="checkbox"[^>]*name="concern_ids\[\]"[^>]*value="' . $selectedConcernId . '"[^>]*checked/s';
        if (!preg_match($checkboxPattern, $html)) {
            throw new Exception('The active concern was not preselected in the export scope.');
        }

        $concernDataset = ExportCenterService::fetchModuleDataset(
            'admin_concerns',
            date('Y-m-01'),
            date('Y-m-d'),
            [$selectedConcernId]
        );
        if (count($concernDataset['rows']) !== 1) {
            throw new Exception('The selected concern module data was not scoped to the active concern.');
        }
    } finally {
        $_GET = $originalGet;
        if ($hadSelectedConcern) {
            $_SESSION['super_admin_concern_id'] = $originalSelectedConcern;
        } else {
            unset($_SESSION['super_admin_concern_id']);
        }
    }
});

check('Profit and Loss export supports concern and consolidated views', function () {
    $concerns = Auth::allConcerns();
    if (empty($concerns)) {
        throw new Exception('Expected at least one concern for the P&L scope test.');
    }

    $start = date('Y-m-01');
    $end = date('Y-m-d');
    $concern = $concerns[0];
    $concernId = (int)$concern['id'];
    $summary = ExportCenterService::fetchModuleDataset('profit_loss', $start, $end, [$concernId], [], 'SUMMARY');
    if (($summary['headers'][0] ?? '') !== 'BATCH CODE'
        || !in_array('EXPECTED P/L', $summary['headers'], true)
        || !in_array('REALIZED P/L', $summary['headers'], true)
        || !in_array('STATUS', $summary['headers'], true)) {
        throw new Exception('The P&L report is missing its batch-level columns.');
    }
    foreach ($summary['rows'] as $row) {
        if (count($row) !== count($summary['headers'])) {
            throw new Exception('A concern P&L row does not match its headers.');
        }
    }

    $consolidated = ExportCenterService::fetchModuleDataset('profit_loss', $start, $end, [], [], 'SUMMARY');
    if (count($concerns) > 1 && !in_array('CONCERN', $consolidated['headers'], true)) {
        throw new Exception('The consolidated P&L report is missing its concern column.');
    }

    $overview = ExportCenterService::buildLiveReportSummary(['profit_loss'], $start, $end, [$concernId]);
    $hasPercentageCard = false;
    foreach ($overview['cards'] as $card) {
        if (($card['format'] ?? '') === 'percentage') {
            $hasPercentageCard = true;
            break;
        }
    }
    if (!$hasPercentageCard || empty($overview['financial_rows'])) {
        throw new Exception('The P&L preview summary is missing margin or financial totals.');
    }

    $detailed = ExportCenterService::fetchModuleDataset('profit_loss', $start, $end, [$concernId], [], 'DETAILED');
    $printOverview = $overview;
    $printDatasets = [$detailed];
    $printMeta = ExportCenterService::buildScopeMetadata($start, $end, [$concernId], [], 'DETAILED');
    $printTotalRows = count($detailed['rows']);
    $printMaxRows = ExportCenterService::PRINT_MAX_ROWS;
    $printOversized = false;
    ob_start();
    require __DIR__ . '/../app/views/export_center/print.php';
    $printHtml = ob_get_clean();
    if (!preg_match('/Overall Margin<\\/div>\\s*<div class="overview-value">[0-9,.]+%/s', $printHtml)
        || strpos($printHtml, 'Profit and Loss') === false
        || strpos($printHtml, 'profit-loss-table') === false
        || strpos($printHtml, '@page { size: landscape') === false) {
        throw new Exception('The printable P&L preview is missing the margin card or formatted batch table.');
    }
    if (!empty($detailed['note']) && strpos($printHtml, htmlspecialchars($detailed['note'])) === false) {
        throw new Exception('The printable P&L report is missing its cost-data warning.');
    }

    $expenseLine = null;
    $netLine = null;
    $realizedIndex = array_search('REALIZED P/L', $detailed['headers'], true);
    $expectedIndex = array_search('EXPECTED P/L', $detailed['headers'], true);
    foreach ($detailed['rows'] as $row) {
        if (count($row) !== count($detailed['headers'])) {
            throw new Exception('A detailed P&L row does not match its headers.');
        }
        if (($row[0] ?? '') === 'LESS: OPERATING EXPENSES') {
            $expenseLine = $row;
        } elseif (($row[0] ?? '') === 'FINAL NET PROFIT / LOSS') {
            $netLine = $row;
        }
    }
    if ($realizedIndex === false || $expectedIndex === false) {
        throw new Exception('The detailed P&L amount columns are missing.');
    }
    if (($expenseLine !== null && !is_numeric($expenseLine[$realizedIndex]))
        || ($netLine !== null && (!is_numeric($netLine[$expectedIndex]) || !is_numeric($netLine[$realizedIndex])))) {
        throw new Exception('The detailed P&L expense and net-profit totals are misaligned.');
    }
    if (($expenseLine !== null && strpos($printHtml, 'class="pnl-expense-row"') === false)
        || ($netLine !== null && strpos($printHtml, 'class="pnl-net-row"') === false)) {
        throw new Exception('Printable P&L totals are missing their distinct report styling.');
    }
});

check('Live overview uses selected module data scoped to the selected concern', function () {
    $concerns = Auth::allConcerns();
    if (empty($concerns)) {
        throw new Exception('Expected at least one concern for the live overview test.');
    }

    $concernId = (int)$concerns[0]['id'];
    $start = date('Y-m-01');
    $end = date('Y-m-d');
    $moduleKeys = [
        'billing',
        'direct_billing',
        'purchase_billing',
        'purchase_stocks',
        'expense',
        'cutting_wastage',
        'stitching_wastage',
        'qc_stocks',
        'inward',
        'outward',
        'cutting_outwards',
        'return_exchange',
        'stocks',
    ];
    $overview = ExportCenterService::buildLiveReportSummary(
        $moduleKeys,
        $start,
        $end,
        [$concernId]
    );

    $expectedStockQty = (float)\App\Core\DB::fetchValue(
        "SELECT COALESCE(SUM(qty), 0) FROM stocks WHERE concern_id = ?",
        [$concernId]
    );
    $stockRow = null;
    foreach ($overview['operation_rows'] as $row) {
        if ($row['label'] === 'Live stock snapshot') {
            $stockRow = $row;
            break;
        }
    }
    if ($stockRow === null || abs((float)$stockRow['output_qty'] - $expectedStockQty) > 0.01) {
        throw new Exception('Stock overview does not match the selected concern live balance.');
    }

    $expectedSales = (float)\App\Core\DB::fetchValue(
        "SELECT COALESCE(SUM(net_amount), 0)
         FROM sales_invoices
         WHERE concern_id = ? AND invoice_date >= ? AND invoice_date <= ?
           AND voided_at IS NULL AND is_direct_bill IN (0, 1)",
        [$concernId, $start, $end]
    );
    $salesRow = null;
    foreach ($overview['financial_rows'] as $row) {
        if ($row['label'] === 'Sales invoices') {
            $salesRow = $row;
            break;
        }
    }
    if ($salesRow === null || abs((float)$salesRow['amount'] - $expectedSales) > 0.01) {
        throw new Exception('Sales overview does not match selected concern invoices in the date range.');
    }

    if (count($overview['financial_rows']) !== 3 || count($overview['operation_rows']) !== 7) {
        throw new Exception('Overview sections do not match the selected module set.');
    }

    $printOverview = $overview;
    $printDatasets = [];
    $printMeta = ExportCenterService::buildScopeMetadata($start, $end, [$concernId], [], 'SUMMARY');
    $printTotalRows = 0;
    $printMaxRows = ExportCenterService::PRINT_MAX_ROWS;
    $printOversized = false;
    ob_start();
    require __DIR__ . '/../app/views/export_center/print.php';
    $printHtml = ob_get_clean();
    if (strpos($printHtml, 'Live Summary of Selected Modules') === false
        || strpos($printHtml, 'Financial Breakdown') === false
        || strpos($printHtml, 'Production and Stock Overview') === false
        || strpos($printHtml, htmlspecialchars($printMeta['scope'])) === false
    ) {
        throw new Exception('Printable report is missing its concern-scoped dynamic overview.');
    }
});

$specs = ExportCenterService::getModuleQuerySpecs();
$start = date('Y-m-01');
$end = date('Y-m-d');

foreach (array_keys($specs) as $modKey) {
    foreach (['SUMMARY', 'DETAILED', 'VARIANT'] as $lvl) {
        check("Dataset {$modKey} [{$lvl}] executes cleanly with stable headers", function () use ($modKey, $lvl, $start, $end) {
            $ds = ExportCenterService::fetchModuleDataset($modKey, $start, $end, [], [], $lvl);
            if (empty($ds['headers'])) {
                throw new Exception("Empty headers returned for {$modKey} [{$lvl}]");
            }
            if (!is_array($ds['rows'])) {
                throw new Exception("Rows is not an array for {$modKey} [{$lvl}]");
            }
        });
    }
}

check('getModuleCounts aligns with fetchModuleDataset', function () use ($start, $end) {
    $counts = ExportCenterService::getModuleCounts($start, $end, [], [], 'SUMMARY');
    $ds = ExportCenterService::fetchModuleDataset('stocks', $start, $end, [], [], 'SUMMARY');
    if (($counts['stocks'] ?? -1) !== count($ds['rows'])) {
        throw new Exception('Stocks count mismatch between badge and dataset');
    }
});

check('applyColumnFilter returns only selected variant attributes', function () use ($start, $end) {
    $ds = ExportCenterService::fetchModuleDataset('stocks', $start, $end, [], [], 'VARIANT');
    $filtered = ExportCenterService::applyColumnFilter($ds, ['product_code', 'size', 'selling_price']);
    if ($filtered['headers'] !== ['Product Code', 'Size', 'Selling Price']) {
        throw new Exception('Unexpected filtered headers: ' . implode(', ', $filtered['headers']));
    }
});

check('Purchase Stocks exports design values at every detail level', function () use ($start, $end) {
    foreach (['SUMMARY', 'DETAILED', 'VARIANT'] as $level) {
        $dataset = ExportCenterService::fetchModuleDataset('purchase_stocks', $start, $end, [], [], $level);
        $designIndex = array_search('Design', $dataset['headers'], true);
        if ($designIndex === false) {
            throw new Exception("Design column is missing at {$level} detail level.");
        }
        foreach ($dataset['rows'] as $row) {
            if (count($row) !== count($dataset['headers'])) {
                throw new Exception("Purchase Stocks row does not match headers at {$level} level.");
            }
        }
    }

    $patternRow = \App\Core\DB::fetch(
        "SELECT pbi.item_code, pbi.item_name, pbi.pattern
         FROM purchase_bill_items pbi
         JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
         WHERE pb.bill_date >= ? AND pb.bill_date <= ?
           AND NULLIF(TRIM(pbi.pattern), '') IS NOT NULL
           AND NULLIF(TRIM(pbi.design_name), '') IS NULL
         ORDER BY pb.bill_date DESC, pbi.id DESC
         LIMIT 1",
        [$start, $end]
    );
    if ($patternRow) {
        $dataset = ExportCenterService::fetchModuleDataset('purchase_stocks', $start, $end, [], [], 'SUMMARY');
        $designIndex = array_search('Design', $dataset['headers'], true);
        $matched = false;
        foreach ($dataset['rows'] as $row) {
            $values = array_values($row);
            if (($values[1] ?? '') === ($patternRow['item_code'] ?? '')
                && ($values[2] ?? '') === ($patternRow['item_name'] ?? '')
                && ($values[$designIndex] ?? '') === $patternRow['pattern']) {
                $matched = true;
                break;
            }
        }
        if (!$matched) {
            throw new Exception('Purchase Stocks did not use the stored pattern as the missing design value.');
        }
    }
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
