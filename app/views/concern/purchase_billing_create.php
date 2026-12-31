<?php
$hasHeaderPrefill = !empty($bill);
$hasPrefill = !empty($bill) && empty($isHeaderPrefill);
$isEdit = !empty($bill) && empty($isDraftPrefill) && empty($isHeaderPrefill);
$formAction = $formAction ?? ($isEdit ? \App\Core\Controller::url('/m/purchase_billing/update') : \App\Core\Controller::url('/m/purchase_billing/store'));
$hsnSaveUrl = $hsnSaveUrl ?? \App\Core\Controller::url('/m/purchase_billing/save_hsn');
$rollSpecSaveUrl = $rollSpecSaveUrl ?? \App\Core\Controller::url('/m/purchase_billing/save_roll_spec');
$quickSupplierSaveUrl = $quickSupplierSaveUrl ?? '';
$quickSupplierUpdateUrl = $quickSupplierUpdateUrl ?? '';
$quickSupplierDeleteUrl = $quickSupplierDeleteUrl ?? '';
$quickCategorySaveUrl = $quickCategorySaveUrl ?? '';
$quickAttributeSaveUrl = $quickAttributeSaveUrl ?? '';
$invoiceCheckUrl = $invoiceCheckUrl ?? '';
$isProductAddingForm = ($currentModule ?? '') === 'product_adding';
$supplierIsOptional = $isProductAddingForm;
$savedBillHasStock = !empty($savedBill) && ($savedBill['inward_status'] ?? 'pending') === 'completed';
foreach (($savedBillItems ?? []) as $savedBillItem) {
    if (($savedBillItem['inward_status'] ?? 'pending') === 'completed') {
        $savedBillHasStock = true;
        break;
    }
}
$canEditSavedBill = \App\Core\Auth::can($isProductAddingForm ? 'product_adding' : 'purchase_billing', 'edit');
$savedBillEditUrl = $isProductAddingForm
    ? '/m/product_adding/edit_purchase_bill?id='
    : '/m/purchase_billing/edit?id=';
