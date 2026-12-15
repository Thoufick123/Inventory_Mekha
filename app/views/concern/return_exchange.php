<div class="container-fluid px-0">
    <style>
        .re-compact-table {
            font-size: 0.78rem;
            font-variant-numeric: tabular-nums;
        }
        .re-compact-table > :not(caption) > * > * {
            padding: 0.24rem 0.45rem;
            vertical-align: middle;
            line-height: 1.25;
        }
        .re-compact-table thead th {
            font-size: 0.68rem;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: #64748b;
            white-space: nowrap;
            padding-top: 0.34rem;
            padding-bottom: 0.34rem;
        }
        .re-compact-table th,
        .re-compact-table td:not([colspan]) {
            white-space: nowrap;
        }
        .re-compact-table .badge {
            font-size: 0.67rem;
            padding: 0.22em 0.45em;
        }
        .re-action-btn {
            width: 24px;
            height: 24px;
            padding: 0 !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 5px !important;
            font-size: 0.74rem !important;
        }
        .re-truncate {
            max-width: 160px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            display: inline-block;
            vertical-align: middle;
        }
    </style>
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
                        <th>Scanned Codes</th>
                        <th>Reason</th>
                        <th>Date</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($returns)): ?>
                        <tr><td colspan="11" class="text-center py-4 text-muted">No returns or exchanges recorded.</td></tr>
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
                                        <span class="text-danger fw-bold ms-1">-<?= number_format($r['exchange_qty'], 2) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">None (Pure Return)</span>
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
                            <tr><th>Old Product Item &amp; Piece Tags</th><th class="text-center">Sold</th><th class="text-center">Return Qty</th><th>Condition</th><th class="text-end">Unit Rate</th><th class="text-end">Line Credit</th></tr>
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
document.addEventListener('DOMContentLoaded', function() {
    const lookupForm = document.getElementById('shopReturnLookupForm');
    const lookupButton = document.getElementById('shop_return_lookup_button');
    const lookupStatus = document.getElementById('shop_return_lookup_status');
    const invoiceList = document.getElementById('shop_return_invoice_list');
    const returnForm = document.getElementById('shopReturnForm');
    const invoiceItemsBody = document.getElementById('shop_return_invoice_items');
    const replacementItemsBody = document.getElementById('shop_return_replacement_items');
    const replacementForm = document.getElementById('shop_return_replacement_form');
    const replacementSkuInput = document.getElementById('shop_return_replacement_sku');
    const replacementItems = [];
    let activeInvoice = null;
    let invoiceItems = [];
    let returnType = 'RETURN';
    let activeEditReturnId = 0;
    const initialEditReturnId = <?= (int)($editRmaId ?? 0) ?>;
    const todayDate = <?= json_encode(date('Y-m-d')) ?>;
    const customerInvoicesUrl = <?= json_encode(\App\Core\Controller::url('/api/shop-returns/customer-invoices')) ?>;
    const invoiceDetailsUrl = <?= json_encode(\App\Core\Controller::url('/api/shop-returns/invoice')) ?>;
    const editDetailsUrl = <?= json_encode(\App\Core\Controller::url('/api/shop-returns/edit/')) ?>;
    const replacementLookupUrl = <?= json_encode(\App\Core\Controller::url('/api/shop-returns/replacement')) ?>;
    const createReturnUrl = <?= json_encode(\App\Core\Controller::url('/production/returns/store')) ?>;
    const updateReturnUrl = <?= json_encode(\App\Core\Controller::url('/production/returns/update')) ?>;

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function(character) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[character];
        });
    }

    function formatMoney(value) {
        return '₹' + (Number(value) || 0).toFixed(2);
    }

    function roundMoney(value) {
        return Math.round((Number(value) || 0) * 100) / 100;
    }

    function calculateReplacementAmounts(item, quantity) {
        const configuredRate = item.gst_rate === null || item.gst_rate === undefined || item.gst_rate === ''
            ? null
            : Number(item.gst_rate);
        const isExempt = activeInvoice && activeInvoice.gst_type === 'exempt';
        const gstRate = isExempt ? 0 : (configuredRate === null ? 0 : configuredRate);
        const priceMode = activeInvoice && activeInvoice.gst_price_mode === 'include' ? 'include' : 'exclude';
        const grossAmount = Math.round(Number(item.price) * quantity * 100) / 100;
        let taxAmount = 0;
        let totalAmount = grossAmount;

        if (priceMode === 'include' && gstRate > 0) {
            const taxableAmount = Math.round((grossAmount / (1 + gstRate / 100)) * 100) / 100;
            taxAmount = Math.round((grossAmount - taxableAmount) * 100) / 100;
        } else {
            taxAmount = Math.round((grossAmount * gstRate / 100) * 100) / 100;
            totalAmount = Math.round((grossAmount + taxAmount) * 100) / 100;
        }

        return {
            taxAmount: taxAmount,
            totalAmount: totalAmount,
            gstLabel: isExempt
                ? 'Exempt'
                : (configuredRate === null ? 'Not set' : gstRate.toFixed(2) + '%')
        };
    }

    function showFormError(message) {
        const error = document.getElementById('shop_return_form_error');
        error.textContent = message;
        error.classList.remove('d-none');
    }

    function clearFormError() {
        const error = document.getElementById('shop_return_form_error');
        error.textContent = '';
        error.classList.add('d-none');
    }

    function renderInvoices(invoices) {
        invoiceList.innerHTML = '';
        if (!invoices.length) {
            invoiceList.classList.add('d-none');
            lookupStatus.innerHTML = '<span class="text-warning">No POS bills or invoices found for this phone number or bill number.</span>';
            return;
        }

        lookupStatus.innerHTML = '<span class="text-primary fw-semibold">Found ' + invoices.length + ' invoice(s). Select a bill to continue.</span>';
        invoices.forEach(function(invoice) {
            const alreadyUsed = Number(invoice.already_used) === 1;
            const date = String(invoice.created_at || invoice.invoice_date || '').replace('T', ' ');
            const button = alreadyUsed
                ? '<button type="button" class="btn btn-sm btn-outline-secondary" disabled>Already Used</button>'
                : '<button type="button" class="btn btn-sm btn-outline-success" data-select-invoice="' + Number(invoice.invoice_id) + '">Select Bill</button>';
            const item = document.createElement('div');
            item.className = 'list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2';
            item.innerHTML =
                '<div class="font-monospace fw-semibold text-primary">' + escapeHtml(invoice.invoice_no) + '</div>' +
                '<div class="small text-muted flex-grow-1 text-md-end">' +
                    escapeHtml(invoice.customer_name) + ' · ' + escapeHtml(date) +
                    (invoice.concern_name ? ' · ' + escapeHtml(invoice.concern_name) : '') +
                '</div>' +
                '<strong class="text-success">' + formatMoney(invoice.net_amount) + '</strong>' +
                button;
            invoiceList.appendChild(item);
        });
        invoiceList.classList.remove('d-none');
    }

    async function lookupCustomerInvoices(event) {
        if (event) event.preventDefault();
        const searchTerm = document.getElementById('shop_return_phone').value.trim();
        if (!searchTerm) return;

        lookupButton.disabled = true;
        lookupStatus.innerHTML = '<span class="text-primary"><i class="bi bi-arrow-repeat me-1"></i>Searching POS bills and customer invoices...</span>';
        invoiceList.classList.add('d-none');
        try {
            const editQuery = activeEditReturnId ? '&edit_return_id=' + encodeURIComponent(activeEditReturnId) : '';
            const response = await fetch(customerInvoicesUrl + '?query=' + encodeURIComponent(searchTerm) + editQuery, {headers: {'Accept': 'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Invoice lookup failed.');
            renderInvoices(data.invoices || []);
        } catch (error) {
            lookupStatus.innerHTML = '<span class="text-danger">' + escapeHtml(error.message) + '</span>';
        } finally {
            lookupButton.disabled = false;
        }
    }

    function renderInvoiceItems() {
        if (!invoiceItems.length) {
            invoiceItemsBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">This invoice has no item lines.</td></tr>';
            return;
        }
        invoiceItemsBody.innerHTML = invoiceItems.map(function(item, index) {
            const pieceTag = item.tag_code ? String(item.tag_code) : '';
            const itemCode = pieceTag ? 'Piece Tag: ' + pieceTag : String(item.product_code || '');
            const invoiceScannedCodes = Array.isArray(item.invoice_scanned_codes) ? item.invoice_scanned_codes : [];
            const returnScannedCodes = Array.isArray(item.return_scanned_codes) ? item.return_scanned_codes : [];
            const returnCondition = item.return_condition || 'Good (Restock)';
            const label = escapeHtml(itemCode) + ' · ' + escapeHtml(item.product_name) +
                (item.size ? ' · Size: ' + escapeHtml(item.size) : '');
            return '<tr data-invoice-line="' + index + '" data-sku="' + escapeHtml(item.product_code) + '" data-tag-code="' + escapeHtml(item.tag_code) + '">' +
                '<td><strong class="d-block">' + label + '</strong><small class="text-muted d-block">Product Code: ' + escapeHtml(item.product_code) + '</small>' +
                    (invoiceScannedCodes.length ? '<small class="text-muted d-block">Invoice scanned: ' + escapeHtml(invoiceScannedCodes.join(', ')) + '</small>' : '') +
                    '<small class="text-primary d-block shop-return-scanned-code ' + (returnScannedCodes.length ? '' : 'd-none') + '">' +
                        (returnScannedCodes.length ? 'Return scanned: ' + escapeHtml(returnScannedCodes.join(', ')) : '') +
                    '</small></td>' +
                '<td class="text-center">' + Number(item.sold_qty) + '</td>' +
                '<td class="text-center"><input type="number" class="form-control form-control-sm text-center shop-return-qty" min="0" max="' + Number(item.sold_qty) + '" step="1" value="' + Number(item.return_qty || 0) + '" aria-label="Return quantity for ' + escapeHtml(item.product_code) + '"></td>' +
                '<td><select class="form-select form-select-sm shop-return-condition" aria-label="Condition for ' + escapeHtml(item.product_code) + '">' +
                    '<option value="Good (Restock)" ' + (returnCondition === 'Good (Restock)' ? 'selected' : '') + '>Good (Restock)</option>' +
                    '<option value="Damaged (Do Not Restock)" ' + (returnCondition === 'Damaged (Do Not Restock)' ? 'selected' : '') + '>Damaged (Do Not Restock)</option>' +
                '</select></td>' +
                '<td class="text-end font-monospace">' + formatMoney(item.paid_unit_price) + '</td>' +
                '<td class="text-end fw-bold font-monospace shop-return-line-credit">₹0.00</td>' +
            '</tr>';
        }).join('');
        document.getElementById('shop_return_selected_count').textContent = '0 of ' + invoiceItems.length + ' line item(s) · 0 pcs';
    }

    function renderReplacementItems() {
        if (!replacementItems.length) {
            replacementItemsBody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Scan a replacement product from shop stock.</td></tr>';
            return;
        }
        replacementItemsBody.innerHTML = replacementItems.map(function(item, index) {
            const scannedCodes = Array.isArray(item.scanned_codes) ? item.scanned_codes : [];
            const lineAmounts = calculateReplacementAmounts(item, Number(item.qty));
            return '<tr data-replacement-index="' + index + '">' +
                '<td><strong class="d-block">' + escapeHtml(item.name) + '</strong><small class="text-muted font-monospace d-block">' + escapeHtml(item.product_code) + '</small>' +
                    (scannedCodes.length ? '<small class="text-primary font-monospace d-block">Scanned: ' + escapeHtml(scannedCodes.join(', ')) + '</small>' : '') + '</td>' +
                '<td class="text-center">' + Number(item.available_qty) + '</td>' +
                '<td class="text-center"><input type="number" class="form-control form-control-sm text-center shop-replacement-qty" min="0" max="' + Number(item.available_qty) + '" step="1" value="' + Number(item.qty) + '" aria-label="Replacement quantity for ' + escapeHtml(item.product_code) + '"></td>' +
                '<td class="text-end font-monospace">' + formatMoney(item.price) + '</td>' +
                '<td class="text-end"><span class="shop-replacement-gst-rate">' + escapeHtml(lineAmounts.gstLabel) + '</span><small class="d-block text-muted shop-replacement-gst-amount">' + formatMoney(lineAmounts.taxAmount) + '</small></td>' +
                '<td class="text-end fw-bold font-monospace">' + formatMoney(lineAmounts.totalAmount) + '</td>' +
                '<td><button type="button" class="btn btn-sm btn-link text-danger p-0 shop-remove-replacement" aria-label="Remove ' + escapeHtml(item.product_code) + '"><i class="bi bi-x-circle"></i></button></td>' +
            '</tr>';
        }).join('');
    }

    function setReturnType(type) {
        if (type === 'RETURN' && returnType === 'EXCHANGE') {
            replacementItems.length = 0;
            renderReplacementItems();
        }
        returnType = type;
        document.getElementById('shop_return_type').value = type;
        document.getElementById('shop_return_payment_section').classList.toggle('d-none', type !== 'RETURN');
        document.getElementById('shop_return_replacement_section').classList.toggle('d-none', type !== 'EXCHANGE');
        if (type === 'EXCHANGE') {
            document.getElementById('shop_return_settlement_mode').value = 'Exchange Adjustment';
        } else {
            const selectedPayment = document.querySelector('.shop-return-payment.active');
            document.getElementById('shop_return_settlement_mode').value = selectedPayment
                ? selectedPayment.getAttribute('data-settlement')
                : 'Cash';
        }
        document.querySelectorAll('.shop-return-action').forEach(function(button) {
            button.classList.toggle('active', button.getAttribute('data-return-type') === type);
        });
        updateReturnTotals();
    }

    function updateReturnTotals() {
        let returnAmount = 0;
        let selectedLineCount = 0;
        let selectedQty = 0;
        invoiceItemsBody.querySelectorAll('tr[data-invoice-line]').forEach(function(row) {
            const index = Number(row.getAttribute('data-invoice-line'));
            const item = invoiceItems[index];
            const qtyInput = row.querySelector('.shop-return-qty');
            const quantity = Math.min(Number(item.sold_qty), Math.max(0, Number(qtyInput.value) || 0));
            const lineCredit = quantity * Number(item.paid_unit_price);
            row.querySelector('.shop-return-line-credit').textContent = formatMoney(lineCredit);
            returnAmount += lineCredit;
            if (quantity > 0) {
                selectedLineCount += 1;
                selectedQty += quantity;
            }
        });

        let replacementAmount = 0;
        replacementItemsBody.querySelectorAll('tr[data-replacement-index]').forEach(function(row) {
            const index = Number(row.getAttribute('data-replacement-index'));
            const item = replacementItems[index];
            const qtyInput = row.querySelector('.shop-replacement-qty');
            item.qty = Math.min(Number(item.available_qty), Math.max(0, Number(qtyInput.value) || 0));
            const lineAmounts = calculateReplacementAmounts(item, item.qty);
            row.querySelector('.shop-replacement-gst-rate').textContent = lineAmounts.gstLabel;
            row.querySelector('.shop-replacement-gst-amount').textContent = formatMoney(lineAmounts.taxAmount);
            row.children[5].textContent = formatMoney(lineAmounts.totalAmount);
            replacementAmount += lineAmounts.totalAmount;
        });

        document.getElementById('shop_return_selected_count').textContent =
            selectedLineCount + ' of ' + invoiceItems.length + ' line item(s) · ' + selectedQty + ' pcs';
        document.getElementById('shop_return_paid_total').textContent = '-' + formatMoney(returnAmount);
        document.getElementById('shop_return_replacement_total').textContent = '+' + formatMoney(replacementAmount);
        updateBillPreview();
        const balance = document.getElementById('shop_return_balance');
        if (returnType === 'RETURN') {
            balance.textContent = 'Refund Customer: ' + formatMoney(returnAmount);
            balance.className = 'text-danger';
        } else {
            const difference = replacementAmount - returnAmount;
            if (difference > 0) {
                balance.textContent = 'Customer Pays Extra: ' + formatMoney(difference);
                balance.className = 'text-primary';
            } else if (difference < 0) {
                balance.textContent = 'Refund Customer: ' + formatMoney(Math.abs(difference));
                balance.className = 'text-danger';
            } else {
                balance.textContent = 'Even Exchange (' + formatMoney(returnAmount) + ')';
                balance.className = 'text-success';
            }

        }
    }

    function updateBillPreview() {
                const preview = document.getElementById('shop_return_bill_preview');
                if (!preview) return;
                preview.classList.toggle('d-none', returnType !== 'EXCHANGE');
                if (!activeInvoice || returnType !== 'EXCHANGE') return;

                const previewRows = [];
                let taxableSubtotal = 0;
                let taxTotal = 0;
                let originalTaxableSubtotal = 0;
                let retainedOriginalTaxable = 0;

                invoiceItems.forEach(function(item) {
                    const soldQty = Number(item.sold_qty) || 0;
                    originalTaxableSubtotal += Number(item.total_price) || 0;
                    const row = invoiceItemsBody.querySelector('tr[data-invoice-line="' + invoiceItems.indexOf(item) + '"]');
                    const returnQty = row ? Math.min(soldQty, Math.max(0, Number(row.querySelector('.shop-return-qty').value) || 0)) : 0;
                    const remainingQty = Math.max(0, soldQty - returnQty);
                    if (remainingQty <= 0) return;

                    const ratio = soldQty > 0 ? remainingQty / soldQty : 0;
                    const lineTaxable = roundMoney((Number(item.total_price) || 0) * ratio);
                    const recordedTax = item.gst_amount === null || item.gst_amount === ''
                        ? NaN
                        : Number(item.gst_amount);
                    const fallbackTax = lineTaxable * (Number(item.gst_rate) || 0) / 100;
                    const lineTax = roundMoney((Number.isFinite(recordedTax) ? recordedTax : fallbackTax) * ratio);
                    const lineTotal = roundMoney(lineTaxable + lineTax);
                    taxableSubtotal += lineTaxable;
                    taxTotal += lineTax;
                    retainedOriginalTaxable += lineTaxable;
                    previewRows.push({
                        name: item.product_name,
                        action: 'Retained',
                        code: item.product_code,
                        hsn: item.hsn_code || '-',
                        qty: remainingQty,
                        mrp: Number(item.mrp_price) || 0,
                        selling: Number(item.unit_price) || 0,
                        gstRate: Number(item.gst_rate) || 0,
                        tax: lineTax,
                        taxable: lineTaxable,
                        total: lineTotal
                    });
                });

                replacementItems.forEach(function(item) {
                    const qty = Number(item.qty) || 0;
                    if (qty <= 0) return;
                    const amounts = calculateReplacementAmounts(item, qty);
                    const taxable = roundMoney(amounts.totalAmount - amounts.taxAmount);
                    taxableSubtotal += taxable;
                    taxTotal += amounts.taxAmount;
                    previewRows.push({
                        name: item.name,
                        action: 'Replacement',
                        code: item.product_code,
                        hsn: item.hsn_code || '-',
                        qty: qty,
                        mrp: Number(item.mrp) || 0,
                        selling: Number(item.price) || 0,
                        gstRate: amounts.gstLabel,
                        tax: amounts.taxAmount,
                        taxable: taxable,
                        total: amounts.totalAmount
                    });
                });

                const originalDiscount = Number(activeInvoice.discount_amount) || 0;
                const discountRatio = originalTaxableSubtotal > 0 ? retainedOriginalTaxable / originalTaxableSubtotal : 0;
                const adjustedDiscount = roundMoney(Math.min(originalDiscount, originalDiscount * discountRatio));
                const shipping = Number(activeInvoice.shipping_amount) || 0;
                const newBillTotal = roundMoney(taxableSubtotal + taxTotal + shipping - adjustedDiscount);

                document.getElementById('shop_return_preview_customer').textContent = activeInvoice.customer_name || '-';
                document.getElementById('shop_return_preview_address').textContent = activeInvoice.customer_address
                    ? ' · ' + activeInvoice.customer_address
                    : '';
                document.getElementById('shop_return_preview_items').innerHTML = previewRows.length
                    ? previewRows.map(function(row) {
                        const gstLabel = typeof row.gstRate === 'string'
                            ? row.gstRate
                            : (row.gstRate > 0 ? row.gstRate.toFixed(2) + '%' : 'Exempt');
                        return '<tr>' +
                            '<td><span class="badge ' + (row.action === 'Retained' ? 'bg-secondary-subtle text-secondary' : 'bg-primary-subtle text-primary') + ' mb-1">' + escapeHtml(row.action) + '</span><strong class="d-block">' + escapeHtml(row.name) + '</strong><small class="text-muted font-monospace">' + escapeHtml(row.code) + '</small></td>' +
                            '<td class="font-monospace">' + escapeHtml(row.hsn) + '</td>' +
                            '<td class="text-center">' + Number(row.qty) + '</td>' +
                            '<td class="text-end">' + formatMoney(row.mrp) + '</td>' +
                            '<td class="text-end">' + formatMoney(row.selling) + '</td>' +
                            '<td class="text-end">' + escapeHtml(gstLabel) + '<small class="d-block text-muted">' + formatMoney(row.tax) + '</small></td>' +
                            '<td class="text-end fw-bold">' + (row.action === 'Replacement' ? '+' : '') + formatMoney(row.total) + '</td>' +
                        '</tr>';
                    }).join('')
                    : '<tr><td colspan="7" class="text-center text-muted py-3">Select returned quantities and add a replacement product.</td></tr>';
                document.getElementById('shop_return_preview_subtotal').textContent = formatMoney(taxableSubtotal);
                document.getElementById('shop_return_preview_tax').textContent = formatMoney(taxTotal);
                document.getElementById('shop_return_preview_discount').textContent = formatMoney(adjustedDiscount);
                document.getElementById('shop_return_preview_shipping').textContent = formatMoney(shipping);
                document.getElementById('shop_return_preview_total').textContent = formatMoney(newBillTotal);
    }

    async function loadInvoice(invoiceId, editData = null) {
        clearFormError();
        lookupStatus.innerHTML = '<span class="text-primary">Loading invoice items...</span>';
        try {
            let data = editData;
            if (!data) {
                const editQuery = activeEditReturnId ? '&edit_return_id=' + encodeURIComponent(activeEditReturnId) : '';
                const response = await fetch(invoiceDetailsUrl + '?invoice_id=' + encodeURIComponent(invoiceId) + editQuery, {headers: {'Accept': 'application/json'}});
                data = await response.json();
                if (!response.ok || !data.success) throw new Error(data.message || 'Could not load invoice.');
            }
            activeInvoice = data.invoice;
            invoiceItems = data.items || [];
            const isEditing = activeEditReturnId > 0;
            if (!isEditing || editData) {
                replacementItems.length = 0;
            }
            document.getElementById('shop_return_invoice_id').value = activeInvoice.id;
            document.getElementById('shop_return_customer_id').value = activeInvoice.customer_id;
            document.getElementById('shop_return_concern_id').value = activeInvoice.concern_id;
            document.getElementById('shop_return_summary_invoice').textContent = activeInvoice.invoice_no;
            document.getElementById('shop_return_summary_customer').textContent = activeInvoice.customer_name + ' · ' + activeInvoice.customer_phone;
            document.getElementById('shop_return_summary_date').textContent = activeInvoice.invoice_date;
            document.getElementById('shop_return_summary_total').textContent = formatMoney(activeInvoice.net_amount);
            if (editData) {
                const currentReturn = editData.return;
                activeEditReturnId = Number(currentReturn.id);
                document.getElementById('shop_return_id').value = activeEditReturnId;
                document.getElementById('shop_return_date').value = String(currentReturn.return_date || '').substring(0, 10);
                document.getElementById('shop_return_reason').value = currentReturn.reason || '';
                document.getElementById('shop_return_settlement_reference_input').value = currentReturn.settlement_reference || '';
                document.getElementById('shop_return_photo_url').value = currentReturn.photo_url || '';
                returnType = currentReturn.type || 'RETURN';
                document.getElementById('shop_return_settlement_mode').value = currentReturn.settlement_mode || 'Cash';
                replacementItems.push(...(editData.out_items || []));
                document.getElementById('shop_return_change_invoice').classList.remove('d-none');
                document.getElementById('modalShopReturnTitle').textContent = 'Edit Return / Exchange';
                document.getElementById('shop_return_process_button').innerHTML = '<i class="bi bi-check2-circle me-1"></i> Save Return / Exchange';
                returnForm.action = updateReturnUrl;
            } else if (!isEditing) {
                activeEditReturnId = 0;
                document.getElementById('shop_return_id').value = '';
                document.getElementById('shop_return_date').value = todayDate;
                document.getElementById('shop_return_reason').value = '';
                document.getElementById('shop_return_settlement_reference_input').value = '';
                document.getElementById('shop_return_photo_url').value = '';
                document.getElementById('shop_return_settlement_mode').value = 'Cash';
                document.getElementById('shop_return_change_invoice').classList.add('d-none');
                document.getElementById('modalShopReturnTitle').textContent = 'Step 2: Select Items & Action Type';
                document.getElementById('shop_return_process_button').innerHTML = '<i class="bi bi-check2-circle me-1"></i> Process Shop Return / Exchange';
                returnForm.action = createReturnUrl;
            } else {
                document.getElementById('shop_return_change_invoice').classList.remove('d-none');
            }
            document.querySelectorAll('.shop-return-payment').forEach(function(button) {
                button.classList.toggle('active', button.getAttribute('data-settlement') === document.getElementById('shop_return_settlement_mode').value);
            });
            renderInvoiceItems();
            renderReplacementItems();
            setReturnType(returnType);
            lookupStatus.innerHTML = '<span class="text-success">Invoice loaded. Select the items being returned.</span>';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalShopReturn')).show();
        } catch (error) {
            lookupStatus.innerHTML = '<span class="text-danger">' + escapeHtml(error.message) + '</span>';
        }
    }

    async function addReplacement() {
        if (!activeInvoice) return;
        const sku = replacementSkuInput.value.trim();
        if (!sku) return;
        clearFormError();
        const button = document.getElementById('shop_return_add_replacement');
        button.disabled = true;
        try {
            const returnQuery = activeEditReturnId ? '&return_id=' + encodeURIComponent(activeEditReturnId) : '';
            const url = replacementLookupUrl + '?invoice_id=' + encodeURIComponent(activeInvoice.id) + '&sku=' + encodeURIComponent(sku) + returnQuery;
            const response = await fetch(url, {headers: {'Accept': 'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Replacement product lookup failed.');
            const variant = data.variant;
            if (Number(variant.available_qty) <= 0) throw new Error('Replacement product has no good available shop stock.');
            const existing = replacementItems.find(function(item) { return Number(item.id) === Number(variant.id); });
            if (existing) {
                if (Number(existing.qty) + 1 > Number(existing.available_qty)) throw new Error('Requested replacement quantity exceeds available stock.');
                existing.qty = Number(existing.qty) + 1;
                if (!Array.isArray(existing.scanned_codes)) existing.scanned_codes = [];
                existing.scanned_codes.push(sku);
            } else {
                replacementItems.push({
                    id: Number(variant.id),
                    product_code: variant.product_code,
                    name: variant.name,
                    size: variant.size,
                    price: Number(variant.price),
                    mrp: Number(variant.mrp) || 0,
                    hsn_code: variant.hsn_code || '',
                    gst_rate: variant.gst_rate === null || variant.gst_rate === undefined
                        ? null
                        : Number(variant.gst_rate),
                    available_qty: Number(variant.available_qty),
                    qty: 1,
                    scanned_codes: [sku]
                });
            }
            replacementSkuInput.value = '';
            renderReplacementItems();
            updateReturnTotals();
        } catch (error) {
            showFormError(error.message);
        } finally {
            button.disabled = false;
            replacementSkuInput.focus();
        }
    }

    lookupForm.addEventListener('submit', lookupCustomerInvoices);
    document.getElementById('shop_return_change_invoice').addEventListener('click', function() {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalShopReturn')).hide();
        lookupStatus.innerHTML = '<span class="text-primary">Choose the invoice to keep or change for this return.</span>';
        document.getElementById('shop_return_phone').focus();
    });
    invoiceList.addEventListener('click', function(event) {
        const button = event.target.closest('[data-select-invoice]');
        if (button) loadInvoice(button.getAttribute('data-select-invoice'));
    });
    document.querySelectorAll('.shop-return-action').forEach(function(button) {
        button.addEventListener('click', function() {
            setReturnType(button.getAttribute('data-return-type'));
        });
    });
    document.querySelectorAll('.shop-return-payment').forEach(function(button) {
        button.addEventListener('click', function() {
            document.querySelectorAll('.shop-return-payment').forEach(function(option) {
                option.classList.toggle('active', option === button);
            });
            document.getElementById('shop_return_settlement_mode').value = button.getAttribute('data-settlement');
        });
    });
    invoiceItemsBody.addEventListener('input', updateReturnTotals);
    invoiceItemsBody.addEventListener('change', updateReturnTotals);
    document.getElementById('shop_return_scan_item').addEventListener('click', function() {
        const scannedCode = document.getElementById('shop_return_item_search').value.trim();
        const scanCode = scannedCode.toUpperCase();
        if (!scanCode) return;
        const matchingIndexes = [];
        invoiceItems.forEach(function(item, index) {
            const codes = [item.product_code, item.tag_code, item.variant_id].concat(
                Array.isArray(item.invoice_scanned_codes) ? item.invoice_scanned_codes : []
            );
            if (codes.some(function(code) { return String(code || '').trim().toUpperCase() === scanCode; })) {
                matchingIndexes.push(index);
            }
        });
        if (!matchingIndexes.length) {
            showFormError('This SKU or product tag is not on the selected invoice.');
            return;
        }
        const index = matchingIndexes.find(function(lineIndex) {
            const input = invoiceItemsBody.querySelectorAll('.shop-return-qty')[lineIndex];
            return Number(input.value) < Number(input.max);
        });
        if (index === undefined) {
            showFormError('The full sold quantity is already selected for this invoice item.');
            return;
        }
        clearFormError();
        invoiceItemsBody.querySelectorAll('.shop-return-scanned-row').forEach(function(row) {
            row.classList.remove('shop-return-scanned-row');
        });
        const scannedRow = invoiceItemsBody.querySelector('tr[data-invoice-line="' + index + '"]');
        scannedRow.classList.add('shop-return-scanned-row');
        scannedRow.scrollIntoView({behavior: 'smooth', block: 'center'});
        const input = invoiceItemsBody.querySelectorAll('.shop-return-qty')[index];
        input.value = Number(input.value) + 1;
        const item = invoiceItems[index];
        if (!Array.isArray(item.return_scanned_codes)) item.return_scanned_codes = [];
        item.return_scanned_codes.push(scannedCode);
        const scanDetails = scannedRow.querySelector('.shop-return-scanned-code');
        scanDetails.textContent = 'Return scanned: ' + item.return_scanned_codes.join(', ');
        scanDetails.classList.remove('d-none');
        document.getElementById('shop_return_item_search').value = '';
        updateReturnTotals();
        document.getElementById('shop_return_item_search').focus();
    });
    document.getElementById('shop_return_item_search').addEventListener('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            document.getElementById('shop_return_scan_item').click();
        }
    });
    document.getElementById('shop_return_add_replacement').addEventListener('click', addReplacement);
    replacementSkuInput.addEventListener('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            addReplacement();
        }
    });
    replacementItemsBody.addEventListener('input', updateReturnTotals);
    replacementItemsBody.addEventListener('click', function(event) {
        const button = event.target.closest('.shop-remove-replacement');
        if (!button) return;
        const row = button.closest('tr[data-replacement-index]');
        replacementItems.splice(Number(row.getAttribute('data-replacement-index')), 1);
        renderReplacementItems();
        updateReturnTotals();
        syncReturnAvailableStockCheckboxes();
    });

    const returnFilterIds = ['returnFilterCategory', 'returnFilterSubcategory', 'returnFilterProduct', 'returnFilterAttribute', 'returnFilterPrice'];
    function populateReturnFilterDatalist(listId, values) {
        const dl = document.getElementById(listId);
        if (!dl) return;
        dl.innerHTML = '';
        Array.from(new Set(values.filter(v => String(v || '').trim() !== '')))
            .sort((a, b) => String(a).localeCompare(String(b), undefined, { numeric: true }))
            .forEach(val => {
                const opt = document.createElement('option');
                opt.value = val;
                dl.appendChild(opt);
            });
    }

    function syncReturnAvailableStockCheckboxes() {
        const rows = Array.from(document.querySelectorAll('#returnAvailableStockTbody tr.return-stock-row'));
        let visibleCount = 0;
        let checkedVisibleCount = 0;
        rows.forEach(row => {
            const vid = String(row.dataset.variantId || '');
            const cb = row.querySelector('.return-stock-row-check');
            if (!cb) return;
            cb.checked = replacementItems.some(it => String(it.id) === vid);
            if (row.style.display !== 'none') {
                visibleCount++;
                if (cb.checked) checkedVisibleCount++;
            }
        });
        const selectAll = document.getElementById('returnStockSelectAll');
        if (selectAll) {
            selectAll.checked = visibleCount > 0 && checkedVisibleCount === visibleCount;
            selectAll.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < visibleCount;
        }
    }

    function filterReturnAvailableStocks() {
        const rows = Array.from(document.querySelectorAll('#returnAvailableStockTbody tr.return-stock-row'));
        const activeConcernId = activeInvoice ? Number(activeInvoice.concern_id || 0) : 0;
        const qCat = (document.getElementById('returnFilterCategory')?.value || '').trim().toLowerCase();
        const qSub = (document.getElementById('returnFilterSubcategory')?.value || '').trim().toLowerCase();
        const qProd = (document.getElementById('returnFilterProduct')?.value || '').trim().toLowerCase();
        const qAttr = (document.getElementById('returnFilterAttribute')?.value || '').trim().toLowerCase();
        const qPrice = (document.getElementById('returnFilterPrice')?.value || '').trim().toLowerCase();

        const cats = [], subs = [], prods = [], attrs = [], prices = [];
        let visibleCount = 0;

        rows.forEach(row => {
            const rowConcernId = Number(row.dataset.concernId || 0);
            if (activeConcernId > 0 && rowConcernId !== activeConcernId) {
                row.style.display = 'none';
                return;
            }
            const oCat = row.dataset.category || '';
            const oSub = row.dataset.subcategory || '';
            const oName = row.dataset.name || '';
            const oSku = row.dataset.sku || '';
            const oFullCode = row.dataset.fullCode || '';
            const oAttr = row.dataset.attributes || '';
            const oSize = row.dataset.size || '';
            const oPrice = row.dataset.price || '';

            if (oCat) cats.push(oCat);
            if (oSub && (!qCat || oCat.toLowerCase().includes(qCat))) subs.push(oSub);
            if (oName) prods.push(oName);
            if (oAttr) {
                oAttr.split(',').forEach(part => { const t = part.trim(); if (t) attrs.push(t); });
            } else if (oSize) {
                attrs.push(oSize);
            }
            if (oPrice) prices.push(oPrice);

            const isVisible = (!qCat || oCat.toLowerCase().includes(qCat))
                && (!qSub || oSub.toLowerCase().includes(qSub))
                && (!qProd || oName.toLowerCase().includes(qProd) || oSku.toLowerCase().includes(qProd) || oFullCode.toLowerCase().includes(qProd))
                && (!qAttr || oAttr.toLowerCase().includes(qAttr) || oSize.toLowerCase().includes(qAttr))
                && (!qPrice || oPrice.toLowerCase().includes(qPrice));
            row.style.display = isVisible ? '' : 'none';
            if (isVisible) visibleCount++;
        });

        populateReturnFilterDatalist('returnFilterCategoryList', cats);
        populateReturnFilterDatalist('returnFilterSubcategoryList', subs);
        populateReturnFilterDatalist('returnFilterProductList', prods);
        populateReturnFilterDatalist('returnFilterAttributeList', attrs);
        populateReturnFilterDatalist('returnFilterPriceList', prices);

        const badge = document.getElementById('returnAvailableMatchCount');
        if (badge) badge.textContent = `${visibleCount} ${visibleCount === 1 ? 'item' : 'items'}`;
        const emptyRow = document.getElementById('returnAvailableEmptyRow');
        if (emptyRow) emptyRow.style.display = visibleCount === 0 ? '' : 'none';
        syncReturnAvailableStockCheckboxes();
    }

    function addOrRemoveReturnRow(row, shouldAdd) {
        const vid = Number(row.dataset.variantId || 0);
        if (!vid) return;
        const cb = row.querySelector('.return-stock-row-check');
        const idx = replacementItems.findIndex(it => Number(it.id) === vid);
        if (shouldAdd) {
            if (idx === -1) {
                const maxStock = Math.max(0, Number(row.dataset.stock || 0));
                if (maxStock <= 0) {
                    if (cb) cb.checked = false;
                    return;
                }
                const fullCode = row.dataset.fullCode || row.dataset.sku || '';
                replacementItems.push({
                    id: vid,
                    product_code: row.dataset.sku || fullCode,
                    name: row.dataset.name || '',
                    size: row.dataset.size || 'Free',
                    price: Number(row.dataset.price || 0),
                    mrp: Number(row.dataset.mrp || 0),
                    hsn_code: row.dataset.hsn || '',
                    gst_rate: Number(row.dataset.gst || 0),
                    available_qty: maxStock,
                    qty: 1,
                    scanned_codes: fullCode ? [fullCode] : []
                });
            }
            if (cb) cb.checked = true;
        } else {
            if (idx !== -1) replacementItems.splice(idx, 1);
            if (cb) cb.checked = false;
        }
    }

    returnFilterIds.forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', filterReturnAvailableStocks);
            el.addEventListener('change', filterReturnAvailableStocks);
        }
    });
    document.getElementById('btnClearReturnStockFilters')?.addEventListener('click', () => {
        returnFilterIds.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        filterReturnAvailableStocks();
    });
    document.getElementById('returnAvailableStockTbody')?.addEventListener('click', (e) => {
        const row = e.target.closest('tr.return-stock-row');
        if (!row) return;
        const cb = row.querySelector('.return-stock-row-check');
        if (!cb) return;
        if (e.target !== cb) cb.checked = !cb.checked;
        addOrRemoveReturnRow(row, cb.checked);
        renderReplacementItems();
        updateReturnTotals();
        syncReturnAvailableStockCheckboxes();
    });
    document.getElementById('returnStockSelectAll')?.addEventListener('change', (e) => {
        const checked = Boolean(e.target.checked);
        document.querySelectorAll('#returnAvailableStockTbody tr.return-stock-row').forEach(row => {
            if (row.style.display === 'none') return;
            addOrRemoveReturnRow(row, checked);
        });
        renderReplacementItems();
        updateReturnTotals();
        syncReturnAvailableStockCheckboxes();
    });
    const modalReturnStocksEl = document.getElementById('modalReturnAvailableStocks');
    const modalShopReturnEl = document.getElementById('modalShopReturn');
    let reopenShopReturnAfterStocks = false;
    document.getElementById('btnOpenReturnAvailableStocks')?.addEventListener('click', () => {
        if (!modalReturnStocksEl || typeof bootstrap === 'undefined') return;
        reopenShopReturnAfterStocks = Boolean(modalShopReturnEl && modalShopReturnEl.classList.contains('show'));
        bootstrap.Modal.getOrCreateInstance(modalReturnStocksEl).show();
    });
    modalReturnStocksEl?.addEventListener('show.bs.modal', filterReturnAvailableStocks);
    modalReturnStocksEl?.addEventListener('shown.bs.modal', () => {
        const backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 1) {
            backdrops[backdrops.length - 1].style.zIndex = '1060';
        }
    });
    modalReturnStocksEl?.addEventListener('hidden.bs.modal', () => {
        if (reopenShopReturnAfterStocks && modalShopReturnEl) {
            reopenShopReturnAfterStocks = false;
            if (!modalShopReturnEl.classList.contains('show')) {
                bootstrap.Modal.getOrCreateInstance(modalShopReturnEl).show();
            } else {
                document.body.classList.add('modal-open');
            }
        }
    });
    returnForm.addEventListener('submit', function(event) {
        clearFormError();
        const inItems = [];
        invoiceItemsBody.querySelectorAll('tr[data-invoice-line]').forEach(function(row) {
            const index = Number(row.getAttribute('data-invoice-line'));
            const item = invoiceItems[index];
            const qty = Number(row.querySelector('.shop-return-qty').value) || 0;
            if (qty > 0) {
                inItems.push({
                    invoice_item_id: Number(item.invoice_item_id),
                    variant_id: Number(item.variant_id),
                    qty: qty,
                    condition_state: row.querySelector('.shop-return-condition').value,
                    scanned_codes: Array.isArray(item.return_scanned_codes) ? item.return_scanned_codes : []
                });
            }
        });
        const outItems = replacementItems.filter(function(item) { return Number(item.qty) > 0; }).map(function(item) {
            return {
                variant_id: item.id,
                qty: Number(item.qty),
                unit_price: Number(item.price),
                scanned_codes: Array.isArray(item.scanned_codes) ? item.scanned_codes : []
            };
        });
        if (!activeInvoice || inItems.length === 0) {
            event.preventDefault();
            showFormError('Select at least one invoice item and enter a return quantity.');
            return;
        }
        if (returnType === 'EXCHANGE' && outItems.length === 0) {
            event.preventDefault();
            showFormError('Scan at least one replacement product for this exchange.');
            return;
        }
        document.getElementById('shop_return_in_items').value = JSON.stringify(inItems);
        document.getElementById('shop_return_out_items').value = JSON.stringify(outItems);
        document.getElementById('shop_return_settlement_reference').value = document.getElementById('shop_return_settlement_reference_input').value.trim();
        document.getElementById('shop_return_process_button').disabled = true;
    });

    async function openRmaForEdit(returnId) {
        activeEditReturnId = Number(returnId) || 0;
        if (!activeEditReturnId) return;
        lookupStatus.innerHTML = '<span class="text-primary"><i class="bi bi-arrow-repeat me-1"></i>Loading return details for editing...</span>';
        try {
            const response = await fetch(editDetailsUrl + encodeURIComponent(activeEditReturnId), {headers: {'Accept': 'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Could not load this return.');
            await loadInvoice(data.invoice.id, data);
        } catch (error) {
            lookupStatus.innerHTML = '<span class="text-danger">' + escapeHtml(error.message) + '</span>';
            activeEditReturnId = 0;
        }
    }

    if (initialEditReturnId > 0) {
        openRmaForEdit(initialEditReturnId);
    }
});

