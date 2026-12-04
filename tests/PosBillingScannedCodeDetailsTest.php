<?php

declare(strict_types=1);

$billingView = file_get_contents(__DIR__ . '/../app/views/concern/billing.php');
$salesController = file_get_contents(__DIR__ . '/../app/controllers/SalesController.php');
$schema = file_get_contents(__DIR__ . '/../database/schema.sql');
$migration = file_get_contents(__DIR__ . '/../database/migrate_all_tables.php');
$thermalReceiptStart = strpos($billingView, 'id="thermal_receipt_print_area"');
$a4InvoiceStart = strpos($billingView, '<div class="d-none" id="a4_invoice_print_area">');
$thermalReceiptView = $thermalReceiptStart === false || $a4InvoiceStart === false
    ? ''
    : substr($billingView, $thermalReceiptStart, $a4InvoiceStart - $thermalReceiptStart);
$a4ItemsStart = strpos($billingView, '<table class="a4-invoice-items">', $a4InvoiceStart);
$a4ItemsEnd = $a4ItemsStart === false ? false : strpos($billingView, '</table>', $a4ItemsStart);
$a4ItemsView = $a4ItemsStart === false || $a4ItemsEnd === false
    ? ''
    : substr($billingView, $a4ItemsStart, $a4ItemsEnd - $a4ItemsStart);

$checks = [
    'POS cart stores every distinct code scanned for a variant' =>
        str_contains($billingView, 'scanned_codes: [query]')
        && str_contains($billingView, '!cart[existingIndex].scanned_codes.includes(query)')
        && str_contains($billingView, 'cart[existingIndex].scanned_codes.push(query)'),
    'POS cart displays scanned codes as escaped item details' =>
        str_contains($billingView, 'Scanned code: ${escapeHtml(scannedCodes.join(\', \'))}'),
    'POS cart and scan confirmation hide the internal product code' =>
        !str_contains($billingView, '${escapeHtml(item.product_code)} &bull; Size:')
        && !str_contains($billingView, "'Added: ' + v.product_code")
        && str_contains($billingView, "'Added: ' + v.name + ' (+' + qtyToAdd + ')'"),
    'Checkout persists scanned codes with each invoice line' =>
        str_contains($salesController, '\'scanned_codes\' => $scannedCodesJson')
        && str_contains($salesController, 'total_price, scanned_codes)')
        && str_contains($salesController, "\$item['scanned_codes']"),
    'Both invoice formats display saved scanned codes' =>
        substr_count($billingView, 'Scanned code: <?= htmlspecialchars($it[\'scanned_code_display\']) ?>') === 2
        && str_contains($salesController, "['scanned_code_display'] ="),
    'POS scanner rejects numeric and V-prefixed variant ID aliases' =>
        str_contains($salesController, "preg_match('/^(?:\\d+|V\\d+)$/iD', \$query)")
        && str_contains($salesController, 'short variant IDs are not accepted')
        && str_contains($salesController, "preg_match('/^GRMV\\d+$/iD', \$query)")
        && str_contains($salesController, 'formatBrandVariantCode((int)$finishedGoodsCode[\'variant_id\'])'),
    'POS and A4 receipt tables omit HSN and show the item GST rate' =>
        !str_contains($thermalReceiptView, 'HSN')
        && !str_contains($a4ItemsView, 'HSN')
        && str_contains($thermalReceiptView, 'GST<br>%')
        && str_contains($a4ItemsView, 'GST %')
        && str_contains($thermalReceiptView, '$formatPosGstRate($it)')
        && str_contains($a4ItemsView, '$formatPosGstRate($it)'),
    'Fresh schema and migration include invoice scanned-code storage' =>
        str_contains($schema, '`scanned_codes` text DEFAULT NULL')
        && str_contains($migration, "ADD COLUMN `scanned_codes` TEXT NULL AFTER `production_batch_id`"),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