$backUrl = $backUrl ?? \App\Core\Controller::url('/m/purchase_billing');
$backLabel = $backLabel ?? 'Back to Purchases';
$submitLabel = $submitLabel ?? ($isEdit ? 'Update Purchase Bill' : 'Save Purchase');
$pageHeading = $pageHeading ?? ($isEdit ? ('Edit Purchase Bill: #' . htmlspecialchars($bill['bill_no'])) : 'Record Production Purchase');
$pageDescription = $pageDescription ?? ($isEdit ? 'Update fabric rolls, garment supplies/accessories and finished goods for this bill.' : 'Record fabric rolls, garment supplies/accessories and finished goods received from vendors.');
$currentPaymentMethod = strtolower(str_replace([' ', '-'], '_', trim((string) ($bill['payment_method'] ?? 'credit'))));
$paymentMethods = [
    'credit' => 'Credit',
    'cash' => 'Cash',
    'bank_transfer' => 'Bank Transfer',
    'upi' => 'UPI',
];
$existingAttachments = [];
$savedBillAttachments = [];
$isDirectStockBill = $isEdit && (str_starts_with((string) ($bill['bill_no'] ?? ''), 'STK-') || stripos((string) ($bill['notes'] ?? ''), 'Direct Purchase Stock Entry') !== false);
$isExchangeBill = $isEdit && !empty($bill['exchange_damage_id']);
$invoiceNumber = trim((string) ($bill['supplier_invoice_no'] ?? ($savedBill['supplier_invoice_no'] ?? '')));
if ($isEdit && $invoiceNumber === '' && !empty($bill['bill_no'])) {
    $invoiceNumber = trim((string) $bill['bill_no']);
}
if (!empty($savedBill)) {
    $decodedBillAttachments = json_decode((string) ($savedBill['attachment_paths'] ?? ''), true);
    if (is_array($decodedBillAttachments)) {
        $savedBillAttachments = array_values(array_filter($decodedBillAttachments, static function ($path): bool {
            return is_string($path) && trim($path) !== '';
        }));
    }
    if (empty($savedBillAttachments) && !empty($savedBill['attachment_path'])) {
        $savedBillAttachments[] = (string) $savedBill['attachment_path'];
    }
    $existingAttachments = $savedBillAttachments;
}
if ($hasHeaderPrefill) {
    $decodedAttachments = json_decode((string) ($bill['attachment_paths'] ?? ''), true);
    if (is_array($decodedAttachments)) {
        $existingAttachments = array_values(array_filter($decodedAttachments, static function ($path): bool {
            return is_string($path) && trim($path) !== '';
        }));
    }
    if (empty($existingAttachments) && !empty($bill['attachment_path'])) {
        $existingAttachments[] = (string) $bill['attachment_path'];
    }
    $existingAttachments = array_values(array_unique(array_merge($existingAttachments, $savedBillAttachments)));
}
$existingRolls = [];
$existingOther = [];
$existingFinished = [];
if ($hasPrefill && !empty($existingItems)) {
    foreach ($existingItems as $it) {
        if ($it['section_type'] === 'rolls') {
            $it['photo_url'] = !empty($it['photo_path']) ? \App\Services\CloudinaryService::url($it['photo_path']) : '';
            $existingRolls[] = $it;
        } elseif ($it['section_type'] === 'garment_other') {
            $existingOther[] = $it;
        } elseif ($it['section_type'] === 'finished_goods') {
            $existingFinished[] = $it;
        }
    }
}
?>
<?php if ($isProductAddingForm): ?>
<link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/purchase-billing-create.css') ?>">
<?php endif; ?>
<div class="container-fluid px-0">

    <?php if ($isProductAddingForm && !empty($savedBill)): ?>
        <style>
            .pa-summary-table > :not(caption) > * > * {
                padding: 0.28rem 0.5rem;
                vertical-align: middle;
                line-height: 1.25;
            }
            .pa-summary-label {
                font-size: 0.66rem;
                text-transform: uppercase;
                letter-spacing: 0.03em;
                color: #64748b;
                font-weight: 600;
                display: block;
                margin-bottom: 1px;
            }
            #productAddingBulkLabelTable {
                font-size: 0.79rem;
                font-variant-numeric: tabular-nums;
            }
            #productAddingBulkLabelTable > :not(caption) > * > * {
                padding: 0.24rem 0.42rem;
                vertical-align: middle;
                line-height: 1.25;
            }
            #productAddingBulkLabelTable thead th {
                font-size: 0.68rem;
                letter-spacing: 0.03em;
                white-space: nowrap;
                padding-top: 0.35rem;
                padding-bottom: 0.35rem;
            }
            #productAddingBulkLabelTable tbody .badge {
                font-size: 0.67rem;
                padding: 0.24em 0.48em;
            }
            .pa-btn-xs {
                padding: 0.16rem 0.45rem !important;
                font-size: 0.72rem !important;
                line-height: 1.25 !important;
                border-radius: 5px !important;
            }
        </style>
        <section class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 border-bottom">
                <h6 class="fw-bold mb-0"><i class="bi bi-receipt text-primary me-2"></i>Purchase &amp; Supplier Details</h6>
                <div class="d-flex align-items-center gap-2">
                    <a href="<?= \App\Core\Controller::url('/m/product_adding') ?>" class="btn btn-sm btn-outline-secondary pa-btn-xs" title="Back to Product Adding">
                        <i class="bi bi-arrow-left me-1"></i>Back
                    </a>
                    <?php if ($canEditSavedBill && (!$isProductAddingForm || !$savedBillHasStock)): ?>
                        <a href="<?= \App\Core\Controller::url($savedBillEditUrl . (int) $savedBill['id']) ?>" class="btn btn-sm btn-outline-primary pa-btn-xs" title="Edit Product Adding Bill">
                            <i class="bi bi-pencil-square me-1"></i>Edit bill
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body p-2">
                <?php if (!empty($savedBill['exchange_damage_id'])): ?>
                    <div class="alert alert-info py-1 px-2 mb-2 small d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <i class="bi bi-arrow-left-right me-1"></i>
                            <strong>Supplier Damage Exchange Replacement</strong> (<?= htmlspecialchars($savedBill['exchange_damage_no'] ?: ('DAM #' . (int) $savedBill['exchange_damage_id'])) ?>) —
                            Supplier invoice charge remains <strong>₹0.00</strong>. Edit roll/item details if needed, print replacement labels, and click <strong>Add stock</strong>.
                        </div>
                        <a href="<?= \App\Core\Controller::url('/m/purchase_stocks?tab=damage') ?>" class="btn btn-xs btn-outline-dark py-0 px-2" style="font-size: 0.72rem;">Back to Purchase Damage</a>
                    </div>
                <?php endif; ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0 small pa-summary-table">
                        <tbody>
                            <tr>
                                <td>
                                    <span class="pa-summary-label">Target Concern</span>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($savedBill['concern_name'] ?? '—') ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Supplier</span>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($savedBill['supplier_name'] ?? '—') ?></span>
                                    <?php if (!empty($savedBill['supplier_company'])): ?>
                                        <span class="text-muted ms-1" style="font-size:0.72rem;">(<?= htmlspecialchars($savedBill['supplier_company']) ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Supplier Invoice</span>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($savedBill['supplier_invoice_no'] ?? '—') ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Purchase Date</span>
                                    <span class="fw-semibold text-dark"><?= !empty($savedBill['bill_date']) ? htmlspecialchars(date('d M Y', strtotime((string) $savedBill['bill_date']))) : '—' ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Payment Status</span>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars(ucfirst((string) ($savedBill['payment_status'] ?? 'unpaid'))) ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Payment Method</span>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) ($savedBill['payment_method'] ?? 'credit')))) ?></span>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <span class="pa-summary-label">Paid Amount</span>
                                    <span class="fw-semibold text-dark">₹<?= number_format((float) ($savedBill['paid_amount'] ?? 0), 2) ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Stock Status</span>
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) ($savedBill['inward_status'] ?? 'pending')))) ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Purchase Amount</span>
                                    <span class="fw-semibold text-dark">₹<?= number_format((float) ($savedBill['total_amount'] ?? 0), 2) ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Tax Amount</span>
                                    <span class="fw-semibold text-dark">₹<?= number_format((float) ($savedBill['tax_amount'] ?? 0), 2) ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Net Amount</span>
                                    <span class="fw-semibold text-primary">₹<?= number_format((float) ($savedBill['net_amount'] ?? 0), 2) ?></span>
                                </td>
                                <td>
                                    <span class="pa-summary-label">Invoice Attachments</span>
                                    <?php if ($savedBillAttachments): ?>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach ($savedBillAttachments as $index => $attachmentPath): ?>
                                                <a href="<?= htmlspecialchars(\App\Services\CloudinaryService::url($attachmentPath)) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary pa-btn-xs">
                                                    <i class="bi bi-paperclip me-1"></i>Attachment <?= $index + 1 ?>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php if (trim((string) ($savedBill['notes'] ?? '')) !== '' || trim((string) ($savedBill['fabric_description'] ?? '')) !== ''): ?>
                                <tr>
                                    <?php if (trim((string) ($savedBill['notes'] ?? '')) !== ''): ?>
                                        <td colspan="<?= trim((string) ($savedBill['fabric_description'] ?? '')) !== '' ? '3' : '6' ?>">
                                            <span class="pa-summary-label">Purchase Notes</span>
                                            <span><?= nl2br(htmlspecialchars((string) $savedBill['notes'])) ?></span>
                                        </td>
                                    <?php endif; ?>
                                    <?php if (trim((string) ($savedBill['fabric_description'] ?? '')) !== ''): ?>
                                        <td colspan="<?= trim((string) ($savedBill['notes'] ?? '')) !== '' ? '3' : '6' ?>">
                                            <span class="pa-summary-label">Purchase Description</span>
                                            <span><?= nl2br(htmlspecialchars((string) $savedBill['fabric_description'])) ?></span>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="card border-0 shadow-sm rounded-3 mb-3">
            <?php if (empty($savedBillItems)): ?>
                <div class="card-body py-2 px-3 text-muted small">This saved bill has no printable lines.</div>
            <?php else: ?>
                <form action="<?= $productAddingLabelUrl ?>" method="POST" target="productAddingLabelPreviewFrame" id="productAddingBulkLabelForm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="bill_id" value="<?= (int) $savedBill['id'] ?>">
                    <input type="hidden" name="inline_preview" value="1">
                    <div id="productAddingBillItemsHeader" class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-table text-primary fs-6"></i>
                            <h6 class="mb-0 fw-bold text-dark">Bill Items &amp; Label Generation (<?= count($savedBillItems) ?>)</h6>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary pa-btn-xs" id="productAddingSelectAllLines">
                            Select all
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover align-middle mb-0 small" id="productAddingBulkLabelTable">
                            <thead class="table-light text-uppercase text-secondary">
                                <tr>
                                    <th class="text-center" style="width: 36px;">Bulk</th>
                                    <th class="text-center" style="width: 32px;">#</th>
                                    <th>Item</th>
                                    <th>Code / HSN</th>
                                    <th class="text-center">Type</th>
                                    <th class="text-end">Unit</th>
                                    <th class="text-end">Line</th>
                                    <th class="text-end">Qty</th>
                                    <th class="text-end">Stock Qty</th>
                                    <th class="text-center">Label Progress</th>
                                    <th class="text-end pe-2">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $totalBillLineAmt = 0.0;
                                $totalBillQty = 0.0;
                                $totalDisplayStockQty = 0.0;
                                $billQtyByUnit = [];
                                $stockQtyByUnit = [];
                                $formatSummaryQty = static function (float $val): string {
                                    $rounded = round($val, 2);
                                    return fmod($rounded, 1.0) === 0.0
                                        ? number_format($rounded, 0)
                                        : rtrim(rtrim(number_format($rounded, 2, '.', ','), '0'), '.');
                                };
                                ?>
                                <?php foreach ($savedBillItems as $rowIdx => $savedItem): ?>
                                    <?php
                                    $savedItemId = (int) $savedItem['id'];
                                    $itemSection = (string) $savedItem['section_type'];
                                    $isSavedItemInStock = ($savedItem['inward_status'] ?? 'pending') === 'completed';
                                    $requiredLabelQty = (int) $savedItem['required_label_qty'];
                                    $generatedLabelQty = (int) $savedItem['generated_label_qty'];
                                    $defaultLabelQty = (int) $savedItem['default_label_qty'];
                                    $purchaseQty = $savedItem['purchase_qty_original'] ?? $savedItem['qty'];
                                    $stockedQty = (float) $savedItem['stocked_qty'];
                                    $needsStockCorrection = $isSavedItemInStock &&
                                        round($stockedQty, 2) < round((float) $purchaseQty, 2);
                                    $labelAttrParts = [];
                                    $vAttrsRaw = $savedItem['variant_attributes'] ?? '';
                                    $vAttrs = is_string($vAttrsRaw) && $vAttrsRaw !== '' ? json_decode($vAttrsRaw, true) : (is_array($vAttrsRaw) ? $vAttrsRaw : []);
                                    if (!is_array($vAttrs))
                                        $vAttrs = [];
                                    $itemSize = trim((string) ($savedItem['variant_size'] ?? ($savedItem['size'] ?? ($vAttrs['size'] ?? ($vAttrs['Size'] ?? '')))));
                                    $itemColor = trim((string) ($savedItem['color'] ?? ($vAttrs['color'] ?? ($vAttrs['Color'] ?? ''))));
                                    if ($itemSize !== '')
                                        $labelAttrParts[] = 'Size: ' . $itemSize;
                                    if ($itemColor !== '')
                                        $labelAttrParts[] = 'Color: ' . $itemColor;
                                    if (!empty($savedItem['pattern']))
                                        $labelAttrParts[] = 'Pattern: ' . trim((string) $savedItem['pattern']);
                                    foreach ($vAttrs as $ak => $av) {
                                        $akNorm = strtolower(trim((string) $ak));
                                        if (in_array($akNorm, ['size', 'color'], true))
                                            continue;
                                        $avStr = is_array($av) ? implode(', ', $av) : trim((string) $av);
                                        if ($avStr !== '') {
                                            $labelAttrParts[] = ucwords(str_replace('_', ' ', (string) $ak)) . ': ' . $avStr;
                                        }
                                    }
                                    $itemUnit = trim((string) ($savedItem['unit'] ?? ''));
                                    $displayStockQty = $isSavedItemInStock ? $stockedQty : (float) $purchaseQty;
                                    $totalBillLineAmt += (float) ($savedItem['total_price'] ?? 0);
                                    $totalBillQty += (float) $purchaseQty;
                                    $totalDisplayStockQty += $displayStockQty;
                                    $unitKey = $itemUnit !== '' ? $itemUnit : 'Qty';
                                    $billQtyByUnit[$unitKey] = ($billQtyByUnit[$unitKey] ?? 0.0) + (float) $purchaseQty;
                                    $stockQtyByUnit[$unitKey] = ($stockQtyByUnit[$unitKey] ?? 0.0) + $displayStockQty;
                                    ?>
                                    <tr>
                                        <td class="text-center">
                                            <input
                                                class="form-check-input m-0 product-adding-bulk-checkbox"
                                                type="checkbox"
                                                name="item_ids[]"
                                                value="<?= $savedItemId ?>"
                                                data-labels-complete="<?= $savedItem['labels_complete'] ? '1' : '0' ?>"
                                                data-in-stock="<?= $isSavedItemInStock ? '1' : '0' ?>"
                                                data-item-name="<?= htmlspecialchars($savedItem['item_name'] ?: 'Purchase item') ?>"
                                                data-item-section="<?= htmlspecialchars(ucwords(str_replace('_', ' ', $itemSection))) ?>"
                                                data-item-category="<?= htmlspecialchars((string) ($savedItem['label_category_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                data-item-subcategory="<?= htmlspecialchars((string) ($savedItem['label_subcategory_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                data-item-label-name="<?= htmlspecialchars((string) ($savedItem['label_item_name'] ?? $savedItem['item_name'] ?? 'Purchase item'), ENT_QUOTES, 'UTF-8') ?>"
                                                data-item-brand-name="<?= htmlspecialchars((string) ($savedItem['brand_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                data-item-attributes="<?= htmlspecialchars(implode(' · ', $labelAttrParts), ENT_QUOTES, 'UTF-8') ?>"
                                                data-default-label-count="<?= $defaultLabelQty ?>"
                                                data-generated-label-count="<?= $generatedLabelQty ?>"
                                                data-required-label-count="<?= $requiredLabelQty ?>"
                                                data-purchase-qty="<?= htmlspecialchars((string) $purchaseQty) ?>"
                                                data-stock-qty="<?= htmlspecialchars((string) $stockedQty) ?>"
                                                <?= $isSavedItemInStock ? '' : 'checked' ?>
                                                aria-label="Select <?= htmlspecialchars($savedItem['item_name']) ?> for bulk actions">
                                        </td>
                                        <td class="text-center text-muted"><?= $rowIdx + 1 ?></td>
                                        <td>
                                            <span class="fw-semibold text-dark"><?= htmlspecialchars($savedItem['item_name'] ?: 'Purchase item') ?></span>
                                            <?php if (!empty($labelAttrParts)): ?>
                                                <div class="text-primary-emphasis" style="font-size: 0.71rem; line-height: 1.2;">
                                                    <?= htmlspecialchars(implode(' · ', $labelAttrParts)) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted text-nowrap" style="font-size: 0.74rem;">
                                            <?= htmlspecialchars($savedItem['item_code'] ?? '—') ?>
                                            <?php if (!empty($savedItem['hsn_code'])): ?>
                                                <span class="text-secondary">· HSN <?= htmlspecialchars($savedItem['hsn_code']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <span class="badge text-bg-light border"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $itemSection))) ?></span>
                                        </td>
                                        <td class="text-end text-nowrap">₹<?= rtrim(rtrim(number_format((float) ($savedItem['unit_price'] ?? 0), 3, '.', ','), '0'), '.') ?></td>
                                        <td class="text-end text-nowrap fw-semibold">₹<?= number_format((float) ($savedItem['total_price'] ?? 0), 0) ?></td>
                                        <td class="text-end text-nowrap fw-semibold">
                                            <?= htmlspecialchars($formatSummaryQty((float) $purchaseQty)) ?><?= $itemUnit !== '' ? ' ' . htmlspecialchars($itemUnit) : '' ?>
                                        </td>
                                        <td class="text-end text-nowrap <?= $isSavedItemInStock ? 'text-success' : 'text-primary' ?>">
                                            <?= htmlspecialchars($formatSummaryQty((float) ($isSavedItemInStock ? $stockedQty : $purchaseQty))) ?><?= $itemUnit !== '' ? ' ' . htmlspecialchars($itemUnit) : '' ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <?php if ($savedItem['labels_complete']): ?>
                                                <span id="productAddingLabelProgress<?= $savedItemId ?>" class="badge text-bg-success">
                                                    <?= $generatedLabelQty ?> labels
                                                    <?= $isSavedItemInStock
                                                        ? ' · Stocked ' . htmlspecialchars($formatSummaryQty((float) $stockedQty))
                                                        : ' · Stock qty ' . htmlspecialchars($formatSummaryQty((float) $purchaseQty)) ?>
                                                </span>
                                            <?php else: ?>
                                                <span id="productAddingLabelProgress<?= $savedItemId ?>" class="badge text-bg-warning">No labels printed</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary pa-btn-xs"
                                                data-label-form-id="productAddingLabelForm<?= $savedItemId ?>"
                                                data-label-item-id="<?= $savedItemId ?>"
                                                data-label-item-name="<?= htmlspecialchars($savedItem['item_name'] ?: 'Purchase item') ?>"
                                                data-label-item-section="<?= htmlspecialchars(ucwords(str_replace('_', ' ', $itemSection))) ?>"
                                                data-label-item-category="<?= htmlspecialchars((string) ($savedItem['label_category_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-item-subcategory="<?= htmlspecialchars((string) ($savedItem['label_subcategory_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-item-label-name="<?= htmlspecialchars((string) ($savedItem['label_item_name'] ?? $savedItem['item_name'] ?? 'Purchase item'), ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-item-brand-name="<?= htmlspecialchars((string) ($savedItem['brand_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-item-attributes="<?= htmlspecialchars(implode(' · ', $labelAttrParts), ENT_QUOTES, 'UTF-8') ?>"
                                                data-default-label-count="<?= $defaultLabelQty ?>">
                                                <i class="bi bi-printer me-1"></i>Print labels
                                            </button>
                                            <?php if ($isSavedItemInStock): ?>
                                                <span class="badge text-bg-success ms-1">In stock</span>
                                            <?php elseif ($savedItem['labels_complete']): ?>
                                                <button type="submit" form="productAddingStockForm<?= $savedItemId ?>" class="btn btn-sm btn-success ms-1 pa-btn-xs" data-product-adding-stock-button="<?= $savedItemId ?>">
                                                    <i class="bi bi-box-arrow-in-down me-1"></i>Add stock
                                                </button>
                                            <?php else: ?>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-secondary ms-1 pa-btn-xs"
                                                    data-product-adding-stock-button="<?= $savedItemId ?>"
                                                    data-stock-form-id="productAddingStockForm<?= $savedItemId ?>"
                                                    disabled
                                                    title="Generate enough labels first">Add stock</button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <?php
                            $billQtyParts = [];
                            foreach ($billQtyByUnit as $uLabel => $uSum) {
                                $billQtyParts[] = $formatSummaryQty($uSum) . ' ' . $uLabel;
                            }
                            $stockQtyParts = [];
                            foreach ($stockQtyByUnit as $uLabel => $uSum) {
                                $stockQtyParts[] = $formatSummaryQty($uSum) . ' ' . $uLabel;
                            }
                            ?>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="6" class="text-end text-uppercase small text-secondary">Total</td>
                                    <td class="text-end text-nowrap">₹<?= number_format($totalBillLineAmt, 2) ?></td>
                                    <td class="text-end text-nowrap" title="<?= htmlspecialchars(implode(' + ', $billQtyParts)) ?>">
                                        <?= $formatSummaryQty($totalBillQty) ?>
                                        <?php if (count($billQtyParts) > 1): ?>
                                            <div class="text-muted fw-normal" style="font-size: 0.7rem;"><?= htmlspecialchars(implode(' · ', $billQtyParts)) ?></div>
                                        <?php elseif (count($billQtyParts) === 1): ?>
                                            <span class="fw-normal text-muted"><?= htmlspecialchars(array_key_first($billQtyByUnit)) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end text-nowrap text-success" title="<?= htmlspecialchars(implode(' + ', $stockQtyParts)) ?>">
                                        <?= $formatSummaryQty($totalDisplayStockQty) ?>
                                        <?php if (count($stockQtyParts) > 1): ?>
                                            <div class="text-muted fw-normal" style="font-size: 0.7rem;"><?= htmlspecialchars(implode(' · ', $stockQtyParts)) ?></div>
                                        <?php elseif (count($stockQtyParts) === 1): ?>
                                            <span class="fw-normal text-muted"><?= htmlspecialchars(array_key_first($stockQtyByUnit)) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="card-footer bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="small text-muted">Label count controls printed copies only; the full bill quantity is added to stock. Each line can be added once.</span>
                        <div class="d-flex flex-wrap gap-2">
                            <span id="productAddingBulkLabelFeedback" class="small text-danger align-self-center d-none" role="alert"></span>
                            <button
                                type="submit"
                                id="productAddingBulkStockButton"
                                form="productAddingBulkStockForm"
                                class="btn btn-sm btn-success"
                                disabled
                                title="Print at least one label for a pending line first">
                                <i class="bi bi-box-arrow-in-down me-1"></i>Add selected to stock
                            </button>
                            <button type="button" class="btn btn-sm btn-primary" id="productAddingBulkLabelButton">
                                <i class="bi bi-printer-fill me-1"></i>Print selected lines
                            </button>
                        </div>
                    </div>
                </form>
                <form id="productAddingBulkStockForm" action="<?= $productAddingStockUrl ?>" method="POST" class="d-none">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="bill_id" value="<?= (int) $savedBill['id'] ?>">
                    <input type="hidden" name="product_adding" value="1">
                </form>
                <?php foreach ($savedBillItems as $savedItem): ?>
                    <?php
                    $savedItemId = (int) $savedItem['id'];
                    $itemTab = $savedItem['section_type'] === 'finished_goods'
                        ? 'finished_goods'
                        : ($savedItem['section_type'] === 'rolls' ? 'rolls' : 'garment_other');
                    ?>
                    <form
                        id="productAddingLabelForm<?= $savedItemId ?>"
                        action="<?= $productAddingLabelUrl ?>"
                        method="POST"
                        target="productAddingLabelPreviewFrame"
                        class="d-none"
                        data-label-item-id="<?= $savedItemId ?>"
                        data-label-item-name="<?= htmlspecialchars($savedItem['item_name'] ?: 'Purchase item') ?>"
                        data-label-item-section="<?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $savedItem['section_type']))) ?>"
                        data-default-label-count="<?= (int) $savedItem['default_label_qty'] ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="bill_id" value="<?= (int) $savedBill['id'] ?>">
                        <input type="hidden" name="item_id" value="<?= $savedItemId ?>">
                        <input type="hidden" name="inline_preview" value="1">
                    </form>
                    <form id="productAddingStockForm<?= $savedItemId ?>" action="<?= $productAddingStockUrl ?>" method="POST" class="d-none">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="bill_id" value="<?= (int) $savedBill['id'] ?>">
                        <input type="hidden" name="item_id" value="<?= $savedItemId ?>">
                        <input type="hidden" name="tab" value="<?= $itemTab ?>">
                        <input type="hidden" name="product_adding" value="1">
                    </form>
                    <form id="productAddingStockCorrectionForm<?= $savedItemId ?>" action="<?= $productAddingCorrectionUrl ?>" method="POST" class="d-none">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="bill_id" value="<?= (int) $savedBill['id'] ?>">
                        <input type="hidden" name="item_id" value="<?= $savedItemId ?>">
                    </form>
                <?php endforeach; ?>
                <div class="card-footer bg-light d-none" id="productAddingLabelPreviewPanel">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="fw-semibold"><i class="bi bi-printer text-primary me-1"></i>Generated labels</span>
                        <div class="d-flex align-items-center gap-2">
                            <span class="small text-muted d-none d-sm-inline">Print from the preview below; it will remain on this Product Adding page.</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary pa-btn-xs" id="btnCloseProductAddingLabelPreview" title="Close preview and go back to Bill Items">
                                <i class="bi bi-arrow-left me-1"></i>Back
                            </button>
                        </div>
                    </div>
                    <iframe
                        id="productAddingLabelPreviewFrame"
                        name="productAddingLabelPreviewFrame"
                        title="Product Adding label preview"
                        class="w-100 bg-white border rounded"
                        style="min-height: 640px; height: 640px;"></iframe>
                </div>
            <?php endif; ?>
        </section>
        <div class="modal fade" id="productAddingLabelCountModal" tabindex="-1" aria-labelledby="productAddingLabelCountTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="productAddingLabelCountTitle">Choose label counts</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3 p-3 border rounded-3 bg-light">
                            <label for="productAddingBrandInput" class="form-label small fw-bold text-uppercase text-secondary mb-2">Brand Name (Optional)</label>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control" id="productAddingBrandInput" placeholder="Enter or search brand name..." autocomplete="off" maxlength="100">
                                <input type="hidden" id="productAddingBrandEditId" value="">
                                <button type="button" class="btn btn-outline-primary fw-semibold px-3" id="productAddingBrandSaveBtn" title="Save Brand">
                                    <i class="bi bi-plus-lg me-1"></i>Save
                                </button>
                                <button type="button" class="btn btn-outline-secondary d-none" id="productAddingBrandCancelEditBtn" title="Cancel Edit">
                                    Cancel
                                </button>
                            </div>
                            <div id="productAddingBrandFeedback" class="small mt-2 d-none"></div>
                            <div id="productAddingBrandList" class="mt-2 d-flex flex-wrap gap-2" style="max-height: 110px; overflow-y: auto;"></div>
                            <div class="form-text small">Saved brand names are shared across all concerns.</div>
                        </div>
                        <div id="productAddingLabelCountRows"></div>
                        <div id="productAddingLabelCountError" class="small text-danger mt-2" role="alert"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" id="confirmProductAddingLabelCounts">
                            <i class="bi bi-printer-fill me-1"></i>Generate labels
                        </button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <form action="<?= $formAction ?>" method="POST" enctype="multipart/form-data" id="formPurchaseBill" class="needs-validation <?= !empty($savedBill) ? 'd-none' : '' ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <?php if (str_contains($formAction, '/m/product_adding/store') || !empty($productAddingEdit)): ?>
            <input type="hidden" name="product_adding_redirect" value="1">
        <?php endif; ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="bill_id" value="<?= (int) $bill['id'] ?>">
            <input type="hidden" name="delete_old_variants_on_edit" id="deleteOldVariantsOnEditInput" value="0">
            <input type="hidden" name="regenerate_variant_item_ids" id="regenerateVariantItemIdsInput" value="">
        <?php endif; ?>
        <?php if ((!empty($isDraftPrefill) || !empty($isHeaderPrefill)) && !empty($existingAttachments)): ?>
            <?php foreach ($existingAttachments as $existingAttPath): ?>
                <input type="hidden" name="existing_attachment_paths[]" value="<?= htmlspecialchars((string) $existingAttPath) ?>">
            <?php endforeach; ?>
        <?php endif; ?>

        <div id="purchaseDraftRestoredBanner" class="alert alert-info d-none d-flex align-items-center justify-content-between flex-wrap gap-2 shadow-sm mb-3" role="alert">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-cloud-check fs-5"></i>
                <div>
                    <strong>Unsaved draft restored</strong>
                    <span class="small text-muted ms-1">Your previously entered details were automatically recovered after refresh.</span>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnClearPurchaseDraft">
                <i class="bi bi-trash3 me-1"></i>Clear Draft
            </button>
        </div>

        <!-- Section 1: Purchase & Supplier Details -->
        <div class="card border-0 shadow-sm rounded-3 mb-3" id="purchaseSupplierDetailsCard">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex align-items-center">
                <i class="bi bi-receipt text-primary me-2 fs-6"></i>
                <h6 class="mb-0 fw-bold text-dark">Purchase & Supplier Details</h6>
                <?php if (!empty($isHeaderPrefill)): ?>
                    <span class="badge bg-secondary-subtle text-secondary border ms-auto small">
                        <i class="bi bi-lock-fill me-1"></i>Read-Only (From Purchase Billing)
                    </span>
                <?php endif; ?>
            </div>
            <?php if (!empty($isHeaderPrefill)): ?>
                <style>
                    #purchaseSupplierDetailsCard .card-body input,
                    #purchaseSupplierDetailsCard .card-body select,
                    #purchaseSupplierDetailsCard .card-body textarea,
                    #purchaseSupplierDetailsCard .card-body button {
                        pointer-events: none !important;
                        background-color: #f8f9fa !important;
                        color: #495057 !important;
                    }
                    #purchaseSupplierDetailsCard .card-body button {
                        opacity: 0.65;
                    }
                </style>
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        document.querySelectorAll('#purchaseSupplierDetailsCard .card-body input, #purchaseSupplierDetailsCard .card-body select, #purchaseSupplierDetailsCard .card-body textarea, #purchaseSupplierDetailsCard .card-body button').forEach(function(el) {
                            el.setAttribute('tabindex', '-1');
                            if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
                                el.readOnly = true;
                            }
                        });
                    });
                </script>
            <?php endif; ?>
            <div class="card-body p-3">
                <?php if ($isEdit): ?>
                    <div class="alert alert-info py-2 px-3 mb-2 small">
                        <strong>System Bill No:</strong> <?= htmlspecialchars($bill['bill_no'] ?? '—') ?>
                        <span class="mx-2">|</span>
                        <strong>Supplier Invoice No:</strong> <?= htmlspecialchars($invoiceNumber !== '' ? $invoiceNumber : 'Not recorded') ?>
                        <?php if ($isExchangeBill): ?>
                            <span class="mx-2">|</span>
                            <span class="badge bg-info text-white">Exchange Replacement (<?= htmlspecialchars($bill['exchange_damage_no'] ?: ('DAM #' . (int) $bill['exchange_damage_id'])) ?>) · Invoice Charge ₹0.00</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="row g-2 mb-2">
                    <?php if (empty($selectedCid)): ?>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label small fw-semibold mb-1">Target Concern <span class="text-danger">*</span></label>
                            <select name="concern_id" id="billConcernId" class="form-select form-select-sm" required>
                                <option value="">-- Choose Concern --</option>
                                <?php foreach ($allConcerns ?? [] as $con): ?>
                                    <option value="<?= $con['id'] ?>" <?= ($hasHeaderPrefill && ($bill['concern_id'] ?? 0) == $con['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Target concern is required.</div>
                        </div>
                    <?php endif; ?>

                    <div class="<?= empty($selectedCid) ? 'col-md-2' : 'col-md-3' ?>">
                        <label class="form-label small fw-semibold mb-1">Invoice / Bill No <span class="text-danger">*</span></label>
                        <input type="text" name="supplier_invoice_no" id="billSupplierInvoiceNo" class="form-control form-control-sm text-uppercase" placeholder="e.g. INV-2026-8891" value="<?= htmlspecialchars(mb_strtoupper($invoiceNumber, 'UTF-8')) ?>" oninput="const s=this.selectionStart,e=this.selectionEnd;const u=this.value.toUpperCase();if(this.value!==u){this.value=u;if(s!==null&&e!==null)this.setSelectionRange(s,e);}" required>
                        <div class="invalid-feedback" id="billSupplierInvoiceFeedback" aria-live="polite">Invoice / Bill number is required.</div>
                        <div class="form-text small" id="billSupplierInvoiceStatus" aria-live="polite"></div>
                        <script>
                        document.addEventListener('DOMContentLoaded', function () {
                            const invInput = document.getElementById('billSupplierInvoiceNo');
                            const invFeedback = document.getElementById('billSupplierInvoiceFeedback');
                            const invStatus = document.getElementById('billSupplierInvoiceStatus');
                            if (!invInput) return;
                            const checkInvoiceUrl = <?= json_encode(\App\Core\Controller::url($isProductAddingForm ? '/m/product_adding/check_invoice' : '/m/purchase_billing/check_invoice')) ?>;
                            const csrfVal = <?= json_encode($csrfToken ?? '') ?>;
                            const billIdVal = <?= json_encode((int) ($bill['id'] ?? 0)) ?>;
                            const isProdAdd = <?= json_encode(!empty($isProductAddingForm) ? '1' : '0') ?>;

                            const runInvoiceCheck = async function () {
                                const val = invInput.value.trim();
                                if (!val) {
                                    invInput.classList.remove('is-invalid');
                                    invInput.setCustomValidity('');
                                    if (invFeedback) invFeedback.textContent = 'Invoice / Bill number is required.';
                                    if (invStatus) { invStatus.textContent = ''; invStatus.className = 'form-text small'; }
                                    return;
                                }
                                const fd = new FormData();
                                fd.append('csrf_token', csrfVal);
                                fd.append('supplier_invoice_no', val);
                                fd.append('concern_id', document.getElementById('billConcernId')?.value || '');
                                fd.append('supplier_id', document.getElementById('supplierSelect')?.value || '');
                                fd.append('bill_id', String(billIdVal));
                                fd.append('product_adding_redirect', isProdAdd);
                                try {
                                    const res = await fetch(checkInvoiceUrl, {
                                        method: 'POST',
                                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                        body: fd
                                    });
                                    const data = await res.json();
                                    if (data && data.duplicate) {
                                        const msg = data.message || 'Duplicate Invoice Number.';
                                        invInput.classList.add('is-invalid');
                                        invInput.setCustomValidity(msg);
                                        if (invFeedback) invFeedback.textContent = msg;
                                        if (invStatus) { invStatus.textContent = ''; invStatus.className = 'form-text small'; }
                                    } else if (data && data.success) {
                                        invInput.classList.remove('is-invalid');
                                        invInput.setCustomValidity('');
                                        if (invFeedback) invFeedback.textContent = 'Invoice / Bill number is required.';
                                        if (invStatus) {
                                            invStatus.textContent = 'Invoice number is available.';
                                            invStatus.className = 'form-text small text-success';
                                        }
                                    }
                                } catch (e) {}
                            };

                            invInput.addEventListener('blur', runInvoiceCheck);
                            invInput.addEventListener('change', runInvoiceCheck);
                            document.getElementById('billConcernId')?.addEventListener('change', function () {
                                if (invInput.value.trim()) runInvoiceCheck();
                            });
                            document.getElementById('supplierSelect')?.addEventListener('change', function () {
                                if (invInput.value.trim()) runInvoiceCheck();
                            });
                        });
                        </script>
                    </div>

                    <div class="<?= empty($selectedCid) ? 'col-md-3' : 'col-md-4' ?>">
                        <label class="form-label small fw-semibold mb-1">Supplier <?= $supplierIsOptional ? '<span class="text-muted">(optional)</span>' : '<span class="text-danger">*</span>' ?></label>
                        <?php
                        $selectedSupplierLabel = '';
                        $selectedSupplierId = (int) ($bill['supplier_id'] ?? 0);
                        if ($selectedSupplierId > 0) {
                            foreach ($suppliers as $sup) {
                                if ((int) $sup['id'] === $selectedSupplierId) {
                                    $selectedSupplierLabel = $sup['name'] . (!empty($sup['company_name']) ? ' (' . $sup['company_name'] . ')' : '');
                                    break;
                                }
                            }
                        }
                        ?>
                        <div class="input-group input-group-sm flex-nowrap">
                            <select name="supplier_id" id="supplierSelect" class="d-none" <?= $supplierIsOptional ? '' : 'required' ?>>
                                <option value=""><?= $supplierIsOptional ? '-- No supplier --' : '-- Select registered supplier --' ?></option>
                                <?php foreach ($suppliers as $sup): ?>
                                    <option value="<?= (int) $sup['id'] ?>" data-concern-id="<?= (int) ($sup['concern_id'] ?? 0) ?>" data-district="<?= htmlspecialchars($sup['district'] ?? '') ?>" <?= $selectedSupplierId === (int) $sup['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($sup['name']) ?> <?= !empty($sup['company_name']) ? ('(' . htmlspecialchars($sup['company_name']) . ')') : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="position-relative flex-grow-1" style="min-width: 0;">
                                <input type="text"
                                       id="supplierSearchInput"
                                       class="form-control form-control-sm"
                                       placeholder="Type supplier name..."
                                       autocomplete="off"
                                       value="<?= htmlspecialchars($selectedSupplierLabel) ?>">
                                <div id="supplierAutocompleteMenu" class="dropdown-menu shadow-sm" style="min-width: 100%; width: max-content; max-width: min(440px, 90vw); max-height: 260px; overflow-y: auto; overflow-x: hidden; z-index: 1055;"></div>
                            </div>
                            <button type="button" class="btn btn-outline-secondary text-nowrap px-2" id="viewSupplierBtn" title="View Suppliers">
                                <i class="bi bi-eye"></i> View
                            </button>
                            <?php if (!empty($allowQuickSupplier)): ?>
                                <button type="button" class="btn btn-outline-primary text-nowrap px-2" id="openQuickSupplier" data-bs-toggle="modal" data-bs-target="#modalQuickSupplier">
                                    <i class="bi bi-plus-lg"></i> Add
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="invalid-feedback">Please choose a supplier.</div>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Purchase Date <span class="text-danger">*</span></label>
                        <input type="date" name="bill_date" class="form-control form-control-sm" value="<?= htmlspecialchars($hasHeaderPrefill ? ($bill['bill_date'] ?? date('Y-m-d')) : date('Y-m-d')) ?>" required>
                        <div class="invalid-feedback">Valid purchase date is required.</div>
                    </div>

                    <?php $attachmentRequired = !($hasHeaderPrefill && (!empty($existingAttachments) || $isDirectStockBill || $isExchangeBill)); ?>
                    <div class="<?= empty($selectedCid) ? 'col-md-2' : 'col-md-3' ?>">
                        <label class="form-label small fw-semibold mb-1">Invoice Attachment <?= $attachmentRequired ? '<span class="text-danger">*</span>' : '<span class="text-muted fw-normal">(Optional)</span>' ?></label>
                        <input type="file" name="attachments[]" id="billAttachments" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.avif,.pdf" multiple <?= $attachmentRequired ? 'required' : '' ?>>
                        <div class="invalid-feedback" id="billAttachmentsError">Please choose at least one tax invoice / bill attachment file (JPG, PNG, WEBP, or PDF).</div>
                        <div id="billAttachmentsPreview" class="d-flex flex-wrap gap-2 mt-2 d-none"></div>
                        <div id="matchedAttachmentsPreview" class="mt-2 small d-none"></div>
                        <?php if (!empty($existingAttachments)): ?>
                            <div class="mt-2 small">
                                <span class="d-block text-muted mb-1">Existing invoice attachment(s):</span>
                                <div class="d-flex flex-wrap gap-2">
                                <?php
                                foreach ($existingAttachments as $index => $attachmentPath):
                                    $attUrl = \App\Services\CloudinaryService::url($attachmentPath);
                                    $isPdfAtt = str_ends_with(strtolower((string) $attachmentPath), '.pdf');
                                    ?>
                                    <?php if ($isPdfAtt): ?>
                                        <a href="<?= htmlspecialchars($attUrl) ?>" target="_blank" rel="noopener" class="border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center text-decoration-none text-danger" style="width:68px;" title="Open PDF">
                                            <i class="bi bi-file-earmark-pdf fs-4 my-1"></i>
                                            <span class="text-muted text-truncate w-100 text-center" style="font-size:0.62rem;">PDF #<?= $index + 1 ?></span>
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= htmlspecialchars($attUrl) ?>" target="_blank" rel="noopener" class="border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center text-decoration-none" style="width:68px;" title="View Attachment <?= $index + 1 ?>">
                                            <img src="<?= htmlspecialchars($attUrl) ?>" alt="Attachment <?= $index + 1 ?>" class="rounded-1" style="width:58px;height:44px;object-fit:cover;">
                                            <span class="text-muted text-truncate w-100 text-center" style="font-size:0.62rem;">File #<?= $index + 1 ?></span>
                                        </a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                $defaultGlobalTaxMode = $bill['tax_mode'] ?? 'Include GST';
                $defaultGlobalGstType = $bill['gst_type'] ?? 'Exempted';
                $defaultGlobalTaxInputType = $bill['tax_input_type'] ?? 'Percentage';
                if ($hasHeaderPrefill && !empty($existingItems)) {
                    $firstItem = $existingItems[0];
                    $defaultGlobalTaxMode = $firstItem['tax_mode'] ?? 'Include GST';
                    $defaultGlobalGstType = $firstItem['gst_type'] ?? 'Exempted';
                    $defaultGlobalTaxInputType = $firstItem['tax_input_type'] ?? 'Percentage';
                }
                ?>
                <!-- Row 2: Payment, Overall Tax Controls & Notes -->
                <div class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Payment Status</label>
                        <select name="payment_status" id="billPaymentStatus" class="form-select form-select-sm">
                            <option value="unpaid" <?= ($bill['payment_status'] ?? '') === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                            <option value="partial" <?= ($bill['payment_status'] ?? '') === 'partial' ? 'selected' : '' ?>>Partial</option>
                            <option value="paid" <?= ($bill['payment_status'] ?? '') === 'paid' ? 'selected' : '' ?>>Paid</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Payment Method</label>
                        <select name="payment_method" id="billPaymentMethod" class="form-select form-select-sm">
                            <?php if (!isset($paymentMethods[$currentPaymentMethod]) && !empty($bill['payment_method'])): ?>
                                <option value="<?= htmlspecialchars($bill['payment_method']) ?>" selected>
                                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $bill['payment_method']))) ?> (Existing)
                                </option>
                            <?php endif; ?>
                            <?php foreach ($paymentMethods as $value => $label): ?>
                                <option value="<?= htmlspecialchars($value) ?>" <?= $currentPaymentMethod === $value ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Tax Mode</label>
                        <select id="globalTaxMode" name="global_tax_mode" class="form-select form-select-sm" onchange="syncGlobalTaxControlsToAllRows()">
                            <option value="Exclude GST" <?= $defaultGlobalTaxMode === 'Exclude GST' ? 'selected' : '' ?>>Exclude GST</option>
                            <option value="Include GST" <?= $defaultGlobalTaxMode === 'Include GST' ? 'selected' : '' ?>>Include GST</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">GST Type</label>
                        <select id="globalGstType" name="global_gst_type" class="form-select form-select-sm" onchange="syncGlobalTaxControlsToAllRows()">
                            <option value="Exempted" <?= $defaultGlobalGstType === 'Exempted' ? 'selected' : '' ?>>Exempted</option>
                            <option value="Both (CGST and SGST)" <?= $defaultGlobalGstType === 'Both (CGST and SGST)' ? 'selected' : '' ?>>Both (CGST & SGST)</option>
                            <option value="CGST" <?= $defaultGlobalGstType === 'CGST' ? 'selected' : '' ?>>CGST</option>
                            <option value="SGST" <?= $defaultGlobalGstType === 'SGST' ? 'selected' : '' ?>>SGST</option>
                            <option value="IGST" <?= $defaultGlobalGstType === 'IGST' ? 'selected' : '' ?>>IGST</option>
                        </select>
                    </div>
                    <input type="hidden" id="globalTaxInputType" name="global_tax_input_type" value="<?= htmlspecialchars($defaultGlobalTaxInputType ?: 'Percentage') ?>">
                    <div class="col-md">
                        <label class="form-label small fw-semibold mb-1">Purchase Notes</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Gate pass / vehicle / notes" value="<?= htmlspecialchars($hasHeaderPrefill ? ($bill['notes'] ?? '') : '') ?>">
                    </div>
                </div>
            </div>
        </div>

        <?php if ($isProductAddingForm): ?>
        <!-- Section 2: Items in a Single Row with One-by-One Sections -->
        <div class="card border-0 shadow-sm rounded-3 mb-4">
            <!-- Single Row Navigation Header -->
            <div class="card-header bg-white py-3 border-bottom">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <ul class="nav nav-pills p-1 bg-light rounded-3 gap-1" id="purchaseSectionTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active px-3 py-2 fw-semibold d-flex align-items-center gap-2" id="tabRollsBtn" data-bs-toggle="pill" data-bs-target="#paneRolls" type="button" role="tab">
                                <i class="bi bi-layers text-primary"></i> Individual Fabric Rolls
                                <span class="badge bg-primary rounded-pill" id="rollBadgeCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link px-3 py-2 fw-semibold d-flex align-items-center gap-2" id="tabOtherBtn" data-bs-toggle="pill" data-bs-target="#paneOther" type="button" role="tab">
                                <i class="bi bi-box-seam text-success"></i> Other Garment Supplies
                                <span class="badge bg-success rounded-pill" id="otherBadgeCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link px-3 py-2 fw-semibold d-flex align-items-center gap-2" id="tabFinishedBtn" data-bs-toggle="pill" data-bs-target="#paneFinished" type="button" role="tab">
                                <i class="bi bi-tag text-purple" style="color: #8b5cf6;"></i> Finished Goods
                                <span class="badge bg-secondary rounded-pill" id="finishedBadgeCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link px-3 py-2 fw-semibold d-flex align-items-center gap-2 text-dark" id="tabAllBtn" data-bs-toggle="pill" data-bs-target="#paneAll" type="button" role="tab">
                                <i class="bi bi-grid-3x3-gap"></i> All Sections Overview
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Tab Panes: One-by-One Sections -->
            <div class="card-body p-3 p-md-4">
                <div id="itemsValidationError" class="alert alert-danger py-2 small d-none mb-3" role="alert">
                    Add at least one item with all required details before saving this purchase.
                </div>
                <div class="tab-content" id="purchaseSectionContent">

                    <!-- ========================================== -->
                    <!-- 1. INDIVIDUAL FABRIC ROLLS (EXACT IMAGE 1) -->
                    <!-- ========================================== -->
                    <div class="tab-pane fade show active" id="paneRolls" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-layers text-primary me-1"></i> Individual Fabric Rolls (<span id="rollCountHeader">0</span>)</h6>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm px-3" onclick="addRollRow()">
                                <i class="bi bi-plus-circle me-1"></i> Add Row
                            </button>
                        </div>

                        <!-- Autocomplete Datalists for Color and Design Patterns -->
                        <datalist id="rollColorList">
                            <?php foreach ($savedColors ?? [] as $sc): ?>
                                <option value="<?= htmlspecialchars($sc['color']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <datalist id="rollPatternList">
                            <?php foreach ($savedDesigns ?? [] as $sd): ?>
                                <option value="<?= htmlspecialchars($sd['design_name']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>

                        <!-- Inline Roll Entry Table -->
                        <div class="<?= $isProductAddingForm ? 'table-responsive pb-1' : '' ?> mb-3"<?= $isProductAddingForm ? '' : ' style="overflow: visible;"' ?>>
                            <table class="table table-sm table-bordered align-middle mb-0" id="rollsEntryTable" style="table-layout: fixed; width: 100%;<?= $isProductAddingForm ? ' min-width: 1180px;' : '' ?>">
                                <thead class="table-light small text-uppercase text-muted text-nowrap">
                                    <tr>
                                        <th class="text-center px-1" style="width: 3%;">#</th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '11%' : '13%' ?>;">Fabric Name <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '8%' : '10%' ?>;">Color <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '8%' : '10%' ?>;">Pattern <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '6%' : '7%' ?>;">Qty <span class="text-danger">*</span></th>
                                        <th class="px-1 text-center" style="width: <?= $isProductAddingForm ? '8%' : '9%' ?>; line-height: 1.15;">Overall<br>Weight <span class="fw-normal">(kg)</span> <span class="text-danger">*</span></th>
                                        <th class="px-1 text-center" style="width: <?= $isProductAddingForm ? '8%' : '9%' ?>; line-height: 1.15;">Unit<br>Price <span class="fw-normal">(₹)</span> <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '9%' : '12%' ?>;">HSN</th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '10%' : '13%' ?>;">GST</th>
                                        <?php if ($isProductAddingForm): ?>
                                            <th class="px-1" style="width: 10%;">Purchase Date</th>
                                            <th class="px-1" style="width: 10%;">Expiry Date</th>
                                        <?php endif; ?>
                                        <th class="px-1 text-center" style="width: <?= $isProductAddingForm ? '7%' : '10%' ?>;">Photo</th>
                                        <th class="text-center px-1" style="width: <?= $isProductAddingForm ? '3%' : '4%' ?>;">Del</th>
                                    </tr>
                                </thead>
                                <tbody id="rollsContainer"></tbody>
                            </table>
                        </div>

                        <div id="noRollsPlaceholder" class="p-4 bg-light rounded-3 text-center text-muted mb-3">
                            <i class="bi bi-layers fs-3 d-block mb-1 text-secondary"></i>
                            No fabric rolls added. Click <strong>+ Add Fabric Roll</strong> to add roll items.
                        </div>

                        <!-- Fabric Rolls Inventory & Details Table (Hidden to keep single-table entry) -->
                        <div class="card border mb-3 shadow-none rounded-3 d-none">
                            <div class="card-header bg-white py-2 px-3 border-bottom d-flex align-items-center">
                                <i class="bi bi-table text-primary me-2"></i>
                                <span class="fw-bold small text-dark">Fabric Rolls Inventory & Details Table</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered align-middle mb-0 text-center small" id="rollsInventoryTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 40px;">#</th>
                                            <th style="width: 60px;">PHOTO</th>
                                            <th>ROLL CODE</th>
                                            <th>HSN</th>
                                            <th>COLOR / SHADE</th>
                                            <th>DESIGN / PATTERN</th>
                                            <th>OVERALL WEIGHT (KG)</th>
                                            <th>UNIT PRICE (₹)</th>
                                            <th>QTY</th>
                                            <th>TOTAL</th>
                                            <th>GST TYPE</th>
                                            <th>TAX</th>
                                            <th class="table-success text-success fw-bold">TOTAL VALUE (TAX+TOTAL)</th>
                                        </tr>
                                    </thead>
                                    <tbody id="rollsInventoryTableBody">
                                        <tr><td colspan="13" class="text-center py-3 text-muted">Add fabric rolls to see inventory details.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Batch Metrics Summary (Matching Image 1 & 2) -->
                        <div class="p-3 rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-3 shadow-none" style="background: #eef2ff; border: 1px solid #c7d2fe;">
                            <div>
                                <div class="fw-bold text-primary mb-0"><i class="bi bi-calculator me-1"></i> Batch Metrics Summary</div>
                                <small class="text-muted">Totals are calculated from the rolls in this purchase.</small>
                            </div>
                            <div class="d-flex flex-wrap gap-4 text-center">
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total Rolls</small>
                                    <span class="fw-bold text-dark fs-6" id="metricRolls">1 Roll</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total Qty</small>
                                    <span class="fw-bold text-dark fs-6" id="metricRq">1</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Colors / Shades</small>
                                    <span class="fw-bold text-dark fs-6" id="metricColorsDesigns">0 Colors</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total Weight</small>
                                    <span class="fw-bold text-primary fs-6" id="metricWeight">0.00 kg</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total incl. Tax</small>
                                    <span class="fw-bold text-success fs-5" id="metricTotalInclTax">₹0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ============================================== -->
                    <!-- 2. OTHER GARMENT SUPPLIES (EXACT IMAGE 2)      -->
                    <!-- ============================================== -->
                    <div class="tab-pane fade" id="paneOther" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-box-seam text-success me-1"></i> Other Garment Supplies</h6>
                                <small class="text-muted">Optional non-fabric products received on this invoice.</small>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm px-3" onclick="addOtherRow()">
                                <i class="bi bi-plus-circle me-1"></i> Add Row
                            </button>
                        </div>

                        <!-- Inline Supply Entry Table -->
                        <div class="<?= $isProductAddingForm ? 'table-responsive pb-1' : '' ?> mb-3"<?= $isProductAddingForm ? '' : ' style="overflow: visible;"' ?>>
                            <table class="table table-sm table-bordered align-middle mb-0" id="otherEntryTable" style="table-layout: fixed; width: 100%;<?= $isProductAddingForm ? ' min-width: 1100px;' : '' ?>">
                                <thead class="table-light small text-uppercase text-muted text-nowrap">
                                    <tr>
                                        <th class="text-center px-1" style="width: 4%;">#</th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '20%' : '25%' ?>;">Item Name <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '7%' : '9%' ?>;">Qty <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '11%' : '14%' ?>;">Unit <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '9%' : '12%' ?>;">Price (₹) <span class="text-danger">*</span></th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '11%' : '14%' ?>;">HSN</th>
                                        <th class="px-1" style="width: <?= $isProductAddingForm ? '14%' : '18%' ?>;">GST</th>
                                        <?php if ($isProductAddingForm): ?>
                                            <th class="px-1" style="width: 10%;">Purchase Date</th>
                                            <th class="px-1" style="width: 10%;">Expiry Date</th>
                                        <?php endif; ?>
                                        <th class="text-center px-1" style="width: 4%;">Del</th>
                                    </tr>
                                </thead>
                                <tbody id="garmentOtherContainer"></tbody>
                            </table>
                        </div>

                        <div id="noSuppliesPlaceholder" class="p-4 bg-light rounded-3 text-center text-muted mb-3">
                            <i class="bi bi-inbox fs-3 d-block mb-1 text-secondary"></i>
                            No general supplies added. Click <strong>+ Add Supply</strong> to add buttons, threads, zippers or trims.
                        </div>

                        <!-- Other Garment Supplies Details Table (Hidden to keep single-table entry) -->
                        <div class="card border mb-3 shadow-none rounded-3 d-none">
                            <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-table text-success me-2"></i>
                                    <span class="fw-bold small text-dark">Other Garment Supplies Details Table</span>
                                </div>
                                <span class="badge bg-light text-dark border font-monospace" id="otherItemsCountBadge">0 Items</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered align-middle mb-0 text-center small" id="otherSuppliesTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 40px;">#</th>
                                            <th>ITEM NAME / DESCRIPTION</th>
                                            <th>HSN</th>
                                            <th>QUANTITY</th>
                                            <th>UNIT</th>
                                            <th>UNIT PRICE</th>
                                            <th>BASE VALUE</th>
                                            <th>GST TYPE</th>
                                            <th>TAX</th>
                                            <th class="table-success text-success fw-bold">TOTAL VALUE</th>
                                        </tr>
                                    </thead>
                                    <tbody id="otherSuppliesTableBody">
                                        <tr><td colspan="10" class="text-center py-3 text-muted">Add garment supplies to see their purchase details.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Other Garment Supplies Metrics Summary -->
                        <div class="p-3 rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-3 shadow-none" style="background: #ecfdf5; border: 1px solid #a7f3d0;">
                            <div>
                                <div class="fw-bold text-success mb-0"><i class="bi bi-calculator me-1"></i> Supplies Metrics Summary</div>
                                <small class="text-muted">Totals are calculated from the garment supplies in this purchase.</small>
                            </div>
                            <div class="d-flex flex-wrap gap-4 text-center">
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total Items</small>
                                    <span class="fw-bold text-dark fs-6" id="metricOtherItems">0 Items</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total Qty</small>
                                    <span class="fw-bold text-dark fs-6" id="metricOtherQty">0</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Subtotal</small>
                                    <span class="fw-bold text-dark fs-6" id="metricOtherSubtotal">₹0.00</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Tax</small>
                                    <span class="fw-bold text-primary fs-6" id="metricOtherTax">₹0.00</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total incl. Tax</small>
                                    <span class="fw-bold text-success fs-5" id="metricOtherTotalInclTax">₹0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ============================================== -->
                    <!-- 3. FINISHED GOODS (BASED ON REFERENCE IMAGE 3) -->
                    <!-- ============================================== -->
                    <div class="tab-pane fade" id="paneFinished" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h6 class="fw-bold mb-0 text-dark" style="color: #6d28d9;"><i class="bi bi-tag text-purple me-1"></i> Finished Goods / Apparel Items</h6>
                                <small class="text-muted">Record complete garments, t-shirts, shirts or series packs received into inventory.</small>
                            </div>
                            <button type="button" class="btn btn-sm text-white px-3 fw-semibold shadow-sm" style="background: #8b5cf6;" onclick="addFinishedRow()">
                                <i class="bi bi-plus-circle me-1"></i> Add Finished Good
                            </button>
                        </div>

                        <!-- Search & Category Filter for Finished Goods -->
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3 p-2 bg-light border rounded-3" id="fgSearchToolbar">
                            <div class="input-group input-group-sm" style="max-width: 340px;">
                                <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" id="fgSearchInput" class="form-control" placeholder="Search item name, category, subcategory, ID..." onkeydown="if(event.key==='Enter'){event.preventDefault();return false;}">
                            </div>
                            <select id="fgCategoryFilter" class="form-select form-select-sm" style="max-width: 220px;">
                                <option value="">All Categories</option>
                            </select>
                            <button type="button" id="fgSearchClearBtn" class="btn btn-outline-secondary btn-sm d-none">
                                <i class="bi bi-x-lg"></i> Clear
                            </button>
                            <span id="fgSearchCountBadge" class="badge bg-white text-dark border ms-auto"></span>
                        </div>

                        <!-- Dynamic Finished Goods Input Cards -->
                        <div id="finishedGoodsContainer"></div>

                        <div id="noFinishedPlaceholder" class="p-4 bg-light rounded-3 text-center text-muted mb-3">
                            <i class="bi bi-tag fs-3 d-block mb-1 text-secondary"></i>
                            No finished goods added. Click <strong>+ Add Finished Good</strong> to add ready apparel.
                        </div>

                        <!-- Finished Goods Inventory & Details Table (Hidden to keep single-table entry) -->
                        <div class="card border mb-3 shadow-none rounded-3 d-none">
                            <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-table text-purple me-2" style="color:#8b5cf6;"></i>
                                    <span class="fw-bold small text-dark">Finished Goods Inventory & Details Table</span>
                                </div>
                                <span class="badge bg-light text-dark border font-monospace" id="finishedItemsCountBadge">0 Items</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered align-middle mb-0 text-center small" id="finishedGoodsTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 40px;">#</th>
                                            <th>PRODUCT</th>
                                            <th>HSN</th>
                                            <th>QTY</th>
                                            <th>UNIT PRICE OF SUPPLIER COST (₹)</th>
                                            <th>GST TYPE</th>
                                            <th>TAX</th>
                                            <th class="table-success text-success fw-bold">TOTAL VALUE</th>
                                        </tr>
                                    </thead>
                                    <tbody id="finishedGoodsTableBody">
                                        <tr><td colspan="8" class="text-center py-3 text-muted">Add finished goods to see inventory details.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Finished Goods Metrics Summary -->
                        <div class="p-3 rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-3 shadow-none" style="background: #f5f3ff; border: 1px solid #ddd6fe;">
                            <div>
                                <div class="fw-bold mb-0" style="color: #6d28d9;"><i class="bi bi-calculator me-1"></i> Finished Goods Metrics Summary</div>
                                <small class="text-muted">Totals are calculated from the finished goods in this purchase.</small>
                            </div>
                            <div class="d-flex flex-wrap gap-4 text-center">
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Styles / Variants</small>
                                    <span class="fw-bold text-dark fs-6" id="metricFgStyles">0 Styles</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total Qty</small>
                                    <span class="fw-bold text-dark fs-6" id="metricFgQty">0 pcs</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total Weight</small>
                                    <span class="fw-bold text-primary fs-6" id="metricFgWeight">0.00 kg</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Subtotal</small>
                                    <span class="fw-bold text-dark fs-6" id="metricFgSubtotal">₹0.00</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Tax</small>
                                    <span class="fw-bold text-primary fs-6" id="metricFgTax">₹0.00</span>
                                </div>
                                <div>
                                    <small class="text-muted text-uppercase d-block fw-semibold">Total incl. Tax</small>
                                    <span class="fw-bold text-success fs-5" id="metricFgTotalInclTax">₹0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ============================================== -->
                    <!-- 4. ALL SECTIONS OVERVIEW                       -->
                    <!-- ============================================== -->
                    <div class="tab-pane fade" id="paneAll" role="tabpanel">
                        <div class="alert alert-light border small text-muted mb-4 d-flex align-items-center">
                            <i class="bi bi-info-circle me-2 text-primary fs-5"></i>
                            <span>Quick overview of all 3 purchase categories. Click any card to navigate directly into that section.</span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="card border p-3 rounded-3 text-center bg-light h-100">
                                    <div class="fw-bold text-primary mb-1"><i class="bi bi-layers me-1"></i> Fabric Rolls</div>
                                    <div class="fs-4 fw-bold text-dark my-1" id="overviewRollsVal">₹0.00</div>
                                    <div class="small text-muted mb-3"><span id="overviewRollsCount">0</span> roll(s) &bull; <span id="overviewRollsWeight">0.00</span> kg</div>
                                    <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="document.getElementById('tabRollsBtn').click();">
                                        Open Rolls Section
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card border p-3 rounded-3 text-center bg-light h-100">
                                    <div class="fw-bold text-success mb-1"><i class="bi bi-box-seam me-1"></i> Other Garment Supplies</div>
                                    <div class="fs-4 fw-bold text-dark my-1" id="overviewOtherVal">₹0.00</div>
                                    <div class="small text-muted mb-3"><span id="overviewOtherCount">0</span> supply item(s)</div>
                                    <button type="button" class="btn btn-sm btn-outline-success w-100" onclick="document.getElementById('tabOtherBtn').click();">
                                        Open Supplies Section
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card border p-3 rounded-3 text-center bg-light h-100">
                                    <div class="fw-bold text-purple mb-1" style="color:#8b5cf6;"><i class="bi bi-tag me-1"></i> Finished Goods</div>
                                    <div class="fs-4 fw-bold text-dark my-1" id="overviewFinishedVal">₹0.00</div>
                                    <div class="small text-muted mb-3"><span id="overviewFinishedCount">0</span> finished style(s)</div>
                                    <button type="button" class="btn btn-sm text-white w-100" style="background:#8b5cf6;" onclick="document.getElementById('tabFinishedBtn').click();">
                                        Open Finished Goods Section
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
        <?php else: ?>
        <!-- Section 2 (Purchase Billing Simplified): Single Inline Entry Table -->
        <div class="card border-0 shadow-sm rounded-3 mb-3" id="simplePurchaseBillingSection">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-table text-primary fs-6"></i>
                    <h6 class="mb-0 fw-bold text-dark">Purchase Billing Items</h6>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-light text-dark border" id="simpleItemsCountBadge">0 Items</span>
                    <button type="button" class="btn btn-primary btn-sm px-3" onclick="addSimplePurchaseRow()">
                        <i class="bi bi-plus-circle me-1"></i> Add Row
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div style="overflow: visible;">
                    <table class="table table-sm table-bordered align-middle mb-0" id="simplePurchaseEntryTable" style="table-layout: fixed; width: 100%;">
                        <thead class="table-light small text-uppercase text-muted text-nowrap">
                            <tr>
                                <th class="text-center px-1" style="width: 3%;">#</th>
                                <th class="px-1" style="width: 14%;">Type <span class="text-danger">*</span></th>
                                <th class="px-1" style="width: 20%;">Name <span class="text-danger">*</span></th>
                                <th class="px-1" style="width: 13%;">HSN</th>
                                <th class="px-1" style="width: 8%;">Qty <span class="text-danger">*</span></th>
                                <th class="px-1" style="width: 10%;">Line Price <span class="text-danger">*</span></th>
                                <th class="text-center px-1" style="width: 14%;">GST (%)</th>
                                <th class="text-end px-1 bg-success bg-opacity-10 text-success" style="width: 14%;">Total</th>
                                <th class="text-center px-1" style="width: 4%;">Del</th>
                            </tr>
                        </thead>
                        <tbody id="simplePurchaseItemsContainer"></tbody>
                    </table>
                </div>
                <div id="noSimpleItemsPlaceholder" class="text-center py-4 text-muted bg-light border-top" style="display: none;">
                    No items added yet. Click <strong>"+ Add Row"</strong> to begin.
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Section 3: Summary & Total Price Card (Exact Image 2 Bottom Layout) -->
        <div class="card border-0 shadow-sm rounded-3 mb-4 p-3 bg-white">
            <div class="row align-items-center justify-content-end">
                <div class="col-md-5 col-lg-4 text-end">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-secondary fw-semibold">Subtotal</span>
                        <span class="fw-bold text-dark fs-6" id="summarySubtotal">₹0.00</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-secondary fw-semibold">Taxes</span>
                        <span class="fw-bold text-dark fs-6" id="summaryTaxes">₹0.00</span>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="fw-bold text-dark fs-5">Total Price</span>
                        <span class="fw-bold fs-3" style="color: #16a34a;" id="summaryTotalPrice">₹0.00</span>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <a href="<?= $backUrl ?>" class="btn btn-light border px-4 py-2 fw-semibold text-secondary">
                            Cancel
                        </a>
                        <button type="submit" class="btn text-white px-4 py-2 fw-semibold shadow-sm rounded-2 d-flex align-items-center gap-2" style="background: var(--primary);" id="btnSavePurchase">
                            <i class="bi bi-check-circle fs-6"></i> <?= htmlspecialchars($submitLabel) ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<?php if (!empty($allowQuickSupplier)): ?>
