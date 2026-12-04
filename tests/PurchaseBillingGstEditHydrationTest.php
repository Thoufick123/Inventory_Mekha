<?php

$view = file_get_contents(__DIR__ . '/../app/views/concern/purchase_billing_create.php');
$purchaseController = file_get_contents(__DIR__ . '/../app/controllers/PurchaseController.php');

$checks = [
    'Edit hydration restores the stored GST rate when component values are absent' =>
        strpos($view, 'function getSavedSimpleTaxComponents(item) {') !== false
        && strpos($view, "parseFloat(item.gst_rate) || 0") !== false
        && strpos($view, "parseFloat(item.tax_amount) || 0") !== false
        && strpos($view, "parseFloat(item.total_price) || 0") !== false,
    'Both GST components are split from the saved total rate' =>
        strpos($view, "case 'Both (CGST and SGST)'") !== false
        && strpos($view, 'sgst = Math.round((gstRate / 2) * 100) / 100;') !== false
        && strpos($view, 'cgst = Math.round((gstRate - sgst) * 100) / 100;') !== false,
    'Simple edit hydration applies saved GST components to every item section' =>
        substr_count($view, 'getSavedSimpleTaxComponents(') >= 4
        && strpos($view, '...taxComponents') !== false,
    'Purchase-bill edit loads the saved invoice number' =>
        strpos($view, '$invoiceNumber = trim((string) ($bill[\'supplier_invoice_no\'] ??') !== false
        && strpos($view, 'value="<?= htmlspecialchars($invoiceNumber) ?>"') !== false
        && strpos($purchaseController, "'bill' => \$bill") !== false,
    'Purchase-bill edit displays saved attachments and keeps them when no new file is uploaded' =>
        strpos($view, '$existingAttachments = array_values(array_unique(array_merge($existingAttachments, $savedBillAttachments)))') !== false
        && strpos($view, 'Existing invoice attachment(s):') !== false
        && strpos($purchaseController, '$this->uploadBillAttachments($this->getBillAttachmentPaths($bill))') !== false,
    'Supplier search and directory follow the selected Target Concern' =>
        strpos($view, 'const getVisibleSuppliers = function ()') !== false
        && strpos($view, "return String(sup.concern_id || '') === concernId;") !== false
        && substr_count($view, 'getVisibleSuppliers().filter(function (sup) {') >= 2
        && strpos($view, "targetConcernSelect.addEventListener('change'") !== false
        && strpos($purchaseController, "'concern_id' => \$cid") !== false
        && strpos($purchaseController, "'concern_id' => \$targetCid") !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
