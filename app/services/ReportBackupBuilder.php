<?php

namespace App\Services;

class ReportBackupBuilder
{
    public static function getReportData(?string $startDate = null, ?string $endDate = null): array
    {
        return ExportService::getReportData($startDate, $endDate);
    }

    public static function createExcel(array $report): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('The PHP ZipArchive extension is required to create Excel reports.');
        }

        $sheets = self::sheets($report);
        $path = tempnam(sys_get_temp_dir(), 'invento-xlsx-');
        if ($path === false) {
            throw new \RuntimeException('Unable to allocate a temporary Excel report file.');
        }

        $zip = null;
        $opened = false;
        try {
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Unable to create the Excel report archive.');
            }
            $opened = true;
            $parts = [
                '[Content_Types].xml' => self::contentTypes(count($sheets)),
                '_rels/.rels' => self::rootRelationships(),
                'xl/workbook.xml' => self::workbook($sheets),
                'xl/_rels/workbook.xml.rels' => self::workbookRelationships(count($sheets)),
            ];
            foreach ($sheets as $index => $sheet) {
                $parts['xl/worksheets/sheet' . ($index + 1) . '.xml'] = self::worksheet($sheet['rows']);
            }
            foreach ($parts as $name => $contents) {
                if (!$zip->addFromString($name, $contents)) {
                    throw new \RuntimeException('Unable to add ' . $name . ' to the Excel report.');
                }
            }
            $closed = $zip->close();
            $opened = false;
            if (!$closed) {
                throw new \RuntimeException('Unable to finalize the Excel report archive.');
            }

            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new \RuntimeException('Unable to read the generated Excel report.');
            }
            return $bytes;
        } catch (\Throwable $e) {
            if ($opened && $zip instanceof \ZipArchive) {
                $zip->close();
            }
            throw $e;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public static function createPdf(array $report): string
    {
        $lines = ['Inventory Mekha - Data Backup Report', 'Generated: ' . date('Y-m-d H:i:s'), ''];
        foreach (self::sheets($report) as $sheet) {
            $lines[] = strtoupper($sheet['name']);
            foreach ($sheet['rows'] as $row) {
                $lines[] = implode(' | ', array_map(
                    static fn($value): string => is_scalar($value) || $value === null ? (string)$value : json_encode($value),
                    $row
                ));
            }
            $lines[] = '';
        }
        return SimplePurePdfWriter::render($lines);
    }

    public static function sheets(array $report): array
    {
        $summary = $report['summary'] ?? [];
        $concerns = $report['concern_rows'] ?? [];
        $payments = $report['payment_modes'] ?? [];
        $trend = $report['daily_trend'] ?? [];
        $expenses = $report['expense_categories'] ?? [];
        $shifts = $report['shifts'] ?? [];

        return [
            ['name' => 'Overview', 'rows' => self::mapRows($summary, [
                'invoice_count' => 'Invoice Count', 'gross_sales' => 'Gross Sales',
                'net_sales' => 'Net Sales', 'discounts_coupons' => 'Discounts',
                'gst_collected' => 'GST Collected', 'purchases_cost' => 'Purchases',
                'operating_expenses' => 'Operating Expenses', 'wastage_sales' => 'Wastage Sales',
                'net_profit_loss' => 'Net Profit / Loss', 'stock_qty' => 'Stock Quantity',
                'stock_valuation' => 'Stock Valuation',
            ])],
            ['name' => 'Concerns', 'rows' => self::tableRows($concerns, [
                'code' => 'Code', 'name' => 'Concern', 'invoice_count' => 'Invoices',
                'sales_net' => 'Net Sales', 'purchases_net' => 'Purchases', 'expenses' => 'Expenses',
                'wastage_sales' => 'Wastage Sales', 'net_pnl' => 'Net P&L',
                'stock_qty' => 'Stock Qty', 'stock_valuation' => 'Stock Valuation',
            ])],
            ['name' => 'Payments', 'rows' => self::tableRows($payments, [
                'mode' => 'Payment Mode', 'cnt' => 'Transactions', 'amount' => 'Amount',
            ])],
            ['name' => 'Daily Trend', 'rows' => self::tableRows($trend, [
                'date' => 'Date', 'sales' => 'Sales', 'expenses' => 'Expenses',
            ])],
            ['name' => 'Expenses', 'rows' => self::tableRows($expenses, [
                'category' => 'Category', 'cnt' => 'Transactions', 'total' => 'Total',
            ])],
            ['name' => 'Shifts', 'rows' => self::tableRows($shifts, [
                'shift_no' => 'Shift', 'cashier_name' => 'Cashier', 'starting_float' => 'Opening Float',
                'expected_closing_float' => 'Expected Close', 'closing_float' => 'Actual Close',
                'variance' => 'Variance', 'status' => 'Status', 'opened_at' => 'Opened At',
            ])],
        ];
    }

    private static function mapRows(array $values, array $labels): array
    {
        $rows = [['Metric', 'Value']];
        foreach ($labels as $key => $label) {
            $rows[] = [$label, $values[$key] ?? 0];
        }
        return $rows;
    }

    private static function tableRows(array $source, array $columns): array
    {
        $rows = [array_values($columns)];
        foreach ($source as $item) {
            $row = [];
            foreach ($columns as $key => $_label) {
                $row[] = $item[$key] ?? '';
            }
            $rows[] = $row;
        }
        return $rows;
    }

    private static function contentTypes(int $sheetCount): string
    {
        $overrides = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>' . $overrides . '</Types>';
    }

    private static function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbook(array $sheets): string
    {
        $entries = '';
        foreach ($sheets as $index => $sheet) {
            $name = htmlspecialchars($sheet['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $entries .= '<sheet name="' . $name . '" sheetId="' . ($index + 1) . '" r:id="rId' . ($index + 1) . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $entries . '</sheets></workbook>';
    }

    private static function workbookRelationships(int $sheetCount): string
    {
        $entries = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $entries .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $entries . '</Relationships>';
    }

    private static function worksheet(array $rows): string
    {
        $xmlRows = '';
        foreach ($rows as $rowIndex => $row) {
            $xmlRows .= '<row r="' . ($rowIndex + 1) . '">';
            foreach (array_values($row) as $columnIndex => $value) {
                $address = self::columnName($columnIndex + 1) . ($rowIndex + 1);
                if (is_int($value) || is_float($value)) {
                    $xmlRows .= '<c r="' . $address . '" t="n"><v>' . (string)$value . '</v></c>';
                } else {
                    $text = htmlspecialchars((string)($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xmlRows .= '<c r="' . $address . '" t="inlineStr"><is><t xml:space="preserve">' . $text . '</t></is></c>';
                }
            }
            $xmlRows .= '</row>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . $xmlRows . '</sheetData></worksheet>';
    }

    private static function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)) . $name;
            $number = intdiv($number, 26);
        }
        return $name;
    }
}
