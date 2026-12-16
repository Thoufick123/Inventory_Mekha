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
$canEditSavedBill = \App\Core\Auth::isSuperAdmin() ||
    \App\Core\Auth::can($isProductAddingForm ? 'product_adding' : 'purchase_billing', 'edit');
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
<style>
.product-adding-bulk-checkbox {
    width: 18px;
    height: 18px;
    margin: 0;
    cursor: pointer;
    border: 2px solid #64748b;
    flex-shrink: 0;
}
.product-adding-bulk-checkbox:checked {
    border-color: var(--primary);
}
.fg-variant-matrix-scroll {
    width: 100%;
    max-width: 100%;
    overflow: visible;
}
.fg-variant-matrix {
    width: 100%;
    min-width: 0;
    table-layout: fixed;
    border-color: #cbd5e1;
}
.fg-variant-matrix .fg-variant-purchase-date,
.fg-variant-matrix .fg-variant-expiry-date {
    font-size: 0.7rem;
    padding: 0.2rem 0.2rem;
}
.fg-variant-matrix thead th {
    min-width: 0;
    padding: .45rem .3rem;
    background: #eaf0f8;
    color: #334155;
    font-size: .62rem;
    font-weight: 800;
    letter-spacing: .035em;
    line-height: 1.25;
    white-space: normal;
    overflow-wrap: anywhere;
    vertical-align: middle;
}
.fg-variant-matrix tbody td {
    min-width: 0;
    padding: .35rem .25rem;
    background: #fff;
    overflow-wrap: anywhere;
    vertical-align: middle;
}
.fg-variant-matrix tbody tr:hover td {
    background: #f8fbff;
}
.fg-variant-matrix .fg-variant-name {
    min-width: 0;
}
.fg-variant-matrix .fg-variant-category,
.fg-variant-matrix .fg-variant-subcategory,
.fg-variant-matrix .fg-variant-sub-subcategory {
    min-width: 0;
}
.fg-variant-hierarchy-control {
    display: flex;
    align-items: center;
    gap: .2rem;
    min-width: 0;
    width: 100%;
}
.fg-variant-hierarchy-control select {
    min-width: 0;
    width: 100%;
    flex: 1 1 auto;
}
.fg-variant-hierarchy-control .btn {
    flex: 0 0 25px;
    width: 25px;
    padding: .15rem;
}
.fg-variant-attribute-control {
    display: flex;
    align-items: center;
    gap: .2rem;
    min-width: 0;
    width: 100%;
}
.fg-variant-attribute-control input,
.fg-variant-attribute-control select {
    min-width: 0;
    width: 100%;
    flex: 1 1 auto;
}
.fg-variant-attribute-control .btn {
    flex: 0 0 25px;
    width: 25px;
    padding: .15rem;
}
.fg-variant-matrix .fg-variant-hsn {
    min-width: 0;
}
.fg-variant-matrix .fg-variant-gst-rate {
    min-width: 0;
    background: #f1f5f9;
    font-weight: 700;
    text-align: right;
}
.fg-variant-matrix .form-control,
.fg-variant-matrix .form-select {
    min-width: 0;
    width: 100%;
}
.fg-attribute-option-list {
    display: flex;
    flex-wrap: wrap;
    gap: .4rem;
    max-height: 5.5rem;
    overflow-y: auto;
    padding: .15rem;
}
.fg-attribute-option {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    padding: .3rem .55rem;
    margin: 0;
    border: 1px solid #d5deea;
    border-radius: .45rem;
    background: #fff;
    cursor: pointer;
    font-size: .82rem;
    line-height: 1.2;
}
.fg-attribute-option.is-selected {
    background: #eef2ff;
    border-color: #818cf8;
    color: #3730a3;
}
.fg-attribute-option .form-check-input {
    margin: 0;
}
.fg-attribute-matrix-table {
    font-size: 0.77rem;
}
.fg-attribute-matrix-table thead th {
    background: #f8fafc;
    color: #475569;
    font-size: 0.68rem;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    padding: 0.34rem 0.5rem;
    white-space: nowrap;
}
.fg-attribute-matrix-table tbody td {
    padding: 0.4rem 0.5rem;
    vertical-align: top;
    background: #fff;
}
.fg-attribute-matrix-table .fg-attribute-option {
    padding: 0.2rem 0.45rem;
    font-size: 0.76rem;
    border-radius: 0.35rem;
}
.fg-quick-fill-panel {
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
}
.fg-quick-fill-panel .form-control,
.fg-quick-fill-panel .form-select {
    min-width: 0;
}
.fg-quick-fill-grid {
    display: flex;
    flex-wrap: wrap;
    gap: .4rem;
    overflow: visible;
}
.fg-quick-fill-grid > div:not(.d-none) {
    flex: 1 1 96px;
    min-width: 96px;
}
.fg-quick-fill-label {
    display: flex;
    align-items: center;
    gap: .25rem;
    min-height: 1.65rem;
    margin-bottom: .25rem;
    color: #475569;
    font-size: .68rem;
    font-weight: 700;
    line-height: 1.15;
    text-transform: uppercase;
    white-space: normal;
}
@media (max-width: 767.98px) {
    .fg-variant-matrix,
    .fg-variant-matrix tbody {
        display: block;
        width: 100%;
    }
    .fg-variant-matrix thead {
        display: none;
    }
    .fg-variant-matrix tbody tr {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .45rem;
        padding: .6rem;
        border-bottom: 1px solid #dee2e6;
    }
    .fg-variant-matrix tbody td {
        display: flex;
        flex-direction: column;
        gap: .2rem;
        border: 0;
        padding: .1rem;
    }
    .fg-variant-matrix tbody td::before {
        content: attr(data-label);
        color: #475569;
        font-size: .62rem;
        font-weight: 700;
        text-transform: uppercase;
    }
    .fg-variant-matrix tbody td:last-child {
        grid-column: 1 / -1;
        align-items: flex-start;
    }
}
#rollsEntryTable td.roll-photo-td {
    overflow: hidden;
    max-width: 0;
}
.roll-photo-upload-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.3rem;
    width: 100%;
    max-width: 100%;
    height: 38px;
    padding: 0 0.35rem;
    border: 1.5px dashed #cbd5e1;
    border-radius: 8px;
    background: #f8fafc;
    color: #475569;
    font-size: 0.76rem;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    overflow: hidden;
    cursor: pointer;
    transition: all 0.15s ease;
    margin: 0;
}
.roll-photo-upload-btn:hover {
    border-color: var(--primary);
    background: #eef2ff;
    color: var(--primary);
}
.roll-photo-preview-inline {
    width: 100%;
    max-width: 100%;
}
.roll-photo-preview-chip {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 3px;
    width: 100%;
    max-width: 100%;
    height: 38px;
    padding: 2px;
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    overflow: hidden;
}
@media (max-width: 1150px) {
    .roll-photo-upload-btn span {
        display: none;
    }
}
.roll-photo-thumb-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    flex-shrink: 0;
    border-radius: 5px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
    background: #fff;
}
.roll-photo-thumb-link img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.roll-photo-action-btn {
    width: 20px;
    height: 20px;
    padding: 0;
    margin: 0;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 5px;
    font-size: 0.7rem;
    line-height: 1;
    cursor: pointer;
    transition: all 0.15s ease;
}
.roll-photo-change-btn {
    background: #ffffff;
    color: #475569;
    border: 1px solid #cbd5e1;
}
.roll-photo-change-btn:hover {
    border-color: var(--primary);
    color: var(--primary);
    background: #eef2ff;
}
.roll-photo-clear-btn {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
}
.roll-photo-clear-btn:hover {
    background: #fee2e2;
    border-color: #f87171;
    color: #b91c1c;
}
.roll-delete-btn {
    width: 30px;
    height: 30px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
}
</style>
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
                                        <td class="text-end text-nowrap">₹<?= number_format((float) ($savedItem['unit_price'] ?? 0), 2) ?></td>
                                        <td class="text-end text-nowrap fw-semibold">₹<?= number_format((float) ($savedItem['total_price'] ?? 0), 2) ?></td>
                                        <td class="text-end text-nowrap fw-semibold">
                                            <?= htmlspecialchars((string) $purchaseQty) ?><?= $itemUnit !== '' ? ' ' . htmlspecialchars($itemUnit) : '' ?>
                                        </td>
                                        <td class="text-end text-nowrap <?= $isSavedItemInStock ? 'text-success' : 'text-primary' ?>">
                                            <?= htmlspecialchars((string) ($isSavedItemInStock ? $stockedQty : $purchaseQty)) ?><?= $itemUnit !== '' ? ' ' . htmlspecialchars($itemUnit) : '' ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <?php if ($savedItem['labels_complete']): ?>
                                                <span id="productAddingLabelProgress<?= $savedItemId ?>" class="badge text-bg-success">
                                                    <?= $generatedLabelQty ?> labels
                                                    <?= $isSavedItemInStock
                                                        ? ' · Stocked ' . htmlspecialchars((string) $stockedQty)
                                                        : ' · Stock qty ' . htmlspecialchars((string) $purchaseQty) ?>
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
        <?php endif; ?>
        <?php if ((!empty($isDraftPrefill) || !empty($isHeaderPrefill)) && !empty($existingAttachments)): ?>
            <?php foreach ($existingAttachments as $existingAttPath): ?>
                <input type="hidden" name="existing_attachment_paths[]" value="<?= htmlspecialchars((string) $existingAttPath) ?>">
            <?php endforeach; ?>
        <?php endif; ?>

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
                $defaultGlobalTaxMode = $bill['tax_mode'] ?? 'Exclude GST';
                $defaultGlobalGstType = $bill['gst_type'] ?? 'Exempted';
                $defaultGlobalTaxInputType = $bill['tax_input_type'] ?? 'Percentage';
                if ($hasHeaderPrefill && !empty($existingItems)) {
                    $firstItem = $existingItems[0];
                    $defaultGlobalTaxMode = $firstItem['tax_mode'] ?? 'Exclude GST';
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
                    <?php if (!empty($isEdit)): ?>
                        <input type="hidden" id="globalTaxInputType" name="global_tax_input_type" value="<?= htmlspecialchars($defaultGlobalTaxInputType ?: 'Percentage') ?>">
                    <?php else: ?>
                    <div class="col-md-1" id="globalTaxInputTypeWrap" style="<?= $defaultGlobalGstType === 'Exempted' ? 'display:none;' : '' ?>">
                        <label class="form-label small fw-semibold mb-1">Mode</label>
                        <select id="globalTaxInputType" name="global_tax_input_type" class="form-select form-select-sm" onchange="syncGlobalTaxControlsToAllRows()">
                            <option value="Percentage" <?= $defaultGlobalTaxInputType === 'Percentage' ? 'selected' : '' ?>>%</option>
                            <option value="Amount" <?= $defaultGlobalTaxInputType === 'Amount' ? 'selected' : '' ?>>₹</option>
                        </select>
                    </div>
                    <?php endif; ?>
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
        <style>
            #simplePurchaseEntryTable > :not(caption) > * > * {
                padding: 0.28rem 0.35rem !important;
                vertical-align: middle;
            }
            #simplePurchaseEntryTable .form-control-sm,
            #simplePurchaseEntryTable .form-select-sm {
                padding: 0.2rem 0.45rem;
                font-size: 0.82rem;
                height: 28px;
                min-height: 28px;
            }
            #simplePurchaseEntryTable .input-group-sm > .btn {
                padding: 0.15rem 0.45rem;
                height: 28px;
            }
        </style>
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
                            <input type="email" name="email" class="form-control">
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
        titleEls.forEach(function (el) { el.textContent = 'Add Supplier'; });
        saveButton.innerHTML = '<i class="bi bi-check-circle me-1"></i> Save & Select Supplier';
        errorBox.classList.add('d-none');
    };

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
<style>
    #modalViewSupplier .modal-header { padding: 0.55rem 0.9rem; }
    #modalViewSupplier .modal-body { padding: 0.65rem 0.9rem; }
    #modalViewSupplier .modal-footer { padding: 0.5rem 0.9rem; }
    #viewSupDetailsTable,
    #viewSupDirectoryTable {
        font-size: 0.74rem;
        font-variant-numeric: tabular-nums;
    }
    #viewSupDetailsTable > :not(caption) > * > *,
    #viewSupDirectoryTable > :not(caption) > * > * {
        padding: 0.22rem 0.4rem;
        vertical-align: middle;
        line-height: 1.2;
    }
    #viewSupDirectoryTable thead th {
        font-size: 0.66rem;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: #64748b;
        white-space: nowrap;
        padding-top: 0.32rem;
        padding-bottom: 0.32rem;
        background-color: #f8fafc;
        position: sticky;
        top: 0;
        z-index: 1;
    }
    #viewSupDirectoryTable th,
    #viewSupDirectoryTable td:not([colspan]) {
        white-space: nowrap;
    }
    .sup-dir-truncate {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .sup-action-btn {
        width: 22px;
        height: 22px;
        padding: 0 !important;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 4px !important;
        font-size: 0.72rem !important;
    }
</style>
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
                    $canEditSupplier = \App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can($supplierModule, 'edit');
                    $canDeleteSupplier = \App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can($supplierModule, 'delete');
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

<script>
const isEditMode = <?= $isEdit ? 'true' : 'false' ?>;
const hasPrefillData = <?= $hasPrefill ? 'true' : 'false' ?>;
const existingRolls = <?= json_encode($existingRolls) ?>;
const existingOther = <?= json_encode($existingOther) ?>;
const existingFinished = <?= json_encode($existingFinished) ?>;
let savedRollSpecsRegistry = <?= json_encode($savedRollSpecs ?? []) ?>;
const savedColorsRegistry = <?= json_encode($savedColors ?? []) ?>;
const savedDesignsRegistry = <?= json_encode($savedDesigns ?? []) ?>;
const isProductAddingForm = <?= $isProductAddingForm ? 'true' : 'false' ?>;
const productAddingCategories = <?= json_encode($categories ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const productAddingSubcategories = <?= json_encode($subcategories ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const productAddingSubSubcategories = <?= json_encode($subSubcategories ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const productAddingAttributes = <?= json_encode($productAttributes ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const quickCategorySaveUrl = <?= json_encode($quickCategorySaveUrl) ?>;
const quickAttributeSaveUrl = <?= json_encode($quickAttributeSaveUrl) ?>;
const invoiceCheckUrl = <?= json_encode($invoiceCheckUrl) ?>;
const rollPhotoLookupUrl = <?= json_encode($rollPhotoLookupUrl ?? \App\Core\Controller::url($isProductAddingForm ? '/m/product_adding/roll_photo_lookup' : '/m/purchase_billing/roll_photo_lookup')) ?>;
const rollPhotoLookupTimers = {};

let rollCounter = 0;
let otherCounter = 0;
let finishedCounter = 0;
let currentHsnTarget = { type: 'rolls', id: 1 };
let createdHsnList = <?= json_encode($hsnList ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.hsnSearchData = createdHsnList;

function escapeHtml(text) {
    if (!text) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function generateRollCode(num, name = '') {
    const clean = (name || '').trim().toUpperCase().replace(/\s+/g, '-');
    if (clean) {
        return 'ROLL-' + clean;
    }
    return 'ROLL-' + (num < 10 ? '0' + num : num);
}

function updateRollHeaderCode(id) {
    const card = document.getElementById('rollCard_' + id);
    if (!card) return;
    const input = card.querySelector('.roll-input-code');
    const badge = card.querySelector('.roll-code-badge');
    if (badge) {
        badge.textContent = generateRollCode(id, input ? input.value : '');
    }
}

function getHsnInputAttributes(selectedVal = '') {
    const row = findHsnMasterRow(selectedVal);
    return `data-hsn-gst-rate="${escapeHtml(row?.gst_rate ?? '')}" data-hsn-rate-note="${escapeHtml(row?.rate_note || '')}"`;
}

function findHsnMasterRow(code) {
    if (!code) return null;
    const clean = String(code).trim().toUpperCase();
    return Array.isArray(createdHsnList)
        ? (createdHsnList.find(item => item.hsn_code.toUpperCase() === clean && (item.code_type || 'HSN') === 'HSN') || null)
        : null;
}

function setHsnInputMetadata(input, code) {
    const row = findHsnMasterRow(code);
    input.dataset.hsnGstRate = (row?.gst_rate !== null && row?.gst_rate !== undefined && row?.gst_rate !== '') ? row.gst_rate : '';
    input.dataset.hsnRateNote = row?.rate_note || '';
}

function resolveHsnInputMetadata(input) {
    if (input) {
        setHsnInputMetadata(input, input.value);
    }
}

function setHsnInputValue(input, row) {
    input.value = row.hsn_code || '';
    input.dataset.hsnGstRate = row.gst_rate ?? '';
    input.dataset.hsnRateNote = row.rate_note || '';
    const gstTargetSel = input.dataset.hsnGstTarget;
    if (gstTargetSel) {
        const gstTarget = document.querySelector(gstTargetSel);
        if (gstTarget) {
            gstTarget.value = (row.gst_rate !== null && row.gst_rate !== undefined && row.gst_rate !== '') ? row.gst_rate : '';
        }
    }
}

let unitOptions = [
    'Pieces',
    'Kilograms',
    'Metres',
    'Litres',
    'Boxes',
    'Packs',
    'Pairs',
    'Sets',
    'Bundles',
    'Other'
];
let currentUnitTarget = 0;

function getUnitOptionsHtml(selectedVal = 'Pieces') {
    let html = '';
    unitOptions.forEach(function(u) {
        const isSel = (u.toLowerCase() === (selectedVal || '').toLowerCase()) ? 'selected' : '';
        html += `<option value="${escapeHtml(u)}" ${isSel}>${escapeHtml(u)}</option>`;
    });
    html += `<option value="__add_new__" class="fw-bold text-primary">+ Add New Unit...</option>`;
    return html;
}

function promptAddUnit(targetId) {
    currentUnitTarget = targetId;
    document.getElementById('newUnitName').value = '';
    const modal = new bootstrap.Modal(document.getElementById('modalQuickUnit'));
    modal.show();
}

function onUnitChange(select, targetId) {
    if (select.value === '__add_new__') {
        promptAddUnit(targetId);
        select.value = unitOptions[0];
    } else {
        syncOtherTable();
    }
}

function saveAndSelectUnit() {
    const raw = document.getElementById('newUnitName').value.trim();
    if (!raw) {
        alert('Please enter a unit name.');
        return;
    }
    const unitName = raw.charAt(0).toUpperCase() + raw.slice(1);
    if (!unitOptions.includes(unitName)) {
        unitOptions.push(unitName);
    }

    document.querySelectorAll('.other-input-unit').forEach(function(select) {
        const currentVal = select.value;
        select.innerHTML = getUnitOptionsHtml(currentVal);
    });

    if (currentUnitTarget) {
        const targetSelect = document.querySelector(`#otherCard_${currentUnitTarget} .other-input-unit`);
        if (targetSelect) {
            targetSelect.value = unitName;
        }
        syncOtherTable();
    }

    const modalEl = document.getElementById('modalQuickUnit');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();
}

function promptAddHsn(targetId, targetType = 'rolls') {
    currentHsnTarget = { type: targetType, id: targetId };
    clearInlineHsnError();
    document.getElementById('newHsnCode').value = '';
    document.getElementById('newHsnDesc').value = '';
    document.getElementById('newHsnGstRate').value = '';
    const catEl = document.getElementById('newHsnCategory');
    if (catEl) catEl.value = '';
    const modal = new bootstrap.Modal(document.getElementById('modalQuickHsn'));
    modal.show();
}

function promptAddQuickFillHsn(fgId) {
    currentHsnTarget = { type: 'quick_fill', id: fgId };
    clearInlineHsnError();
    document.getElementById('newHsnCode').value = '';
    document.getElementById('newHsnDesc').value = '';
    document.getElementById('newHsnGstRate').value = '';
    const catEl = document.getElementById('newHsnCategory');
    if (catEl) catEl.value = '';
    new bootstrap.Modal(document.getElementById('modalQuickHsn')).show();
}

function showInlineHsnError(message) {
    const error = document.getElementById('quickHsnInlineError');
    if (!error) return;
    error.textContent = message;
    error.classList.remove('d-none');
}

function clearInlineHsnError() {
    const error = document.getElementById('quickHsnInlineError');
    if (!error) return;
    error.textContent = '';
    error.classList.add('d-none');
}

function saveAndSelectHsn() {
    const code = document.getElementById('newHsnCode').value.trim().toUpperCase();
    const desc = document.getElementById('newHsnDesc').value.trim();
    const rateInput = document.getElementById('newHsnGstRate').value.trim();
    const rate = rateInput !== '' ? parseFloat(rateInput) : null;
    const category = document.getElementById('newHsnCategory')?.value.trim() || '';

    if (!/^[0-9]{4}$|^[0-9]{6}$|^[0-9]{8}$/.test(code)) {
        showInlineHsnError('Enter a valid numeric HSN code with 4, 6, or 8 digits.');
        document.getElementById('newHsnCode').focus();
        return;
    }
    if (rateInput === '') {
        showInlineHsnError('GST percentage is required and must be between 0.00 and 100.00.');
        document.getElementById('newHsnGstRate').focus();
        return;
    }
    if (!Number.isFinite(rate) || rate < 0 || rate > 100) {
        showInlineHsnError('GST percentage must be between 0.00 and 100.00.');
        document.getElementById('newHsnGstRate').focus();
        return;
    }

    const existing = createdHsnList.find(item => item.hsn_code === code && item.code_type === 'HSN');
    if (existing) {
        applyCreatedHsn(existing);
        return;
    }

    const formData = new FormData();
    const csrfVal = document.querySelector('input[name="csrf_token"]')?.value || '';
    if (csrfVal) formData.append('csrf_token', csrfVal);
    formData.append('hsn_code', code);
    formData.append('code_type', 'HSN');
    formData.append('description', desc);
    formData.append('category', category);
    formData.append('gst_rate', rate === null ? '' : rate);
    formData.append('rate_note', '');
    if (isProductAddingForm) {
        formData.append('concern_id', String(getProductAddingConcernId() || ''));
    }

    fetch('<?= $hsnSaveUrl ?>', {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => {
        if (!r.ok) throw new Error('Unable to save HSN code.');
        return r.json();
    })
    .then(data => {
        if (data.duplicate) {
            const dupMsg = data.message || 'This HSN code already exists in HSN Master.';
            showInlineHsnError(dupMsg);
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Duplicate HSN Code',
                    text: dupMsg,
                    confirmButtonColor: '#d97706'
                });
            }
            return;
        }
        if (!data.success) throw new Error(data.message || 'Unable to save HSN code.');
        applyCreatedHsn(data);
    })
    .catch(err => {
        showInlineHsnError(err.message || 'Unable to save HSN code. Please try again.');
    });
}

function applyCreatedHsn(hsn) {
    const { hsn_code: code, gst_rate: rate, rate_note: rateNote = '', code_type: type = 'HSN' } = hsn;
    const exists = createdHsnList.some(item => item.hsn_code === code && item.code_type === type);
    if (!exists) {
        createdHsnList.push(hsn);
    } else {
        createdHsnList = createdHsnList.map(item => item.hsn_code === code && item.code_type === type ? hsn : item);
    }

    const selectedHsn = { hsn_code: code, gst_rate: rate, rate_note: rateNote };

    if (currentHsnTarget.type === 'rolls') {
        const activeInput = document.querySelector(`#rollCard_${currentHsnTarget.id} .roll-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onRollHsnChange(currentHsnTarget.id);
        syncRollsTable();
    } else if (currentHsnTarget.type === 'other') {
        const activeInput = document.querySelector(`#otherCard_${currentHsnTarget.id} .other-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onOtherHsnChange(currentHsnTarget.id);
        syncOtherTable();
    } else if (currentHsnTarget.type === 'finished') {
        const activeInput = document.querySelector(`#finishedCard_${currentHsnTarget.id} .fg-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onFinishedHsnChange(currentHsnTarget.id);
        syncFinishedTable();
    } else if (currentHsnTarget.type === 'quick_fill') {
        const activeInput = document.getElementById(`fgQuickHsn_${currentHsnTarget.id}`);
        if (activeInput) {
            setHsnInputValue(activeInput, selectedHsn);
            activeInput.dispatchEvent(new Event('input', { bubbles: true }));
            activeInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const gstInput = document.getElementById(`fgQuickGst_${currentHsnTarget.id}`);
        if (gstInput) {
            gstInput.value = rate !== undefined && rate !== null && rate !== '' ? rate : '';
        }
    } else if (currentHsnTarget.type === 'simple') {
        const activeInput = document.querySelector(`#simpleCard_${currentHsnTarget.id} .simple-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onSimpleHsnChange(currentHsnTarget.id);
        syncSimplePurchaseTable();
    }

    const modalEl = document.getElementById('modalQuickHsn');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();
}

function renderRollPhotoPreviewChip(rollId, photoUrl, photoName = 'Roll Photo') {
    const previewContainer = document.getElementById(`photoPreview_${rollId}`);
    const triggerEl = document.getElementById(`rollPhotoTrigger_${rollId}`);
    if (!previewContainer) return;

    const safeUrl = escapeHtml(photoUrl);
    const safeName = escapeHtml(photoName || 'Roll Photo');
    previewContainer.innerHTML = `
        <div class="roll-photo-preview-chip" title="${safeName}">
            <a href="${safeUrl}" target="_blank" rel="noopener" class="roll-photo-thumb-link" title="View full image: ${safeName}" onclick="return openRollPhotoModal(event, ${rollId})">
                <img src="${safeUrl}" alt="${safeName}">
            </a>
            <label for="rollPhotoInput_${rollId}" class="roll-photo-action-btn roll-photo-change-btn" title="Change photo (${safeName})">
                <i class="bi bi-pencil"></i>
            </label>
            <button type="button" class="roll-photo-action-btn roll-photo-clear-btn" onclick="clearRollPhoto(${rollId})" title="Remove photo">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    `;
    previewContainer.classList.remove('d-none');
    if (triggerEl) triggerEl.classList.add('d-none');
}

function resetRollPhotoPreview(rollId) {
    const previewContainer = document.getElementById(`photoPreview_${rollId}`);
    const triggerEl = document.getElementById(`rollPhotoTrigger_${rollId}`);
    if (previewContainer) {
        previewContainer.innerHTML = '';
        previewContainer.classList.add('d-none');
    }
    if (triggerEl) triggerEl.classList.remove('d-none');
}

function openRollPhotoModal(event, rollId) {
    const card = document.getElementById(`rollCard_${rollId}`);
    const photoUrl = card?.dataset?.photoUrl || '';
    const photoName = card?.dataset?.photoName || 'Roll Photo';
    const modalEl = document.getElementById('modalRollPhotoPreview');
    const modalImg = document.getElementById('modalRollPhotoPreviewImg');
    const modalTitle = document.getElementById('modalRollPhotoPreviewTitle');
    if (photoUrl && modalEl && modalImg && window.bootstrap?.Modal) {
        if (event) event.preventDefault();
        modalImg.src = photoUrl;
        if (modalTitle) modalTitle.textContent = photoName;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        return false;
    }
    return true;
}

function setRollPhotoInlineError(rollId, message) {
    const trigger = document.getElementById(`rollPhotoTrigger_${rollId}`);
    const errorEl = document.getElementById(`rollPhotoError_${rollId}`);
    if (message) {
        if (trigger) trigger.classList.add('border-danger', 'text-danger');
        if (errorEl) {
            errorEl.textContent = message;
            errorEl.classList.remove('d-none');
        }
    } else {
        if (trigger) trigger.classList.remove('border-danger', 'text-danger');
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
        }
    }
}

function previewRollPhoto(input, rollId) {
    const card = document.getElementById(`rollCard_${rollId}`);
    if (!card) return;

    const file = input.files && input.files[0];

    if (file) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
        const allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowedExts.includes(ext) || (file.type && !allowedMimes.includes(file.type.toLowerCase()))) {
            input.value = '';
            delete card.dataset.photoUrl;
            delete card.dataset.photoName;
            resetRollPhotoPreview(rollId);
            setRollPhotoInlineError(rollId, 'Only JPG, PNG, or WEBP images allowed.');
            syncRollsTable();
            return;
        }
        if (file.size <= 0 || file.size > 5 * 1024 * 1024) {
            input.value = '';
            delete card.dataset.photoUrl;
            delete card.dataset.photoName;
            resetRollPhotoPreview(rollId);
            setRollPhotoInlineError(rollId, 'Image must be 5 MB or less.');
            syncRollsTable();
            return;
        }
        setRollPhotoInlineError(rollId, '');
        const reader = new FileReader();
        reader.onload = function(e) {
            const dataUrl = e.target.result;
            card.dataset.manualPhoto = '1';
            delete card.dataset.autoPhotoFetched;
            card.dataset.photoUrl = dataUrl;
            card.dataset.photoName = file.name;
            renderRollPhotoPreviewChip(rollId, dataUrl, file.name);
            syncRollsTable();
        };
        reader.readAsDataURL(file);
    } else {
        setRollPhotoInlineError(rollId, '');
        delete card.dataset.photoUrl;
        delete card.dataset.photoName;
        resetRollPhotoPreview(rollId);
        syncRollsTable();
    }
}

function clearRollPhoto(rollId) {
    const card = document.getElementById(`rollCard_${rollId}`);
    if (!card) return;
    card.dataset.manualPhoto = '1';
    delete card.dataset.autoPhotoFetched;
    const fileInput = card.querySelector('.roll-input-photo');
    if (fileInput) fileInput.value = '';
    const existingPhotoInput = card.querySelector('input[name$="[existing_photo]"]');
    if (existingPhotoInput) existingPhotoInput.value = '';
    delete card.dataset.photoUrl;
    delete card.dataset.photoName;
    resetRollPhotoPreview(rollId);
    syncRollsTable();
}

function switchSectionAction(section) {
    // Header quick action button removed per user request
}

function onRollGstTypeChange(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;

    const gstSelect = card.querySelector('.roll-input-gst');
    const gstType = gstSelect?.value || 'Exempted';
    const dynamicContainer = document.getElementById('gstDynamic_' + rollId);
    const sgstCol = document.getElementById('sgstCol_' + rollId);
    const cgstCol = document.getElementById('cgstCol_' + rollId);
    const igstCol = document.getElementById('igstCol_' + rollId);

    const hsnInput = card.querySelector('.roll-input-hsn');
    const hsnGst = parseFloat(hsnInput?.dataset?.hsnGstRate) || 0;

    const exemptBadge = document.getElementById('rollExemptBadge_' + rollId);
    if (gstType === 'Exempted') {
        // When Exempted: dynamic fields do NOT come
        if (dynamicContainer) dynamicContainer.classList.add('d-none');
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        // Show fields based on Image 2
        if (dynamicContainer) dynamicContainer.classList.remove('d-none');
        if (exemptBadge) exemptBadge.classList.add('d-none');

        const taxType = card.querySelector('.roll-input-tax-type')?.value || 'Percentage';
        const isPct = (taxType === 'Percentage');

        if (gstType === 'Both (CGST and SGST)') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.roll-input-sgst');
            const cgstInput = card.querySelector('.roll-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'CGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const cgstInput = card.querySelector('.roll-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(cgstInput.value) === 0 || !cgstInput.value)) {
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'SGST') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.roll-input-sgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'IGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.remove('d-none');

            const igstInput = card.querySelector('.roll-input-igst');
            if (isPct && hsnGst > 0 && (parseFloat(igstInput.value) === 0 || !igstInput.value)) {
                igstInput.value = hsnGst.toFixed(2);
            }
        }
    }

    syncRollsTable();
}

function onRollTaxInputTypeChange(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const taxType = card.querySelector('.roll-input-tax-type')?.value || 'Percentage';
    const isPct = (taxType === 'Percentage');

    const sgstLabel = card.querySelector('.roll-sgst-label');
    const cgstLabel = card.querySelector('.roll-cgst-label');
    const igstLabel = card.querySelector('.roll-igst-label');

    if (sgstLabel) sgstLabel.textContent = isPct ? 'SGST (%)' : 'SGST (₹)';
    if (cgstLabel) cgstLabel.textContent = isPct ? 'CGST (%)' : 'CGST (₹)';
    if (igstLabel) igstLabel.textContent = isPct ? 'IGST (%)' : 'IGST (₹)';

    syncRollsTable();
}

function onRollHsnChange(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const hsnInput = card.querySelector('.roll-input-hsn');
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    applyHsnRateToGstInputs(card, 'roll');
    onRollGstTypeChange(rollId);
}

function updateHsnRateNote(input) {
    if (!input) return;
    const note = input.parentElement.querySelector('.hsn-rate-note');
    if (note) {
        note.textContent = input.dataset.hsnRateNote || (input.value ? 'Verify the applicable GST rate for this classification.' : '');
    }
}

function applyHsnRateToGstInputs(card, prefix) {
    const taxType = card.querySelector(`.${prefix}-input-tax-type`)?.value || 'Percentage';
    if (taxType !== 'Percentage') return;

    const hsnInput = card.querySelector(`.${prefix}-input-hsn`);
    const rateText = hsnInput?.dataset?.hsnGstRate ?? '';
    const gstRate = rateText === '' ? null : Number(rateText);
    const sgstInput = card.querySelector(`.${prefix}-input-sgst`);
    const cgstInput = card.querySelector(`.${prefix}-input-cgst`);
    const igstInput = card.querySelector(`.${prefix}-input-igst`);

    [sgstInput, cgstInput, igstInput].forEach(input => {
        if (input) input.value = '';
    });

    if (gstRate === null || !Number.isFinite(gstRate) || gstRate < 0 || gstRate > 100) return;

    const gstSelect = card.querySelector(`.${prefix}-input-gst`);
    const globalGstType = document.getElementById('globalGstType')?.value || 'Exempted';
    let gstType = gstSelect?.value || 'Exempted';

    if (globalGstType === 'Exempted' || gstType === 'Exempted') {
        if (gstSelect) gstSelect.value = 'Exempted';
        return;
    }

    const halfRate = (gstRate / 2).toFixed(2);
    if (gstType === 'Both (CGST and SGST)') {
        if (sgstInput) sgstInput.value = halfRate;
        if (cgstInput) cgstInput.value = halfRate;
    } else if (gstType === 'CGST') {
        if (cgstInput) cgstInput.value = halfRate;
    } else if (gstType === 'SGST') {
        if (sgstInput) sgstInput.value = halfRate;
    } else if (gstType === 'IGST' && igstInput) {
        igstInput.value = gstRate.toFixed(2);
    }
}

function onRollHsnInput(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const hsnInput = card.querySelector('.roll-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'roll');
        onRollGstTypeChange(rollId);
    }
}

function onOtherGstTypeChange(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;

    const gstSelect = card.querySelector('.other-input-gst');
    const gstType = gstSelect?.value || 'Exempted';
    const dynamicContainer = document.getElementById('otherGstDynamic_' + otherId);
    const sgstCol = document.getElementById('otherSgstCol_' + otherId);
    const cgstCol = document.getElementById('otherCgstCol_' + otherId);
    const igstCol = document.getElementById('otherIgstCol_' + otherId);

    const hsnInput = card.querySelector('.other-input-hsn');
    const hsnGst = parseFloat(hsnInput?.dataset?.hsnGstRate) || 0;

    const exemptBadge = document.getElementById('otherExemptBadge_' + otherId);
    if (gstType === 'Exempted') {
        if (dynamicContainer) dynamicContainer.classList.add('d-none');
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        if (dynamicContainer) dynamicContainer.classList.remove('d-none');
        if (exemptBadge) exemptBadge.classList.add('d-none');

        const taxType = card.querySelector('.other-input-tax-type')?.value || 'Percentage';
        const isPct = (taxType === 'Percentage');

        if (gstType === 'Both (CGST and SGST)') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.other-input-sgst');
            const cgstInput = card.querySelector('.other-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'CGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const cgstInput = card.querySelector('.other-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(cgstInput.value) === 0 || !cgstInput.value)) {
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'SGST') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.other-input-sgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'IGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.remove('d-none');

            const igstInput = card.querySelector('.other-input-igst');
            if (isPct && hsnGst > 0 && (parseFloat(igstInput.value) === 0 || !igstInput.value)) {
                igstInput.value = hsnGst.toFixed(2);
            }
        }
    }
    syncOtherTable();
}

function onOtherTaxInputTypeChange(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;
    const taxType = card.querySelector('.other-input-tax-type')?.value || 'Percentage';
    const isPct = (taxType === 'Percentage');

    const sgstLabel = card.querySelector('.other-sgst-label');
    const cgstLabel = card.querySelector('.other-cgst-label');
    const igstLabel = card.querySelector('.other-igst-label');

    if (sgstLabel) sgstLabel.textContent = isPct ? 'SGST (%)' : 'SGST (₹)';
    if (cgstLabel) cgstLabel.textContent = isPct ? 'CGST (%)' : 'CGST (₹)';
    if (igstLabel) igstLabel.textContent = isPct ? 'IGST (%)' : 'IGST (₹)';

    syncOtherTable();
}

function onOtherHsnChange(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;
    const hsnInput = card.querySelector('.other-input-hsn');
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    applyHsnRateToGstInputs(card, 'other');
    onOtherGstTypeChange(otherId);
}

function onOtherHsnInput(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;
    const hsnInput = card.querySelector('.other-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'other');
        onOtherGstTypeChange(otherId);
    }
}

function onFinishedGstTypeChange(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;

    const gstSelect = card.querySelector('.fg-input-gst');
    const gstType = gstSelect?.value || 'Exempted';
    const dynamicContainer = document.getElementById('fgGstDynamic_' + fgId);
    const sgstCol = document.getElementById('fgSgstCol_' + fgId);
    const cgstCol = document.getElementById('fgCgstCol_' + fgId);
    const igstCol = document.getElementById('fgIgstCol_' + fgId);

    const hsnInput = card.querySelector('.fg-input-hsn');
    const hsnGst = parseFloat(hsnInput?.dataset?.hsnGstRate) || 0;

    const exemptBadge = document.getElementById('otherExemptBadge_' + otherId);
    if (gstType === 'Exempted') {
        if (dynamicContainer) dynamicContainer.classList.add('d-none');
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        if (dynamicContainer) dynamicContainer.classList.remove('d-none');
        if (exemptBadge) exemptBadge.classList.add('d-none');

        const taxType = card.querySelector('.fg-input-tax-type')?.value || 'Percentage';
        const isPct = (taxType === 'Percentage');

        if (gstType === 'Both (CGST and SGST)') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.fg-input-sgst');
            const cgstInput = card.querySelector('.fg-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'CGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const cgstInput = card.querySelector('.fg-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(cgstInput.value) === 0 || !cgstInput.value)) {
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'SGST') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.fg-input-sgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'IGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.remove('d-none');

            const igstInput = card.querySelector('.fg-input-igst');
            if (isPct && hsnGst > 0 && (parseFloat(igstInput.value) === 0 || !igstInput.value)) {
                igstInput.value = hsnGst.toFixed(2);
            }
        }
    }
    syncFinishedTable();
}

function onFinishedTaxInputTypeChange(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    const taxType = card.querySelector('.fg-input-tax-type')?.value || 'Percentage';
    const isPct = (taxType === 'Percentage');

    const sgstLabel = card.querySelector('.fg-sgst-label');
    const cgstLabel = card.querySelector('.fg-cgst-label');
    const igstLabel = card.querySelector('.fg-igst-label');

    if (sgstLabel) sgstLabel.textContent = isPct ? 'SGST (%)' : 'SGST (₹)';
    if (cgstLabel) cgstLabel.textContent = isPct ? 'CGST (%)' : 'CGST (₹)';
    if (igstLabel) igstLabel.textContent = isPct ? 'IGST (%)' : 'IGST (₹)';

    syncFinishedTable();
}

function onFinishedHsnChange(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    const hsnInput = card.querySelector('.fg-input-hsn');
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const catalogGstRate = card.querySelector('.fg-input-catalog-gst-rate');
    const hsnRate = parseFloat(hsnInput?.dataset.hsnGstRate || '');
    if (catalogGstRate && Number.isFinite(hsnRate)) {
        catalogGstRate.value = hsnRate.toFixed(2);
    }
    applyHsnRateToGstInputs(card, 'fg');
    onFinishedGstTypeChange(fgId);
}

function onFinishedHsnInput(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    const hsnInput = card.querySelector('.fg-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'fg');
        onFinishedGstTypeChange(fgId);
    }
}

function getProductAddingConcernId() {
    const concernSelect = document.getElementById('billConcernId');
    return parseInt(concernSelect?.value || <?= (int) ($selectedCid ?? 0) ?>, 10) || 0;
}

function getProductAddingScopedRows(rows) {
    if (!Array.isArray(rows)) return [];
    const concernId = getProductAddingConcernId();
    if (!concernId) return rows;
    return [...rows].sort((a, b) => {
        const aMatchesConcern = Number(a.concern_id) === concernId;
        const bMatchesConcern = Number(b.concern_id) === concernId;
        return Number(bMatchesConcern) - Number(aMatchesConcern);
    });
}

function getProductAddingScopedAttributeRows() {
    return Array.isArray(productAddingAttributes) ? productAddingAttributes : [];
}

function getProductAddingAttributeValues(type, categoryId = '', subcategoryId = '', subSubcategoryId = '') {
    const values = [];
    getProductAddingScopedAttributeRows().forEach(attribute => {
        if (String(attribute.attribute_type || '').toLowerCase() !== type) return;
        if (categoryId) {
            const attributeCategoryId = String(attribute.category_id || '');
            if (attributeCategoryId && attributeCategoryId !== String(categoryId)) return;
        }
        if (subcategoryId) {
            const attributeSubcategoryId = String(attribute.subcategory_id || '');
            if (attributeSubcategoryId && attributeSubcategoryId !== String(subcategoryId)) return;
        }
        if (subSubcategoryId) {
            const attributeSubSubcategoryId = String(attribute.sub_sub_category_id || '');
            if (attributeSubSubcategoryId && attributeSubSubcategoryId !== String(subSubcategoryId)) return;
        }
        String(attribute.attribute_value || '').split(/[,;|]+/).forEach(value => {
            value = value.trim();
            if (value && !values.includes(value)) values.push(value);
        });
    });
    return values;
}

function buildProductAddingSubcategoryOptions(categoryId) {
    let html = '<option value="">-- Optional --</option>';
    const catIdStr = String(categoryId || '').trim();
    if (!catIdStr) return html;
    getProductAddingScopedRows(productAddingSubcategories)
        .filter(sub => String(sub.category_id) === catIdStr)
        .forEach(sub => {
            html += `<option value="${escapeHtml(sub.id)}">${escapeHtml(sub.name)}</option>`;
        });
    return html;
}

function buildProductAddingSubSubcategoryOptions(subcategoryId) {
    let html = '<option value="">-- Optional --</option>';
    const subIdStr = String(subcategoryId || '').trim();
    if (!subIdStr) return html;
    getProductAddingScopedRows(productAddingSubSubcategories)
        .filter(ss => String(ss.subcategory_id) === subIdStr)
        .forEach(ss => {
            html += `<option value="${escapeHtml(ss.id)}">${escapeHtml(ss.name)}</option>`;
        });
    return html;
}

function buildProductAddingCategoryOptions() {
    let html = '<option value="">-- Select category --</option>';
    const activeConcernId = getProductAddingConcernId();
    const seenNames = new Set();
    getProductAddingScopedRows(productAddingCategories).forEach(category => {
        if (!activeConcernId) {
            const key = String(category.name || '').trim().toLowerCase();
            if (seenNames.has(key)) return;
            seenNames.add(key);
        }
        html += `<option value="${escapeHtml(category.id)}" data-concern-id="${escapeHtml(category.concern_id || '')}">${escapeHtml(category.name)}</option>`;
    });
    return html;
}

function buildProductAddingAttributeSelect(type, id, label) {
    const values = getProductAddingAttributeValues(type);
    if (values.length === 0) {
        return `<div class="col-md-3">
            <label class="form-label small fw-semibold">${escapeHtml(label)} <span class="text-danger">*</span></label>
            <input type="text" name="finished_goods[${id}][${type}]" class="form-control form-control-sm fg-input-product-attribute" data-attribute-type="${escapeHtml(type)}" required>
        </div>`;
    }
    let options = `<option value="">-- Select ${escapeHtml(label.toLowerCase())} --</option>`;
    values.forEach(value => {
        options += `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`;
    });
    return `<div class="col-md-3">
        <label class="form-label small fw-semibold">${escapeHtml(label)} <span class="text-danger">*</span></label>
        <select name="finished_goods[${id}][${type}]" class="form-select form-select-sm fg-input-product-attribute" data-attribute-type="${escapeHtml(type)}" required>${options}</select>
    </div>`;
}

function getProductAddingMatrixAttributeTypes() {
    const reservedTypes = [
        'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
        'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'hsn_code', 'variant', 'style_code',
        'category_id', 'subcategory_id', 'sub_sub_category_id', 'catalog_gst_rate', 'tax_mode', 'gst',
        'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst', 'mrp', 'selling_price',
        'weight', 'allocated_qty', 'custom_attributes', 'catalog_style_name', 'variant_name', 'brand_name'
    ];
    return [...new Set(getProductAddingScopedAttributeRows()
        .map(attribute => String(attribute.attribute_type || '').toLowerCase().trim())
        .filter(type => type && !reservedTypes.includes(type)))];
}

function getProductAddingOtherAttributeTypes() {
    const reservedTypes = [
        'size', 'color', 'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
        'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'hsn_code', 'variant', 'style_code',
        'category_id', 'subcategory_id', 'sub_sub_category_id', 'catalog_gst_rate', 'tax_mode', 'gst',
        'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst', 'mrp', 'selling_price',
        'weight', 'allocated_qty', 'custom_attributes', 'catalog_style_name', 'variant_name', 'brand_name'
    ];
    return [...new Set(getProductAddingScopedAttributeRows()
        .map(attribute => String(attribute.attribute_type || '').toLowerCase().trim())
        .filter(type => type && type !== 'size' && type !== 'color' && !reservedTypes.includes(type)))];
}

function buildProductAddingVariantAttributeCell(type, cardId, rowIndex) {
    const row = document.getElementById(`fgVariantRow_${cardId}_${rowIndex}`);
    const categoryId = resolveProductAddingCategoryId(row?.querySelector('.fg-variant-category')?.value || '');
    const subcategoryId = resolveProductAddingSubcategoryId(categoryId, row?.querySelector('.fg-variant-subcategory')?.value || '');
    const subSubcategoryId = resolveProductAddingSubSubcategoryId(subcategoryId, row?.querySelector('.fg-variant-sub-subcategory')?.value || '');
    const values = getProductAddingAttributeValues(type, categoryId, subcategoryId, subSubcategoryId);
    const name = `finished_goods[${cardId}][variants][${rowIndex}][${type}]`;
    const required = false;
    const label = type.charAt(0).toUpperCase() + type.slice(1);
    if (values.length === 0) {
        return `<td data-label="${escapeHtml(label)}"><div class="fg-variant-attribute-control">
            <input type="text" name="${escapeHtml(name)}" class="form-control form-control-sm fg-variant-attribute" data-attribute-type="${escapeHtml(type)}" aria-label="${escapeHtml(label)}" ${required ? 'required' : ''} oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex})">
            <button type="button" class="btn btn-outline-primary btn-sm" data-attribute-type="${escapeHtml(type)}" title="Save this ${escapeHtml(label.toLowerCase())} as an option" aria-label="Save ${escapeHtml(label.toLowerCase())} as an option" onclick="saveProductAddingAttributeValue(this.dataset.attributeType, this.parentElement.querySelector('[data-attribute-type]')?.value, ${cardId}, ${rowIndex})"><i class="bi bi-plus-lg"></i></button>
        </div></td>`;
    }
    let options = `<option value="">-- ${escapeHtml(label)} --</option>`;
    values.forEach(value => {
        options += `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`;
    });
    if (!['color', 'size'].includes(type)) {
        options += '<option value="__add_new_attribute_value__">+ Add New Value...</option>';
    }
    return `<td data-label="${escapeHtml(label)}"><select name="${escapeHtml(name)}" class="form-select form-select-sm fg-variant-attribute" data-attribute-type="${escapeHtml(type)}" aria-label="${escapeHtml(label)}" ${required ? 'required' : ''} onchange="handleProductAddingAttributeChange(this, ${cardId}, ${rowIndex})">${options}</select></td>`;
}

let addAttrTargetCardId = null;

function promptAddProductAddingAttribute(fgId) {
    addAttrTargetCardId = fgId;
    const nameInput = document.getElementById('addAttrModalName');
    const valuesInput = document.getElementById('addAttrModalValues');
    const errorEl = document.getElementById('addAttrModalError');
    if (nameInput) nameInput.value = '';
    if (valuesInput) valuesInput.value = '';
    if (errorEl) {
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
    }
    const modalEl = document.getElementById('addProductAttributeModal');
    if (modalEl && window.bootstrap?.Modal) {
        const instance = bootstrap.Modal.getOrCreateInstance(modalEl);
        instance.show();
        setTimeout(() => nameInput?.focus(), 180);
    }
}

async function submitAddProductAttributeModal() {
    const fgId = addAttrTargetCardId;
    const nameInput = document.getElementById('addAttrModalName');
    const valuesInput = document.getElementById('addAttrModalValues');
    const errorEl = document.getElementById('addAttrModalError');
    const showErr = (msg) => {
        if (!errorEl) return;
        errorEl.textContent = msg;
        errorEl.classList.remove('d-none');
    };
    if (errorEl) errorEl.classList.add('d-none');

    const trimmedLabel = (nameInput?.value || '').trim();
    if (!trimmedLabel) {
        showErr('Enter an attribute name.');
        nameInput?.focus();
        return;
    }

    let type = trimmedLabel.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    if (/^[0-9]/.test(type)) type = `attribute_${type}`;
    if (!type || type.length > 50) {
        showErr('Use an attribute name that is at most 50 characters.');
        nameInput?.focus();
        return;
    }
    const reservedTypes = [
        'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
        'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'hsn_code', 'variant', 'style_code',
        'category_id', 'subcategory_id', 'sub_sub_category_id', 'catalog_gst_rate', 'tax_mode', 'gst',
        'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst', 'mrp', 'selling_price',
        'weight', 'allocated_qty', 'custom_attributes', 'catalog_style_name', 'variant_name', 'brand_name'
    ];
    if (reservedTypes.includes(type)) {
        showErr('That name is reserved for a built-in product field. Use the existing field instead.');
        nameInput?.focus();
        return;
    }
    if (type !== 'size' && type !== 'color' && getProductAddingOtherAttributeTypes().includes(type)) {
        showErr('That attribute already exists. Use + Add Value instead.');
        nameInput?.focus();
        return;
    }

    const values = [...new Set((valuesInput?.value || '').split(/[,;|]+/).map(v => v.trim()).filter(Boolean))];
    if (!values.length) {
        showErr(`Enter at least one initial value for ${trimmedLabel}.`);
        valuesInput?.focus();
        return;
    }

    const btn = document.getElementById('btnCreateProductAttribute');
    const prevHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Adding...';
    }

    const firstRow = document.querySelector(`#finishedCard_${fgId} .fg-variant-row`);
    const firstRowIndex = firstRow ? parseInt(firstRow.dataset.rowIndex, 10) : null;
    try {
        for (const val of values) {
            await saveProductAddingAttributeValue(type, val, fgId, firstRowIndex, trimmedLabel);
        }
        const modalEl = document.getElementById('addProductAttributeModal');
        if (modalEl && window.bootstrap?.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = prevHtml;
        }
    }
}

function handleProductAddingAttributeChange(select, fgId, rowIndex) {
    if (select.value === '__add_new_attribute_value__') {
        const previousValue = select.dataset.previousValue || '';
        select.value = previousValue;
        const value = window.prompt(`New ${select.dataset.attributeType.replace(/_/g, ' ')} value:`);
        if (value === null) return;
        saveProductAddingAttributeValue(select.dataset.attributeType, value, fgId, rowIndex);
        return;
    }
    select.dataset.previousValue = select.value;
    updateProductAddingVariantRow(fgId, rowIndex);
}

function ensureProductAddingAttributeColumn(type, preferredCardId, preferredRowIndex, preferredValue) {
    document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(card => {
        const header = card.querySelector('.fg-variant-matrix thead tr');
        if (!header) return;
        const hasHeader = [...header.querySelectorAll('th[data-attribute-type]')]
            .some(cell => cell.dataset.attributeType === type);
        if (!hasHeader) {
            const th = document.createElement('th');
            th.dataset.attributeType = type;
            th.textContent = type.replace(/_/g, ' ').toUpperCase();
            const quantityHeader = [...header.children].find(cell => cell.textContent.trim().startsWith('QTY'));
            if (quantityHeader) header.insertBefore(th, quantityHeader);
        }

        card.querySelectorAll('.fg-variant-row').forEach(row => {
            const rowTypeControl = [...row.querySelectorAll('.fg-variant-attribute')]
                .find(control => control.dataset.attributeType === type);
            if (rowTypeControl) return;
            const rowIndex = parseInt(row.dataset.rowIndex, 10);
            const cellTemplate = document.createElement('template');
            cellTemplate.innerHTML = buildProductAddingVariantAttributeCell(type, parseInt(card.id.replace('finishedCard_', ''), 10), rowIndex).trim();
            const quantityCell = row.querySelector('.fg-variant-qty')?.closest('td');
            if (quantityCell && cellTemplate.content.firstElementChild) {
                row.insertBefore(cellTemplate.content.firstElementChild, quantityCell);
            }
        });
    });

    const targetRow = document.getElementById(`fgVariantRow_${preferredCardId}_${preferredRowIndex}`);
    const targetControl = targetRow && [...targetRow.querySelectorAll('.fg-variant-attribute')]
        .find(control => control.dataset.attributeType === type);
    if (targetControl && preferredValue) {
        targetControl.value = preferredValue;
        if (targetControl.tagName === 'SELECT') targetControl.dataset.previousValue = preferredValue;
    }
}

async function saveProductAddingAttributeValue(type, rawValue, fgId, rowIndex, attributeName = '') {
    const value = String(rawValue || '').trim();
    if (!value) {
        alert('Enter an attribute value before saving.');
        return;
    }
    if (value.length > 100) {
        alert('Attribute values must be 100 characters or fewer.');
        return;
    }

    const formData = new FormData();
    formData.append('csrf_token', document.querySelector('#formPurchaseBill input[name="csrf_token"]')?.value || '');
    formData.append('concern_id', String(getProductAddingConcernId()));
    formData.append('attribute_type', type);
    formData.append('attribute_name', attributeName || type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase()));
    formData.append('attribute_value', value);
    const targetRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (targetRow) {
        const categoryId = resolveProductAddingCategoryId(targetRow.querySelector('.fg-variant-category')?.value || '');
        const subcategoryId = resolveProductAddingSubcategoryId(categoryId, targetRow.querySelector('.fg-variant-subcategory')?.value || '');
        const subSubcategoryId = resolveProductAddingSubSubcategoryId(subcategoryId, targetRow.querySelector('.fg-variant-sub-subcategory')?.value || '');
        if (categoryId) formData.append('category_id', categoryId);
        if (subcategoryId) formData.append('subcategory_id', subcategoryId);
        if (subSubcategoryId) formData.append('sub_sub_category_id', subSubcategoryId);
    }

    try {
        const response = await fetch(quickAttributeSaveUrl, {
            method: 'POST',
            body: formData,
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || !result.success || !result.attribute_value) {
            throw new Error(result.message || 'Unable to save this attribute value.');
        }

        if (!productAddingAttributes.some(attribute =>
            String(attribute.attribute_type || '').toLowerCase() === type &&
            String(attribute.attribute_value || '').trim().toLowerCase() === String(result.attribute_value).trim().toLowerCase() &&
            (parseInt(attribute.concern_id, 10) || 0) === (parseInt(result.concern_id, 10) || 0)
        )) {
            productAddingAttributes.push({
                concern_id: result.concern_id,
                category_id: result.category_id,
                subcategory_id: result.subcategory_id,
                sub_sub_category_id: result.sub_sub_category_id,
                attribute_type: result.attribute_type,
                attribute_name: result.attribute_name,
                attribute_value: result.attribute_value
            });
        }

        if (typeof refreshProductAddingAttributeSelectors === 'function') {
        refreshProductAddingAttributeSelectors();
    }
        ensureProductAddingAttributeColumn(type, fgId, rowIndex, result.attribute_value);
        document.querySelectorAll('#finishedGoodsContainer .fg-variant-row').forEach(row => {
            const rowCardId = parseInt(row.closest('.finished-card')?.id.replace('finishedCard_', ''), 10);
            const rowIndexValue = parseInt(row.dataset.rowIndex, 10);
            const control = [...row.querySelectorAll('.fg-variant-attribute')]
                .find(input => input.dataset.attributeType === type);
            if (!control) return;
            const oldValue = control.value;
            if (control.tagName === 'INPUT') {
                const cellTemplate = document.createElement('template');
                cellTemplate.innerHTML = buildProductAddingVariantAttributeCell(type, rowCardId, rowIndexValue).trim();
                const replacement = cellTemplate.content.firstElementChild;
                const newControl = replacement?.querySelector('.fg-variant-attribute');
                if (!replacement || !newControl) return;
                if (oldValue && ![...newControl.options].some(option => option.value === oldValue)) return;
                newControl.value = rowCardId === parseInt(fgId, 10) && rowIndexValue === parseInt(rowIndex, 10)
                    ? result.attribute_value
                    : oldValue;
                if (newControl.tagName === 'SELECT') newControl.dataset.previousValue = newControl.value;
                control.closest('td').replaceWith(replacement);
            } else {
                if (![...control.options].some(option => option.value === result.attribute_value)) {
                    const addNewOption = [...control.options].find(option => option.value === '__add_new_attribute_value__');
                    control.add(new Option(result.attribute_value, result.attribute_value), addNewOption ? addNewOption.index : undefined);
                }
                if (rowCardId === parseInt(fgId, 10) && rowIndexValue === parseInt(rowIndex, 10)) {
                    control.value = result.attribute_value;
                }
                control.dataset.previousValue = control.value;
            }
            updateProductAddingVariantRow(rowCardId, rowIndexValue);
        });
        syncFinishedTable();
    } catch (error) {
        alert(error.message || 'Unable to save this attribute value.');
    }
}

function ensureProductAddingHierarchyDatalists() {
    const ids = ['fgCategoryDatalist', 'fgSubcategoryDatalist', 'fgSubSubcategoryDatalist', 'fgBrandDatalist'];
    ids.forEach(id => {
        if (!document.getElementById(id)) {
            const dl = document.createElement('datalist');
            dl.id = id;
            document.body.appendChild(dl);
        }
    });
    const brandDl = document.getElementById('fgBrandDatalist');
    if (brandDl && !brandDl.dataset.seeded) {
        brandDl.dataset.seeded = '1';
        const initialBrands = <?= json_encode(array_values(array_unique(array_filter(array_map(static fn($b) => trim((string)($b['name'] ?? '')), $brands ?? []))))) ?>;
        brandDl.innerHTML = initialBrands.map(name => `<option value="${escapeHtml(name)}">`).join('');
    }
}

function resolveProductAddingCategoryId(value) {
    const v = String(value || '').trim();
    if (!v) return '';
    const rows = getProductAddingScopedRows(productAddingCategories);
    const byId = rows.find(item => String(item.id) === v);
    if (byId) return String(byId.id);
    const lower = v.toLowerCase();
    const byName = rows.find(item => String(item.name || '').trim().toLowerCase() === lower);
    return byName ? String(byName.id) : '';
}

function resolveProductAddingSubcategoryId(categoryId, value) {
    const v = String(value || '').trim();
    if (!v) return '';
    const rows = getProductAddingScopedRows(productAddingSubcategories);
    const catIdStr = String(categoryId || '').trim();
    const filtered = catIdStr ? rows.filter(item => String(item.category_id) === catIdStr) : rows;
    const byId = filtered.find(item => String(item.id) === v);
    if (byId) return String(byId.id);
    const lower = v.toLowerCase();
    const byName = filtered.find(item => String(item.name || '').trim().toLowerCase() === lower);
    return byName ? String(byName.id) : '';
}

function resolveProductAddingSubSubcategoryId(subcategoryId, value) {
    const v = String(value || '').trim();
    if (!v) return '';
    const rows = getProductAddingScopedRows(productAddingSubSubcategories);
    const subIdStr = String(subcategoryId || '').trim();
    const filtered = subIdStr ? rows.filter(item => String(item.subcategory_id) === subIdStr) : rows;
    const byId = filtered.find(item => String(item.id) === v);
    if (byId) return String(byId.id);
    const lower = v.toLowerCase();
    const byName = filtered.find(item => String(item.name || '').trim().toLowerCase() === lower);
    return byName ? String(byName.id) : '';
}

function refreshProductAddingHierarchyDatalists(categoryName = '', subcategoryName = '') {
    ensureProductAddingHierarchyDatalists();
    const catDl = document.getElementById('fgCategoryDatalist');
    const subDl = document.getElementById('fgSubcategoryDatalist');
    const subSubDl = document.getElementById('fgSubSubcategoryDatalist');
    const cats = getProductAddingScopedRows(productAddingCategories);
    if (catDl) {
        const seen = new Set();
        catDl.innerHTML = cats.filter(category => {
            const key = String(category.name || '').trim().toLowerCase();
            if (!key || seen.has(key)) return false;
            seen.add(key);
            return true;
        }).map(c => `<option value="${escapeHtml(c.name)}"></option>`).join('');
    }
    const catId = resolveProductAddingCategoryId(categoryName);
    const subs = getProductAddingScopedRows(productAddingSubcategories)
        .filter(s => !catId || String(s.category_id) === catId);
    if (subDl) {
        const seen = new Set();
        subDl.innerHTML = subs.filter(s => {
            const key = String(s.name || '').trim().toLowerCase();
            if (!key || seen.has(key)) return false;
            seen.add(key);
            return true;
        }).map(s => `<option value="${escapeHtml(s.name)}"></option>`).join('');
    }
    const subId = resolveProductAddingSubcategoryId(catId, subcategoryName);
    const subSubs = getProductAddingScopedRows(productAddingSubSubcategories)
        .filter(ss => !subId || String(ss.subcategory_id) === subId);
    if (subSubDl) {
        const seen = new Set();
        subSubDl.innerHTML = subSubs.filter(ss => {
            const key = String(ss.name || '').trim().toLowerCase();
            if (!key || seen.has(key)) return false;
            seen.add(key);
            return true;
        }).map(ss => `<option value="${escapeHtml(ss.name)}"></option>`).join('');
    }
}

function buildProductAddingVariantRow(cardId, rowIndex) {
    refreshProductAddingHierarchyDatalists();
    const dynamicAttributeCells = getProductAddingMatrixAttributeTypes()
        .map(type => buildProductAddingVariantAttributeCell(type, cardId, rowIndex))
        .join('');
    const prefix = `finished_goods[${cardId}][variants][${rowIndex}]`;
    return `
        <tr id="fgVariantRow_${cardId}_${rowIndex}" class="fg-variant-row">
            <td data-label="Category">
                <input type="hidden" name="${prefix}[bill_item_id]" class="fg-variant-bill-item-id">
                <input type="hidden" name="${prefix}[tax_mode]" class="fg-variant-tax-mode" value="Exclude GST">
                <input type="hidden" name="${prefix}[gst_type]" class="fg-variant-gst-type" value="Exempted">
                <input type="hidden" name="${prefix}[gst_rate]" class="fg-variant-gst-rate-saved">
                <input type="hidden" name="${prefix}[variant_name]" class="fg-variant-name">
                <input type="text" name="${prefix}[category_name]" class="form-control form-control-sm fg-variant-category" list="fgCategoryDatalist" required placeholder="Type category..." autocomplete="off" onfocus="refreshProductAddingHierarchyDatalists(this.value, '')" oninput="onFinishedVariantCategoryChange(${cardId}, ${rowIndex}, false)" onchange="onFinishedVariantCategoryChange(${cardId}, ${rowIndex}, true)">
            </td>
            <td data-label="Subcategory"><input type="text" name="${prefix}[subcategory_name]" class="form-control form-control-sm fg-variant-subcategory" list="fgSubcategoryDatalist" placeholder="Type subcategory..." autocomplete="off" onfocus="onFinishedVariantSubcategoryFocus(${cardId}, ${rowIndex})" oninput="onFinishedVariantSubcategoryChange(${cardId}, ${rowIndex}, false)" onchange="onFinishedVariantSubcategoryChange(${cardId}, ${rowIndex}, true)"></td>
            <td data-label="Item Name"><input type="text" name="${prefix}[sub_subcategory_name]" class="form-control form-control-sm fg-variant-sub-subcategory" list="fgSubSubcategoryDatalist" required placeholder="Type Item Name..." autocomplete="off" onfocus="onFinishedVariantSubSubcategoryFocus(${cardId}, ${rowIndex})" oninput="onFinishedVariantSubSubcategoryChange(${cardId}, ${rowIndex}, false)" onchange="onFinishedVariantSubSubcategoryChange(${cardId}, ${rowIndex}, true)"></td>
            <td data-label="Brand Name"><input type="text" name="${prefix}[brand_name]" class="form-control form-control-sm fg-variant-brand-name" list="fgBrandDatalist" maxlength="100" placeholder="Optional..." autocomplete="off"></td>
            ${dynamicAttributeCells}
            <td data-label="Weight (kg)"><input type="number" step="0.001" min="0" name="${prefix}[weight]" class="form-control form-control-sm text-center fg-variant-weight" placeholder="0.000"></td>
            <td data-label="Quantity">
                <input type="number" step="1" min="1" name="${prefix}[quantity]" class="form-control form-control-sm text-center fg-variant-qty" required oninput="syncFinishedTable()">
            </td>
            <td data-label="HSN Code">
                <input type="text" name="${prefix}[hsn]" class="form-control form-control-sm font-monospace fg-variant-hsn" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} placeholder="Optional..." autocomplete="off" oninput="onFinishedVariantHsnChange(${cardId}, ${rowIndex})" onchange="onFinishedVariantHsnChange(${cardId}, ${rowIndex})">
            </td>
            <td data-label="GST %"><div class="input-group input-group-sm">
                <input type="number" step="0.01" min="0" max="100" name="${prefix}[catalog_gst_rate]" class="form-control fg-variant-gst-rate" value="" placeholder="—" readonly aria-label="GST rate from HSN code">
                <span class="input-group-text">%</span>
            </div></td>
            <td data-label="Purchase Cost (₹)"><input type="number" step="0.01" min="0" name="${prefix}[purchase_cost]" class="form-control form-control-sm fg-variant-purchase-cost" placeholder="0.00" oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex}); syncFinishedTable()" onblur="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)" onchange="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)"><div class="invalid-feedback small"></div></td>
            <td data-label="MRP (₹)"><input type="number" step="0.01" min="0.01" name="${prefix}[mrp]" class="form-control form-control-sm fg-variant-mrp" required oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex})" onblur="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)" onchange="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)"><div class="invalid-feedback small"></div></td>
            <td data-label="Selling price (₹)"><input type="number" step="0.01" min="0.01" name="${prefix}[selling_price]" class="form-control form-control-sm fg-variant-selling" required oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex}); syncFinishedTable()" onblur="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)" onchange="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)"><div class="invalid-feedback small"></div></td>
            <td data-label="Purchase Date"><input type="date" name="${prefix}[purchase_date]" class="form-control form-control-sm fg-variant-purchase-date" title="Optional Purchase Date"></td>
            <td data-label="Expiry Date"><input type="date" name="${prefix}[expiry_date]" class="form-control form-control-sm fg-variant-expiry-date" title="Optional Expiry Date"></td>
            <td data-label="Actions" class="text-center"><button type="button" class="btn btn-outline-danger btn-sm" aria-label="Remove variant" onclick="removeFinishedVariantRow(${cardId}, ${rowIndex})"><i class="bi bi-trash3"></i></button></td>
        </tr>`;
}

let quickAddAttrTargetCardId = null;

function openQuickAddAttributeValueModal(cardId) {
    quickAddAttrTargetCardId = cardId;
    const container = document.getElementById(`fgVariantAttributeSelections_${cardId}`);
    const firstRow = document.getElementById(`fgVariantRow_${cardId}_1`);
    const categoryId = firstRow?.querySelector('.fg-variant-category')?.value || '';
    const subcategoryId = firstRow?.querySelector('.fg-variant-subcategory')?.value || '';
    const subSubcategoryId = firstRow?.querySelector('.fg-variant-sub-subcategory')?.value || '';
    const types = getProductAddingMatrixAttributeTypes();
    const rowsEl = document.getElementById('quickAddAttrRowsContainer');
    const subtitleEl = document.getElementById('quickAddAttrModalSubtitle');
    if (!rowsEl) return;

    let totalSelectedInCard = 0;
    const attrMeta = types.map(type => {
        const label = type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase());
        const control = container?.querySelector(`[data-variant-attribute-selector="${type}"]`);
        let selectedCount = 0;
        if (control) {
            selectedCount = control.matches('.fg-attribute-picker')
                ? control.querySelectorAll('[data-variant-attribute-option]:checked').length
                : control.value.split(/[,;|]+/).map(v => v.trim()).filter(Boolean).length;
        }
        if (selectedCount > 0) totalSelectedInCard++;
        const existingValues = getProductAddingAttributeValues(type, categoryId, subcategoryId, subSubcategoryId);
        return { type, label, selectedCount, existingCount: existingValues.length };
    });

    if (subtitleEl) {
        subtitleEl.textContent = `Garment #${cardId} • ${types.length} attribute${types.length === 1 ? '' : 's'} available, ${totalSelectedInCard} currently selected`;
    }

    rowsEl.innerHTML = attrMeta.map((item, idx) => {
        const isChecked = totalSelectedInCard > 0 ? item.selectedCount > 0 : idx === 0;
        return `<div class="border rounded-3 p-3 bg-white shadow-sm" data-quick-attr-row="${escapeHtml(item.type)}">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <label class="form-check d-flex align-items-center gap-2 mb-0" style="cursor:pointer;">
                    <input class="form-check-input mt-0" type="checkbox" data-quick-attr-check="${escapeHtml(item.type)}" ${isChecked ? 'checked' : ''} onchange="updateQuickAddAttributeModalSummary()">
                    <span class="fw-semibold text-dark">${escapeHtml(item.label)}</span>
                </label>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge ${item.selectedCount > 0 ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border'}">
                        ${item.selectedCount} selected
                    </span>
                    <span class="badge bg-light text-muted border">${item.existingCount} saved</span>
                </div>
            </div>
            <input type="text" class="form-control form-control-sm" data-quick-attr-input="${escapeHtml(item.type)}"
                placeholder="Enter ${escapeHtml(item.label.toLowerCase())} value(s), comma-separated (e.g. Value 1, Value 2)"
                oninput="if(this.value.trim()){ const cb=this.closest('[data-quick-attr-row]')?.querySelector('[data-quick-attr-check]'); if(cb && !cb.checked){ cb.checked=true; updateQuickAddAttributeModalSummary(); } }">
        </div>`;
    }).join('');

    updateQuickAddAttributeModalSummary();
    const modalEl = document.getElementById('quickAddAttributeValueModal');
    if (modalEl && window.bootstrap?.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function updateQuickAddAttributeModalSummary() {
    const checks = [...document.querySelectorAll('#quickAddAttrRowsContainer [data-quick-attr-check]')];
    const selectedCount = checks.filter(cb => cb.checked).length;
    const totalCount = checks.length;
    const badge = document.getElementById('quickAddAttrSummaryBadge');
    const footer = document.getElementById('quickAddAttrFooterStatus');
    if (badge) badge.textContent = `${selectedCount} / ${totalCount} attributes selected`;
    if (footer) footer.textContent = `${selectedCount} attribute${selectedCount === 1 ? '' : 's'} selected`;
}

async function submitQuickAddAttributeValues() {
    const cardId = quickAddAttrTargetCardId;
    if (!cardId) return;
    const rows = [...document.querySelectorAll('#quickAddAttrRowsContainer [data-quick-attr-row]')];
    const tasks = [];
    rows.forEach(row => {
        const type = row.dataset.quickAttrRow;
        const checked = row.querySelector('[data-quick-attr-check]')?.checked;
        const raw = row.querySelector('[data-quick-attr-input]')?.value || '';
        if (!checked || !raw.trim()) return;
        const label = type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase());
        const values = [...new Set(raw.split(/[,;|]+/).map(v => v.trim()).filter(Boolean))];
        values.forEach(val => tasks.push({ type, label, val }));
    });

    if (!tasks.length) {
        alert('Select at least one attribute and enter one or more values.');
        return;
    }

    const btn = document.getElementById('btnSaveQuickAttributeValues');
    const prevHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';
    }

    const firstRow = document.querySelector(`#finishedCard_${cardId} .fg-variant-row`);
    const firstRowIndex = firstRow ? parseInt(firstRow.dataset.rowIndex, 10) : null;
    const autoSelect = document.getElementById('quickAddAttrAutoSelect')?.checked !== false;

    try {
        for (const task of tasks) {
            await saveProductAddingAttributeValue(task.type, task.val, cardId, firstRowIndex, task.label);
        }
        if (autoSelect) {
            const selectorContainer = document.getElementById(`fgVariantAttributeSelections_${cardId}`);
            if (selectorContainer) {
                tasks.forEach(task => {
                    const control = selectorContainer.querySelector(`[data-variant-attribute-selector="${task.type}"]`);
                    if (!control) return;
                    if (control.matches('.fg-attribute-picker')) {
                        control.querySelectorAll('[data-variant-attribute-option]').forEach(opt => {
                            if (opt.value.trim().toLowerCase() === task.val.trim().toLowerCase() && !opt.checked) {
                                opt.checked = true;
                                updateProductAddingAttributeSelectionCount(opt);
                            }
                        });
                    }
                });
            }
        }
        const modalEl = document.getElementById('quickAddAttributeValueModal');
        if (modalEl && window.bootstrap?.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = prevHtml;
        }
    }
}

function buildProductAddingAttributeSelectionControls(cardId) {
    const firstRow = document.getElementById(`fgVariantRow_${cardId}_1`);
    const categoryId = resolveProductAddingCategoryId(firstRow?.querySelector('.fg-variant-category')?.value || '');
    const subcategoryId = resolveProductAddingSubcategoryId(categoryId, firstRow?.querySelector('.fg-variant-subcategory')?.value || '');
    const subSubcategoryId = resolveProductAddingSubSubcategoryId(subcategoryId, firstRow?.querySelector('.fg-variant-sub-subcategory')?.value || '');
    const types = getProductAddingMatrixAttributeTypes();
    const typeMeta = types.map(type => ({
        type,
        label: type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase()),
        values: getProductAddingAttributeValues(type, categoryId, subcategoryId, subSubcategoryId)
    }));

    return `<div class="table-responsive border rounded-3 mb-3" id="fgVariantAttributeSelections_${cardId}">
        <table class="table table-sm table-bordered mb-0 fg-attribute-matrix-table">
            <thead>
                <tr>
                    ${typeMeta.map(item => `
                        <th>
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span>${escapeHtml(item.label)}</span>
                                ${item.values.length ? `
                                    <div class="d-inline-flex align-items-center gap-2">
                                        <span class="badge bg-light text-secondary border fw-semibold" style="font-size: 0.66rem;" data-header-selection-count="${escapeHtml(item.type)}">0/${item.values.length}</span>
                                        <label class="d-inline-flex align-items-center gap-1 mb-0 text-muted fw-semibold" style="cursor: pointer; font-size: 0.66rem;" title="Select / Clear all ${escapeHtml(item.label)}">
                                            <input type="checkbox" class="form-check-input m-0" style="width: 13px; height: 13px;" data-header-select-all="${escapeHtml(item.type)}" onchange="toggleAllProductAddingAttributeColumn(this, '${escapeHtml(item.type)}')">
                                            All
                                        </label>
                                    </div>
                                ` : ''}
                            </div>
                        </th>
                    `).join('')}
                    <th class="text-center" style="width: 185px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    ${typeMeta.map(item => {
                        if (!item.values.length) {
                            return `<td>
                                <input type="text" class="form-control form-control-sm" data-variant-attribute-selector="${escapeHtml(item.type)}" placeholder="Comma-separated values">
                            </td>`;
                        }
                        return `<td>
                            <div class="fg-attribute-picker" data-variant-attribute-selector="${escapeHtml(item.type)}">
                                <div class="fg-attribute-option-list">
                                    ${item.values.map(value => `<label class="fg-attribute-option">
                                        <input type="checkbox" class="form-check-input" data-variant-attribute-option value="${escapeHtml(value)}" onchange="updateProductAddingAttributeSelectionCount(this)">
                                        <span>${escapeHtml(value)}</span>
                                    </label>`).join('')}
                                </div>
                                <span class="d-none" data-selection-count>0</span>
                            </div>
                        </td>`;
                    }).join('')}
                    <td class="align-middle text-center">
                        <div class="d-grid gap-1">
                            <button type="button" class="btn btn-sm btn-primary text-nowrap" onclick="generateProductAddingVariantRows(${cardId})">
                                <i class="bi bi-grid me-1"></i>Generate combinations
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="openQuickAddAttributeValueModal(${cardId})">
                                <i class="bi bi-plus-circle me-1"></i>Add Value
                            </button>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>`;
}

function updateProductAddingAttributeSelectionCount(input) {
    const picker = input.closest('.fg-attribute-picker');
    if (!picker) return;
    const allOptions = Array.from(picker.querySelectorAll('[data-variant-attribute-option]'));
    const selected = allOptions.filter(opt => opt.checked).length;
    const count = picker.querySelector('[data-selection-count]');
    if (count) count.textContent = String(selected);
    input.closest('.fg-attribute-option')?.classList.toggle('is-selected', input.checked);

    const type = picker.dataset.variantAttributeSelector;
    const container = picker.closest('[id^="fgVariantAttributeSelections_"]');
    if (container && type) {
        const headerBadge = container.querySelector(`[data-header-selection-count="${type}"]`);
        if (headerBadge) headerBadge.textContent = `${selected}/${allOptions.length}`;
        const headerAllCb = container.querySelector(`[data-header-select-all="${type}"]`);
        if (headerAllCb) {
            headerAllCb.checked = allOptions.length > 0 && selected === allOptions.length;
            headerAllCb.indeterminate = selected > 0 && selected < allOptions.length;
        }
    }
}

function toggleAllProductAddingAttributeColumn(checkbox, type) {
    const container = checkbox.closest('[id^="fgVariantAttributeSelections_"]');
    const picker = container?.querySelector(`.fg-attribute-picker[data-variant-attribute-selector="${type}"]`);
    if (!picker) return;
    const options = Array.from(picker.querySelectorAll('[data-variant-attribute-option]'));
    options.forEach(opt => {
        opt.checked = checkbox.checked;
        opt.closest('.fg-attribute-option')?.classList.toggle('is-selected', opt.checked);
    });
    if (options.length) {
        updateProductAddingAttributeSelectionCount(options[0]);
    }
}

function refreshProductAddingAttributeSelectors() {
    document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(card => {
        const container = card.querySelector('[id^="fgVariantAttributeSelections_"]');
        if (!container) return;
        const selectedValues = new Map();
        container.querySelectorAll('[data-variant-attribute-selector]').forEach(control => {
            const type = control.dataset.variantAttributeSelector;
            const values = control.matches('.fg-attribute-picker')
                ? [...control.querySelectorAll('[data-variant-attribute-option]:checked')].map(option => option.value)
                : control.value.split(/[,;|]+/).map(value => value.trim()).filter(Boolean);
            selectedValues.set(type, values);
        });
        const replacementTemplate = document.createElement('template');
        replacementTemplate.innerHTML = buildProductAddingAttributeSelectionControls(
            parseInt(card.id.replace('finishedCard_', ''), 10)
        ).trim();
        const replacement = replacementTemplate.content.firstElementChild;
        if (!replacement) return;
        container.replaceWith(replacement);
        replacement.querySelectorAll('[data-variant-attribute-selector]').forEach(control => {
            const values = selectedValues.get(control.dataset.variantAttributeSelector) || [];
            if (control.matches('.fg-attribute-picker')) {
                control.querySelectorAll('[data-variant-attribute-option]').forEach(option => {
                    option.checked = values.includes(option.value);
                    option.closest('.fg-attribute-option')?.classList.toggle('is-selected', option.checked);
                });
                const count = control.querySelector('[data-selection-count]');
                if (count) count.textContent = String(values.length);
            } else {
                control.value = values.join(', ');
            }
        });
    });
}

function buildProductAddingFields(id) {
    if (!isProductAddingForm) return '';
    return `
        <div class="card border shadow-none rounded-3">
            <div class="card-body pb-2">
                ${buildProductAddingAttributeSelectionControls(id)}
            </div>
            <div class="fg-quick-fill-panel px-3 py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-bold small text-dark"><i class="bi bi-lightning-charge-fill text-primary me-1"></i>Quick Fill (All Columns)</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary" onclick="applyProductAddingQuickFill(${id})">
                        <i class="bi bi-check2-all me-1"></i>Apply to All Rows
                    </button>
                </div>
                <div class="fg-quick-fill-grid mt-2">
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickCategory_${id}">Category</label>
                        <input id="fgQuickCategory_${id}" type="text" class="form-control form-control-sm" data-quick-fill-hierarchy="category" list="fgCategoryDatalist" placeholder="Type category..." autocomplete="off" onfocus="refreshProductAddingHierarchyDatalists(this.value, '')" oninput="updateProductAddingQuickFillHierarchy(${id}, 'category')" onchange="validateProductAddingHierarchyField(this, 'category', '', '', true)">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickSubcategory_${id}">Subcategory</label>
                        <input id="fgQuickSubcategory_${id}" type="text" class="form-control form-control-sm" data-quick-fill-hierarchy="subcategory" list="fgSubcategoryDatalist" placeholder="Type subcategory..." autocomplete="off" onfocus="updateProductAddingQuickFillHierarchy(${id}, 'category')" oninput="updateProductAddingQuickFillHierarchy(${id}, 'subcategory')" onchange="validateProductAddingHierarchyField(this, 'subcategory', document.getElementById('fgQuickCategory_${id}')?.value || '', '', true)">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickSubSubcategory_${id}">Item Name *</label>
                        <input id="fgQuickSubSubcategory_${id}" type="text" class="form-control form-control-sm" data-quick-fill-hierarchy="sub-subcategory" list="fgSubSubcategoryDatalist" placeholder="Type Item Name..." autocomplete="off" onfocus="updateProductAddingQuickFillHierarchy(${id}, 'subcategory')" oninput="validateProductAddingHierarchyField(this, 'sub-subcategory', document.getElementById('fgQuickCategory_${id}')?.value || '', document.getElementById('fgQuickSubcategory_${id}')?.value || '', false)" onchange="validateProductAddingHierarchyField(this, 'sub-subcategory', document.getElementById('fgQuickCategory_${id}')?.value || '', document.getElementById('fgQuickSubcategory_${id}')?.value || '', true)">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickBrand_${id}">Brand Name</label>
                        <input id="fgQuickBrand_${id}" type="text" class="form-control form-control-sm" data-quick-fill-field="brand_name" list="fgBrandDatalist" maxlength="100" placeholder="Brand (Optional)..." autocomplete="off">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickQty_${id}">Qty</label>
                        <input id="fgQuickQty_${id}" type="number" min="1" step="1" class="form-control form-control-sm" data-quick-fill-field="quantity" placeholder="Qty...">
                        <div class="form-check mt-1 d-none">
                            <input class="form-check-input" type="checkbox" id="fgQuickBalance_${id}" data-quick-fill-auto-balance>
                            <label class="form-check-label small" for="fgQuickBalance_${id}">Auto-Balance total</label>
                        </div>
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickWeight_${id}">Weight (kg)</label>
                        <input id="fgQuickWeight_${id}" type="number" min="0" step="0.001" class="form-control form-control-sm" data-quick-fill-field="weight" placeholder="Weight...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickHsn_${id}">HSN Code</label>
                        <input id="fgQuickHsn_${id}" type="text" class="form-control form-control-sm font-monospace" data-quick-fill-field="hsn" data-hsn-autocomplete data-hsn-type="HSN" data-hsn-gst-target="#fgQuickGst_${id}" ${getHsnInputAttributes()} autocomplete="off" placeholder="HSN (Optional)...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickGst_${id}">GST %</label>
                        <input id="fgQuickGst_${id}" type="number" min="0" max="100" step="0.01" class="form-control form-control-sm" data-quick-fill-gst-preview readonly aria-label="GST rate from selected HSN" placeholder="Auto">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickPurchaseCost_${id}">Purchase Cost (₹)</label>
                        <input id="fgQuickPurchaseCost_${id}" type="number" min="0" step="0.01" class="form-control form-control-sm" data-quick-fill-field="purchase_cost" placeholder="Cost...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickMrp_${id}">MRP (₹)</label>
                        <input id="fgQuickMrp_${id}" type="number" min="0.01" step="0.01" class="form-control form-control-sm" data-quick-fill-field="mrp" placeholder="MRP...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickSelling_${id}">Selling (₹)</label>
                        <input id="fgQuickSelling_${id}" type="number" min="0.01" step="0.01" class="form-control form-control-sm" data-quick-fill-field="selling" placeholder="Selling...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickPurchaseDate_${id}">Purchase Date</label>
                        <input id="fgQuickPurchaseDate_${id}" type="date" class="form-control form-control-sm" data-quick-fill-field="purchase_date">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickExpiryDate_${id}">Expiry Date</label>
                        <input id="fgQuickExpiryDate_${id}" type="date" class="form-control form-control-sm" data-quick-fill-field="expiry_date">
                    </div>
                </div>
                <div class="alert alert-danger py-2 px-3 small mt-2 mb-0 d-none fg-quick-fill-error" id="fgQuickFillError_${id}" role="alert"></div>
            </div>
            <div class="d-flex justify-content-end align-items-center px-3 py-2 bg-white border-top">
                <button type="button" class="btn btn-primary btn-sm px-3 ${isEditMode ? 'd-none' : ''}" onclick="addFinishedVariantRow(${id})"><i class="bi bi-plus-circle me-1"></i>Add Row</button>
            </div>
            <div class="fg-variant-matrix-scroll">
                <table class="table table-sm table-bordered table-hover align-middle mb-0 fg-variant-matrix">
                    <thead class="table-light">
                        <tr>
                            <th>CATEGORY *</th>
                            <th>SUBCATEGORY</th>
                            <th>ITEM NAME *</th>
                            <th>BRAND NAME</th>
                            ${getProductAddingMatrixAttributeTypes().map(type => `<th data-attribute-type="${escapeHtml(type)}">${escapeHtml(type.toUpperCase())}</th>`).join('')}
                            <th>WEIGHT (kg)</th>
                            <th>QTY *</th>
                            <th>HSN CODE</th>
                            <th>GST %</th>
                            <th>PURCHASE COST (₹)</th>
                            <th>MRP (₹) *</th>
                            <th>SELLING PRICE (₹) *</th>
                            <th>PURCHASE DATE</th>
                            <th>EXPIRY DATE</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody id="fgVariantTableBody_${id}"></tbody>
                </table>
            </div>
            <div class="card-footer bg-light py-2 px-3 d-flex justify-content-between small">
                <span class="text-muted">Selected category hierarchy is shared by all variants in this style.</span>
                <strong class="text-primary" id="fgVariantTotals_${id}">0 variants · 0 pcs</strong>
            </div>
        </div>`;
}

function initializeProductAddingFinishedRow(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card || !isProductAddingForm) return;
    const newFields = card.querySelector('.fg-new-catalog-fields');
    const productInput = card.querySelector('.fg-input-product');
    if (newFields) {
        newFields.hidden = false;
        newFields.querySelectorAll('input, select').forEach(input => { input.disabled = false; });
    }
    ['.fg-input-qty', '.fg-input-cost', '.fg-input-mrp', '.fg-input-selling', '.fg-input-hsn'].forEach(selector => {
        const input = card.querySelector(selector);
        if (!input) return;
        input.disabled = true;
        input.required = false;
        const fieldContainer = input.closest('.col-md-3, .col-md-4, .col-md-6');
        if (fieldContainer) fieldContainer.hidden = true;
    });
    if (productInput) productInput.readOnly = false;
    if (newFields && !newFields.querySelector('.fg-variant-row')) {
        addFinishedVariantRow(fgId);
    }
    syncFinishedTable();
}