<div class="modal fade" id="modalQuickSupplier" tabindex="-1" aria-labelledby="modalQuickSupplierLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <form id="quickSupplierForm" class="modal-content needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
            <input type="hidden" name="supplier_id" id="quickSupplierId" value="">
            <?php if (!empty($selectedCid)): ?>
                <input type="hidden" name="concern_id" value="<?= (int) $selectedCid ?>">
            <?php else: ?>
                <div class="modal-header border-bottom-0 pb-0">
                    <h5 class="modal-title fw-bold" id="modalQuickSupplierLabel">Add Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-3">
            <?php endif; ?>
            <?php if (!empty($selectedCid)): ?>
                <div class="modal-header border-bottom-0 pb-0">
                    <h5 class="modal-title fw-bold" id="modalQuickSupplierLabel">Add Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-3">
            <?php endif; ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Person / Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required minlength="2" maxlength="150">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Company / Mill Name <span class="text-danger">*</span></label>
                            <input type="text" name="company_name" class="form-control" required minlength="2" maxlength="150">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Phone <span class="text-danger">*</span></label>
                            <input type="tel" name="phone" class="form-control" required pattern="[6-9][0-9]{9}" minlength="10" maxlength="10" inputmode="numeric" placeholder="10-digit mobile number" title="Enter a valid 10-digit mobile number starting with 6-9" oninput="this.value=this.value.replace(/\D/g,'').slice(0,10)">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">GSTIN</label>
                            <input type="text" name="gstin" class="form-control text-uppercase font-monospace" maxlength="15" pattern="[0-9]{2}[A-Za-z]{5}[0-9]{4}[A-Za-z]{1}[1-9A-Za-z]{1}[Zz][0-9A-Za-z]{1}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" id="quickSupplierEmail" class="form-control" maxlength="150" placeholder="e.g. supplier@company.com" pattern="^[^\s@]+@[^\s@]+\.[^\s@]{2,}$" title="Enter a valid email address (e.g. name@domain.com)">
                            <div class="invalid-feedback">Enter a valid email address (e.g. name@domain.com).</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">District <span class="text-danger">*</span></label>
                            <input type="text" name="district" class="form-control" required minlength="2">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Address <span class="text-danger">*</span></label>
                            <textarea name="address" class="form-control" rows="2" required minlength="3"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">State <span class="text-danger">*</span></label>
                            <input type="text" name="state" class="form-control" required minlength="2" placeholder="Enter state">
                        </div>
                    </div>
                    <div class="alert alert-danger mt-3 mb-0 d-none" id="quickSupplierError" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="saveQuickSupplier">
                        <i class="bi bi-check-circle me-1"></i> Save &amp; Select Supplier
                    </button>
                </div>
        </form>
    </div>
