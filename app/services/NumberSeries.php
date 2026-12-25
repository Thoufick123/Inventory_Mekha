<?php
// app/services/NumberSeries.php - Atomic document series generator

namespace App\Services;

use App\Core\DB;

class NumberSeries {
    private static bool $prefixWidened = false;

    private static function ensurePrefixLength(): void {
        if (self::$prefixWidened) {
            return;
        }
        try {
            $col = DB::fetch("SHOW COLUMNS FROM `doc_series` LIKE 'prefix'");
            if ($col && isset($col['Type']) && preg_match('/varchar\((\d+)\)/i', (string)$col['Type'], $m)) {
                if ((int)$m[1] < 60) {
                    DB::query("ALTER TABLE `doc_series` MODIFY COLUMN `prefix` VARCHAR(60) NULL");
                }
            }
            self::$prefixWidened = true;
        } catch (\Throwable $e) {
            // Ignore if unable to alter
        }
    }

    /**
     * Compute active business/financial year boundaries and labels.
     */
    public static function getBusinessYearInfo(?int $startMonth = null, ?string $date = null): array {
        if ($startMonth === null) {
            $startMonth = max(1, min(12, (int)(SettingsService::get('pos', 'business_year_start_month', '4') ?? 4)));
        }
        $ts = $date ? strtotime($date) : time();
        if ($ts === false) {
            $ts = time();
        }
        $year = (int)date('Y', $ts);
        $month = (int)date('n', $ts);

        if ($startMonth === 1) {
            $fyStartYear = $year;
            $fyEndYear = $year;
            $fyShort = date('y', $ts);
            $fyFull = (string)$year;
            $startDate = sprintf('%04d-01-01', $year);
            $endDate = sprintf('%04d-12-31', $year);
        } else {
            $fyStartYear = ($month >= $startMonth) ? $year : ($year - 1);
            $fyEndYear = $fyStartYear + 1;
            $fyShort = substr((string)$fyStartYear, -2) . '-' . substr((string)$fyEndYear, -2);
            $fyFull = $fyStartYear . '-' . substr((string)$fyEndYear, -2);
            $startDate = sprintf('%04d-%02d-01', $fyStartYear, $startMonth);
            $endMonth = $startMonth - 1;
            $endDay = (int)date('t', strtotime(sprintf('%04d-%02d-01', $fyEndYear, $endMonth)));
            $endDate = sprintf('%04d-%02d-%02d', $fyEndYear, $endMonth, $endDay);
        }

        return [
            'start_month' => $startMonth,
            'start_year'  => $fyStartYear,
            'end_year'    => $fyEndYear,
            'fy_short'    => $fyShort,
            'fy_full'     => $fyFull,
            'start_date'  => $startDate,
            'end_date'    => $endDate,
        ];
    }

    /**
     * Build invoice number parts [before, after, formatted] from dynamic POS settings.
     */
    public static function formatInvoiceParts(string $concernCode, string $docType, int $number, ?array $posOverrides = null): array {
        $pos = $posOverrides ?? SettingsService::getGroup('pos');
        $startMonth = max(1, min(12, (int)($pos['business_year_start_month'] ?? 4)));
        $padding = max(1, min(6, (int)($pos['bill_no_padding'] ?? 2)));
        $isOnline = strtoupper(trim($docType)) === 'ONLINE_INVOICE';
        $template = trim((string)($pos[$isOnline ? 'bill_format_online' : 'bill_format_counter']
            ?? ($isOnline ? '{CONCERN}-ONL-{FY}-{NO}' : '{CONCERN}-{FY}-{NO}')));
        if ($template === '') {
            $template = $isOnline ? '{CONCERN}-ONL-{FY}-{NO}' : '{CONCERN}-{FY}-{NO}';
        }
        if (!str_contains($template, '{NO}')) {
            $template = rtrim($template, '-') . '-{NO}';
        }

        $fy = self::getBusinessYearInfo($startMonth);
        $fullConcern = rtrim(strtoupper(trim($concernCode)), '-');
        if ($fullConcern === '') {
            $fullConcern = 'INV';
        }
        $shortConcern = preg_replace('/^CON-/', '', $fullConcern);
        if ($shortConcern === '') {
            $shortConcern = $fullConcern;
        }

        $resolved = str_replace(
            ['{CONCERN_FULL}', '{CONCERN}', '{FY}', '{YYYY}'],
            [$fullConcern, $shortConcern, $fy['fy_short'], $fy['fy_full']],
            $template
        );

        $parts = explode('{NO}', $resolved, 2);
        $before = $parts[0] ?? '';
        $after = $parts[1] ?? '';
        $numStr = str_pad((string)max(1, $number), $padding, '0', STR_PAD_LEFT);

        return [
            'before'    => $before,
            'after'     => $after,
            'formatted' => $before . $numStr . $after,
            'fy'        => $fy,
            'series_key'=> strtoupper(trim($docType)) . '_' . $fy['fy_full'],
        ];
    }

