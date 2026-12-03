<?php
$isPosFormat = ($format ?? 'a4') === 'pos';
$returnTotal = 0.0;
$exchangeTotal = 0.0;
foreach ($items as $item) {
    if (($item['direction'] ?? '') === 'IN') {
        $returnTotal += (float)$item['total_amount'];
    } else {
        $exchangeTotal += (float)$item['total_amount'];
    }
}
$settlementAmount = (float)($return['refund_amount'] ?? 0) > 0
    ? (float)$return['refund_amount']
    : (float)($return['extra_charge'] ?? 0);
$settlementLabel = (float)($return['refund_amount'] ?? 0) > 0
    ? 'Refund Due'
    : ((float)($return['extra_charge'] ?? 0) > 0 ? 'Additional Collection' : 'Settlement Balance');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($isPosFormat ? 'POS Return Receipt' : 'Return / Exchange Invoice') ?> - <?= htmlspecialchars($return['return_no']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; font-family: Arial, sans-serif; }
        .no-print { margin: 12px auto; max-width: 190mm; display: flex; justify-content: flex-end; gap: 8px; }
        .no-print a, .no-print button { border: 1px solid #cbd5e1; border-radius: 4px; padding: 7px 12px; background: #fff; color: #1d4ed8; text-decoration: none; cursor: pointer; font-weight: 600; }
        .no-print .active { background: #1d4ed8; color: #fff; }
        .invoice { width: 100%; max-width: 190mm; margin: 0 auto; padding: 8mm 0; font-size: 10pt; }
        .invoice-header { display: flex; justify-content: space-between; gap: 20px; border-bottom: 2px solid #222; padding-bottom: 12px; margin-bottom: 16px; }
        .company { display: flex; align-items: flex-start; gap: 10px; }
        .company img { max-width: 100px; max-height: 55px; object-fit: contain; }
        .company h1 { font-size: 18pt; margin: 0 0 4px; }
        .company-details, .document-meta { font-size: 9pt; line-height: 1.45; }
        .document-meta { text-align: right; }
        .document-meta h2 { font-size: 16pt; margin: 0 0 6px; }
        .invoice-parties { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; }
        .party-card { border: 1px solid #cbd5e1; padding: 10px; min-height: 92px; }
        .party-card h3 { font-size: 9pt; text-transform: uppercase; margin: 0 0 7px; color: #475569; }
        .party-card div { margin: 2px 0; }
        .invoice-items { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .invoice-items th, .invoice-items td { border: 1px solid #888; padding: 7px 6px; vertical-align: top; }
        .invoice-items th { background: #f1f5f9; text-align: left; font-size: 9pt; }
        .invoice-items .number { text-align: right; white-space: nowrap; }
        .invoice-items small { display: block; color: #475569; margin-top: 2px; }
        .invoice-summary { display: flex; justify-content: flex-end; }
        .invoice-summary table { border-collapse: collapse; min-width: 75mm; }
        .invoice-summary th, .invoice-summary td { padding: 5px 8px; border-bottom: 1px solid #cbd5e1; }
        .invoice-summary th { text-align: left; font-weight: 500; }
        .invoice-summary td { text-align: right; white-space: nowrap; }
        .invoice-summary .settlement th, .invoice-summary .settlement td { font-weight: 700; border-top: 2px solid #334155; }
        .reason { margin-top: 16px; border: 1px solid #cbd5e1; padding: 9px; }
        .signature-row { display: flex; justify-content: space-between; margin-top: 42px; padding-top: 10px; border-top: 1px dashed #64748b; font-size: 9pt; }
        .pos { width: 100%; max-width: 72mm; margin: 0 auto; padding: 3mm 1.5mm; font: 9pt/1.35 "Courier New", monospace; }
        .pos-header { text-align: center; border-bottom: 1px dashed #111; padding-bottom: 8px; }
        .pos-header img { max-width: 36mm; max-height: 16mm; object-fit: contain; }
        .pos-header h1 { font: bold 13pt Arial, sans-serif; margin: 3px 0; }
        .pos-title { font-weight: bold; margin-top: 5px; }
        .pos-meta { border-bottom: 1px dashed #111; padding: 7px 0; }
        .pos-meta div { display: flex; justify-content: space-between; gap: 6px; flex-wrap: wrap; overflow-wrap: anywhere; }
        .pos-customer { margin-top: 5px; }
        .pos-items { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 7px 0; }
        .pos-items th, .pos-items td { padding: 3px 2px; border-bottom: 1px dashed #777; vertical-align: top; overflow-wrap: anywhere; }
        .pos-items th { text-align: left; }
        .pos-items .number { text-align: right; white-space: nowrap; }
        .pos-item-name { display: block; font-weight: bold; overflow-wrap: anywhere; }
        .pos-item-detail { display: block; font-size: 8pt; overflow-wrap: anywhere; }
        .pos-item-label { display: inline-block; max-width: 100%; margin-bottom: 2px; padding: 1px 3px; border: 1px solid #111; font-size: 7pt; font-weight: bold; }
        .pos-summary { border-top: 1px dashed #111; padding-top: 6px; }
        .pos-summary div { display: flex; justify-content: space-between; gap: 6px; overflow-wrap: anywhere; }
        .pos-settlement { font-weight: bold; border-top: 1px solid #111; margin-top: 5px; padding-top: 5px; }
        .pos-reason { border-top: 1px dashed #111; margin-top: 7px; padding-top: 6px; overflow-wrap: anywhere; }
        .pos-footer { text-align: center; border-top: 1px dashed #111; margin-top: 8px; padding-top: 7px; }
        @media print {
            .no-print { display: none !important; }
            <?php if ($isPosFormat): ?>
            @page { size: 80mm auto; margin: 2mm; }
            html, body { width: 100% !important; margin: 0 !important; padding: 0 !important; }
            .pos { width: 100% !important; max-width: 72mm !important; margin: 0 !important; padding: 1.5mm !important; }
            <?php else: ?>
            @page { size: A4 portrait; margin: 10mm; }
            <?php endif; ?>
        }
    </style>
</head>
<body>
    <div class="no-print">
        <a href="?format=a4" class="<?= !$isPosFormat ? 'active' : '' ?>">A4 Invoice</a>
        <a href="?format=pos" class="<?= $isPosFormat ? 'active' : '' ?>">POS Format</a>
        <button type="button" onclick="window.print()">Print</button>
        <button type="button" onclick="window.close()">Close</button>
    </div>

    <?php if ($isPosFormat): ?>
        <main class="pos">
            <header class="pos-header">
                <?php if (!empty($return['concern_logo'])): ?>
                    <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($return['concern_logo'])) ?>" alt="<?= htmlspecialchars($return['concern_name'] ?? 'Logo') ?>">
                <?php endif; ?>
                <h1><?= htmlspecialchars($return['concern_name'] ?? 'GRM Inventory') ?></h1>
                <?php if (!empty($return['concern_address'])): ?><div><?= nl2br(htmlspecialchars($return['concern_address'])) ?></div><?php endif; ?>
                <?php if (!empty($return['concern_phone'])): ?><div>Phone: <?= htmlspecialchars($return['concern_phone']) ?></div><?php endif; ?>
                <?php if (!empty($return['concern_gstin'])): ?><div>GSTIN: <?= htmlspecialchars($return['concern_gstin']) ?></div><?php endif; ?>
                <div class="pos-title">RETURN / EXCHANGE</div>
                <div><?= htmlspecialchars($return['status']) ?></div>
            </header>
            <section class="pos-meta">
                <div><strong>RMA No:</strong><span><?= htmlspecialchars($return['return_no']) ?></span></div>
                <div><strong>Date:</strong><span><?= htmlspecialchars($return['return_date']) ?></span></div>
                <?php if (!empty($return['invoice_no'])): ?>
                    <div><strong>Invoice:</strong><span><?= htmlspecialchars($return['invoice_no']) ?></span></div>
                <?php endif; ?>
                <div class="pos-customer"><strong>Customer:</strong></div>
                <div><span><?= htmlspecialchars($return['customer_name'] ?: 'Retail Walk-in') ?></span></div>
                <div><span><?= htmlspecialchars($return['customer_phone'] ?: '-') ?></span></div>
            </section>
            <table class="pos-items">
                <colgroup>
                    <col style="width: 58%;">
                    <col style="width: 16%;">
                    <col style="width: 26%;">
                </colgroup>
                <thead><tr><th>Item</th><th class="number">Qty</th><th class="number">Amt</th></tr></thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <?php $isReturned = ($item['direction'] ?? '') === 'IN'; ?>
                                <span class="pos-item-label"><?= $isReturned ? 'RETURNED PRODUCT' : 'NEW PRODUCT / REPLACEMENT' ?></span>
                                <span class="pos-item-name"><?= htmlspecialchars($item['variant_name']) ?></span>
                                <span class="pos-item-detail">Product Code: <?= htmlspecialchars($item['product_code']) ?></span>
                                <span class="pos-item-detail">Size: <?= htmlspecialchars($item['size'] ?: 'Standard') ?> · Rate ₹<?= number_format((float)$item['unit_price'], 2) ?></span>
                                <?php if ($isReturned): ?>
                                    <span class="pos-item-detail">Condition: <?= htmlspecialchars($item['condition_state'] ?: 'Good') ?> · Action: <?= htmlspecialchars($item['restock_action'] ?: 'Received') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($item['scanned_code_display'])): ?>
                                    <span class="pos-item-detail">Scanned codes: <?= htmlspecialchars($item['scanned_code_display']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="number"><?= number_format((float)$item['qty'], 2) ?></td>
                            <td class="number">₹<?= number_format((float)$item['total_amount'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <section class="pos-summary">
                <div><span>Returned Items:</span><span>₹<?= number_format($returnTotal, 2) ?></span></div>
                <div><span>Exchange Items:</span><span>₹<?= number_format($exchangeTotal, 2) ?></span></div>
                <div><span>Settlement:</span><span><?= htmlspecialchars($return['settlement_mode'] ?: 'Credit Note') ?></span></div>
                <div class="pos-settlement"><span><?= htmlspecialchars($settlementLabel) ?>:</span><span>₹<?= number_format($settlementAmount, 2) ?></span></div>
            </section>
            <?php if (!empty($return['reason'])): ?>
                <div class="pos-reason"><strong>Reason:</strong> <?= nl2br(htmlspecialchars($return['reason'])) ?></div>
            <?php endif; ?>
            <footer class="pos-footer">Thank you</footer>
        </main>
    <?php else: ?>
        <main class="invoice">
            <header class="invoice-header">
                <div class="company">
                    <?php if (!empty($return['concern_logo'])): ?>
                        <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($return['concern_logo'])) ?>" alt="<?= htmlspecialchars($return['concern_name'] ?? 'Logo') ?>">
                    <?php endif; ?>
                    <div class="company-details">
                        <h1><?= htmlspecialchars($return['concern_name'] ?? 'GRM Inventory') ?></h1>
                        <div><?= nl2br(htmlspecialchars($return['concern_address'] ?? '')) ?></div>
                        <div>Phone: <?= htmlspecialchars($return['concern_phone'] ?: '-') ?></div>
                        <div>GSTIN: <?= htmlspecialchars($return['concern_gstin'] ?: '-') ?></div>
                    </div>
                </div>
                <div class="document-meta">
                    <h2>RETURN / EXCHANGE NOTE</h2>
                    <div><strong>RMA No:</strong> <?= htmlspecialchars($return['return_no']) ?></div>
                    <div><strong>Date:</strong> <?= htmlspecialchars($return['return_date']) ?></div>
                    <div><strong>Status:</strong> <?= htmlspecialchars($return['status']) ?></div>
                </div>
            </header>

            <section class="invoice-parties">
                <section class="party-card">
                    <h3>Customer</h3>
                    <strong><?= htmlspecialchars($return['customer_name'] ?: 'Retail Walk-in') ?></strong>
                    <div>Phone: <?= htmlspecialchars($return['customer_phone'] ?: '-') ?></div>
                    <div>Address: <?= nl2br(htmlspecialchars($return['customer_address'] ?: '-')) ?></div>
                </section>
                <section class="party-card">
                    <h3>Original Sale</h3>
                    <div><strong>Invoice No:</strong> <?= htmlspecialchars($return['invoice_no'] ?: '-') ?></div>
                    <div><strong>Settlement:</strong> <?= htmlspecialchars($return['settlement_mode'] ?: 'Credit Note') ?></div>
                    <?php if (!empty($return['settlement_reference'])): ?>
                        <div><strong>Reference:</strong> <?= htmlspecialchars($return['settlement_reference']) ?></div>
                    <?php endif; ?>
                </section>
            </section>

            <table class="invoice-items">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Item Description</th>
                        <th class="number">Qty</th>
                        <th class="number">Unit Price</th>
                        <th class="number">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= ($item['direction'] ?? '') === 'IN' ? 'RETURNED PRODUCT' : 'NEW PRODUCT / REPLACEMENT' ?></td>
                            <td>
                                <?= htmlspecialchars($item['variant_name']) ?>
                                <small>Product Code: <?= htmlspecialchars($item['product_code']) ?></small>
                                <small>Size: <?= htmlspecialchars($item['size'] ?: 'Standard') ?></small>
                                <?php if ($item['direction'] === 'IN'): ?>
                                    <small>Condition: <?= htmlspecialchars($item['condition_state'] ?: 'Good') ?> · Action: <?= htmlspecialchars($item['restock_action'] ?: 'Delivered') ?></small>
                                <?php endif; ?>
                                <?php if (!empty($item['scanned_code_display'])): ?>
                                    <small>Scanned codes: <?= htmlspecialchars($item['scanned_code_display']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="number"><?= number_format((float)$item['qty'], 2) ?></td>
                            <td class="number">₹<?= number_format((float)$item['unit_price'], 2) ?></td>
                            <td class="number">₹<?= number_format((float)$item['total_amount'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <section class="invoice-summary">
                <table>
                    <tr><th>Returned Items</th><td>₹<?= number_format($returnTotal, 2) ?></td></tr>
                    <tr><th>Exchange Items</th><td>₹<?= number_format($exchangeTotal, 2) ?></td></tr>
                    <tr class="settlement"><th><?= htmlspecialchars($settlementLabel) ?></th><td>₹<?= number_format($settlementAmount, 2) ?></td></tr>
                </table>
            </section>

            <?php if (!empty($return['reason'])): ?>
                <section class="reason"><strong>Reason / Notes:</strong> <?= nl2br(htmlspecialchars($return['reason'])) ?></section>
            <?php endif; ?>
            <?php if (!empty($return['cancel_reason'])): ?>
                <section class="reason"><strong>Cancellation Reason:</strong> <?= nl2br(htmlspecialchars($return['cancel_reason'])) ?></section>
            <?php endif; ?>

            <footer class="signature-row">
                <span>Authorized Signatory: ____________________</span>
                <span>Customer Signature: ____________________</span>
            </footer>
        </main>
    <?php endif; ?>
</body>
</html>
