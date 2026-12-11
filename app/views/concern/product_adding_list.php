<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-2 fw-semibold">
                <i class="bi bi-receipt me-1"></i> Product Purchases (<?= count($bills) ?>)
            </span>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <?php
            $exportUrl = \App\Core\Controller::url('/m/product_adding/export');
            $currentModule = 'product_adding';
            $prefix = 'pa_exp';
            include dirname(__DIR__) . '/partials/export_card.php';
            ?>
            <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('product_adding', 'add')): ?>
                <a href="<?= $createUrl ?>" class="btn text-white shadow-sm px-3 py-2 fw-semibold rounded-2 d-flex align-items-center gap-2" style="background:var(--primary);">
                    <i class="bi bi-bag-plus"></i> Create Product Purchase
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-xs d-flex align-items-center mb-3" role="alert">
            <i class="bi bi-check-circle-fill fs-5 me-2"></i>
            <div><?= htmlspecialchars($flashSuccess) ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-xs d-flex align-items-center mb-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
            <div><?= htmlspecialchars($flashError) ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-xl-5 g-3 mb-4">
        <div class="col">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white border-start border-4 border-primary">
                <div class="card-body p-3 d-flex justify-content-between align-items-center gap-2">
                    <div class="min-w-0">
                        <div class="text-uppercase text-muted fw-bold mb-1 text-truncate" style="font-size: 0.68rem; letter-spacing: 0.04em;">Purchase Bills</div>
                        <div class="fs-4 fw-bold text-dark lh-1"><?= number_format((int)($summary['total_bills'] ?? 0)) ?></div>
                    </div>
                    <span class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;"><i class="bi bi-receipt fs-5"></i></span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white border-start border-4 border-info">
                <div class="card-body p-3 d-flex justify-content-between align-items-center gap-2">
                    <div class="min-w-0">
                        <div class="text-uppercase text-muted fw-bold mb-1 text-truncate" style="font-size: 0.68rem; letter-spacing: 0.04em;">Bill Lines</div>
                        <div class="fs-4 fw-bold text-dark lh-1"><?= number_format((int)($summary['total_items'] ?? 0)) ?></div>
                    </div>
                    <span class="rounded-3 bg-info-subtle text-info d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;"><i class="bi bi-list-ul fs-5"></i></span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white border-start border-4 border-secondary">
                <div class="card-body p-3 d-flex justify-content-between align-items-center gap-2">
                    <div class="min-w-0">
                        <div class="text-uppercase text-muted fw-bold mb-1 text-truncate" style="font-size: 0.68rem; letter-spacing: 0.04em;">Total GST</div>
                        <div class="fs-5 fw-bold text-dark lh-1">₹<?= number_format((float)($summary['total_tax'] ?? 0), 2) ?></div>
                    </div>
                    <span class="rounded-3 bg-secondary-subtle text-secondary d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;"><i class="bi bi-percent fs-5"></i></span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white border-start border-4 border-success">
                <div class="card-body p-3 d-flex justify-content-between align-items-center gap-2">
                    <div class="min-w-0">
                        <div class="text-uppercase text-muted fw-bold mb-1 text-truncate" style="font-size: 0.68rem; letter-spacing: 0.04em;">Net Purchases</div>
                        <div class="fs-5 fw-bold text-success lh-1">₹<?= number_format((float)($summary['total_net'] ?? 0), 2) ?></div>
                    </div>
                    <span class="rounded-3 bg-success-subtle text-success d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;"><i class="bi bi-wallet2 fs-5"></i></span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white border-start border-4 border-warning">
                <div class="card-body p-3 d-flex justify-content-between align-items-center gap-2">
                    <div class="min-w-0">
                        <div class="text-uppercase text-muted fw-bold mb-1 text-truncate" style="font-size: 0.68rem; letter-spacing: 0.04em;">Pending Stock Bills</div>
                        <div class="fs-4 fw-bold text-warning lh-1"><?= number_format((int)($summary['pending_bills'] ?? 0)) ?></div>
                    </div>
                    <span class="rounded-3 bg-warning-subtle text-warning d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;"><i class="bi bi-box-seam fs-5"></i></span>
                </div>
            </div>
        </div>
    </div>

    <style>
        #product-purchase-register > :not(caption) > tr > * {
            padding: .3rem .45rem;
            line-height: 1.3;
            vertical-align: middle;
        }
        .compact-product-adding-table tbody .badge {
            font-size: 0.68rem;
        }
        .pa-action-btn {
            width: 28px;
            height: 28px;
            padding: 0 !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px !important;
        }
        .pa-action-pill {
            height: 28px;
            padding: 0 0.5rem !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px !important;
            font-size: 0.74rem !important;
        }
        #product-purchase-register {
            font-size: .84rem;
            font-variant-numeric: tabular-nums;
        }
        #product-purchase-register th,
        #product-purchase-register td:not([colspan]),
        #product-purchase-register .stock-status {
            white-space: nowrap;
        }
        #product-purchase-register td:not([colspan]) > div:not(.d-inline-flex) {
            display: inline;
        }
    </style>
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-journal-text text-primary fs-6"></i>
                <h6 class="mb-0 fw-bold">Product Purchase Bills &amp; Eligible Purchase Billing Invoices</h6>
                <span class="badge bg-light text-dark border"><?= count($bills) ?> bills</span>
            </div>
        </div>
        <div class="table-responsive">
            <table id="product-purchase-register" class="table table-sm table-bordered table-hover align-middle mb-0 small compact-product-adding-table">
                <thead class="table-light text-secondary small text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                    <tr>
                        <th class="ps-3" style="width: 34px;">#</th>
                        <th>Invoice #</th>
                        <th>Supplier</th>
                        <?php if (empty($selectedCid)): ?><th>Concern</th><?php endif; ?>
                        <th>Date</th>
                        <th class="text-end">Lines</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Taxable</th>
                        <th class="text-end">GST</th>
                        <th class="text-end text-primary fw-bold">Net Amount</th>
                        <th class="text-center">Payment</th>
                        <th class="text-center">Stock</th>
                        <th class="text-end pe-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($bills)): ?>
                        <tr>
                            <td colspan="<?= empty($selectedCid) ? '13' : '12' ?>" class="text-center py-5">
                                <div class="text-muted mb-3">No eligible purchase invoices found.</div>
                                <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('product_adding', 'add')): ?>
                                    <a href="<?= $createUrl ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Create the first purchase</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $paIdx = 1; foreach ($bills as $bill): ?>
                            <?php
                            $paymentStatus = strtolower((string)($bill['payment_status'] ?? 'unpaid'));
                            $inwardStatus = strtolower((string)($bill['inward_status'] ?? 'pending'));
                            ?>
                            <tr>
                                <td class="ps-3 text-muted"><?= $paIdx++ ?></td>
                                <td>
                                    <span class="font-monospace fw-semibold"><?= htmlspecialchars($bill['supplier_invoice_no'] ?: '-') ?></span>
                                    <?php if (!empty($bill['exchange_damage_id'])): ?>
                                        <div><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Exchange · <?= htmlspecialchars($bill['exchange_damage_no'] ?: ('DAM #' . (int)$bill['exchange_damage_id'])) ?></span></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($bill['supplier_name'] ?? 'Supplier') ?></div>
                                    <?php if (!empty($bill['supplier_company'])): ?>
                                        <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($bill['supplier_company']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if (empty($selectedCid)): ?>
                                    <td><?= htmlspecialchars($bill['concern_name'] ?? '—') ?></td>
                                <?php endif; ?>
                                <td class="text-nowrap"><?= htmlspecialchars(date('d M Y', strtotime((string)$bill['bill_date']))) ?></td>
                                <?php $isPaCrossPending = !empty($bill['is_cross_module_pending']); ?>
                                <td class="text-end"><?= $isPaCrossPending ? '<span class="text-muted">—</span>' : number_format((int)$bill['item_count']) ?></td>
                                <td class="text-end"><?= $isPaCrossPending ? '<span class="text-muted">—</span>' : number_format((float)$bill['total_qty'], 2) ?></td>
                                <td class="text-end text-nowrap"><?= $isPaCrossPending ? '<span class="text-muted">—</span>' : ('₹' . number_format((float)$bill['total_amount'], 2)) ?></td>
                                <td class="text-end text-nowrap"><?= $isPaCrossPending ? '<span class="text-muted">—</span>' : ('₹' . number_format((float)$bill['tax_amount'], 2)) ?></td>
                                <td class="text-end text-nowrap fw-bold text-primary">
                                    <?php if ($isPaCrossPending): ?>
                                        <span class="text-muted fw-normal">—</span>
                                    <?php else: ?>
                                        ₹<?= number_format((float)$bill['net_amount'], 2) ?>
                                        <?php if (!empty($bill['exchange_damage_id'])): ?>
                                            <div class="text-muted fw-normal" style="font-size: 0.68rem;">No Extra Charge</div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $paymentStatus === 'paid' ? 'text-bg-success' : ($paymentStatus === 'partial' ? 'text-bg-info' : 'text-bg-warning') ?>">
                                        <?= htmlspecialchars(ucfirst($paymentStatus)) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge stock-status <?= htmlspecialchars($bill['sync_badge_class'] ?? ($inwardStatus === 'completed' ? 'text-bg-success' : 'text-bg-warning')) ?>">
                                        <?php if (!empty($bill['qty_mismatch'])): ?><i class="bi bi-exclamation-triangle-fill me-1"></i><?php endif; ?>
                                        <?= htmlspecialchars($bill['sync_label'] ?? ($inwardStatus === 'completed' ? 'Completed' : ((int)$bill['stocked_count'] . ' / ' . (int)$bill['item_count'] . ' lines'))) ?>
                                    </span>
                                    <?php if (!$isPaCrossPending): ?>
                                        <div class="text-muted" style="font-size: 0.70rem;"><?= (int)$bill['stocked_count'] ?> / <?= (int)$bill['item_count'] ?> stocked</div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                                        <?php if ($isPaCrossPending): ?>
                                            <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('product_adding', 'add')): ?>
                                                <?php
                                                $paPrefillUrl = \App\Core\Controller::url('/m/product_adding/create?' . http_build_query([
                                                    'prefill_bill_id' => (int)($bill['id'] ?? 0),
                                                    'prefill_invoice' => (string)($bill['supplier_invoice_no'] ?? ''),
                                                    'prefill_supplier_id' => (int)($bill['supplier_id'] ?? 0),
                                                    'prefill_concern_id' => (int)($bill['concern_id'] ?? 0),
                                                ]));
                                                ?>
                                                <a href="<?= htmlspecialchars($paPrefillUrl) ?>" class="btn btn-outline-primary pa-action-pill text-nowrap" title="Add Products for this Invoice">
                                                    <i class="bi bi-plus-circle me-1"></i>Add Products
                                                </a>
                                            <?php endif; ?>
                                        <?php else: ?>
                                        <a href="<?= \App\Core\Controller::url('/m/product_adding/view?id=' . (int)$bill['id']) ?>" class="btn btn-outline-info pa-action-btn" title="View Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <?php if (($bill['source_module'] ?? '') === 'purchase_billing'): ?>
                                            <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('product_adding', 'edit')): ?>
                                                <a href="<?= \App\Core\Controller::url('/m/product_adding/edit_purchase_bill?id=' . (int)$bill['id']) ?>" class="btn btn-outline-primary pa-action-btn" title="Edit Invoice">
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('product_adding', 'add')): ?>
                                                <form action="<?= \App\Core\Controller::url('/m/product_adding/add_purchase_bill_to_stock') ?>" method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                                                    <input type="hidden" name="bill_id" value="<?= (int)$bill['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-success pa-action-pill text-nowrap" title="Add Invoice to Stock">
                                                        <i class="bi bi-box-arrow-in-down me-1"></i>Add Stock
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if ($inwardStatus !== 'completed' && (int) ($bill['stocked_count'] ?? 0) < (int) ($bill['item_count'] ?? 0) && (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('product_adding', 'edit'))): ?>
                                                <a href="<?= \App\Core\Controller::url('/m/product_adding/edit_purchase_bill?id=' . (int)$bill['id']) ?>" class="btn btn-outline-primary pa-action-btn" title="Edit Product Adding Bill">
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>
                                            <?php endif; ?>
                                            <a href="<?= \App\Core\Controller::url('/m/product_adding?bill_id=' . (int)$bill['id']) ?>" class="btn btn-outline-primary pa-action-pill text-nowrap" title="Labels & Stock">
                                                <i class="bi bi-upc-scan me-1"></i>Labels &amp; Stock
                                            </a>
                                        <?php endif; ?>
                                        <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('product_adding', 'delete')): ?>
                                            <form action="<?= \App\Core\Controller::url('/m/product_adding/delete_purchase_bill') ?>" method="POST" class="d-inline" onsubmit="return confirm('Delete this purchase bill? Any unused finished-goods stock will be reversed. Deletion is blocked if stock has been used, allocated to production, or damaged.');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                                                <input type="hidden" name="bill_id" value="<?= (int)$bill['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger pa-action-btn" title="Delete Purchase Bill">
                                                    <i class="bi bi-trash3"></i>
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
