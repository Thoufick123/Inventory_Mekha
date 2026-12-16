<?php
// app/services/ExportService.php - Multi-Format Export Engine (Excel, PDF, CSV) with Date Scopes

namespace App\Services;

class ExportService {

    public static function getReportData(?string $startDate = null, ?string $endDate = null): array {
        return ReportService::getOverviewPnlReport($startDate, $endDate);
    }

    /**
     * Append a multi-column LIKE search filter to $where and $params when ?search= or ?q= is present.
     */
    public static function applySearchFilter(array &$where, array &$params, array $columns): void {
        $raw = $_GET['search'] ?? ($_GET['q'] ?? '');
        $search = is_scalar($raw) ? trim((string)$raw) : '';
        if ($search === '' || empty($columns)) {
            return;
        }
        $like = '%' . $search . '%';
        $parts = [];
        foreach ($columns as $col) {
            $parts[] = "{$col} LIKE ?";
            $params[] = $like;
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    /**
     * Append an exact-match GET filter to $where and $params when present and non-empty.
     */
    public static function applyExactFilter(array &$where, array &$params, string $paramName, string $column, bool $isInt = false): void {
        $raw = $_GET[$paramName] ?? null;
        if (!is_scalar($raw)) {
            return;
        }
        $val = trim((string)$raw);
        if ($val === '' || ($isInt && (int)$val <= 0)) {
            return;
        }
        $where[] = "{$column} = ?";
        $params[] = $isInt ? (int)$val : $val;
    }

    /**
     * Resolve date range based on period selection
     */
    public static function resolveDateRange(?string $period, ?string $singleDate = null, ?string $fromDate = null, ?string $toDate = null): array {
        $period = strtolower(trim($period ?? 'all'));
        $today = date('Y-m-d');

        switch ($period) {
            case 'single_day':
            case 'day':
            case 'today':
                $date = !empty($singleDate) ? $singleDate : $today;
                return [
                    'period'     => 'single_day',
                    'start_date' => $date,
                    'end_date'   => $date,
                    'label'      => 'Single Day: ' . date('d M Y', strtotime($date)),
                ];

            case 'yesterday':
                $date = date('Y-m-d', strtotime('-1 day'));
                return [
                    'period'     => 'single_day',
                    'start_date' => $date,
                    'end_date'   => $date,
                    'label'      => 'Single Day (Yesterday): ' . date('d M Y', strtotime($date)),
                ];

            case 'this_month':
            case 'month':
                $start = date('Y-m-01');
                $end   = date('Y-m-t');
                return [
                    'period'     => 'this_month',
                    'start_date' => $start,
                    'end_date'   => $end,
                    'label'      => 'This Month (' . date('F Y') . ')',
                ];

            case 'last_month':
                $start = date('Y-m-01', strtotime('first day of last month'));
                $end   = date('Y-m-t', strtotime('last day of last month'));
                return [
                    'period'     => 'last_month',
                    'start_date' => $start,
                    'end_date'   => $end,
                    'label'      => 'Last Month (' . date('F Y', strtotime('last month')) . ')',
                ];

            case '3_months':
            case 'quarter':
                $start = date('Y-m-d', strtotime('-3 months'));
                return [
                    'period'     => '3_months',
                    'start_date' => $start,
                    'end_date'   => $today,
                    'label'      => 'Last 3 Months (' . date('d M Y', strtotime($start)) . ' to ' . date('d M Y', strtotime($today)) . ')',
                ];

            case '6_months':
            case 'half_year':
                $start = date('Y-m-d', strtotime('-6 months'));
                return [
                    'period'     => '6_months',
                    'start_date' => $start,
                    'end_date'   => $today,
                    'label'      => 'Last 6 Months (' . date('d M Y', strtotime($start)) . ' to ' . date('d M Y', strtotime($today)) . ')',
                ];

            case 'custom':
                $start = !empty($fromDate) ? $fromDate : date('Y-m-01');
                $end   = !empty($toDate) ? $toDate : $today;
                return [
                    'period'     => 'custom',
                    'start_date' => $start,
                    'end_date'   => $end,
                    'label'      => 'Custom Period (' . date('d M Y', strtotime($start)) . ' to ' . date('d M Y', strtotime($end)) . ')',
                ];

            case 'all':
            default:
                return [
                    'period'     => 'all',
                    'start_date' => null,
                    'end_date'   => null,
                    'label'      => 'All Time (Full Historical Data)',
                ];
        }
    }

    private static function isPreviewRequest(): bool {
        return !empty($_GET['preview']) && (string)$_GET['preview'] !== '0';
    }

    private static function applySelectedColumns(array $headers, array $rows, array $totals): array {
        if (!array_key_exists('columns', $_GET)) {
            return [$headers, $rows, $totals];
        }

        $headers = array_values($headers);
        $requestedColumns = is_array($_GET['columns']) ? $_GET['columns'] : [$_GET['columns']];
        $selectedIndexes = [];
        foreach ($requestedColumns as $requestedIndex) {
            if (!is_scalar($requestedIndex) || preg_match('/^\d+$/D', (string)$requestedIndex) !== 1) {
                continue;
            }
            $index = (int)$requestedIndex;
            if (array_key_exists($index, $headers)) {
                $selectedIndexes[$index] = true;
            }
        }

        if (empty($selectedIndexes)) {
            http_response_code(400);
            if (!headers_sent()) {
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo 'Select at least one valid export column.';
            exit;
        }

        $indexes = array_keys($selectedIndexes);
        sort($indexes, SORT_NUMERIC);
        $projectRow = static function (array $row) use ($indexes): array {
            $values = array_values($row);
            $projected = [];
            foreach ($indexes as $index) {
                $projected[] = $values[$index] ?? '';
            }
            return $projected;
        };

        $headers = array_map(static function (int $index) use ($headers) {
            return $headers[$index];
        }, $indexes);
        $rows = array_map($projectRow, $rows);
        $totals = empty($totals) ? [] : $projectRow($totals);

        return [$headers, $rows, $totals];
    }

    public static function renderPreviewJson(string $title, string $format, array $metadata, array $headers, array $rows, array $totals = []): void {
        [$headers, $rows, $totals] = self::applySelectedColumns($headers, $rows, $totals);
        $formattedRows = [];
        foreach ($rows as $row) {
            $formattedRows[] = array_values(\App\Core\MoneyFormatter::formatExportRow($row, $headers));
        }
        $formattedTotals = !empty($totals)
            ? array_values(\App\Core\MoneyFormatter::formatExportRow($totals, $headers))
            : [];

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        echo json_encode([
            'success'  => true,
            'title'    => $title,
            'format'   => strtolower($format),
            'metadata' => $metadata,
            'headers'  => array_values($headers),
            'rows'     => $formattedRows,
            'totals'   => $formattedTotals,
            'count'    => count($formattedRows),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Download as Native Excel (.xls)
     */
    public static function downloadExcel(string $filename, string $title, array $metadata, array $headers, array $rows, array $totals = []): void {
        if (self::isPreviewRequest()) {
            self::renderPreviewJson($title, 'excel', $metadata, $headers, $rows, $totals);
            return;
        }
        [$headers, $rows, $totals] = self::applySelectedColumns($headers, $rows, $totals);
        if (!str_ends_with(strtolower($filename), '.xls')) {
            $filename .= '.xls';
        }

        if (!headers_sent()) {
            header('Content-Type: application/vnd.ms-excel; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
            header('Cache-Control: max-age=0');
            header('Pragma: public');
        }

        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">' . "\n";
        echo '<head>' . "\n";
        echo '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . "\n";
        echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Report</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->' . "\n";
        echo '<style>' . "\n";
        echo 'body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; color: #1e293b; }' . "\n";
        echo '.report-title { font-size: 16pt; font-weight: bold; color: #1e3a8a; }' . "\n";
        echo '.meta-label { font-weight: bold; color: #475569; width: 140px; }' . "\n";
        echo '.meta-val { color: #0f172a; }' . "\n";
        echo 'th { background-color: #2563eb; color: #ffffff; font-weight: bold; text-align: left; padding: 8px 10px; border: 0.5pt solid #1d4ed8; }' . "\n";
        echo 'td { padding: 6px 10px; border: 0.5pt solid #cbd5e1; }' . "\n";
        echo 'tr.even { background-color: #f8fafc; }' . "\n";
        echo 'tr.odd { background-color: #ffffff; }' . "\n";
        echo 'tr.totals td { background-color: #e2e8f0; font-weight: bold; color: #0f172a; border-top: 1.5pt solid #334155; }' . "\n";
        echo '.num { text-align: right; mso-number-format:"\#\,\#\#0"; }' . "\n";
        echo '.currency { text-align: right; mso-number-format:"₹\#\,\#\#0\.00"; }' . "\n";
        echo '.text { mso-number-format:"\@"; }' . "\n";
        echo '</style>' . "\n";
        echo '</head>' . "\n";
        echo '<body>' . "\n";

        // Title & Header Information
        echo '<table border="0" cellpadding="0" cellspacing="0" style="margin-bottom: 15px;">' . "\n";
        echo '<tr><td colspan="' . max(1, count($headers)) . '" class="report-title" style="border:none;">' . htmlspecialchars($title) . '</td></tr>' . "\n";
        echo '<tr><td colspan="' . max(1, count($headers)) . '" style="border:none; color:#64748b; font-size:10pt;">Generated on ' . date('d M Y, h:i A') . '</td></tr>' . "\n";
        echo '<tr><td colspan="' . max(1, count($headers)) . '" style="border:none; height:8px;"></td></tr>' . "\n";

        foreach ($metadata as $lbl => $val) {
            echo '<tr><td class="meta-label" style="border:none;">' . htmlspecialchars($lbl) . ':</td><td colspan="' . max(1, count($headers) - 1) . '" class="meta-val" style="border:none;">' . htmlspecialchars($val) . '</td></tr>' . "\n";
        }
        echo '<tr><td colspan="' . max(1, count($headers)) . '" style="border:none; height:12px;"></td></tr>' . "\n";
        echo '</table>' . "\n";

        // Main Data Table
        echo '<table border="1" cellpadding="5" cellspacing="0">' . "\n";
        echo '<thead><tr>' . "\n";
        foreach ($headers as $h) {
            $align = (str_contains(strtolower($h), 'spend') || str_contains(strtolower($h), 'amount') || str_contains(strtolower($h), 'rate') || str_contains(strtolower($h), 'orders') || str_contains(strtolower($h), 'pcs')) ? 'right' : 'left';
            echo '<th style="text-align:' . $align . ';">' . htmlspecialchars($h) . '</th>';
        }
        echo "\n</tr></thead>" . "\n";
        echo '<tbody>' . "\n";

        $i = 0;
        foreach ($rows as $row) {
            $cls = ($i++ % 2 === 0) ? 'even' : 'odd';
            echo '<tr class="' . $cls . '">' . "\n";
            $formattedRow = \App\Core\MoneyFormatter::formatExportRow($row, $headers);
            foreach ($formattedRow as $cell) {
                if (is_numeric($cell) && !is_string($cell)) {
                    $clsAttr = (floor($cell) != $cell) ? 'currency' : 'num';
                    echo '<td class="' . $clsAttr . '">' . htmlspecialchars((string)$cell) . '</td>';
                } else {
                    echo '<td class="text">' . htmlspecialchars((string)$cell) . '</td>';
                }
            }
            echo "\n</tr>" . "\n";
        }

        // Totals row if provided
        if (!empty($totals)) {
            echo '<tr class="totals">' . "\n";
            $formattedTotals = \App\Core\MoneyFormatter::formatExportRow($totals, $headers);
            foreach ($formattedTotals as $colIdx => $tot) {
                $colHeader = (string)($headers[$colIdx] ?? '');
                $isCurrencyCol = preg_match('/₹|price|cost|amount|val|tax|mrp|gst|balance|revenue|spend|loss|pay/i', $colHeader) === 1;
                if (is_numeric($tot) && $isCurrencyCol) {
                    echo '<td class="currency">' . number_format((float)$tot, 2, '.', '') . '</td>';
                } elseif (is_numeric($tot)) {
                    $numVal = (float)$tot;
                    $formattedNum = (floor($numVal) == $numVal) ? number_format($numVal, 0, '.', '') : (string)$numVal;
                    echo '<td class="num">' . $formattedNum . '</td>';
                } else {
                    echo '<td>' . htmlspecialchars((string)$tot) . '</td>';
                }
            }
            echo "\n</tr>" . "\n";
        }

        echo '</tbody>' . "\n";
        echo '</table>' . "\n";
        echo '</body>' . "\n";
        echo '</html>' . "\n";
        if (php_sapi_name() !== 'cli') {
            exit;
        }
    }

    /**
     * Download as Clean CSV (.csv) with UTF-8 BOM
     */
    public static function downloadCsv(string $filename, array $headers, array $rows, array $totals = []): void {
        if (self::isPreviewRequest()) {
            $title = pathinfo($filename, PATHINFO_FILENAME);
            self::renderPreviewJson(ucwords(str_replace('_', ' ', $title)), 'csv', [], $headers, $rows, $totals);
            return;
        }
        [$headers, $rows, $totals] = self::applySelectedColumns($headers, $rows, $totals);
        if (!str_ends_with(strtolower($filename), '.csv')) {
            $filename .= '.csv';
        }

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
            header('Cache-Control: max-age=0');
            header('Pragma: public');
        }

        $out = fopen('php://output', 'w');
        // UTF-8 BOM for proper Excel display
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

        fputcsv($out, $headers);
        foreach ($rows as $r) {
            $formattedRow = [];
            foreach (array_values($r) as $columnIndex => $value) {
                $formattedRow[] = \App\Core\MoneyFormatter::formatExportCell($value, (string)($headers[$columnIndex] ?? ''));
            }
            fputcsv($out, $formattedRow);
        }
        if (!empty($totals)) {
            $formattedTotals = [];
            foreach (array_values($totals) as $columnIndex => $value) {
                $formattedTotals[] = \App\Core\MoneyFormatter::formatExportCell($value, (string)($headers[$columnIndex] ?? ''));
            }
            fputcsv($out, $formattedTotals);
        }

        fclose($out);
        if (php_sapi_name() !== 'cli') {
            exit;
        }
    }

    /**
     * Render Printable / Downloadable PDF View
     */
    public static function renderPdfView(string $title, array $metadata, array $headers, array $rows, array $totals = []): void {
        if (self::isPreviewRequest()) {
            self::renderPreviewJson($title, 'pdf', $metadata, $headers, $rows, $totals);
            return;
        }
        [$headers, $rows, $totals] = self::applySelectedColumns($headers, $rows, $totals);
        $fallbackUrl = \App\Core\Auth::isSuperAdmin() 
            ? \App\Core\Controller::url('/admin/dashboard') 
            : \App\Core\Controller::url('/m/dashboard');
        $returnUrl = !empty($_GET['return_url']) 
            ? $_GET['return_url'] 
            : (!empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : $fallbackUrl);
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title><?= htmlspecialchars($title) ?> - Printable PDF Report</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
            <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
            <style>
                @page {
                    size: A4 landscape;
                    margin: 8mm;
                }
                * {
                    box-sizing: border-box;
                }
                body {
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                    background: #f8fafc;
                    color: #0f172a;
                    font-size: 12px;
                    margin: 0;
                    padding: 0;
                }
                .pdf-container {
                    max-width: 1120px;
                    margin: 20px auto;
                    background: #ffffff;
                    padding: 24px 30px;
                    border-radius: 12px;
                    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.07);
                }
                .no-print-bar {
                    background: #0f172a;
                    color: #ffffff;
                    padding: 12px 24px;
                    border-radius: 10px;
                    margin-bottom: 20px;
                }
                table.pdf-report-table {
                    width: 100%;
                    border-collapse: collapse;
                }
                table.pdf-report-table th {
                    background: #1e293b !important;
                    color: #ffffff !important;
                    font-size: 10.5px;
                    text-transform: uppercase;
                    letter-spacing: 0.03em;
                    padding: 7px 8px !important;
                }
                table.pdf-report-table td {
                    padding: 6px 8px !important;
                    font-size: 11px;
                    border-color: #e2e8f0 !important;
                }
                .pdf-exporting .no-print {
                    display: none !important;
                }
                .pdf-exporting .pdf-container {
                    box-shadow: none !important;
                    margin: 0 !important;
                    padding: 10px 14px !important;
                    max-width: 100% !important;
                }
                @media print {
                    html, body {
                        width: 100% !important;
                        height: auto !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        background: #ffffff !important;
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                    .pdf-container {
                        box-shadow: none !important;
                        border-radius: 0 !important;
                        padding: 0 !important;
                        margin: 0 !important;
                        width: 100% !important;
                        max-width: 100% !important;
                    }
                    .no-print {
                        display: none !important;
                    }
                    .table-responsive {
                        overflow: visible !important;
                        width: 100% !important;
                    }
                    table.pdf-report-table {
                        width: 100% !important;
                        table-layout: auto !important;
                    }
                    table.pdf-report-table thead {
                        display: table-header-group !important;
                    }
                    table.pdf-report-table tfoot {
                        display: table-row-group !important;
                    }
                    table.pdf-report-table tr {
                        page-break-inside: avoid !important;
                        break-inside: avoid !important;
                    }
                    table.pdf-report-table th {
                        font-size: 9px !important;
                        padding: 5px 6px !important;
                    }
                    table.pdf-report-table td {
                        font-size: 9.5px !important;
                        padding: 4px 6px !important;
                    }
                }
            </style>
        </head>
        <body>
            <div class="pdf-container">
                <!-- Action Bar for Screen View -->
                <div class="no-print no-print-bar d-flex justify-content-between align-items-center mb-4">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-file-earmark-pdf fs-4 text-danger"></i>
                        <div>
                            <strong>Print / Save as PDF Document</strong>
                            <div class="small text-light text-opacity-75">Click "Save as PDF" in your print dialog to download.</div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-light fw-bold px-3 shadow-xs" onclick="handleReportBack()" title="Back to Previous Page">
                            <i class="bi bi-arrow-left me-1"></i> Back
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-light fw-semibold px-3" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i> Print
                        </button>
                        <button type="button" class="btn btn-sm btn-primary fw-bold px-4 shadow-xs" id="btnDownloadExactPdf" onclick="downloadExactPdf()" style="background: #4f46e5; border:none;">
                            <i class="bi bi-download me-1"></i> Save as PDF
                        </button>
                    </div>
                </div>

                <!-- Report Corporate Header -->
                <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="badge bg-primary text-uppercase px-2 py-1" style="font-size: 0.75rem;">GRM Inventory</span>
                            <span class="text-muted small">&bull; Official Report</span>
                        </div>
                        <h4 class="fw-bold mb-1 text-dark"><?= htmlspecialchars($title) ?></h4>
                        <div class="text-secondary small">Generated on <?= date('d M Y, h:i A') ?></div>
                    </div>
                    <div class="text-end">
                        <div class="fw-bold fs-6 text-dark"><?= htmlspecialchars($metadata['Concern / Outlet'] ?? 'GRM Retail Flagship Store') ?></div>
                        <div class="text-muted small"><?= htmlspecialchars($metadata['Period Scope'] ?? 'All Time') ?></div>
                        <div class="text-muted small font-monospace">Report Ref: RPT-<?= date('Ymd-His') ?></div>
                    </div>
                </div>

                <!-- Metadata Summary Badges -->
                <div class="d-flex flex-wrap gap-2 mb-3 py-2 bg-light rounded-3 px-3">
                    <?php foreach ($metadata as $k => $v): ?>
                        <div class="me-3">
                            <span class="text-muted small fw-semibold"><?= htmlspecialchars($k) ?>:</span>
                            <strong class="text-dark small ms-1"><?= htmlspecialchars($v) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Main Data Table -->
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle mb-0 pdf-report-table">
                        <thead>
                            <tr>
                                <?php foreach ($headers as $h): 
                                    $align = (str_contains(strtolower($h), 'spend') || str_contains(strtolower($h), 'amount') || str_contains(strtolower($h), 'rate') || str_contains(strtolower($h), 'orders') || str_contains(strtolower($h), 'pcs')) ? 'text-end' : 'text-start';
                                ?>
                                    <th class="<?= $align ?>"><?= htmlspecialchars($h) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                            <?php foreach (\App\Core\MoneyFormatter::formatExportRow($row, $headers) as $cell): 
                                        $align = (is_numeric($cell) || (is_string($cell) && str_starts_with($cell, '₹'))) ? 'text-end font-monospace' : 'text-start';
                                    ?>
                                        <td class="<?= $align ?>"><?= htmlspecialchars((string)$cell) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if (!empty($totals)): ?>
                            <tfoot class="table-dark fw-bold">
                                <tr>
                                    <?php foreach (\App\Core\MoneyFormatter::formatExportRow($totals, $headers) as $tot): 
                                        $align = (is_numeric($tot) || (is_string($tot) && str_starts_with($tot, '₹'))) ? 'text-end font-monospace' : 'text-start';
                                    ?>
                                        <td class="<?= $align ?>"><?= htmlspecialchars((string)$tot) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>

                <!-- Footer Signoff -->
                <div class="d-flex justify-content-between align-items-center pt-3 border-top mt-4 text-muted small" style="font-size: 0.72rem;">
                    <div>Confidential &bull; Generated by Invento Multi-Concern ERP System</div>
                    <div>Page 1 of 1</div>
                </div>
            </div>

            <script>
                function downloadExactPdf() {
                    const container = document.querySelector('.pdf-container');
                    const btn = document.getElementById('btnDownloadExactPdf');
                    if (typeof html2pdf === 'undefined' || !container) {
                        window.print();
                        return;
                    }
                    const origHtml = btn ? btn.innerHTML : '';
                    if (btn) {
                        btn.disabled = true;
                        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generating PDF...';
                    }
                    document.body.classList.add('pdf-exporting');
                    const safeName = <?= json_encode(preg_replace('/[^A-Za-z0-9_-]+/', '_', strtolower($title)) . '_' . date('Ymd_His') . '.pdf') ?>;
                    html2pdf()
                        .set({
                            margin: [8, 8, 8, 8],
                            filename: safeName,
                            image: { type: 'jpeg', quality: 0.98 },
                            html2canvas: { scale: 2, useCORS: true, logging: false },
                            jsPDF: { unit: 'mm', format: 'a4', orientation: 'landscape' },
                            pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
                        })
                        .from(container)
                        .save()
                        .then(function() {
                            document.body.classList.remove('pdf-exporting');
                            if (btn) {
                                btn.disabled = false;
                                btn.innerHTML = origHtml;
                            }
                        })
                        .catch(function() {
                            document.body.classList.remove('pdf-exporting');
                            if (btn) {
                                btn.disabled = false;
                                btn.innerHTML = origHtml;
                            }
                            window.print();
                        });
                }

                function handleReportBack() {
                    const fallbackTarget = <?= json_encode($returnUrl, JSON_UNESCAPED_SLASHES) ?>;

                    // 1. If this window was opened as a popup or new tab (_blank), close it
                    try {
                        if (window.opener && !window.opener.closed) {
                            window.close();
                        }
                    } catch (e) {}

                    // 2. If history in this tab has no prior entries, try closing the tab
                    try {
                        if (window.history.length <= 1) {
                            window.close();
                        }
                    } catch (e) {}

                    // 3. Fallback: If still open after 120ms (e.g. browser blocked window.close), navigate
                    setTimeout(function() {
                        if (document.referrer && document.referrer !== window.location.href) {
                            window.location.href = document.referrer;
                        } else if (fallbackTarget) {
                            window.location.href = fallbackTarget;
                        } else if (window.history.length > 1) {
                            window.history.back();
                        } else {
                            window.location.href = '<?= \App\Core\Controller::url('/') ?>';
                        }
                    }, 120);
                }

                // Auto trigger print when loaded
                window.addEventListener('load', function() {
                    // Small delay to allow CSS rendering
                    setTimeout(function() {
                        if (window.location.search.includes('autoprint=1')) {
                            window.print();
                        }
                    }, 500);
                });
            </script>
        </body>
        </html>
        <?php
        if (php_sapi_name() !== 'cli') {
            exit;
        }
    }
}
