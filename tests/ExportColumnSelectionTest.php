<?php

require_once __DIR__ . '/../app/core/Autoloader.php';

use App\Services\ExportService;

$originalGet = $_GET;
$_GET['columns'] = ['0', '2'];
ob_start();
ExportService::downloadCsv(
    'selected_columns.csv',
    ['Invoice', 'Customer', 'Total'],
    [['INV-1', 'Example Customer', '100.00']],
    ['TOTAL', '', '100.00']
);
$csvOutput = ob_get_clean();

ob_start();
ExportService::downloadExcel(
    'selected_columns',
    'Selected Columns',
    [],
    ['Invoice', 'Customer', 'Total'],
    [['INV-1', 'Example Customer', '100.00']]
);
$excelOutput = ob_get_clean();

ob_start();
ExportService::renderPdfView(
    'Selected Columns',
    [],
    ['Invoice', 'Customer', 'Total'],
    [['INV-1', 'Example Customer', '100.00']]
);
$pdfOutput = ob_get_clean();
$_GET = $originalGet;

$lines = explode("\n", trim($csvOutput, "\r\n"));
$headers = str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF"));
$row = str_getcsv($lines[1]);
$totals = str_getcsv($lines[2]);
$exportCardView = file_get_contents(__DIR__ . '/../app/views/partials/export_card.php');

$checks = [
    'Preview exposes checkboxes for every export column' =>
        strpos($exportCardView, 'Choose export columns') !== false
        && strpos($exportCardView, 'data-export-column-index') !== false,
    'Selected columns are passed to the final download' =>
        strpos($exportCardView, "searchParams.append('columns[]'") !== false,
    'Only selected columns are exported in headers, rows, and totals' =>
        $headers === ['Invoice', 'Total']
        && $row[0] === 'INV-1'
        && str_contains($row[1], '100')
        && $totals[0] === 'TOTAL'
        && str_contains($totals[1], '100')
        && !str_contains($csvOutput, 'Example Customer')
        && !str_contains($csvOutput, 'Customer'),
    'Excel and printable PDF also exclude unchecked columns' =>
        str_contains($excelOutput, '>Invoice</th>')
        && str_contains($excelOutput, '>Total</th>')
        && !str_contains($excelOutput, '>Customer</th>')
        && !str_contains($pdfOutput, 'Example Customer')
        && !str_contains($pdfOutput, '>Customer</th>'),
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