</div>
<script>
(function () {
    const form = document.getElementById('quickSupplierForm');
    const supplierSelect = document.getElementById('supplierSelect');
    const saveButton = document.getElementById('saveQuickSupplier');
    const errorBox = document.getElementById('quickSupplierError');
    const idInput = document.getElementById('quickSupplierId');
    const titleEls = document.querySelectorAll('#modalQuickSupplier #modalQuickSupplierLabel');
    const openBtn = document.getElementById('openQuickSupplier');
    if (!form || !supplierSelect || !saveButton || !errorBox) return;

    const resetQuickSupplierModalMode = function () {
        form.reset();
        if (idInput) idInput.value = '';
        const emailEl = document.getElementById('quickSupplierEmail');
        if (emailEl) emailEl.classList.remove('is-invalid');
        titleEls.forEach(function (el) { el.textContent = 'Add Supplier'; });
        saveButton.innerHTML = '<i class="bi bi-check-circle me-1"></i> Save & Select Supplier';
        errorBox.classList.add('d-none');
    };

    const quickEmailInput = document.getElementById('quickSupplierEmail');
    const isValidQuickEmail = function (val) {
        return val === '' || /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val);
    };
    if (quickEmailInput) {
        quickEmailInput.addEventListener('input', function () {
            const trimmed = this.value.trim();
            if (trimmed !== this.value && !this.value.endsWith(' ')) {
                this.value = trimmed;
            }
            if (trimmed === '' || isValidQuickEmail(trimmed)) {
                this.classList.remove('is-invalid');
                this.setCustomValidity('');
            } else {
                this.setCustomValidity('Enter a valid email address (e.g. name@domain.com).');
            }
        });
        quickEmailInput.addEventListener('blur', function () {
            this.value = this.value.trim();
            const ok = isValidQuickEmail(this.value);
            this.classList.toggle('is-invalid', !ok);
            this.setCustomValidity(ok ? '' : 'Enter a valid email address (e.g. name@domain.com).');
        });
    }

    if (openBtn) {
        openBtn.addEventListener('click', resetQuickSupplierModalMode);
        openBtn.addEventListener('click', function () {
            const mainConcern = document.getElementById('billConcernId');
            const modalConcern = form.querySelector('select[name="concern_id"]');
            if (mainConcern && modalConcern) {
                modalConcern.value = mainConcern.value;
            }
        });
    }

    window.openQuickSupplierEdit = function (sup) {
        if (!sup || !sup.id) return;
        resetQuickSupplierModalMode();
        if (idInput) idInput.value = String(sup.id);
        titleEls.forEach(function (el) { el.textContent = 'Edit Supplier'; });
        saveButton.innerHTML = '<i class="bi bi-check-circle me-1"></i> Update Supplier';
        ['name', 'company_name', 'phone', 'gstin', 'email', 'district', 'address', 'state'].forEach(function (field) {
            const el = form.querySelector('[name="' + field + '"]');
            if (el) el.value = sup[field] || '';
        });
        const concernEl = form.querySelector('select[name="concern_id"]');
        if (concernEl && sup.concern_id) concernEl.value = String(sup.concern_id);
        const viewModalEl = document.getElementById('modalViewSupplier');
        if (viewModalEl) bootstrap.Modal.getOrCreateInstance(viewModalEl).hide();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuickSupplier')).show();
    };

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (quickEmailInput) {
            quickEmailInput.value = quickEmailInput.value.trim();
            const emailOk = isValidQuickEmail(quickEmailInput.value);
            quickEmailInput.classList.toggle('is-invalid', !emailOk);
            quickEmailInput.setCustomValidity(emailOk ? '' : 'Enter a valid email address (e.g. name@domain.com).');
        }
        if (!form.reportValidity()) return;

        const isEditSup = Boolean(idInput && idInput.value.trim() !== '');
        const targetUrl = isEditSup ? <?= json_encode($quickSupplierUpdateUrl) ?> : <?= json_encode($quickSupplierSaveUrl) ?>;
        if (!targetUrl) {
            errorBox.textContent = 'Supplier endpoint is not configured.';
            errorBox.classList.remove('d-none');
            return;
        }

        saveButton.disabled = true;
        errorBox.classList.add('d-none');
        try {
            const response = await fetch(targetUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form)
            });
            const result = await response.json();
            if (!response.ok || !result.success || !result.supplier) {
                throw new Error(result.message || 'Unable to save supplier.');
            }

            const supplier = result.supplier;
            const label = supplier.name + (supplier.company_name ? ' (' + supplier.company_name + ')' : '');
            const existingOpt = Array.from(supplierSelect.options).find(function (opt) { return String(opt.value) === String(supplier.id); });
            if (existingOpt) {
                existingOpt.text = label;
                existingOpt.dataset.concernId = String(supplier.concern_id || '');
                existingOpt.dataset.district = supplier.district || '';
                existingOpt.selected = true;
            } else {
                const option = new Option(label, supplier.id, true, true);
                option.dataset.concernId = String(supplier.concern_id || '');
                option.dataset.district = supplier.district || '';
                supplierSelect.add(option);
            }
            if (window.registerPurchaseSupplier) {
                window.registerPurchaseSupplier(supplier);
            }
            supplierSelect.dispatchEvent(new Event('change', { bubbles: true }));
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuickSupplier')).hide();
            resetQuickSupplierModalMode();
        } catch (error) {
            errorBox.textContent = error.message || 'Unable to save supplier.';
            errorBox.classList.remove('d-none');
        } finally {
            saveButton.disabled = false;
        }
    });
    if (typeof refreshProductAddingAttributeSelectors === 'function') {
        refreshProductAddingAttributeSelectors();
    }
})();
</script>
<?php endif; ?>

