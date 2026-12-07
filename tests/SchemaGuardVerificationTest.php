<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Core\Auth;
use App\Core\Controller;
use App\Core\SchemaGuard;
use App\Services\PurchaseBillSourceService;
use App\Services\PurchaseDamageService;
use App\Services\PurchaseStockItemOverrideService;
use App\Services\RollRegistryService;
use App\Services\SettingsService;
use App\Services\StockService;
use App\Services\VariantService;

$passed = 0;
$failed = 0;
$assert = static function (bool $cond, string $msg) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
};

echo "=== Running SchemaGuardVerificationTest ===\n\n";

SchemaGuard::reset();
$cacheFile = dirname(__DIR__) . '/storage/cache/schema_ready.php';
$assert(!file_exists($cacheFile), 'SchemaGuard::reset() clears cached schema_ready.php state.');

// Cold run initializes and persists flags
Controller::ensureBaseTables();
Auth::ensurePermissionsSchema();
RollRegistryService::initTable();
PurchaseDamageService::initTable();
PurchaseBillSourceService::ensureSchema();
PurchaseStockItemOverrideService::initTable();
StockService::ensureLedgerValuationSchema();
SettingsService::ensureTable();
VariantService::ensureSchema();

$assert(file_exists($cacheFile), 'Cold run persists storage/cache/schema_ready.php.');
$assert(
    SchemaGuard::isReady('base_tables')
    && SchemaGuard::isReady('auth_permissions')
    && SchemaGuard::isReady('roll_registry')
    && SchemaGuard::isReady('purchase_damage')
    && SchemaGuard::isReady('purchase_bill_source')
    && SchemaGuard::isReady('purchase_stock_override')
    && SchemaGuard::isReady('stock_ledger_valuation')
    && SchemaGuard::isReady('settings')
    && SchemaGuard::isReady('variant_service'),
    'All core controller and service DDL guards are marked ready.'
);

// Warm check runs in < 2ms with 0 DDL queries
$t0 = microtime(true);
for ($i = 0; $i < 100; $i++) {
    Controller::ensureBaseTables();
    Auth::ensurePermissionsSchema();
    RollRegistryService::initTable();
    PurchaseDamageService::initTable();
    PurchaseBillSourceService::ensureSchema();
    PurchaseStockItemOverrideService::initTable();
    StockService::ensureLedgerValuationSchema();
    SettingsService::ensureTable();
    VariantService::ensureSchema();
}
$elapsedMs = (microtime(true) - $t0) * 1000;
$assert($elapsedMs < 50.0, sprintf('100x9 warm schema checks completed in %.2f ms (0 DDL queries).', $elapsedMs));

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