function refreshProductAddingConcernOptions() {
    if (!isProductAddingForm) return;
    document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(card => {
        const fgId = parseInt(card.id.replace('finishedCard_', ''), 10);
        const quickCategory = document.getElementById(`fgQuickCategory_${fgId}`);
        const quickSubcategory = document.getElementById(`fgQuickSubcategory_${fgId}`);
        if (quickCategory) {
            refreshProductAddingHierarchyDatalists(quickCategory.value || '', quickSubcategory?.value || '');
        }
    });
}

document.getElementById('billConcernId')?.addEventListener('change', refreshProductAddingConcernOptions);

function addFinishedVariantRow(fgId, presetAttributes = {}) {
    const card = document.getElementById('finishedCard_' + fgId);
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    if (!card || !tbody) return;
    const rowIndex = parseInt(card.dataset.nextVariantRow || '0', 10);
    card.dataset.nextVariantRow = String(rowIndex + 1);
    tbody.insertAdjacentHTML('beforeend', buildProductAddingVariantRow(fgId, rowIndex));
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    row.dataset.rowIndex = String(rowIndex);
    Object.entries(presetAttributes).forEach(([type, value]) => {
        const control = [...row.querySelectorAll('.fg-variant-attribute')]
            .find(input => input.dataset.attributeType === type);
        if (control) {
            control.value = value;
            if (control.tagName === 'SELECT') control.dataset.previousValue = value;
        }
    });
    updateProductAddingVariantRow(fgId, rowIndex);
    syncFinishedTable();
    return rowIndex;
}

