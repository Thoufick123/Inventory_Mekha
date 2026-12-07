<?php
$returnTotal = 0.0;
$exchangeTotal = 0.0;
foreach ($items as $item) {
    if (($item['direction'] ?? '') === 'IN') {
        $returnTotal += (float)$item['total_amount'];
    } else {
        $exchangeTotal += (float)$item['total_amount'];
    }
}
$refundAmount = (float)($return['refund_amount'] ?? 0);
$extraCharge = (float)($return['extra_charge'] ?? 0);
$settlementAmount = $refundAmount > 0 ? $refundAmount : $extraCharge;
$settlementLabel = $refundAmount > 0 ? 'Refunded to Customer' : ($extraCharge > 0 ? 'Additional Amount Collected' : 'Settlement Balance');
?>
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-3">
            <a href="<?= \App\Core\Controller::url('/production/returns') ?>" class="btn btn-outline-secondary btn-sm" aria-label="Back to returns">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <h4 class="fw-bold mb-0 text-dark">Return / Exchange Invoice</h4>
                <small class="text-muted">RMA <?= htmlspecialchars($return['return_no']) ?> · <?= htmlspecialchars($return['status']) ?></small>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= \App\Core\Controller::url('/production/returns/print/' . (int)$return['id'] . '?format=a4') ?>" target="_blank" class="btn btn-outline-primary">
                <i class="bi bi-file-earmark-text me-1"></i> A4 Invoice
            </a>
            <a href="<?= \App\Core\Controller::url('/production/returns/print/' . (int)$return['id'] . '?format=pos') ?>" target="_blank" class="btn btn-primary">
                <i class="bi bi-receipt me-1"></i> POS Format
            </a>
            <?php if ($return['status'] !== 'CANCELLED' && \App\Core\Auth::can('return_exchange', 'delete')): ?>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalCancelRma">
                    <i class="bi bi-x-circle me-1"></i> Cancel / Reverse
                </button>
            <?php endif; ?>
        </div>
    </div>

    <main class="rma-pos-receipt mx-auto">
        <header class="rma-pos-header">
            <?php if (!empty($return['concern_logo'])): ?>
                <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($return['concern_logo'])) ?>" alt="<?= htmlspecialchars($return['concern_name'] ?? 'Logo') ?>">
            <?php endif; ?>
            <h5><?= htmlspecialchars($return['concern_name'] ?? 'GRM Inventory') ?></h5>
            <?php if (!empty($return['concern_address'])): ?><div><?= nl2br(htmlspecialchars($return['concern_address'])) ?></div><?php endif; ?>
            <?php if (!empty($return['concern_phone'])): ?><div>Phone: <?= htmlspecialchars($return['concern_phone']) ?></div><?php endif; ?>
            <?php if (!empty($return['concern_gstin'])): ?><div>GSTIN: <?= htmlspecialchars($return['concern_gstin']) ?></div><?php endif; ?>
            <div class="rma-pos-title">RETURN / EXCHANGE NOTE</div>
            <span class="badge <?= $return['status'] === 'CANCELLED' ? 'bg-danger' : 'bg-success' ?>"><?= htmlspecialchars($return['status']) ?></span>
        </header>

        <section class="rma-pos-meta">
            <div><strong>RMA No:</strong><span><?= htmlspecialchars($return['return_no']) ?></span></div>
            <div><strong>Date:</strong><span><?= htmlspecialchars(date('d M Y', strtotime($return['return_date']))) ?></span></div>
            <div><strong>Original Invoice:</strong><span><?= htmlspecialchars($return['invoice_no'] ?: '-') ?></span></div>
            <div class="rma-pos-customer"><strong>Customer</strong></div>
            <div><span><?= htmlspecialchars($return['customer_name'] ?: 'Retail Walk-in') ?></span></div>
            <div><span><?= htmlspecialchars($return['customer_phone'] ?: '-') ?></span></div>
        </section>

        <section class="rma-pos-items-section">
            <h6>RMA Item Details</h6>
            <table class="rma-pos-items">
                <thead>
                    <tr><th>Item</th><th class="number">Qty</th><th class="number">Amount</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php $isReturned = ($item['direction'] ?? '') === 'IN'; ?>
                        <tr class="<?= $isReturned ? 'returned' : 'replacement' ?>">
                            <td>
                                <span class="rma-item-label <?= $isReturned ? 'returned-label' : 'replacement-label' ?>">
                                    <?= $isReturned ? 'RETURNED PRODUCT' : 'NEW PRODUCT / REPLACEMENT' ?>
                                </span>
                                <strong class="rma-item-name"><?= htmlspecialchars($item['variant_name']) ?></strong>
                                <small>Product Code: <?= htmlspecialchars($item['product_code']) ?> · Size: <?= htmlspecialchars($item['size'] ?: 'Standard') ?></small>
                                <?php if ($isReturned): ?>
                                    <small>Condition: <?= htmlspecialchars($item['condition_state'] ?: 'Good') ?> · <?= htmlspecialchars($item['restock_action'] ?: 'Received') ?></small>
                                <?php endif; ?>
                                <?php if (!empty($item['scanned_code_display'])): ?>
                                    <small class="rma-scanned-code">Scanned codes: <?= htmlspecialchars($item['scanned_code_display']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="number"><?= number_format((float)$item['qty'], 2) ?></td>
                            <td class="number">₹<?= number_format((float)$item['total_amount'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$items): ?>
                        <tr><td colspan="3" class="text-center text-muted">No items recorded.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <section class="rma-pos-summary">
            <h6>Settlement & Payment</h6>
            <div><span>Returned Products:</span><span>₹<?= number_format($returnTotal, 2) ?></span></div>
            <div><span>New Replacement Products:</span><span>₹<?= number_format($exchangeTotal, 2) ?></span></div>
            <div><span>Settlement Mode:</span><span><?= htmlspecialchars($return['settlement_mode'] ?: 'Credit Note') ?></span></div>
            <?php if (!empty($return['settlement_reference'])): ?>
                <div><span>Reference:</span><span><?= htmlspecialchars($return['settlement_reference']) ?></span></div>
            <?php endif; ?>
            <div class="rma-pos-settlement <?= $refundAmount > 0 ? 'refund' : 'collection' ?>">
                <strong><?= htmlspecialchars($settlementLabel) ?>:</strong>
                <strong>₹<?= number_format($settlementAmount, 2) ?></strong>
            </div>
        </section>

        <?php if (!empty($return['reason'])): ?>
            <section class="rma-pos-reason"><strong>Reason:</strong> <?= nl2br(htmlspecialchars($return['reason'])) ?></section>
        <?php endif; ?>
        <?php if (!empty($return['cancel_reason'])): ?>
            <section class="rma-pos-reason cancelled"><strong>Cancellation Reason:</strong> <?= nl2br(htmlspecialchars($return['cancel_reason'])) ?></section>
        <?php endif; ?>
        <footer class="rma-pos-footer">Processed by <?= htmlspecialchars($return['user_name'] ?? 'System') ?></footer>
    </main>
</div>

<style>
.rma-pos-receipt {
    width: min(100%, 520px);
    padding: 22px 24px;
    color: #111827;
    background: #fff;
    border: 1px solid #dbe2ea;
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(15, 23, 42, .08);
    font: 13px/1.45 Arial, sans-serif;
}
.rma-pos-header { text-align: center; border-bottom: 1px dashed #64748b; padding-bottom: 12px; }
.rma-pos-header img { max-width: 140px; max-height: 56px; object-fit: contain; margin-bottom: 5px; }
.rma-pos-header h5 { margin: 0 0 4px; font-size: 17px; font-weight: 700; }
.rma-pos-header > div:not(.rma-pos-title) { font-size: 11px; }
.rma-pos-title { margin: 8px 0 5px; font-size: 14px; font-weight: 800; letter-spacing: .04em; }
.rma-pos-meta { padding: 10px 0; border-bottom: 1px dashed #64748b; font-size: 12px; }
.rma-pos-meta > div { display: flex; justify-content: space-between; gap: 8px; }
.rma-pos-meta > div span { text-align: right; overflow-wrap: anywhere; }
.rma-pos-meta .rma-pos-customer { margin-top: 5px; }
.rma-pos-items-section h6 { margin: 12px 0 4px; font-size: 12px; font-weight: 800; text-transform: uppercase; }
.rma-pos-items { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 11px; }
.rma-pos-items th, .rma-pos-items td { padding: 7px 3px; border-bottom: 1px dashed #94a3b8; vertical-align: top; }
.rma-pos-items th { text-align: left; color: #475569; }
.rma-pos-items th:first-child, .rma-pos-items td:first-child { width: 62%; }
.rma-pos-items th.number, .rma-pos-items td.number { width: 19%; text-align: right; white-space: nowrap; }
.rma-item-label { display: inline-block; margin-bottom: 3px; border-radius: 3px; padding: 2px 5px; font-size: 9px; font-weight: 800; letter-spacing: .03em; }
.returned-label { color: #b91c1c; background: #fee2e2; border: 1px solid #fecaca; }
.replacement-label { color: #047857; background: #d1fae5; border: 1px solid #a7f3d0; }
.rma-item-name, .rma-pos-items small { display: block; overflow-wrap: anywhere; }
.rma-pos-items small { margin-top: 2px; color: #475569; font-size: 10px; }
.rma-pos-items .rma-scanned-code { color: var(--primary); font-family: monospace; }
.rma-pos-summary { border-top: 1px dashed #111827; padding-top: 8px; font-size: 11px; }
.rma-pos-summary h6 { margin: 8px 0 4px; font-size: 12px; font-weight: 800; text-transform: uppercase; }
.rma-pos-summary > div { display: flex; justify-content: space-between; gap: 8px; margin: 3px 0; }
.rma-pos-summary > div span:last-child { text-align: right; overflow-wrap: anywhere; }
.rma-pos-settlement { margin-top: 8px !important; padding-top: 7px; border-top: 1px solid #111827; font-size: 12px; }
.rma-pos-settlement.refund { color: #b91c1c; }
.rma-pos-settlement.collection { color: #047857; }
.rma-pos-reason { margin-top: 9px; padding-top: 7px; border-top: 1px dashed #64748b; overflow-wrap: anywhere; font-size: 11px; }
.rma-pos-reason.cancelled { color: #b91c1c; }
.rma-pos-footer { margin-top: 10px; padding-top: 7px; border-top: 1px dashed #64748b; text-align: center; color: #64748b; font-size: 10px; }
@media (max-width: 575.98px) { .rma-pos-receipt { padding: 16px 14px; border-radius: 8px; } }
</style>

<!-- Cancel RMA Modal -->
<div class="modal fade" id="modalCancelRma" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="<?= \App\Core\Controller::url('/production/returns/cancel') ?>" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $return['id'] ?>">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle me-2"></i>Cancel & Reverse RMA</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body py-3">
                <p class="text-secondary small mb-3">
                    Cancelling this RMA reverses the recorded stock movements, including returned, rework, quarantined, and exchange items. The RMA remains in the audit history as cancelled.
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">Cancellation Reason</label>
                    <textarea name="cancel_reason" rows="3" class="form-control" placeholder="Mistaken transaction, returned item withdrawn by customer..." required></textarea>
                </div>

            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep Active</button>
                <button type="submit" class="btn btn-danger px-4 fw-semibold">Confirm Reverse</button>
            </div>
        </form>
    </div>
</div>
