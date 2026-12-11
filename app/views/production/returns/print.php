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
        .pos { width: 100%; max-width: 72mm; margin: 12px auto; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #f8fafc; font-family: monospace; font-size: 11px; color: #111827; overflow-wrap: anywhere; }
        .pos h5 { font-size: 14px; margin: 0 0 2px; }
        .pos table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        .pos th, .pos td { padding: 3px 1px; vertical-align: top; overflow-wrap: anywhere; word-break: break-word; }
        .pos hr { border: 0; border-top: 1px solid #bbb; margin: 4px 0; }
        .pos .w-100 { width: 100%; }
        .pos .d-block { display: block; }
        .pos .d-flex { display: flex; justify-content: space-between; gap: 4px; flex-wrap: wrap; }
        .pos .justify-content-between { justify-content: space-between; }
        .pos .text-center { text-align: center; }
        .pos .text-end { text-align: right; }
        .pos .fw-bold, .pos .fw-semibold { font-weight: 700; }
        .pos .text-dark { color: #111827; }
        .pos .text-muted { color: #555; }
        .pos .text-danger { color: #b91c1c; }
        .pos .text-success { color: #047857; }
        .pos .text-primary { color: #1d4ed8; }
        .pos .border-bottom { border-bottom: 1px solid #ccc; }
        .pos .border-top { border-top: 1px solid #ccc; }
        .pos .border { border: 1px solid #ccc; }
        .pos .border-danger { border-color: #b91c1c; }
        .pos .rounded { border-radius: 4px; }
        .pos .px-2 { padding-left: 6px; padding-right: 6px; }
        .pos .py-1 { padding-top: 3px; padding-bottom: 3px; }
        .pos .py-2 { padding-top: 6px; padding-bottom: 6px; }
        .pos .pt-2 { padding-top: 6px; }
        .pos .pb-2 { padding-bottom: 6px; }
        .pos .mt-1 { margin-top: 4px; }
        .pos .mt-2 { margin-top: 8px; }
        .pos .mb-0 { margin-bottom: 0; }
        .pos .mb-1 { margin-bottom: 4px; }
        .pos .my-1 { margin-top: 4px; margin-bottom: 4px; }
        .pos .fs-6 { font-size: 12px; }
        .pos .font-monospace { font-family: monospace; }
        @media print {
            .no-print { display: none !important; }
            <?php if ($isPosFormat): ?>
            @page { size: 80mm auto; margin: 0mm 2mm 0mm 1mm; }
            html, body { width: 100% !important; margin: 0 !important; padding: 0 !important; background: #fff !important; color: #000 !important; font-family: 'Courier New', Consolas, monospace !important; font-weight: 700 !important; }
            .pos { width: 100% !important; max-width: 66mm !important; margin: 0 !important; padding: 0 2mm 0 0 !important; border: 0 !important; border-radius: 0 !important; background: #fff !important; font-size: 9.5px !important; font-weight: 700 !important; color: #000 !important; line-height: 1.25 !important; }
            .pos * { font-weight: 700 !important; color: #000 !important; }
            .pos img { display: block; margin: 0 auto 1px !important; max-height: 38px !important; }
            .pos h5 { font-size: 13px !important; font-weight: 900 !important; margin: 0 0 2px !important; color: #000 !important; }
            .pos .pos-net-amount, .pos .pos-net-amount span { font-size: 13px !important; font-weight: 900 !important; }
            .pos .py-2 { padding-top: 3px !important; padding-bottom: 3px !important; }
            .pos .pb-2 { padding-bottom: 3px !important; }
            .pos .pt-2 { padding-top: 3px !important; }
            .pos table { font-size: 8.5px !important; font-weight: 700 !important; color: #000 !important; }
            .pos .thermal-receipt-items th, .pos .thermal-receipt-items td { padding: 2px 1px !important; white-space: normal !important; color: #000 !important; font-weight: 700 !important; }
            .pos .thermal-receipt-items th { line-height: 1.1; font-weight: 800 !important; }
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
        <?php
        $posPaymentMethodLabel = static function (?string $method): string {
            $methodKey = strtolower(trim((string)$method));
            return match ($methodKey) {
                'cash' => 'CASH',
                'upi' => 'UPI',
                'card' => 'CARD / POS',
                'cash_upi', 'cash + upi' => 'CASH + UPI',
                'credit' => 'CREDIT',
                default => strtoupper(str_replace('_', ' ', $methodKey ?: 'CASH')),
            };
        };
        $printReturn = $return;
        $headerSource = !empty($printInvoice) ? $printInvoice : $printReturn;
        $inItems = array_values(array_filter($items, static fn($it) => ($it['direction'] ?? '') === 'IN'));
        $outItems = array_values(array_filter($items, static fn($it) => ($it['direction'] ?? '') !== 'IN'));
        $totalInVal = $returnTotal;
        $totalOutVal = $exchangeTotal;
        $refundAmount = (float)($printReturn['refund_amount'] ?? 0);
        $extraCharge = (float)($printReturn['extra_charge'] ?? 0);
        $isCancelledReturn = strtoupper((string)($printReturn['status'] ?? '')) === 'CANCELLED';
        ?>
        <main class="pos" id="thermal_return_receipt_print_area">
            <?php include __DIR__ . '/../../concern/partials/thermal_return_receipt.php'; ?>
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
                        <th>HSN</th>
                        <th>Size</th>
                        <th class="number">Qty</th>
                        <th class="number">MRP Price</th>
                        <th class="number">Selling Price</th>
                        <th class="number">GST %</th>
                        <th class="number">Bill Amount</th>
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
                            <td><?= htmlspecialchars(trim((string)($item['hsn_code'] ?? '')) ?: '-') ?></td>
                            <td><?= htmlspecialchars($item['size'] ?: 'Standard') ?></td>
                            <td class="number"><?= number_format((float)$item['qty'], 2) ?></td>
                            <td class="number">₹<?= number_format((float)($item['mrp_price'] ?? 0), 2) ?></td>
                            <td class="number">₹<?= number_format((float)($item['selling_price'] ?? $item['unit_price']), 2) ?></td>
                            <td class="number"><?= htmlspecialchars(rtrim(rtrim(number_format((float)($item['gst_rate'] ?? 0), 2, '.', ''), '0'), '.') . '%') ?></td>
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