function showInlineProductAddingMessage(fgId, message) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    let box = card.querySelector('.fg-variant-inline-message');
    if (!box) {
        box = document.createElement('div');
        box.className = 'alert alert-danger d-none py-2 px-3 mb-2 small fg-variant-inline-message';
        box.setAttribute('role', 'alert');
        box.setAttribute('aria-live', 'polite');
        card.querySelector('.card-body')?.prepend(box);
    }
    box.textContent = message;
    box.classList.remove('d-none');
}

function clearInlineProductAddingMessage(fgId) {
    document.getElementById('finishedCard_' + fgId)?.querySelector('.fg-variant-inline-message')?.classList.add('d-none');
}

function generateProductAddingVariantRows(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    const selectorContainer = document.getElementById(`fgVariantAttributeSelections_${fgId}`);
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    if (!card || !selectorContainer || !tbody) return;

    const dimensions = [...selectorContainer.querySelectorAll('[data-variant-attribute-selector]')]
        .map(control => {
            const type = control.dataset.variantAttributeSelector;
            const values = control.matches('.fg-attribute-picker')
                ? [...control.querySelectorAll('[data-variant-attribute-option]:checked')].map(option => option.value.trim()).filter(Boolean)
                : control.value.split(/[,;|]+/).map(value => value.trim()).filter(Boolean);
            return { type, values: [...new Set(values)] };
        })
        .filter(dimension => dimension.values.length);
    if (!dimensions.length) {
        showInlineProductAddingMessage(fgId, 'Select at least one attribute value from the selected catalog hierarchy.');
        return;
    }

    let combinations = [{}];
    for (const dimension of dimensions) {
        if (combinations.length * dimension.values.length > 100) {
            showInlineProductAddingMessage(fgId, 'This selection creates more than 100 variants. Reduce the selected values and try again.');
            return;
        }
        combinations = combinations.flatMap(combination =>
            dimension.values.map(value => ({ ...combination, [dimension.type]: value }))
        );
    }
    const rows = [...tbody.querySelectorAll('.fg-variant-row')];
    const starterRows = rows.filter(row => {
        const nameInput = row.querySelector('.fg-variant-name');
        const weight = parseFloat(row.querySelector('.fg-variant-weight')?.value) || 0;
        const hasAttributeValue = [...row.querySelectorAll('.fg-variant-attribute')]
            .some(control => control.value.trim() !== '');
        const hasVariantData = Boolean(
            row.querySelector('.fg-variant-category')?.value
            || row.querySelector('.fg-variant-subcategory')?.value
            || row.querySelector('.fg-variant-sub-subcategory')?.value
            || row.querySelector('.fg-variant-qty')?.value
            || row.querySelector('.fg-variant-hsn')?.value
            || row.querySelector('.fg-variant-cost')?.value
            || row.querySelector('.fg-variant-mrp')?.value
            || row.querySelector('.fg-variant-selling')?.value
            || weight > 0
            || hasAttributeValue
        );
        return nameInput?.dataset.userEdited !== '1' && !hasVariantData;
    });
    const starterRowSet = new Set(starterRows);
    const activeRows = rows.filter(row => !starterRowSet.has(row));
    if (activeRows.length + combinations.length > 100) {
        alert('A style can contain up to 100 variant rows.');
        return;
    }

    starterRows.forEach(row => row.remove());
    combinations.forEach(attributes => {
        addFinishedVariantRow(fgId, attributes);
        const createdRow = tbody.lastElementChild;
        if (createdRow) {
            createdRow.dataset.quickFillTarget = 'new';
        }
    });
}

