<div class="container-fluid px-0">
<link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/return-exchange.css') ?>">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Shop Returns &amp; Exchanges</h4>
            <p class="text-secondary small mb-0">Find a customer invoice, select returned items, and process a refund or exchange.</p>
        </div>
    </div>

    <!-- Export Intelligence Toolbar -->
    <?php
    $exportTitle = 'Export Customer Returns & Exchanges (Excel & PDF)';
    $exportSubtitle = 'Download returned units, replacement variant exchanges, refunds & restock audit journals';
    $exportUrl = \App\Core\Controller::url('/m/return_exchange/export');
    $prefix = 'retexc_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <?php if (\App\Core\Auth::can('return_exchange', 'add|edit')): ?>
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-body p-3">
            <label for="shop_return_phone" class="form-label fw-semibold small mb-1">
                <i class="bi bi-search text-success me-1"></i> Search by Customer Phone, POS Bill No or Invoice No.
            </label>
            <form id="shopReturnLookupForm" class="input-group input-group-sm shop-return-lookup">
                <span class="input-group-text bg-white"><i class="bi bi-qr-code text-success"></i></span>
                <input type="text" id="shop_return_phone" class="form-control" placeholder="Scan POS bill / invoice number or enter customer phone" autocomplete="off" required>
                <button type="submit" class="btn btn-success px-3 fw-semibold" id="shop_return_lookup_button">
                    <i class="bi bi-search me-1"></i> Lookup Order
                </button>
            </form>
            <div id="shop_return_lookup_status" class="small mt-2" role="status" aria-live="polite"></div>
            <div id="shop_return_invoice_list" class="list-group mt-2 d-none" aria-label="Customer invoices"></div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm rounded-3">
        <div id="returnTransactions"></div>
        <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-arrow-counterclockwise me-2 text-warning"></i> Return Transactions</h6>
            <span class="badge bg-light text-dark border"><?= count($returns) ?> Records</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered table-hover align-middle mb-0 table-custom re-compact-table" id="returnTransactionsTable">
                <thead class="table-light">
                    <tr>
                        <th>Return No</th>
                        <th>Invoice</th>
                        <th>Type</th>
                        <th>Customer</th>
                        <th>Returned Variant</th>
                        <th class="text-end">Restocked (+Qty)</th>
                        <th>Exchange Replacement</th>
                        <th class="text-end">Difference Amount</th>
                        <th>Scanned Codes</th>
                        <th>Reason</th>
                        <th>Date</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($returns)): ?>
                        <tr><td colspan="12" class="text-center py-4 text-muted">No returns or exchanges recorded.</td></tr>
                    <?php else: ?>
                        <?php foreach ($returns as $r): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-dark font-monospace"><?= htmlspecialchars($r['return_no']) ?></span>
                                    <?php if (($r['production_status'] ?? '') === 'CANCELLED'): ?>
                                        <span class="badge bg-danger-subtle text-danger ms-1">Cancelled</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace"><?= htmlspecialchars($r['invoice_no'] ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <span class="badge <?= $r['type'] === 'exchange' ? 'bg-info text-dark' : 'bg-secondary' ?>">
                                        <?= strtoupper($r['type']) ?>
                                    </span>
                                </td>
                                <td class="fw-semibold text-dark"><?= htmlspecialchars($r['customer_name']) ?></td>
                                <td>
                                    <?php if (!empty($r['returned_items'])): ?>
                                        <div class="d-inline-flex flex-nowrap align-items-center gap-2">
                                            <?php foreach ($r['returned_items'] as $riIdx => $ri): ?>
                                                <?php if ($riIdx > 0): ?><span class="text-muted">·</span><?php endif; ?>
                                                <span class="text-nowrap">
                                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($ri['name']) ?></span>
                                                    <span class="badge bg-light text-dark border font-monospace ms-1"><?= htmlspecialchars($ri['product_code'] ?: '-') ?></span>
                                                    <?php if (count($r['returned_items']) > 1): ?>
                                                        <span class="text-success fw-bold ms-1">+<?= number_format((float)$ri['qty'], 2) ?></span>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($r['returned_variant_name']) ?></span>
                                        <span class="badge bg-light text-dark border font-monospace ms-1"><?= htmlspecialchars($r['returned_product_code']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><span class="text-success fw-bold">+<?= number_format((float)$r['returned_qty'], 2) ?></span></td>
                                <td>
                                    <?php if ($r['type'] === 'exchange' && !empty($r['exchange_items'])): ?>
                                        <div class="d-inline-flex flex-nowrap align-items-center gap-2">
                                            <?php foreach ($r['exchange_items'] as $eiIdx => $ei): ?>
                                                <?php if ($eiIdx > 0): ?><span class="text-muted">·</span><?php endif; ?>
                                                <span class="text-nowrap">
                                                    <span class="text-dark fw-semibold"><?= htmlspecialchars($ei['name']) ?></span>
                                                    <span class="badge bg-light text-dark border font-monospace ms-1"><?= htmlspecialchars($ei['product_code'] ?: '-') ?></span>
                                                    <span class="text-danger fw-bold ms-1">-<?= number_format((float)$ei['qty'], 2) ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php elseif ($r['type'] === 'exchange' && $r['exchange_variant_name']): ?>
                                        <span class="text-dark fw-semibold"><?= htmlspecialchars($r['exchange_variant_name']) ?></span>
                                        <span class="badge bg-light text-dark border font-monospace ms-1"><?= htmlspecialchars($r['exchange_product_code'] ?: '-') ?></span>
                                        <span class="text-danger fw-bold ms-1">-<?= number_format($r['exchange_qty'], 0) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">None (Pure Return)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <?php
                                        $rowExtra = (float)($r['resolved_extra_charge'] ?? 0);
                                        $rowRefund = (float)($r['resolved_refund_amount'] ?? $r['refund_amount'] ?? 0);
                                    ?>
                                    <?php if ($rowExtra > 0): ?>
                                        <span class="text-primary fw-bold">+₹<?= ($rowExtra == (int)$rowExtra) ? number_format($rowExtra, 0) : number_format($rowExtra, 2) ?></span>
                                        <small class="d-block text-muted">Extra Paid</small>
                                    <?php elseif ($rowRefund > 0): ?>
                                        <span class="text-danger fw-bold">-₹<?= ($rowRefund == (int)$rowRefund) ? number_format($rowRefund, 0) : number_format($rowRefund, 2) ?></span>
                                        <small class="d-block text-muted">Refund</small>
                                    <?php else: ?>
                                        <span class="text-muted">₹0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace">
                                    <span class="re-truncate" title="<?= htmlspecialchars($r['scanned_code_display'] ?: '-') ?>"><?= htmlspecialchars($r['scanned_code_display'] ?: '-') ?></span>
                                </td>
                                <td class="text-muted">
                                    <span class="re-truncate" title="<?= htmlspecialchars($r['reason'] ?: '-') ?>"><?= htmlspecialchars($r['reason'] ?: '-') ?></span>
                                </td>
                                <td><?= date('d M Y', strtotime($r['return_date'])) ?></td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <?php if (!empty($r['production_return_id'])): ?>
                                            <a href="<?= \App\Core\Controller::url('/m/return_exchange?print_rma=' . (int)$r['production_return_id']) ?>" class="btn btn-outline-secondary re-action-btn" title="Print POS / A4 Receipt">
                                                <i class="bi bi-printer"></i>
                                            </a>
                                            <a href="<?= \App\Core\Controller::url('/m/return_exchange?print_rma=' . (int)$r['production_return_id']) ?>" class="btn btn-outline-info re-action-btn" title="View Bill & Print Options">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-outline-info re-action-btn" onclick='openViewReturnModal(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="View Return Details">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if (($r['production_status'] ?? '') !== 'CANCELLED'): ?>
                                            <?php if (\App\Core\Auth::can('return_exchange', 'edit')): ?>
                                                <?php if (!empty($r['production_return_id'])): ?>
                                                    <a href="<?= \App\Core\Controller::url('/m/return_exchange?edit_rma=' . (int)$r['production_return_id']) ?>" class="btn btn-outline-primary re-action-btn" title="Edit Full Return / Exchange">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-outline-primary re-action-btn" onclick='openEditReturnModal(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="Edit Return">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Auth::can('return_exchange', 'delete')): ?>
                                            <form action="<?= \App\Core\Controller::url(!empty($r['production_return_id']) ? '/production/returns/cancel' : '/m/return_exchange/delete') ?>" method="POST" class="d-inline" onsubmit="return confirm('Cancel return record <?= htmlspecialchars($r['return_no']) ?>? Stock movements will be reversed and the audit record retained.');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                                <input type="hidden" name="id" value="<?= !empty($r['production_return_id']) ? (int)$r['production_return_id'] : (int)$r['id'] ?>">
                                                <?php if (!empty($r['production_return_id'])): ?>
                                                    <input type="hidden" name="return_to" value="return_exchange">
                                                    <input type="hidden" name="cancel_reason" value="Cancelled from return and exchange register">
                                                <?php endif; ?>
                                                <button type="submit" class="btn btn-outline-danger re-action-btn" title="<?= !empty($r['production_return_id']) ? 'Cancel and reverse return' : 'Delete Return' ?>">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if (\App\Core\Auth::can('return_exchange', 'add|edit')): ?>
<div class="modal fade" id="modalShopReturn" tabindex="-1" aria-labelledby="modalShopReturnTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form action="<?= \App\Core\Controller::url('/production/returns/store') ?>" method="POST" id="shopReturnForm" class="modal-content border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="source_workflow" value="shop">
            <input type="hidden" name="id" id="shop_return_id" value="">
            <input type="hidden" name="concern_id" id="shop_return_concern_id">
            <input type="hidden" name="sales_invoice_id" id="shop_return_invoice_id">
            <input type="hidden" name="customer_id" id="shop_return_customer_id">
            <input type="hidden" name="photo_url" id="shop_return_photo_url" value="">
            <input type="hidden" name="type" id="shop_return_type" value="RETURN">
            <input type="hidden" name="settlement_mode" id="shop_return_settlement_mode" value="Cash">
            <input type="hidden" name="settlement_reference" id="shop_return_settlement_reference" value="">
            <input type="hidden" name="in_items" id="shop_return_in_items" value="[]">
            <input type="hidden" name="out_items" id="shop_return_out_items" value="[]">

            <div class="modal-header border-bottom py-2">
                <div>
                    <div class="small text-muted"><span class="badge bg-success me-1">SHOP RETAIL POS</span> Return &amp; Exchange Portal</div>
                    <h5 class="modal-title fw-bold mb-0" id="modalShopReturnTitle">Step 2: Select Items &amp; Action Type</h5>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary me-2 d-none" id="shop_return_change_invoice">
                    <i class="bi bi-arrow-left-right me-1"></i> Change Invoice
                </button>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="row g-2 align-items-center border rounded-3 p-2 mb-3 bg-light">
                    <div class="col-6 col-md-3"><small class="text-muted d-block">INVOICE NUMBER</small><strong class="font-monospace" id="shop_return_summary_invoice">-</strong></div>
                    <div class="col-6 col-md-3"><small class="text-muted d-block">CUSTOMER NAME</small><strong id="shop_return_summary_customer">-</strong></div>
                    <div class="col-6 col-md-3"><small class="text-muted d-block">ORDER DATE</small><strong id="shop_return_summary_date">-</strong></div>
                    <div class="col-6 col-md-3"><small class="text-muted d-block">TOTAL ORDER VALUE</small><strong class="text-success" id="shop_return_summary_total">₹0.00</strong></div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-4">
                        <label for="shop_return_date" class="form-label small fw-semibold mb-1">Return Date</label>
                        <input type="date" id="shop_return_date" name="return_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12 col-md-8">
                        <label for="shop_return_settlement_reference_input" class="form-label small fw-semibold mb-1">Settlement Reference (optional)</label>
                        <input type="text" id="shop_return_settlement_reference_input" class="form-control form-control-sm" maxlength="100" placeholder="Receipt, UTR, or payment reference">
                    </div>
                </div>

                <div class="small fw-bold text-uppercase text-muted mb-2">Choose Action Type for Selected Items</div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <button type="button" class="shop-return-action active w-100 text-start p-3 rounded-3" data-return-type="RETURN">
                            <strong><i class="bi bi-arrow-return-left me-2"></i>Direct Return</strong>
                            <span class="badge bg-danger-subtle text-danger float-end">Refund</span>
                            <small class="d-block text-muted mt-1">Customer returns items for a direct refund.</small>
                        </button>
                    </div>
                    <div class="col-md-6">
                        <button type="button" class="shop-return-action w-100 text-start p-3 rounded-3" data-return-type="EXCHANGE">
                            <strong><i class="bi bi-arrow-left-right me-2"></i>Exchanged Product</strong>
                            <span class="badge bg-success-subtle text-success float-end">Any Product</span>
                            <small class="d-block text-muted mt-1">Exchange for any eligible product in shop stock.</small>
                        </button>
                    </div>
                </div>

                <section id="shop_return_payment_section" class="border rounded-3 p-3 mb-3">
                    <div class="small fw-bold text-uppercase text-muted mb-2">Payment Method</div>
                    <div class="row row-cols-2 row-cols-md-4 g-2 mb-2">
                        <div class="col"><button type="button" class="shop-return-payment active w-100 p-2 rounded-2" data-settlement="Cash"><i class="bi bi-cash d-block fs-5"></i>Cash</button></div>
                        <div class="col"><button type="button" class="shop-return-payment w-100 p-2 rounded-2" data-settlement="UPI / QR"><i class="bi bi-qr-code d-block fs-5"></i>UPI / QR</button></div>
                        <div class="col"><button type="button" class="shop-return-payment w-100 p-2 rounded-2" data-settlement="Card / POS"><i class="bi bi-credit-card d-block fs-5"></i>Card / POS</button></div>
                        <div class="col"><button type="button" class="shop-return-payment w-100 p-2 rounded-2" data-settlement="Cash + UPI"><i class="bi bi-pie-chart d-block fs-5"></i>Cash + UPI</button></div>
                    </div>
                </section>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div><span class="badge bg-danger-subtle text-danger">STEP 2A: RETURNING OLD ITEMS</span> <small class="text-muted ms-2" id="shop_return_selected_count">0 of 0 items selected</small></div>
                    <div class="input-group input-group-sm shop-return-scan">
                        <input type="search" id="shop_return_item_search" class="form-control" placeholder="Scan a piece tag or SKU from invoice" aria-label="Find an invoice item">
                        <button type="button" class="btn btn-danger" id="shop_return_scan_item">Scan</button>
                    </div>
                </div>
                <div class="table-responsive border rounded-3 mb-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Old Product Item</th><th class="text-center">Sold</th><th class="text-center">Return Qty</th><th>Condition</th><th class="text-end">Unit Rate</th><th class="text-end">Line Credit</th></tr>
                        </thead>
                        <tbody id="shop_return_invoice_items">
                            <tr><td colspan="6" class="text-center text-muted py-3">Select an invoice to load its products.</td></tr>
                        </tbody>
                    </table>
                </div>

                <section id="shop_return_replacement_section" class="d-none">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="badge bg-success-subtle text-success">STEP 2B: ADD REPLACEMENT PRODUCTS</span>
                        <div id="shop_return_replacement_form" class="input-group input-group-sm shop-return-scan">
                            <input type="search" id="shop_return_replacement_sku" class="form-control" placeholder="Scan replacement product SKU or QR tag" aria-label="Replacement product SKU or QR tag">
                            <button type="button" class="btn btn-success" id="shop_return_add_replacement">Add Product</button>
                            <button type="button" class="btn btn-outline-success bg-white fw-semibold" id="btnOpenReturnAvailableStocks" title="Browse Available Stocks">
                                <i class="bi bi-box-seam me-1"></i> Stocks
                            </button>
                        </div>
                    </div>
                    <div class="table-responsive border rounded-3 mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Replacement Product</th><th class="text-center">Available</th><th class="text-center">Qty</th><th class="text-end">Unit Rate</th><th class="text-end">GST</th><th class="text-end">Line Total</th><th></th></tr></thead>
                            <tbody id="shop_return_replacement_items">
                                <tr><td colspan="7" class="text-center text-muted py-3">Scan a replacement product from shop stock.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <div class="mb-3">
                    <label for="shop_return_reason" class="form-label small fw-semibold mb-1">Reason / Notes</label>
                    <input type="text" id="shop_return_reason" name="reason" class="form-control form-control-sm" placeholder="e.g. Fitting issue, defect, customer requested refund..." required>
                </div>

                <div class="border rounded-3 p-3 bg-light">
                    <div class="d-flex justify-content-between small mb-1">
                        <span><i class="bi bi-arrow-down-left text-danger me-1"></i>Customer credit for returned items</span>
                        <strong class="text-danger" id="shop_return_paid_total">-₹0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between small mb-1">
                        <span><i class="bi bi-arrow-up-right text-primary me-1"></i>Customer charge for replacement items</span>
                        <strong class="text-primary" id="shop_return_replacement_total">+₹0.00</strong>
                    </div>
                    <div class="border-top pt-2 mt-2 d-flex justify-content-between align-items-center gap-3">
                        <div>
                            <strong>Net Customer Settlement</strong>
                            <small class="d-block text-muted">Credit minus replacement charge</small>
                        </div>
                        <strong id="shop_return_balance" class="text-success text-end">Even Exchange (₹0.00)</strong>
                    </div>
                </div>
                <section id="shop_return_bill_preview" class="border rounded-3 p-3 mt-3 d-none">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="small fw-bold text-uppercase text-primary">Recalculated Bill Preview</div>
                            <div class="small text-muted">Returned items are credited and replacement items are charged.</div>
                        </div>
                        <span class="badge bg-light text-dark border">Recalculated Invoice</span>
                    </div>
                    <div class="small mb-2">
                        <strong id="shop_return_preview_customer">-</strong>
                        <span class="text-muted" id="shop_return_preview_address"></span>
                    </div>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Item</th>
                                    <th>HSN</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">MRP</th>
                                    <th class="text-end">Selling</th>
                                    <th class="text-end">GST</th>
                                    <th class="text-end">Line Total</th>
                                </tr>
                            </thead>
                            <tbody id="shop_return_preview_items"></tbody>
                        </table>
                    </div>
                    <div class="row justify-content-end mt-3">
                        <div class="col-12 col-md-6">
                            <div class="d-flex justify-content-between small mb-1"><span>Taxable Subtotal</span><strong id="shop_return_preview_subtotal">₹0.00</strong></div>
                            <div class="d-flex justify-content-between small mb-1"><span>GST</span><strong id="shop_return_preview_tax">₹0.00</strong></div>
                            <div class="d-flex justify-content-between small mb-1"><span>Discount</span><strong id="shop_return_preview_discount">₹0.00</strong></div>
                            <div class="d-flex justify-content-between small mb-1"><span>Shipping</span><strong id="shop_return_preview_shipping">₹0.00</strong></div>
                            <div class="d-flex justify-content-between border-top pt-2 fw-bold"><span>Recalculated Bill Value</span><strong id="shop_return_preview_total">₹0.00</strong></div>
                        </div>
                    </div>
                </section>
                <div id="shop_return_form_error" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4" id="shop_return_process_button">
                    <i class="bi bi-check2-circle me-1"></i> Process Shop Return / Exchange
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Available Shop Stocks for Replacement -->
<div class="modal fade" id="modalReturnAvailableStocks" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white py-2 px-3" style="background: #15803d;">
                <h6 class="modal-title fw-bold mb-0 d-flex align-items-center gap-2">
                    <i class="bi bi-box-seam"></i> Select Available Stock
                    <span class="badge bg-white text-success" id="returnAvailableMatchCount">0 items</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2">
                        <input type="text" id="returnFilterCategory" list="returnFilterCategoryList" class="form-control form-control-sm" placeholder="Category..." autocomplete="off">
                        <datalist id="returnFilterCategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="returnFilterSubcategory" list="returnFilterSubcategoryList" class="form-control form-control-sm" placeholder="Subcategory..." autocomplete="off">
                        <datalist id="returnFilterSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-3">
                        <input type="text" id="returnFilterProduct" list="returnFilterProductList" class="form-control form-control-sm" placeholder="Product name..." autocomplete="off">
                        <datalist id="returnFilterProductList"></datalist>
                    </div>
                    <div class="col-6 col-md-3">
                        <input type="text" id="returnFilterAttribute" list="returnFilterAttributeList" class="form-control form-control-sm" placeholder="Attribute..." autocomplete="off">
                        <datalist id="returnFilterAttributeList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="returnFilterPrice" list="returnFilterPriceList" class="form-control form-control-sm" placeholder="Price..." autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white" id="btnClearReturnStockFilters" title="Clear stock filters">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <datalist id="returnFilterPriceList"></datalist>
                    </div>
                </div>
                <div class="card border rounded-3 overflow-hidden bg-white">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" id="returnAvailableStockTable" style="font-size: 0.82rem;">
                            <thead class="bg-light text-muted text-uppercase sticky-top" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input m-0" id="returnStockSelectAll" title="Select all visible items" style="cursor: pointer;">
                                    </th>
                                    <th>Product / Code</th>
                                    <th>Category</th>
                                    <th>Attribute / Size</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end pe-3">Available</th>
                                </tr>
                            </thead>
                            <tbody id="returnAvailableStockTbody">
                                <?php
                                foreach (($availableReplacementStocks ?? []) as $rv):
                                    $rvQty = (int)($rv['available_qty'] ?? 0);
                                    if ($rvQty <= 0) continue;
                                    $rvPriceNum = (float)($rv['price'] ?? 0);
                                    $rvPriceStr = rtrim(rtrim(number_format($rvPriceNum, 2, '.', ''), '0'), '.');
                                    $rawRvCode = trim((string)($rv['product_code'] ?? ''));
                                    $fullRvCode = preg_match('/^\d+$/', $rawRvCode)
                                        ? (\App\Services\QrService::formatBrandVariantCode((int)$rv['id']) ?: ('GRMV' . str_pad($rawRvCode, 3, '0', STR_PAD_LEFT)))
                                        : ($rawRvCode ?: \App\Services\QrService::formatBrandVariantCode((int)$rv['id']));
                                    $rvCatParts = array_filter([
                                        trim((string)($rv['category_name'] ?? '')),
                                        trim((string)($rv['subcategory_name'] ?? '')),
                                    ]);
                                ?>
                                    <tr class="return-stock-row"
                                        data-variant-id="<?= (int)$rv['id'] ?>"
                                        data-concern-id="<?= (int)($rv['concern_id'] ?? 0) ?>"
                                        data-sku="<?= htmlspecialchars((string)($rv['product_code'] ?? '')) ?>"
                                        data-full-code="<?= htmlspecialchars((string)$fullRvCode) ?>"
                                        data-name="<?= htmlspecialchars((string)($rv['name'] ?? '')) ?>"
                                        data-size="<?= htmlspecialchars((string)($rv['size'] ?? 'Free')) ?>"
                                        data-category="<?= htmlspecialchars((string)($rv['category_name'] ?? '')) ?>"
                                        data-subcategory="<?= htmlspecialchars((string)($rv['subcategory_name'] ?? '')) ?>"
                                        data-attributes="<?= htmlspecialchars((string)($rv['attributes_text'] ?? '')) ?>"
                                        data-price="<?= htmlspecialchars($rvPriceStr) ?>"
                                        data-mrp="<?= htmlspecialchars((string)($rv['mrp'] ?? 0)) ?>"
                                        data-hsn="<?= htmlspecialchars((string)($rv['hsn_code'] ?? '')) ?>"
                                        data-gst="<?= htmlspecialchars((string)($rv['gst_rate'] ?? 0)) ?>"
                                        data-stock="<?= $rvQty ?>"
                                        style="cursor: pointer;">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input return-stock-row-check m-0" value="<?= (int)$rv['id'] ?>" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars((string)($rv['name'] ?? '')) ?></div>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars((string)$fullRvCode) ?></div>
                                        </td>
                                        <td class="text-muted small"><?= htmlspecialchars(implode(' / ', $rvCatParts) ?: '-') ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border fw-normal"><?= htmlspecialchars((string)($rv['attributes_text'] ?: ($rv['size'] ?: 'Free'))) ?></span>
                                        </td>
                                        <td class="text-end font-monospace fw-semibold">₹<?= number_format($rvPriceNum, 2) ?></td>
                                        <td class="text-end pe-3">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $rvQty ?> pcs</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="returnAvailableEmptyRow" style="display: none;">
                                    <td colspan="6" class="text-center text-muted py-4">No available stock items match your filter.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-2 px-3">
                <button type="button" class="btn btn-sm btn-success px-3 fw-semibold" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (\App\Core\Auth::can('return_exchange', 'edit')): ?>
<!-- Modal Edit Return -->
<div class="modal fade" id="modalEditReturn" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/m/return_exchange/update') ?>" method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="edit_return_id" value="">

            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1 text-primary"></i> Edit Return / Exchange Log</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Return No</label>
                    <input type="text" id="edit_return_no" class="form-control font-monospace" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Return Date *</label>
                    <input type="date" name="return_date" id="edit_return_date" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Return Reason / Notes</label>
                    <textarea name="reason" id="edit_return_reason" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Return Log</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal View Return -->
<div class="modal fade" id="modalViewReturn" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom px-4 py-3 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <span style="width: 36px; height: 36px; background: #e0f2fe; color: #0284c7; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.15rem;">
                        <i class="bi bi-arrow-return-left"></i>
                    </span>
                    <div>
                        <h6 class="modal-title fw-bold text-dark mb-0">Return / Replacement Exchange</h6>
                        <small class="badge bg-dark font-monospace" id="view_return_no"></small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between align-items-center p-3 rounded-3 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                    <div>
                        <span class="text-secondary small d-block">Transaction Type</span>
                        <span class="badge" id="view_return_type_badge">RETURN</span>
                    </div>
                    <div class="text-end">
                        <span class="text-secondary small d-block">Returned Qty Restocked</span>
                        <span class="fw-bold fs-5 text-success font-monospace" id="view_return_qty">+0.00</span>
                    </div>
                </div>

                <ul class="list-group list-group-flush small">
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-person text-primary me-2"></i>Customer:</span>
                        <strong class="text-dark" id="view_return_customer">-</strong>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-box-arrow-in-down text-primary me-2"></i>Returned Item:</span>
                        <strong class="text-dark" id="view_return_variant">-</strong>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-upc text-primary me-2"></i>Returned Product Code:</span>
                        <span class="badge bg-light text-dark border font-monospace" id="view_return_sku">-</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between" id="view_exchange_row" style="display: none;">
                        <span class="text-muted"><i class="bi bi-arrow-repeat text-primary me-2"></i>Exchange Replacement:</span>
                        <span class="text-danger fw-semibold" id="view_exchange_info">-</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-calendar-date text-primary me-2"></i>Return Date:</span>
                        <span class="font-monospace text-dark" id="view_return_date">-</span>
                    </li>
                    <li class="list-group-item px-0">
                        <span class="text-muted d-block mb-1"><i class="bi bi-chat-left-dots text-primary me-2"></i>Reason:</span>
                        <div class="text-dark p-2 bg-light rounded" id="view_return_reason">-</div>
                    </li>
                </ul>
            </div>
            <div class="modal-footer border-top px-4 py-2 bg-light">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
window.RETURN_EXCHANGE_CONFIG = <?= json_encode([
    'initialEditReturnId' => (int)($editRmaId ?? 0),
    'todayDate' => date('Y-m-d'),
    'customerInvoicesUrl' => \App\Core\Controller::url('/api/shop-returns/customer-invoices'),
    'invoiceDetailsUrl' => \App\Core\Controller::url('/api/shop-returns/invoice'),
    'editDetailsUrl' => \App\Core\Controller::url('/api/shop-returns/edit/'),
    'replacementLookupUrl' => \App\Core\Controller::url('/api/shop-returns/replacement'),
    'createReturnUrl' => \App\Core\Controller::url('/production/returns/store'),
    'updateReturnUrl' => \App\Core\Controller::url('/production/returns/update'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Core\Controller::assetUrl('/assets/js/return-exchange.js') ?>"></script>

<?php if (!empty($printReturn)): ?>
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
$headerSource = !empty($printInvoice) ? $printInvoice : $printReturn;
$inItems = $printReturn['in_items'] ?? [];
$outItems = $printReturn['out_items'] ?? [];
$totalInVal = array_reduce($inItems, static fn($c, $it) => $c + (float)($it['total_amount'] ?? 0), 0.0);
$totalOutVal = array_reduce($outItems, static fn($c, $it) => $c + (float)($it['total_amount'] ?? 0), 0.0);
$refundAmount = (float)($printReturn['refund_amount'] ?? 0);
$extraCharge = (float)($printReturn['extra_charge'] ?? 0);
$formatPrintGstRate = static function (array $item): string {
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
<div class="modal fade show d-block" id="modalPrintReturnReceipt" tabindex="-1" style="background: rgba(0,0,0,0.65); overflow-y: auto;" aria-modal="true" role="dialog">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 500px; width: calc(100% - 1rem); margin: 0.5rem auto;">
        <div class="modal-content border-0 shadow-lg p-3 bg-white" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-1">
                <?php $isCancelledReturn = strtoupper((string)($printReturn['status'] ?? '')) === 'CANCELLED'; ?>
                <span class="badge <?= $isCancelledReturn ? 'bg-danger' : 'bg-success' ?> text-uppercase fw-bold">
                    <i class="bi <?= $isCancelledReturn ? 'bi-x-circle' : 'bi-check-circle' ?> me-1"></i>
                    <?= strtoupper((string)($printReturn['type'] ?? 'RETURN')) ?> <?= $isCancelledReturn ? 'CANCELLED' : 'COMPLETED' ?>
                </span>
                <a href="<?= \App\Core\Controller::url('/m/return_exchange') ?>" class="btn-close" aria-label="Close"></a>
            </div>

            <!-- Printable Thermal POS Receipt Area (Original POS Bill + Return/Exchange Details) -->
            <div class="modal-body p-0">
                <div class="p-3 border rounded-3 bg-light font-monospace small" id="thermal_return_receipt_print_area" style="overflow-x: auto; font-weight: 700; color: #000;">
                    <?php include __DIR__ . '/partials/thermal_return_receipt.php'; ?>
                </div>

                <!-- Hidden A4 Print Area (Full Original POS Tax Invoice + Return & Exchange Details) -->
                <div class="d-none" id="a4_return_invoice_print_area">
                    <header class="a4-invoice-header">
                        <div>
                            <div class="a4-invoice-brand">
                                <?php if (!empty($headerSource['concern_logo'])): ?>
                                    <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($headerSource['concern_logo'])) ?>" alt="<?= htmlspecialchars($headerSource['concern_name'] ?? '') ?>">
                                <?php endif; ?>
                                <div class="a4-invoice-company-details">
                                    <h1><?= htmlspecialchars($headerSource['concern_name'] ?? '') ?></h1>
                                    <div><?= nl2br(htmlspecialchars($headerSource['concern_address'] ?: '')) ?></div>
                                    <div>Phone: <?= htmlspecialchars($headerSource['concern_phone'] ?: '-') ?></div>
                                    <div>GSTIN: <?= htmlspecialchars($headerSource['concern_gstin'] ?: '-') ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="a4-invoice-title">
                            <h2>TAX INVOICE</h2>
                            <?php if (!empty($printInvoice['voided_at'])): ?>
                                <strong style="color:#b91c1c;border:1px solid #b91c1c;padding:4px 8px;display:inline-block;margin-top:8px;">VOIDED <?= htmlspecialchars(date('d M Y H:i', strtotime($printInvoice['voided_at'])), ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php endif; ?>
                            <?php if ($isCancelledReturn): ?>
                                <strong style="color:#b91c1c;border:1px solid #b91c1c;padding:4px 8px;display:inline-block;margin-top:8px;">RETURN / EXCHANGE CANCELLED</strong>
                            <?php endif; ?>
                            <div>Original for recipient (with Return/Exchange)</div>
                        </div>
                    </header>

                    <?php if (!empty($printInvoice)): ?>
                        <section class="a4-invoice-parties">
                            <section class="a4-invoice-customer">
                                <h3>Bill To</h3>
                                <strong><?= htmlspecialchars($printInvoice['customer_name']) ?></strong>
                                <div>Phone: <?= htmlspecialchars($printInvoice['customer_phone'] ?: '-') ?></div>
                                <div>Email: <?= htmlspecialchars($printInvoice['customer_email'] ?: '-') ?></div>
                                <div>Address: <?= nl2br(htmlspecialchars($printInvoice['customer_address'] ?: '-')) ?></div>
                                <div>GSTIN: <?= htmlspecialchars($printInvoice['customer_gstin'] ?: '-') ?></div>
                                <div>Billing For: <?= stripos((string)($printInvoice['notes'] ?? ''), 'Billing For: company') !== false ? 'Company' : 'Customer' ?></div>
                            </section>
                            <section class="a4-invoice-meta">
                                <h3>Invoice Details</h3>
                                <div><strong>Invoice No.</strong><span><?= htmlspecialchars($printInvoice['invoice_no']) ?></span></div>
                                <div><strong>Invoice Date</strong><span><?= date('d M Y', strtotime($printInvoice['invoice_date'])) ?></span></div>
                                <div><strong>Payment Method</strong><span><?= htmlspecialchars($posPaymentMethodLabel($printInvoice['payment_method']), ENT_QUOTES, 'UTF-8') ?></span></div>
                                <div><strong>Payment Status</strong><span><?= htmlspecialchars($paymentStatusLabel, ENT_QUOTES, 'UTF-8') ?></span></div>
                                <div><strong>GST Pricing</strong><span><?= stripos((string)($printInvoice['notes'] ?? ''), 'GST Price Mode: include') !== false ? 'GST Included' : 'GST Excluded' ?></span></div>
                            </section>
                        </section>

                        <table class="a4-invoice-items">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Item Description</th>
                                    <th>HSN</th>
                                    <th>Size</th>
                                    <th class="number">Qty</th>
                                    <th class="number">MRP Price</th>
                                    <th class="number">Selling Price</th>
                                    <th class="number">GST %</th>
                                    <th class="number">Taxable Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($printItems as $index => $it): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>
                                            <?= htmlspecialchars($it['item_name']) ?>
                                            <?php if (!empty($it['scanned_code_display'])): ?>
                                                <small><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                                            <?php endif; ?>
                                            <?php if (!empty($it['is_coupon_applied'])): ?>
                                                <small style="color:var(--primary);font-weight:700;">Coupon Applied<?= !empty($printInvoice['applied_coupon_code']) ? ' (' . htmlspecialchars($printInvoice['applied_coupon_code']) . ')' : '' ?></small>
                                            <?php endif; ?>
                                            <?php if (!empty($it['batch_no'])): ?>
                                                <small>Batch <?= htmlspecialchars($it['batch_no']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars(trim((string)($it['hsn_code'] ?? '')) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($it['size'] ?: '-') ?></td>
                                        <td class="number"><?= number_format((float)$it['qty'], 0) ?></td>
                                        <td class="number">₹<?= number_format((float)$it['mrp_price'], 2) ?></td>
                                        <td class="number">₹<?= number_format((float)$it['selling_price'], 2) ?></td>
                                        <td class="number"><?= htmlspecialchars($formatPrintGstRate($it), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="number">₹<?= number_format((float)$it['total_price'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="a4-invoice-summary">
                            <div class="a4-invoice-discount">
                                <?php if ($printItemDiscountAmount > 0): ?>
                                    Item Discount (included in taxable subtotal): ₹<?= number_format($printItemDiscountAmount, 2) ?>
                                <?php endif; ?>
                            </div>
                            <table>
                                <tr><th>Taxable Subtotal</th><td>₹<?= number_format((float)$printInvoice['total_amount'], 2) ?></td></tr>
                                <?php if ($printGstType === 'both'): ?>
                                    <tr><th>CGST</th><td>₹<?= number_format($printCgstAmount, 2) ?></td></tr>
                                    <tr><th>SGST</th><td>₹<?= number_format($printSgstAmount, 2) ?></td></tr>
                                <?php elseif ($printGstType === 'igst'): ?>
                                    <tr><th>IGST</th><td>₹<?= number_format($printGstAmount, 2) ?></td></tr>
                                <?php else: ?>
                                    <tr><th>GST Exempt</th><td>₹<?= number_format($printGstAmount, 2) ?></td></tr>
                                <?php endif; ?>
                                <tr><th>Total GST</th><td>₹<?= number_format($printGstAmount, 2) ?></td></tr>
                                <?php if ($printCouponDiscountAmount > 0): ?>
                                    <tr><th>Coupon Discount</th><td>-₹<?= number_format($printCouponDiscountAmount, 2) ?></td></tr>
                                <?php endif; ?>
                                <?php if ((float)($printInvoice['shipping_amount'] ?? 0) > 0): ?>
                                    <tr><th>Shipping</th><td>₹<?= number_format((float)$printInvoice['shipping_amount'], 2) ?></td></tr>
                                <?php endif; ?>
                                <tr class="a4-invoice-total"><th>Invoice Total</th><td>₹<?= number_format((float)$printInvoice['net_amount'], 2) ?></td></tr>
                                <tr><th>Amount Paid</th><td>₹<?= number_format((float)($printInvoice['paid_amount'] ?? 0), 2) ?></td></tr>
                                <tr><th>Balance Due</th><td>₹<?= number_format(max(0, (float)$printInvoice['net_amount'] - (float)($printInvoice['paid_amount'] ?? 0)), 2) ?></td></tr>
                            </table>
                        </div>
                    <?php endif; ?>

                    <section class="a4-return-section">
                        <h3>Return / Exchange Details</h3>
                        <section class="a4-invoice-parties">
                            <section class="a4-invoice-customer">
                                <h3>Customer</h3>
                                <strong><?= htmlspecialchars($headerSource['customer_name'] ?? '-') ?></strong>
                                <div>Phone: <?= htmlspecialchars($headerSource['customer_phone'] ?? '-') ?></div>
                                <?php if (!empty($printReturn['reason'])): ?>
                                    <div>Reason: <?= htmlspecialchars($printReturn['reason']) ?></div>
                                <?php endif; ?>
                            </section>
                            <section class="a4-invoice-meta">
                                <h3>Return / Exchange Summary</h3>
                                <div><strong>Return No.</strong><span><?= htmlspecialchars($printReturn['return_no']) ?></span></div>
                                <div><strong>Return Date</strong><span><?= date('d M Y', strtotime($printReturn['return_date'])) ?></span></div>
                                <div><strong>Type</strong><span><?= htmlspecialchars(strtoupper((string)$printReturn['type'])) ?></span></div>
                                <div><strong>Settlement Mode</strong><span><?= htmlspecialchars(strtoupper((string)($printReturn['settlement_mode'] ?: 'CASH'))) ?></span></div>
                                <?php if (!empty($printReturn['processed_by_name'])): ?>
                                    <div><strong>Processed By</strong><span><?= htmlspecialchars($printReturn['processed_by_name']) ?></span></div>
                                <?php endif; ?>
                            </section>
                        </section>

                        <table class="a4-invoice-items">
                            <thead>
                                <tr>
                                    <th>#</th>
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
                                <?php $rIdx = 1; ?>
                                <?php foreach ($inItems as $it): ?>
                                    <tr>
                                        <td><?= $rIdx++ ?></td>
                                        <td><strong class="text-danger">RETURNED<br><small>Customer Credit</small></strong></td>
                                        <td>
                                            <?= htmlspecialchars($it['item_name']) ?>
                                            <?php if (!empty($it['scanned_code_display'])): ?>
                                                <small><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars(trim((string)($it['hsn_code'] ?? '')) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($it['size'] ?: '-') ?></td>
                                        <td class="number">-<?= number_format((float)$it['qty'], 0) ?></td>
                                        <td class="number">₹<?= number_format((float)($it['mrp_price'] ?? 0), 2) ?></td>
                                        <td class="number">₹<?= number_format((float)($it['selling_price'] ?? $it['unit_price']), 2) ?></td>
                                        <td class="number"><?= htmlspecialchars($formatPrintGstRate($it), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="number text-danger">-₹<?= number_format((float)$it['total_amount'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php foreach ($outItems as $it): ?>
                                    <tr>
                                        <td><?= $rIdx++ ?></td>
                                        <td><strong class="text-primary">REPLACEMENT<br><small>Customer Charge</small></strong></td>
                                        <td>
                                            <?= htmlspecialchars($it['item_name']) ?>
                                            <?php if (!empty($it['scanned_code_display'])): ?>
                                                <small><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars(trim((string)($it['hsn_code'] ?? '')) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($it['size'] ?: '-') ?></td>
                                        <td class="number">+<?= number_format((float)$it['qty'], 0) ?></td>
                                        <td class="number">₹<?= number_format((float)($it['mrp_price'] ?? 0), 2) ?></td>
                                        <td class="number">₹<?= number_format((float)($it['selling_price'] ?? $it['unit_price']), 2) ?></td>
                                        <td class="number"><?= htmlspecialchars($formatPrintGstRate($it), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="number text-primary">+₹<?= number_format((float)$it['total_amount'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="a4-invoice-summary">
                            <div></div>
                            <table>
                                <tr><th>Customer Credit (Returned)</th><td class="text-danger">-₹<?= number_format($totalInVal, 2) ?></td></tr>
                                <?php if (!empty($outItems)): ?>
                                    <tr><th>Customer Charge (Replacement)</th><td class="text-primary">+₹<?= number_format($totalOutVal, 2) ?></td></tr>
                                <?php endif; ?>
                                <?php if ($refundAmount > 0): ?>
                                    <tr class="a4-invoice-total"><th>Refund Amount</th><td>₹<?= number_format($refundAmount, 2) ?></td></tr>
                                <?php elseif ($extraCharge > 0): ?>
                                    <tr class="a4-invoice-total"><th>Extra Paid</th><td>₹<?= number_format($extraCharge, 2) ?></td></tr>
                                <?php else: ?>
                                    <tr class="a4-invoice-total"><th>Balance Settled</th><td>₹0.00</td></tr>
                                <?php endif; ?>
                            </table>
                        </div>
                    </section>

                    <footer class="a4-invoice-footer">
                        <div>Thank you for your business.</div>
                        <div class="a4-invoice-signature">Authorized Signatory</div>
                    </footer>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2 pt-3">
                <a href="<?= \App\Core\Controller::url('/m/return_exchange') ?>" class="btn btn-outline-secondary px-3" style="border-radius: 9999px;">
                    Close
                </a>
                <button type="button" class="btn btn-outline-primary fw-bold shadow-sm" onclick="printReturnReceiptArea('a4')" style="border-radius: 9999px;">
                    <i class="bi bi-file-earmark-pdf me-1"></i> A4 Format
                </button>
                <button type="button" class="btn btn-primary fw-bold shadow-sm" onclick="printReturnReceiptArea('pos')" style="border-radius: 9999px; background: var(--primary);">
                    <i class="bi bi-printer me-1"></i> POS Format
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