    /**
     * Get current next_no for a concern's active business year invoice series.
     */
    public static function getCurrentBusinessYearNextNo(int $concernId, string $docType): int {
        $fy = self::getBusinessYearInfo();
        $seriesKey = strtoupper(trim($docType)) . '_' . $fy['fy_full'];
        $val = DB::fetchValue(
            "SELECT next_no FROM doc_series WHERE concern_id = ? AND doc_type = ?",
            [$concernId, $seriesKey]
        );
        return ($val !== false && $val !== null) ? max(1, (int)$val) : 1;
    }

    /**
     * Set next_no for a concern's active business year invoice series.
     */
    public static function setBusinessYearNextNo(int $concernId, string $docType, int $nextNo, ?string $concernCode = null): void {
        self::ensurePrefixLength();
        $nextNo = max(1, $nextNo);
        if ($concernCode === null) {
            $concernCode = (string)(DB::fetchValue("SELECT code FROM concerns WHERE id = ?", [$concernId]) ?? '');
        }
        $parts = self::formatInvoiceParts($concernCode, $docType, $nextNo);
        $seriesKey = $parts['series_key'];
        $prefix = substr($parts['before'], 0, 60);

        $exists = DB::fetchValue(
            "SELECT COUNT(*) FROM doc_series WHERE concern_id = ? AND doc_type = ?",
            [$concernId, $seriesKey]
        );
        if ((int)$exists > 0) {
            DB::query(
                "UPDATE doc_series SET prefix = ?, next_no = ? WHERE concern_id = ? AND doc_type = ?",
                [$prefix, $nextNo, $concernId, $seriesKey]
            );
        } else {
            DB::query(
                "INSERT INTO doc_series (concern_id, doc_type, prefix, next_no) VALUES (?, ?, ?, ?)",
                [$concernId, $seriesKey, $prefix, $nextNo]
            );
        }
    }