function showProductAddingCatalogRequiredPopup(tierLabel, typedValue) {
    const msgEl = document.getElementById('fgCatalogHierarchyRequiredMessage');
    const modalEl = document.getElementById('fgCatalogHierarchyRequiredModal');
    const text = `${tierLabel} "${typedValue}" does not exist in Catalog Management. Move to Catalog Management and create it first before using it in Product Adding.`;
    if (msgEl) msgEl.textContent = text;
    if (modalEl && window.bootstrap?.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    } else {
        alert(text);
    }
}

function validateProductAddingHierarchyField(inputEl, tier, parentCatVal = '', parentSubVal = '', showPopup = false) {
    if (!inputEl) return { valid: true, id: '' };
    const raw = String(inputEl.value || '').trim();
    if (raw === '') {
        inputEl.setCustomValidity('');
        inputEl.classList.remove('is-invalid');
        return { valid: true, id: '' };
    }
    let matchedId = '';
    let matchedRow = null;
    if (tier === 'category') {
        matchedId = resolveProductAddingCategoryId(raw);
        if (matchedId) {
            matchedRow = getProductAddingScopedRows(productAddingCategories).find(c => String(c.id) === matchedId) || null;
        }
    } else if (tier === 'subcategory') {
        const catId = resolveProductAddingCategoryId(parentCatVal);
        if (catId || !String(parentCatVal || '').trim()) {
            matchedId = resolveProductAddingSubcategoryId(catId, raw);
            if (matchedId) {
                matchedRow = getProductAddingScopedRows(productAddingSubcategories).find(s => String(s.id) === matchedId) || null;
            }
        }
    } else {
        const catId = resolveProductAddingCategoryId(parentCatVal);
        const subId = resolveProductAddingSubcategoryId(catId, parentSubVal);
        if (subId || (!String(parentCatVal || '').trim() && !String(parentSubVal || '').trim())) {
            matchedId = resolveProductAddingSubSubcategoryId(subId, raw);
            if (matchedId) {
                matchedRow = getProductAddingScopedRows(productAddingSubSubcategories).find(ss => String(ss.id) === matchedId) || null;
            }
        }
    }
    if (matchedId && matchedRow) {
        inputEl.value = matchedRow.name || raw;
        inputEl.setCustomValidity('');
        inputEl.classList.remove('is-invalid');
        return { valid: true, id: matchedId };
    }
    const tierLabel = tier === 'category' ? 'Category' : (tier === 'subcategory' ? 'Subcategory' : 'Item Name');
    inputEl.setCustomValidity(`${tierLabel} "${raw}" must be created in Catalog Management first.`);
    inputEl.classList.add('is-invalid');
    if (showPopup) {
        showProductAddingCatalogRequiredPopup(tierLabel, raw);
    }
    return { valid: false, id: '' };
}

function validateAllProductAddingHierarchyRows(showPopup = true) {
    const rows = [...document.querySelectorAll('#finishedGoodsContainer .fg-variant-row')]
        .filter(row => row.dataset.isStocked !== '1');
    for (const row of rows) {
        const catInput = row.querySelector('.fg-variant-category');
        const subInput = row.querySelector('.fg-variant-subcategory');
        const subSubInput = row.querySelector('.fg-variant-sub-subcategory');
        const catCheck = validateProductAddingHierarchyField(catInput, 'category', '', '', showPopup);
        if (!catCheck.valid) {
            catInput?.focus();
            return false;
        }
        const subCheck = validateProductAddingHierarchyField(subInput, 'subcategory', catInput?.value || '', '', showPopup);
        if (!subCheck.valid) {
            subInput?.focus();
            return false;
        }
        if (!subSubInput || !subSubInput.value.trim()) {
            subSubInput?.setCustomValidity('Item Name is required.');
            subSubInput?.classList.add('is-invalid');
            subSubInput?.reportValidity();
            subSubInput?.focus();
            return false;
        }
        const subSubCheck = validateProductAddingHierarchyField(subSubInput, 'sub-subcategory', catInput?.value || '', subInput?.value || '', showPopup);
        if (!subSubCheck.valid) {
            subSubInput?.focus();
            return false;
        }
    }
    return true;
}

function updateProductAddingQuickFillHierarchy(fgId, changedTier) {
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    if (!panel) return;
    const category = panel.querySelector('[data-quick-fill-hierarchy="category"]');
    const subcategory = panel.querySelector('[data-quick-fill-hierarchy="subcategory"]');
    if (!category || !subcategory) return;
    refreshProductAddingHierarchyDatalists(category.value || '', subcategory.value || '');

    const item = panel.querySelector('[data-quick-fill-hierarchy="sub-subcategory"]');
    applyHierarchyHsn(document.getElementById(`fgQuickHsn_${fgId}`), category.value, subcategory.value, item?.value);
}

function applyHierarchyHsn(input, categoryName, subcategoryName, itemName) {
    if (!input) return;
    const categoryId = resolveProductAddingCategoryId(categoryName);
    const subId = categoryId && resolveProductAddingSubcategoryId(categoryId, subcategoryName);
    const itemId = subId && resolveProductAddingSubSubcategoryId(subId, itemName);
    const category = productAddingCategories.find(row => String(row.id) === categoryId);
    const sub = productAddingSubcategories.find(row => String(row.id) === subId);
    const item = productAddingSubSubcategories.find(row => String(row.id) === itemId);
    const source = [item, sub, category].find(row => String(row?.default_hsn ?? '').trim());
    const code = String(source?.default_hsn ?? '').trim();
    if (!code && !input.dataset.hierarchyHsn) return;
    setHsnInputValue(input, (code && findHsnMasterRow(code)) || {
        hsn_code: code,
        gst_rate: source && source === category ? category.default_gst_rate : ''
    });
    input.dataset.hierarchyHsn = code;
}

function applyVariantHierarchyHsn(row, fgId, rowIndex) {
    applyHierarchyHsn(row.querySelector('.fg-variant-hsn'),
        row.querySelector('.fg-variant-category')?.value,
        row.querySelector('.fg-variant-subcategory')?.value,
        row.querySelector('.fg-variant-sub-subcategory')?.value);
    onFinishedVariantHsnChange(fgId, rowIndex);
}

function setQuickFillInlineError(fgId, message, fieldSelectors = []) {
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    const errorEl = document.getElementById(`fgQuickFillError_${fgId}`);
    if (panel) {
        panel.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    }
    if (!errorEl) return;

    if (!message) {
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
        return;
    }

    errorEl.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i>${escapeHtml(message)}`;
    errorEl.classList.remove('d-none');
    if (panel && fieldSelectors.length > 0) {
        let firstEl = null;
        fieldSelectors.forEach(sel => {
            const el = panel.querySelector(sel);
            if (el) {
                el.classList.add('is-invalid');
                if (!firstEl) firstEl = el;
            }
        });
        if (firstEl) {
            firstEl.focus();
        }
    }
}

function applyProductAddingQuickFill(fgId) {
    setQuickFillInlineError(fgId, '');
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    const allRows = [...(tbody?.querySelectorAll('.fg-variant-row') || [])].filter(row => row.dataset.isStocked !== '1');
    const newlyCreatedRows = allRows.filter(row => row.dataset.quickFillTarget === 'new');
    const rows = newlyCreatedRows.length > 0 ? newlyCreatedRows : allRows;
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    if (!rows.length || !panel) {
        setQuickFillInlineError(fgId, 'No unstocked variant rows available to apply Quick Fill.');
        return;
    }
    if (!panel.dataset.inlineClearBound) {
        panel.dataset.inlineClearBound = '1';
        panel.addEventListener('input', () => setQuickFillInlineError(fgId, ''));
    }
    const field = name => panel.querySelector(`[data-quick-fill-field="${name}"]`)?.value.trim() || '';
    const quickProductName = field('product_name');
    const brandNameValue = field('brand_name');
    const quantityValue = field('quantity');
    const weightValue = field('weight');
    const hsnValue = field('hsn');
    const purchaseCostValue = field('purchase_cost');
    const mrpValue = field('mrp');
    const sellingValue = field('selling');
    const purchaseDateValue = field('purchase_date');
    const expiryDateValue = field('expiry_date');
    let quantities = [];
    if (quantityValue) {
        const quantity = parseInt(quantityValue, 10);
        const autoBalance = panel.querySelector('[data-quick-fill-auto-balance]')?.checked;
        if (!Number.isInteger(quantity) || quantity < 1) {
            setQuickFillInlineError(fgId, 'Enter a whole-number quantity greater than zero.', ['[data-quick-fill-field="quantity"]']);
            return;
        }
        if (autoBalance) {
            if (quantity < rows.length) {
                setQuickFillInlineError(fgId, `Auto-Balance needs a total quantity of at least ${rows.length} for these variant rows.`, ['[data-quick-fill-field="quantity"]']);
                return;
            }
            const baseQuantity = Math.floor(quantity / rows.length);
            const remainder = quantity % rows.length;
            quantities = rows.map((row, index) => baseQuantity + (index < remainder ? 1 : 0));
        } else {
            quantities = rows.map(() => quantity);
        }
    }

    if (weightValue !== '' && (!Number.isFinite(Number(weightValue)) || Number(weightValue) < 0)) {
        setQuickFillInlineError(fgId, 'Enter a valid non-negative weight.', ['[data-quick-fill-field="weight"]']);
        return;
    }
    if (purchaseCostValue !== '' && (!Number.isFinite(Number(purchaseCostValue)) || Number(purchaseCostValue) < 0)) {
        setQuickFillInlineError(fgId, 'Enter a valid non-negative purchase cost.', ['[data-quick-fill-field="purchase_cost"]']);
        return;
    }
    const hasPricingInput = sellingValue !== '' || mrpValue !== '' || purchaseCostValue !== '';
    if (hasPricingInput) {
        const invalidPricing = rows.some(row => {
            const purchaseCost = Number(purchaseCostValue !== '' ? purchaseCostValue : (row.querySelector('.fg-variant-purchase-cost')?.value || 0));
            const selling = Number(sellingValue || row.querySelector('.fg-variant-selling')?.value || 0);
            const mrp = Number(mrpValue || row.querySelector('.fg-variant-mrp')?.value || 0);
            return !Number.isFinite(purchaseCost) || !Number.isFinite(selling) || !Number.isFinite(mrp)
                || purchaseCost < 0 || selling <= 0 || mrp <= selling
                || (purchaseCost > 0 && (purchaseCost >= selling || purchaseCost >= mrp));
        });
        if (invalidPricing) {
            setQuickFillInlineError(fgId, 'Every variant must satisfy Purchase Cost < Selling Price < MRP.', [
                '[data-quick-fill-field="purchase_cost"]',
                '[data-quick-fill-field="selling"]',
                '[data-quick-fill-field="mrp"]'
            ]);
            return;
        }
    }

    const quickCatEl = panel.querySelector('[data-quick-fill-hierarchy="category"]');
    const quickSubEl = panel.querySelector('[data-quick-fill-hierarchy="subcategory"]');
    const quickSubSubEl = panel.querySelector('[data-quick-fill-hierarchy="sub-subcategory"]');
    const categoryVal = quickCatEl?.value.trim() || '';
    const subcategoryVal = quickSubEl?.value.trim() || '';
    const subSubcategoryVal = quickSubSubEl?.value.trim() || '';
    if (subSubcategoryVal && !subcategoryVal) {
        setQuickFillInlineError(fgId, 'Enter a subcategory before entering an Item Name.', ['[data-quick-fill-hierarchy="subcategory"]']);
        return;
    }
    if (!validateProductAddingHierarchyField(quickCatEl, 'category', '', '', true).valid) return;
    if (!validateProductAddingHierarchyField(quickSubEl, 'subcategory', categoryVal, '', true).valid) return;
    if (!validateProductAddingHierarchyField(quickSubSubEl, 'sub-subcategory', categoryVal, subcategoryVal, true).valid) return;

    rows.forEach((row, index) => {
        if (quickProductName !== '') {
            const nameInput = row.querySelector('.fg-variant-name');
            if (nameInput) {
                nameInput.value = quickProductName.slice(0, 150);
                nameInput.dataset.userEdited = '1';
            }
        }
        if (categoryVal !== '') {
            const catInput = row.querySelector('.fg-variant-category');
            if (catInput) {
                catInput.value = categoryVal;
                onFinishedVariantCategoryChange(fgId, parseInt(row.dataset.rowIndex, 10), false);
            }
        }
        if (subcategoryVal !== '' || categoryVal !== '') {
            const subInput = row.querySelector('.fg-variant-subcategory');
            if (subInput) {
                subInput.value = subcategoryVal;
                onFinishedVariantSubcategoryChange(fgId, parseInt(row.dataset.rowIndex, 10), false);
            }
        }
        if (subSubcategoryVal !== '' || subcategoryVal !== '' || categoryVal !== '') {
            const subSubInput = row.querySelector('.fg-variant-sub-subcategory');
            if (subSubInput) {
                subSubInput.value = subSubcategoryVal;
                onFinishedVariantSubSubcategoryChange(fgId, parseInt(row.dataset.rowIndex, 10), false);
            }
            const nameHidden = row.querySelector('.fg-variant-name');
            if (nameHidden && subSubcategoryVal !== '') {
                nameHidden.value = subSubcategoryVal.slice(0, 150);
            }
        }
        if (brandNameValue !== '') {
            const brandInput = row.querySelector('.fg-variant-brand-name');
            if (brandInput) brandInput.value = brandNameValue.slice(0, 100);
        }
        if (quantities.length) {
            row.querySelector('.fg-variant-qty').value = String(quantities[index]);
        }
        if (weightValue !== '') row.querySelector('.fg-variant-weight').value = weightValue;
        if (hsnValue !== '') {
            const hsn = row.querySelector('.fg-variant-hsn');
            hsn.value = hsnValue;
            resolveHsnInputMetadata(hsn);
            onFinishedVariantHsnChange(fgId, parseInt(row.dataset.rowIndex, 10));
        }
        if (purchaseCostValue !== '') {
            const pcInput = row.querySelector('.fg-variant-purchase-cost');
            if (pcInput) pcInput.value = purchaseCostValue;
        }
        if (mrpValue !== '') row.querySelector('.fg-variant-mrp').value = mrpValue;
        if (sellingValue !== '') row.querySelector('.fg-variant-selling').value = sellingValue;
        if (purchaseDateValue !== '') {
            const purchaseDateInput = row.querySelector('.fg-variant-purchase-date');
            if (purchaseDateInput) purchaseDateInput.value = purchaseDateValue;
        }
        if (expiryDateValue !== '') {
            const expiryDateInput = row.querySelector('.fg-variant-expiry-date');
            if (expiryDateInput) expiryDateInput.value = expiryDateValue;
        }
        delete row.dataset.quickFillTarget;
        updateProductAddingVariantRow(fgId, parseInt(row.dataset.rowIndex, 10));
    });
    syncFinishedTable();
}

function removeFinishedVariantRow(fgId, rowIndex) {
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    if (!tbody) return;
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (row?.dataset.isStocked === '1') {
        return;
    }
    if (tbody.querySelectorAll('.fg-variant-row').length <= 1) {
        alert('A new finished-goods style needs at least one variant row.');
        return;
    }
    row?.remove();
    syncFinishedTable();
}

function updateProductAddingVariantRow(fgId, rowIndex, showFeedback = false) {
    const card = document.getElementById('finishedCard_' + fgId);
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!card || !row) return;
    const variantName = row.querySelector('.fg-variant-name');
    const productName = card.querySelector('.fg-input-product')?.value.trim() || '';
    if (variantName && !variantName.dataset.userEdited) {
        variantName.value = productName.slice(0, 150);
    }
    const purchaseCostInput = row.querySelector('.fg-variant-purchase-cost');
    const sellingInput = row.querySelector('.fg-variant-selling');
    const mrpInput = row.querySelector('.fg-variant-mrp');
    const purchaseCost = parseFloat(purchaseCostInput?.value) || 0;
    const selling = parseFloat(sellingInput?.value) || 0;
    const mrp = parseFloat(mrpInput?.value) || 0;

    const costMsg = purchaseCost < 0
        ? 'Purchase cost cannot be negative.'
        : (purchaseCost > 0 && ((selling > 0 && purchaseCost >= selling) || (mrp > 0 && purchaseCost >= mrp))
            ? 'Purchase Cost must be < Selling Price and < MRP.'
            : '');
    const sellingMsg = (mrp > 0 && selling > 0 && selling >= mrp)
        ? 'Selling Price must be < MRP.'
        : (purchaseCost > 0 && selling > 0 && purchaseCost >= selling
            ? 'Selling Price must be > Purchase Cost.'
            : '');
    const mrpMsg = (selling > 0 && mrp > 0 && mrp <= selling)
        ? 'MRP must be > Selling Price.'
        : (purchaseCost > 0 && mrp > 0 && mrp <= purchaseCost
            ? 'MRP must be > Purchase Cost.'
            : '');

    purchaseCostInput?.setCustomValidity(costMsg);
    sellingInput?.setCustomValidity(sellingMsg);
    mrpInput?.setCustomValidity(mrpMsg);

    const syncInvalidUi = (inputEl, msg) => {
        if (!inputEl) return;
        const fb = inputEl.parentElement?.querySelector('.invalid-feedback');
        if (msg !== '' && (showFeedback || inputEl.classList.contains('is-invalid'))) {
            inputEl.classList.add('is-invalid');
            if (fb) fb.textContent = msg;
        } else if (msg === '') {
            inputEl.classList.remove('is-invalid');
            if (fb) fb.textContent = '';
        }
    };
    syncInvalidUi(purchaseCostInput, costMsg);
    syncInvalidUi(sellingInput, sellingMsg);
    syncInvalidUi(mrpInput, mrpMsg);
    const profit = row.querySelector('.fg-variant-profit');
    if (profit) {
        const value = selling;
        profit.textContent = `₹${value.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        profit.classList.toggle('text-success', value > 0);
        profit.classList.toggle('text-danger', value < 0);
    }
    const hierarchyKey = row.querySelector('.fg-variant-hierarchy-key');
    if (hierarchyKey) {
        const readLabel = sel => {
            if (!sel || !sel.value) return '';
            if (sel.tagName === 'SELECT') return (sel.selectedOptions?.[0]?.text || '').trim();
            return sel.value.trim();
        };
        const catName = readLabel(row.querySelector('.fg-variant-category'));
        const subName = readLabel(row.querySelector('.fg-variant-subcategory'));
        const subSubName = readLabel(row.querySelector('.fg-variant-sub-subcategory'));
        const initials = [catName, subName, subSubName]
            .filter(Boolean)
            .map(name => String(name).replace(/[^a-z0-9]/gi, '').slice(0, 2).toUpperCase())
            .join('-');
        hierarchyKey.textContent = initials || '—';
        hierarchyKey.title = [catName, subName, subSubName].filter(Boolean).join(' > ');
    }
}

function fillFinishedVariantSubcategories(row, categoryId, selectedSubcategoryId = '') {
    // Typable inputs use dynamic datalist suggestions filtered by parent category
}

function fillFinishedVariantSubSubcategories(row, subcategoryId, selectedSubSubcategoryId = '') {
    // Typable inputs use dynamic datalist suggestions filtered by parent subcategory
}

function onFinishedVariantCategoryChange(fgId, rowIndex, showPopup = false) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    const catInput = sourceRow.querySelector('.fg-variant-category');
    const subInput = sourceRow.querySelector('.fg-variant-subcategory');
    const catVal = catInput?.value || '';
    const subVal = subInput?.value || '';
    refreshProductAddingHierarchyDatalists(catVal, subVal);
    validateProductAddingHierarchyField(catInput, 'category', '', '', showPopup);
    applyVariantHierarchyHsn(sourceRow, fgId, rowIndex);
    updateProductAddingVariantRow(fgId, rowIndex);
}

function onFinishedVariantSubcategoryFocus(fgId, rowIndex) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    refreshProductAddingHierarchyDatalists(
        sourceRow.querySelector('.fg-variant-category')?.value || '',
        sourceRow.querySelector('.fg-variant-subcategory')?.value || ''
    );
}

function onFinishedVariantSubSubcategoryFocus(fgId, rowIndex) {
    onFinishedVariantSubcategoryFocus(fgId, rowIndex);
}

function onFinishedVariantSubcategoryChange(fgId, rowIndex, showPopup = false) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    const catVal = sourceRow.querySelector('.fg-variant-category')?.value || '';
    const subInput = sourceRow.querySelector('.fg-variant-subcategory');
    const subVal = subInput?.value || '';
    refreshProductAddingHierarchyDatalists(catVal, subVal);
    validateProductAddingHierarchyField(subInput, 'subcategory', catVal, '', showPopup);
    applyVariantHierarchyHsn(sourceRow, fgId, rowIndex);
    updateProductAddingVariantRow(fgId, rowIndex);
}

function onFinishedVariantSubSubcategoryChange(fgId, rowIndex, showPopup = false) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    const catVal = sourceRow.querySelector('.fg-variant-category')?.value || '';
    const subVal = sourceRow.querySelector('.fg-variant-subcategory')?.value || '';
    const subSubInput = sourceRow.querySelector('.fg-variant-sub-subcategory');
    validateProductAddingHierarchyField(subSubInput, 'sub-subcategory', catVal, subVal, showPopup);
    const nameHidden = sourceRow.querySelector('.fg-variant-name');
    if (nameHidden) {
        nameHidden.value = (subSubInput?.value || '').trim().slice(0, 150);
    }
    applyVariantHierarchyHsn(sourceRow, fgId, rowIndex);
    updateProductAddingVariantRow(fgId, rowIndex);
}

let fgHierarchyModalTargetFgId = null;

function populateFgTier3SubcatSelect(catId, selectedSubcatId = '') {
    const subSelect = document.getElementById('fgModalTier3SubcatSelect');
    if (!subSelect) return;
    subSelect.innerHTML = '<option value="">-- Select Subcategory --</option>';
    if (!catId) {
        subSelect.innerHTML = '<option value="">-- Select Category First --</option>';
        return;
    }
    const items = getProductAddingScopedRows(productAddingSubcategories)
        .filter(item => String(item.category_id) === String(catId));
    if (items.length === 0) {
        subSelect.innerHTML = '<option value="">-- No Subcategories Available --</option>';
    } else {
        items.forEach(item => subSelect.add(new Option(item.name, item.id)));
        subSelect.value = selectedSubcatId ? String(selectedSubcatId) : '';
    }
}

function quickAddFinishedHierarchy(tier, fgId) {
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    if (!panel) return;
    const quickCategory = panel.querySelector('[data-quick-fill-hierarchy="category"]');
    const quickSubcategory = panel.querySelector('[data-quick-fill-hierarchy="subcategory"]');
    const categoryId = quickCategory?.value || '';
    const subcategoryId = quickSubcategory?.value || '';

    if (tier !== 'category' && !categoryId) {
        alert('Select a category first.');
        return;
    }
    if (tier === 'subsubcategory' && !subcategoryId) {
        alert('Select a subcategory first.');
        return;
    }

    fgHierarchyModalTargetFgId = fgId;
    const modalMap = {
        category: 'modalFgAddCategory',
        subcategory: 'modalFgAddSubcategory',
        subsubcategory: 'modalFgAddSubSubcategory'
    };
    const modalEl = document.getElementById(modalMap[tier]);
    if (!modalEl) return;

    const form = modalEl.querySelector('form');
    if (form) {
        form.reset();
        const feedback = form.querySelector('.hierarchy-form-feedback');
        if (feedback) {
            feedback.classList.add('d-none');
            feedback.textContent = '';
        }
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = false;
    }

    const categories = getProductAddingScopedRows(productAddingCategories);
    if (tier === 'subcategory') {
        const parentCat = document.getElementById('fgModalSubcatParentCat');
        if (parentCat) {
            parentCat.innerHTML = '<option value="">-- Select Parent Category --</option>';
            categories.forEach(c => {
                parentCat.add(new Option(`${c.name} (${c.code || 'CAT'})`, c.id));
            });
            parentCat.value = String(categoryId);
        }
    } else if (tier === 'subsubcategory') {
        const parentCat = document.getElementById('fgModalTier3CatSelect');
        if (parentCat) {
            parentCat.innerHTML = '<option value="">-- Select Parent Category --</option>';
            categories.forEach(c => {
                parentCat.add(new Option(c.name, c.id));
            });
            parentCat.value = String(categoryId);
        }
        populateFgTier3SubcatSelect(categoryId, subcategoryId);
    }

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.fg-hierarchy-modal-form').forEach(function(form) {
        const feedback = form.querySelector('.hierarchy-form-feedback');
        const submitButton = form.querySelector('button[type="submit"]');
        const tier = form.dataset.tier;

        const showModalFeedback = function(message, isSuccess = false) {
            if (!feedback) return;
            feedback.classList.remove('d-none', 'alert-danger', 'alert-success');
            feedback.classList.add(isSuccess ? 'alert-success' : 'alert-danger');
            feedback.textContent = message;
        };

        form.querySelectorAll('input, select, textarea').forEach(function(field) {
            field.addEventListener('input', function() {
                feedback?.classList.add('d-none');
            });
            field.addEventListener('change', function() {
                feedback?.classList.add('d-none');
            });
        });

        form.addEventListener('submit', async function(event) {
            event.preventDefault();
            if (!submitButton || submitButton.disabled) return;
            const fgId = fgHierarchyModalTargetFgId;
            if (fgId === null) return;

            const name = (form.querySelector('[name="name"]')?.value || '').trim();
            const code = (form.querySelector('[name="code"]')?.value || '').trim().toUpperCase();
            if (!name) {
                showModalFeedback('Name is required.');
                return;
            }
            if (code.length > 10) {
                showModalFeedback('Short code must be 10 characters or fewer.');
                return;
            }

            const formData = new FormData();
            formData.append('csrf_token', document.querySelector('#formPurchaseBill input[name="csrf_token"]')?.value || '');
            formData.append('concern_id', String(getProductAddingConcernId()));
            formData.append('tier', tier);
            formData.append('name', name);
            if (code) formData.append('code', code);

            let selectedCategoryId = '';
            let selectedSubcategoryId = '';

            if (tier === 'category') {
                const defaultHsn = (form.querySelector('[name="default_hsn"]')?.value || '').trim();
                const defaultGst = (form.querySelector('[name="default_gst_rate"]')?.value || '').trim();
                if (defaultHsn !== '' && !/^\d{4}(?:\d{2}){0,2}$/.test(defaultHsn)) {
                    showModalFeedback('Enter a valid 4-, 6-, or 8-digit HSN code, or leave Default HSN blank.');
                    return;
                }
                if (defaultGst !== '' && (!Number.isFinite(Number(defaultGst)) || Number(defaultGst) < 0 || Number(defaultGst) > 100)) {
                    showModalFeedback('GST rate must be between 0.00 and 100.00.');
                    return;
                }
                if (defaultHsn !== '') formData.append('default_hsn', defaultHsn);
                if (defaultGst !== '') formData.append('default_gst_rate', defaultGst);
            } else if (tier === 'subcategory') {
                selectedCategoryId = form.querySelector('[name="category_id"]')?.value || '';
                if (!selectedCategoryId) {
                    showModalFeedback('Parent Main Category is required.');
                    return;
                }
                formData.append('category_id', selectedCategoryId);
            } else {
                selectedCategoryId = form.querySelector('[name="category_id"]')?.value || '';
                selectedSubcategoryId = form.querySelector('[name="subcategory_id"]')?.value || '';
                if (!selectedCategoryId) {
                    showModalFeedback('Parent Main Category is required.');
                    return;
                }
                if (!selectedSubcategoryId) {
                    showModalFeedback('Parent Subcategory is required for Tier-3 category.');
                    return;
                }
                formData.append('category_id', selectedCategoryId);
                formData.append('subcategory_id', selectedSubcategoryId);
            }

            feedback?.classList.add('d-none');
            submitButton.disabled = true;

            try {
                const response = await fetch(quickCategorySaveUrl, {
                    method: 'POST',
                    body: formData,
                    headers: { Accept: 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to save this catalog entry.');
                }

                const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
                const quickCategory = panel?.querySelector('[data-quick-fill-hierarchy="category"]');
                const quickSubcategory = panel?.querySelector('[data-quick-fill-hierarchy="subcategory"]');
                const quickSubSubcategory = panel?.querySelector('[data-quick-fill-hierarchy="sub-subcategory"]');
                const card = document.getElementById('finishedCard_' + fgId);
                const rows = [...(card?.querySelectorAll('.fg-variant-row') || [])];

                if (tier === 'category') {
                    productAddingCategories.push({
                        id: result.id,
                        concern_id: result.concern_id,
                        name: result.name,
                        code: result.code || '',
                        default_hsn: result.default_hsn ?? null,
                        default_gst_rate: result.default_gst_rate ?? null
                    });
                    if (quickCategory) {
                        quickCategory.innerHTML = buildProductAddingCategoryOptions();
                        quickCategory.value = String(result.id);
                        updateProductAddingQuickFillHierarchy(fgId, 'category');
                    }
                    const quickHsn = document.getElementById(`fgQuickHsn_${fgId}`);
                    const quickGst = document.getElementById(`fgQuickGst_${fgId}`);
                    if (result.default_hsn && quickHsn && !quickHsn.value.trim()) {
                        const matchedHsn = findHsnMasterRow(result.default_hsn);
                        if (matchedHsn) {
                            setHsnInputValue(quickHsn, matchedHsn);
                        } else {
                            quickHsn.value = result.default_hsn;
                            quickHsn.dataset.hsnGstRate = result.default_gst_rate ?? '';
                        }
                        if (quickGst && result.default_gst_rate !== null && result.default_gst_rate !== undefined && result.default_gst_rate !== '') {
                            quickGst.value = result.default_gst_rate;
                        }
                    }
                    rows.forEach(variantRow => {
                        const select = variantRow.querySelector('.fg-variant-category');
                        if (!select) return;
                        const prev = select.value;
                        select.innerHTML = buildProductAddingCategoryOptions();
                        select.value = prev;
                    });
                } else if (tier === 'subcategory') {
                    productAddingSubcategories.push({
                        id: result.id,
                        concern_id: result.concern_id,
                        category_id: result.category_id,
                        name: result.name,
                        code: result.code || ''
                    });
                    if (quickCategory && String(quickCategory.value) !== String(selectedCategoryId)) {
                        quickCategory.value = String(selectedCategoryId);
                    }
                    updateProductAddingQuickFillHierarchy(fgId, 'category');
                    if (quickSubcategory) {
                        quickSubcategory.value = String(result.id);
                        updateProductAddingQuickFillHierarchy(fgId, 'subcategory');
                    }
                    rows.forEach(variantRow => {
                        const rowCatId = variantRow.querySelector('.fg-variant-category')?.value || '';
                        if (rowCatId === String(selectedCategoryId)) {
                            const prevSub = variantRow.querySelector('.fg-variant-subcategory')?.value || '';
                            fillFinishedVariantSubcategories(variantRow, rowCatId, prevSub);
                        }
                    });
                } else {
                    productAddingSubSubcategories.push({
                        id: result.id,
                        concern_id: result.concern_id,
                        subcategory_id: result.parent_id,
                        name: result.name,
                        code: result.code || ''
                    });
                    if (quickCategory && String(quickCategory.value) !== String(selectedCategoryId)) {
                        quickCategory.value = String(selectedCategoryId);
                        updateProductAddingQuickFillHierarchy(fgId, 'category');
                    }
                    if (quickSubcategory && String(quickSubcategory.value) !== String(selectedSubcategoryId)) {
                        quickSubcategory.value = String(selectedSubcategoryId);
                    }
                    updateProductAddingQuickFillHierarchy(fgId, 'subcategory');
                    if (quickSubSubcategory) {
                        quickSubSubcategory.value = String(result.id);
                    }
                    rows.forEach(variantRow => {
                        const rowSubId = variantRow.querySelector('.fg-variant-subcategory')?.value || '';
                        if (rowSubId === String(selectedSubcategoryId)) {
                            const prevSubSub = variantRow.querySelector('.fg-variant-sub-subcategory')?.value || '';
                            fillFinishedVariantSubSubcategories(variantRow, rowSubId, prevSubSub);
                        }
                    });
                }

                const modalEl = form.closest('.modal');
                if (modalEl) {
                    bootstrap.Modal.getInstance(modalEl)?.hide();
                }
            } catch (error) {
                showModalFeedback(error instanceof Error ? error.message : 'Unable to save this catalog entry.');
            } finally {
                submitButton.disabled = false;
            }
        });
    });
});