function openViewReturnModal(r) {
    if (!r) return;
    document.getElementById('view_return_no').innerText = r.return_no || '';
    document.getElementById('view_return_customer').innerText = r.customer_name || '-';
    document.getElementById('view_return_variant').innerText = r.returned_variant_name || '-';
    document.getElementById('view_return_sku').innerText = r.returned_product_code || '-';
    document.getElementById('view_return_qty').innerText = '+' + parseFloat(r.returned_qty || 0).toLocaleString('en-IN', {minimumFractionDigits: 2});
    document.getElementById('view_return_date').innerText = r.return_date ? r.return_date.substring(0, 10) : '-';
    document.getElementById('view_return_reason').innerText = r.reason || 'None specified';

    const typeBadge = document.getElementById('view_return_type_badge');
    const excRow = document.getElementById('view_exchange_row');
    if (r.type === 'exchange') {
        typeBadge.className = 'badge bg-info text-dark';
        typeBadge.innerText = 'EXCHANGE';
        if (excRow) {
            excRow.style.display = 'flex';
            document.getElementById('view_exchange_info').innerText = (r.exchange_variant_name || '') + ' (-' + (r.exchange_qty || 0) + ')';
        }
    } else {
        typeBadge.className = 'badge bg-secondary';
        typeBadge.innerText = 'RETURN';
        if (excRow) excRow.style.display = 'none';
    }

    const modal = new bootstrap.Modal(document.getElementById('modalViewReturn'));
    modal.show();
}

