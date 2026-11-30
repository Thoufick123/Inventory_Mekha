<?php

require_once __DIR__ . '/../app/core/Autoloader.php';

use App\Services\ReportBackupBuilder;
use App\Services\ReportService;
use App\Services\SimplePurePdfWriter;
use App\Services\BackupService;
use App\Core\Router;

$report = [
    'summary' => ['net_sales' => 1250.5, 'net_profit_loss' => 410.25],
    'concern_rows' => [['code' => 'TEST-01', 'name' => 'Test & Demo', 'sales_net' => 1250.5]],
    'payment_modes' => [['mode' => 'UPI', 'cnt' => 2, 'amount' => 1250.5]],
    'daily_trend' => [['date' => '2026-01-01', 'sales' => 1250.5, 'expenses' => 20]],
    'expense_categories' => [['category' => 'Travel', 'cnt' => 1, 'total' => 20]],
    'shifts' => [['shift_no' => 'S-1', 'cashier_name' => 'Cashier', 'status' => 'closed']],
];

$checks = [
    'Report builder produces six report sheets' => count(ReportBackupBuilder::sheets($report)) === 6,
    'Report data service autoloads for backup report generation' =>
        class_exists(ReportService::class)
        && is_callable([ReportService::class, 'getOverviewPnlReport']),
];

$exclusiveZipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup-exclusive-' . bin2hex(random_bytes(6)) . '.zip';
try {
    $exclusiveZip = new ZipArchive();
    $opened = $exclusiveZip->open($exclusiveZipPath, ZipArchive::CREATE | ZipArchive::EXCL) === true;
    $checks['Backup ZIP uses the supported exclusive-create flag'] = $opened && $exclusiveZip->close();
} finally {
    if (is_file($exclusiveZipPath)) {
        unlink($exclusiveZipPath);
    }
}

$xlsxPath = tempnam(sys_get_temp_dir(), 'backup-test-');
try {
    $xlsx = ReportBackupBuilder::createExcel($report);
    file_put_contents($xlsxPath, $xlsx);
    $zip = new ZipArchive();
    $opened = $zip->open($xlsxPath) === true;
    $checks['Excel report is a readable OpenXML workbook'] = $opened
        && $zip->locateName('xl/workbook.xml') !== false
        && $zip->locateName('xl/worksheets/sheet6.xml') !== false;
    if ($opened) {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $concernSheet = $zip->getFromName('xl/worksheets/sheet2.xml');
        $checks['Excel report escapes cell text and includes its report data'] =
            is_string($workbook) && str_contains($workbook, 'Overview')
            && is_string($concernSheet) && str_contains($concernSheet, 'Test &amp; Demo');
        $zip->close();
    }
} finally {
    if (is_file($xlsxPath)) {
        unlink($xlsxPath);
    }
}

$pdf = SimplePurePdfWriter::render(['Backup summary', 'Net Sales: 1250.50']);
$checks['PDF summary has a valid PDF header and cross-reference table'] =
    str_starts_with($pdf, '%PDF-1.4') && str_contains($pdf, 'xref');

$splitter = new ReflectionMethod(BackupService::class, 'splitSqlStatements');
$splitter->setAccessible(true);
$statements = $splitter->invoke(
    null,
    "INSERT INTO sample VALUES ('value;still-one');\n"
    . "DELIMITER $$\n"
    . "CREATE PROCEDURE sample_proc() BEGIN INSERT INTO sample VALUES ('inside;body'); END$$\n"
    . "DELIMITER ;\n"
    . "/*!40101 SET FOREIGN_KEY_CHECKS=1 */;\n"
    . "SET FOREIGN_KEY_CHECKS=1;"
);
$checks['SQL restore parser respects quoted semicolons and custom delimiters'] =
    count($statements) === 4
    && str_contains($statements[0], 'value;still-one')
    && str_contains($statements[1], 'inside;body')
    && str_contains($statements[2], 'SET FOREIGN_KEY_CHECKS=1')
    && !str_contains($statements[2], '/*!');

$normalizeConcernIds = new ReflectionMethod(BackupService::class, 'normalizeConcernIds');
$normalizeConcernIds->setAccessible(true);
$checks['Concern reset accepts any positive concern ID and removes duplicates'] =
    $normalizeConcernIds->invoke(null, ['7', 7, '12']) === [7, 12];
$invalidConcernIdsRejected = false;
try {
    $normalizeConcernIds->invoke(null, ['7invalid']);
} catch (RuntimeException $e) {
    $invalidConcernIdsRejected = true;
}
$checks['Concern reset rejects malformed concern IDs'] = $invalidConcernIdsRejected;

$dateValidator = new ReflectionMethod(BackupService::class, 'validateDateRange');
$dateValidator->setAccessible(true);
$invalidDateRejected = false;
try {
    $dateValidator->invoke(null, '2026-02-31', '2026-03-01');
} catch (RuntimeException $e) {
    $invalidDateRejected = true;
}
$checks['Report export rejects impossible calendar dates'] = $invalidDateRejected;
$partialMonthRejected = false;
try {
    $dateValidator->invoke(null, '2026-02-02', '2026-02-28');
} catch (RuntimeException $e) {
    $partialMonthRejected = true;
}
$checks['Report export rejects partial calendar months'] = $partialMonthRejected;

