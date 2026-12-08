<?php

namespace App\Services;

use App\Core\DB;
use PDO;
use RuntimeException;
use Throwable;

class BackupService
{
    private const MAX_ARCHIVE_BYTES = 536870912;
    private const MAX_SQL_STATEMENT_BYTES = 33554432;
    private const FORMATS = ['ALL', 'DB_AND_EXCEL', 'DB_AND_PDF', 'DB_ONLY'];
    private const PRESERVED_CONCERN_TABLES = [
        'assets',
        'brands',
        'cash_accounts',
        'catalogs',
        'categories',
        'concern_modules',
        'customers',
        'cutting_masters',
        'doc_sequences',
        'doc_series',
        'expense_categories',
        'fabric_roll_spec_overrides',
        'fabric_roll_specs',
        'hsn_masters',
        'pos_coupons',
        'pos_customer_channels',
        'production_units',
        'purchase_damage_reasons',
        'roles',
        'staff',
        'stitching_masters',
        'subcategories',
        'sub_subcategories',
        'suppliers',
        'user_concerns',
        'user_permissions',
        'users',
        'variants',
        'product_attributes',
    ];
    private const OPERATIONAL_CHILD_RELATIONS = [
        ['table' => 'cutting_items', 'parent' => 'cutting_logs', 'foreign_key' => 'cutting_id'],
        ['table' => 'production_return_exchange_items', 'parent' => 'production_returns', 'foreign_key' => 'return_id'],
        ['table' => 'production_return_items', 'parent' => 'production_returns', 'foreign_key' => 'return_id'],
        ['table' => 'production_stock_request_audits', 'parent' => 'production_stock_requests', 'foreign_key' => 'request_id'],
        ['table' => 'production_stock_request_items', 'parent' => 'production_stock_requests', 'foreign_key' => 'request_id'],
        ['table' => 'qc_inspection_items', 'parent' => 'qc_inspections', 'foreign_key' => 'qc_id'],
        ['table' => 'qc_piece_items', 'parent' => 'qc_inspections', 'foreign_key' => 'qc_id'],
        ['table' => 'return_exchange_items', 'parent' => 'returns_exchanges', 'foreign_key' => 'return_id'],
        ['table' => 'stitching_items', 'parent' => 'stitching_logs', 'foreign_key' => 'stitching_id'],
    ];

    public static function settings(): array
    {
        return array_merge([
            'auto_backup_enabled' => '0',
            'auto_backup_day' => '1',
            'auto_backup_format' => 'ALL',
            'auto_backup_last_run_ym' => '',
            'auto_backup_last_run_at' => '',
            'auto_backup_last_status' => 'never',
            'auto_backup_last_error' => '',
        ], SettingsService::getGroup('backup'));
    }

    public static function clearLastError(): void
    {
        SettingsService::setMany('backup', ['auto_backup_last_error' => '']);
    }