<!-- View Supplier Details / Directory Modal -->
<div class="modal fade" id="modalViewSupplier" tabindex="-1" aria-labelledby="modalViewSupplierLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow-lg rounded-3 overflow-hidden">
            <div class="modal-header bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" id="modalViewSupplierLabel">
                    <i class="bi bi-person-vcard text-primary me-2"></i>Supplier Details
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="viewSupDetailsPane" style="display: none;">
                    <div class="table-responsive border rounded-2">
                        <table class="table table-sm table-bordered align-middle mb-0" id="viewSupDetailsTable">
                            <tbody>
                                <tr>
                                    <th class="bg-light text-secondary text-uppercase" style="width: 15%; font-size: 0.67rem;">Supplier Code</th>
                                    <td class="fw-semibold font-monospace" style="width: 35%;" id="viewSupCode">-</td>
                                    <th class="bg-light text-secondary text-uppercase" style="width: 15%; font-size: 0.67rem;">Contact Name</th>
                                    <td class="fw-semibold" style="width: 35%;" id="viewSupName">-</td>
                                </tr>
                                <tr>
                                    <th class="bg-light text-secondary text-uppercase" style="font-size: 0.67rem;">Company / Mill</th>
                                    <td class="fw-semibold" id="viewSupCompany">-</td>
                                    <th class="bg-light text-secondary text-uppercase" style="font-size: 0.67rem;">Phone</th>
                                    <td class="fw-semibold font-monospace" id="viewSupPhone">-</td>
                                </tr>
                                <tr>
                                    <th class="bg-light text-secondary text-uppercase" style="font-size: 0.67rem;">Email</th>
                                    <td class="fw-semibold" id="viewSupEmail">-</td>
                                    <th class="bg-light text-secondary text-uppercase" style="font-size: 0.67rem;">GSTIN</th>
                                    <td class="fw-semibold font-monospace" id="viewSupGstin">-</td>
                                </tr>
                                <tr>
                                    <th class="bg-light text-secondary text-uppercase" style="font-size: 0.67rem;">District</th>
                                    <td class="fw-semibold" id="viewSupDistrict">-</td>
                                    <th class="bg-light text-secondary text-uppercase" style="font-size: 0.67rem;">State</th>
                                    <td class="fw-semibold" id="viewSupState">-</td>
                                </tr>
                                <tr>
                                    <th class="bg-light text-secondary text-uppercase" style="font-size: 0.67rem;">Address</th>
                                    <td class="fw-semibold" colspan="3" id="viewSupAddress">-</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div id="viewSupListPane" style="display: none;">
                    <?php
                    $supplierModule = (str_contains($formAction, '/m/product_adding') || !empty($productAddingEdit)) ? 'product_adding' : 'purchase_billing';
                    $canEditSupplier = \App\Core\Auth::can($supplierModule, 'edit');
                    $canDeleteSupplier = \App\Core\Auth::can($supplierModule, 'delete');
                    ?>
                    <div class="mb-2">
                        <input type="text" id="viewSupDirectoryFilter" class="form-control form-control-sm" placeholder="Filter suppliers by name, company, phone, or district...">
                    </div>
                    <div class="table-responsive border rounded-2" style="max-height: 340px; overflow-y: auto;">
                        <table class="table table-sm table-bordered table-striped table-hover align-middle mb-0" id="viewSupDirectoryTable">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Contact Name</th>
                                    <th>Company / Mill</th>
                                    <th>Phone</th>
                                    <th>Email</th>
                                    <th>GSTIN</th>
                                    <th>Address</th>
                                    <th>District</th>
                                    <th>State</th>
                                    <?php if ($canEditSupplier || $canDeleteSupplier): ?>
                                    <th class="text-center" style="width: 64px;">Action</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="viewSupDirectoryTbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light justify-content-between">
                <button type="button" class="btn btn-outline-primary btn-sm" id="viewSupBrowseAllBtn" style="display: none;">
                    <i class="bi bi-list-ul me-1"></i> Browse Suppliers
                </button>
                <button type="button" class="btn btn-secondary btn-sm ms-auto" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const suppliersCatalog = <?= json_encode(array_values($suppliers ?? []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const supplierSelect = document.getElementById('supplierSelect');
    const canEditSupplier = <?= json_encode($canEditSupplier ?? false) ?>;
    const canDeleteSupplier = <?= json_encode($canDeleteSupplier ?? false) ?>;
    const searchInput = document.getElementById('supplierSearchInput');
    const menu = document.getElementById('supplierAutocompleteMenu');
    const viewBtn = document.getElementById('viewSupplierBtn');
    if (!supplierSelect || !searchInput || !menu) return;

    const formatSupplierLabel = function (sup) {
        return (sup.name || '') + (sup.company_name ? ' (' + sup.company_name + ')' : '');
    };

    const getVisibleSuppliers = function () {
        return suppliersCatalog;
    };

    const findSupplierById = function (id) {
        const targetId = String(id || '');
        return getVisibleSuppliers().find(function (s) { return String(s.id) === targetId; }) || null;
    };

    const syncViewButton = function () {
        // Keep View available for the selected supplier or shared directory.
        if (viewBtn) viewBtn.disabled = false;
    };

    const selectSupplier = function (sup) {
        if (!sup || !getVisibleSuppliers().some(function (item) { return String(item.id) === String(sup.id); })) return;
        supplierSelect.value = String(sup.id);
        searchInput.value = formatSupplierLabel(sup);
        searchInput.setCustomValidity('');
        menu.classList.remove('show');
        syncViewButton();
        supplierSelect.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const renderSuggestions = function (query) {
        const q = String(query || '').trim().toLowerCase();
        const matches = getVisibleSuppliers().filter(function (sup) {
            if (!q) return true;
            const hay = [sup.name, sup.company_name, sup.phone, sup.code, sup.district]
                .filter(Boolean)
                .join(' ')
                .toLowerCase();
            return hay.includes(q);
        }).slice(0, 30);

        menu.innerHTML = '';
        if (matches.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'dropdown-item-text text-muted small py-2';
            empty.textContent = 'No matching suppliers found.';
            menu.appendChild(empty);
        } else {
            matches.forEach(function (sup) {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'dropdown-item d-flex flex-column align-items-start py-2';
                item.style.whiteSpace = 'normal';
                const left = document.createElement('span');
                left.className = 'fw-semibold text-dark';
                left.textContent = formatSupplierLabel(sup);
                const right = document.createElement('small');
                right.className = 'text-muted';
                right.textContent = [sup.phone, sup.district].filter(Boolean).join(' • ');
                item.appendChild(left);
                item.appendChild(right);
                item.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    selectSupplier(sup);
                });
                menu.appendChild(item);
            });
        }
        menu.classList.add('show');
    };

    searchInput.addEventListener('focus', function () {
        renderSuggestions(searchInput.value);
    });

    searchInput.addEventListener('input', function () {
        const current = findSupplierById(supplierSelect.value);
        if (!current || formatSupplierLabel(current) !== searchInput.value) {
            supplierSelect.value = '';
            syncViewButton();
        }
        renderSuggestions(searchInput.value);
    });

    searchInput.addEventListener('blur', function () {
        setTimeout(function () { menu.classList.remove('show'); }, 150);
    });

    supplierSelect.addEventListener('change', syncViewButton);

    window.registerPurchaseSupplier = function (sup) {
        if (!sup || !sup.id) return;
        const idx = suppliersCatalog.findIndex(function (s) { return String(s.id) === String(sup.id); });
        if (idx === -1) {
            suppliersCatalog.push(sup);
        } else {
            suppliersCatalog[idx] = Object.assign({}, suppliersCatalog[idx], sup);
        }
        const supplierIsVisible = getVisibleSuppliers().some(function (item) { return String(item.id) === String(sup.id); });
        if (supplierIsVisible) {
            selectSupplier(sup);
        } else if (String(supplierSelect.value) === String(sup.id)) {
            supplierSelect.value = '';
            searchInput.value = '';
            syncViewButton();
        }
    };

    const deleteSupplierById = async function (sup) {
        const deleteUrl = <?= json_encode($quickSupplierDeleteUrl) ?>;
        if (!deleteUrl || !sup || !sup.id) return;
        if (!confirm('Delete supplier "' + (sup.name || sup.company_name || sup.code) + '"?')) return;

        const fd = new FormData();
        fd.append('csrf_token', <?= json_encode($csrfToken ?? '') ?>);
        fd.append('supplier_id', String(sup.id));
        try {
            const resp = await fetch(deleteUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });
            const result = await resp.json();
            if (!resp.ok || !result.success) {
                throw new Error(result.message || 'Unable to delete supplier.');
            }
            const idx = suppliersCatalog.findIndex(function (s) { return String(s.id) === String(sup.id); });
            if (idx !== -1) suppliersCatalog.splice(idx, 1);

            const opt = Array.from(supplierSelect.options).find(function (o) { return String(o.value) === String(sup.id); });
            if (opt) opt.remove();

            if (String(supplierSelect.value) === String(sup.id)) {
                supplierSelect.value = '';
                searchInput.value = '';
                supplierSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            renderSupplierDirectory(document.getElementById('viewSupDirectoryFilter')?.value || '');
        } catch (err) {
            alert(err.message || 'Unable to delete supplier.');
        }
    };

    const renderSupplierDirectory = function (filterText = '') {
        const tbody = document.getElementById('viewSupDirectoryTbody');
        if (!tbody) return;
        const q = String(filterText || '').trim().toLowerCase();
        const rows = getVisibleSuppliers().filter(function (sup) {
            if (!q) return true;
            const hay = [sup.code, sup.name, sup.company_name, sup.phone, sup.email, sup.gstin, sup.address, sup.district, sup.state]
                .filter(Boolean)
                .join(' ')
                .toLowerCase();
            return hay.includes(q);
        });
        tbody.innerHTML = '';
        if (rows.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = (canEditSupplier || canDeleteSupplier) ? 10 : 9;
            td.className = 'text-center text-muted py-3';
            td.textContent = 'No suppliers found.';
            tr.appendChild(td);
            tbody.appendChild(tr);
            return;
        }
        rows.forEach(function (sup) {
            const tr = document.createElement('tr');
            const addCell = function (val, cls = '', maxW = 0) {
                const td = document.createElement('td');
                if (cls) td.className = cls;
                const text = val || '-';
                if (maxW > 0) {
                    const span = document.createElement('span');
                    span.className = 'sup-dir-truncate';
                    span.style.maxWidth = maxW + 'px';
                    span.textContent = text;
                    span.title = text;
                    td.appendChild(span);
                } else {
                    td.textContent = text;
                }
                return td;
            };

            const cells = [
                addCell(sup.code, 'font-monospace text-nowrap'),
                addCell(sup.name, 'fw-semibold', 120),
                addCell(sup.company_name, '', 140),
                addCell(sup.phone, 'font-monospace text-nowrap'),
                addCell(sup.email, '', 150),
                addCell(sup.gstin, 'font-monospace text-nowrap'),
                addCell(sup.address, '', 180),
                addCell(sup.district, '', 100),
                addCell(sup.state, '', 100),
            ];
            if (canEditSupplier || canDeleteSupplier) {
                const tdAction = document.createElement('td');
                tdAction.className = 'text-center text-nowrap';
                if (canEditSupplier) {
                    const editBtn = document.createElement('button');
                    editBtn.type = 'button';
                    editBtn.className = 'btn btn-outline-secondary btn-sm sup-action-btn me-1';
                    editBtn.title = 'Edit Supplier';
                    editBtn.innerHTML = '<i class="bi bi-pencil"></i>';
                    editBtn.addEventListener('click', function () {
                        if (window.openQuickSupplierEdit) window.openQuickSupplierEdit(sup);
                    });
                    tdAction.appendChild(editBtn);
                }
                if (canDeleteSupplier) {
                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'btn btn-outline-danger btn-sm sup-action-btn';
                    delBtn.title = 'Delete Supplier';
                    delBtn.innerHTML = '<i class="bi bi-trash3"></i>';
                    delBtn.addEventListener('click', function () {
                        deleteSupplierById(sup);
                    });
                    tdAction.appendChild(delBtn);
                }
                cells.push(tdAction);
            }
            tr.append(...cells);
            tbody.appendChild(tr);
        });
    };

    const showSupplierDirectoryPane = function () {
        const detailsPane = document.getElementById('viewSupDetailsPane');
        const listPane = document.getElementById('viewSupListPane');
        const browseBtn = document.getElementById('viewSupBrowseAllBtn');
        const titleEl = document.getElementById('modalViewSupplierLabel');
        const filterEl = document.getElementById('viewSupDirectoryFilter');
        if (detailsPane) detailsPane.style.display = 'none';
        if (listPane) listPane.style.display = 'block';
        if (browseBtn) browseBtn.style.display = 'none';
        if (titleEl) titleEl.innerHTML = '<i class="bi bi-people text-primary me-2"></i>Registered Suppliers';
        if (filterEl) filterEl.value = '';
        renderSupplierDirectory('');
    };

    const dirFilter = document.getElementById('viewSupDirectoryFilter');
    if (dirFilter) {
        dirFilter.addEventListener('input', function () {
            renderSupplierDirectory(dirFilter.value);
        });
    }

    const browseAllBtn = document.getElementById('viewSupBrowseAllBtn');
    if (browseAllBtn) {
        browseAllBtn.addEventListener('click', showSupplierDirectoryPane);
    }

    if (viewBtn) {
        viewBtn.addEventListener('click', function () {
            const sup = findSupplierById(supplierSelect.value);
            if (sup) {
                const detailsPane = document.getElementById('viewSupDetailsPane');
                const listPane = document.getElementById('viewSupListPane');
                const browseBtn = document.getElementById('viewSupBrowseAllBtn');
                const titleEl = document.getElementById('modalViewSupplierLabel');
                if (detailsPane) detailsPane.style.display = 'block';
                if (listPane) listPane.style.display = 'none';
                if (browseBtn) browseBtn.style.display = 'inline-block';
                if (titleEl) titleEl.innerHTML = '<i class="bi bi-person-vcard text-primary me-2"></i>Supplier Details';
                document.getElementById('viewSupCode').textContent = sup.code || '-';
                document.getElementById('viewSupName').textContent = sup.name || '-';
                document.getElementById('viewSupCompany').textContent = sup.company_name || '-';
                document.getElementById('viewSupPhone').textContent = sup.phone || '-';
                document.getElementById('viewSupEmail').textContent = sup.email || '-';
                document.getElementById('viewSupGstin').textContent = sup.gstin || '-';
                document.getElementById('viewSupDistrict').textContent = sup.district || '-';
                document.getElementById('viewSupState').textContent = sup.state || '-';
                document.getElementById('viewSupAddress').textContent = sup.address || '-';
            } else {
                showSupplierDirectoryPane();
            }
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalViewSupplier')).show();
        });
    }

    syncViewButton();
})();
</script>

