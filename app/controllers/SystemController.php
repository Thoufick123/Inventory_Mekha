<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\ModuleGuard;
use App\Services\AuditLog;
use App\Services\BackupService;
use App\Services\CashService;
use App\Services\NumberSeries;
use App\Services\SettingsService;
use Throwable;

class SystemController extends Controller
{
    public function settings(): void
    {
        $tab = strtolower(trim((string)($_GET['tab'] ?? 'general')));
        if (!in_array($tab, ['general', 'pos', 'theme', 'cash_flow', 'backup'], true)) {
            $tab = 'general';
        }
        if ($tab === 'backup') {
            ModuleGuard::enforce('backup', 'view');
        }
        $tabTitles = [
            'general'   => 'System Settings',
            'pos'       => 'POS & Receipt Settings',
            'theme'     => 'Theme Settings',
            'cash_flow' => 'Cash & Flow Amount Corrections',
            'backup'    => 'Backup',
        ];
        $businessYearInfo = NumberSeries::getBusinessYearInfo();
        $billSeriesRows = [];
        try {
            $activeConcerns = DB::fetchAll("SELECT id, code, name FROM concerns WHERE status = 'active' ORDER BY name ASC");
            foreach ($activeConcerns as $c) {
                $cid = (int)$c['id'];
                $billSeriesRows[] = [
                    'concern_id'   => $cid,
                    'code'         => (string)$c['code'],
                    'name'         => (string)$c['name'],
                    'counter_next' => NumberSeries::getCurrentBusinessYearNextNo($cid, 'INVOICE'),
                    'online_next'  => NumberSeries::getCurrentBusinessYearNextNo($cid, 'ONLINE_INVOICE'),
                ];
            }
        } catch (Throwable $e) {
            $billSeriesRows = [];
        }
        $cashAccounts = [];
        $openShifts = [];
        $recentCashCorrections = [];
        if ($tab === 'cash_flow') {
            try {
                $cashAccounts = DB::fetchAll(
                    "SELECT ca.id, ca.concern_id, ca.name, ca.account_type, ca.account_number, ca.balance, ca.status,
                            c.name AS concern_name, c.code AS concern_code
                     FROM cash_accounts ca
                     JOIN concerns c ON c.id = ca.concern_id
                     WHERE c.status = 'active' AND ca.status = 'active'
                     ORDER BY c.name ASC, ca.id ASC"
                );
                $openShifts = DB::fetchAll(
                    "SELECT cs.id, cs.concern_id, cs.shift_no, cs.status, cs.starting_float, cs.closing_float, cs.expected_closing_float, cs.variance, cs.opened_at, cs.closed_at,
                            u.name AS staff_name, c.name AS concern_name, c.code AS concern_code
                     FROM cashier_shifts cs
                     JOIN concerns c ON c.id = cs.concern_id
                     LEFT JOIN users u ON u.id = cs.user_id
                     INNER JOIN (
                         SELECT concern_id,
                                COALESCE(
                                    MAX(CASE WHEN status = 'open' THEN id END),
                                    MAX(id)
                                ) AS latest_shift_id
                         FROM cashier_shifts
                         GROUP BY concern_id
                     ) latest ON latest.latest_shift_id = cs.id
                     WHERE c.status = 'active'
                     ORDER BY c.name ASC"
                );
                $recentCashCorrections = DB::fetchAll(
                    "SELECT ct.id, ct.txn_date, ct.type, ct.amount, ct.description, ct.created_at,
                            ca.name AS account_name, c.name AS concern_name, u.name AS created_by_name
                     FROM cash_transactions ct
                     JOIN cash_accounts ca ON ca.id = ct.account_id
                     JOIN concerns c ON c.id = ct.concern_id
                     LEFT JOIN users u ON u.id = ct.created_by
                     WHERE ct.ref_module = 'Cash Flow Correction'
                     ORDER BY ct.id DESC
                     LIMIT 15"
                );
            } catch (Throwable $e) {
                $cashAccounts = [];
                $openShifts = [];
                $recentCashCorrections = [];
            }
        }
        $this->render('system/settings', [
            'pageTitle'             => $tabTitles[$tab] ?? 'System Settings',
            'currentModule'         => 'system_settings',
            'activeTab'             => $tab,
            'settingsData'          => SettingsService::all(),
            'themePresets'          => SettingsService::presets(),
            'backupSettings'        => BackupService::settings(),
            'backupArchives'        => BackupService::listArchives(),
            'resetConcerns'         => BackupService::resettableConcerns(),
            'businessYearInfo'      => $businessYearInfo,
            'billSeriesRows'        => $billSeriesRows,
            'cashAccounts'          => $cashAccounts,
            'openShifts'            => $openShifts,
            'recentCashCorrections' => $recentCashCorrections,
        ]);
    }

