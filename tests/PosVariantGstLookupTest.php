<?php

$salesController = file_get_contents(__DIR__ . '/../app/controllers/SalesController.php');
$lookupStart = strpos($salesController, 'public function variantLookup(): void');
$lookupEnd = strpos($salesController, 'public function customerLookup(): void', $lookupStart);
$lookupMethod = substr($salesController, $lookupStart, $lookupEnd - $lookupStart);

$checks = [
    'POS variant lookup falls back to the selected category GST rate' =>
        str_contains($lookupMethod, 'COALESCE(c.gst_rate, cat.default_gst_rate) AS catalog_gst_rate')
        && str_contains($lookupMethod, '$variant[\'catalog_gst_rate\'] !== null'),
    'POS variant lookup falls back to the category HSN for HSN GST lookup' =>
        str_contains($lookupMethod, 'COALESCE(c.hsn_code, cat.default_hsn, \'\') AS catalog_hsn')
        && str_contains($lookupMethod, 'FROM hsn_masters'),
    'POS variant lookup uses GST recorded on completed inward purchase lines as a final fallback' =>
        str_contains($lookupMethod, "pbi.inward_status = 'completed' AND pbi.gst_rate > 0")
        && str_contains($lookupMethod, 'pbi.variant_id = ?')
        && str_contains($lookupMethod, 'pbi.catalog_id = ?')
        && str_contains($lookupMethod, 'ORDER BY pb.bill_date DESC, pbi.id DESC'),
    'POS scan returns the resolved GST rate to billing' =>
        str_contains($lookupMethod, '\'gst_pct\'       => $gstRate'),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