function onFinishedVariantHsnChange(fgId, rowIndex) {
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!row) return;
    const hsnInput = row.querySelector('.fg-variant-hsn');
    const gstRateInput = row.querySelector('.fg-variant-gst-rate');
    const rate = hsnInput?.dataset.hsnGstRate;
    if (gstRateInput) gstRateInput.value = rate !== undefined && rate !== '' ? rate : '';
    syncFinishedTable();
}

// ==========================================
// 1. ROLLS LOGIC (IMAGE 1, 2 & 3)
// ==========================================
let targetRollRowIndex = 1;

function getSavedRollSpecsOptionsHtml(selectedVal = '') {
    let html = '<option value="">-- Choose from Saved Color & Design Registry --</option>';
    if (Array.isArray(savedRollSpecsRegistry) && savedRollSpecsRegistry.length > 0) {
        html += '<optgroup label="Saved Specifications">';
        savedRollSpecsRegistry.forEach(spec => {
            const qtyVal = parseFloat(spec.qty) || 0;
            const wtVal = parseFloat(spec.net_weight) || 0;
            const priceVal = parseFloat(spec.last_unit_price) || 0;
            const val = `${spec.design_name}|${spec.color}`;
            const isSel = (selectedVal && selectedVal.toUpperCase() === val.toUpperCase()) ? 'selected' : '';
            html += `<option value="${escapeHtml(val)}" 
                             data-color="${escapeHtml(spec.color)}" 
                             data-pattern="${escapeHtml(spec.design_name)}" 
                             data-qty="${qtyVal}" 
                             data-weight="${wtVal}" 
                             data-price="${priceVal}" 
                             data-hsn="${escapeHtml(spec.hsn_code || '')}" 
                             data-supplier="${escapeHtml(spec.last_supplier_name || '')}" 
                             data-bill="${escapeHtml(spec.last_bill_no || '')}" 
                             data-bills="${parseInt(spec.bills_count || 1)}" 
                             ${isSel}>
                        ${escapeHtml(spec.design_name)} &bull; ${escapeHtml(spec.color)} (Available: ${qtyVal} Rolls)
                     </option>`;
        });
        html += '</optgroup>';
    }
    return html;
}

function onRollColorOrPatternChange(idx) {
    scheduleRollPhotoAutoFetch(idx);
    const card = document.getElementById('rollCard_' + idx);
    if (!card) return;
    const colorInp = card.querySelector('.roll-input-color');
    const patInp = card.querySelector('.roll-input-pattern');
    const qtyInp = card.querySelector('.roll-input-rq');
    const noticeDiv = document.getElementById('rollStockNotice_' + idx);
    if (!colorInp || !patInp || !noticeDiv) return;

    const colorVal = colorInp.value.trim().toUpperCase();
    const patVal = patInp.value.trim().toUpperCase();
    const qtyVal = parseFloat(qtyInp ? qtyInp.value : 0) || 1;
    const wtInp = card.querySelector('.roll-input-weight');
    const wtVal = parseFloat(wtInp ? wtInp.value : 0) || 0;

    if (colorVal && patVal && qtyVal > 0 && wtVal > 0 && Array.isArray(savedRollSpecsRegistry) && savedRollSpecsRegistry.length > 0) {
        const match = savedRollSpecsRegistry.find(s => 
            s.color.toUpperCase() === colorVal
            && s.design_name.toUpperCase() === patVal
            && Math.abs((parseFloat(s.spec_qty) || 0) - qtyVal) < 0.01
            && Math.abs((parseFloat(s.spec_weight) || 0) - wtVal) < 0.01
        );
        if (match) {
            const prevQty = parseFloat(match.qty) || 0;
            const prevWt = parseFloat(match.net_weight) || 0;
            const newTot = prevQty + qtyVal;
            noticeDiv.style.display = 'block';
            noticeDiv.className = 'roll-stock-notice mb-3 p-2.5 rounded bg-info-subtle text-info-emphasis border border-info-subtle';
            noticeDiv.innerHTML = `
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <i class="bi bi-clock-history text-info me-1"></i>
                        <strong>Registered Specification Found:</strong> Previous Count: <strong>${prevQty} Rolls</strong> (${prevWt.toFixed(2)} kg).
                    </div>
                    <div>
                        <span class="badge bg-success text-white px-2 py-1">New Accumulated Stock: ${newTot} Rolls</span>
                    </div>
                </div>
                <div class="text-muted small mt-1" style="font-size: 0.72rem;">
                    Entering this bill will add <strong>${qtyVal} roll(s)</strong> to the previous count. Duplicate register entries will be removed.
                </div>
            `;
            return;
        }
    }
    noticeDiv.style.display = 'none';
    noticeDiv.innerHTML = '';
}

function applyAutoFetchedRollPhoto(rollId, photoPath, photoUrl, photoName) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const existingInput = card.querySelector('input[name$="[existing_photo]"]');
    if (existingInput) existingInput.value = photoPath || '';
    card.dataset.photoUrl = photoUrl || '';
    card.dataset.photoName = photoName || 'Previous Roll Photo';
    card.dataset.autoPhotoFetched = '1';
    renderRollPhotoPreviewChip(rollId, photoUrl, photoName || 'Previous Roll Photo');
    syncRollsTable();
}

function scheduleRollPhotoAutoFetch(idx) {
    if (rollPhotoLookupTimers[idx]) {
        clearTimeout(rollPhotoLookupTimers[idx]);
    }
    rollPhotoLookupTimers[idx] = setTimeout(() => {
        const card = document.getElementById('rollCard_' + idx);
        if (!card || card.dataset.manualPhoto === '1') return;

        const fileInput = card.querySelector('.roll-input-photo');
        if (fileInput && fileInput.files && fileInput.files.length > 0) return;

        const existingInput = card.querySelector('input[name$="[existing_photo]"]');
        const hasSavedPhoto = existingInput && existingInput.value.trim() !== '' && card.dataset.autoPhotoFetched !== '1';
        if (hasSavedPhoto) return;

        const color = (card.querySelector('.roll-input-color')?.value || '').trim().toUpperCase();
        const pattern = (card.querySelector('.roll-input-pattern')?.value || '').trim().toUpperCase();
        const qty = parseFloat(card.querySelector('.roll-input-rq')?.value || '0') || 0;
        const weight = parseFloat(card.querySelector('.roll-input-weight')?.value || '0') || 0;

        if (!color || !pattern || qty <= 0 || weight <= 0) return;

        // 1. Check previous rows in the same form first
        const allCards = Array.from(document.querySelectorAll('#rollsContainer .roll-card'));
        for (const other of allCards) {
            if (other === card) continue;
            const oColor = (other.querySelector('.roll-input-color')?.value || '').trim().toUpperCase();
            const oPattern = (other.querySelector('.roll-input-pattern')?.value || '').trim().toUpperCase();
            const oQty = parseFloat(other.querySelector('.roll-input-rq')?.value || '0') || 0;
            const oWeight = parseFloat(other.querySelector('.roll-input-weight')?.value || '0') || 0;
            if (oColor === color && oPattern === pattern && Math.abs(oQty - qty) < 0.01 && Math.abs(oWeight - weight) < 0.01) {
                const oExisting = other.querySelector('input[name$="[existing_photo]"]')?.value?.trim() || '';
                const oUrl = other.dataset.photoUrl || '';
                if (oExisting || oUrl) {
                    applyAutoFetchedRollPhoto(idx, oExisting, oUrl || oExisting, other.dataset.photoName || 'Previous Roll Photo');
                    return;
                }
            }
        }

        // 2. Dynamically fetch from previous saved roll purchases (photo only; never price/HSN)
        if (!rollPhotoLookupUrl) return;
        const concernSelect = document.querySelector('select[name="concern_id"], input[name="concern_id"]');
        const cid = concernSelect ? (concernSelect.value || '') : '';
        const params = new URLSearchParams({
            color,
            pattern,
            qty: String(qty),
            weight: String(weight),
        });
        if (cid) params.set('concern_id', cid);

        fetch(rollPhotoLookupUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                const currentCard = document.getElementById('rollCard_' + idx);
                if (!currentCard || currentCard.dataset.manualPhoto === '1') return;
                if (data && data.found && data.photo_path) {
                    applyAutoFetchedRollPhoto(idx, data.photo_path, data.photo_url || data.photo_path, data.photo_name || 'Previous Roll Photo');
                }
            })
            .catch(() => {});
    }, 200);
}

function applySavedRollSpec(selectEl, idx) {
    if (!selectEl) return;
    const val = selectEl.value;

    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt || !opt.value) return;
    const card = document.getElementById('rollCard_' + idx);
    if (!card) return;

    const color = opt.getAttribute('data-color') || '';
    const pattern = opt.getAttribute('data-pattern') || '';
    const price = parseFloat(opt.getAttribute('data-price') || 0);
    const hsn = opt.getAttribute('data-hsn') || '';

    const colorInp = card.querySelector('.roll-input-color');
    const patInp = card.querySelector('.roll-input-pattern');
    const priceInp = card.querySelector('.roll-input-price');
    const hsnSel = card.querySelector('.roll-input-hsn');

    if (colorInp) colorInp.value = color;
    if (patInp) patInp.value = pattern;
    if (priceInp && price > 0 && (!priceInp.value || parseFloat(priceInp.value) === 0)) {
        priceInp.value = price.toFixed(2);
    }
    if (hsnSel && hsn) {
        hsnSel.value = hsn;
        setHsnInputMetadata(hsnSel, hsn);
        onRollHsnChange(idx);
    }

    onRollColorOrPatternChange(idx);
    syncRollsTable();
}

function viewCurrentRollSpec(idx) {
    targetRollRowIndex = idx || 1;
    const card = document.getElementById('rollCard_' + idx);
    const selectEl = document.getElementById('rollQuickSelect_' + idx);

    let selectedPattern = '';
    let selectedColor = '';

    if (selectEl && selectEl.value) {
        const parts = selectEl.value.split('|');
        selectedPattern = parts[0] || '';
        selectedColor = parts[1] || '';
    } else if (card) {
        const colorInp = card.querySelector('.roll-input-color');
        const patInp = card.querySelector('.roll-input-pattern');
        selectedColor = colorInp ? colorInp.value.trim().toUpperCase() : '';
        selectedPattern = patInp ? patInp.value.trim().toUpperCase() : '';
    }

    let foundSpec = null;
    if (selectedPattern && selectedColor && Array.isArray(savedRollSpecsRegistry)) {
        foundSpec = savedRollSpecsRegistry.find(s => 
            s.design_name.toUpperCase() === selectedPattern.toUpperCase() && 
            s.color.toUpperCase() === selectedColor.toUpperCase()
        );
    }

    openViewRollSpecsModal(idx, foundSpec);
}

function openCreateDesignModal(idx) {
    targetRollRowIndex = idx || 1;
    document.getElementById('newDesignTargetRow').value = targetRollRowIndex;

    document.getElementById('newDesignPattern').value = '';
    document.getElementById('newDesignColor').value = '';
    document.getElementById('newDesignPrice').value = '';
    document.getElementById('newDesignHsn').value = '';

    const card = document.getElementById('rollCard_' + targetRollRowIndex);
    if (card) {
        const colorInp = card.querySelector('.roll-input-color');
        const patInp = card.querySelector('.roll-input-pattern');
        const priceInp = card.querySelector('.roll-input-price');
        const hsnSel = card.querySelector('.roll-input-hsn');
        if (colorInp && colorInp.value) document.getElementById('newDesignColor').value = colorInp.value.trim().toUpperCase();
        if (patInp && patInp.value) document.getElementById('newDesignPattern').value = patInp.value.trim().toUpperCase();
        if (priceInp && priceInp.value) document.getElementById('newDesignPrice').value = priceInp.value;
        if (hsnSel && hsnSel.value) document.getElementById('newDesignHsn').value = hsnSel.value;
    }

    const viewModalEl = document.getElementById('modalViewRollSpecs');
    const viewModal = bootstrap.Modal.getInstance(viewModalEl);
    if (viewModal) viewModal.hide();

    const modal = new bootstrap.Modal(document.getElementById('modalCreateRollDesign'));
    modal.show();
}

function saveAndApplyRollDesign() {
    const rowIdx = parseInt(document.getElementById('newDesignTargetRow').value) || 1;
    const pattern = document.getElementById('newDesignPattern').value.trim().toUpperCase();
    const color = document.getElementById('newDesignColor').value.trim().toUpperCase();
    const price = parseFloat(document.getElementById('newDesignPrice').value) || 0.0;
    const hsn = document.getElementById('newDesignHsn').value.trim().toUpperCase();
    const weight = 0.0;
    const supplier = '';

    if (!pattern || !color) {
        alert('Please provide both Design Name / Pattern and Color / Shade.');
        return;
    }

    const btn = document.getElementById('btnSubmitRollDesign');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    const formData = new FormData();
    formData.append('design_name', pattern);
    formData.append('color', color);
    formData.append('unit_price', price);
    formData.append('hsn_code', hsn);
    formData.append('net_weight', weight);
    formData.append('supplier_name', supplier);
    <?php if ($selectedCid): ?>
    formData.append('concern_id', '<?= (int) $selectedCid ?>');
    <?php endif; ?>

    fetch('<?= $rollSpecSaveUrl ?>', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> Save & Apply to Roll';

        if (res.success) {
            const spec = res.spec || {
                design_name: pattern,
                color: color,
                last_unit_price: price,
                hsn_code: hsn,
                net_weight: weight,
                qty: 0,
                unit: 'Rolls',
                bills_count: 0,
                last_bill_no: '',
                last_supplier_name: supplier
            };

            const existingIdx = savedRollSpecsRegistry.findIndex(s => 
                s.design_name.toUpperCase() === pattern && s.color.toUpperCase() === color
            );
            if (existingIdx >= 0) {
                savedRollSpecsRegistry[existingIdx] = spec;
            } else {
                savedRollSpecsRegistry.push(spec);
                savedRollSpecsRegistry.sort((a,b) => a.design_name.localeCompare(b.design_name));
            }

            updateAllRollQuickSelects(`${pattern}|${color}`, rowIdx);

            const card = document.getElementById('rollCard_' + rowIdx);
            if (card) {
                const colorInp = card.querySelector('.roll-input-color');
                const patInp = card.querySelector('.roll-input-pattern');
                const priceInp = card.querySelector('.roll-input-price');
                const hsnSel = card.querySelector('.roll-input-hsn');
                const wtInp = card.querySelector('.roll-input-weight');

                if (colorInp) colorInp.value = color;
                if (patInp) patInp.value = pattern;
                if (priceInp && price > 0) priceInp.value = price.toFixed(2);
                if (wtInp && weight > 0 && (!wtInp.value || parseFloat(wtInp.value) === 0)) wtInp.value = weight.toFixed(2);
                if (hsnSel && hsn) {
                    hsnSel.value = hsn;
                    setHsnInputMetadata(hsnSel, hsn);
                    onRollHsnChange(rowIdx);
                }

                onRollColorOrPatternChange(rowIdx);
                syncRollsTable();
            }

            updateRollDatalists(pattern, color);

            const modalEl = document.getElementById('modalCreateRollDesign');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();

            showToastNotice(`Design registered successfully: ${pattern} • ${color}`);
        } else {
            alert('Failed to register design: ' + (res.message || 'Unknown error'));
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> Save & Apply to Roll';
        console.error('Error saving roll spec:', err);
        alert('Server connection error. Please try again.');
    });
}

function updateAllRollQuickSelects(selectedVal = '', targetRowIdx = 1) {
    document.querySelectorAll('.roll-quick-select').forEach(sel => {
        const rowIdMatch = sel.id ? sel.id.match(/rollQuickSelect_(\d+)/) : null;
        const rowId = rowIdMatch ? parseInt(rowIdMatch[1]) : null;
        const currentVal = (rowId === targetRowIdx) ? selectedVal : sel.value;
        sel.innerHTML = getSavedRollSpecsOptionsHtml(currentVal);
    });
}

function updateRollDatalists(pattern, color) {
    const patList = document.getElementById('rollPatternList');
    if (patList) {
        let exists = false;
        for (let opt of patList.options) {
            if (opt.value.toUpperCase() === pattern.toUpperCase()) { exists = true; break; }
        }
        if (!exists) {
            const opt = document.createElement('option');
            opt.value = pattern;
            patList.appendChild(opt);
        }
    }

    const colList = document.getElementById('rollColorList');
    if (colList) {
        let exists = false;
        for (let opt of colList.options) {
            if (opt.value.toUpperCase() === color.toUpperCase()) { exists = true; break; }
        }
        if (!exists) {
            const opt = document.createElement('option');
            opt.value = color;
            colList.appendChild(opt);
        }
    }
}

function openViewRollSpecsModal(idx, foundSpec = null) {
    targetRollRowIndex = idx || 1;
    const detailCard = document.getElementById('viewSpecDetailCard');
    
    if (foundSpec) {
        detailCard.style.display = 'block';
        document.getElementById('vSpecPatternBadge').textContent = foundSpec.design_name || '-';
        document.getElementById('vSpecColorBadge').textContent = foundSpec.color || '-';
        document.getElementById('vSpecQty').textContent = (parseFloat(foundSpec.qty) || 0) + ' ' + (foundSpec.unit || 'Rolls');
        document.getElementById('vSpecWeight').textContent = (parseFloat(foundSpec.net_weight) || 0).toFixed(2) + ' kg';
        document.getElementById('vSpecPrice').textContent = '₹' + (parseFloat(foundSpec.last_unit_price) || 0).toFixed(2);
        document.getElementById('vSpecHsn').textContent = foundSpec.hsn_code || 'N/A';
        document.getElementById('vSpecBillsCount').textContent = foundSpec.bills_count || '0';
        document.getElementById('vSpecLastBill').textContent = foundSpec.last_bill_no || 'N/A';
        document.getElementById('vSpecSupplier').textContent = foundSpec.last_supplier_name || 'N/A';
    } else {
        detailCard.style.display = 'none';
    }

    const searchInput = document.getElementById('vSpecSearchInput');
    if (searchInput) searchInput.value = '';
    renderRegistrySpecsTable('');

    const modal = new bootstrap.Modal(document.getElementById('modalViewRollSpecs'));
    modal.show();
}

function renderRegistrySpecsTable(filter = '') {
    const tbody = document.getElementById('tbodyRegistrySpecs');
    const countSpan = document.getElementById('vSpecTotalCount');
    if (!tbody) return;

    if (!Array.isArray(savedRollSpecsRegistry) || savedRollSpecsRegistry.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-3">No saved color & design specifications registered yet. Click "+ Register New Design" to add one!</td></tr>`;
        if (countSpan) countSpan.textContent = '0';
        return;
    }

    const q = filter.trim().toUpperCase();
    const filtered = savedRollSpecsRegistry.filter(s => {
        if (!q) return true;
        return (s.design_name && s.design_name.toUpperCase().includes(q)) ||
               (s.color && s.color.toUpperCase().includes(q)) ||
               (s.hsn_code && s.hsn_code.toUpperCase().includes(q)) ||
               (s.last_supplier_name && s.last_supplier_name.toUpperCase().includes(q));
    });

    if (countSpan) countSpan.textContent = filtered.length;

    if (filtered.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-3">No matching specifications found for "${escapeHtml(filter)}".</td></tr>`;
        return;
    }

    let rowsHtml = '';
    filtered.forEach(s => {
        const qty = parseFloat(s.qty) || 0;
        const wt = parseFloat(s.net_weight) || 0;
        const price = parseFloat(s.last_unit_price) || 0;
        const safeDesign = escapeHtml(s.design_name);
        const safeColor = escapeHtml(s.color);

        rowsHtml += `
            <tr>
                <td class="fw-bold text-dark font-monospace">${safeDesign}</td>
                <td><span class="badge bg-secondary-subtle text-secondary border font-monospace">${safeColor}</span></td>
                <td class="text-end fw-semibold text-primary">${qty} ${escapeHtml(s.unit || 'Rolls')}</td>
                <td class="text-end text-muted">${wt.toFixed(2)}</td>
                <td class="text-end fw-semibold text-success">₹${price.toFixed(2)}</td>
                <td class="text-muted">${escapeHtml(s.hsn_code || '-')}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-primary btn-sm py-0 px-2 fw-semibold" onclick="selectSpecFromRegistry('${safeDesign}', '${safeColor}')">
                        <i class="bi bi-arrow-down-left me-1"></i> Apply
                    </button>
                </td>
            </tr>
        `;
    });
    tbody.innerHTML = rowsHtml;
}

function filterRegistrySpecsTable(val) {
    renderRegistrySpecsTable(val);
}

function selectSpecFromRegistry(pattern, color) {
    const val = `${pattern}|${color}`;
    const sel = document.getElementById('rollQuickSelect_' + targetRollRowIndex);
    if (sel) {
        sel.value = val;
        applySavedRollSpec(sel, targetRollRowIndex);
    } else {
        const spec = savedRollSpecsRegistry.find(s => 
            s.design_name.toUpperCase() === pattern.toUpperCase() && 
            s.color.toUpperCase() === color.toUpperCase()
        );
        if (spec) {
            const card = document.getElementById('rollCard_' + targetRollRowIndex);
            if (card) {
                const colorInp = card.querySelector('.roll-input-color');
                const patInp = card.querySelector('.roll-input-pattern');
                const priceInp = card.querySelector('.roll-input-price');
                const hsnSel = card.querySelector('.roll-input-hsn');

                if (colorInp) colorInp.value = spec.color;
                if (patInp) patInp.value = spec.design_name;
                if (priceInp && parseFloat(spec.last_unit_price) > 0) priceInp.value = parseFloat(spec.last_unit_price).toFixed(2);
                if (hsnSel && spec.hsn_code) {
                    hsnSel.value = spec.hsn_code;
                    setHsnInputMetadata(hsnSel, spec.hsn_code);
                    onRollHsnChange(targetRollRowIndex);
                }
                onRollColorOrPatternChange(targetRollRowIndex);
                syncRollsTable();
            }
        }
    }

    const modalEl = document.getElementById('modalViewRollSpecs');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();

    showToastNotice(`Applied: ${pattern} • ${color}`);
}

function showToastNotice(msg) {
    let toast = document.getElementById('rollSpecQuickToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'rollSpecQuickToast';
        toast.className = 'position-fixed bottom-0 end-0 p-3';
        toast.style.zIndex = '9999';
        document.body.appendChild(toast);
    }
    toast.innerHTML = `
        <div class="toast align-items-center text-bg-dark border-0 show shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <span>${escapeHtml(msg)}</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    `;
    setTimeout(() => {
        if (toast) toast.innerHTML = '';
    }, 3500);
}

function getGlobalTaxSettings() {
    return {
        taxMode: document.getElementById('globalTaxMode')?.value || 'Exclude GST',
        gstType: document.getElementById('globalGstType')?.value || 'Exempted',
        taxInputType: document.getElementById('globalTaxInputType')?.value || 'Percentage',
    };
}

function syncGlobalTaxControlsToAllRows() {
    const { taxMode, gstType, taxInputType } = getGlobalTaxSettings();
    const wrap = document.getElementById('globalTaxInputTypeWrap');
    if (wrap) wrap.style.display = gstType === 'Exempted' ? 'none' : '';

    const syncRowTaxGroup = (card, prefix) => {
        const taxModeEl = card.querySelector(`.${prefix}-input-tax-mode`);
        const gstEl = card.querySelector(`.${prefix}-input-gst`);
        const taxTypeEl = card.querySelector(`.${prefix}-input-tax-type`);
        if (taxModeEl) taxModeEl.value = taxMode;
        if (taxTypeEl) taxTypeEl.value = taxInputType;

        const hsnEl = card.querySelector(`.${prefix}-input-hsn`);
        const hsnRate = parseFloat(hsnEl?.dataset?.hsnGstRate ?? '');
        const hasHsnRate = Number.isFinite(hsnRate) && hsnRate > 0;
        const currentRowGstType = gstEl?.value || 'Exempted';

        if (gstEl) {
            gstEl.value = gstType;
        }
        if (gstType === 'Exempted') {
            [`.${prefix}-input-sgst`, `.${prefix}-input-cgst`, `.${prefix}-input-igst`].forEach(sel => {
                const inp = card.querySelector(sel);
                if (inp) inp.value = '';
            });
        } else if (taxInputType === 'Percentage' && hasHsnRate) {
            applyHsnRateToGstInputs(card, prefix);
        }
    };

    document.querySelectorAll('.roll-card').forEach(card => {
        const id = card.id.replace('rollCard_', '');
        syncRowTaxGroup(card, 'roll');
        onRollGstTypeChange(id);
    });
    document.querySelectorAll('.other-card').forEach(card => {
        const id = card.id.replace('otherCard_', '');
        syncRowTaxGroup(card, 'other');
        onOtherGstTypeChange(id);
    });
    document.querySelectorAll('.finished-card').forEach(card => {
        const id = card.id.replace('finishedCard_', '');
        syncRowTaxGroup(card, 'fg');
        if (typeof onFinishedGstTypeChange === 'function') onFinishedGstTypeChange(id);
    });
    document.querySelectorAll('.simple-purchase-card').forEach(card => {
        const id = card.id.replace('simpleCard_', '');
        syncRowTaxGroup(card, 'simple');
        onSimpleGstTypeChange(id);
    });
}

function addRollRow() {
    rollCounter++;
    document.getElementById('itemsValidationError')?.classList.add('d-none');
    const rollCode = generateRollCode(rollCounter);
    const container = document.getElementById('rollsContainer');
    document.getElementById('noRollsPlaceholder')?.classList.add('d-none');
    const globalTax = getGlobalTaxSettings();
    const tr = document.createElement('tr');
    tr.className = 'roll-card';
    tr.id = 'rollCard_' + rollCounter;

    tr.innerHTML = `
        <td class="text-center px-1">
            <div class="fw-bold text-dark font-monospace small">${rollCounter}</div>
            <span class="badge bg-dark font-monospace roll-code-badge d-none" id="rollCodeBadge_${rollCounter}">${rollCode}</span>
            <input type="hidden" name="rolls[${rollCounter}][existing_photo]" value="">
        </td>
        <td class="px-1">
            <input type="text" name="rolls[${rollCounter}][roll_code]" class="form-control form-control-sm px-1 font-monospace text-uppercase roll-input-code" placeholder="Fabric name" value="" required oninput="updateRollHeaderCode(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="text" name="rolls[${rollCounter}][color]" list="rollColorList" class="form-control form-control-sm px-1 text-uppercase roll-input-color" placeholder="Color" value="" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
            <div class="roll-stock-notice small mt-1" id="rollStockNotice_${rollCounter}" style="display: none;"></div>
        </td>
        <td class="px-1">
            <input type="text" name="rolls[${rollCounter}][pattern]" list="rollPatternList" class="form-control form-control-sm px-1 text-uppercase roll-input-pattern" placeholder="Pattern" value="" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="number" min="1" step="1" name="rolls[${rollCounter}][rq]" class="form-control form-control-sm px-1 text-end roll-input-rq" placeholder="1" value="1" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="number" step="0.01" min="0.01" name="rolls[${rollCounter}][weight]" class="form-control form-control-sm px-1 text-end roll-input-weight" placeholder="0.00" value="" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="number" step="0.01" min="<?= $isExchangeBill ? '0' : '0.01' ?>" name="rolls[${rollCounter}][price]" class="form-control form-control-sm px-1 text-end roll-input-price" placeholder="0.00" value="" required oninput="syncRollsTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <input type="text" name="rolls[${rollCounter}][hsn]" class="form-control form-control-sm px-1 font-monospace roll-input-hsn" placeholder="HSN" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} autocomplete="off" oninput="onRollHsnInput(${rollCounter})" onchange="onRollHsnChange(${rollCounter})">
                ${isProductAddingForm ? '' : `<button type="button" class="btn btn-outline-primary px-1" title="Add HSN" onclick="promptAddHsn(${rollCounter})">+</button>`}
            </div>
            <small class="hsn-rate-note text-muted d-block"></small>
        </td>
        <td class="px-1">
            <input type="hidden" name="rolls[${rollCounter}][tax_mode]" class="roll-input-tax-mode" value="${escapeHtml(globalTax.taxMode)}">
            <input type="hidden" name="rolls[${rollCounter}][gst]" class="roll-input-gst" value="${escapeHtml(globalTax.gstType)}">
            <input type="hidden" name="rolls[${rollCounter}][tax_input_type]" class="roll-input-tax-type" value="${escapeHtml(globalTax.taxInputType)}">
            <span class="badge bg-light text-dark border ${globalTax.gstType === 'Exempted' ? '' : 'd-none'}" id="rollExemptBadge_${rollCounter}">Exempted</span>
            <div class="${globalTax.gstType === 'Exempted' ? 'd-none' : ''} roll-gst-dynamic-container" id="gstDynamic_${rollCounter}">
                <div class="d-flex gap-1">
                    <div class="flex-fill roll-sgst-col" id="sgstCol_${rollCounter}">
                        <input type="number" step="0.01" min="0" name="rolls[${rollCounter}][sgst]" class="form-control form-control-sm px-1 roll-input-sgst" value="0" placeholder="SGST" title="SGST" oninput="syncRollsTable()">
                    </div>
                    <div class="flex-fill roll-cgst-col" id="cgstCol_${rollCounter}">
                        <input type="number" step="0.01" min="0" name="rolls[${rollCounter}][cgst]" class="form-control form-control-sm px-1 roll-input-cgst" value="0" placeholder="CGST" title="CGST" oninput="syncRollsTable()">
                    </div>
                    <div class="flex-fill roll-igst-col d-none" id="igstCol_${rollCounter}">
                        <input type="number" step="0.01" min="0" name="rolls[${rollCounter}][igst]" class="form-control form-control-sm px-1 roll-input-igst" value="0" placeholder="IGST" title="IGST" oninput="syncRollsTable()">
                    </div>
                </div>
            </div>
        </td>
        ${isProductAddingForm ? `
        <td class="px-1">
            <input type="date" name="rolls[${rollCounter}][purchase_date]" class="form-control form-control-sm px-1 roll-input-purchase-date" title="Optional Purchase Date">
        </td>
        <td class="px-1">
            <input type="date" name="rolls[${rollCounter}][expiry_date]" class="form-control form-control-sm px-1 roll-input-expiry-date" title="Optional Expiry Date">
        </td>` : ''}
        <td class="px-1 roll-photo-td">
            <input type="file" name="rolls[${rollCounter}][photo]" id="rollPhotoInput_${rollCounter}" class="visually-hidden roll-input-photo" accept=".jpg,.jpeg,.png,.webp,.avif" onchange="previewRollPhoto(this, ${rollCounter})">
            <label for="rollPhotoInput_${rollCounter}" id="rollPhotoTrigger_${rollCounter}" class="roll-photo-upload-btn" title="Upload roll photo">
                <i class="bi bi-cloud-arrow-up"></i>
                <span>Upload</span>
            </label>
            <div class="roll-photo-preview-inline d-none" id="photoPreview_${rollCounter}"></div>
            <div class="text-danger small mt-1 d-none roll-photo-error" id="rollPhotoError_${rollCounter}" style="font-size:0.68rem;line-height:1.2;"></div>
        </td>
        <td class="text-center px-1">
            <button type="button" class="btn btn-outline-danger btn-sm roll-delete-btn" title="Delete Roll" onclick="removeRollRow(${rollCounter})">
                <i class="bi bi-trash3"></i>
            </button>
        </td>
    `;
    container.appendChild(tr);
    onRollGstTypeChange(rollCounter);
}