<!-- Add HSN Master Code Modal (Unified with Catalog Hierarchy) -->
<div class="modal fade" id="modalQuickHsn" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-upc-scan text-primary me-1.5"></i> Add HSN Master Code</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div id="quickHsnInlineError" class="alert alert-danger d-none py-2 px-3 mb-3 small" role="alert" aria-live="polite"></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">HSN Code <span class="text-danger">*</span></label>
                        <input type="text" id="newHsnCode" class="form-control font-monospace fw-bold" placeholder="4, 6, or 8 digits" maxlength="8" minlength="4" inputmode="numeric" pattern="[0-9]{4}|[0-9]{6}|[0-9]{8}" title="Enter a valid 4-, 6-, or 8-digit numeric HSN code" data-hsn-autocomplete data-hsn-type="HSN" data-hsn-description-target="#newHsnDesc" data-hsn-gst-target="#newHsnGstRate" autocomplete="off" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Category</label>
                        <input type="text" id="newHsnCategory" list="fgHsnCategoriesList" class="form-control" placeholder="e.g. Apparel, Fabric, Packaging" maxlength="100">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">GST Rate (%)</label>
                        <div class="input-group">
                            <input type="number" step="0.01" min="0" max="100" id="newHsnGstRate" class="form-control font-monospace" placeholder="0.00 to 100.00" required title="Enter a GST percentage from 0.00 to 100.00">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Description</label>
                        <textarea id="newHsnDesc" class="form-control" rows="2" placeholder="e.g. T-shirts, singlets and other vests, knitted or crocheted" maxlength="255"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm px-3" onclick="saveAndSelectHsn()">
                    <i class="bi bi-check-circle me-1"></i> Save HSN Code
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modern Duplicate HSN Alert Modal -->
<div class="modal fade" id="modalHsnDuplicateAlert" tabindex="-1" aria-hidden="true" style="z-index: 1095;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
            <div class="modal-body p-0">
                <div class="mb-3">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis" style="width: 64px; height: 64px;">
                        <i class="bi bi-exclamation-triangle-fill fs-1"></i>
                    </span>
                </div>
                <h5 class="fw-bold text-dark mb-2">HSN Code Already Exists</h5>
                <p class="text-secondary small mb-4" id="hsnDuplicateAlertText">This HSN code already exists in HSN Master.</p>
                <button type="button" class="btn btn-warning text-dark w-100 rounded-pill py-2 fw-semibold shadow-sm" data-bs-dismiss="modal">
                    OK
                </button>
            </div>
        </div>
    </div>
</div>

<?php
$fgHsnCats = array_values(array_unique(array_filter(array_map(
    static fn($h) => trim((string) ($h['category'] ?? '')),
    $hsnList ?? []
))));
sort($fgHsnCats);
?>
<datalist id="fgHsnCategoriesList">
    <?php foreach ($fgHsnCats as $fgHsnCat): ?>
        <option value="<?= htmlspecialchars($fgHsnCat) ?>">
    <?php endforeach; ?>
</datalist>

<!-- MODAL: ADD TIER-1 CATEGORY (Matched with Catalog Hierarchy) -->
<div class="modal fade" id="modalFgAddCategory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formFgAddCategory" class="modal-content border-0 shadow fg-hierarchy-modal-form" data-tier="category">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-folder-plus text-primary me-1.5"></i> Add Tier-1 Main Category</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="hierarchy-form-feedback alert py-2 px-3 mb-3 small d-none" role="alert" aria-live="polite"></div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Category Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Menswear, Kids, Maternity" maxlength="100" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Short Code</label>
                        <input type="text" name="code" class="form-control font-monospace" placeholder="e.g. M, K, W" maxlength="10">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Default HSN</label>
                        <input type="text" name="default_hsn" id="fgModalCategoryDefaultHsn" class="form-control font-monospace" placeholder="Search HSN" data-hsn-autocomplete data-hsn-type="HSN" data-hsn-gst-target="#fgModalCategoryDefaultGstRate" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">GST Rate (%)</label>
                        <input type="number" step="0.01" min="0" max="100" name="default_gst_rate" id="fgModalCategoryDefaultGstRate" class="form-control font-monospace" placeholder="Optional">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="bi bi-check-circle me-1"></i> Save Category</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: ADD TIER-2 SUBCATEGORY (Matched with Catalog Hierarchy) -->
<div class="modal fade" id="modalFgAddSubcategory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formFgAddSubcategory" class="modal-content border-0 shadow fg-hierarchy-modal-form" data-tier="subcategory">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-diagram-2 text-info me-1.5"></i> Add Tier-2 Subcategory</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="hierarchy-form-feedback alert py-2 px-3 mb-3 small d-none" role="alert" aria-live="polite"></div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Parent Main Category <span class="text-danger">*</span></label>
                    <select name="category_id" id="fgModalSubcatParentCat" class="form-select" required>
                        <option value="">-- Select Parent Category --</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Subcategory Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Shirts, Baby Dress, T-Shirts" maxlength="100" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Short Code</label>
                    <input type="text" name="code" class="form-control font-monospace" placeholder="e.g. SH, BD, TS" maxlength="10">
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-info text-white btn-sm px-3"><i class="bi bi-check-circle me-1"></i> Save Subcategory</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: ADD TIER-3 ITEM NAME (Matched with Catalog Hierarchy) -->
<div class="modal fade" id="modalFgAddSubSubcategory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formFgAddSubSubcategory" class="modal-content border-0 shadow fg-hierarchy-modal-form" data-tier="subsubcategory">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-diagram-3 text-success me-1.5"></i> Add Item Name</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="hierarchy-form-feedback alert py-2 px-3 mb-3 small d-none" role="alert" aria-live="polite"></div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Parent Main Category <span class="text-danger">*</span></label>
                    <select name="category_id" id="fgModalTier3CatSelect" class="form-select" required onchange="populateFgTier3SubcatSelect(this.value)">
                        <option value="">-- Select Parent Category --</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Parent Subcategory <span class="text-danger">*</span></label>
                    <select name="subcategory_id" id="fgModalTier3SubcatSelect" class="form-select" required>
                        <option value="">-- Select Subcategory First --</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Item Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Formal Shirt, Printed Frock" maxlength="100" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Short Code</label>
                    <input type="text" name="code" class="form-control font-monospace" placeholder="e.g. FS, PF" maxlength="10">
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success btn-sm px-3"><i class="bi bi-check-circle me-1"></i> Save Item Name</button>
            </div>
        </form>
    </div>
</div>

<!-- Catalog Management Required Warning Modal (Product Adding) -->
<div class="modal fade" id="fgCatalogHierarchyRequiredModal" tabindex="-1" aria-labelledby="fgCatalogHierarchyRequiredTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header bg-warning-subtle border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0" id="fgCatalogHierarchyRequiredTitle">
                    <i class="bi bi-exclamation-triangle-fill text-warning"></i>
                    Create in Catalog Management First
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="mb-2 text-dark" id="fgCatalogHierarchyRequiredMessage">
                    Only Categories, Subcategories, and Item Names created in Catalog Management can be used in Product Adding.
                </p>
                <p class="small text-muted mb-0">
                    New typed values will not be saved here. Please move to Catalog Management to create them first, then select or type from the suggested list.
                </p>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <a href="<?= \App\Core\Controller::url('/production/catalog-mapping') ?>" class="btn btn-primary btn-sm fw-semibold" target="_blank">
                    <i class="bi bi-diagram-3 me-1"></i>Move to Catalog Management
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Quick Modal: Add New Unit (Matching Image 3 with Add Option) -->
<div class="modal fade" id="modalQuickUnit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header text-white px-4 py-3" style="background: var(--primary);">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-plus-circle fs-5"></i>
                    <h5 class="modal-title fw-bold fs-6 mb-0">Add New Unit of Measurement</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Unit Name <span class="text-danger">*</span></label>
                    <input type="text" id="newUnitName" class="form-control" placeholder="e.g. Cones, Dozens, Rolls, Bags" required>
                    <div class="form-text text-muted small">This unit will be instantly added to all unit dropdowns across the page.</div>
                </div>
            </div>
            <div class="modal-footer bg-light px-4 py-3 d-flex justify-content-between">
                <button type="button" class="btn btn-secondary px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4 fw-semibold shadow-sm" onclick="saveAndSelectUnit()">
                    <i class="bi bi-check-circle me-1"></i> Save & Select Unit
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Register New Roll Color & Design (Create Option) -->
<div class="modal fade" id="modalCreateRollDesign" tabindex="-1" aria-labelledby="modalCreateRollDesignLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header text-white px-4 py-3" style="background: var(--primary);">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-plus-circle-fill fs-5"></i>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="modalCreateRollDesignLabel">Register New Roll Color & Design</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-primary py-2 px-3 small d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-info-circle-fill text-primary fs-5"></i>
                    <div>
                        Add a new design pattern & color to your concern registry. It will be immediately saved and available for all purchase and stock workflows.
                    </div>
                </div>

                <form id="formCreateRollDesign" onsubmit="event.preventDefault(); saveAndApplyRollDesign();">
                    <input type="hidden" id="newDesignTargetRow" value="1">
                    
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">Design Name / Pattern <span class="text-danger">*</span></label>
                            <input type="text" id="newDesignPattern" class="form-control text-uppercase" placeholder="E.G. FLORAL 01, CHECKS" required list="rollPatternList">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">Color / Shade <span class="text-danger">*</span></label>
                            <input type="text" id="newDesignColor" class="form-control text-uppercase" placeholder="E.G. NAVY BLUE, RED" required list="rollColorList">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">Standard / Unit Price (₹)</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" min="0" id="newDesignPrice" class="form-control" placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary mb-1">HSN Code</label>
                            <input type="text" id="newDesignHsn" class="form-control text-uppercase form-control-sm" placeholder="E.G. 6543, 5208" data-hsn-autocomplete data-hsn-type="HSN" autocomplete="off">
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                        <button type="button" class="btn btn-secondary px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm" id="btnSubmitRollDesign">
                            <i class="bi bi-check-circle me-1"></i> Save & Apply to Roll
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal: View Saved Color & Design Registry (View Option) -->
<div class="modal fade" id="modalViewRollSpecs" tabindex="-1" aria-labelledby="modalViewRollSpecsLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header bg-dark text-white px-4 py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-eye-fill text-info fs-5"></i>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="modalViewRollSpecsLabel">Roll Color & Design Specification Viewer</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Single Spec Highlight View (when viewing selected spec) -->
                <div id="viewSpecDetailCard" class="card border-info mb-3 bg-light shadow-sm" style="display: none;">
                    <div class="card-body p-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
                            <div>
                                <span class="badge bg-primary text-uppercase px-2.5 py-1.5 fs-6 me-2" id="vSpecPatternBadge">PATTERN</span>
                                <span class="badge bg-dark text-uppercase px-2.5 py-1.5 fs-6" id="vSpecColorBadge">COLOR</span>
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 small fw-semibold">
                                <i class="bi bi-check-circle-fill me-1"></i> Selected Specification
                            </span>
                        </div>
                        <div class="row g-2 text-center mb-3">
                            <div class="col-sm-3 col-6">
                                <div class="p-2 bg-white rounded border">
                                    <div class="text-muted small">Available Rolls</div>
                                    <div class="fs-5 fw-bold text-primary" id="vSpecQty">0.00</div>
                                </div>
                            </div>
                            <div class="col-sm-3 col-6">
                                <div class="p-2 bg-white rounded border">
                                    <div class="text-muted small">Net Weight</div>
                                    <div class="fs-5 fw-bold text-dark" id="vSpecWeight">0.00 kg</div>
                                </div>
                            </div>
                            <div class="col-sm-3 col-6">
                                <div class="p-2 bg-white rounded border">
                                    <div class="text-muted small">Last Unit Price</div>
                                    <div class="fs-5 fw-bold text-success" id="vSpecPrice">₹0.00</div>
                                </div>
                            </div>
                            <div class="col-sm-3 col-6">
                                <div class="p-2 bg-white rounded border">
                                    <div class="text-muted small">HSN Code</div>
                                    <div class="fs-5 fw-bold text-secondary" id="vSpecHsn">-</div>
                                </div>
                            </div>
                        </div>
                        <div class="small text-muted d-flex flex-wrap justify-content-between gap-2 p-2 bg-white rounded border">
                            <div><i class="bi bi-clock-history me-1"></i> Inward Bills: <strong id="vSpecBillsCount">0</strong></div>
                            <div><i class="bi bi-receipt me-1"></i> Last Bill: <strong id="vSpecLastBill">N/A</strong></div>
                            <div><i class="bi bi-building me-1"></i> Supplier: <strong id="vSpecSupplier">N/A</strong></div>
                        </div>
                    </div>
                </div>

                <!-- Directory Search & Table -->
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                    <h6 class="fw-bold mb-0 text-secondary">
                        <i class="bi bi-table me-1 text-primary"></i> Saved Specifications Directory (<span id="vSpecTotalCount">0</span>)
                    </h6>
                    <div class="input-group input-group-sm" style="max-width: 280px;">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" id="vSpecSearchInput" class="form-control border-start-0" placeholder="Filter pattern, color, HSN..." oninput="filterRegistrySpecsTable(this.value)">
                    </div>
                </div>

                <div class="table-responsive rounded border" style="max-height: 280px; overflow-y: auto;">
                    <table class="table table-sm table-hover align-middle mb-0" id="tableRegistrySpecs">
                        <thead class="table-light sticky-top">
                            <tr class="small text-uppercase text-secondary">
                                <th>Design / Pattern</th>
                                <th>Color / Shade</th>
                                <th class="text-end">Stock (Rolls)</th>
                                <th class="text-end">Weight (kg)</th>
                                <th class="text-end">Last Price</th>
                                <th>HSN</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyRegistrySpecs" class="small">
                            <!-- Populated via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 bg-light d-flex justify-content-between">
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="openCreateDesignModal(targetRollRowIndex)">
                    <i class="bi bi-plus-lg me-1"></i> + Register New Design
                </button>
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Roll Photo Preview Modal -->
<div class="modal fade" id="modalRollPhotoPreview" tabindex="-1" aria-labelledby="modalRollPhotoPreviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-3">
            <div class="modal-header py-2 px-3 border-bottom">
                <h6 class="modal-title fw-bold text-truncate mb-0" id="modalRollPhotoPreviewTitle">Roll Photo</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 text-center bg-light">
                <img id="modalRollPhotoPreviewImg" src="" alt="Roll Photo Preview" class="img-fluid rounded border shadow-sm" style="max-height: 70vh; object-fit: contain;">
            </div>
        </div>
    </div>
