<?php
/**
 * Shared Thermal POS Receipt body for Return & Exchange (Original POS Bill + Return/Exchange Details).
 * Expects: $printReturn, $printInvoice, $printItems, $inItems, $outItems,
 *          $totalInVal, $totalOutVal, $refundAmount, $extraCharge,
 *          $isCancelledReturn, $headerSource, $posPaymentMethodLabel.
 */
$formatReceiptGstRate = static function (array $item): string {
    $rate = max(0.0, (float)($item['gst_rate'] ?? 0));
    $tax = max(0.0, (float)($item['line_gst_amount'] ?? $item['tax_amount'] ?? 0));
    $base = (float)($item['total_price'] ?? 0);
    if ($base <= 0) {
        $base = max(0.0, (float)($item['total_amount'] ?? 0) - $tax);
    }
    if ($rate <= 0 && $base > 0 && $tax > 0) {
        $rate = round(($tax / $base) * 100, 2);
    }

    return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') . '%';
};
?>
<div class="text-center pb-2 border-bottom">
    <?php if (!empty($headerSource['concern_logo'])): ?>
        <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($headerSource['concern_logo'])) ?>" alt="<?= htmlspecialchars($headerSource['concern_name'] ?? '') ?>" style="max-height: 48px; max-width: 140px; object-fit: contain; display: block; margin: 0 auto 1px;">
    <?php endif; ?>
    <h5 class="fw-bold mb-0 text-dark" style="margin-top: 0; line-height: 1.1;"><?= htmlspecialchars($headerSource['concern_name'] ?? '') ?></h5>
    <div style="font-size: 0.72rem;"><?= htmlspecialchars(($headerSource['concern_address'] ?? '') ?: 'Retail Store Outlet') ?></div>
    <div style="font-size: 0.72rem;">GSTIN: <?= htmlspecialchars(($headerSource['concern_gstin'] ?? '') ?: '33AAACG1234F1Z8') ?></div>
    <div style="font-size: 0.72rem;">TAX INVOICE / RETAIL RECEIPT</div>
    <?php if (!empty($printInvoice['voided_at'])): ?>
        <div class="text-danger fw-bold border border-danger rounded mt-1 px-2 py-1">VOIDED <?= htmlspecialchars(date('d M Y H:i', strtotime($printInvoice['voided_at'])), ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if (!empty($isCancelledReturn)): ?>
        <div class="text-danger fw-bold border border-danger rounded mt-1 px-2 py-1">RETURN / EXCHANGE CANCELLED</div>
    <?php endif; ?>
</div>

<?php if (!empty($printInvoice)): ?>
    <div class="py-2 border-bottom" style="font-size: 0.76rem;">
        <div class="d-flex justify-content-between thermal-receipt-customer-invoice" style="gap: 6px; align-items: flex-start;">
            <div style="flex: 1; min-width: 0; overflow-wrap: anywhere;">
                <strong>Customer:</strong>
                <div><?= htmlspecialchars($printInvoice['customer_name']) ?></div>
                <div><?= htmlspecialchars($printInvoice['customer_phone'] ?: '-') ?></div>
            </div>
            <div class="text-end" style="flex: 1; min-width: 0; overflow-wrap: anywhere;">
                <div><strong>Inv No:</strong></div>
                <div><?= htmlspecialchars($printInvoice['invoice_no']) ?></div>
                <div><strong>Date:</strong> <?= date('d M Y', strtotime($printInvoice['invoice_date'])) ?></div>
            </div>
        </div>
        <?php
        $paymentStatusLabels = [
            'paid' => 'PAID',
            'partial' => 'PARTIALLY PAID / COD',
            'unpaid' => 'UNPAID / COD',
        ];
        $paymentStatusLabel = $paymentStatusLabels[$printInvoice['payment_status'] ?? ''] ?? 'UNPAID / COD';
        $printCouponDiscountAmount = max(0, (float)($printInvoice['coupon_discount_amount'] ?? 0));
        $printItemDiscountAmount = max(0, (float)($printInvoice['discount_amount'] ?? 0) - $printCouponDiscountAmount);
        ?>
        <div><strong>Payment:</strong> <?= htmlspecialchars($posPaymentMethodLabel($printInvoice['payment_method'] ?? 'cash'), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($paymentStatusLabel, ENT_QUOTES, 'UTF-8') ?>)</div>
    </div>

    <div class="py-2 border-bottom pos-original-bill-only">
        <table class="w-100 thermal-receipt-items" style="font-size: 0.72rem; table-layout: fixed;">
            <colgroup>
                <col style="width: 25%;">
                <col style="width: 10%;">
                <col style="width: 7%;">
                <col style="width: 14%;">
                <col style="width: 15%;">
                <col style="width: 10%;">
                <col style="width: 19%;">
            </colgroup>
            <thead>
                <tr class="text-muted border-bottom">
                    <th>Item</th>
                    <th class="text-center">HSN</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">MRP<br>Price</th>
                    <th class="text-end">Selling<br>Price</th>
                    <th class="text-end">GST<br>%</th>
                    <th class="text-end">Bill<br>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($printItems as $it): ?>
                    <tr>
                        <td style="overflow-wrap: anywhere;">
                            <strong class="d-block"><?= htmlspecialchars($it['item_name']) ?></strong>
                            <small>Size: <?= htmlspecialchars($it['size'] ?: '-') ?></small>
                            <?php if (!empty($it['scanned_code_display'])): ?>
                                <small class="d-block font-monospace"><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                            <?php endif; ?>
                            <?php if (!empty($it['is_coupon_applied'])): ?>
                                <small class="d-block text-primary fw-bold">Coupon Applied<?= !empty($printInvoice['applied_coupon_code']) ? ' (' . htmlspecialchars($printInvoice['applied_coupon_code']) . ')' : '' ?></small>
                            <?php endif; ?>
                            <?php if (!empty($it['batch_no'])): ?><small class="d-block">Batch <?= htmlspecialchars($it['batch_no']) ?></small><?php endif; ?>
                        </td>
                        <td class="text-center font-monospace"><?= htmlspecialchars(trim((string)($it['hsn_code'] ?? '')) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-center"><?= (int)$it['qty'] ?></td>
                        <td class="text-end">₹<?= number_format((float)$it['mrp_price'], 2) ?></td>
                        <?php
                        $isGstIncludedMode = stripos((string)($printInvoice['notes'] ?? ''), 'GST Price Mode: include') !== false;
                        $lineQty = max(1, (int)($it['qty'] ?? 1));
                        $lineEffectiveTotal = $isGstIncludedMode
                            ? ((float)($it['total_price'] ?? 0) + (float)($it['line_gst_amount'] ?? 0))
                            : (float)($it['total_price'] ?? 0);
                        $itemDiscountPerUnit = max(0.0, round(((float)$it['selling_price'] * $lineQty - $lineEffectiveTotal) / $lineQty, 2));
                        ?>
                        <td class="text-end">₹<?= number_format((float)$it['selling_price'], 2) ?><?php if ($itemDiscountPerUnit > 0.05): ?>(-<?= fmod($itemDiscountPerUnit, 1.0) == 0.0 ? number_format($itemDiscountPerUnit, 0) : number_format($itemDiscountPerUnit, 2) ?>)<?php endif; ?></td>
                        <td class="text-end"><?= htmlspecialchars($formatReceiptGstRate($it), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end">₹<?= number_format((float)$it['total_price'] + (float)$it['line_gst_amount'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php $totalReceiptQty = array_reduce($printItems, static fn($c, $it) => $c + (int)($it['qty'] ?? 0), 0); ?>
    <div class="py-2 border-bottom pos-original-bill-only" style="font-size: 0.78rem; font-weight: 700;">
        <div class="d-flex justify-content-between">
            <span>Total Qty: <?= (int)$totalReceiptQty ?></span>
            <?php if ($printItemDiscountAmount > 0): ?>
                <span class="text-danger">Discount: ₹<?= number_format($printItemDiscountAmount, 2) ?></span>
            <?php endif; ?>
        </div>
        <div class="d-flex justify-content-between">
            <span>Taxable Subtotal:</span>
            <span>₹<?= number_format((float)$printInvoice['total_amount'], 2) ?></span>
        </div>
        <div class="d-flex justify-content-between">
            <span>GST Tax Amount:</span>
            <span>₹<?= number_format((float)$printInvoice['tax_amount'], 2) ?></span>
        </div>
        <?php if ($printCouponDiscountAmount > 0): ?>
            <div class="d-flex justify-content-between text-primary fw-semibold">
                <span>Coupon (<?= htmlspecialchars($printInvoice['applied_coupon_code'] ?? '') ?>):</span>
                <span>-₹<?= number_format($printCouponDiscountAmount, 2) ?></span>
            </div>
        <?php endif; ?>
        <?php if ((float)($printInvoice['shipping_amount'] ?? 0) > 0): ?>
            <div class="d-flex justify-content-between">
                <span>Shipping:</span>
                <span>₹<?= number_format((float)$printInvoice['shipping_amount'], 2) ?></span>
            </div>
        <?php endif; ?>
        <hr class="my-1">
        <div class="d-flex justify-content-between fw-bold text-dark pos-net-amount" style="font-size: 1.08rem; font-weight: 900;">
            <span>NET AMOUNT:</span>
            <span>₹<?= number_format(ceil((float)$printInvoice['net_amount']), 0) ?></span>
        </div>
        <?php if ($paymentStatusLabel !== 'PAID'): ?>
            <div class="d-flex justify-content-between">
                <span>Advance Paid:</span>
                <span>₹<?= number_format((float)($printInvoice['paid_amount'] ?? 0), 2) ?></span>
            </div>
            <div class="d-flex justify-content-between fw-bold">
                <span>Pending / COD:</span>
                <span>₹<?= number_format(max(0, (float)$printInvoice['net_amount'] - (float)($printInvoice['paid_amount'] ?? 0)), 2) ?></span>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="py-2 border-bottom" style="font-size: 0.76rem;">
        <strong>Customer:</strong>
        <div><?= htmlspecialchars($printReturn['customer_name'] ?? '-') ?></div>
        <div><?= htmlspecialchars($printReturn['customer_phone'] ?? '-') ?></div>
    </div>
<?php endif; ?>

<!-- Below: Return / Exchange Details -->
<div class="py-2 border-bottom" style="font-size: 0.76rem; border-top: 2px dashed #999; margin-top: 6px;">
    <div class="text-center fw-bold mb-1" style="font-size: 0.78rem;">RETURN / EXCHANGE DETAILS</div>
    <div class="d-flex justify-content-between">
        <span><strong>RMA No:</strong> <?= htmlspecialchars($printReturn['return_no']) ?></span>
        <span><strong>Date:</strong> <?= date('d M Y', strtotime($printReturn['return_date'])) ?></span>
    </div>
    <div class="d-flex justify-content-between">
        <span><strong>Type:</strong> <?= htmlspecialchars(strtoupper((string)$printReturn['type'])) ?></span>
        <span><strong>Mode:</strong> <?= htmlspecialchars(strtoupper((string)($printReturn['settlement_mode'] ?: 'CASH'))) ?></span>
    </div>

    <?php if (!empty($inItems)): ?>
        <div class="fw-bold mt-2 mb-1 text-danger">Returned by Customer (Credit):</div>
        <table class="w-100 thermal-receipt-items" style="font-size: 0.65rem; table-layout: fixed;">
            <colgroup>
                <col style="width: 25%;">
                <col style="width: 10%;">
                <col style="width: 7%;">
                <col style="width: 14%;">
                <col style="width: 15%;">
                <col style="width: 10%;">
                <col style="width: 19%;">
            </colgroup>
            <thead>
                <tr class="text-muted border-bottom">
                    <th>Item</th>
                    <th class="text-center">HSN</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">MRP<br>Price</th>
                    <th class="text-end">Selling<br>Price</th>
                    <th class="text-end">GST<br>%</th>
                    <th class="text-end">Bill<br>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($inItems as $it): ?>
                    <tr>
                        <td style="overflow-wrap: anywhere;">
                            <strong class="d-block"><?= htmlspecialchars($it['item_name'] ?? $it['variant_name'] ?? '') ?></strong>
                            <small>Size: <?= htmlspecialchars($it['size'] ?: '-') ?></small>
                            <?php if (!empty($it['scanned_code_display'])): ?>
                                <small class="d-block font-monospace"><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center font-monospace"><?= htmlspecialchars(trim((string)($it['hsn_code'] ?? '')) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-center">-<?= number_format((float)$it['qty'], 0) ?></td>
                        <td class="text-end">₹<?= number_format((float)($it['mrp_price'] ?? 0), 2) ?></td>
                        <td class="text-end">₹<?= number_format((float)($it['selling_price'] ?? $it['unit_price']), 2) ?></td>
                        <td class="text-end"><?= htmlspecialchars($formatReceiptGstRate($it), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end text-danger">-₹<?= number_format((float)$it['total_amount'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if (!empty($outItems)): ?>
        <div class="fw-bold mt-2 mb-1 text-primary">Replacement Given (Charge):</div>
        <table class="w-100 thermal-receipt-items" style="font-size: 0.65rem; table-layout: fixed;">
            <colgroup>
                <col style="width: 25%;">
                <col style="width: 10%;">
                <col style="width: 7%;">
                <col style="width: 14%;">
                <col style="width: 15%;">
                <col style="width: 10%;">
                <col style="width: 19%;">
            </colgroup>
            <thead>
                <tr class="text-muted border-bottom">
                    <th>Item</th>
                    <th class="text-center">HSN</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">MRP<br>Price</th>
                    <th class="text-end">Selling<br>Price</th>
                    <th class="text-end">GST<br>%</th>
                    <th class="text-end">Bill<br>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($outItems as $it): ?>
                    <tr>
                        <td style="overflow-wrap: anywhere;">
                            <strong class="d-block"><?= htmlspecialchars($it['item_name'] ?? $it['variant_name'] ?? '') ?></strong>
                            <small>Size: <?= htmlspecialchars($it['size'] ?: '-') ?></small>
                            <?php if (!empty($it['scanned_code_display'])): ?>
                                <small class="d-block font-monospace"><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center font-monospace"><?= htmlspecialchars(trim((string)($it['hsn_code'] ?? '')) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-center">+<?= number_format((float)$it['qty'], 0) ?></td>
                        <td class="text-end">₹<?= number_format((float)($it['mrp_price'] ?? 0), 2) ?></td>
                        <td class="text-end">₹<?= number_format((float)($it['selling_price'] ?? $it['unit_price']), 2) ?></td>
                        <td class="text-end"><?= htmlspecialchars($formatReceiptGstRate($it), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end text-primary">+₹<?= number_format((float)$it['total_amount'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <hr class="my-1">
    <div class="d-flex justify-content-between">
        <span>Customer Credit:</span>
        <span class="text-danger">-₹<?= number_format($totalInVal, 2) ?></span>
    </div>
    <?php if (!empty($outItems)): ?>
        <div class="d-flex justify-content-between">
            <span>Customer Charge:</span>
            <span class="text-primary">+₹<?= number_format($totalOutVal, 2) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($refundAmount > 0): ?>
        <div class="d-flex justify-content-between fw-bold text-danger">
            <span>REFUND AMOUNT:</span>
            <span>₹<?= number_format($refundAmount, 2) ?></span>
        </div>
    <?php elseif ($extraCharge > 0): ?>
        <div class="d-flex justify-content-between fw-bold text-primary">
            <span>CUSTOMER PAYS EXTRA:</span>
            <span>₹<?= number_format($extraCharge, 2) ?></span>
        </div>
    <?php else: ?>
        <div class="d-flex justify-content-between fw-bold text-success">
            <span>BALANCE SETTLED:</span>
            <span>₹0.00</span>
        </div>
    <?php endif; ?>
    <?php if (!empty($printReturn['reason'])): ?>
        <div class="mt-1 text-muted"><strong>Reason:</strong> <?= htmlspecialchars($printReturn['reason']) ?></div>
    <?php endif; ?>
</div>

<div class="text-center pt-2 text-muted" style="font-size: 0.7rem;">
    Thank you for shopping with us!<br>
    Goods once sold are exchangeable within 7 days.
</div>