function removeRollRow(id) {
    const card = document.getElementById('rollCard_' + id);
    if (card) {
        card.remove();
        syncRollsTable();
    }
}

function calculateItemTax(card, prefix, qty, price, hsnRateOverride) {
    const taxMode = card.querySelector(`.${prefix}-input-tax-mode`)?.value || 'Exclude GST';
    const taxType = card.querySelector(`.${prefix}-input-tax-type`)?.value || 'Percentage';

    let sgstVal = parseFloat(card.querySelector(`.${prefix}-input-sgst`)?.value) || 0;
    let cgstVal = parseFloat(card.querySelector(`.${prefix}-input-cgst`)?.value) || 0;
    let igstVal = parseFloat(card.querySelector(`.${prefix}-input-igst`)?.value) || 0;
    const hsnRateText = hsnRateOverride === undefined ? '' : hsnRateOverride;
    const hsnRate = hsnRateText !== '' ? parseFloat(hsnRateText) : null;
    const globalGstType = document.getElementById('globalGstType')?.value || 'Exempted';
    const rowGstType = card.querySelector(`.${prefix}-input-gst`)?.value || 'Exempted';
    const isExempted = globalGstType === 'Exempted' || rowGstType === 'Exempted';
    const usesVariantGstRate = !isExempted &&
        prefix === 'fg' &&
        isProductAddingForm &&
        hsnRate !== null &&
        Number.isFinite(hsnRate) &&
        hsnRate > 0;
    const isPct = usesVariantGstRate || taxType === 'Percentage';
    const gstType = isExempted
        ? 'Exempted'
        : (usesVariantGstRate ? 'Both (CGST and SGST)' : rowGstType);
    if (prefix === 'fg' && isPct && hsnRate !== null && Number.isFinite(hsnRate)) {
        if (gstType === 'Both (CGST and SGST)') {
            sgstVal = hsnRate / 2;
            cgstVal = hsnRate / 2;
        } else if (gstType === 'CGST') {
            cgstVal = hsnRate / 2;
        } else if (gstType === 'SGST') {
            sgstVal = hsnRate / 2;
        } else if (gstType === 'IGST') {
            igstVal = hsnRate;
        }
    }

    let base = 0;
    let tax = 0;
    let total = 0;
    let badge = '';
    let taxHtml = '';

    const gross = prefix === 'simple' ? price : qty * price;

    if (gstType === 'Exempted') {
        base = gross;
        tax = 0;
        total = gross;
        badge = '<span class="badge bg-light text-dark border">EXEMPTED</span>';
        taxHtml = '<div class="fw-semibold">₹0.00</div>';
        return { base, tax, total, badge, taxHtml, taxMode };
    }

    if (taxMode === 'Include GST') {
        // Tax Inclusive: Gross is the final total value
        total = gross;
        if (!isPct) {
            if (gstType === 'Both (CGST and SGST)') {
                tax = sgstVal + cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (CGST & SGST)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })} + SGST: ₹${sgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                tax = cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                tax = sgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                tax = igstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
            tax = Math.min(tax, gross);
            base = Math.max(0, gross - tax);
        } else {
            let rate = 0;
            if (gstType === 'Both (CGST and SGST)') {
                rate = sgstVal + cgstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                const cgstAmt = rate > 0 ? (tax * (cgstVal / rate)) : 0;
                const sgstAmt = rate > 0 ? (tax * (sgstVal / rate)) : 0;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (${sgstVal}%+${cgstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} + SGST: ₹${sgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                rate = cgstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST (${cgstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                rate = sgstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST (${sgstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                rate = igstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST (${igstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
        }
    } else {
        // Exclude GST: Gross is the Base (Tax is added on top)
        base = gross;
        if (!isPct) {
            if (gstType === 'Both (CGST and SGST)') {
                tax = sgstVal + cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (CGST & SGST)</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })} + SGST: ₹${sgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                tax = cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                tax = sgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                tax = igstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
        } else {
            if (gstType === 'Both (CGST and SGST)') {
                const cgstAmt = base * (cgstVal / 100);
                const sgstAmt = base * (sgstVal / 100);
                tax = cgstAmt + sgstAmt;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (SGST: ${sgstVal}%, CGST: ${cgstVal}%)</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} + SGST: ₹${sgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                tax = base * (cgstVal / 100);
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST (${cgstVal}%)</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                tax = base * (sgstVal / 100);
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST (${sgstVal}%)</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                tax = base * (igstVal / 100);
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST (${igstVal}%)</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
        }
        total = base + tax;
    }

    return { base, tax, total, badge, taxHtml, taxMode };
}

function calculateRollTax(card, rq, price) {
    return calculateItemTax(card, 'roll', rq, price);
}

function syncRollsTable() {
    const tbody = document.getElementById('rollsInventoryTableBody');
    tbody.innerHTML = '';

    const cards = document.querySelectorAll('#rollsContainer .roll-card');
    let totalRolls = cards.length;
    let totalRq = 0;
    let totalWeight = 0;
    let totalTaxable = 0;
    let totalTax = 0;
    let colors = new Set();

    document.getElementById('rollBadgeCount').textContent = totalRolls;
    document.getElementById('rollCountHeader').textContent = totalRolls;
    document.getElementById('overviewRollsCount').textContent = totalRolls;

    if (totalRolls === 0) {
        document.getElementById('noRollsPlaceholder')?.classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="13" class="text-center py-3 text-muted">Add fabric rolls to see inventory details.</td></tr>';
        document.getElementById('overviewRollsWeight').textContent = '0.00';
        document.getElementById('overviewRollsVal').textContent = '₹0.00';
        document.getElementById('metricRolls').textContent = '0 Rolls';
        document.getElementById('metricRq').textContent = '0';
        document.getElementById('metricColorsDesigns').textContent = '0 Colors';
        document.getElementById('metricWeight').textContent = '0.00 kg';
        document.getElementById('metricTotalInclTax').textContent = '₹0.00';
        recalcOverallSummary();
        return;
    }

    document.getElementById('noRollsPlaceholder')?.classList.add('d-none');

    cards.forEach(function(card, idx) {
        const id = card.id.replace('rollCard_', '');
        const rawCode = card.querySelector('.roll-input-code')?.value?.trim() || '';
        const code = rawCode || ('ROLL #' + (idx + 1));
        const rollBadgeCode = generateRollCode(parseInt(id) || (idx + 1), rawCode);
        const headerBadge = card.querySelector('.roll-code-badge');
        if (headerBadge) headerBadge.textContent = rollBadgeCode;

        const color = card.querySelector('.roll-input-color')?.value || '-';
        const pattern = card.querySelector('.roll-input-pattern')?.value || '-';
        const rq = parseInt(card.querySelector('.roll-input-rq')?.value) || 1;
        const weight = parseFloat(card.querySelector('.roll-input-weight')?.value) || 0;
        const price = parseFloat(card.querySelector('.roll-input-price')?.value) || 0;
        const hsnSelect = card.querySelector('.roll-input-hsn');
        const hsn = hsnSelect?.value || '-';

        // Qty == RQ!
        const qty = rq;
        const taxInfo = calculateRollTax(card, rq, price);
        const baseVal = taxInfo.base;
        const taxVal = taxInfo.tax;
        const totalVal = taxInfo.total;
        const gstBadge = taxInfo.badge;

        totalRq += rq;
        totalWeight += weight;
        totalTaxable += baseVal;
        totalTax += taxVal;
        if (color !== '-') colors.add(color.toUpperCase());

        const photoUrl = card.dataset.photoUrl;
        const photoHtml = photoUrl
            ? `<a href="${photoUrl}" target="_blank" title="View Full Roll Photo"><img src="${photoUrl}" class="rounded border shadow-sm" style="width: 36px; height: 36px; object-fit: cover; cursor: pointer;" alt="Roll Photo"></a>`
            : `<i class="bi bi-camera text-muted fs-6" title="No photo uploaded"></i>`;

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${idx + 1}</td>
            <td>${photoHtml}</td>
            <td class="fw-bold font-monospace text-dark">${escapeHtml(code)} <small class="text-muted d-block">${escapeHtml(rollBadgeCode)}</small></td>
            <td class="font-monospace">${hsn}</td>
            <td>${color}</td>
            <td>${pattern}</td>
            <td class="fw-semibold text-primary">${weight.toFixed(2)} kg</td>
            <td>₹${price.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td class="fw-semibold">${qty}</td>
            <td class="fw-semibold">₹${baseVal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td>${gstBadge}</td>
            <td>${taxInfo.taxHtml}</td>
            <td class="table-success fw-bold text-success">₹${totalVal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
        `;
        tbody.appendChild(tr);
    });

    // Update Counts & Badges
    document.getElementById('rollBadgeCount').textContent = totalRolls;
    document.getElementById('rollCountHeader').textContent = totalRolls;
    document.getElementById('overviewRollsCount').textContent = totalRolls;
    document.getElementById('overviewRollsWeight').textContent = totalWeight.toFixed(2);
    document.getElementById('overviewRollsVal').textContent = '₹' + (totalTaxable + totalTax).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // Update Batch Metrics Summary (rollqty and total qty match)
    document.getElementById('metricRolls').textContent = totalRolls + (totalRolls === 1 ? ' Roll' : ' Rolls');
    document.getElementById('metricRq').textContent = totalRq;
    document.getElementById('metricColorsDesigns').textContent = `${colors.size} Colors`;
    document.getElementById('metricWeight').textContent = totalWeight.toFixed(2) + ' kg';
    document.getElementById('metricTotalInclTax').textContent = '₹' + (totalTaxable + totalTax).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    recalcOverallSummary();
}

// ==========================================
// 2. OTHER GARMENT SUPPLIES (IMAGE 2)
// ==========================================
function addOtherRow() {
    otherCounter++;
    document.getElementById('itemsValidationError')?.classList.add('d-none');
    const container = document.getElementById('garmentOtherContainer');
    document.getElementById('noSuppliesPlaceholder').classList.add('d-none');
    const globalTax = getGlobalTaxSettings();

    const tr = document.createElement('tr');
    tr.className = 'other-card';
    tr.id = 'otherCard_' + otherCounter;
    tr.innerHTML = `
        <td class="text-center px-1 fw-bold text-dark font-monospace small">${otherCounter}</td>
        <td class="px-1">
            <input type="hidden" name="garment_other[${otherCounter}][product_no]" class="other-input-code" value="">
            <input type="text" name="garment_other[${otherCounter}][item_name]" class="form-control form-control-sm px-1 other-input-name" placeholder="Item name" value="" required oninput="syncOtherTable()">
        </td>
        <td class="px-1">
            <input type="number" step="1" min="1" name="garment_other[${otherCounter}][quantity]" class="form-control form-control-sm px-1 text-end other-input-qty" placeholder="0" value="" required oninput="syncOtherTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <select name="garment_other[${otherCounter}][unit]" class="form-select form-select-sm px-1 other-input-unit" onchange="onUnitChange(this, ${otherCounter}); syncOtherTable()">
                    ${getUnitOptionsHtml('Pieces')}
                </select>
                <button type="button" class="btn btn-outline-primary px-1" title="Add Unit" onclick="promptAddUnit(${otherCounter})">+</button>
            </div>
        </td>
        <td class="px-1">
            <input type="number" step="0.01" min="<?= $isExchangeBill ? '0' : '0.01' ?>" name="garment_other[${otherCounter}][unit_price]" class="form-control form-control-sm px-1 text-end other-input-price" placeholder="0.00" value="" required oninput="syncOtherTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <input type="text" name="garment_other[${otherCounter}][hsn]" class="form-control form-control-sm px-1 font-monospace other-input-hsn" placeholder="HSN" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} autocomplete="off" oninput="onOtherHsnInput(${otherCounter})" onchange="onOtherHsnChange(${otherCounter})">
                ${isProductAddingForm ? '' : `<button type="button" class="btn btn-outline-primary px-1" title="Add HSN" onclick="promptAddHsn(${otherCounter}, 'other')">+</button>`}
            </div>
            <small class="hsn-rate-note text-muted d-block"></small>
        </td>
        <td class="px-1">
            <input type="hidden" name="garment_other[${otherCounter}][tax_mode]" class="other-input-tax-mode" value="${escapeHtml(globalTax.taxMode)}">
            <input type="hidden" name="garment_other[${otherCounter}][gst]" class="other-input-gst" value="${escapeHtml(globalTax.gstType)}">
            <input type="hidden" name="garment_other[${otherCounter}][tax_input_type]" class="other-input-tax-type" value="${escapeHtml(globalTax.taxInputType)}">
            <span class="badge bg-light text-dark border ${globalTax.gstType === 'Exempted' ? '' : 'd-none'}" id="otherExemptBadge_${otherCounter}">Exempted</span>
            <div class="${globalTax.gstType === 'Exempted' ? 'd-none' : ''} other-gst-dynamic-container" id="otherGstDynamic_${otherCounter}">
                <div class="d-flex gap-1">
                    <div class="flex-fill other-sgst-col" id="otherSgstCol_${otherCounter}">
                        <input type="number" step="0.01" min="0" name="garment_other[${otherCounter}][sgst]" class="form-control form-control-sm px-1 other-input-sgst" value="" placeholder="SGST" title="SGST" oninput="syncOtherTable()">
                    </div>
                    <div class="flex-fill other-cgst-col" id="otherCgstCol_${otherCounter}">
                        <input type="number" step="0.01" min="0" name="garment_other[${otherCounter}][cgst]" class="form-control form-control-sm px-1 other-input-cgst" value="" placeholder="CGST" title="CGST" oninput="syncOtherTable()">
                    </div>
                    <div class="flex-fill d-none other-igst-col" id="otherIgstCol_${otherCounter}">
                        <input type="number" step="0.01" min="0" name="garment_other[${otherCounter}][igst]" class="form-control form-control-sm px-1 other-input-igst" value="" placeholder="IGST" title="IGST" oninput="syncOtherTable()">
                    </div>
                </div>
            </div>
        </td>
        ${isProductAddingForm ? `
        <td class="px-1">
            <input type="date" name="garment_other[${otherCounter}][purchase_date]" class="form-control form-control-sm px-1 other-input-purchase-date" title="Optional Purchase Date">
        </td>
        <td class="px-1">
            <input type="date" name="garment_other[${otherCounter}][expiry_date]" class="form-control form-control-sm px-1 other-input-expiry-date" title="Optional Expiry Date">
        </td>` : ''}
        <td class="text-center px-1">
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" title="Delete Supply" onclick="removeOtherRow(${otherCounter})">
                <i class="bi bi-trash3"></i>
            </button>
        </td>
    `;
    container.appendChild(tr);
    onOtherGstTypeChange(otherCounter);
}

function removeOtherRow(id) {
    const card = document.getElementById('otherCard_' + id);
    if (card) {
        card.remove();
        syncOtherTable();
    }
}

function syncOtherTable() {
    const tbody = document.getElementById('otherSuppliesTableBody');
    tbody.innerHTML = '';

    const cards = document.querySelectorAll('#garmentOtherContainer .other-card');
    document.getElementById('otherBadgeCount').textContent = cards.length;
    document.getElementById('otherItemsCountBadge').textContent = cards.length + ' Items';
    document.getElementById('overviewOtherCount').textContent = cards.length;

    if (cards.length === 0) {
        document.getElementById('noSuppliesPlaceholder').classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="10" class="text-center py-3 text-muted">Add garment supplies to see their purchase details.</td></tr>';
        document.getElementById('overviewOtherVal').textContent = '₹0.00';
        const metricOtherItems = document.getElementById('metricOtherItems');
        const metricOtherQty = document.getElementById('metricOtherQty');
        const metricOtherSubtotal = document.getElementById('metricOtherSubtotal');
        const metricOtherTax = document.getElementById('metricOtherTax');
        const metricOtherTotalInclTax = document.getElementById('metricOtherTotalInclTax');
        if (metricOtherItems) metricOtherItems.textContent = '0 Items';
        if (metricOtherQty) metricOtherQty.textContent = '0';
        if (metricOtherSubtotal) metricOtherSubtotal.textContent = '₹0.00';
        if (metricOtherTax) metricOtherTax.textContent = '₹0.00';
        if (metricOtherTotalInclTax) metricOtherTotalInclTax.textContent = '₹0.00';
        recalcOverallSummary();
        return;
    }

    document.getElementById('noSuppliesPlaceholder').classList.add('d-none');
    let totalOtherQty = 0;
    let totalOtherBase = 0;
    let totalOtherTax = 0;

    cards.forEach(function(card, idx) {
        const name = card.querySelector('.other-input-name')?.value || '-';
        const hsn = card.querySelector('.other-input-hsn')?.value || '-';
        const qty = parseFloat(card.querySelector('.other-input-qty')?.value) || 0;
        const unit = card.querySelector('.other-input-unit')?.value || 'Pieces';
        const price = parseFloat(card.querySelector('.other-input-price')?.value) || 0;

        const taxInfo = calculateItemTax(card, 'other', qty, price);
        totalOtherQty += qty;
        totalOtherBase += taxInfo.base;
        totalOtherTax += taxInfo.tax;

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${idx + 1}</td>
            <td class="fw-semibold text-dark text-start">${name}</td>
            <td class="font-monospace">${hsn}</td>
            <td class="fw-semibold">${qty.toFixed(2)}</td>
            <td><span class="badge bg-light text-dark border">${unit}</span></td>
            <td>₹${price.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td class="fw-semibold">₹${taxInfo.base.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td>${taxInfo.badge}</td>
            <td>${taxInfo.taxHtml}</td>
            <td class="table-success fw-bold text-success">₹${taxInfo.total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
        `;
        tbody.appendChild(tr);
    });

    const otherGrandTotal = totalOtherBase + totalOtherTax;
    const fmtInr = v => '₹' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('overviewOtherVal').textContent = fmtInr(otherGrandTotal);
    const metricOtherItems = document.getElementById('metricOtherItems');
    const metricOtherQty = document.getElementById('metricOtherQty');
    const metricOtherSubtotal = document.getElementById('metricOtherSubtotal');
    const metricOtherTax = document.getElementById('metricOtherTax');
    const metricOtherTotalInclTax = document.getElementById('metricOtherTotalInclTax');
    if (metricOtherItems) metricOtherItems.textContent = cards.length + (cards.length === 1 ? ' Item' : ' Items');
    if (metricOtherQty) metricOtherQty.textContent = Number.isInteger(totalOtherQty) ? String(totalOtherQty) : totalOtherQty.toFixed(2);
    if (metricOtherSubtotal) metricOtherSubtotal.textContent = fmtInr(totalOtherBase);
    if (metricOtherTax) metricOtherTax.textContent = fmtInr(totalOtherTax);
    if (metricOtherTotalInclTax) metricOtherTotalInclTax.textContent = fmtInr(otherGrandTotal);
    recalcOverallSummary();
}

// ==========================================
// 3. FINISHED GOODS LOGIC (IMAGE 3)
// ==========================================
function addFinishedRow() {
    finishedCounter++;
    document.getElementById('itemsValidationError')?.classList.add('d-none');
    const container = document.getElementById('finishedGoodsContainer');
    document.getElementById('noFinishedPlaceholder').classList.add('d-none');

    const div = document.createElement('div');
    div.className = 'finished-card card border mb-3 shadow-sm rounded-3';
    div.id = 'finishedCard_' + finishedCounter;
    const catalogFields = buildProductAddingFields(finishedCounter);
    div.innerHTML = `
        <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-tag text-purple" style="color:#8b5cf6;"></i>
                <span class="fw-bold text-dark font-monospace">GARMENT #${finishedCounter}</span>
                <span class="badge bg-purple-subtle text-purple font-monospace px-2 py-1" style="background:#ede9fe; color:#6d28d9;">FG-0${finishedCounter}</span>
            </div>
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="removeFinishedRow(${finishedCounter})">
                <i class="bi bi-trash3 me-1"></i> Delete
            </button>
        </div>
        <div class="card-body p-3">
            ${isProductAddingForm
                ? `<input type="hidden" name="finished_goods[${finishedCounter}][product]" class="fg-input-product" value="">`
                : `<!-- Row 1: Product, Qty, Unit Price of Supplier Cost -->
            <div class="row g-2 mb-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">Product / Style Name <span class="text-danger">*</span></label>
                    <input type="text" name="finished_goods[${finishedCounter}][product]" class="form-control form-control-sm text-uppercase fg-input-product" placeholder="e.g. RED SHIRT" value="" required oninput="document.querySelectorAll('#finishedCard_${finishedCounter} .fg-variant-row').forEach(row => updateProductAddingVariantRow(${finishedCounter}, parseInt(row.dataset.rowIndex, 10))); syncFinishedTable()">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Qty (Pcs) <span class="text-danger">*</span></label>
                    <input type="number" step="1" min="1" name="finished_goods[${finishedCounter}][quantity]" class="form-control form-control-sm fg-input-qty" placeholder="0" value="" required oninput="syncFinishedTable()">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Unit Price of Supplier Cost (₹) <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text small bg-light text-muted">₹</span>
                        <input type="number" step="0.01" min="0.01" name="finished_goods[${finishedCounter}][supplier_cost]" class="form-control form-control-sm fg-input-cost" placeholder="0.00" value="" required oninput="syncFinishedTable()">
                    </div>
                </div>
            </div>`
            }
            ${catalogFields ? `<div class="fg-new-catalog-fields border rounded-3 bg-light p-3 mb-3" hidden>${catalogFields}</div>` : ''}

            <!-- Row 2: HSN, Tax Mode, GST & Dynamic Fields -->
            <div class="row g-2 align-items-end ${isProductAddingForm ? 'd-none' : ''}">
                <div class="col-md-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">HSN Code</label>
                        <a href="javascript:void(0)" class="text-decoration-none small text-primary fw-semibold" onclick="promptAddHsn(${finishedCounter}, 'finished')">+ Add HSN</a>
                    </div>
                    <input type="text" name="finished_goods[${finishedCounter}][hsn]" class="form-control form-control-sm font-monospace fg-input-hsn" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} ${isProductAddingForm ? 'required' : ''} autocomplete="off" oninput="onFinishedHsnInput(${finishedCounter})" onchange="onFinishedHsnChange(${finishedCounter})">
                    <small class="hsn-rate-note text-muted d-block mt-1"></small>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Tax Mode</label>
                    <select name="finished_goods[${finishedCounter}][tax_mode]" class="form-select form-select-sm fg-input-tax-mode" onchange="syncFinishedTable()">
                        <option value="Exclude GST" selected>Exclude GST</option>
                        <option value="Include GST">Include GST</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">GST</label>
                    <select name="finished_goods[${finishedCounter}][gst]" class="form-select form-select-sm fg-input-gst" onchange="onFinishedGstTypeChange(${finishedCounter})">
                        <option value="Exempted" selected>Exempted</option>
                        <option value="Both (CGST and SGST)">Both (CGST and SGST)</option>
                        <option value="SGST">SGST</option>
                        <option value="CGST">CGST</option>
                        <option value="IGST">IGST</option>
                    </select>
                </div>
                <div class="col-md-5 d-none fg-gst-dynamic-container" id="fgGstDynamic_${finishedCounter}">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Tax Input Type</label>
                            <select name="finished_goods[${finishedCounter}][tax_input_type]" class="form-select form-select-sm fg-input-tax-type" onchange="onFinishedTaxInputTypeChange(${finishedCounter})">
                                <option value="Percentage" selected>Percentage (%)</option>
                                <option value="Amount">Amount (₹)</option>
                            </select>
                        </div>
                        <div class="col-md-4 fg-sgst-col" id="fgSgstCol_${finishedCounter}">
                            <label class="form-label small fw-semibold mb-1 fg-sgst-label">SGST (%)</label>
                            <input type="number" step="0.01" min="0" name="finished_goods[${finishedCounter}][sgst]" class="form-control form-control-sm fg-input-sgst" value="" placeholder="0" oninput="syncFinishedTable()">
                        </div>
                        <div class="col-md-4 fg-cgst-col" id="fgCgstCol_${finishedCounter}">
                            <label class="form-label small fw-semibold mb-1 fg-cgst-label">CGST (%)</label>
                            <input type="number" step="0.01" min="0" name="finished_goods[${finishedCounter}][cgst]" class="form-control form-control-sm fg-input-cgst" value="" placeholder="0" oninput="syncFinishedTable()">
                        </div>
                        <div class="col-md-4 d-none fg-igst-col" id="fgIgstCol_${finishedCounter}">
                            <label class="form-label small fw-semibold mb-1 fg-igst-label">IGST (%)</label>
                            <input type="number" step="0.01" min="0" name="finished_goods[${finishedCounter}][igst]" class="form-control form-control-sm fg-input-igst" value="" placeholder="0" oninput="syncFinishedTable()">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    container.appendChild(div);
    if (isProductAddingForm) {
        initializeProductAddingFinishedRow(finishedCounter);
    }
    syncFinishedTable();
}

function removeFinishedRow(id) {
    const card = document.getElementById('finishedCard_' + id);
    if (card) {
        card.remove();
        syncFinishedTable();
    }
}

function syncFinishedTable() {
    const tbody = document.getElementById('finishedGoodsTableBody');
    tbody.innerHTML = '';

    const cards = document.querySelectorAll('#finishedGoodsContainer .finished-card');
    let lineCount = 0;
    cards.forEach(card => {
        if (isProductAddingForm) {
            const rows = [...card.querySelectorAll('.fg-variant-row')];
            const firstVariantName = rows[0]?.querySelector('.fg-variant-name')?.value?.trim() || '';
            const productHidden = card.querySelector('.fg-input-product');
            if (productHidden) {
                productHidden.value = firstVariantName;
            }
            const totalQuantity = rows.reduce((sum, row) => sum + (parseInt(row.querySelector('.fg-variant-qty')?.value, 10) || 0), 0);
            lineCount += rows.length;
            const totals = card.querySelector('[id^="fgVariantTotals_"]');
            if (totals) totals.textContent = `${rows.length} variants · ${totalQuantity} pcs`;
        } else {
            lineCount++;
        }
    });
    document.getElementById('finishedBadgeCount').textContent = lineCount;
    document.getElementById('finishedItemsCountBadge').textContent = lineCount + ' Items';
    document.getElementById('overviewFinishedCount').textContent = lineCount;

    if (cards.length === 0) {
        document.getElementById('noFinishedPlaceholder').classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-3 text-muted">Add finished goods to see inventory details.</td></tr>';
        document.getElementById('overviewFinishedVal').textContent = '₹0.00';
        const metricFgStyles = document.getElementById('metricFgStyles');
        const metricFgQty = document.getElementById('metricFgQty');
        const metricFgWeight = document.getElementById('metricFgWeight');
        const metricFgSubtotal = document.getElementById('metricFgSubtotal');
        const metricFgTax = document.getElementById('metricFgTax');
        const metricFgTotalInclTax = document.getElementById('metricFgTotalInclTax');
        if (metricFgStyles) metricFgStyles.textContent = '0 Styles';
        if (metricFgQty) metricFgQty.textContent = '0 pcs';
        if (metricFgWeight) metricFgWeight.textContent = '0.00 kg';
        if (metricFgSubtotal) metricFgSubtotal.textContent = '₹0.00';
        if (metricFgTax) metricFgTax.textContent = '₹0.00';
        if (metricFgTotalInclTax) metricFgTotalInclTax.textContent = '₹0.00';
        recalcOverallSummary();
        return;
    }

    document.getElementById('noFinishedPlaceholder').classList.add('d-none');
    let totalFinishedQty = 0;
    let totalFinishedWeight = 0;
    let totalFinishedBase = 0;
    let totalFinishedTax = 0;

    let summaryIndex = 0;
    cards.forEach(function(card) {
        const lines = isProductAddingForm
            ? [...card.querySelectorAll('.fg-variant-row')].map(row => ({
                product: row.querySelector('.fg-variant-name')?.value || '-',
                hsn: row.querySelector('.fg-variant-hsn')?.value || '-',
                qty: parseInt(row.querySelector('.fg-variant-qty')?.value, 10) || 0,
                weight: parseFloat(row.querySelector('.fg-variant-weight')?.value) || 0,
                cost: parseFloat(row.querySelector('.fg-variant-selling')?.value) || 0,
                gstRateField: row.querySelector('.fg-variant-gst-rate')
            }))
            : [{
                product: card.querySelector('.fg-input-product')?.value || '-',
                hsn: card.querySelector('.fg-input-hsn')?.value || '-',
                qty: parseInt(card.querySelector('.fg-input-qty')?.value, 10) || 0,
                weight: 0,
                cost: parseFloat(card.querySelector('.fg-input-cost')?.value) || 0,
                gstRateField: null
            }];

        lines.forEach(line => {
            const taxInfo = calculateItemTax(
                card,
                'fg',
                line.qty,
                line.cost,
                line.gstRateField ? line.gstRateField.value : undefined
            );
            totalFinishedQty += line.qty;
            totalFinishedWeight += (line.qty * (line.weight || 0));
            totalFinishedBase += taxInfo.base;
            totalFinishedTax += taxInfo.tax;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>${++summaryIndex}</td>
                <td class="fw-bold text-dark text-start">${escapeHtml(line.product)}</td>
                <td class="font-monospace">${escapeHtml(line.hsn)}</td>
                <td class="fw-bold">${line.qty}</td>
                <td>₹${line.cost.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                <td>${taxInfo.badge}</td>
                <td>${taxInfo.taxHtml}</td>
                <td class="table-success fw-bold text-success">₹${taxInfo.total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            `;
            tbody.appendChild(tr);
        });
    });

    const fgGrandTotal = totalFinishedBase + totalFinishedTax;
    const fmtInr = v => '₹' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('overviewFinishedVal').textContent = fmtInr(fgGrandTotal);
    const metricFgStyles = document.getElementById('metricFgStyles');
    const metricFgQty = document.getElementById('metricFgQty');
    const metricFgWeight = document.getElementById('metricFgWeight');
    const metricFgSubtotal = document.getElementById('metricFgSubtotal');
    const metricFgTax = document.getElementById('metricFgTax');
    const metricFgTotalInclTax = document.getElementById('metricFgTotalInclTax');
    if (metricFgStyles) {
        const styleLbl = cards.length + (cards.length === 1 ? ' Style' : ' Styles');
        const varLbl = lineCount + (lineCount === 1 ? ' Variant' : ' Variants');
        metricFgStyles.textContent = isProductAddingForm ? `${styleLbl} · ${varLbl}` : styleLbl;
    }
    if (metricFgQty) metricFgQty.textContent = `${totalFinishedQty} pcs`;
    if (metricFgWeight) metricFgWeight.textContent = `${totalFinishedWeight.toFixed(2)} kg`;
    if (metricFgSubtotal) metricFgSubtotal.textContent = fmtInr(totalFinishedBase);
    if (metricFgTax) metricFgTax.textContent = fmtInr(totalFinishedTax);
    if (metricFgTotalInclTax) metricFgTotalInclTax.textContent = fmtInr(fgGrandTotal);
    recalcOverallSummary();
}

// ==========================================
// 4. OVERALL TOTAL RECALCULATION (IMAGE 2 BOTTOM)
// ==========================================
function recalcOverallSummary() {
    let grandBase = 0;
    let grandTax = 0;

    if (!isProductAddingForm) {
        document.querySelectorAll('#simplePurchaseItemsContainer .simple-purchase-card').forEach(function(card) {
            const qty = parseFloat(card.querySelector('.simple-input-qty')?.value) || 0;
            const price = parseFloat(card.querySelector('.simple-input-price')?.value) || 0;
            const taxInfo = calculateItemTax(card, 'simple', qty, price);
            grandBase += taxInfo.base;
            grandTax += taxInfo.tax;
        });
    } else {
        // Rolls (qty == rq)
        document.querySelectorAll('#rollsContainer .roll-card').forEach(function(card) {
            const rq = parseInt(card.querySelector('.roll-input-rq')?.value) || 1;
            const price = parseFloat(card.querySelector('.roll-input-price')?.value) || 0;
            const taxInfo = calculateRollTax(card, rq, price);

            grandBase += taxInfo.base;
            grandTax += taxInfo.tax;
        });

        // Other Garment Supplies
        document.querySelectorAll('#garmentOtherContainer .other-card').forEach(function(card) {
            const qty = parseFloat(card.querySelector('.other-input-qty')?.value) || 0;
            const price = parseFloat(card.querySelector('.other-input-price')?.value) || 0;
            const taxInfo = calculateItemTax(card, 'other', qty, price);

            grandBase += taxInfo.base;
            grandTax += taxInfo.tax;
        });

        // Finished Goods
        document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(function(card) {
            card.querySelectorAll('.fg-variant-row').forEach(row => {
                const qty = parseInt(row.querySelector('.fg-variant-qty')?.value, 10) || 0;
                const cost = parseFloat(row.querySelector('.fg-variant-selling')?.value) || 0;
                const rate = row.querySelector('.fg-variant-gst-rate')?.value ?? '';
                const taxInfo = calculateItemTax(card, 'fg', qty, cost, rate);
                grandBase += taxInfo.base;
                grandTax += taxInfo.tax;
            });
        });
    }

    const grandTotal = grandBase + grandTax;

    document.getElementById('summarySubtotal').textContent = '₹' + grandBase.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('summaryTaxes').textContent = '₹' + grandTax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('summaryTotalPrice').textContent = '₹' + grandTotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// ==========================================
// 4B. SIMPLIFIED PURCHASE BILLING (SINGLE TABLE)
// ==========================================
let simpleItemCounter = 0;

function addSimplePurchaseRow(initialData = null) {
    const container = document.getElementById('simplePurchaseItemsContainer');
    const placeholder = document.getElementById('noSimpleItemsPlaceholder');
    if (!container) return;
    if (placeholder) placeholder.style.display = 'none';

    simpleItemCounter++;
    const id = simpleItemCounter;
    const productType = initialData?.product_type || 'rolls';
    const itemName = initialData?.name || '';
    const qty = initialData?.qty !== undefined && initialData?.qty !== null ? initialData.qty : 1;
    const hasInitialPrice = initialData?.price !== undefined && initialData?.price !== null && Number(initialData.price) > 0;
    const price = hasInitialPrice ? initialData.price : '';
    const hsn = initialData?.hsn || '';
    const globalTax = getGlobalTaxSettings();
    const taxMode = initialData?.tax_mode || globalTax.taxMode;
    const gstType = initialData?.gst_type || globalTax.gstType;
    const taxInputType = initialData?.tax_input_type || globalTax.taxInputType;
    const sgst = parseFloat(initialData?.sgst) || 0;
    const cgst = parseFloat(initialData?.cgst) || 0;
    const igst = parseFloat(initialData?.igst) || 0;

    const tr = document.createElement('tr');
    tr.className = 'simple-purchase-card';
    tr.id = 'simpleCard_' + id;
    tr.innerHTML = `
        <td class="text-center text-muted fw-semibold px-1 simple-row-index">${id}</td>
        <td class="px-1">
            <select class="form-select form-select-sm px-1 simple-input-type" name="purchase_items[${id}][product_type]" required onchange="syncSimplePurchaseTable()">
                <option value="rolls" ${productType === 'rolls' ? 'selected' : ''}>Fabric</option>
                <option value="garment_other" ${productType === 'garment_other' ? 'selected' : ''}>Other Garments Supply</option>
                <option value="finished_goods" ${productType === 'finished_goods' ? 'selected' : ''}>Finished Goods</option>
            </select>
        </td>
        <td class="px-1">
            <input type="text" class="form-control form-control-sm px-2 simple-input-name" name="purchase_items[${id}][name]" value="${escapeHtml(itemName)}" placeholder="Item name" required oninput="syncSimplePurchaseTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <input type="text" class="form-control form-control-sm px-1 font-monospace simple-input-hsn" name="purchase_items[${id}][hsn]" data-hsn-autocomplete data-hsn-type="HSN" autocomplete="off" value="${escapeHtml(hsn)}" placeholder="HSN" ${getHsnInputAttributes(hsn)} oninput="onSimpleHsnInput(${id})" onchange="onSimpleHsnChange(${id})">
                <button type="button" class="btn btn-outline-primary px-1" title="Add New HSN" onclick="promptAddHsn(${id}, 'simple')">+</button>
            </div>
        </td>
        <td class="px-1">
            <input type="number" step="1" min="1" class="form-control form-control-sm px-1 text-end simple-input-qty" name="purchase_items[${id}][qty]" value="${qty}" required oninput="syncSimplePurchaseTable()">
        </td>
        <td class="px-1">
            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm px-1 text-end simple-input-price" name="purchase_items[${id}][price]" value="${price}" placeholder="0.00" required oninput="syncSimplePurchaseTable()">
        </td>
        <td class="px-1">
            <span class="simple-row-gst-rate text-center d-block" aria-label="GST rate">0.00%</span>
            <div class="d-none">
            <input type="hidden" class="simple-input-tax-mode" name="purchase_items[${id}][tax_mode]" value="${escapeHtml(taxMode)}">
            <input type="hidden" class="simple-input-gst" name="purchase_items[${id}][gst]" value="${escapeHtml(gstType)}">
            <input type="hidden" class="simple-input-tax-type" name="purchase_items[${id}][tax_input_type]" value="${escapeHtml(taxInputType)}">
            <span class="badge bg-light text-dark border ${gstType === 'Exempted' ? '' : 'd-none'}" id="simpleExemptBadge_${id}">Exempted</span>
            <div class="d-flex gap-1" id="simpleGstDynamic_${id}" style="display: none;">
                <div class="flex-fill" id="simpleSgstCol_${id}" style="display: none;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm px-1 simple-input-sgst" name="purchase_items[${id}][sgst]" value="${sgst}" placeholder="SGST" title="SGST" oninput="syncSimplePurchaseTable()">
                </div>
                <div class="flex-fill" id="simpleCgstCol_${id}" style="display: none;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm px-1 simple-input-cgst" name="purchase_items[${id}][cgst]" value="${cgst}" placeholder="CGST" title="CGST" oninput="syncSimplePurchaseTable()">
                </div>
                <div class="flex-fill" id="simpleIgstCol_${id}" style="display: none;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm px-1 simple-input-igst" name="purchase_items[${id}][igst]" value="${igst}" placeholder="IGST" title="IGST" oninput="syncSimplePurchaseTable()">
                </div>
            </div>
            </div>
        </td>
        <td class="text-end fw-bold text-success bg-success bg-opacity-10 simple-row-total">₹0.00</td>
        <td class="text-center">
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Row" onclick="removeSimplePurchaseRow(${id})">
                <i class="bi bi-trash3"></i>
            </button>
        </td>
    `;
    container.appendChild(tr);
    onSimpleTaxInputTypeChange(id);
    onSimpleGstTypeChange(id);
}

function removeSimplePurchaseRow(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (card) card.remove();
    const container = document.getElementById('simplePurchaseItemsContainer');
    const placeholder = document.getElementById('noSimpleItemsPlaceholder');
    if (container && placeholder && container.querySelectorAll('.simple-purchase-card').length === 0) {
        placeholder.style.display = 'block';
    }
    syncSimplePurchaseTable();
}

function onSimpleTaxInputTypeChange(id) {
    syncSimplePurchaseTable();
}

function onSimpleGstTypeChange(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (!card) return;
    const gstType = card.querySelector('.simple-input-gst')?.value || 'Exempted';
    const typeCol = document.getElementById('simpleTaxInputTypeCol_' + id);
    const dynRow = document.getElementById('simpleGstDynamic_' + id);
    const sgstCol = document.getElementById('simpleSgstCol_' + id);
    const cgstCol = document.getElementById('simpleCgstCol_' + id);
    const igstCol = document.getElementById('simpleIgstCol_' + id);

    const exemptBadge = document.getElementById('simpleExemptBadge_' + id);
    if (gstType === 'Exempted') {
        if (typeCol) typeCol.style.display = 'none';
        if (dynRow) dynRow.style.display = 'none';
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        if (typeCol) typeCol.style.display = 'block';
        if (dynRow) dynRow.style.display = 'flex';
        if (exemptBadge) exemptBadge.classList.add('d-none');
        if (sgstCol) sgstCol.style.display = (gstType === 'Both (CGST and SGST)' || gstType === 'SGST') ? 'block' : 'none';
        if (cgstCol) cgstCol.style.display = (gstType === 'Both (CGST and SGST)' || gstType === 'CGST') ? 'block' : 'none';
        if (igstCol) igstCol.style.display = (gstType === 'IGST') ? 'block' : 'none';
    }
    syncSimplePurchaseTable();
}

function onSimpleHsnChange(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (!card) return;
    const hsnInput = card.querySelector('.simple-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    applyHsnRateToGstInputs(card, 'simple');
    onSimpleGstTypeChange(id);
}

function onSimpleHsnInput(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (!card) return;
    const hsnInput = card.querySelector('.simple-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'simple');
        onSimpleGstTypeChange(id);
    }
}

function syncSimplePurchaseTable() {
    const countBadge = document.getElementById('simpleItemsCountBadge');
    const rows = document.querySelectorAll('#simplePurchaseItemsContainer .simple-purchase-card');

    if (countBadge) {
        countBadge.textContent = rows.length + (rows.length === 1 ? ' Item' : ' Items');
    }

    rows.forEach((row, idx) => {
        const idxCell = row.querySelector('.simple-row-index');
        if (idxCell) idxCell.textContent = String(idx + 1);

        const qty = parseFloat(row.querySelector('.simple-input-qty')?.value) || 0;
        const price = parseFloat(row.querySelector('.simple-input-price')?.value) || 0;
        const taxInfo = calculateItemTax(row, 'simple', qty, price);
        const gstType = row.querySelector('.simple-input-gst')?.value || 'Exempted';
        const taxInputType = row.querySelector('.simple-input-tax-type')?.value || 'Percentage';
        const gstRateCell = row.querySelector('.simple-row-gst-rate');
        if (gstRateCell) {
            if (gstType === 'Exempted') {
                gstRateCell.textContent = '0.00%';
            } else if (taxInputType !== 'Percentage') {
                gstRateCell.textContent = '—';
            } else {
                const gstRate = ['sgst', 'cgst', 'igst'].reduce((rate, component) => {
                    return rate + (parseFloat(row.querySelector(`.simple-input-${component}`)?.value) || 0);
                }, 0);
                gstRateCell.textContent = gstRate.toFixed(2) + '%';
            }
        }

        const totalCell = row.querySelector('.simple-row-total');
        if (totalCell) totalCell.textContent = '₹' + taxInfo.total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });

    recalcOverallSummary();
}

// ==========================================
// 5. LOAD EXISTING ITEMS ON EDIT
// ==========================================
function getSavedSimpleTaxComponents(item) {
    let sgst = parseFloat(item.sgst) || 0;
    let cgst = parseFloat(item.cgst) || 0;
    let igst = parseFloat(item.igst) || 0;

    if (sgst + cgst + igst > 0) {
        return { sgst, cgst, igst };
    }

    let gstRate = parseFloat(item.gst_rate) || 0;
    if (gstRate <= 0) {
        const base = parseFloat(item.total_price) || 0;
        const tax = parseFloat(item.tax_amount) || 0;
        if (base > 0 && tax > 0) {
            gstRate = Math.round((tax / base) * 10000) / 100;
        }
    }
    gstRate = Math.round(gstRate * 100) / 100;

    switch (item.gst_type) {
        case 'Both (CGST and SGST)':
            sgst = Math.round((gstRate / 2) * 100) / 100;
            cgst = Math.round((gstRate - sgst) * 100) / 100;
            break;
        case 'SGST':
            sgst = gstRate;
            break;
        case 'CGST':
            cgst = gstRate;
            break;
        case 'IGST':
            igst = gstRate;
            break;
    }

    return { sgst, cgst, igst };
}

function getSavedSimpleLinePrice(item) {
    const base = parseFloat(item.total_price) || 0;
    const tax = parseFloat(item.tax_amount) || 0;
    if (base > 0) {
        return item.tax_mode === 'Include GST' ? base + tax : base;
    }

    return (parseFloat(item.qty) || 0) * (parseFloat(item.unit_price) || 0);
}

function loadInitialData() {
    if (!hasPrefillData) return;

    if (!isProductAddingForm) {
        const combined = [];
        if (Array.isArray(existingRolls)) {
            existingRolls.forEach(r => {
                const taxComponents = getSavedSimpleTaxComponents(r);
                combined.push({
                    product_type: 'rolls',
                    name: r.fabric_name || r.item_name || '',
                    qty: parseFloat(r.qty) || 1,
                    price: getSavedSimpleLinePrice(r),
                    hsn: r.hsn_code || '',
                    tax_mode: r.tax_mode || 'Exclude GST',
                    gst_type: r.gst_type || 'Exempted',
                    tax_input_type: 'Percentage',
                    ...taxComponents
                });
            });
        }
        if (Array.isArray(existingOther)) {
            existingOther.forEach(g => {
                const taxComponents = getSavedSimpleTaxComponents(g);
                combined.push({
                    product_type: 'garment_other',
                    name: g.item_name || '',
                    qty: parseFloat(g.qty) || 1,
                    price: getSavedSimpleLinePrice(g),
                    hsn: g.hsn_code || '',
                    tax_mode: g.tax_mode || 'Exclude GST',
                    gst_type: g.gst_type || 'Exempted',
                    tax_input_type: 'Percentage',
                    ...taxComponents
                });
            });
        }
        if (Array.isArray(existingFinished)) {
            existingFinished.forEach(f => {
                const taxComponents = getSavedSimpleTaxComponents(f);
                combined.push({
                    product_type: 'finished_goods',
                    name: f.item_name || '',
                    qty: parseFloat(f.qty) || 1,
                    price: getSavedSimpleLinePrice(f),
                    hsn: f.hsn_code || '',
                    tax_mode: f.tax_mode || 'Exclude GST',
                    gst_type: f.gst_type || 'Exempted',
                    tax_input_type: 'Percentage',
                    ...taxComponents
                });
            });
        }
        if (combined.length > 0) {
            combined.forEach(item => addSimplePurchaseRow(item));
        } else {
            addSimplePurchaseRow();
        }
        return;
    }

    if (Array.isArray(existingRolls) && existingRolls.length > 0) {
        const container = document.getElementById('rollsContainer');
        container.innerHTML = '';
        rollCounter = 0;

        existingRolls.forEach(function(r) {
            addRollRow();
            const row = document.getElementById('rollCard_' + rollCounter);
            if (!row) return;
            const existingPhoto = r.photo_path || '';
            const existingPhotoInput = row.querySelector('input[name$="[existing_photo]"]');
            if (existingPhotoInput) existingPhotoInput.value = existingPhoto;
            if (existingPhoto) {
                const photoUrl = (existingPhoto.startsWith('http://') || existingPhoto.startsWith('https://'))
                    ? existingPhoto
                    : ('<?= \App\Core\Controller::url('/') ?>' + existingPhoto.replace(/^\/+/, ''));
                const existingPhotoName = existingPhoto.split('/').pop() || 'Roll Photo';
                row.dataset.photoUrl = photoUrl;
                row.dataset.photoName = existingPhotoName;
                renderRollPhotoPreviewChip(rollCounter, photoUrl, existingPhotoName);
            }
            if (row.querySelector('.roll-input-code')) row.querySelector('.roll-input-code').value = r.item_code || r.item_name || '';
            if (row.querySelector('.roll-input-color')) row.querySelector('.roll-input-color').value = r.color || '';
            if (row.querySelector('.roll-input-pattern')) row.querySelector('.roll-input-pattern').value = r.pattern || '';
            if (row.querySelector('.roll-input-rq')) row.querySelector('.roll-input-rq').value = parseInt(r.rq_qty || r.qty) || 1;
            if (row.querySelector('.roll-input-weight')) row.querySelector('.roll-input-weight').value = parseFloat(r.net_weight) || '';
            if (row.querySelector('.roll-input-price')) row.querySelector('.roll-input-price').value = parseFloat(r.unit_price) || '';
            const hsnInput = row.querySelector('.roll-input-hsn');
            if (hsnInput) {
                hsnInput.value = r.hsn_code || '';
                setHsnInputMetadata(hsnInput, hsnInput.value);
            }
            if (row.querySelector('.roll-input-tax-mode')) row.querySelector('.roll-input-tax-mode').value = r.tax_mode || 'Exclude GST';
            const gstType = r.gst_type || 'Exempted';
            const gstRate = parseFloat(r.gst_rate) || 0;
            const halfRate = (gstRate / 2).toFixed(2);
            if (row.querySelector('.roll-input-gst')) row.querySelector('.roll-input-gst').value = gstType;
            if (row.querySelector('.roll-input-sgst')) row.querySelector('.roll-input-sgst').value = gstType === 'Both (CGST and SGST)' ? halfRate : (gstType === 'SGST' ? gstRate : 0);
            if (row.querySelector('.roll-input-cgst')) row.querySelector('.roll-input-cgst').value = gstType === 'Both (CGST and SGST)' ? halfRate : (gstType === 'CGST' ? gstRate : 0);
            if (row.querySelector('.roll-input-igst')) row.querySelector('.roll-input-igst').value = gstType === 'IGST' ? gstRate : 0;
            if (row.querySelector('.roll-input-purchase-date')) row.querySelector('.roll-input-purchase-date').value = r.purchase_date ? String(r.purchase_date).slice(0, 10) : '';
            if (row.querySelector('.roll-input-expiry-date')) row.querySelector('.roll-input-expiry-date').value = r.expiry_date ? String(r.expiry_date).slice(0, 10) : '';
            onRollHsnChange(rollCounter);
        });
    }

    if (Array.isArray(existingOther) && existingOther.length > 0) {
        existingOther.forEach(function(g) {
            addOtherRow();
            const card = document.getElementById('otherCard_' + otherCounter);
            if (card) {
                if (card.querySelector('.other-input-code')) card.querySelector('.other-input-code').value = g.item_code || '';
                if (card.querySelector('.other-input-name')) card.querySelector('.other-input-name').value = g.item_name || '';
                const hsnInput = card.querySelector('.other-input-hsn');
                if (hsnInput) {
                    hsnInput.value = g.hsn_code || '';
                    setHsnInputMetadata(hsnInput, hsnInput.value);
                }
                if (card.querySelector('.other-input-qty')) card.querySelector('.other-input-qty').value = parseFloat(g.qty) || 1;
                if (card.querySelector('.other-input-unit')) card.querySelector('.other-input-unit').value = g.unit || 'Pieces';
                if (card.querySelector('.other-input-price')) card.querySelector('.other-input-price').value = parseFloat(g.unit_price) || 0;
                if (card.querySelector('.other-input-tax-mode')) card.querySelector('.other-input-tax-mode').value = g.tax_mode || 'Exclude GST';
                if (card.querySelector('.other-input-gst')) card.querySelector('.other-input-gst').value = g.gst_type || 'Exempted';
                if (card.querySelector('.other-input-tax-type')) card.querySelector('.other-input-tax-type').value = g.tax_input_type || 'Percentage';
                if (card.querySelector('.other-input-sgst')) card.querySelector('.other-input-sgst').value = parseFloat(g.sgst) || 0;
                if (card.querySelector('.other-input-cgst')) card.querySelector('.other-input-cgst').value = parseFloat(g.cgst) || 0;
                if (card.querySelector('.other-input-igst')) card.querySelector('.other-input-igst').value = parseFloat(g.igst) || 0;
                if (card.querySelector('.other-input-purchase-date')) card.querySelector('.other-input-purchase-date').value = g.purchase_date ? String(g.purchase_date).slice(0, 10) : '';
                if (card.querySelector('.other-input-expiry-date')) card.querySelector('.other-input-expiry-date').value = g.expiry_date ? String(g.expiry_date).slice(0, 10) : '';
                onOtherHsnChange(otherCounter);
            }
        });
    }

    if (Array.isArray(existingFinished) && existingFinished.length > 0) {
        if (isProductAddingForm) {
            const groups = new Map();
            existingFinished.forEach(function(item) {
                const styleLabel = String(item.catalog_name || item.catalog_style_name || item.item_name || '').trim().toLowerCase();
                const styleCode = String(item.catalog_style_code || '').trim().toLowerCase();
                const catalogId = parseInt(item.resolved_catalog_id || item.catalog_id || 0, 10) || 0;
                const key = styleLabel
                    ? `name:${styleLabel}`
                    : (styleCode ? `style:${styleCode}` : (catalogId > 0 ? `catalog:${catalogId}` : `item:${item.id}`));
                if (!groups.has(key)) groups.set(key, []);
                groups.get(key).push(item);
            });

            const setSelectValue = function(select, value, label) {
                const selectedValue = String(value || '');
                if (!select || !selectedValue) return;
                if (![...select.options].some(option => option.value === selectedValue)) {
                    select.add(new Option(label || selectedValue, selectedValue));
                }
                select.value = selectedValue;
            };

            groups.forEach(function(items) {
                addFinishedRow();
                const cardId = finishedCounter;
                const card = document.getElementById('finishedCard_' + cardId);
                if (!card) return;

                const styleName = items[0].catalog_name || items[0].catalog_style_name || items[0].item_name || '';
                const productInput = card.querySelector('.fg-input-product');
                if (productInput) productInput.value = styleName;

                const tbody = card.querySelector(`#fgVariantTableBody_${cardId}`);
                if (!tbody) return;
                tbody.innerHTML = '';
                card.dataset.nextVariantRow = '0';

                items.forEach(function(item) {
                    let attributes = {};
                    const rawAttributes = item.variant_attributes;
                    if (typeof rawAttributes === 'string' && rawAttributes !== '') {
                        try {
                            attributes = JSON.parse(rawAttributes) || {};
                        } catch (error) {
                            attributes = {};
                        }
                    } else if (rawAttributes && typeof rawAttributes === 'object') {
                        attributes = rawAttributes;
                    }
                    const normalizedAttributes = {};
                    Object.entries(attributes).forEach(([type, value]) => {
                        normalizedAttributes[String(type).toLowerCase()] = Array.isArray(value)
                            ? value.join(', ')
                            : String(value ?? '');
                    });
                    if (!normalizedAttributes.size) normalizedAttributes.size = item.variant_size || item.specification || '';
                    if (!normalizedAttributes.color) normalizedAttributes.color = item.color || '';

                    const rowIndex = addFinishedVariantRow(cardId, normalizedAttributes);
                    const row = document.getElementById(`fgVariantRow_${cardId}_${rowIndex}`);
                    if (!row) return;

                    const variantName = row.querySelector('.fg-variant-name');
                    if (variantName) {
                        variantName.value = item.variant_name || item.item_name || styleName;
                        variantName.dataset.userEdited = '1';
                    }

                    const categoryName = item.catalog_category_name || (productAddingCategories.find(c => String(c.id) === String(item.resolved_category_id || ''))?.name || '');
                    const subcategoryName = item.catalog_subcategory_name || (productAddingSubcategories.find(s => String(s.id) === String(item.resolved_subcategory_id || ''))?.name || '');
                    const subSubcategoryName = item.catalog_sub_subcategory_name || (productAddingSubSubcategories.find(ss => String(ss.id) === String(item.resolved_sub_subcategory_id || ''))?.name || '');
                    const catInput = row.querySelector('.fg-variant-category');
                    if (catInput) catInput.value = categoryName;
                    const subInput = row.querySelector('.fg-variant-subcategory');
                    if (subInput) subInput.value = subcategoryName;
                    const subSubInput = row.querySelector('.fg-variant-sub-subcategory');
                    if (subSubInput) subSubInput.value = subSubcategoryName;

                    row.querySelectorAll('.fg-variant-attribute').forEach(control => {
                        const type = String(control.dataset.attributeType || '').toLowerCase();
                        const value = normalizedAttributes[type] || '';
                        if (!value) return;
                        if (control.tagName === 'SELECT' && ![...control.options].some(option => option.value === value)) {
                            control.add(new Option(value, value));
                        }
                        control.value = value;
                        if (control.tagName === 'SELECT') control.dataset.previousValue = value;
                    });

                    const setValue = (selector, value) => {
                        const input = row.querySelector(selector);
                        if (input) input.value = value ?? '';
                    };
                    setValue('.fg-variant-weight', item.net_weight || item.variant_weight || '');
                    setValue('.fg-variant-brand-name', item.brand_name || '');
                    setValue('.fg-variant-qty', item.qty);
                    setValue('.fg-variant-hsn', item.hsn_code || '');
                    const hsnInput = row.querySelector('.fg-variant-hsn');
                    if (hsnInput) setHsnInputMetadata(hsnInput, hsnInput.value);
                    setValue('.fg-variant-gst-rate', item.gst_rate || '');
                    setValue('.fg-variant-purchase-cost', item.purchase_cost || item.variant_cost_price || item.cost_price || '');
                    setValue('.fg-variant-mrp', item.mrp || item.variant_mrp || '');
                    setValue('.fg-variant-selling', item.selling_price || item.variant_selling_price || item.unit_price || '');
                    setValue('.fg-variant-purchase-date', item.purchase_date ? String(item.purchase_date).slice(0, 10) : (item.variant_creation_date ? String(item.variant_creation_date).slice(0, 10) : ''));
                    setValue('.fg-variant-expiry-date', item.expiry_date ? String(item.expiry_date).slice(0, 10) : (item.variant_expiry_date ? String(item.variant_expiry_date).slice(0, 10) : ''));
                    setValue('.fg-variant-bill-item-id', item.id);
                    setValue('.fg-variant-tax-mode', item.tax_mode || 'Exclude GST');
                    setValue('.fg-variant-gst-type', item.gst_type || 'Exempted');
                    setValue('.fg-variant-gst-rate-saved', item.gst_rate || '');
                    updateProductAddingVariantRow(cardId, rowIndex);

                    if (String(item.inward_status || '').toLowerCase() === 'completed') {
                        row.dataset.isStocked = '1';
                        row.classList.add('table-light', 'opacity-75');
                        row.querySelectorAll('input').forEach(inp => {
                            if (inp.type !== 'hidden') {
                                inp.readOnly = true;
                                inp.tabIndex = -1;
                                inp.classList.add('bg-light');
                            }
                        });
                        row.querySelectorAll('select').forEach(sel => {
                            sel.style.pointerEvents = 'none';
                            sel.style.backgroundColor = '#e9ecef';
                            sel.tabIndex = -1;
                            sel.setAttribute('aria-disabled', 'true');
                        });
                        row.querySelectorAll('button').forEach(btn => {
                            btn.disabled = true;
                            btn.title = 'Stocked item cannot be modified or removed';
                        });
                        const actionCell = row.lastElementChild;
                        if (actionCell) {
                            actionCell.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;"><i class="bi bi-lock-fill me-1"></i>In Stock</span>';
                        }
                        const cardDelBtn = card.querySelector('.card-header button.btn-outline-danger');
                        if (cardDelBtn) {
                            cardDelBtn.disabled = true;
                            cardDelBtn.title = 'Cannot delete a card containing stocked items';
                        }
                    }
                });
            });
        } else {
            existingFinished.forEach(function(f) {
                addFinishedRow();
                const card = document.getElementById('finishedCard_' + finishedCounter);
                if (card) {
                    if (card.querySelector('.fg-input-product')) card.querySelector('.fg-input-product').value = f.item_name || '';
                    const hsnInput = card.querySelector('.fg-input-hsn');
                    if (hsnInput) {
                        hsnInput.value = f.hsn_code || '';
                        setHsnInputMetadata(hsnInput, hsnInput.value);
                    }
                    if (card.querySelector('.fg-input-qty')) card.querySelector('.fg-input-qty').value = parseInt(f.qty) || 1;
                    if (card.querySelector('.fg-input-cost')) card.querySelector('.fg-input-cost').value = parseFloat(f.unit_price) || 0;
                    if (card.querySelector('.fg-input-mrp')) card.querySelector('.fg-input-mrp').value = parseFloat(f.mrp) || '';
                    if (card.querySelector('.fg-input-selling')) card.querySelector('.fg-input-selling').value = parseFloat(f.selling_price) || '';
                    if (card.querySelector('.fg-input-tax-mode')) card.querySelector('.fg-input-tax-mode').value = f.tax_mode || 'Exclude GST';
                    if (card.querySelector('.fg-input-gst')) card.querySelector('.fg-input-gst').value = f.gst_type || 'Exempted';
                    if (card.querySelector('.fg-input-tax-type')) card.querySelector('.fg-input-tax-type').value = f.tax_input_type || 'Percentage';
                    if (card.querySelector('.fg-input-sgst')) card.querySelector('.fg-input-sgst').value = parseFloat(f.sgst) || 0;
                    if (card.querySelector('.fg-input-cgst')) card.querySelector('.fg-input-cgst').value = parseFloat(f.cgst) || 0;
                    if (card.querySelector('.fg-input-igst')) card.querySelector('.fg-input-igst').value = parseFloat(f.igst) || 0;
                    onFinishedHsnChange(finishedCounter);
                }
            });
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if (isProductAddingForm) {
        if (hasPrefillData) {
            loadInitialData();
        }
        syncRollsTable();
        syncOtherTable();
        syncFinishedTable();
    } else {
        if (hasPrefillData) {
            loadInitialData();
        } else {
            addSimplePurchaseRow();
        }
        syncSimplePurchaseTable();
    }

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
    const bulkStockButton = document.getElementById('productAddingBulkStockButton');
    const bulkStockForm = document.getElementById('productAddingBulkStockForm');
    const selectAllLinesButton = document.getElementById('productAddingSelectAllLines');
    if (bulkLabelForm && bulkStockButton && bulkStockForm) {
        const updateBulkStockButton = function () {
            const selectedItems = Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]:checked'));
            const eligibleItems = selectedItems.filter(function (input) {
                return input.dataset.labelsComplete === '1' && input.dataset.inStock !== '1';
            });
            bulkStockButton.disabled = eligibleItems.length === 0;
            bulkStockButton.title = eligibleItems.length > 0
                ? `Add ${eligibleItems.length} label-complete selected line(s) to stock`
                : 'Select pending lines with complete label coverage';
        };
        if (selectAllLinesButton) {
            selectAllLinesButton.addEventListener('click', function () {
                const allInputs = Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]'));
                const anyUnchecked = allInputs.some(input => !input.checked);
                allInputs.forEach(function (input) {
                    input.checked = anyUnchecked;
                });
                selectAllLinesButton.textContent = anyUnchecked ? 'Deselect all' : 'Select all';
                updateBulkStockButton();
                const feedback = document.getElementById('productAddingBulkLabelFeedback');
                if (feedback) {
                    feedback.textContent = '';
                    feedback.classList.add('d-none');
                }
            });
        }
        bulkLabelForm.addEventListener('change', function (event) {
            if (event.target.matches('input[type="checkbox"][name="item_ids[]"]')) {
                updateBulkStockButton();
                const feedback = document.getElementById('productAddingBulkLabelFeedback');
                if (feedback) {
                    feedback.textContent = '';
                    feedback.classList.add('d-none');
                }
            }
        });
        bulkStockForm.addEventListener('submit', function (event) {
            bulkStockForm.querySelectorAll('input[name="item_ids[]"]').forEach(function (input) {
                input.remove();
            });
            const selectedItems = Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]:checked'));
            const eligibleItems = selectedItems.filter(function (input) {
                return input.dataset.labelsComplete === '1' && input.dataset.inStock !== '1';
            });
            if (eligibleItems.length === 0) {
                event.preventDefault();
                const feedback = document.getElementById('productAddingBulkLabelFeedback');
                if (feedback) {
                    feedback.textContent = 'Select pending lines with complete label coverage before adding stock.';
                    feedback.classList.remove('d-none');
                }
                return;
            }
            eligibleItems.forEach(function (input) {
                const itemId = document.createElement('input');
                itemId.type = 'hidden';
                itemId.name = 'item_ids[]';
                itemId.value = input.value;
                bulkStockForm.appendChild(itemId);
            });
        });
        updateBulkStockButton();
    }

    // Keep validation messages beside the fields that need attention.
    const form = document.getElementById('formPurchaseBill');
    const getFieldLabel = function (input) {
        const fieldColumn = input.closest('.col, [class*="col-"]');
        const label = fieldColumn ? fieldColumn.querySelector('label') : null;
        return (label ? label.textContent : input.name)
            .replace(/\*/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    };
    const showFieldError = function (input) {
        const anchor = input.closest('.input-group') || input;
        let feedback = anchor.nextElementSibling;
        if (!feedback || !feedback.classList.contains('invalid-feedback')) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback purchase-field-feedback';
            anchor.insertAdjacentElement('afterend', feedback);
        }

        const label = getFieldLabel(input);
        if (input.validity.valueMissing) {
            feedback.textContent = `${label} is required.`;
        } else if (input.validity.rangeUnderflow) {
            feedback.textContent = `${label} must be at least ${input.min}.`;
        } else if (input.validity.stepMismatch || input.validity.badInput) {
            feedback.textContent = `Enter a valid ${label.toLowerCase()}.`;
        } else if (input.validity.customError) {
            feedback.textContent = input.validationMessage;
        } else {
            feedback.textContent = `Enter a valid ${label.toLowerCase()}.`;
        }

        input.classList.add('is-invalid');
        feedback.classList.remove('d-none');
        feedback.classList.add('d-block');
    };
    const clearFieldError = function (input) {
        input.classList.remove('is-invalid');
        const anchor = input.closest('.input-group') || input;
        const feedback = anchor.nextElementSibling;
        if (feedback && feedback.classList.contains('invalid-feedback')) {
            feedback.classList.remove('d-block');
            feedback.classList.add('d-none');
        }
    };
    const invoiceInput = form.querySelector('#billSupplierInvoiceNo');
    const supplierInput = form.querySelector('#supplierSelect');
    const invoiceStatus = form.querySelector('#billSupplierInvoiceStatus');
    let invoiceCheckTimer = null;
    let invoiceCheckRequest = 0;
    let invoiceSubmitPending = false;
    let allowSubmitAfterInvoiceCheck = false;
    let matchedPurchaseBill = null;
    const getCurrentProductAddingQty = function () {
        let total = 0;
        form.querySelectorAll('#rollsContainer .roll-card .roll-input-rq').forEach(el => {
            total += parseFloat(el.value) || 0;
        });
        form.querySelectorAll('#garmentOtherContainer .other-card .other-input-qty').forEach(el => {
            total += parseFloat(el.value) || 0;
        });
        form.querySelectorAll('#finishedGoodsContainer .finished-card .fg-variant-qty, #finishedGoodsContainer .finished-card .fg-input-qty').forEach(el => {
            total += parseFloat(el.value) || 0;
        });
        return total;
    };
    const updateProductAddingQtyMismatchAlert = function () {
        if (!isProductAddingForm || !matchedPurchaseBill || !invoiceStatus) return;
        const invQty = parseFloat(matchedPurchaseBill.invoice_qty) || 0;
        const remQty = parseFloat(matchedPurchaseBill.remaining_qty) || 0;
        const sourceLabel = matchedPurchaseBill.source_module === 'product_adding' ? 'Product Adding' : 'Purchase Billing';
        const currentQty = getCurrentProductAddingQty();
        if (currentQty > 0 && Math.abs(currentQty - remQty) > 0.0001) {
            invoiceStatus.textContent = `Qty Mismatch Alert: Product Adding qty (${currentQty}) does not match ${sourceLabel} invoice qty (${remQty}). Saving is still allowed.`;
            invoiceStatus.className = 'form-text small text-warning fw-semibold';
        } else {
            invoiceStatus.textContent = `Matched ${sourceLabel} Invoice #${matchedPurchaseBill.bill_no} (Qty: ${invQty}) — Supplier auto-filled.`;
            invoiceStatus.className = 'form-text small text-info fw-semibold';
        }
    };
    const clearInvoiceError = function () {
        matchedPurchaseBill = null;
        if (invoiceInput) {
            invoiceInput.setCustomValidity('');
            clearFieldError(invoiceInput);
        }
        if (invoiceStatus) {
            invoiceStatus.textContent = '';
            invoiceStatus.className = 'form-text small';
        }
    };
    const checkSupplierInvoiceNumber = async function () {
        if (!invoiceInput || !supplierInput || !invoiceCheckUrl) return false;
        const supplierId = supplierInput.value;
        const invoiceNo = invoiceInput.value.trim();
        if (!invoiceNo) {
            clearInvoiceError();
            return false;
        }

        const requestId = ++invoiceCheckRequest;
        if (invoiceStatus) {
            invoiceStatus.textContent = 'Checking invoice number...';
            invoiceStatus.className = 'form-text small text-muted';
        }
        const requestData = new FormData();
        requestData.append('csrf_token', form.querySelector('input[name="csrf_token"]')?.value || '');
        requestData.append('supplier_id', supplierId);
        requestData.append('supplier_invoice_no', invoiceNo);
        requestData.append('bill_id', form.querySelector('input[name="bill_id"]')?.value || '');
        requestData.append('concern_id', form.querySelector('[name="concern_id"]')?.value || '');
        requestData.append('product_adding_redirect', form.querySelector('[name="product_adding_redirect"]')?.value || '');

        try {
            const response = await fetch(invoiceCheckUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: requestData
            });
            const responseText = await response.text();
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (parseError) {
                console.error('Invoice verification endpoint returned a non-JSON response.', response.status);
                if (requestId !== invoiceCheckRequest) return false;
                clearInvoiceError();
                if (invoiceStatus) {
                    invoiceStatus.textContent = 'Invoice pre-check is unavailable; duplicates will still be checked when saving.';
                    invoiceStatus.className = 'form-text small text-warning';
                }
                return false;
            }
            if (requestId !== invoiceCheckRequest) return false;
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to verify this invoice number.');
            }
            if (result.duplicate) {
                matchedPurchaseBill = null;
                const message = result.message || 'This supplier invoice number has already been recorded for the selected supplier.';
                invoiceInput.setCustomValidity(message);
                showFieldError(invoiceInput);
                if (invoiceStatus) {
                    invoiceStatus.textContent = '';
                    invoiceStatus.className = 'form-text small text-danger';
                    if (result.existing_invoice_edit_url) {
                        invoiceStatus.appendChild(document.createTextNode('An unstocked Purchase Billing invoice exists. '));
                        const editLink = document.createElement('a');
                        editLink.href = result.existing_invoice_edit_url;
                        editLink.className = 'btn btn-sm btn-outline-primary ms-1';
                        editLink.textContent = 'Load existing invoice to edit';
                        invoiceStatus.appendChild(editLink);
                    }
                }
                return true;
            }

            clearInvoiceError();
            if (result.matched_purchase_bill) {
                matchedPurchaseBill = result.matched_purchase_bill;
                if (!isEditMode && !supplierInput.value && matchedPurchaseBill.supplier_id) {
                    supplierInput.value = String(matchedPurchaseBill.supplier_id);
                    const selectedOpt = supplierInput.options[supplierInput.selectedIndex];
                    const searchInput = document.getElementById('supplierSearchInput');
                    if (searchInput && selectedOpt) {
                        searchInput.value = selectedOpt.textContent.trim();
                        searchInput.classList.remove('is-invalid');
                    }
                    supplierInput.setCustomValidity('');
                }
                if (!isEditMode) {
                    const setIfPresent = (selector, val) => {
                        if (!val) return;
                        const el = form.querySelector(selector);
                        if (el) {
                            el.value = val;
                            el.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    };
                    setIfPresent('[name="bill_date"]', matchedPurchaseBill.bill_date);
                    setIfPresent('[name="payment_status"]', matchedPurchaseBill.payment_status);
                    setIfPresent('[name="payment_method"]', matchedPurchaseBill.payment_method);
                    setIfPresent('#globalTaxMode', matchedPurchaseBill.tax_mode);
                    setIfPresent('#globalGstType', matchedPurchaseBill.gst_type);
                    setIfPresent('[name="notes"]', matchedPurchaseBill.notes);
                    if (typeof syncGlobalTaxControlsToAllRows === 'function') {
                        syncGlobalTaxControlsToAllRows();
                    }
                    if (matchedPurchaseBill.has_attachment && attachmentsInput) {
                        attachmentsInput.required = false;
                        attachmentsInput.setCustomValidity('');
                        attachmentsInput.classList.remove('is-invalid');
                    }
                    const matchedAttWrap = document.getElementById('matchedAttachmentsPreview');
                    if (matchedAttWrap) {
                        const atts = Array.isArray(matchedPurchaseBill.attachments) ? matchedPurchaseBill.attachments : [];
                        if (atts.length > 0) {
                            let attHtml = '<span class="d-block text-muted mb-1">Matched invoice attachment(s):</span><div class="d-flex flex-wrap gap-2">';
                            atts.forEach((att, idx) => {
                                const safeUrl = String(att.url || '').replace(/"/g, '&quot;');
                                if (att.is_pdf) {
                                    attHtml += `<a href="${safeUrl}" target="_blank" rel="noopener" class="border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center text-decoration-none text-danger" style="width:68px;" title="Open PDF"><i class="bi bi-file-earmark-pdf fs-4 my-1"></i><span class="text-muted text-truncate w-100 text-center" style="font-size:0.62rem;">PDF #${idx + 1}</span></a>`;
                                } else {
                                    attHtml += `<a href="${safeUrl}" target="_blank" rel="noopener" class="border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center text-decoration-none" style="width:68px;" title="View Attachment ${idx + 1}"><img src="${safeUrl}" alt="Attachment ${idx + 1}" class="rounded-1" style="width:58px;height:44px;object-fit:cover;"><span class="text-muted text-truncate w-100 text-center" style="font-size:0.62rem;">File #${idx + 1}</span></a>`;
                                }
                            });
                            attHtml += '</div>';
                            matchedAttWrap.innerHTML = attHtml;
                            matchedAttWrap.classList.remove('d-none');
                        } else {
                            matchedAttWrap.innerHTML = '';
                            matchedAttWrap.classList.add('d-none');
                        }
                    }
                    if (invoiceStatus) {
                        invoiceStatus.textContent = 'Matched invoice found — supplier, payment, tax & attachment details auto-loaded.';
                        invoiceStatus.className = 'form-text small text-success';
                    }
                }
                updateProductAddingQtyMismatchAlert();
            } else {
                if (attachmentsInput && !hasExistingAttachments) {
                    attachmentsInput.required = true;
                }
                if (invoiceStatus) {
                    invoiceStatus.textContent = 'Invoice number is available.';
                    invoiceStatus.className = 'form-text small text-success';
                }
            }
            return false;
        } catch (error) {
            if (requestId !== invoiceCheckRequest) return false;
            const message = error.message || 'Unable to verify this invoice number. Try again.';
            invoiceInput.setCustomValidity(message);
            showFieldError(invoiceInput);
            if (invoiceStatus) invoiceStatus.textContent = '';
            return true;
        }
    };
    const scheduleSupplierInvoiceCheck = function () {
        clearTimeout(invoiceCheckTimer);
        invoiceCheckRequest++;
        clearInvoiceError();
        if (!invoiceInput?.value.trim()) return;
        invoiceCheckTimer = setTimeout(checkSupplierInvoiceNumber, 300);
    };
    if (invoiceInput && supplierInput) {
        invoiceInput.addEventListener('input', scheduleSupplierInvoiceCheck);
        invoiceInput.addEventListener('blur', function () {
            clearTimeout(invoiceCheckTimer);
            checkSupplierInvoiceNumber();
        });
        supplierInput.addEventListener('change', scheduleSupplierInvoiceCheck);
        if (!isEditMode && !hasPrefillData) {
            const urlParams = new URLSearchParams(window.location.search);
            const prefillInv = (urlParams.get('prefill_invoice') || '').trim();
            const prefillCid = (urlParams.get('prefill_concern_id') || '').trim();
            const prefillSid = (urlParams.get('prefill_supplier_id') || '').trim();
            if (prefillCid && concernInput && !concernInput.value) {
                concernInput.value = prefillCid;
                concernInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (prefillSid && supplierInput && !supplierInput.value) {
                supplierInput.value = prefillSid;
                const selectedOpt = supplierInput.options[supplierInput.selectedIndex];
                const searchInput = document.getElementById('supplierSearchInput');
                if (searchInput && selectedOpt) {
                    searchInput.value = selectedOpt.textContent.trim();
                }
            }
            if (prefillInv && !invoiceInput.value) {
                invoiceInput.value = prefillInv;
                checkSupplierInvoiceNumber();
            }
        }
        if (isProductAddingForm) {
            const syncQtyAlertIfMatched = function (event) {
                if (event.target && event.target.matches('.roll-input-rq, .other-input-qty, .fg-variant-qty, .fg-input-qty')) {
                    updateProductAddingQtyMismatchAlert();
                }
            };
            form.addEventListener('input', syncQtyAlertIfMatched);
            form.addEventListener('change', syncQtyAlertIfMatched);
        }

        form.addEventListener('submit', function (event) {
            if (allowSubmitAfterInvoiceCheck) {
                allowSubmitAfterInvoiceCheck = false;
                return;
            }
            if (supplierInput && !supplierInput.value) {
                event.preventDefault();
                event.stopPropagation();
                supplierInput.setCustomValidity('Please choose a supplier.');
                showFieldError(supplierInput);
                const searchInput = document.getElementById('supplierSearchInput');
                if (searchInput) {
                    searchInput.classList.add('is-invalid');
                    searchInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    searchInput.focus();
                }
                form.classList.add('was-validated');
                return;
            } else if (supplierInput) {
                supplierInput.setCustomValidity('');
                document.getElementById('supplierSearchInput')?.classList.remove('is-invalid');
            }
            event.preventDefault();
            if (invoiceSubmitPending) return;
            invoiceSubmitPending = true;
            clearTimeout(invoiceCheckTimer);
            checkSupplierInvoiceNumber().then(function (isDuplicate) {
                if (isDuplicate) {
                    invoiceInput.focus();
                    return;
                }
                allowSubmitAfterInvoiceCheck = true;
                if (event.submitter) {
                    form.requestSubmit(event.submitter);
                } else {
                    form.requestSubmit();
                }
            }).finally(function () {
                invoiceSubmitPending = false;
            });
        }, true);
    }
    const attachmentsInput = form.querySelector('input[name="attachments[]"]');
    const attachmentsPreview = document.getElementById('billAttachmentsPreview');
    const hasExistingAttachments = <?= (!empty($existingAttachments)) ? 'true' : 'false' ?>;

    const openAttachmentLightbox = function (src, title) {
        let modalEl = document.getElementById('billAttachmentLightboxModal');
        if (!modalEl) {
            modalEl = document.createElement('div');
            modalEl.id = 'billAttachmentLightboxModal';
            modalEl.className = 'modal fade';
            modalEl.tabIndex = -1;
            modalEl.innerHTML = `
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg">
                        <div class="modal-header py-2 px-3">
                            <h6 class="modal-title fw-bold text-truncate" id="billAttachmentLightboxTitle"></h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-center bg-light p-3">
                            <img id="billAttachmentLightboxImg" src="" alt="Preview" class="img-fluid rounded border shadow-sm" style="max-height:75vh;">
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modalEl);
        }
        const titleEl = document.getElementById('billAttachmentLightboxTitle');
        const imgEl = document.getElementById('billAttachmentLightboxImg');
        if (titleEl) titleEl.textContent = title || 'Attachment Preview';
        if (imgEl) imgEl.src = src;
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    const renderAttachmentsPreview = function () {
        if (!attachmentsInput || !attachmentsPreview) return;
        const files = Array.from(attachmentsInput.files || []);
        attachmentsPreview.innerHTML = '';
        if (files.length === 0) {
            attachmentsPreview.classList.add('d-none');
            return;
        }
        attachmentsPreview.classList.remove('d-none');

        files.forEach(function (file, idx) {
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            const isPdf = ext === 'pdf' || file.type === 'application/pdf';
            const card = document.createElement('div');
            card.className = 'position-relative border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center';
            card.style.width = '68px';

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn btn-danger p-0 position-absolute top-0 end-0 d-flex align-items-center justify-content-center rounded-circle';
            removeBtn.style.cssText = 'width:16px;height:16px;font-size:10px;transform:translate(35%,-35%);z-index:2;';
            removeBtn.title = 'Remove file';
            removeBtn.innerHTML = '&times;';
            removeBtn.addEventListener('click', function () {
                const dt = new DataTransfer();
                Array.from(attachmentsInput.files || []).forEach(function (f, i) {
                    if (i !== idx) dt.items.add(f);
                });
                attachmentsInput.files = dt.files;
                validateAttachments();
                renderAttachmentsPreview();
            });
            card.appendChild(removeBtn);

            if (isPdf) {
                const pdfUrl = URL.createObjectURL(file);
                const link = document.createElement('a');
                link.href = pdfUrl;
                link.target = '_blank';
                link.rel = 'noopener';
                link.className = 'd-flex flex-column align-items-center justify-content-center text-decoration-none text-danger';
                link.style.cssText = 'width:58px;height:44px;';
                link.innerHTML = '<i class="bi bi-file-earmark-pdf fs-4"></i>';
                card.appendChild(link);
            } else {
                const imgUrl = URL.createObjectURL(file);
                const img = document.createElement('img');
                img.src = imgUrl;
                img.alt = file.name;
                img.className = 'rounded-1';
                img.style.cssText = 'width:58px;height:44px;object-fit:cover;cursor:pointer;';
                img.title = 'Click to preview: ' + file.name;
                img.addEventListener('click', function () {
                    openAttachmentLightbox(imgUrl, file.name);
                });
                card.appendChild(img);
            }

            const label = document.createElement('div');
            label.className = 'text-muted text-truncate w-100 text-center mt-0.5';
            label.style.fontSize = '0.62rem';
            label.title = file.name;
            label.textContent = file.name;
            card.appendChild(label);

            attachmentsPreview.appendChild(card);
        });
    };

    const validateAttachments = function (showInline = false) {
        if (!attachmentsInput) return true;

        const allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'pdf'];
        const allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/heif', 'image/heic'];
        const allowedMimeTypes = {
            jpg: allowedImageMimes,
            jpeg: allowedImageMimes,
            png: allowedImageMimes,
            webp: allowedImageMimes,
            avif: allowedImageMimes,
            pdf: ['application/pdf', 'application/x-pdf']
        };
        const selectedFiles = Array.from(attachmentsInput.files || []);
        const hasMatchedAttachment = !!(matchedPurchaseBill && matchedPurchaseBill.has_attachment);
        if (selectedFiles.length === 0 && !hasExistingAttachments && !hasMatchedAttachment) {
            const msg = 'Please upload at least one tax invoice / bill attachment file.';
            attachmentsInput.setCustomValidity(msg);
            if (showInline) {
                showFieldError(attachmentsInput);
            }
            return false;
        }
        const invalidType = selectedFiles.some(function (file) {
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!allowedExtensions.includes(ext)) return true;
            if (file.type && !allowedMimeTypes[ext].includes(file.type.toLowerCase())) return true;
            return false;
        });
        const oversizedFile = selectedFiles.some(function (file) {
            return file.size <= 0 || file.size > 5 * 1024 * 1024;
        });

        const msg = invalidType
            ? 'Attachments must be JPG, PNG, WEBP, AVIF, or PDF files.'
            : (oversizedFile ? 'Each attachment must be no larger than 5 MB.' : '');

        attachmentsInput.setCustomValidity(msg);
        if (msg) {
            if (showInline) {
                showFieldError(attachmentsInput);
            }
            return false;
        }
        clearFieldError(attachmentsInput);
        return true;
    };

    const compressAttachmentImage = function (file) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ext === 'pdf' || ext === 'avif' || file.size <= 350 * 1024 || typeof createImageBitmap !== 'function') {
            return Promise.resolve(file);
        }
        return createImageBitmap(file).then(function (bitmap) {
            const maxDim = 1920;
            let width = bitmap.width;
            let height = bitmap.height;
            if (width > maxDim || height > maxDim) {
                const ratio = Math.min(maxDim / width, maxDim / height);
                width = Math.max(1, Math.round(width * ratio));
                height = Math.max(1, Math.round(height * ratio));
            }
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                bitmap.close?.();
                return file;
            }
            ctx.drawImage(bitmap, 0, 0, width, height);
            bitmap.close?.();
            return new Promise(function (resolve) {
                canvas.toBlob(function (blob) {
                    if (!blob || blob.size >= file.size) {
                        resolve(file);
                        return;
                    }
                    const baseName = file.name.replace(/\.[^.]+$/, '') || 'attachment';
                    resolve(new File([blob], baseName + '.webp', { type: 'image/webp', lastModified: Date.now() }));
                }, 'image/webp', 0.82);
            });
        }).catch(function () {
            return file;
        });
    };

    if (attachmentsInput) {
        attachmentsInput.addEventListener('change', async function () {
            const isValid = validateAttachments(true);
            if (!isValid && Array.from(attachmentsInput.files || []).length > 0) {
                if (attachmentsPreview) {
                    attachmentsPreview.innerHTML = '';
                    attachmentsPreview.classList.add('d-none');
                }
                return;
            }
            const selected = Array.from(attachmentsInput.files || []);
            if (selected.length > 0 && typeof DataTransfer !== 'undefined') {
                const optimized = await Promise.all(selected.map(compressAttachmentImage));
                const dt = new DataTransfer();
                optimized.forEach(function (f) { dt.items.add(f); });
                attachmentsInput.files = dt.files;
                validateAttachments(false);
            }
            renderAttachmentsPreview();
        });
    }

    form.addEventListener('submit', function (event) {
        if (supplierInput && !supplierInput.value) {
            supplierInput.setCustomValidity('Please choose a supplier.');
        } else if (supplierInput) {
            supplierInput.setCustomValidity('');
            document.getElementById('supplierSearchInput')?.classList.remove('is-invalid');
        }
        validateAttachments();
        if (isProductAddingForm) {
            if (!validateAllProductAddingHierarchyRows(true)) {
                event.preventDefault();
                event.stopPropagation();
                form.classList.add('was-validated');
                return;
            }
            form.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(function (card) {
                card.querySelectorAll('.fg-variant-row').forEach(row => {
                    updateProductAddingVariantRow(parseInt(card.id.replace('finishedCard_', ''), 10), parseInt(row.dataset.rowIndex, 10));
                });
            });
            if (matchedPurchaseBill && invoiceInput) {
                updateProductAddingQtyMismatchAlert();
            }
        }
        const invalidFields = Array.from(form.elements).filter(function (control) {
            return control.willValidate && !control.checkValidity();
        });
        const hasItem = isProductAddingForm
            ? form.querySelector('.roll-card, .other-card, .finished-card')
            : form.querySelector('.simple-purchase-card');
        const itemsError = document.getElementById('itemsValidationError');

        invalidFields.forEach(showFieldError);

        if (!hasItem && itemsError) {
            itemsError.classList.remove('d-none');
        } else if (itemsError) {
            itemsError.classList.add('d-none');
        }

        if (invalidFields.length > 0 || !hasItem) {
            event.preventDefault();
            event.stopPropagation();
            if (invalidFields.length > 0 && itemsError) {
                const missingLabels = invalidFields
                    .map(getFieldLabel)
                    .filter(Boolean)
                    .filter((v, i, a) => a.indexOf(v) === i);
                if (missingLabels.length > 0) {
                    itemsError.textContent = 'Please check required field(s): ' + missingLabels.join(', ');
                    itemsError.classList.remove('d-none');
                }
            }
            const firstInvalid = invalidFields[0];
            if (firstInvalid) {
                const pane = firstInvalid.closest('.tab-pane');
                if (pane && pane.id === 'paneRolls') document.getElementById('tabRollsBtn')?.click();
                if (pane && pane.id === 'paneOther') document.getElementById('tabOtherBtn')?.click();
                if (pane && pane.id === 'paneFinished') document.getElementById('tabFinishedBtn')?.click();
                const focusTarget = (firstInvalid === supplierInput)
                    ? (document.getElementById('supplierSearchInput') || firstInvalid)
                    : firstInvalid;
                if (firstInvalid === supplierInput && focusTarget) {
                    focusTarget.classList.add('is-invalid');
                }
                setTimeout(() => {
                    focusTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    focusTarget.focus();
                }, 150);
            }
        }
        form.classList.add('was-validated');
    }, false);

    form.addEventListener('input', function (event) {
        const input = event.target;
        if (input && typeof input.checkValidity === 'function' && input.checkValidity()) {
            clearFieldError(input);
        }
    });
    form.addEventListener('change', function (event) {
        const input = event.target;
        if (input === attachmentsInput) validateAttachments();
        if (input && typeof input.checkValidity === 'function' && input.checkValidity()) {
            clearFieldError(input);
        }
    });
});
</script>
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

            pendingLabelForm.querySelectorAll('[data-generated-label-count]').forEach(function (input) {
                input.remove();
            });
            pendingLabelForm.querySelectorAll('[data-generated-label-item-id]').forEach(function (input) {
                input.remove();
            });
            pendingLabelForm.querySelectorAll('[data-generated-label-brand]').forEach(function (input) {
                input.remove();
            });
            if (brandInput && brandInput.value.trim() !== '') {
                const hiddenBrand = document.createElement('input');
                hiddenBrand.type = 'hidden';
                hiddenBrand.name = 'brand_name';
                hiddenBrand.value = brandInput.value.trim();
                hiddenBrand.dataset.generatedLabelBrand = '1';
                pendingLabelForm.appendChild(hiddenBrand);
            }
            inputs.forEach(function (input) {
                const itemId = input.dataset.labelCountItemId;
                const hiddenItemId = document.createElement('input');
                hiddenItemId.type = 'hidden';
                hiddenItemId.name = 'item_ids[]';
                hiddenItemId.value = itemId;
                hiddenItemId.dataset.generatedLabelItemId = '1';
                pendingLabelForm.appendChild(hiddenItemId);

                const hiddenCount = document.createElement('input');
                hiddenCount.type = 'hidden';
                hiddenCount.name = `label_counts[${itemId}]`;
                hiddenCount.value = input.value;
                hiddenCount.dataset.generatedLabelCount = '1';
                pendingLabelForm.appendChild(hiddenCount);

                const brandSel = countRows.querySelector(`[data-label-brand-item-id="${itemId}"]`);
                const itemBrandVal = (brandSel && brandSel.value.trim() !== '') ? brandSel.value.trim() : (brandInput ? brandInput.value.trim() : '');
                if (itemBrandVal !== '') {
                    const hiddenRowBrand = document.createElement('input');
                    hiddenRowBrand.type = 'hidden';
                    hiddenRowBrand.name = `brand_names[${itemId}]`;
                    hiddenRowBrand.value = itemBrandVal;
                    hiddenRowBrand.dataset.generatedLabelBrand = '1';
                    pendingLabelForm.appendChild(hiddenRowBrand);
                }
            });

            if (confirmCountsButton && typeof confirmCountsButton.blur === 'function') {
                confirmCountsButton.blur();
            }
            const modal = getCountModal();
            if (modal) modal.hide();
            pendingLabelForm.submit();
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