</div>

<!-- Quick Add Attribute Values Modal -->
<div class="modal fade" id="quickAddAttributeValueModal" tabindex="-1" aria-labelledby="quickAddAttributeValueTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header bg-light border-bottom px-4 py-3">
                <div>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="quickAddAttributeValueTitle">
                        <i class="bi bi-plus-circle text-primary me-2"></i>Quick Add Attribute Values
                    </h5>
                    <div class="small text-muted mt-1" id="quickAddAttrModalSubtitle">Select attributes and quickly add one or multiple values.</div>
                </div>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1" id="quickAddAttrSummaryBadge">0 attributes</span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body p-4">
                <div id="quickAddAttrRowsContainer" class="d-flex flex-column gap-3"></div>
                <div class="form-check mt-3 pt-2 border-top">
                    <input class="form-check-input" type="checkbox" id="quickAddAttrAutoSelect" checked>
                    <label class="form-check-label small fw-medium text-secondary" for="quickAddAttrAutoSelect">
                        Automatically select newly added values in this garment card
                    </label>
                </div>
            </div>
            <div class="modal-footer bg-light px-4 py-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted" id="quickAddAttrFooterStatus">0 attributes selected</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="btnSaveQuickAttributeValues" onclick="submitQuickAddAttributeValues()">
                        <i class="bi bi-check2-circle me-1"></i>Save &amp; Add Values
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add New Attribute Modal -->
<div class="modal fade" id="addProductAttributeModal" tabindex="-1" aria-labelledby="addProductAttributeModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header bg-light border-bottom px-4 py-3">
                <h5 class="modal-title fw-bold fs-6 mb-0" id="addProductAttributeModalTitle">
                    <i class="bi bi-tags text-primary me-2"></i>Add New Attribute
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div id="addAttrModalError" class="alert alert-danger py-2 px-3 small d-none mb-3"></div>
                <div class="mb-3">
                    <label for="addAttrModalName" class="form-label small fw-semibold">Attribute Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="addAttrModalName" placeholder="e.g. Fabric Type, Pattern, Sleeve" maxlength="50"
                        onkeydown="if(event.key==='Enter'){ event.preventDefault(); document.getElementById('addAttrModalValues')?.focus(); }">
                </div>
                <div>
                    <label for="addAttrModalValues" class="form-label small fw-semibold">Initial Value(s) <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="addAttrModalValues" placeholder="e.g. Cotton, Linen (comma-separated)"
                        onkeydown="if(event.key==='Enter'){ event.preventDefault(); submitAddProductAttributeModal(); }">
                    <div class="form-text small">You can enter one value or multiple comma-separated values.</div>
                </div>
            </div>
            <div class="modal-footer bg-light px-4 py-3 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="btnCreateProductAttribute" onclick="submitAddProductAttributeModal()">
                    <i class="bi bi-plus-lg me-1"></i>Add Attribute
                </button>
            </div>
        </div>
    </div>
</div>