function openEditReturnModal(r) {
    if (!r) return;
    document.getElementById('edit_return_id').value = r.id || '';
    document.getElementById('edit_return_no').value = r.return_no || '';
    document.getElementById('edit_return_date').value = r.return_date ? r.return_date.substring(0, 10) : '';
    document.getElementById('edit_return_reason').value = r.reason || '';

    const modal = new bootstrap.Modal(document.getElementById('modalEditReturn'));
    modal.show();
}

function printReturnReceiptArea(format) {
    if (!['a4', 'pos'].includes(format)) return;
    const printArea = document.getElementById(format === 'a4' ? 'a4_return_invoice_print_area' : 'thermal_return_receipt_print_area');
    if (!printArea) return;

    const printWindow = window.open('', '_blank', 'width=900,height=700');
    if (!printWindow) {
        alert('Please allow pop-ups to print this receipt.');
        return;
    }

    const pageStyles = format === 'a4'
        ? `@page{size:A4 portrait;margin:10mm}
            body{font-family:Arial,sans-serif;color:#111;font-size:10pt}
            #a4_return_invoice_print_area{display:block!important;width:100%;max-width:190mm;margin:auto;padding:0!important;border:0!important;background:#fff!important;font-family:Arial,sans-serif!important;font-size:10pt!important}
            .a4-invoice-header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #222;padding-bottom:12px;margin-bottom:16px}
            .a4-invoice-brand{display:flex;align-items:flex-start;gap:10px;margin-bottom:6px}
            .a4-invoice-brand img{max-height:55px;max-width:110px;object-fit:contain;flex:0 0 auto}
            .a4-invoice-company-details h1{font-size:20pt;margin:0 0 3px}
            .a4-invoice-title{text-align:right}
            .a4-invoice-title h2{font-size:20pt;margin:0 0 4px}
            .a4-invoice-parties{display:flex;align-items:stretch;gap:12px;margin-bottom:14px}
            .a4-invoice-parties>.a4-invoice-customer,.a4-invoice-parties>.a4-invoice-meta{flex:1 1 0;min-width:0;margin:0}
            .a4-invoice-meta,.a4-invoice-customer{border:1px solid #bbb;padding:10px 12px}
            .a4-invoice-meta h3,.a4-invoice-customer h3{font-size:11pt;text-transform:uppercase;margin:0 0 7px}
            .a4-invoice-meta>div{display:flex;justify-content:space-between;gap:8px;white-space:nowrap;font-size:9pt}
            .a4-invoice-meta>div+div{margin-top:5px}
            .a4-invoice-meta>div span{text-align:right}
            .a4-invoice-items{width:100%;border-collapse:collapse;margin-bottom:16px}
            .a4-invoice-items th,.a4-invoice-items td{border:1px solid #888;padding:7px 6px;vertical-align:top}
            .a4-invoice-items th{background:#f1f5f9;text-align:left}
            .a4-invoice-items .number{text-align:right;white-space:nowrap}
            .a4-invoice-items small{display:block;color:#555}
            .a4-invoice-summary{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:18px}
            .a4-invoice-summary>table{width:44%;border-collapse:collapse}
            .a4-invoice-summary th,.a4-invoice-summary td{padding:5px 8px;border-bottom:1px solid #ccc;text-align:right}
            .a4-invoice-summary th{text-align:left}
            .a4-invoice-total th,.a4-invoice-total td{font-weight:bold;font-size:12pt;border-top:2px solid #222}
            .a4-invoice-discount{font-size:9pt;color:#444}
            .a4-return-section{border-top:2px dashed #444;padding-top:14px;margin-top:14px}
            .a4-return-section h3{font-size:12pt;text-transform:uppercase;margin:0 0 8px}
            .a4-invoice-footer{display:flex;justify-content:space-between;align-items:flex-end;border-top:1px solid #888;margin-top:36px;padding-top:10px}
            .a4-invoice-signature{border-top:1px solid #555;min-width:55mm;text-align:center;padding-top:6px}`
        : `@page{size:80mm auto;margin:0mm 2mm 0mm 1mm}
            html,body{width:100%;margin:0;padding:0;font-family:'Courier New',Consolas,monospace;color:#000;font-weight:700}
            #thermal_return_receipt_print_area{width:100%;max-width:66mm;margin:0;padding:0 2mm 0 0!important;border:0!important;background:#fff!important;font-family:'Courier New',Consolas,monospace!important;font-size:9.5px!important;font-weight:700!important;color:#000!important;line-height:1.25!important;overflow-wrap:anywhere}
            #thermal_return_receipt_print_area *{font-weight:700!important;color:#000!important}
            #thermal_return_receipt_print_area img{display:block;margin:0 auto 1px!important;max-height:38px!important}
            #thermal_return_receipt_print_area h5{font-size:13px!important;font-weight:900!important;margin:0 0 2px!important;color:#000!important}
            #thermal_return_receipt_print_area .pos-net-amount,#thermal_return_receipt_print_area .pos-net-amount span{font-size:13px!important;font-weight:900!important}
            #thermal_return_receipt_print_area .py-2{padding-top:3px!important;padding-bottom:3px!important}
            #thermal_return_receipt_print_area .pb-2{padding-bottom:3px!important}
            #thermal_return_receipt_print_area .pt-2{padding-top:3px!important}
            #thermal_return_receipt_print_area table{width:100%;table-layout:fixed;font-size:8.5px!important;font-weight:700!important;color:#000!important}
            #thermal_return_receipt_print_area .thermal-receipt-items th,#thermal_return_receipt_print_area .thermal-receipt-items td{padding:2px 1px;overflow-wrap:anywhere;word-break:break-word;white-space:normal!important;color:#000!important;font-weight:700!important}
            #thermal_return_receipt_print_area .thermal-receipt-items th{line-height:1.1;font-weight:800!important}
            #thermal_return_receipt_print_area .d-flex{gap:4px;flex-wrap:wrap}
            #thermal_return_receipt_print_area .pos-original-bill-only{display:none!important}`;

    printWindow.document.open();
    printWindow.document.write('<!doctype html><html><head><title>' + (format === 'a4' ? 'Tax Invoice & Return Receipt' : 'POS Return Receipt') + '</title><style>body{margin:0;padding:0}*{box-sizing:border-box} .w-100{width:100%}.d-block{display:block}.text-center{text-align:center}.text-end{text-align:right}.d-flex{display:flex;justify-content:space-between}.fw-bold{font-weight:700}.text-muted{color:#555}.text-danger{color:#b91c1c}.text-success{color:#047857}.text-primary{color:#1d4ed8}.border-bottom{border-bottom:1px solid #ccc}.border-top{border-top:1px solid #ccc}.pt-2{padding-top:8px}.py-2{padding-top:8px;padding-bottom:8px}.mt-1{margin-top:4px}.mt-2{margin-top:8px}.mb-0{margin-bottom:0}.mb-1{margin-bottom:4px}table{border-collapse:collapse}th,td{padding:3px 1px;vertical-align:top}hr{border:0;border-top:1px solid #bbb}' + pageStyles + '</style></head><body>' + printArea.outerHTML + '</body></html>');
    printWindow.onload = function() {
        printWindow.focus();
        printWindow.print();
        printWindow.onafterprint = function() {
            printWindow.close();
        };
    };
    printWindow.document.close();
}
</script>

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

<style>
.shop-return-lookup {
    max-width: 520px;
}
.shop-return-action,
.shop-return-payment {
    border: 1px solid #dbe2ea;
    background: #fff;
    color: #334155;
    transition: border-color .15s ease, background-color .15s ease, color .15s ease;
}
.shop-return-action.active {
    border-color: #16a34a;
    background: #f0fdf4;
    color: #166534;
}
.shop-return-payment.active {
    border-color: var(--primary);
    background: var(--primary-light);
    color: var(--primary);
    box-shadow: 0 0 0 1px var(--primary) inset;
}
.shop-return-scanned-row > td {
    background-color: #fff3cd !important;
}
.shop-return-scanned-row > td:first-child {
    box-shadow: inset 4px 0 #f0ad4e;
}
.shop-return-scan {
    width: min(100%, 390px);
}
@media (max-width: 575.98px) {
    .shop-return-scan {
        width: 100%;
    }
}
</style>