$checks['Month picker resolves leap-year and ordinary month boundaries'] =
    BackupService::monthDateRange('2024-02') === ['2024-02-01', '2024-02-29']
    && BackupService::monthDateRange('2026-11') === ['2026-11-01', '2026-11-30'];
$invalidMonthRejected = false;
try {
    BackupService::monthDateRange('2026-13');
} catch (RuntimeException $e) {
    $invalidMonthRejected = true;
}
$checks['Month picker rejects invalid month values'] = $invalidMonthRejected;

$router = new Router();
require __DIR__ . '/../app/routes.php';
$routes = $router->getRoutes();
$settingsRoute = array_values(array_filter($routes, static fn(array $route): bool =>
    $route['method'] === 'GET' && $route['path'] === '/system/settings'
));
$legacyRoute = array_values(array_filter($routes, static fn(array $route): bool =>
    $route['method'] === 'GET' && $route['path'] === '/system/backup'
));
$clearBackupErrorRoute = array_values(array_filter($routes, static fn(array $route): bool =>
    $route['method'] === 'POST' && $route['path'] === '/system/backup/clear-error'
));
$emailBackupRoute = array_values(array_filter($routes, static fn(array $route): bool =>
    $route['method'] === 'POST' && $route['path'] === '/system/backup/email'
));
$resetConcernsRoute = array_values(array_filter($routes, static fn(array $route): bool =>
    $route['method'] === 'POST' && $route['path'] === '/system/backup/reset-concerns'
));
$checks['Backup settings and legacy redirect are super-admin routes'] =
    count($settingsRoute) === 1
    && $settingsRoute[0]['module'] === 'super_admin'
    && count($legacyRoute) === 1
    && $legacyRoute[0]['module'] === 'super_admin'
    && count($clearBackupErrorRoute) === 1
    && $clearBackupErrorRoute[0]['module'] === 'super_admin'
    && count($emailBackupRoute) === 0
    && count($resetConcernsRoute) === 1
    && $resetConcernsRoute[0]['module'] === 'super_admin';

$backupSettings = [
    'auto_backup_enabled' => '0',
    'auto_backup_day' => '1',
    'auto_backup_format' => 'ALL',
    'auto_backup_last_run_at' => '',
    'auto_backup_last_status' => 'failed',
    'auto_backup_last_error' => 'Previous backup failed.',
];
$backupArchives = [];
$resetConcerns = [];
$csrfToken = 'test-token';
ob_start();
require __DIR__ . '/../app/views/system/settings.php';
$settingsHtml = ob_get_clean();
$checks['Settings view renders backup, restore, and concern-reset controls'] =
    !str_contains($settingsHtml, 'Schedule backups, export reports, and manage restore points.')
    && !str_contains($settingsHtml, '<h1 class="h3 mb-1">Data Backup</h1>')
    && str_contains($settingsHtml, 'd-flex flex-wrap justify-content-end align-items-start gap-3 mb-4')
    && str_contains($settingsHtml, 'Monthly Auto-Backup')
    && str_contains($settingsHtml, 'Import / Restore')
    && str_contains($settingsHtml, 'Reset Concern Data')
    && str_contains($settingsHtml, 'name="report_month"')
    && str_contains($settingsHtml, 'name="month"')
    && substr_count($settingsHtml, 'form-select-sm') === 3
    && str_contains($settingsHtml, 'form-control-sm')
    && str_contains($settingsHtml, 'Create ZIP')
    && str_contains($settingsHtml, 'table-sm')
    && !str_contains($settingsHtml, 'col-xl-6')
    && strpos($settingsHtml, 'Monthly Auto-Backup') < strpos($settingsHtml, 'Create Backup')
    && !str_contains($settingsHtml, 'backup_email')
    && !str_contains($settingsHtml, '/system/backup/email')
    && str_contains($settingsHtml, 'Retry Backup')
    && str_contains($settingsHtml, 'Dismiss Message')
    && substr_count($settingsHtml, 'type="month"') === 2
    && !str_contains($settingsHtml, 'Backup day')
    && !str_contains($settingsHtml, 'name="start_date"')
    && !str_contains($settingsHtml, 'name="end_date"');
$checks['Empty concern reset explains that no data can be changed'] =
    str_contains($settingsHtml, 'No concerns are available.')
    && str_contains($settingsHtml, 'No data will be changed.')
    && !str_contains($settingsHtml, 'confirm_text')
    && !str_contains($settingsHtml, 'RESET TEST DATA');

$resetConcerns = [
    ['id' => 7, 'code' => 'DEMO-07', 'name' => 'Demo Concern'],
    ['id' => 12, 'code' => 'SHOP-12', 'name' => 'Regular Shop'],
];
ob_start();
require __DIR__ . '/../app/views/system/settings.php';
$resetSettingsHtml = ob_get_clean();
$checks['Concern reset offers every concern and requires selection and acknowledgement'] =
    str_contains($resetSettingsHtml, 'Select all concerns')
    && str_contains($resetSettingsHtml, 'name="concern_ids[]"')
    && str_contains($resetSettingsHtml, 'name="confirm_reset"')
    && str_contains($resetSettingsHtml, 'id="resetConcernDataSubmit" disabled')
    && str_contains($resetSettingsHtml, 'Regular Shop')
    && str_contains($resetSettingsHtml, 'master data are kept')
    && str_contains($resetSettingsHtml, '/system/backup/reset-concerns')
    && !str_contains($resetSettingsHtml, 'Type <strong>RESET TEST DATA</strong>');

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