<!-- 2-Step Modern Alert Modal for Variant-Based Data Change & Catalog Variant ID Auto-Delete -->
<div class="modal fade" id="variantRegenerateFlowModal" tabindex="-1" aria-labelledby="variantRegenerateFlowTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 500px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-body p-4">
                <!-- Step 1: Confirm Variant Change -->
                <div id="variantFlowStep1">
                    <div class="text-center mb-3">
                        <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle bg-warning bg-opacity-10 text-warning" style="width: 60px; height: 60px;">
                            <i class="bi bi-exclamation-triangle-fill fs-2"></i>
                        </div>
                        <div class="text-uppercase text-muted fw-semibold mb-1" style="font-size: 0.72rem; letter-spacing: 0.06em;">Step 1 of 2 · Confirm Change</div>
                        <h5 class="fw-bold mb-1" id="variantRegenerateFlowTitle">Variant-Based Data Changed</h5>
                        <p class="text-muted small mb-0">
                            You modified variant-defining attributes on existing item(s). Saving will cross-check for any missing Variant ID first, or generate a new Variant ID.
                        </p>
                    </div>
                    <div class="bg-light border rounded-3 p-3 mb-3">
                        <div class="small fw-semibold text-dark mb-2">Affected Item(s) &amp; Current Generated ID(s):</div>
                        <ul id="variantFlowStep1List" class="list-unstyled mb-0 small d-flex flex-column gap-1"></ul>
                    </div>
                    <div class="d-flex gap-2 justify-content-end">
                        <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary rounded-pill px-4 fw-semibold shadow-sm" id="btnVariantFlowConfirmStep1">
                            Confirm &amp; Continue <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 2: Catalog Delete Yes / No -->
                <div id="variantFlowStep2" class="d-none">
                    <div class="text-center mb-3">
                        <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle bg-danger bg-opacity-10 text-danger" style="width: 60px; height: 60px;">
                            <i class="bi bi-trash3-fill fs-2"></i>
                        </div>
                        <div class="text-uppercase text-muted fw-semibold mb-1" style="font-size: 0.72rem; letter-spacing: 0.06em;">Step 2 of 2 · Catalog Variant ID</div>
                        <h5 class="fw-bold mb-1">Auto-Delete Old Variant ID(s) from Catalog?</h5>
                        <p class="text-muted small mb-0">
                            Choose whether to auto-delete the previous generated ID(s) below from the Catalog Variant ID list before cross-checking for the lowest missing/available ID.
                        </p>
                    </div>
                    <div class="bg-danger bg-opacity-10 border border-danger border-opacity-25 rounded-3 p-3 mb-3">
                        <div class="small fw-semibold text-danger mb-2">Generated Variant ID(s) Eligible for Delete:</div>
                        <div id="variantFlowStep2Badges" class="d-flex flex-wrap gap-1 mb-2"></div>
                        <div class="text-muted" style="font-size: 0.75rem;">
                            <i class="bi bi-info-circle me-1"></i>If an ID is already used in live stock, sales, or another bill, it will be safely kept and skipped.
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none px-2" id="btnVariantFlowBackStep2">
                            <i class="bi bi-arrow-left me-1"></i>Back
                        </button>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-3 fw-semibold" id="btnVariantFlowDeleteNo">
                                No, Keep in Catalog
                            </button>
                            <button type="button" class="btn btn-danger rounded-pill px-3 fw-semibold shadow-sm" id="btnVariantFlowDeleteYes">
                                <i class="bi bi-trash3 me-1"></i>Yes, Delete &amp; Regenerate
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.PURCHASE_BILLING_CONFIG = <?= json_encode([
    'isEditMode' => (bool)$isEdit,
    'hasPrefillData' => (bool)$hasPrefill,
    'existingRolls' => $existingRolls,
    'existingOther' => $existingOther,
    'existingFinished' => $existingFinished,
    'savedRollSpecsRegistry' => $savedRollSpecs ?? [],
    'savedColorsRegistry' => $savedColors ?? [],
    'savedDesignsRegistry' => $savedDesigns ?? [],
    'isProductAddingForm' => (bool)$isProductAddingForm,
    'productAddingCategories' => $categories ?? [],
    'productAddingSubcategories' => $subcategories ?? [],
    'productAddingSubSubcategories' => $subSubcategories ?? [],
    'productAddingAttributes' => $productAttributes ?? [],
    'variantAttributesByHierarchy' => $variantAttributesByHierarchy ?? ['bySubSubcategory' => [], 'byCategory' => []],
    'quickCategorySaveUrl' => $quickCategorySaveUrl,
    'quickAttributeSaveUrl' => $quickAttributeSaveUrl,
    'invoiceCheckUrl' => $invoiceCheckUrl,
    'rollPhotoLookupUrl' => $rollPhotoLookupUrl ?? \App\Core\Controller::url($isProductAddingForm ? '/m/product_adding/roll_photo_lookup' : '/m/purchase_billing/roll_photo_lookup'),
    'createdHsnList' => $hsnList ?? [],
    'hsnSaveUrl' => $hsnSaveUrl,
    'selectedCid' => (int)($selectedCid ?? 0),
    'initialBrands' => array_values(array_unique(array_filter(array_map(static fn($b) => trim((string)($b['name'] ?? '')), $brands ?? [])))),
    'rollSpecSaveUrl' => $rollSpecSaveUrl,
    'isExchangeBill' => (bool)$isExchangeBill,
    'baseUrl' => \App\Core\Controller::url('/'),
    'hasExistingAttachments' => !empty($existingAttachments),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Core\Controller::assetUrl('/assets/js/purchase-billing-create.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const wholeNumberQtySelector = '.fg-variant-qty, [data-quick-fill-field="quantity"], .fg-input-qty, .other-input-qty, .simple-input-qty';
    document.addEventListener('keydown', function (event) {
        if (!event.target.matches(wholeNumberQtySelector)) return;
        if (['.', ',', 'e', 'E', '+', '-'].includes(event.key)) {
            event.preventDefault();
        }
    });
    document.addEventListener('input', function (event) {
        if (!event.target.matches(wholeNumberQtySelector)) return;
        const cleaned = event.target.value.replace(/[^0-9]/g, '');
        if (event.target.value !== cleaned) {
            event.target.value = cleaned;
        }
    });

    const bulkLabelForm = document.getElementById('productAddingBulkLabelForm');
    const countModalElement = document.getElementById('productAddingLabelCountModal');
    const countRows = document.getElementById('productAddingLabelCountRows');
    const countError = document.getElementById('productAddingLabelCountError');
    const getCountModal = function () {
        if (!countModalElement || !window.bootstrap) return null;
        return bootstrap.Modal.getOrCreateInstance(countModalElement);
    };
    const previewFrame = document.getElementById('productAddingLabelPreviewFrame');
    const previewPanel = document.getElementById('productAddingLabelPreviewPanel');
    const closePreviewBtn = document.getElementById('btnCloseProductAddingLabelPreview');
    const billItemsHeader = document.getElementById('productAddingBillItemsHeader');
    const bulkLabelFeedback = document.getElementById('productAddingBulkLabelFeedback');
    const bulkStockButton = document.getElementById('productAddingBulkStockButton');
    if (!bulkLabelForm || !countModalElement || !countRows || !previewFrame || !previewPanel) return;

    if (closePreviewBtn) {
        closePreviewBtn.addEventListener('click', function () {
            previewPanel.classList.add('d-none');
            previewFrame.src = 'about:blank';
            const scrollTarget = billItemsHeader || bulkLabelForm;
            if (scrollTarget && typeof scrollTarget.scrollIntoView === 'function') {
                scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }

    let pendingLabelForm = null;

    const escapeHtml = function (value) {
        return String(value).replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[character];
        });
    };

    const brandInput = document.getElementById('productAddingBrandInput');
    const brandEditIdInput = document.getElementById('productAddingBrandEditId');
    const brandSaveBtn = document.getElementById('productAddingBrandSaveBtn');
    const brandCancelEditBtn = document.getElementById('productAddingBrandCancelEditBtn');
    const brandListEl = document.getElementById('productAddingBrandList');
    const brandFeedbackEl = document.getElementById('productAddingBrandFeedback');
    const brandCsrfToken = <?= json_encode($csrfToken ?? '') ?>;
    const brandListUrl = <?= json_encode($brandListUrl ?? \App\Core\Controller::url('/m/product_adding/brands')) ?>;
    const brandStoreUrl = <?= json_encode($brandStoreUrl ?? \App\Core\Controller::url('/m/product_adding/brands/store')) ?>;
    const brandUpdateUrl = <?= json_encode($brandUpdateUrl ?? \App\Core\Controller::url('/m/product_adding/brands/update')) ?>;
    const brandDeleteUrl = <?= json_encode($brandDeleteUrl ?? \App\Core\Controller::url('/m/product_adding/brands/delete')) ?>;
    let cachedBrands = <?= json_encode($brands ?? []) ?>;

    const showBrandFeedback = function (msg, isError = false) {
        if (!brandFeedbackEl) return;
        if (!msg) {
            brandFeedbackEl.className = 'small mt-1 d-none';
            brandFeedbackEl.textContent = '';
            return;
        }
        brandFeedbackEl.className = `small mt-1 ${isError ? 'text-danger' : 'text-success'}`;
        brandFeedbackEl.textContent = msg;
    };

    const resetBrandEditMode = function () {
        if (brandEditIdInput) brandEditIdInput.value = '';
        if (brandSaveBtn) brandSaveBtn.innerHTML = '<i class="bi bi-plus-lg"></i> Save';
        if (brandCancelEditBtn) brandCancelEditBtn.classList.add('d-none');
    };

    const renderBrandList = function (filterText = '') {
        if (!brandListEl) return;
        const q = (filterText || '').trim().toLowerCase();
        const filtered = (Array.isArray(cachedBrands) ? cachedBrands : []).filter(function (b) {
            return !q || String(b.name || '').toLowerCase().includes(q);
        });
        if (!filtered.length) {
            brandListEl.innerHTML = '<span class="small text-muted">No saved brands match. Type a name and click Save or Generate labels.</span>';
            return;
        }
        brandListEl.innerHTML = filtered.map(function (b) {
            const bName = escapeHtml(b.name || '');
            const manageButtons = b.can_manage ? `
                    <button type="button" class="btn btn-link btn-sm p-0 text-primary brand-edit-btn ms-1" data-brand-id="${b.id}" data-brand-name="${bName}" title="Edit Brand" style="font-size: 0.75rem;">
                        <i class="bi bi-pencil-square"></i>
                    </button>
                    <button type="button" class="btn btn-link btn-sm p-0 text-danger brand-delete-btn" data-brand-id="${b.id}" data-brand-name="${bName}" title="Delete Brand" style="font-size: 0.75rem;">
                        <i class="bi bi-trash"></i>
                    </button>` : '';
            return `
                <div class="badge bg-white text-dark border d-inline-flex align-items-center gap-1 px-2 py-1">
                    <button type="button" class="btn btn-link btn-sm p-0 text-dark text-decoration-none fw-semibold brand-select-btn" data-brand-name="${bName}" style="font-size: 0.78rem;">
                        ${bName}
                    </button>
                    ${manageButtons}
                </div>`;
        }).join('');
    };

    const fetchBrandsDynamic = function (query = '') {
        const url = new URL(brandListUrl, window.location.origin);
        if (query) url.searchParams.set('q', query);
        fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(data => {
                if (data && data.success && Array.isArray(data.brands)) {
                    if (!query) {
                        cachedBrands = data.brands;
                        syncRowBrandSelects();
                    }
                    renderBrandList(query ? '' : (brandInput ? brandInput.value : ''));
                    if (query && brandListEl) {
                        const tmp = cachedBrands;
                        cachedBrands = data.brands;
                        renderBrandList('');
                        cachedBrands = tmp;
                    }
                }
            })
            .catch(() => {});
    };

    if (brandInput) {
        let brandSearchTimer = null;
        brandInput.addEventListener('input', function () {
            showBrandFeedback('');
            renderBrandList(brandInput.value);
            clearTimeout(brandSearchTimer);
            brandSearchTimer = setTimeout(function () {
                fetchBrandsDynamic(brandInput.value.trim());
            }, 200);
        });
    }

    if (brandCancelEditBtn) {
        brandCancelEditBtn.addEventListener('click', function () {
            resetBrandEditMode();
            if (brandInput) brandInput.value = '';
            renderBrandList('');
            showBrandFeedback('');
        });
    }

    if (brandSaveBtn && brandInput) {
        brandSaveBtn.addEventListener('click', function () {
            const name = brandInput.value.trim();
            const editId = brandEditIdInput ? brandEditIdInput.value.trim() : '';
            if (!name) {
                showBrandFeedback('Please enter a brand name.', true);
                brandInput.focus();
                return;
            }
            const fd = new FormData();
            fd.append('csrf_token', brandCsrfToken);
            fd.append('name', name);
            if (editId) fd.append('id', editId);
            const targetUrl = editId ? brandUpdateUrl : brandStoreUrl;
            brandSaveBtn.disabled = true;
            fetch(targetUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(r => r.json())
            .then(data => {
                if (!data || !data.success) {
                    showBrandFeedback((data && data.message) || 'Could not save brand.', true);
                    return;
                }
                if (Array.isArray(data.brands)) {
                    cachedBrands = data.brands;
                    syncRowBrandSelects();
                }
                showBrandFeedback(editId ? 'Brand updated.' : 'Brand saved for all concerns.');
                resetBrandEditMode();
                renderBrandList('');
            })
            .catch(() => showBrandFeedback('Error saving brand.', true))
            .finally(() => { brandSaveBtn.disabled = false; });
        });
    }

    if (brandListEl) {
        brandListEl.addEventListener('click', function (e) {
            const selectBtn = e.target.closest('.brand-select-btn');
            if (selectBtn && brandInput) {
                brandInput.value = selectBtn.dataset.brandName || '';
                resetBrandEditMode();
                showBrandFeedback('');
                return;
            }
            const editBtn = e.target.closest('.brand-edit-btn');
            if (editBtn && brandInput && brandEditIdInput) {
                brandEditIdInput.value = editBtn.dataset.brandId || '';
                brandInput.value = editBtn.dataset.brandName || '';
                brandInput.focus();
                if (brandSaveBtn) brandSaveBtn.innerHTML = '<i class="bi bi-check2"></i> Update';
                if (brandCancelEditBtn) brandCancelEditBtn.classList.remove('d-none');
                showBrandFeedback('');
                return;
            }
            const deleteBtn = e.target.closest('.brand-delete-btn');
            if (deleteBtn) {
                const delId = deleteBtn.dataset.brandId || '';
                if (!delId) return;
                const fd = new FormData();
                fd.append('csrf_token', brandCsrfToken);
                fd.append('id', delId);
                fetch(brandDeleteUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                })
                .then(r => r.json())
                .then(data => {
                    if (data && data.success) {
                        if (Array.isArray(data.brands)) {
                            cachedBrands = data.brands;
                            syncRowBrandSelects();
                        }
                        if (brandEditIdInput && brandEditIdInput.value === delId) {
                            resetBrandEditMode();
                            if (brandInput) brandInput.value = '';
                        }
                        renderBrandList(brandInput ? brandInput.value : '');
                        showBrandFeedback('Brand deleted.');
                    } else {
                        showBrandFeedback((data && data.message) || 'Could not delete brand.', true);
                    }
                })
                .catch(() => showBrandFeedback('Error deleting brand.', true));
            }
        });
    }

    const buildBrandOptionsHtml = function (selectedVal = '') {
        const list = Array.isArray(cachedBrands) ? cachedBrands : [];
        let opts = '<option value="">-- Concern Default --</option>';
        let matched = false;
        const normalizedSelected = String(selectedVal || '').trim().toLowerCase();
        list.forEach(function (b) {
            const bName = String(b.name || '').trim();
            if (!bName) return;
            const isSel = Boolean(normalizedSelected && normalizedSelected === bName.toLowerCase());
            if (isSel) matched = true;
            opts += `<option value="${escapeHtml(bName)}"${isSel ? ' selected' : ''}>${escapeHtml(bName)}</option>`;
        });
        if (selectedVal && selectedVal.trim() !== '' && !matched) {
            opts += `<option value="${escapeHtml(selectedVal.trim())}" selected>${escapeHtml(selectedVal.trim())}</option>`;
        }
        return opts;
    };

    const syncRowBrandSelects = function () {
        countRows.querySelectorAll('[data-label-brand-item-id]').forEach(function (sel) {
            const prev = sel.value;
            sel.innerHTML = buildBrandOptionsHtml(prev);
        });
        const brandDl = document.getElementById('fgBrandDatalist');
        if (brandDl && Array.isArray(cachedBrands)) {
            const names = [...new Set(cachedBrands.map(b => String(b.name || '').trim()).filter(Boolean))];
            brandDl.innerHTML = names.map(name => `<option value="${escapeHtml(name)}">`).join('');
        }
    };

    const openLabelCountModal = function (targetForm, items) {
        pendingLabelForm = targetForm;
        countError.textContent = '';
        showBrandFeedback('');
        resetBrandEditMode();
        renderBrandList(brandInput ? brandInput.value : '');
        fetchBrandsDynamic('');
        const defaultTopBrand = brandInput ? brandInput.value.trim() : '';
        countRows.innerHTML = `
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Selected Product Details &amp; Brand</th><th class="text-end">Copies</th></tr></thead>
                    <tbody>
                        ${items.map(function (item) {
                            return `
                                <tr>
                                    <td>
                                        <div class="fw-semibold">${escapeHtml(item.itemName || item.name)}</div>
                                        <div class="small text-muted mt-1">
                                            <span class="d-inline-block me-3"><strong>Category:</strong> ${escapeHtml(item.category)}</span>
                                            <span class="d-inline-block"><strong>Subcategory:</strong> ${escapeHtml(item.subcategory)}</span>
                                        </div>
                                        <div class="small text-muted mt-1"><strong>Attributes:</strong> ${escapeHtml(item.attributes)}</div>
                                        <div class="small text-muted mb-1">${escapeHtml(item.section)} · print count / stock quantity ${escapeHtml(item.defaultCount)}</div>
                                        <select class="form-select form-select-sm" data-label-brand-item-id="${item.id}" aria-label="Brand for ${escapeHtml(item.name)}">
                                            ${buildBrandOptionsHtml(item.brandName || defaultTopBrand)}
                                        </select>
                                    </td>
                                    <td style="width: 110px">
                                        <input type="number" class="form-control form-control-sm text-end"
                                            data-label-count-item-id="${item.id}"
                                            min="1" max="5000" step="1" required
                                            aria-label="Label count for ${escapeHtml(item.name)}"
                                            value="${item.defaultCount}">
                                    </td>
                                </tr>`;
                        }).join('')}
                    </tbody>
                </table>
            </div>`;
        const modal = getCountModal();
        if (modal) modal.show();
    };

    const selectedLineInputs = function () {
        return Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]:checked'));
    };

    const itemDataFromCheckbox = function (input) {
        return {
            id: input.value,
            name: input.dataset.itemName || 'Purchase item',
            itemName: input.dataset.itemLabelName || input.dataset.itemName || 'Purchase item',
            category: input.dataset.itemCategory || '-',
            subcategory: input.dataset.itemSubcategory || '-',
            attributes: input.dataset.itemAttributes || '-',
            section: input.dataset.itemSection || 'Purchase item',
            brandName: input.dataset.itemBrandName || '',
            defaultCount: input.dataset.defaultLabelCount || '1'
        };
    };

    document.querySelectorAll('[data-label-form-id]').forEach(function (button) {
        button.addEventListener('click', function () {
            const targetForm = document.getElementById(button.dataset.labelFormId);
            if (!targetForm) return;
            openLabelCountModal(targetForm, [{
                id: button.dataset.labelItemId,
                name: button.dataset.labelItemName || 'Purchase item',
                itemName: button.dataset.labelItemLabelName || button.dataset.labelItemName || 'Purchase item',
                category: button.dataset.labelItemCategory || '-',
                subcategory: button.dataset.labelItemSubcategory || '-',
                attributes: button.dataset.labelItemAttributes || '-',
                section: button.dataset.labelItemSection || 'Purchase item',
                brandName: button.dataset.labelItemBrandName || '',
                defaultCount: button.dataset.defaultLabelCount || '1'
            }]);
        });
    });

    const bulkLabelButton = document.getElementById('productAddingBulkLabelButton');
    if (bulkLabelButton) {
        bulkLabelButton.addEventListener('click', function () {
            const items = selectedLineInputs().map(itemDataFromCheckbox);
            if (!items.length) {
                bulkLabelFeedback.textContent = 'Select at least one bill line to print labels.';
                bulkLabelFeedback.classList.remove('d-none');
                return;
            }
            bulkLabelFeedback.textContent = '';
            bulkLabelFeedback.classList.add('d-none');
            openLabelCountModal(bulkLabelForm, items);
        });
    }

    if (bulkLabelFeedback) {
        bulkLabelForm.addEventListener('change', function (event) {
            if (event.target.matches('input[name="item_ids[]"]')) {
                bulkLabelFeedback.textContent = '';
                bulkLabelFeedback.classList.add('d-none');
            }
        });
    }

    if (countModalElement) {
        countModalElement.addEventListener('hide.bs.modal', function () {
            if (document.activeElement && countModalElement.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
                document.activeElement.blur();
            }
        });
    }

    const confirmCountsButton = document.getElementById('confirmProductAddingLabelCounts');
    if (confirmCountsButton) {
        confirmCountsButton.addEventListener('click', function () {
            if (!pendingLabelForm) return;
            const inputs = Array.from(countRows.querySelectorAll('[data-label-count-item-id]'));
            let totalCopies = 0;
            for (const input of inputs) {
                if (!input.checkValidity()) {
                    input.reportValidity();
                    return;
                }
                totalCopies += Number(input.value);
            }
            if (totalCopies > 10000) {
                countError.textContent = 'A single print is limited to 10,000 labels. Reduce the selected line counts.';
                return;
            }

            pendingLabelForm.querySelectorAll('[data-generated-label-count], [data-generated-label-item-id], [data-generated-label-brand], [data-generated-label-json]').forEach(function (input) {
                input.remove();
            });
            const defaultBrandVal = brandInput ? brandInput.value.trim() : '';
            if (defaultBrandVal !== '') {
                const hiddenBrand = document.createElement('input');
                hiddenBrand.type = 'hidden';
                hiddenBrand.name = 'brand_name';
                hiddenBrand.value = defaultBrandVal;
                hiddenBrand.dataset.generatedLabelBrand = '1';
                pendingLabelForm.appendChild(hiddenBrand);
            }
            const labelItemsPayload = inputs.map(function (input) {
                const itemId = input.dataset.labelCountItemId;
                const brandSel = countRows.querySelector(`[data-label-brand-item-id="${itemId}"]`);
                const itemBrandVal = (brandSel && brandSel.value.trim() !== '') ? brandSel.value.trim() : defaultBrandVal;
                const entry = {
                    id: Number(itemId),
                    count: input.value
                };
                if (itemBrandVal !== '') {
                    entry.brand_name = itemBrandVal;
                }
                return entry;
            });
            const hiddenJson = document.createElement('input');
            hiddenJson.type = 'hidden';
            hiddenJson.name = 'label_items_json';
            hiddenJson.value = JSON.stringify(labelItemsPayload);
            hiddenJson.dataset.generatedLabelJson = '1';
            pendingLabelForm.appendChild(hiddenJson);

            const disabledCheckboxes = [];
            pendingLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]').forEach(function (cb) {
                if (!cb.disabled) {
                    cb.disabled = true;
                    disabledCheckboxes.push(cb);
                }
            });

            if (confirmCountsButton && typeof confirmCountsButton.blur === 'function') {
                confirmCountsButton.blur();
            }
            const modal = getCountModal();
            if (modal) modal.hide();
            if (bulkLabelFeedback) {
                bulkLabelFeedback.textContent = `Generating labels for ${labelItemsPayload.length} line(s) (${totalCopies} total copies)...`;
                bulkLabelFeedback.classList.remove('d-none', 'text-danger');
                bulkLabelFeedback.classList.add('text-primary');
            }
            pendingLabelForm.submit();
            disabledCheckboxes.forEach(function (cb) {
                cb.disabled = false;
            });
            pendingLabelForm = null;
        });
    }

    const applyGeneratedLabelCounts = function (event) {
        const itemCounts = event?.data?.itemCounts;
        if (!itemCounts || typeof itemCounts !== 'object') return;

        Object.keys(itemCounts).forEach(function (itemId) {
            const checkbox = Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]'))
                .find(function (input) { return input.value === itemId; });
            if (!checkbox) return;

            const generatedCount = Number(event.data.itemCounts[itemId]) || 0;
            checkbox.dataset.generatedLabelCount = String(generatedCount);
            checkbox.dataset.labelsComplete = generatedCount > 0 ? '1' : '0';
            if (generatedCount > 0 && checkbox.dataset.inStock !== '1') {
                checkbox.checked = true;
            }

            const progress = document.getElementById(`productAddingLabelProgress${itemId}`);
            if (progress) {
                const stockText = checkbox.dataset.inStock === '1'
                    ? `Stocked ${checkbox.dataset.stockQty || '—'}`
                    : `Stock qty ${checkbox.dataset.purchaseQty || '—'}`;
                progress.textContent = generatedCount > 0 ? `${generatedCount} labels · ${stockText}` : 'No labels printed';
                progress.classList.toggle('text-bg-success', generatedCount > 0);
                progress.classList.toggle('text-bg-warning', generatedCount <= 0);
            }

            const stockButton = document.querySelector(`[data-product-adding-stock-button="${itemId}"]`);
            if (stockButton && checkbox.dataset.inStock !== '1' && generatedCount > 0 && stockButton.disabled) {
                stockButton.type = 'submit';
                stockButton.setAttribute('form', stockButton.dataset.stockFormId);
                stockButton.disabled = false;
                stockButton.classList.remove('btn-outline-secondary');
                stockButton.classList.add('btn-success');
                stockButton.title = `Add ${checkbox.dataset.purchaseQty || 'all'} units to stock`;
                stockButton.innerHTML = '<i class="bi bi-box-arrow-in-down me-1"></i>Add stock';
            }
        });

        if (bulkStockButton) {
            const selectedItems = selectedLineInputs();
            const eligibleItems = selectedItems.filter(function (input) {
                return input.dataset.labelsComplete === '1' && input.dataset.inStock !== '1';
            });
            bulkStockButton.disabled = eligibleItems.length === 0;
            bulkStockButton.title = eligibleItems.length > 0
                ? `Add ${eligibleItems.length} label-complete selected line(s) to stock`
                : 'Select pending lines with complete label coverage';
        }
    };

    previewFrame.addEventListener('load', function () {
        const previewDocument = previewFrame.contentDocument;
        if (!previewDocument || !previewDocument.getElementById('labelGrid')) return;
        if (bulkLabelFeedback) {
            bulkLabelFeedback.textContent = '';
            bulkLabelFeedback.classList.add('d-none');
            bulkLabelFeedback.classList.remove('text-primary');
        }
        previewPanel.classList.remove('d-none');
        if (previewFrame.contentWindow && previewFrame.contentWindow.__productAddingGeneratedItemCounts) {
            applyGeneratedLabelCounts({ data: { itemCounts: previewFrame.contentWindow.__productAddingGeneratedItemCounts } });
        }
        const contentHeight = Math.max(
            previewDocument.documentElement.scrollHeight,
            previewDocument.body ? previewDocument.body.scrollHeight : 0
        );
        previewFrame.style.height = `${Math.max(640, contentHeight + 8)}px`;
        previewPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin || event.source !== previewFrame.contentWindow || !event.data) return;
        if (event.data.type === 'product-adding-label-error') {
            if (bulkLabelFeedback) {
                bulkLabelFeedback.textContent = event.data.message || 'Could not generate labels.';
                bulkLabelFeedback.classList.remove('d-none');
            }
            previewPanel.classList.remove('d-none');
            previewFrame.style.height = '140px';
            previewPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        if (
            event.data.type !== 'product-adding-labels-generated' ||
            !event.data.itemCounts ||
            typeof event.data.itemCounts !== 'object'
        ) return;

        previewPanel.classList.remove('d-none');
        applyGeneratedLabelCounts(event);
    });
});
</script>

<?php if (!empty($qtyMismatchModal)): ?>
<div class="modal fade" id="modalQtyMismatchConfirm" tabindex="-1" aria-hidden="true" style="z-index: 1090;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
            <div class="modal-body p-0">
                <div class="mb-3">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis" style="width: 64px; height: 64px;">
                        <i class="bi bi-exclamation-triangle-fill fs-1"></i>
                    </span>
                </div>
                <h5 class="fw-bold text-dark mb-2">Warning</h5>
                <p class="text-secondary small mb-4">
                    <?= nl2br(htmlspecialchars($qtyMismatchModal['warning'] ?? '')) ?>
                </p>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary w-50 rounded-pill py-2 fw-semibold" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <form action="<?= htmlspecialchars($qtyMismatchModal['confirmUrl'] ?? '') ?>" method="POST" class="w-50 m-0">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                        <button type="submit" class="btn btn-warning text-dark w-100 rounded-pill py-2 fw-semibold shadow-sm">
                            OK
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var el = document.getElementById('modalQtyMismatchConfirm');
        if (el && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(el).show();
        }
    });
</script>
<?php endif; ?>