    public function saveCashCorrection(): void
    {
        $this->validateCsrf();
        $reason = trim((string)($_POST['correction_reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Manual Cash & Flow balance correction from Settings';
        }
        $reason = mb_substr($reason, 0, 220);

        $accountTargets = (array)($_POST['account_balance'] ?? []);
        $shiftTargets = (array)($_POST['shift_float'] ?? []);
        $shiftClosingTargets = (array)($_POST['shift_closing_float'] ?? []);

        $updatedAccounts = 0;
        $updatedShifts = 0;

        DB::beginTransaction();
        try {
            foreach ($accountTargets as $accIdRaw => $targetRaw) {
                $accId = (int)$accIdRaw;
                if ($accId <= 0 || $targetRaw === '' || !is_numeric($targetRaw)) {
                    continue;
                }
                $acc = DB::fetch(
                    "SELECT id, concern_id, name, balance FROM cash_accounts WHERE id = ? FOR UPDATE",
                    [$accId]
                );
                if (!$acc) {
                    continue;
                }
                $currentBalance = round((float)$acc['balance'], 2);
                $targetBalance = round((float)$targetRaw, 2);
                $diff = round($targetBalance - $currentBalance, 2);
                if (abs($diff) < 0.01) {
                    continue;
                }

                $type = $diff > 0 ? 'credit' : 'debit';
                $desc = $reason . ' (' . number_format($currentBalance, 2, '.', '') . ' -> ' . number_format($targetBalance, 2, '.', '') . ')';
                CashService::postTransaction(
                    (int)$acc['concern_id'],
                    $accId,
                    date('Y-m-d'),
                    $type,
                    abs($diff),
                    'Cash Flow Correction',
                    $accId,
                    $desc,
                    Auth::id()
                );
                AuditLog::record(
                    (int)$acc['concern_id'],
                    'cash_accounts',
                    $accId,
                    'CASH_FLOW_CORRECTION',
                    ['balance' => $currentBalance, 'account' => $acc['name']],
                    ['balance' => $targetBalance, 'diff' => $diff, 'reason' => $reason],
                    $desc
                );
                $updatedAccounts++;
            }

            $allShiftIds = array_unique(array_merge(array_keys($shiftTargets), array_keys($shiftClosingTargets)));
            foreach ($allShiftIds as $shiftIdRaw) {
                $shiftId = (int)$shiftIdRaw;
                if ($shiftId <= 0) {
                    continue;
                }
                $shift = DB::fetch(
                    "SELECT id, concern_id, shift_no, status, starting_float, closing_float, expected_closing_float, variance FROM cashier_shifts WHERE id = ? FOR UPDATE",
                    [$shiftId]
                );
                if (!$shift) {
                    continue;
                }

                $oldStart = round((float)$shift['starting_float'], 2);
                $newStart = isset($shiftTargets[$shiftIdRaw]) && $shiftTargets[$shiftIdRaw] !== '' && is_numeric($shiftTargets[$shiftIdRaw])
                    ? max(0.0, round((float)$shiftTargets[$shiftIdRaw], 2))
                    : $oldStart;

                $isClosed = ($shift['status'] === 'closed');
                $oldClose = $shift['closing_float'] !== null ? round((float)$shift['closing_float'], 2) : null;
                $newClose = $oldClose;
                if ($isClosed && isset($shiftClosingTargets[$shiftIdRaw]) && $shiftClosingTargets[$shiftIdRaw] !== '' && is_numeric($shiftClosingTargets[$shiftIdRaw])) {
                    $newClose = max(0.0, round((float)$shiftClosingTargets[$shiftIdRaw], 2));
                }

                $startChanged = abs($newStart - $oldStart) >= 0.01;
                $closeChanged = $isClosed && $newClose !== null && ($oldClose === null || abs($newClose - $oldClose) >= 0.01);
                if (!$startChanged && !$closeChanged) {
                    continue;
                }

                if ($isClosed && $newClose !== null) {
                    $expectedClose = $shift['expected_closing_float'] !== null ? (float)$shift['expected_closing_float'] : $newClose;
                    $newVariance = round($newClose - $expectedClose, 2);
                    DB::query(
                        "UPDATE cashier_shifts SET starting_float = ?, closing_float = ?, variance = ?, is_float_modified = 1 WHERE id = ?",
                        [$newStart, $newClose, $newVariance, $shiftId]
                    );
                } else {
                    DB::query(
                        "UPDATE cashier_shifts SET starting_float = ?, is_float_modified = 1 WHERE id = ?",
                        [$newStart, $shiftId]
                    );
                }

                AuditLog::record(
                    (int)$shift['concern_id'],
                    'cashier_shifts',
                    $shiftId,
                    'SHIFT_AMOUNT_CORRECTION',
                    ['shift_no' => $shift['shift_no'], 'status' => $shift['status'], 'starting_float' => $oldStart, 'closing_float' => $oldClose],
                    ['starting_float' => $newStart, 'closing_float' => $newClose, 'reason' => $reason],
                    "Shift {$shift['shift_no']} ({$shift['status']}) corrected: {$reason}"
                );
                $updatedShifts++;
            }

            DB::commit();
            if ($updatedAccounts === 0 && $updatedShifts === 0) {
                $this->flash('info', 'No balance or float changes were detected.');
            } else {
                $this->flash('success', "Applied {$updatedAccounts} account balance correction(s) and {$updatedShifts} open shift float correction(s).");
            }
        } catch (Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to apply cash & flow correction: ' . $e->getMessage());
        }

        $this->redirect('/system/settings?tab=cash_flow');
    }

    public function saveSettings(): void
    {
        $this->validateCsrf();
        $group = strtolower(trim((string)($_POST['setting_group'] ?? 'general')));
        try {
            SettingsService::saveGroup($group, $_POST);
            if ($group === 'pos' && !empty($_POST['next_bill_no']) && is_array($_POST['next_bill_no'])) {
                foreach ($_POST['next_bill_no'] as $cidRaw => $seriesMap) {
                    $cid = (int)$cidRaw;
                    if ($cid <= 0 || !is_array($seriesMap)) {
                        continue;
                    }
                    foreach (['INVOICE', 'ONLINE_INVOICE'] as $docType) {
                        if (isset($seriesMap[$docType]) && is_numeric($seriesMap[$docType])) {
                            NumberSeries::setBusinessYearNextNo($cid, $docType, max(1, (int)$seriesMap[$docType]));
                        }
                    }
                }
            }
            $this->flash('success', ucfirst($group) . ' settings saved successfully.');
        } catch (Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $tab = in_array($group, ['general', 'pos', 'theme'], true) ? $group : 'general';
        $this->redirect('/system/settings?tab=' . $tab);
    }

    public function resetTheme(): void
    {
        $this->validateCsrf();
        try {
            $defaults = SettingsService::defaults()['theme'];
            SettingsService::saveGroup('theme', $defaults);
            $this->flash('success', 'Theme reset to Classic Blue defaults.');
        } catch (Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/system/settings?tab=theme');
    }

    public function backupRedirect(): void
    {
        ModuleGuard::enforce('backup', 'view');
        $this->redirect('/system/settings?tab=backup');
    }

    public function updateBackupSettings(): void
    {
        ModuleGuard::enforce('backup', 'edit');
        try {
            BackupService::saveSettings($_POST);
            $this->flash('success', 'Backup settings saved.');
        } catch (Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/system/settings?tab=backup');
    }

    public function runAutoBackupNow(): void
    {
        try {
            $result = BackupService::runScheduledBackupIfDue(true, true);
            $this->flash(
                $result['status'] === 'success' ? 'success' : 'error',
                $result['status'] === 'success'
                    ? 'Backup created: ' . $result['archive']
                    : 'Backup failed: ' . $result['message']
            );
        } catch (Throwable $e) {
            $this->flash('error', 'Backup failed: ' . $e->getMessage());
        }
        $this->redirect('/system/settings?tab=backup');
    }

    public function clearBackupError(): void
    {
        try {
            BackupService::clearLastError();
            $this->flash('success', 'The saved error message was dismissed. Backup status remains failed until a successful run.');
        } catch (Throwable $e) {
            $this->flash('error', 'Unable to dismiss the saved backup error: ' . $e->getMessage());
        }
        $this->redirect('/system/settings?tab=backup');
    }

    public function createWholeBackup(): void
    {
        try {
            $format = $_POST['force_format'] ?? $_POST['format'] ?? 'ALL';
            if (!is_string($format)) {
                throw new \RuntimeException('Choose a valid backup format.');
            }
            $range = $format === 'DB_ONLY'
                ? [null, null]
                : BackupService::monthDateRange($this->requestString($_POST, 'report_month'));
            $path = BackupService::createWhole(
                $format,
                $range[0],
                $range[1]
            );
            $this->downloadPath($path, 'application/zip');
        } catch (Throwable $e) {
            $this->flash('error', 'Backup creation failed: ' . $e->getMessage());
            $this->redirect('/system/settings?tab=backup');
        }
    }

    public function exportReport(): void
    {
        try {
            $report = BackupService::createReport(
                $this->requestString($_GET, 'format'),
                ...BackupService::monthDateRange($this->requestString($_GET, 'month'))
            );
            $this->downloadContent($report['content'], $report['filename'], $report['content_type']);
        } catch (Throwable $e) {
            $this->flash('error', 'Report export failed: ' . $e->getMessage());
            $this->redirect('/system/settings?tab=backup');
        }
    }

    public function downloadArchive(): void
    {
        try {
            $path = BackupService::archivePathForDownload($this->requestString($_GET, 'name'));
            $this->downloadPath($path, 'application/zip');
        } catch (Throwable $e) {
            $this->flash('error', 'Download failed: ' . $e->getMessage());
            $this->redirect('/system/settings?tab=backup');
        }
    }

    public function restoreArchive(): void
    {
        try {
            $snapshot = BackupService::restoreArchive($this->requestString($_POST, 'archive_name'));
            $this->flash('success', 'Backup restored. A pre-restore safety snapshot was saved as ' . $snapshot . '.');
        } catch (Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/system/settings?tab=backup');
    }

    public function importBackup(): void
    {
        try {
            $file = $_FILES['backup_file'] ?? null;
            if (!is_array($file)) {
                throw new \RuntimeException('Choose a .zip or .sql backup file to upload.');
            }
            $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadError !== UPLOAD_ERR_OK) {
                $messages = [
                    UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the server upload-size limit.',
                    UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the form upload-size limit.',
                    UPLOAD_ERR_PARTIAL => 'The backup upload was incomplete. Please retry it.',
                    UPLOAD_ERR_NO_FILE => 'Choose a .zip or .sql backup file to upload.',
                    UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary directory is unavailable.',
                    UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded backup file.',
                    UPLOAD_ERR_EXTENSION => 'A server extension stopped the backup upload.',
                ];
                throw new \RuntimeException($messages[$uploadError] ?? 'The backup file could not be uploaded.');
            }
            $snapshot = BackupService::restoreUpload(
                is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '',
                is_string($file['name'] ?? null) ? $file['name'] : ''
            );
            $this->flash('success', 'Backup imported. A pre-restore safety snapshot was saved as ' . $snapshot . '.');
        } catch (Throwable $e) {
            $this->flash('error', 'Backup import failed: ' . $e->getMessage());
        }
        $this->redirect('/system/settings?tab=backup');
    }

    public function deleteArchive(): void
    {
        try {
            BackupService::deleteArchive($this->requestString($_POST, 'archive_name'));
            $this->flash('success', 'Backup archive deleted.');
        } catch (Throwable $e) {
            $this->flash('error', 'Backup deletion failed: ' . $e->getMessage());
        }
        $this->redirect('/system/settings?tab=backup');
    }

    public function resetConcernData(): void
    {
        try {
            if (($_POST['confirm_reset'] ?? '') !== '1') {
                throw new \RuntimeException('Confirm the safety backup and selected-concern reset before continuing.');
            }
            $concernIds = $_POST['concern_ids'] ?? [];
            if (!is_array($concernIds)) {
                throw new \RuntimeException('Select one or more concerns to reset.');
            }
            $result = BackupService::resetConcernOperationalData($concernIds);
            $names = implode(', ', array_map(
                static fn(array $concern): string => $concern['name'] . ' (' . $concern['code'] . ')',
                $result['concerns']
            ));
            $this->flash('success', 'Operational data reset for: ' . $names . '. Master data and configuration were retained. Safety backup: ' . $result['backup'] . '.');
        } catch (Throwable $e) {
            $this->flash('error', 'Concern data reset failed: ' . $e->getMessage());
        }
        $this->redirect('/system/settings?tab=backup');
    }

    private function requestString(array $source, string $key, string $default = ''): string
    {
        $value = $source[$key] ?? $default;
        if (!is_string($value)) {
            throw new \RuntimeException('Invalid value submitted for ' . $key . '.');
        }
        return $value;
    }

    private function downloadPath(string $path, string $contentType): void
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException('The requested backup file is unavailable.');
        }
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . (string)filesize($path));
        header('Content-Disposition: attachment; filename="' . rawurlencode(basename($path)) . '"');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($path);
        exit;
    }

    private function downloadContent(string $content, string $filename, string $contentType): void
    {
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . strlen($content));
        header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
        header('Cache-Control: private, no-store, max-age=0');
        echo $content;
        exit;
    }
}