    /**
     * Generate next document sequence number for a concern and doc_type
     */
    public static function getNext(int $concernId, string $docType): string {
        $docType = strtoupper(trim($docType));
        $isInvoice = in_array($docType, ['INVOICE', 'ONLINE_INVOICE'], true);

        if ($isInvoice) {
            SalesInvoiceSchema::ensure();
            self::ensurePrefixLength();
        }

        $hasTx = DB::pdo()->inTransaction();
        if (!$hasTx) {
            DB::beginTransaction();
        }

        try {
            if ($isInvoice) {
                $concernCode = (string)(DB::fetchValue("SELECT code FROM concerns WHERE id = ?", [$concernId]) ?? '');
                $previewParts = self::formatInvoiceParts($concernCode, $docType, 1);
                $fy = $previewParts['fy'];
                $seriesKey = $previewParts['series_key'];
                $before = $previewParts['before'];
                $after = $previewParts['after'];
                $prefixForSeries = substr($before, 0, 60);

                // Reuse the lowest voided invoice number for this concern, business year & series first
                $reusable = DB::fetch(
                    "SELECT si.id, si.invoice_no
                     FROM sales_invoices si
                     WHERE si.concern_id = ?
                       AND si.voided_at IS NOT NULL
                       AND si.void_reused_at IS NULL
                       AND si.invoice_date >= ?
                       AND si.invoice_date <= ?
                       AND si.invoice_no LIKE CONCAT(?, '%', ?)
                       AND CHAR_LENGTH(si.invoice_no) > (CHAR_LENGTH(?) + CHAR_LENGTH(?))
                       AND SUBSTRING(
                           si.invoice_no,
                           CHAR_LENGTH(?) + 1,
                           CHAR_LENGTH(si.invoice_no) - CHAR_LENGTH(?) - CHAR_LENGTH(?)
                       ) REGEXP '^[0-9]+$'
                       AND NOT EXISTS (
                           SELECT 1 FROM sales_invoices active_si
                           WHERE active_si.concern_id = si.concern_id
                             AND active_si.invoice_no = si.invoice_no
                             AND active_si.voided_at IS NULL
                       )
                     ORDER BY CAST(
                         SUBSTRING(
                             si.invoice_no,
                             CHAR_LENGTH(?) + 1,
                             CHAR_LENGTH(si.invoice_no) - CHAR_LENGTH(?) - CHAR_LENGTH(?)
                         ) AS UNSIGNED
                     ) ASC, si.id ASC
                     LIMIT 1 FOR UPDATE",
                    [
                        $concernId,
                        $fy['start_date'],
                        $fy['end_date'],
                        $before,
                        $after,
                        $before,
                        $after,
                        $before,
                        $before,
                        $after,
                        $before,
                        $before,
                        $after,
                    ]
                );
                if ($reusable) {
                    DB::query("UPDATE sales_invoices SET void_reused_at = NOW() WHERE id = ?", [(int)$reusable['id']]);
                    if (!$hasTx) {
                        DB::commit();
                    }
                    return (string)$reusable['invoice_no'];
                }

                $row = DB::fetch(
                    "SELECT prefix, next_no FROM doc_series WHERE concern_id = ? AND doc_type = ? FOR UPDATE",
                    [$concernId, $seriesKey]
                );
                $nextNo = $row ? max(1, (int)$row['next_no']) : 1;

                if ($row) {
                    DB::query(
                        "UPDATE doc_series SET prefix = ?, next_no = ? WHERE concern_id = ? AND doc_type = ?",
                        [$prefixForSeries, $nextNo + 1, $concernId, $seriesKey]
                    );
                } else {
                    DB::query(
                        "INSERT INTO doc_series (concern_id, doc_type, prefix, next_no) VALUES (?, ?, ?, ?)",
                        [$concernId, $seriesKey, $prefixForSeries, $nextNo + 1]
                    );
                }

                $codeParts = self::formatInvoiceParts($concernCode, $docType, $nextNo);
                $code = $codeParts['formatted'];
            } else {
                $row = DB::fetch(
                    "SELECT prefix, next_no FROM doc_series WHERE concern_id = ? AND doc_type = ? FOR UPDATE",
                    [$concernId, $docType]
                );
                if (!$row) {
                    $prefix = strtoupper(substr($docType, 0, 3)) . '-';
                    $nextNo = 1001;
                    DB::query(
                        "INSERT INTO doc_series (concern_id, doc_type, prefix, next_no) VALUES (?, ?, ?, ?)",
                        [$concernId, $docType, $prefix, $nextNo + 1]
                    );
                    $code = sprintf("%s%04d", $prefix, $nextNo);
                } else {
                    $code = sprintf("%s%04d", $row['prefix'], $row['next_no']);
                    DB::query(
                        "UPDATE doc_series SET next_no = next_no + 1 WHERE concern_id = ? AND doc_type = ?",
                        [$concernId, $docType]
                    );
                }
            }

            if (!$hasTx) {
                DB::commit();
            }

            return $code;
        } catch (\Throwable $e) {
            if (!$hasTx) {
                DB::rollBack();
            }
            throw $e;
        }
    }
}