    public static function monthDateRange(string $month): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new RuntimeException('Choose a valid report month.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$date || $date->format('Y-m') !== $month) {
            throw new RuntimeException('Choose a valid report month.');
        }
        return [$date->format('Y-m-01'), $date->format('Y-m-t')];
    }

    public static function saveSettings(array $input): array
    {
        $enabled = ($input['auto_backup_enabled'] ?? '') === '1' ? '1' : '0';
        $formatInput = $input['auto_backup_format'] ?? '';
        if (!is_string($formatInput)) {
            throw new RuntimeException('Backup format must be text.');
        }
        $format = strtoupper(trim($formatInput));

        if (!in_array($format, self::FORMATS, true)) {
            throw new RuntimeException('Choose a valid automatic backup format.');
        }

        $values = [
            'auto_backup_enabled' => $enabled,
            'auto_backup_day' => '1',
            'auto_backup_format' => $format,
        ];
        SettingsService::setMany('backup', $values);
        return self::settings();
    }

    public static function listArchives(): array
    {
        $directory = self::backupDirectory();
        $archives = [];
        foreach (glob($directory . DIRECTORY_SEPARATOR . '*.zip') ?: [] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $name = basename($path);
            $archives[] = [
                'name' => $name,
                'size' => (int)filesize($path),
                'modified_at' => date('Y-m-d H:i:s', (int)filemtime($path)),
                'kind' => self::archiveKind($name),
            ];
        }
        usort($archives, static fn(array $a, array $b): int => strcmp($b['name'], $a['name']));
        return $archives;
    }

    public static function createWhole(string $format = 'ALL', ?string $startDate = null, ?string $endDate = null, string $prefix = 'backup'): string
    {
        $format = strtoupper(trim($format));
        if (!in_array($format, self::FORMATS, true)) {
            throw new RuntimeException('Choose a valid backup format.');
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('The PHP ZipArchive extension is required to create backup archives.');
        }
        self::validateDateRange($startDate, $endDate);
        if ($format !== 'DB_ONLY' && ($startDate === null || $endDate === null)) {
            throw new RuntimeException('Choose one calendar month for the report included in this backup.');
        }

        $directory = self::backupDirectory();
        $stamp = date('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $monthTag = $startDate !== null && $format !== 'DB_ONLY'
            ? str_replace('-', '', substr($startDate, 0, 7)) . '_'
            : '';
        $archivePath = $directory . DIRECTORY_SEPARATOR . self::safePrefix($prefix) . '_' . $monthTag . $stamp . '.zip';
        $sqlPath = tempnam($directory, 'db-');
        if ($sqlPath === false) {
            throw new RuntimeException('Unable to allocate a temporary database dump file.');
        }

        $zipOpened = false;
        try {
            self::dumpDatabase($sqlPath);
            if (filesize($sqlPath) > self::MAX_ARCHIVE_BYTES) {
                throw new RuntimeException('The database dump exceeds the 512 MB backup and restore limit.');
            }
            $zip = new \ZipArchive();
            $openResult = $zip->open($archivePath, \ZipArchive::CREATE | \ZipArchive::EXCL);
            if ($openResult !== true) {
                $detail = is_int($openResult) ? ' (ZipArchive error ' . $openResult . ')' : '';
                throw new RuntimeException('Unable to create the backup archive' . $detail . '.');
            }
            $zipOpened = true;
            if (!$zip->addFile($sqlPath, 'database.sql')) {
                throw new RuntimeException('Unable to add the database dump to the backup archive.');
            }

            if ($format !== 'DB_ONLY') {
                $report = ReportBackupBuilder::getReportData($startDate, $endDate);
                if ($format === 'ALL' || $format === 'DB_AND_EXCEL') {
                    if (!$zip->addFromString('report.xlsx', ReportBackupBuilder::createExcel($report))) {
                        throw new RuntimeException('Unable to add the Excel report to the backup archive.');
                    }
                }
                if ($format === 'ALL' || $format === 'DB_AND_PDF') {
                    if (!$zip->addFromString('report.pdf', ReportBackupBuilder::createPdf($report))) {
                        throw new RuntimeException('Unable to add the PDF report to the backup archive.');
                    }
                }
            }

            $zipOpened = false;
            if (!$zip->close()) {
                throw new RuntimeException('Unable to finalize the backup archive.');
            }
            return $archivePath;
        } catch (Throwable $e) {
            if ($zipOpened) {
                $zipOpened = false;
                try {
                    if (!$zip->close()) {
                        error_log('Unable to close an incomplete backup archive during cleanup.');
                    }
                } catch (Throwable $closeError) {
                    error_log('Unable to close an incomplete backup archive during cleanup: ' . $closeError->getMessage());
                }
            }
            if (is_file($archivePath)) {
                unlink($archivePath);
            }
            throw $e;
        } finally {
            if (is_file($sqlPath)) {
                unlink($sqlPath);
            }
        }
    }

    public static function createReport(string $format, ?string $startDate, ?string $endDate): array
    {
        self::validateDateRange($startDate, $endDate);
        if ($startDate === null || $endDate === null) {
            throw new RuntimeException('Choose one calendar month for the report.');
        }
        $report = ReportBackupBuilder::getReportData($startDate, $endDate);
        $format = strtolower($format);
        if ($format === 'xlsx') {
            return [
                'filename' => 'inventory-report-' . date('Ymd_His') . '.xlsx',
                'content_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'content' => ReportBackupBuilder::createExcel($report),
            ];
        }
        if ($format === 'pdf') {
            return [
                'filename' => 'inventory-report-' . date('Ymd_His') . '.pdf',
                'content_type' => 'application/pdf',
                'content' => ReportBackupBuilder::createPdf($report),
            ];
        }
        throw new RuntimeException('Choose Excel or PDF as the report format.');
    }

    public static function runScheduledBackupIfDue(bool $sessionGuard, bool $force = false): array
    {
        $settings = self::settings();
        $today = new \DateTimeImmutable('today');
        $currentYm = $today->format('Y-m');
        if (!$force && $settings['auto_backup_enabled'] !== '1') {
            return ['status' => 'skipped', 'message' => 'Automatic backup is disabled.'];
        }
        if (!$force && $settings['auto_backup_last_run_ym'] === $currentYm) {
            return ['status' => 'skipped', 'message' => 'The monthly backup is not due.'];
        }
        if ($sessionGuard) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }
            if (!$force && ($_SESSION['auto_backup_checked_ym'] ?? '') === $currentYm) {
                return ['status' => 'skipped', 'message' => 'The monthly backup was already checked in this session.'];
            }
            $_SESSION['auto_backup_checked_ym'] = $currentYm;
        }

        $format = in_array($settings['auto_backup_format'], self::FORMATS, true)
            ? $settings['auto_backup_format']
            : 'ALL';
        try {
            $reportMonth = $today->modify('first day of last month');
            $archivePath = self::createWhole(
                $format,
                $reportMonth->format('Y-m-01'),
                $reportMonth->format('Y-m-t'),
                'backup'
            );
            SettingsService::setMany('backup', [
                'auto_backup_last_run_ym' => $currentYm,
                'auto_backup_last_run_at' => date('Y-m-d H:i:s'),
                'auto_backup_last_status' => 'success',
                'auto_backup_last_error' => '',
            ]);
            return ['status' => 'success', 'message' => 'Backup completed.', 'archive' => basename($archivePath)];
        } catch (Throwable $e) {
            SettingsService::setMany('backup', [
                'auto_backup_last_run_at' => date('Y-m-d H:i:s'),
                'auto_backup_last_status' => 'failed',
                'auto_backup_last_error' => $e->getMessage(),
            ]);
            error_log('Scheduled backup failed: ' . $e->getMessage());
            return ['status' => 'failed', 'message' => $e->getMessage()];
        }
    }

    public static function restoreArchive(string $archiveName): string
    {
        $archivePath = self::archivePath($archiveName);
        self::validateArchive($archivePath);
        $rollbackPath = self::createWhole('DB_ONLY', null, null, 'prerestore');
        try {
            self::importSqlArchive($archivePath);
        } catch (Throwable $restoreError) {
            try {
                self::importSqlArchive($rollbackPath);
            } catch (Throwable $rollbackError) {
                throw new RuntimeException(
                    'Restore failed and automatic rollback also failed. Restore error: '
                    . $restoreError->getMessage() . ' Rollback error: ' . $rollbackError->getMessage(),
                    0,
                    $restoreError
                );
            }
            throw new RuntimeException(
                'Restore failed; the pre-restore snapshot was automatically restored. ' . $restoreError->getMessage(),
                0,
                $restoreError
            );
        }
        return basename($rollbackPath);
    }

    public static function restoreUpload(string $temporaryPath, string $originalName): string
    {
        if (!is_uploaded_file($temporaryPath) && PHP_SAPI !== 'cli') {
            throw new RuntimeException('The uploaded backup file could not be verified.');
        }
        $type = self::validateUpload($temporaryPath, $originalName);
        $rollbackPath = self::createWhole('DB_ONLY', null, null, 'prerestore');
        try {
            if ($type === 'zip') {
                self::importSqlArchive($temporaryPath);
            } else {
                self::importSqlFile($temporaryPath);
            }
        } catch (Throwable $restoreError) {
            try {
                self::importSqlArchive($rollbackPath);
            } catch (Throwable $rollbackError) {
                throw new RuntimeException(
                    'Import failed and automatic rollback also failed. Import error: '
                    . $restoreError->getMessage() . ' Rollback error: ' . $rollbackError->getMessage(),
                    0,
                    $restoreError
                );
            }
            throw new RuntimeException(
                'Import failed; the pre-restore snapshot was automatically restored. ' . $restoreError->getMessage(),
                0,
                $restoreError
            );
        }
        return basename($rollbackPath);
    }

    public static function deleteArchive(string $archiveName): void
    {
        $path = self::archivePath($archiveName);
        if (!unlink($path)) {
            throw new RuntimeException('Unable to delete the selected backup archive.');
        }
    }

    public static function archivePathForDownload(string $archiveName): string
    {
        return self::archivePath($archiveName);
    }

    public static function resettableConcerns(): array
    {
        return array_map(
            static fn(array $concern): array => [
                'id' => (int)$concern['id'],
                'code' => (string)$concern['code'],
                'name' => (string)$concern['name'],
            ],
            DB::fetchAll("SELECT id, code, name FROM concerns ORDER BY name ASC")
        );
    }

    public static function resetConcernOperationalData(array $requestedIds): array
    {
        $ids = self::normalizeConcernIds($requestedIds);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $initialTargets = DB::fetchAll(
            "SELECT id, code, name FROM concerns WHERE id IN ({$placeholders}) ORDER BY name ASC",
            $ids
        );
        if (count($initialTargets) !== count($ids)) {
            throw new RuntimeException('One or more selected concerns no longer exist. Refresh the page and try again.');
        }

        $preWipePath = self::createWhole('DB_ONLY', null, null, 'pre_wipe');
        $pdo = DB::pdo();
        try {
            $pdo->beginTransaction();
            $targets = DB::fetchAll(
                "SELECT id, code, name FROM concerns WHERE id IN ({$placeholders}) ORDER BY name ASC FOR UPDATE",
                $ids
            );
            if (count($targets) !== count($initialTargets)) {
                throw new RuntimeException('The selected concerns changed while the safety backup was being created. No records were reset.');
            }

            $targetIds = array_column($targets, 'id');
            $targetPlaceholders = implode(',', array_fill(0, count($targetIds), '?'));
            self::deleteOperationalChildRows($targetIds);

            $preservedPlaceholders = implode(',', array_fill(0, count(self::PRESERVED_CONCERN_TABLES), '?'));
            $tables = DB::fetchAll(
                "SELECT DISTINCT c.TABLE_NAME AS table_name
                 FROM information_schema.COLUMNS c
                 JOIN information_schema.TABLES t
                   ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
                 WHERE c.TABLE_SCHEMA = DATABASE()
                   AND c.COLUMN_NAME = 'concern_id'
                   AND t.TABLE_TYPE = 'BASE TABLE'
                   AND c.TABLE_NAME != 'concerns'
                   AND c.TABLE_NAME NOT IN ({$preservedPlaceholders})",
                self::PRESERVED_CONCERN_TABLES
            );
            $tableNames = array_map(static fn(array $row): string => (string)$row['table_name'], $tables);
            foreach (self::orderTablesForDeletion($tableNames) as $tableName) {
                $identifier = '`' . str_replace('`', '``', $tableName) . '`';
                DB::query("DELETE FROM {$identifier} WHERE concern_id IN ({$targetPlaceholders})", $targetIds);
            }

            self::resetPreservedOperationalBalances($targetIds);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException(
                'Concern data reset failed without committing changes. The safety backup is ' . basename($preWipePath) . '. ' . $e->getMessage(),
                0,
                $e
            );
        }

        return ['concerns' => $targets, 'backup' => basename($preWipePath)];
    }

    private static function normalizeConcernIds(array $requestedIds): array
    {
        $ids = [];
        foreach ($requestedIds as $value) {
            if (is_int($value)) {
                $id = $value;
            } elseif (is_string($value) && ctype_digit($value)) {
                $id = (int)$value;
            } else {
                throw new RuntimeException('Selected concern identifiers are invalid.');
            }
            if ($id < 1) {
                throw new RuntimeException('Selected concern identifiers are invalid.');
            }
            $ids[$id] = $id;
        }
        if ($ids === []) {
            throw new RuntimeException('Select at least one concern to reset.');
        }
        return array_values($ids);
    }

    private static function deleteOperationalChildRows(array $concernIds): void
    {
        $tables = array_fill_keys(array_column(
            DB::fetchAll(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
            ),
            'TABLE_NAME'
        ), true);
        $placeholders = implode(',', array_fill(0, count($concernIds), '?'));

        foreach (self::OPERATIONAL_CHILD_RELATIONS as $relation) {
            if (!isset($tables[$relation['table']], $tables[$relation['parent']])) {
                continue;
            }
            $childTable = '`' . $relation['table'] . '`';
            $parentTable = '`' . $relation['parent'] . '`';
            $foreignKey = '`' . $relation['foreign_key'] . '`';
            DB::query(
                "DELETE child
                 FROM {$childTable} AS child
                 INNER JOIN {$parentTable} AS parent ON child.{$foreignKey} = parent.`id`
                 WHERE parent.`concern_id` IN ({$placeholders})",
                $concernIds
            );
        }
    }

    private static function resetPreservedOperationalBalances(array $concernIds): void
    {
        $tableNames = ['cash_accounts', 'fabric_roll_specs', 'fabric_roll_spec_overrides', 'pos_coupons'];
        $placeholders = implode(',', array_fill(0, count($tableNames), '?'));
        $rows = DB::fetchAll(
            "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$placeholders})",
            $tableNames
        );
        $columns = [];
        foreach ($rows as $row) {
            $columns[(string)$row['TABLE_NAME']][] = (string)$row['COLUMN_NAME'];
        }
        $hasColumns = static function (string $table, array $required) use ($columns): bool {
            return isset($columns[$table]) && array_diff($required, $columns[$table]) === [];
        };
        $concernPlaceholders = implode(',', array_fill(0, count($concernIds), '?'));

        if ($hasColumns('cash_accounts', ['concern_id', 'balance'])) {
            DB::query(
                "UPDATE `cash_accounts` SET `balance` = 0 WHERE `concern_id` IN ({$concernPlaceholders})",
                $concernIds
            );
        }
        if ($hasColumns('fabric_roll_specs', [
            'concern_id', 'qty', 'net_weight', 'last_unit_price', 'total_value',
            'bills_count', 'last_bill_no', 'last_supplier_name',
        ])) {
            DB::query(
                "UPDATE `fabric_roll_specs`
                 SET `qty` = 0, `net_weight` = 0, `last_unit_price` = 0, `total_value` = 0,
                     `bills_count` = 0, `last_bill_no` = NULL, `last_supplier_name` = NULL
                 WHERE `concern_id` IN ({$concernPlaceholders})",
                $concernIds
            );
        }
        if ($hasColumns('fabric_roll_spec_overrides', [
            'concern_id', 'qty', 'net_weight', 'last_unit_price', 'total_value',
        ])) {
            DB::query(
                "UPDATE `fabric_roll_spec_overrides`
                 SET `qty` = 0, `net_weight` = 0, `last_unit_price` = 0, `total_value` = 0
                 WHERE `concern_id` IN ({$concernPlaceholders})",
                $concernIds
            );
        }
        if ($hasColumns('pos_coupons', [
            'concern_id', 'used_count', 'issued_bill_id', 'redeemed_bill_id',
            'redeemed_at', 'status', 'expires_at',
        ])) {
            DB::query(
                "UPDATE `pos_coupons`
                 SET `used_count` = 0, `issued_bill_id` = NULL, `redeemed_bill_id` = NULL,
                     `redeemed_at` = NULL,
                     `status` = CASE
                         WHEN `status` = 'REDEEMED' AND `expires_at` IS NOT NULL AND `expires_at` < CURRENT_DATE() THEN 'EXPIRED'
                         WHEN `status` = 'REDEEMED' THEN 'ACTIVE'
                         ELSE `status`
                     END
                 WHERE `concern_id` IN ({$concernPlaceholders})",
                $concernIds
            );
        }
    }

    private static function dumpDatabase(string $path): void
    {
        $config = require __DIR__ . '/../../config/db.php';
        if (function_exists('exec') && !self::execDisabled()) {
            $binary = self::findMysqldump();
            if ($binary !== null) {
                try {
                    self::dumpWithMysqldump($binary, $config, $path);
                    return;
                } catch (Throwable $mysqldumpError) {
                    try {
                        self::exportPurePhp($path);
                        error_log('mysqldump failed; completed backup with the pure-PHP exporter: ' . $mysqldumpError->getMessage());
                        return;
                    } catch (Throwable $fallbackError) {
                        throw new RuntimeException(
                            'mysqldump failed: ' . $mysqldumpError->getMessage()
                            . ' The pure-PHP fallback also failed: ' . $fallbackError->getMessage(),
                            0,
                            $fallbackError
                        );
                    }
                }
            }
        }
        self::exportPurePhp($path);
    }

    private static function dumpWithMysqldump(string $binary, array $config, string $path): void
    {
        $optionPath = tempnam(self::backupDirectory(), 'mysql-');
        $errorPath = tempnam(self::backupDirectory(), 'dump-error-');
        if ($optionPath === false || $errorPath === false) {
            foreach ([$optionPath, $errorPath] as $temporaryPath) {
                if (is_string($temporaryPath) && is_file($temporaryPath)) {
                    unlink($temporaryPath);
                }
            }
            throw new RuntimeException('Unable to allocate temporary database client files.');
        }

        try {
            $optionFile = "[client]\n"
                . 'host="' . self::optionValue((string)$config['host']) . "\"\n"
                . 'port="' . self::optionValue((string)$config['port']) . "\"\n"
                . 'user="' . self::optionValue((string)$config['username']) . "\"\n"
                . 'password="' . self::optionValue((string)$config['password']) . "\"\n"
                . 'default-character-set=utf8mb4' . "\n";
            if (file_put_contents($optionPath, $optionFile, LOCK_EX) === false) {
                throw new RuntimeException('Unable to write the temporary database client configuration.');
            }
            if (PHP_OS_FAMILY !== 'Windows' && !chmod($optionPath, 0600)) {
                throw new RuntimeException('Unable to restrict access to the temporary database client configuration.');
            }

            $command = escapeshellarg($binary)
                . ' --defaults-extra-file=' . escapeshellarg($optionPath)
                . ' --result-file=' . escapeshellarg($path)
                . ' --single-transaction --skip-comments --skip-extended-insert --add-drop-table --hex-blob'
                . ' --triggers --events --routines --no-tablespaces'
                . ' --default-character-set=utf8mb4 ' . escapeshellarg((string)$config['database'])
                . ' 2> ' . escapeshellarg($errorPath);
            $output = [];
            $exitCode = 0;
            exec($command, $output, $exitCode);
            if ($exitCode !== 0 || !is_file($path) || filesize($path) === 0) {
                $detail = is_file($errorPath) ? trim((string)file_get_contents($errorPath)) : '';
                throw new RuntimeException('mysqldump failed' . ($detail !== '' ? ': ' . $detail : '.'));
            }
        } finally {
            foreach ([$optionPath, $errorPath] as $temporaryPath) {
                if (is_file($temporaryPath)) {
                    unlink($temporaryPath);
                }
            }
        }
    }

    private static function exportPurePhp(string $path): void
    {
        $pdo = DB::pdo();
        $stream = fopen($path, 'wb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the SQL dump file for writing.');
        }

        // Stream rows unbuffered so large tables do not exhaust PHP memory.
        $prevBuffered = null;
        if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            try {
                $prevBuffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            } catch (Throwable $ignored) {
                $prevBuffered = null;
            }
        }

        try {
            fwrite($stream, "-- Inventory Mekha database backup\nSET FOREIGN_KEY_CHECKS=0;\n");
            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as $tableRow) {
                $tableName = (string)$tableRow[0];
                $identifier = '`' . str_replace('`', '``', $tableName) . '`';
                $createStmt = $pdo->query("SHOW CREATE TABLE {$identifier}");
                $createRow = $createStmt->fetch(PDO::FETCH_ASSOC);
                $createStmt->closeCursor();
                $createSql = $createRow['Create Table'] ?? null;
                if (!is_string($createSql) || $createSql === '') {
                    throw new RuntimeException('Unable to read the schema for table ' . $tableName . '.');
                }
                fwrite($stream, "\nDROP TABLE IF EXISTS {$identifier};\n{$createSql};\n");

                $statement = $pdo->query("SELECT * FROM {$identifier}");
                $columns = [];
                for ($i = 0; $i < $statement->columnCount(); $i++) {
                    $meta = $statement->getColumnMeta($i);
                    $columns[] = '`' . str_replace('`', '``', (string)$meta['name']) . '`';
                }
                if ($columns === []) {
                    $statement->closeCursor();
                    continue;
                }
                $columnSql = implode(', ', $columns);
                while ($row = $statement->fetch(PDO::FETCH_NUM)) {
                    $values = array_map(static fn($value): string => self::quoteSqlValue($pdo, $value), $row);
                    fwrite($stream, 'INSERT INTO ' . $identifier . ' (' . $columnSql . ') VALUES (' . implode(', ', $values) . ");\n");
                }
                $statement->closeCursor();
            }
            $views = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_NUM);
            foreach ($views as $viewRow) {
                $viewName = (string)$viewRow[0];
                $identifier = '`' . str_replace('`', '``', $viewName) . '`';
                $viewStmt = $pdo->query("SHOW CREATE VIEW {$identifier}");
                $viewDefinition = $viewStmt->fetch(PDO::FETCH_ASSOC);
                $viewStmt->closeCursor();
                $createSql = $viewDefinition['Create View'] ?? null;
                if (!is_string($createSql) || $createSql === '') {
                    throw new RuntimeException('Unable to read the definition for view ' . $viewName . '.');
                }
                $createSql = preg_replace('/\sDEFINER\s*=\s*(?:`[^`]*`@`[^`]*`|[^\s]+)\s*/i', ' ', $createSql) ?? $createSql;
                fwrite($stream, "\nDROP VIEW IF EXISTS {$identifier};\n{$createSql};\n");
            }
            fwrite($stream, "\nSET FOREIGN_KEY_CHECKS=1;\n");
            if (!fflush($stream)) {
                throw new RuntimeException('Unable to flush the SQL dump file.');
            }
        } finally {
            if ($prevBuffered !== null && defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
                try {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, (bool)$prevBuffered);
                } catch (Throwable $ignored) {
                }
            }
            fclose($stream);
        }
    }

    private static function quoteSqlValue(PDO $pdo, $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        $value = (string)$value;
        if (str_contains($value, "\0") || preg_match('//u', $value) !== 1) {
            return '0x' . bin2hex($value);
        }
        $quoted = $pdo->quote($value);
        if ($quoted === false) {
            throw new RuntimeException('Unable to quote a value while exporting the database.');
        }
        return $quoted;
    }

    private static function importSqlFile(string $path): void
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the SQL backup for restore.');
        }
        try {
            self::importSqlStream($stream);
        } finally {
            fclose($stream);
        }
    }

    private static function importSqlArchive(string $path): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('The PHP ZipArchive extension is required to read backup archives.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The selected backup archive is invalid or unreadable.');
        }
        $stream = $zip->getStream('database.sql');
        if ($stream === false) {
            $zip->close();
            throw new RuntimeException('The backup archive does not contain database.sql.');
        }
        try {
            self::importSqlStream($stream);
        } finally {
            fclose($stream);
            $zip->close();
        }
    }

    private static function importSqlStream($stream): void
    {
        $pdo = DB::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $executed = 0;
            foreach (self::iterateSqlStatements($stream) as $statement) {
                $pdo->exec($statement);
                $executed++;
            }
            if ($executed === 0) {
                throw new RuntimeException('The SQL backup contains no executable statements.');
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private static function iterateSqlStatements($stream): \Generator
    {
        $statement = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $versionComment = false;
        $delimiter = ';';
        $lineNumber = 0;
        $yielded = false;

        while (($line = fgets($stream)) !== false) {
            $lineNumber++;
            if (strlen($line) > self::MAX_SQL_STATEMENT_BYTES) {
                throw new RuntimeException('A SQL line exceeds the supported 32 MB limit at line ' . $lineNumber . '.');
            }
            if ($quote === null && !$blockComment && trim($statement) === ''
                && preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $delimiterMatch) === 1) {
                $delimiter = $delimiterMatch[1];
                $statement = '';
                continue;
            }

            $length = strlen($line);
            for ($i = 0; $i < $length; $i++) {
                $char = $line[$i];
                $next = $i + 1 < $length ? $line[$i + 1] : '';

                if ($lineComment) {
                    if ($char === "\n") {
                        $lineComment = false;
                        $statement .= "\n";
                    }
                    continue;
                }
                if ($blockComment) {
                    if ($char === '*' && $next === '/') {
                        $blockComment = false;
                        $statement .= ' ';
                        $i++;
                    }
                    continue;
                }
                if ($versionComment && $char === '*' && $next === '/') {
                    $versionComment = false;
                    $i++;
                    continue;
                }
                if ($quote !== null) {
                    $statement .= $char;
                    if ($char === '\\' && $i + 1 < $length) {
                        $statement .= $line[++$i];
                        continue;
                    }
                    if ($char === $quote) {
                        if ($next === $quote) {
                            $statement .= $line[++$i];
                        } else {
                            $quote = null;
                        }
                    }
                    continue;
                }
                if (($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($line[$i + 2]))) || $char === '#') {
                    $lineComment = true;
                    if ($char === '-') {
                        $i++;
                    }
                    continue;
                }
                if ($char === '/' && $next === '*') {
                    if (($line[$i + 2] ?? '') === '!') {
                        $versionComment = true;
                        $i += 3;
                        while ($i < $length && ctype_digit($line[$i])) {
                            $i++;
                        }
                        if (($line[$i] ?? '') === ' ') {
                            $i++;
                        }
                        $i--;
                    } else {
                        $blockComment = true;
                        $statement .= ' ';
                        $i++;
                    }
                    continue;
                }
                if ($char === "'" || $char === '"' || $char === '`') {
                    $quote = $char;
                    $statement .= $char;
                    continue;
                }
                if ($delimiter !== '' && substr($line, $i, strlen($delimiter)) === $delimiter) {
                    if (trim($statement) !== '') {
                        $yielded = true;
                        yield trim($statement);
                    }
                    $statement = '';
                    $i += strlen($delimiter) - 1;
                    continue;
                }
                $statement .= $char;
            }
            if (strlen($statement) > self::MAX_SQL_STATEMENT_BYTES) {
                throw new RuntimeException('A SQL statement exceeds the supported 32 MB limit at line ' . $lineNumber . '.');
            }
            if ($lineComment) {
                $lineComment = false;
                $statement .= "\n";
            }
        }

        if (!feof($stream)) {
            throw new RuntimeException('Unable to read the SQL backup completely.');
        }
        if ($quote !== null || $blockComment || $versionComment) {
            throw new RuntimeException('The SQL backup contains an unterminated string or comment.');
        }
        if (trim($statement) !== '') {
            $yielded = true;
            yield trim($statement);
        }
        if (!$yielded) {
            throw new RuntimeException('The SQL backup contains no executable statements.');
        }
    }

    private static function splitSqlStatements(string $sql): array
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to allocate a temporary SQL parsing stream.');
        }
        try {
            if (fwrite($stream, $sql) === false) {
                throw new RuntimeException('Unable to stage SQL content for parsing.');
            }
            rewind($stream);
            return iterator_to_array(self::iterateSqlStatements($stream), false);
        } finally {
            fclose($stream);
        }
    }

    private static function validateArchive(string $archivePath): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('The PHP ZipArchive extension is required to read backup archives.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($archivePath) !== true) {
            throw new RuntimeException('The selected backup archive is invalid or unreadable.');
        }
        try {
            self::validateZipEntries($zip);
        } finally {
            $zip->close();
        }
    }

    private static function validateUpload(string $path, string $originalName): string
    {
        if (!is_file($path) || filesize($path) > self::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('The uploaded backup file is unavailable or exceeds the 512 MB limit.');
        }
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($extension === 'sql') {
            return 'sql';
        }
        if ($extension !== 'zip') {
            throw new RuntimeException('Upload a .zip or .sql backup file.');
        }
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('The PHP ZipArchive extension is required to read backup archives.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The uploaded ZIP file is invalid or unreadable.');
        }
        try {
            self::validateZipEntries($zip);
            return 'zip';
        } finally {
            $zip->close();
        }
    }

    private static function validateZipEntries(\ZipArchive $zip): void
    {
        $totalSize = 0;
        $hasSql = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            $stat = $zip->statIndex($i);
            if (!is_string($entry) || str_contains($entry, '..') || str_contains($entry, '/') || str_contains($entry, '\\')) {
                throw new RuntimeException('The backup archive contains an unsafe file path.');
            }
            $totalSize += (int)($stat['size'] ?? 0);
            if ($totalSize > self::MAX_ARCHIVE_BYTES) {
                throw new RuntimeException('The backup archive expands beyond the 512 MB limit.');
            }
            if ($entry === 'database.sql') {
                if ($hasSql) {
                    throw new RuntimeException('The backup archive contains duplicate database.sql files.');
                }
                $hasSql = true;
            }
        }
        if (!$hasSql) {
            throw new RuntimeException('The ZIP backup must contain a root-level database.sql file.');
        }
    }

    private static function orderTablesForDeletion(array $tables): array
    {
        $nodes = array_fill_keys($tables, true);
        $edges = [];
        $indegree = array_fill_keys($tables, 0);
        $references = DB::fetchAll(
            "SELECT TABLE_NAME AS child_table, REFERENCED_TABLE_NAME AS parent_table
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );
        foreach ($references as $reference) {
            $child = (string)$reference['child_table'];
            $parent = (string)$reference['parent_table'];
            if ($child !== $parent && isset($nodes[$child], $nodes[$parent])) {
                if (!isset($edges[$child][$parent])) {
                    $edges[$child][$parent] = true;
                    $indegree[$parent]++;
                }
            }
        }

        $queue = [];
        foreach ($indegree as $table => $degree) {
            if ($degree === 0) {
                $queue[] = $table;
            }
        }
        sort($queue);
        $ordered = [];
        while ($queue !== []) {
            $table = array_shift($queue);
            $ordered[] = $table;
            foreach (array_keys($edges[$table] ?? []) as $parent) {
                $indegree[$parent]--;
                if ($indegree[$parent] === 0) {
                    $queue[] = $parent;
                    sort($queue);
                }
            }
        }
        if (count($ordered) !== count($tables)) {
            throw new RuntimeException('The database has a circular concern-data dependency; no data was reset.');
        }
        return $ordered;
    }

    private static function archivePath(string $archiveName): string
    {
        if ($archiveName !== basename($archiveName) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*\.zip$/', $archiveName)) {
            throw new RuntimeException('The selected backup filename is invalid.');
        }
        $path = self::backupDirectory() . DIRECTORY_SEPARATOR . $archiveName;
        if (!is_file($path)) {
            throw new RuntimeException('The selected backup archive does not exist.');
        }
        return $path;
    }

    private static function backupDirectory(): string
    {
        $directory = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the database backup directory.');
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('The database backup directory is not writable.');
        }
        return $directory;
    }

    private static function findMysqldump(): ?string
    {
        $candidates = [];
        if (PHP_OS_FAMILY === 'Windows') {
            $candidates[] = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'mysqldump.exe';
            $candidates[] = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
        } else {
            $candidates[] = '/usr/bin/mysqldump';
            $candidates[] = '/usr/local/bin/mysqldump';
        }
        foreach ($candidates as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved !== false && is_file($resolved)) {
                return $resolved;
            }
        }
        foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $directory) {
            foreach (PHP_OS_FAMILY === 'Windows' ? ['mysqldump.exe', 'mysqldump'] : ['mysqldump'] as $name) {
                $candidate = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name;
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }
        return null;
    }

    private static function execDisabled(): bool
    {
        $disabled = array_filter(array_map('trim', explode(',', (string)ini_get('disable_functions'))));
        return in_array('exec', $disabled, true);
    }

    private static function optionValue(string $value): string
    {
        return str_replace(["\\", '"', "\n", "\r"], ["\\\\", '\\"', '\\n', '\\r'], $value);
    }

    private static function validateDateRange(?string $startDate, ?string $endDate): void
    {
        $hasStart = $startDate !== null && $startDate !== '';
        $hasEnd = $endDate !== null && $endDate !== '';
        if ($hasStart !== $hasEnd) {
            throw new RuntimeException('Provide both report dates or leave both blank.');
        }
        foreach ([$startDate, $endDate] as $date) {
            if ($date !== null && $date !== '') {
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                    throw new RuntimeException('Enter valid report dates in YYYY-MM-DD format.');
                }
            }
        }
        if ($startDate && $endDate && $startDate > $endDate) {
            throw new RuntimeException('The report start date cannot be after its end date.');
        }
        if ($startDate && $endDate) {
            $startMonth = substr($startDate, 0, 7);
            if ($startMonth !== substr($endDate, 0, 7)
                || $startDate !== $startMonth . '-01'
                || $endDate !== date('Y-m-t', strtotime($startDate))) {
                throw new RuntimeException('Reports and report archives must cover one complete calendar month.');
            }
        }
    }

    private static function safePrefix(string $prefix): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', $prefix) ?: 'backup';
        return substr($prefix, 0, 24);
    }

    private static function archiveKind(string $name): string
    {
        foreach (['prerestore' => 'Pre-restore', 'pre_wipe' => 'Pre-wipe', 'backup' => 'Backup'] as $prefix => $label) {
            if (str_starts_with($name, $prefix . '_')) {
                return $label;
            }
        }
        return 'Archive';
    }

}
