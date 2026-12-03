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

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
