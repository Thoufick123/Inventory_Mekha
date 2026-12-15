<?php
// app/views/concern/outward.php
// Production Outward & Dispatch View (Unified Batch and Finished-Good Scanner)
?>
<div class="container-fluid px-3 py-1">
    <style>
        #outwardDispatchTable {
            font-size: 0.78rem;
            font-variant-numeric: tabular-nums;
        }
        #outwardDispatchTable > :not(caption) > * > * {
            padding: 0.24rem 0.45rem;
            vertical-align: middle;
            line-height: 1.25;
        }
        #outwardDispatchTable thead th {
            font-size: 0.68rem;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: #64748b;
            white-space: nowrap;
            padding-top: 0.34rem;
            padding-bottom: 0.34rem;
        }
        #outwardDispatchTable th,
        #outwardDispatchTable td:not([colspan]) {
            white-space: nowrap;
        }
        #outwardDispatchTable .badge {
            font-size: 0.67rem;
            padding: 0.22em 0.45em;
        }
        .out-action-btn {
            width: 24px;
            height: 24px;
            padding: 0 !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 5px !important;
            font-size: 0.74rem !important;
        }
    </style>
    <!-- Export Toolbar Card -->
    <?php
    $exportTitle = 'Export Production Outward & Dispatch (Excel, PDF, CSV)';
    $exportSubtitle = 'Download outward manifests, vehicle dispatch numbers, customer shipments & delivery statuses';
    $exportUrl = \App\Core\Controller::url('/production/outward/export');
    $currentModule = 'outward';
    $prefix = 'out_exp';
    include dirname(__DIR__) . '/partials/export_card.php';
    ?>

    <!-- Main Card -->
    <div class="card border-0 shadow-sm rounded-3">
        <!-- Concern filter and search -->
        <div class="card-header bg-white py-2 px-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="badge bg-light text-dark border px-2 py-1" style="font-size:0.75rem;">
                <?= (int)$totalRecords ?> Total dispatches
            </span>

            <!-- Toolbar: Concern Filter, Search and New Dispatch -->
            <div class="d-flex flex-wrap align-items-center gap-2">
            <form method="GET" action="<?= \App\Core\Controller::url('/production/outward') ?>" class="d-flex flex-wrap align-items-center gap-2 m-0" style="max-width: 500px;">
                <!-- Concern Selector -->
                <?php
                    $loggedConcernId = (int)\App\Core\Auth::concernId();
                    $isUnscopedAdmin = \App\Core\Auth::isSuperAdmin() && $loggedConcernId === 0;
                    $otherConcerns = array_values(array_filter(
                        $allConcerns,
                        static fn($c) => (int)$c['id'] !== $loggedConcernId
                    ));
                ?>
                <div style="min-width: 170px;">
                    <?php if ($isUnscopedAdmin): ?>
                        <select name="concern_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">🏢 All Concerns</option>
                            <?php foreach ($allConcerns as $con): ?>
                                <option value="<?= $con['id'] ?>" <?= ((int)($selectedConcernId ?? 0) === (int)$con['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <select name="dest_concern_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">-- All Destination Concerns --</option>
                            <?php foreach ($otherConcerns as $con): ?>
                                <option value="<?= $con['id'] ?>" <?= ((int)($destConcernId ?? 0) === (int)$con['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <!-- Search Input -->
                <div class="input-group input-group-sm" style="width: 220px;">
                    <span class="input-group-text bg-light text-muted border-end-0"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control border-start-0" placeholder="Search dispatches..." value="<?= htmlspecialchars($search ?? '') ?>">
                    <?php if (!empty($search)): ?>
                        <a href="<?= \App\Core\Controller::url('/production/outward' . ($selectedConcernId ? '?concern_id=' . (int)$selectedConcernId : '')) ?>" class="btn btn-outline-secondary" title="Clear">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
            <?php if (\App\Core\Auth::can('outward', 'create')): ?>
            <button type="button" class="btn btn-primary btn-sm fw-semibold shadow-sm px-3 py-1" onclick="openNewDispatchModal()" style="background:var(--primary); border-color:var(--primary);">
                <i class="bi bi-upc-scan me-1"></i> New Outward Dispatch
            </button>
            <?php endif; ?>
            </div>
        </div>

        <!-- Table Responsive Section (Matches uploaded screenshot media_1795170848846_b64fdf16.jpg) -->
        <div class="table-responsive">
            <table class="table table-sm table-bordered table-hover align-middle mb-0" id="outwardDispatchTable">
                <thead class="table-light fw-semibold">
                    <tr>
                        <th class="ps-2">OUTWARD #</th>
                        <th>PRODUCT</th>
                        <th>OUTWARD TYPE</th>
                        <th>DESTINATION WAREHOUSE</th>
                        <th class="text-end">TOTAL PIECES</th>
                        <th>INWARD / PENDING</th>
                        <th class="text-center">VEHICLE NUMBER</th>
                        <th>DISPATCHED AT</th>
                        <th class="text-center">STATUS</th>
                        <th class="text-end pe-2">ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($outwards)): ?>
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">
                                <i class="bi bi-truck fs-3 d-block mb-1 text-secondary opacity-50"></i>
                                No outward dispatches found. Create a new outward manifest to dispatch stock.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($outwards as $o): ?>
                            <tr>
                                <!-- 1. OUTWARD # -->
                                <td class="ps-2">
                                    <span class="fw-bold font-monospace text-primary">
                                        <?= htmlspecialchars($o['outward_no']) ?>
                                    </span>
                                </td>

                                <!-- 2. PRODUCT -->
                                <td>
                                    <span class="fw-semibold text-dark">
                                        <?= htmlspecialchars($o['product_name'] ?? '-') ?>
                                    </span>
                                </td>

                                <!-- 3. OUTWARD TYPE -->
                                <td>
                                    <?php
                                    $outTypeLabel = 'Normal Outward';
                                    $outTypeClass = 'bg-primary-subtle text-primary border-primary-subtle';
                                    $rawTransferType = strtolower(trim((string)($o['transfer_type'] ?? '')));
                                    if (!empty($o['damage_transfer'])) {
                                        $outTypeLabel = 'Damage Outward';
                                        $outTypeClass = 'bg-danger-subtle text-danger border-danger-subtle';
                                    } elseif ($rawTransferType === 'cutting' || !empty($o['cutting_log_id'])) {
                                        $outTypeLabel = 'Cutting Outward';
                                        $outTypeClass = 'bg-warning-subtle text-warning-emphasis border-warning-subtle';
                                    } elseif (!empty($o['sales_invoice_id']) || !empty($o['sales_invoice_no'])) {
                                        $outTypeLabel = 'Bill Wise';
                                        $outTypeClass = 'bg-success-subtle text-success border-success-subtle';
                                    } elseif ($rawTransferType === 'asset') {
                                        $outTypeLabel = 'Asset Outward';
                                        $outTypeClass = 'bg-info-subtle text-info-emphasis border-info-subtle';
                                    }
                                    ?>
                                    <span class="badge border <?= $outTypeClass ?>">
                                        <?= htmlspecialchars($outTypeLabel) ?>
                                    </span>
                                </td>

                                <!-- 4. DESTINATION WAREHOUSE / TARGET -->
                                <td>
                                    <?php
                                    $destTarget = 'wareouse';
                                    if (!empty($o['dest_concern_name'])) {
                                        $destTarget = $o['dest_concern_name'];
                                    } elseif (!empty($o['customer_name'])) {
                                        $destTarget = $o['customer_name'];
                                    } elseif (!empty($o['display_warehouse_name'])) {
                                        $destTarget = explode(' (', $o['display_warehouse_name'])[0];
                                    }
                                    ?>
                                    <span class="badge bg-light text-dark border font-monospace">
                                        <?= htmlspecialchars($destTarget) ?>
                                    </span>
                                </td>

                                <!-- 5. TOTAL PIECES -->
                                <td class="text-end">
                                    <span class="fw-bold text-success">
                                        <?= (int)$o['pieces_count'] ?> <?= !empty($o['asset_count']) ? 'asset(s)' : 'pcs' ?>
                                        <?php if (empty($o['asset_count'])): ?>
                                            <span class="text-muted fw-normal">(<?= (int)$o['cartons_count'] ?> box)</span>
                                        <?php endif; ?>
                                    </span>
                                </td>

                                <!-- 6. INWARD / PENDING -->
                                <td>
                                    <?php
                                        $isAssetOutward = !empty($o['asset_count']);
                                        $unitLabel = $isAssetOutward ? 'asset(s)' : 'pcs';
                                        $dispatchedTotal = (int)$o['pieces_count'];
                                        $inStockQty = $isAssetOutward
                                            ? (int)($o['inward_asset_count'] ?? 0)
                                            : (int)round((float)($o['inward_accepted_qty'] ?? 0));
                                        $damagedQty = $isAssetOutward ? 0 : (int)round((float)($o['inward_rejected_qty'] ?? 0));
                                        $pendingQty = max(0, $dispatchedTotal - $inStockQty - $damagedQty);
                                    ?>
                                    <div class="d-inline-flex flex-nowrap align-items-center gap-1">
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                                            In Stock: <?= $inStockQty ?> <?= $unitLabel ?>
                                        </span>
                                        <?php if ($pendingQty > 0): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                Pending: <?= $pendingQty ?> <?= $unitLabel ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border">
                                                Pending: 0 <?= $unitLabel ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($damagedQty > 0): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                Damaged: <?= $damagedQty ?> <?= $unitLabel ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <!-- 6. VEHICLE NUMBER -->
                                <td class="text-center">
                                    <span class="badge bg-dark text-white rounded-pill font-monospace fw-normal">
                                        <?= htmlspecialchars($o['display_vehicle'] ?: '-') ?>
                                    </span>
                                </td>

                                <!-- 7. DISPATCHED AT -->
                                <td>
                                    <span class="text-dark"><?= date('d M Y', strtotime($o['display_dispatched_at'] ?? $o['created_at'])) ?></span>
                                    <span class="text-muted ms-1" style="font-size:0.72rem;"><?= date('h:i A', strtotime($o['display_dispatched_at'] ?? $o['created_at'])) ?></span>
                                </td>

                                <!-- 8. STATUS -->
                                <td class="text-center">
                                    <span class="badge rounded-pill fw-bold text-white d-inline-flex align-items-center gap-1" style="background:#10b981;">
                                        <i class="bi bi-check-lg"></i> DISPATCHED
                                    </span>
                                </td>

                                <!-- 9. ACTION -->
                                <td class="text-end pe-2">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <!-- 1. Traceability / View Modal -->
                                        <button type="button" class="btn btn-outline-info out-action-btn" title="View Details" onclick="openTraceabilityModal('<?= htmlspecialchars($o['outward_no']) ?>', <?= (int)$o['id'] ?>, <?= (int)($selectedConcernId ?? 0) ?>)">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary out-action-btn" title="Print A4 Outward Sheet" onclick="printOutwardA4(<?= (int)$o['id'] ?>, <?= (int)($selectedConcernId ?? 0) ?>)">
                                            <i class="bi bi-printer"></i>
                                        </button>
                                        <button type="button" class="btn <?= !empty($o['signed_print_path']) ? 'btn-success' : 'btn-outline-dark' ?> out-action-btn" title="<?= !empty($o['signed_print_path']) ? 'View / Replace Signed Outward Print' : 'Upload Outward Print with Authorized Sign' ?>" onclick="openUploadSignedDocModal(<?= (int)$o['id'] ?>, <?= htmlspecialchars(json_encode($o['outward_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($o['signed_print_path'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)">
                                            <i class="bi bi-file-earmark-arrow-up"></i>
                                        </button>

                                        <!-- 2. Print Delivery Challan & Invoice -->
                                        <?php if (!empty($o['linked_batch_id'])): ?>
                                        <a href="<?= \App\Core\Controller::url('/production/batches/challan/' . $o['linked_batch_id']) ?>" target="_blank" class="btn btn-outline-success out-action-btn" title="Print Delivery Challan & Outward Invoice">
                                            <i class="bi bi-receipt"></i>
                                        </a>
                                        <?php endif; ?>

                                        <!-- 3. Edit Dispatch Modal -->
                                        <?php if (\App\Core\Auth::can('outward', 'edit')): ?>
                                        <button type="button" class="btn btn-outline-primary out-action-btn" title="Edit Dispatch" onclick='openEditOutwardModal(<?= json_encode($o, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <?php endif; ?>

                                        <!-- 3. Delete Outward -->
                                        <?php if (\App\Core\Auth::can('outward', 'delete')): ?>
                                        <form action="<?= \App\Core\Controller::url('/m/outward/delete') ?>" method="POST" class="d-inline" onsubmit="return confirm('Delete outward dispatch <?= htmlspecialchars($o['outward_no']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
                                            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                                            <input type="hidden" name="concern_id" value="<?= (int)($selectedConcernId ?? 0) ?>">
                                            <button type="submit" class="btn btn-outline-danger out-action-btn" title="Delete Outward">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Footer -->
        <div class="card-footer bg-white border-top py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small text-muted d-flex align-items-center gap-3">
                <span>Showing <?= count($outwards) > 0 ? '1' : '0' ?> to <?= count($outwards) ?> of <?= (int)$totalRecords ?> records</span>
                <span class="text-secondary">Show: <strong>10 per page</strong></span>
            </div>
            <nav aria-label="Page navigation">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= \App\Core\Controller::url('/production/outward?page=' . max(1, $page - 1) . '&search=' . urlencode($search ?? '') . '&concern_id=' . urlencode((string)($selectedConcernId ?? ''))) ?>">&lt; Prev</a>
                    </li>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?= ($page === $p) ? 'active' : '' ?>">
                            <a class="page-link" href="<?= \App\Core\Controller::url('/production/outward?page=' . $p . '&search=' . urlencode($search ?? '') . '&concern_id=' . urlencode((string)($selectedConcernId ?? ''))) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= \App\Core\Controller::url('/production/outward?page=' . min($totalPages, $page + 1) . '&search=' . urlencode($search ?? '') . '&concern_id=' . urlencode((string)($selectedConcernId ?? ''))) ?>">Next &gt;</a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
</div>

<?php if (\App\Core\Auth::can('outward', 'create')): ?>
<!-- Modal: Unified Outward Dispatch -->
<div class="modal fade" id="modalAddOutward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <form action="<?= \App\Core\Controller::url('/m/outward/store') ?>" method="POST" id="formAddOutward" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
            <input type="hidden" name="dispatch_mode" value="unified">
            <input type="hidden" name="batch_id" id="production_batch_id" value="">
            <input type="hidden" name="scanned_items_json" id="scanned_items_json" value="[]">
            <?php if (!empty($posInvoiceTransfer)): ?>
                <input type="hidden" name="pos_invoice_id" value="<?= (int)$posInvoiceTransfer['id'] ?>">
                <input type="hidden" name="customer_id" value="<?= (int)$posInvoiceTransfer['customer_id'] ?>">
            <?php endif; ?>

            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-truck me-2"></i> New Outward Dispatch Manifest</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <?php if (!empty($posInvoiceTransfer)): ?>
                    <div class="alert alert-info py-2 px-3 small">
                        <strong>POS invoice <?= htmlspecialchars($posInvoiceTransfer['invoice_no']) ?></strong>
                        &mdash; <?= htmlspecialchars($posInvoiceTransfer['customer_name']) ?>.
                        Its items are prefilled and locked to the bill; inventory will not be deducted again.
                    </div>
                <?php endif; ?>

                <div id="outwardRoutingFields" class="row g-3">
                    <div class="col-12">
                        <div class="alert alert-info py-2 px-3 small mb-0 d-flex align-items-center gap-2">
                            <i class="bi bi-info-circle fs-5"></i>
                            <div>One manifest can include one QC-passed production batch and multiple finished-good items.</div>
                        </div>
                    </div>

                    <!-- Shared source and destination for the combined manifest -->
                    <div class="col-md-6 <?= (!empty($posInvoiceTransfer) && empty($posInvoiceTransfer['is_company'])) ? 'd-none' : '' ?>">
                        <label class="form-label small fw-bold text-dark">
                            <i class="bi bi-geo-alt-fill text-danger me-1"></i> Current Concern (Dispatched From) *
                        </label>
                        <select name="source_concern_id" id="sourceConcernSelect" class="form-select form-select-sm bg-light fw-semibold" onchange="filterOutwardItemsByConcern(this.value)">
                            <?php foreach ($sourceConcerns as $con): ?>
                                <option value="<?= $con['id'] ?>" <?= ((int)$currentConcernId === (int)$con['id']) ? 'selected' : '' ?>>
                                    🏢 <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted d-block mt-1" style="font-size:0.73rem;">
                            <i class="bi bi-info-circle me-1"></i> Current concern we are currently in (origin facility)
                        </small>
                    </div>

                    <div class="col-md-6 <?= (!empty($posInvoiceTransfer) && empty($posInvoiceTransfer['is_company'])) ? 'd-none' : '' ?>">
                        <label class="form-label small fw-bold text-dark">
                            <i class="bi bi-truck text-primary me-1"></i> Destination Concern (Outward To Concern) *
                        </label>
                        <select name="destination_concern_id" id="dispatchConcernSelect" class="form-select form-select-sm fw-semibold border-primary" <?= (empty($posInvoiceTransfer) || !empty($posInvoiceTransfer['is_company'])) ? 'required' : '' ?>>
                            <option value="">-- Select Outward Destination Concern --</option>
                            <?php foreach ($allConcerns as $con): ?>
                                <option value="<?= $con['id'] ?>" data-concern-id="<?= (int)$con['id'] ?>" <?= ((int)$currentConcernId === (int)$con['id']) ? 'disabled hidden' : '' ?>>
                                    🏢 <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted d-block mt-1" style="font-size:0.73rem;">
                            <i class="bi bi-arrow-right-circle me-1"></i> Select from all created concerns which we outward to
                        </small>
                    </div>

                </div>

                <select id="dispatchBatchSelect" class="d-none" aria-hidden="true">
                    <option value="">No production batch selected</option>
                    <?php foreach ($availableBatches as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" data-concern="<?= (int)($b['concern_id'] ?? 0) ?>" data-batch-no="<?= htmlspecialchars($b['batch_no']) ?>" data-qc-no="<?= htmlspecialchars((string)($b['qc_no'] ?? '')) ?>" data-available-qty="<?= (float)$b['dispatch_qty'] ?>">
                            <?= htmlspecialchars($b['batch_no']) ?> &mdash; <?= htmlspecialchars($b['product_name'] ?? ($b['program_name'] ?? ($b['variant_name'] ?? 'Production Batch'))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div id="sectionOutwardMode">
                    <!-- Scanner Input Bar -->
                    <div class="card border-0 bg-light p-3 rounded-3 mb-3 border <?= !empty($posInvoiceTransfer) ? 'd-none' : '' ?>" id="outwardScannerTools">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label small fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-upc-scan text-primary fs-5"></i> Scan Production Batch or Finished Good
                            </label>
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 small">
                                Live Scanner Ready
                            </span>
                        </div>
                        <div class="input-group">
                            <span class="input-group-text bg-white text-muted"><i class="bi bi-qr-code-scan"></i></span>
                            <input type="text" id="outwardScanInput" class="form-control font-monospace fs-6" placeholder="Scan a batch label, QC number, finished-good QR, barcode, or Product Code..." autocomplete="off">
                            <button type="button" class="btn btn-primary px-3 fw-bold" id="outwardScanButton">
                                <i class="bi bi-plus-lg me-1"></i> Scan / Add
                            </button>
                            <button type="button" class="btn btn-outline-primary px-3 fw-bold bg-white" id="btnOpenOutwardStocksModal" onclick="openOutwardStocksModal()">
                                <i class="bi bi-box-seam me-1"></i> Stocks
                            </button>
                        </div>
                        <div id="outwardScanFeedback" class="small mt-1 text-muted" style="min-height: 20px;" aria-live="polite">
                            <i class="bi bi-info-circle me-1"></i> Scan a production batch carton or click Stocks to select available items.
                        </div>
                    </div>

                    <!-- Scanned Finished Goods Table -->
                    <div class="card border rounded-3 overflow-hidden mb-3">
                        <div class="card-header bg-white py-2 border-bottom d-flex justify-content-between align-items-center">
                            <span class="small fw-bold text-dark"><i class="bi bi-list-check me-1 text-primary"></i> Scanned Outward Items (<span id="fgItemsCount">0</span>)</span>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-success-subtle text-success border border-success-subtle" id="fgTotalPcsBadge">0 pcs scanned</span>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size: 0.74rem;" onclick="clearAllScanned()">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Clear Scanned
                                </button>
                            </div>
                        </div>
                        <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
                            <table class="table table-sm table-hover align-middle mb-0" id="tableFgScanned">
                                <thead class="bg-light text-muted small text-uppercase" style="font-size:0.7rem;">
                                    <tr>
                                        <th class="ps-3 py-2">TYPE / PRODUCT</th>
                                        <th>PRODUCT CODE / BATCH NO.</th>
                                        <th>SIZE</th>
                                        <th>AVAILABLE GOOD STOCK</th>
                                        <th style="width: 140px;">QTY TO DISPATCH</th>
                                        <th class="text-end pe-3" style="width: 60px;">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody id="fgScannedTbody">
                                    <tr id="emptyFgRow">
                                        <td colspan="6" class="text-center py-4 text-muted small">
                                            <i class="bi bi-upc-scan fs-3 d-block text-secondary opacity-50 mb-1"></i>
                                            Scan a production batch or finished-good product to add it here.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <?php if (!empty($posInvoiceTransfer)): ?>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">Destination Customer</label>
                            <div class="form-control form-control-sm bg-white">
                                <?= htmlspecialchars($posInvoiceTransfer['customer_name']) ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <hr class="my-3 text-muted">

                <!-- SECTION C: Common Logistics & Vehicle Info (Single Row) -->
                <div class="row g-2 align-items-start">
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold text-secondary text-truncate d-block" title="Total Boxes / Cartons">
                            <i class="bi bi-boxes me-1"></i>Boxes / Cartons
                        </label>
                        <input type="number" name="total_boxes" id="totalBoxesInput" class="form-control form-control-sm" min="1" max="99999" step="1" placeholder="1" title="Enter a whole number between 1 and 99999.">
                    </div>

                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold text-secondary text-truncate d-block">Vehicle Number (Optional)</label>
                        <input type="text" name="vehicle_number" class="form-control form-control-sm font-monospace text-uppercase" placeholder="e.g. TN 12 AB 1234" pattern="(?:[A-Za-z]{2}[\s-]?\d{1,2}[\s-]?[A-Za-z]{1,3}[\s-]?\d{1,4}|\d{2}[\s-]?[Bb][Hh][\s-]?\d{4}[\s-]?[A-Za-z]{1,2})" title="Enter a valid Indian registration, e.g. TN 12 AB 1234.">
                    </div>

                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold text-secondary text-truncate d-block">Driver Name</label>
                        <input type="text" name="driver_name" class="form-control form-control-sm" placeholder="Enter driver name" maxlength="100" title="Use a name with letters, spaces, apostrophes, periods, or hyphens.">
                    </div>

                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold text-secondary text-truncate d-block">Driver Contact</label>
                        <input type="tel" name="driver_contact" id="add_driver_contact" class="form-control form-control-sm" placeholder="e.g. 9876543210" inputmode="numeric" maxlength="10" pattern="[6-9][0-9]{9}" oninput="validateOutwardDriverContact(this)" onblur="validateOutwardDriverContact(this)">
                        <div class="invalid-feedback">Enter a valid 10-digit mobile number (starting with 6–9).</div>
                    </div>

                    <div class="col-12 col-md-3">
                        <label class="form-label small fw-semibold text-secondary text-truncate d-block">Notes / Remarks</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="e.g. Priority shipment" maxlength="2000">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" id="btnSubmitOutward" class="btn btn-primary btn-sm px-4 fw-semibold shadow-sm" style="background:var(--primary); border-color:var(--primary);">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Confirm &amp; Dispatch Consignment
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Popup Modal: Available Stock Selection with Filters -->
<div class="modal fade" id="modalOutwardAvailableStocks" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white py-2.5 px-4" style="background: var(--primary);">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-box-seam me-2"></i> Select Available Stock
                    <span class="badge bg-white text-primary ms-2" id="fgAvailableMatchCount">0 items</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterCategory" list="fgFilterCategoryList" class="form-control form-control-sm" placeholder="Category..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterCategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterSubcategory" list="fgFilterSubcategoryList" class="form-control form-control-sm" placeholder="Subcategory..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterSubSubcategory" list="fgFilterSubSubcategoryList" class="form-control form-control-sm" placeholder="Item Name..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterSubSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterProduct" list="fgFilterProductList" class="form-control form-control-sm" placeholder="Product name..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterProductList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterAttribute" list="fgFilterAttributeList" class="form-control form-control-sm" placeholder="Attribute..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterAttributeList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="fgFilterPrice" list="fgFilterPriceList" class="form-control form-control-sm" placeholder="Price..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white" onclick="clearFgStockFilters()" title="Clear stock filters">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <datalist id="fgFilterPriceList"></datalist>
                    </div>
                </div>
                <div class="card border rounded-3 overflow-hidden bg-white">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" id="fgAvailableStockTable" style="font-size: 0.82rem;">
                            <thead class="bg-light text-muted text-uppercase sticky-top" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input m-0" id="fgStockSelectAll" onchange="toggleAllVisibleFgStocks(this.checked)" title="Select all visible items" style="cursor: pointer;">
                                    </th>
                                    <th>Product / Code</th>
                                    <th>Category</th>
                                    <th>Attribute / Size</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end pe-3">Available</th>
                                </tr>
                            </thead>
                            <tbody id="fgAvailableStockTbody">
                                <?php foreach ($stockVariants as $sv):
                                    $rawSvCode = trim((string)($sv['product_code'] ?? ''));
                                    $fullSvCode = preg_match('/^\d+$/', $rawSvCode)
                                        ? (\App\Services\QrService::formatBrandVariantCode((int)$sv['id']) ?: ('GRMV' . str_pad($rawSvCode, 3, '0', STR_PAD_LEFT)))
                                        : ($rawSvCode ?: \App\Services\QrService::formatBrandVariantCode((int)$sv['id']));
                                    $svPriceNum = (float)($sv['price'] ?? 0);
                                    $svPriceStr = rtrim(rtrim(number_format($svPriceNum, 2, '.', ''), '0'), '.');
                                    $catParts = array_filter([
                                        trim((string)($sv['category_name'] ?? '')),
                                        trim((string)($sv['subcategory_name'] ?? '')),
                                        trim((string)($sv['sub_subcategory_name'] ?? '')),
                                    ]);
                                ?>
                                    <tr class="fg-stock-row"
                                        data-variant-id="<?= (int)$sv['id'] ?>"
                                        data-concern-id="<?= (int)$sv['concern_id'] ?>"
                                        data-sku="<?= htmlspecialchars($fullSvCode) ?>"
                                        data-name="<?= htmlspecialchars($sv['name']) ?>"
                                        data-size="<?= htmlspecialchars($sv['size'] ?? 'Free') ?>"
                                        data-category="<?= htmlspecialchars((string)($sv['category_name'] ?? '')) ?>"
                                        data-subcategory="<?= htmlspecialchars((string)($sv['subcategory_name'] ?? '')) ?>"
                                        data-subsubcategory="<?= htmlspecialchars((string)($sv['sub_subcategory_name'] ?? '')) ?>"
                                        data-attributes="<?= htmlspecialchars((string)($sv['attributes_text'] ?? '')) ?>"
                                        data-price="<?= htmlspecialchars($svPriceStr) ?>"
                                        data-stock="<?= (int)$sv['stock_qty'] ?>"
                                        style="cursor: pointer;"
                                        onclick="if(event.target.tagName !== 'INPUT') { const cb = this.querySelector('.fg-stock-row-check'); if(cb) { cb.checked = !cb.checked; onFgStockCheckboxChange(cb); } }">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input fg-stock-row-check m-0" value="<?= (int)$sv['id'] ?>" onchange="onFgStockCheckboxChange(this)" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($sv['name']) ?></div>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars($fullSvCode) ?></div>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars(!empty($catParts) ? implode(' / ', $catParts) : '—') ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars((string)(($sv['attributes_text'] ?? '') !== '' ? $sv['attributes_text'] : ($sv['size'] ?? 'Free'))) ?></span>
                                        </td>
                                        <td class="text-end text-nowrap fw-semibold"><?= $svPriceNum > 0 ? ('₹' . htmlspecialchars($svPriceStr)) : '—' ?></td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= (int)$sv['stock_qty'] ?> pcs</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="fgAvailableEmptyRow" style="display: none;">
                                    <td colspan="6" class="text-center py-3 text-muted small">
                                        No available stock items match the selected filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-2">
                <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (\App\Core\Auth::can('outward', 'edit')): ?>
<!-- Modal 2: Edit Outward Dispatch -->
<div class="modal fade" id="modalEditOutward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/m/outward/update') ?>" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
            <input type="hidden" name="id" id="edit_outward_id">
            <input type="hidden" name="concern_id" value="<?= (int)($selectedConcernId ?? 0) ?>">
            <div class="modal-header bg-white py-3 border-bottom">
                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil me-2 text-primary"></i> Edit Outward Dispatch</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">Outward Gate Pass</label>
                        <input type="text" id="edit_outward_no" class="form-control form-control-sm font-monospace bg-light" readonly>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Vehicle Number (Optional)</label>
                        <input type="text" name="vehicle_number" id="edit_vehicle_number" class="form-control form-control-sm font-monospace text-uppercase">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Total Boxes</label>
                        <input type="number" name="total_boxes" id="edit_total_boxes" class="form-control form-control-sm" min="1">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Driver Name</label>
                        <input type="text" name="driver_name" id="edit_driver_name" class="form-control form-control-sm" placeholder="Enter driver name" maxlength="100">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Driver Contact</label>
                        <input type="tel" name="driver_contact" id="edit_driver_contact" class="form-control form-control-sm" placeholder="e.g. 9876543210" inputmode="numeric" maxlength="10" pattern="[6-9][0-9]{9}" oninput="validateOutwardDriverContact(this)" onblur="validateOutwardDriverContact(this)">
                        <div class="invalid-feedback">Enter a valid 10-digit mobile number (starting with 6–9).</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary"><i class="bi bi-buildings text-primary me-1"></i> Destination Concern</label>
                        <select name="destination_concern_id" id="edit_destination_concern_id" class="form-select form-select-sm">
                            <option value="">-- Select Created Concern --</option>
                            <?php foreach ($allConcerns as $con): ?>
                                <option value="<?= $con['id'] ?>" data-concern-id="<?= (int)$con['id'] ?>">
                                    🏢 <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Destination Warehouse / Facility</label>
                        <input type="text" name="warehouse_name" id="edit_warehouse_name" class="form-control form-control-sm">
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">Status</label>
                        <select name="status" id="edit_status" class="form-select form-select-sm">
                            <option value="DISPATCHED">✔ DISPATCHED</option>
                            <option value="IN_TRANSIT">🚚 IN TRANSIT</option>
                            <option value="DELIVERED">📦 DELIVERED</option>
                            <option value="PREPARING">⏳ PREPARING</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold text-secondary">Notes / Remarks</label>
                        <input type="text" name="notes" id="edit_notes" class="form-control form-control-sm" placeholder="e.g. Priority shipment">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold shadow-sm">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Popup Modal: Available Stock Selection with Filters -->
<div class="modal fade" id="modalOutwardAvailableStocks" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white py-2.5 px-4" style="background: var(--primary);">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-box-seam me-2"></i> Select Available Stock
                    <span class="badge bg-white text-primary ms-2" id="fgAvailableMatchCount">0 items</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterCategory" list="fgFilterCategoryList" class="form-control form-control-sm" placeholder="Category..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterCategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterSubcategory" list="fgFilterSubcategoryList" class="form-control form-control-sm" placeholder="Subcategory..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterSubSubcategory" list="fgFilterSubSubcategoryList" class="form-control form-control-sm" placeholder="Item Name..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterSubSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterProduct" list="fgFilterProductList" class="form-control form-control-sm" placeholder="Product name..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterProductList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="fgFilterAttribute" list="fgFilterAttributeList" class="form-control form-control-sm" placeholder="Attribute..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                        <datalist id="fgFilterAttributeList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="fgFilterPrice" list="fgFilterPriceList" class="form-control form-control-sm" placeholder="Price..." oninput="filterFgQuickSelectOptions()" onchange="filterFgQuickSelectOptions()" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white" onclick="clearFgStockFilters()" title="Clear stock filters">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <datalist id="fgFilterPriceList"></datalist>
                    </div>
                </div>
                <div class="card border rounded-3 overflow-hidden bg-white">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" id="fgAvailableStockTable" style="font-size: 0.82rem;">
                            <thead class="bg-light text-muted text-uppercase sticky-top" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input m-0" id="fgStockSelectAll" onchange="toggleAllVisibleFgStocks(this.checked)" title="Select all visible items" style="cursor: pointer;">
                                    </th>
                                    <th>Product / Code</th>
                                    <th>Category</th>
                                    <th>Attribute / Size</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end pe-3">Available</th>
                                </tr>
                            </thead>
                            <tbody id="fgAvailableStockTbody">
                                <?php foreach ($stockVariants as $sv):
                                    $rawSvCode = trim((string)($sv['product_code'] ?? ''));
                                    $fullSvCode = preg_match('/^\d+$/', $rawSvCode)
                                        ? (\App\Services\QrService::formatBrandVariantCode((int)$sv['id']) ?: ('GRMV' . str_pad($rawSvCode, 3, '0', STR_PAD_LEFT)))
                                        : ($rawSvCode ?: \App\Services\QrService::formatBrandVariantCode((int)$sv['id']));
                                    $svPriceNum = (float)($sv['price'] ?? 0);
                                    $svPriceStr = rtrim(rtrim(number_format($svPriceNum, 2, '.', ''), '0'), '.');
                                    $catParts = array_filter([
                                        trim((string)($sv['category_name'] ?? '')),
                                        trim((string)($sv['subcategory_name'] ?? '')),
                                        trim((string)($sv['sub_subcategory_name'] ?? '')),
                                    ]);
                                ?>
                                    <tr class="fg-stock-row"
                                        data-variant-id="<?= (int)$sv['id'] ?>"
                                        data-concern-id="<?= (int)$sv['concern_id'] ?>"
                                        data-sku="<?= htmlspecialchars($fullSvCode) ?>"
                                        data-name="<?= htmlspecialchars($sv['name']) ?>"
                                        data-size="<?= htmlspecialchars($sv['size'] ?? 'Free') ?>"
                                        data-category="<?= htmlspecialchars((string)($sv['category_name'] ?? '')) ?>"
                                        data-subcategory="<?= htmlspecialchars((string)($sv['subcategory_name'] ?? '')) ?>"
                                        data-subsubcategory="<?= htmlspecialchars((string)($sv['sub_subcategory_name'] ?? '')) ?>"
                                        data-attributes="<?= htmlspecialchars((string)($sv['attributes_text'] ?? '')) ?>"
                                        data-price="<?= htmlspecialchars($svPriceStr) ?>"
                                        data-stock="<?= (int)$sv['stock_qty'] ?>"
                                        style="cursor: pointer;"
                                        onclick="if(event.target.tagName !== 'INPUT') { const cb = this.querySelector('.fg-stock-row-check'); if(cb) { cb.checked = !cb.checked; onFgStockCheckboxChange(cb); } }">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input fg-stock-row-check m-0" value="<?= (int)$sv['id'] ?>" onchange="onFgStockCheckboxChange(this)" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($sv['name']) ?></div>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars($fullSvCode) ?></div>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars(!empty($catParts) ? implode(' / ', $catParts) : '—') ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars((string)(($sv['attributes_text'] ?? '') !== '' ? $sv['attributes_text'] : ($sv['size'] ?? 'Free'))) ?></span>
                                        </td>
                                        <td class="text-end text-nowrap fw-semibold"><?= $svPriceNum > 0 ? ('₹' . htmlspecialchars($svPriceStr)) : '—' ?></td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= (int)$sv['stock_qty'] ?> pcs</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="fgAvailableEmptyRow" style="display: none;">
                                    <td colspan="6" class="text-center py-3 text-muted small">
                                        No available stock items match the selected filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-2">
                <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal 3: Traceability Details Modal -->
<div class="modal fade" id="modalTraceability" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-shield-check me-2 text-info"></i> Consignment Traceability Audit</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3" id="traceBody">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <div class="small text-muted mt-2">Loading traceability timeline...</div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= \App\Core\Controller::url('/assets/js/qrcode.min.js') ?>"></script>
<script>
// Catalog variants lookup for barcode/QR scanner
const availableVariants = <?= json_encode($stockVariants) ?>;
const isPosInvoiceTransfer = <?= !empty($posInvoiceTransfer) ? 'true' : 'false' ?>;
const initialPosInvoiceItems = <?= json_encode($posInvoiceItems ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

// Scanned items dictionary: { variant_id: { variant_id, concern_id, name, sku, size, stock, qty } }
let scannedFgMap = {};
if (isPosInvoiceTransfer) {
    initialPosInvoiceItems.forEach(function(item) {
        const id = parseInt(item.variant_id, 10);
        scannedFgMap[id] = {
            variant_id: id,
            name: item.name,
            sku: item.product_code || 'SKU-' + id,
            size: item.size || 'Free',
            stock: 0,
            qty: parseFloat(item.qty)
        };
    });
}

function excludeSourceConcernFromDestination(destinationId, sourceConcernId) {
    const destination = document.getElementById(destinationId);
    if (!destination) return;
    const sourceId = parseInt(sourceConcernId || '0', 10);
    Array.from(destination.options).forEach(function(option) {
        if (!option.value) return;
        const sameConcern = parseInt(option.getAttribute('data-concern-id') || option.value, 10) === sourceId;
        option.disabled = sameConcern;
        option.hidden = sameConcern;
    });
    if (destination.value && parseInt(destination.value, 10) === sourceId) {
        destination.value = '';
    }
}

function getSelectedBatchOption() {
    const select = document.getElementById('dispatchBatchSelect');
    return select && select.value ? select.options[select.selectedIndex] : null;
}

function filterOutwardItemsByConcern(conId) {
    excludeSourceConcernFromDestination('dispatchConcernSelect', conId);
    const select = document.getElementById('dispatchBatchSelect');
    if (!select) {
        refreshFgStockAvailability();
        return;
    }
    const conIdStr = String(conId || '');
    Array.from(select.options).forEach((opt, idx) => {
        if (idx === 0) return;
        const c = opt.getAttribute('data-concern');
        if (!conIdStr || !c || String(c) === conIdStr) {
            opt.style.display = '';
        } else {
            opt.style.display = 'none';
        }
    });

    const currentOpt = select.options[select.selectedIndex];
    if (currentOpt && currentOpt.style.display === 'none') {
        select.value = '';
        document.getElementById('production_batch_id').value = '';
    }
    refreshFgStockAvailability();
    renderScannedTable();
}

function getSelectedFgConcernId() {
    const source = document.getElementById('sourceConcernSelect');
    return source ? parseInt(source.value || '0', 10) : 0;
}

function clearFgStockFilters() {
    ['fgFilterCategory', 'fgFilterSubcategory', 'fgFilterSubSubcategory', 'fgFilterProduct', 'fgFilterAttribute', 'fgFilterPrice'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    filterFgQuickSelectOptions();
}

function populateFgFilterDatalist(listId, values) {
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

function filterFgQuickSelectOptions() {
    const concernId = getSelectedFgConcernId();
    const rows = Array.from(document.querySelectorAll('#fgAvailableStockTbody tr.fg-stock-row'));
    if (!rows.length) return;

    const qCat = (document.getElementById('fgFilterCategory')?.value || '').trim().toLowerCase();
    const qSub = (document.getElementById('fgFilterSubcategory')?.value || '').trim().toLowerCase();
    const qSsub = (document.getElementById('fgFilterSubSubcategory')?.value || '').trim().toLowerCase();
    const qProd = (document.getElementById('fgFilterProduct')?.value || '').trim().toLowerCase();
    const qAttr = (document.getElementById('fgFilterAttribute')?.value || '').trim().toLowerCase();
    const qPrice = (document.getElementById('fgFilterPrice')?.value || '').trim().toLowerCase();

    const cats = [], subs = [], ssubs = [], prods = [], attrs = [], prices = [];
    let visibleCount = 0;

    rows.forEach(row => {
        const matchesConcern = parseInt(row.dataset.concernId || '0', 10) === concernId;
        const hasStock = parseInt(row.dataset.stock || '0', 10) > 0;
        if (!matchesConcern || !hasStock) {
            row.style.display = 'none';
            return;
        }

        const oCat = row.dataset.category || '';
        const oSub = row.dataset.subcategory || '';
        const oSsub = row.dataset.subsubcategory || '';
        const oName = row.dataset.name || '';
        const oSku = row.dataset.sku || '';
        const oAttr = row.dataset.attributes || '';
        const oSize = row.dataset.size || '';
        const oPrice = row.dataset.price || '';

        if (oCat) cats.push(oCat);
        if (oSub && (!qCat || oCat.toLowerCase().includes(qCat))) subs.push(oSub);
        if (oSsub && (!qCat || oCat.toLowerCase().includes(qCat)) && (!qSub || oSub.toLowerCase().includes(qSub))) ssubs.push(oSsub);
        if (oName) prods.push(oName);
        if (oAttr) {
            oAttr.split(',').forEach(part => {
                const t = part.trim();
                if (t) attrs.push(t);
            });
        } else if (oSize) {
            attrs.push(oSize);
        }
        if (oPrice) prices.push(oPrice);

        const matchCat = !qCat || oCat.toLowerCase().includes(qCat);
        const matchSub = !qSub || oSub.toLowerCase().includes(qSub);
        const matchSsub = !qSsub || oSsub.toLowerCase().includes(qSsub);
        const matchProd = !qProd || oName.toLowerCase().includes(qProd) || oSku.toLowerCase().includes(qProd);
        const matchAttr = !qAttr || oAttr.toLowerCase().includes(qAttr) || oSize.toLowerCase().includes(qAttr);
        const matchPrice = !qPrice || oPrice.toLowerCase().includes(qPrice);

        const isVisible = matchCat && matchSub && matchSsub && matchProd && matchAttr && matchPrice;
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleCount++;
    });

    populateFgFilterDatalist('fgFilterCategoryList', cats);
    populateFgFilterDatalist('fgFilterSubcategoryList', subs);
    populateFgFilterDatalist('fgFilterSubSubcategoryList', ssubs);
    populateFgFilterDatalist('fgFilterProductList', prods);
    populateFgFilterDatalist('fgFilterAttributeList', attrs);
    populateFgFilterDatalist('fgFilterPriceList', prices);

    const matchBadge = document.getElementById('fgAvailableMatchCount');
    if (matchBadge) {
        matchBadge.textContent = `${visibleCount} ${visibleCount === 1 ? 'item' : 'items'}`;
    }
    const emptyRow = document.getElementById('fgAvailableEmptyRow');
    if (emptyRow) {
        emptyRow.style.display = visibleCount === 0 ? '' : 'none';
    }
    syncAvailableStockCheckboxes();
}

function syncAvailableStockCheckboxes() {
    const rows = Array.from(document.querySelectorAll('#fgAvailableStockTbody tr.fg-stock-row'));
    let visibleCount = 0;
    let checkedVisibleCount = 0;
    rows.forEach(row => {
        const vid = parseInt(row.dataset.variantId || '0', 10);
        const cb = row.querySelector('.fg-stock-row-check');
        if (!cb) return;
        cb.checked = Boolean(scannedFgMap[vid]);
        if (row.style.display !== 'none') {
            visibleCount++;
            if (cb.checked) checkedVisibleCount++;
        }
    });
    const selectAllCb = document.getElementById('fgStockSelectAll');
    if (selectAllCb) {
        selectAllCb.checked = visibleCount > 0 && checkedVisibleCount === visibleCount;
        selectAllCb.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < visibleCount;
    }
}

function onFgStockCheckboxChange(cb) {
    const vId = parseInt(cb.value || '0', 10);
    if (!vId) return;
    if (cb.checked) {
        const selectedConcernId = getSelectedFgConcernId();
        const match = availableVariants.find(v =>
            parseInt(v.id, 10) === vId &&
            parseInt(v.concern_id, 10) === selectedConcernId
        );
        if (!match) {
            cb.checked = false;
            return;
        }
        if (!scannedFgMap[vId]) {
            addScannedVariant(match);
        }
    } else {
        delete scannedFgMap[vId];
        renderScannedTable();
    }
}

function toggleAllVisibleFgStocks(checked) {
    const selectedConcernId = getSelectedFgConcernId();
    document.querySelectorAll('#fgAvailableStockTbody tr.fg-stock-row').forEach(row => {
        if (row.style.display === 'none') return;
        const vId = parseInt(row.dataset.variantId || '0', 10);
        const cb = row.querySelector('.fg-stock-row-check');
        if (!vId || !cb) return;
        if (checked) {
            if (!scannedFgMap[vId]) {
                const match = availableVariants.find(v =>
                    parseInt(v.id, 10) === vId &&
                    parseInt(v.concern_id, 10) === selectedConcernId
                );
                if (match) {
                    const stock = parseInt(match.stock_qty || 0, 10);
                    if (stock > 0) {
                        scannedFgMap[vId] = {
                            variant_id: vId,
                            concern_id: parseInt(match.concern_id, 10),
                            name: match.name,
                            product_code: formatFullVariantCode(match.product_code, match.id),
                            size: match.size || 'Free',
                            stock: stock,
                            qty: 1
                        };
                    }
                }
            }
        } else {
            delete scannedFgMap[vId];
        }
    });
    renderScannedTable();
}

function openOutwardStocksModal() {
    filterFgQuickSelectOptions();
    const stocksEl = document.getElementById('modalOutwardAvailableStocks');
    if (stocksEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(stocksEl).show();
    }
}

document.getElementById('modalOutwardAvailableStocks')?.addEventListener('hidden.bs.modal', function() {
    const outwardEl = document.getElementById('modalNewOutward');
    if (outwardEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(outwardEl).show();
    }
});

function refreshFgStockAvailability() {
    filterFgQuickSelectOptions();

    let removedItems = 0;
    let adjustedItems = 0;
    if (!isPosInvoiceTransfer) {
        Object.keys(scannedFgMap).forEach(id => {
            const item = scannedFgMap[id];
            const variant = availableVariants.find(v => parseInt(v.id, 10) === item.variant_id);
            if (!variant || parseInt(variant.concern_id, 10) !== concernId || parseInt(variant.stock_qty || 0, 10) <= 0) {
                delete scannedFgMap[id];
                removedItems++;
                return;
            }

            item.stock = parseInt(variant.stock_qty, 10);
            if (item.qty > item.stock) {
                item.qty = item.stock;
                adjustedItems++;
            }
        });
    }
    renderScannedTable();
    if (removedItems || adjustedItems) {
        const changes = [];
        if (removedItems) changes.push(`${removedItems} unavailable item${removedItems === 1 ? '' : 's'} removed`);
        if (adjustedItems) changes.push(`${adjustedItems} item ${adjustedItems === 1 ? 'quantity was' : 'quantities were'} reduced to available stock`);
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i> ${changes.join('; ')} for the selected concern.</span>`;
    }
}

function processOutwardScan(scannedCode) {
    const input = document.getElementById('outwardScanInput');
    const feedback = document.getElementById('outwardScanFeedback');
    const batchSelect = document.getElementById('dispatchBatchSelect');
    if (!input || !feedback || !batchSelect) return;
    const code = String(scannedCode || input.value || '').trim();
    if (!code) {
        feedback.innerHTML = '<span class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i> Scan or enter a batch label, barcode, or Product Code.</span>';
        playScannerBeep('error');
        return;
    }

    const normalizedCode = code.toUpperCase();
    const selectedConcernId = getSelectedFgConcernId();
    const batchMatches = Array.from(batchSelect.options).slice(1).filter(function(option) {
        const sameConcern = parseInt(option.getAttribute('data-concern') || '0', 10) === selectedConcernId;
        const codeMatches = [option.getAttribute('data-batch-no'), option.getAttribute('data-qc-no')]
            .some(function(batchCode) {
                return String(batchCode || '').trim().toUpperCase() === normalizedCode;
            });
        return sameConcern && codeMatches;
    });

    if (batchMatches.length > 1) {
        feedback.innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i> This QC number matches multiple batches; scan the unique batch number.</span>';
        playScannerBeep('error');
        input.select();
        return;
    }
    if (batchMatches.length === 1) {
        const batch = batchMatches[0];
        const existing = getSelectedBatchOption();
        if (existing && existing.value !== batch.value) {
            feedback.innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i> One production batch is allowed per outward manifest. Clear the selected batch before scanning another.</span>';
            playScannerBeep('error');
            input.select();
            return;
        }
        batchSelect.value = batch.value;
        document.getElementById('production_batch_id').value = batch.value;
        feedback.innerHTML = `<span class="text-success"><i class="bi bi-check-circle me-1"></i> Production batch ${batch.getAttribute('data-batch-no')} added (${batch.getAttribute('data-available-qty')} good pcs available).</span>`;
        playScannerBeep('success');
        input.value = '';
        renderScannedTable();
        input.focus();
        return;
    }

    processFinishedGoodScan(code);
}

function openNewDispatchModal() {
    new bootstrap.Modal(document.getElementById('modalAddOutward')).show();
    if (!isPosInvoiceTransfer) {
        setTimeout(() => {
            const input = document.getElementById('outwardScanInput');
            if (input) input.focus();
        }, 150);
    }
}

// Web Audio API beep sound for realistic barcode scanner feedback
function playScannerBeep(type = 'success') {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.connect(gain);
        gain.connect(audioCtx.destination);

        if (type === 'success') {
            osc.frequency.setValueAtTime(1400, audioCtx.currentTime); // crisp high beep
            gain.gain.setValueAtTime(0.12, audioCtx.currentTime);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.09);
        } else {
            osc.frequency.setValueAtTime(350, audioCtx.currentTime); // low buzz
            gain.gain.setValueAtTime(0.15, audioCtx.currentTime);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.2);
        }
    } catch (e) {
        // AudioContext not allowed or unsupported
    }
}

function processFinishedGoodScan(code) {
    const input = document.getElementById('outwardScanInput');
    const feedback = document.getElementById('outwardScanFeedback');
    const lowerCode = String(code || '').trim().toLowerCase();
    const selectedConcernId = getSelectedFgConcernId();

    const matchesVariantCode = (v) => (
        (v.product_code && v.product_code.toLowerCase() === lowerCode) ||
        (v.qr_code && v.qr_code.toLowerCase() === lowerCode) ||
        String(v.id) === lowerCode
    );
    const matchesVariantName = (v) => (
        v.name && v.name.toLowerCase().includes(lowerCode)
    );

    const match =
        availableVariants.find(v =>
            parseInt(v.concern_id, 10) === selectedConcernId &&
            parseInt(v.stock_qty || 0, 10) > 0 &&
            matchesVariantCode(v)
        ) ||
        availableVariants.find(v =>
            parseInt(v.concern_id, 10) === selectedConcernId &&
            parseInt(v.stock_qty || 0, 10) > 0 &&
            matchesVariantName(v)
        );

    if (match) {
        if (!addScannedVariant(match)) return;
        feedback.innerHTML = `<span class="text-success fw-bold"><i class="bi bi-check-circle-fill me-1"></i> Added finished good: ${match.name} (${match.product_code}), +1 piece.</span>`;
        playScannerBeep('success');
        input.value = '';
        input.focus();
    } else {
        const otherConcernMatch = availableVariants.find(v =>
            parseInt(v.concern_id, 10) !== selectedConcernId &&
            matchesVariantCode(v)
        );
        if (otherConcernMatch) {
            feedback.innerHTML = `<span class="text-danger fw-semibold"><i class="bi bi-shield-exclamation me-1"></i> This product belongs to another concern and cannot be scanned here.</span>`;
        } else {
            feedback.innerHTML = `<span class="text-danger fw-semibold"><i class="bi bi-x-circle me-1"></i> No available QC-passed batch or finished good matched '${code}' in the selected concern.</span>`;
        }
        playScannerBeep('error');
        input.select();
    }
}

function formatFullVariantCode(rawCode, id) {
    const clean = String(rawCode || '').trim();
    if (/^\d+$/.test(clean)) {
        return 'GRMV' + clean.padStart(3, '0');
    }
    return clean || ('GRMV' + String(id).padStart(3, '0'));
}

function quickAddFromSelect(select) {
    const opt = select.options[select.selectedIndex];
    if (!opt || !opt.value) return;

    const vId = parseInt(opt.value);
    const selectedConcernId = getSelectedFgConcernId();
    const match = availableVariants.find(v =>
        parseInt(v.id, 10) === vId &&
        parseInt(v.concern_id, 10) === selectedConcernId
    );
    if (!match) {
        document.getElementById('outwardScanFeedback').innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-shield-exclamation me-1"></i> Only products from the selected concern can be added.</span>';
        playScannerBeep('error');
        select.value = '';
        return;
    }
    if (match) {
        if (!addScannedVariant(match)) {
            select.value = '';
            return;
        }
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-success"><i class="bi bi-check-circle me-1"></i> Added: ${match.name} (${formatFullVariantCode(match.product_code, match.id)}).</span>`;
        playScannerBeep('success');
    }
    select.value = '';
}

function addScannedVariant(v) {
    const id = parseInt(v.id);
    const stock = parseInt(v.stock_qty || 0, 10);
    if (parseInt(v.concern_id, 10) !== getSelectedFgConcernId() || stock <= 0) {
        document.getElementById('outwardScanFeedback').innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i> This item has no available good stock in the selected concern.</span>';
        playScannerBeep('error');
        return false;
    }
    if (scannedFgMap[id] && scannedFgMap[id].qty >= stock) {
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-danger"><i class="bi bi-x-circle me-1"></i> Cannot add more; only ${stock} pcs are available.</span>`;
        playScannerBeep('error');
        return false;
    }
    if (!scannedFgMap[id]) {
        scannedFgMap[id] = {
            variant_id: id,
            concern_id: parseInt(v.concern_id, 10),
            name: v.name,
            sku: formatFullVariantCode(v.product_code, id),
            size: v.size || 'Free',
            stock: parseInt(v.stock_qty || 0),
            qty: 1
        };
    } else {
        scannedFgMap[id].qty += 1;
    }
    renderScannedTable();
    return true;
}

function updateScannedQty(id, delta) {
    if (!scannedFgMap[id]) return;
    const item = scannedFgMap[id];
    if (delta > 0 && (item.stock <= 0 || item.qty + delta > item.stock)) {
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-danger"><i class="bi bi-x-circle me-1"></i> Quantity cannot exceed ${item.stock} available pcs.</span>`;
        playScannerBeep('error');
        return;
    }
    item.qty += delta;
    if (scannedFgMap[id].qty <= 0) {
        delete scannedFgMap[id];
    }
    renderScannedTable();
}

function setScannedQtyManual(id, input) {
    const val = parseInt(input.value) || 0;
    if (val <= 0) {
        delete scannedFgMap[id];
    } else if (val > scannedFgMap[id].stock) {
        scannedFgMap[id].qty = Math.max(1, scannedFgMap[id].stock);
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-danger"><i class="bi bi-x-circle me-1"></i> Quantity was limited to ${scannedFgMap[id].stock} available pcs.</span>`;
        playScannerBeep('error');
    } else {
        scannedFgMap[id].qty = val;
    }
    renderScannedTable();
}

function removeScannedItem(id) {
    delete scannedFgMap[id];
    renderScannedTable();
}

function clearSelectedBatch() {
    const batchSelect = document.getElementById('dispatchBatchSelect');
    if (batchSelect) batchSelect.value = '';
    document.getElementById('production_batch_id').value = '';
    renderScannedTable();
}

function clearAllScanned() {
    scannedFgMap = {};
    clearSelectedBatch();
    renderScannedTable();
    document.getElementById('outwardScanFeedback').innerHTML = '<span class="text-muted"><i class="bi bi-info-circle me-1"></i> Scanned items cleared.</span>';
}

function renderScannedTable() {
    const tbody = document.getElementById('fgScannedTbody');
    const items = Object.values(scannedFgMap);
    const batch = getSelectedBatchOption();
    const countBadge = document.getElementById('fgItemsCount');
    const pcsBadge = document.getElementById('fgTotalPcsBadge');
    const jsonInput = document.getElementById('scanned_items_json');

    countBadge.innerText = items.length + (batch ? 1 : 0);

    let totalPcs = batch ? parseFloat(batch.getAttribute('data-available-qty') || '0') : 0;
    items.forEach(it => { totalPcs += it.qty; });
    pcsBadge.innerText = totalPcs + ' pcs';

    jsonInput.value = JSON.stringify(items);
    syncAvailableStockCheckboxes();

    if (items.length === 0 && !batch) {
        tbody.innerHTML = `
            <tr id="emptyFgRow">
                <td colspan="5" class="text-center py-4 text-muted small">
                    <i class="bi bi-upc-scan fs-3 d-block text-secondary opacity-50 mb-1"></i>
                    Scan a production batch or finished-good product to add it here.
                </td>
            </tr>
        `;
        return;
    }

    let html = '';
    if (batch) {
        const batchNo = batch.getAttribute('data-batch-no') || batch.textContent.trim();
        const qcNo = batch.getAttribute('data-qc-no') || '-';
        const batchQty = parseFloat(batch.getAttribute('data-available-qty') || '0');
        html += `
            <tr>
                <td class="ps-3 py-2">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Production batch</span>
                </td>
                <td class="font-monospace fw-semibold">${batchNo}<small class="d-block text-muted fw-normal">QC ${qcNo}</small></td>
                <td><span class="badge bg-light text-dark border">Multiple</span></td>
                <td><span class="badge bg-success-subtle text-success border border-success-subtle">Available: ${batchQty} pcs</span></td>
                <td><span class="fw-bold font-monospace">${batchQty}</span></td>
                <td class="text-end pe-3">
                    <button type="button" class="btn btn-sm btn-outline-danger p-1" onclick="clearSelectedBatch()" title="Remove batch"><i class="bi bi-trash"></i></button>
                </td>
            </tr>
        `;
    }
    items.forEach((it, idx) => {
        const isOverStock = it.stock <= 0 || it.qty > it.stock;
        const stockLabel = isPosInvoiceTransfer
            ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">POS invoice</span>'
            : `<span class="badge ${isOverStock ? 'bg-danger' : 'bg-success-subtle text-success border border-success-subtle'}">Available: ${it.stock} pcs</span>`;
        const quantityControl = isPosInvoiceTransfer
            ? `<span class="fw-bold font-monospace">${it.qty}</span>`
            : `<div class="input-group input-group-sm" style="width: 120px;">
                    <button class="btn btn-outline-secondary px-2" type="button" onclick="updateScannedQty(${it.variant_id}, -1)">-</button>
                    <input type="number" class="form-control text-center px-1 font-monospace fw-bold" value="${it.qty}" min="1" max="${it.stock}" onchange="setScannedQtyManual(${it.variant_id}, this)">
                    <button class="btn btn-outline-secondary px-2" type="button" onclick="updateScannedQty(${it.variant_id}, 1)" ${it.stock <= 0 || it.qty >= it.stock ? 'disabled' : ''}>+</button>
                </div>`;
        const removeAction = isPosInvoiceTransfer
            ? '<span class="text-muted">-</span>'
            : `<button type="button" class="btn btn-sm btn-outline-danger p-1" onclick="removeScannedItem(${it.variant_id})" title="Remove"><i class="bi bi-trash"></i></button>`;
        html += `
            <tr>
                <td class="ps-3 py-2">
                    <div class="fw-semibold text-dark">${it.name}</div>
                </td>
                <td><span class="font-monospace fw-semibold text-primary">${it.sku}</span></td>
                <td><span class="badge bg-light text-dark border">${it.size}</span></td>
                <td>${stockLabel}</td>
                <td>${quantityControl}</td>
                <td class="text-end pe-3">${removeAction}</td>
            </tr>
        `;
    });
    tbody.innerHTML = html;
}

document.addEventListener('DOMContentLoaded', function() {
    const scanInput = document.getElementById('outwardScanInput');
    const scanButton = document.getElementById('outwardScanButton');
    if (scanButton) scanButton.addEventListener('click', function() { processOutwardScan(); });
    if (scanInput) {
        scanInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                processOutwardScan();
            }
        });
    }

    const sourceConcernSelect = document.getElementById('sourceConcernSelect');
    if (sourceConcernSelect) {
        sourceConcernSelect.addEventListener('change', function() {
            filterOutwardItemsByConcern(sourceConcernSelect.value);
        });
        filterOutwardItemsByConcern(sourceConcernSelect.value);
    }

    const form = document.getElementById('formAddOutward');
    if (form) {
        renderScannedTable();
        form.addEventListener('submit', function(e) {
            const driverContactInput = document.getElementById('add_driver_contact');
            if (driverContactInput && !validateOutwardDriverContact(driverContactInput)) {
                e.preventDefault();
                driverContactInput.focus();
                return false;
            }
            const batch = getSelectedBatchOption();
            const items = Object.values(scannedFgMap);
            if (!batch && items.length === 0) {
                e.preventDefault();
                alert('Scan a production batch or add at least one finished-good product before dispatching.');
                return false;
            }
            if (isPosInvoiceTransfer && batch) {
                e.preventDefault();
                alert('POS invoice handoff cannot include a production batch.');
                return false;
            }
            if (!isPosInvoiceTransfer && items.some(item =>
                item.concern_id !== getSelectedFgConcernId() ||
                item.stock <= 0 ||
                item.qty > item.stock
            )) {
                e.preventDefault();
                alert('One or more finished-good quantities exceed the available good stock.');
                return false;
            }
        });
    }

    if (isPosInvoiceTransfer) {
        openNewDispatchModal();
    }
});

function validateOutwardDriverContact(input) {
    if (!input) return true;
    const digits = String(input.value || '').replace(/\D+/g, '').slice(0, 10);
    if (input.value !== digits) {
        input.value = digits;
    }
    if (digits === '') {
        input.classList.remove('is-invalid', 'is-valid');
        input.setCustomValidity('');
        return true;
    }
    const isValid = /^[6-9]\d{9}$/.test(digits);
    input.classList.toggle('is-invalid', !isValid);
    input.classList.toggle('is-valid', isValid);
    input.setCustomValidity(isValid ? '' : 'Enter a valid 10-digit mobile number (starting with 6–9).');
    return isValid;
}

function openEditOutwardModal(o) {
    if (!o) return;
    document.getElementById('edit_outward_id').value = o.id || '';
    document.getElementById('edit_outward_no').value = o.outward_no || '';
    document.getElementById('edit_vehicle_number').value = o.display_vehicle || o.vehicle_number || '';
    document.getElementById('edit_total_boxes').value = o.cartons_count || o.total_boxes || 1;
    document.getElementById('edit_driver_name').value = o.driver_name || '';
    document.getElementById('edit_driver_contact').value = o.driver_contact || '';
    document.getElementById('edit_warehouse_name').value = o.display_warehouse_name || o.warehouse_name || '';
    if (document.getElementById('edit_transporter_name')) {
        document.getElementById('edit_transporter_name').value = o.transporter_name || '';
    }
    if (document.getElementById('edit_notes')) {
        document.getElementById('edit_notes').value = o.notes || '';
    }
    const editCon = document.getElementById('edit_destination_concern_id');
    if (editCon) {
        excludeSourceConcernFromDestination('edit_destination_concern_id', o.concern_id);
        const destinationId = Number(o.destination_concern_id || 0);
        editCon.value = destinationId === Number(o.concern_id) ? '' : String(destinationId || '');
    }
    const statusSelect = document.getElementById('edit_status');
    const rawStatus = (o.status || 'DISPATCHED').trim().toUpperCase();
    if (statusSelect) {
        let matched = false;
        Array.from(statusSelect.options).forEach(function(opt) {
            if (opt.value.toUpperCase() === rawStatus) {
                statusSelect.value = opt.value;
                matched = true;
            }
        });
        if (!matched) {
            const newOpt = document.createElement('option');
            newOpt.value = rawStatus;
            newOpt.textContent = '✔ ' + rawStatus;
            statusSelect.appendChild(newOpt);
            statusSelect.value = rawStatus;
        }
    }

    new bootstrap.Modal(document.getElementById('modalEditOutward')).show();
}

function printOutwardA4(id, concernId) {
    const concernScope = concernId ? '?concern_id=' + encodeURIComponent(concernId) : '';
    fetch('<?= \App\Core\Controller::url('/m/outward/traceability/') ?>' + id + concernScope)
        .then(res => res.json())
        .then(data => {
            if (!data.success) {
                alert(data.error || 'Failed to load outward details for printing.');
                return;
            }
            const isAssetTransfer = data.is_asset_transfer === true || data.is_asset_transfer === 1;
            const assetItems = Array.isArray(data.asset_items) ? data.asset_items : [];
            const items = isAssetTransfer
                ? assetItems
                : (Array.isArray(data.items) ? data.items : []);
            let totalQty = 0;
            let totalAmt = 0;
            let rowsHtml = '';
            let tableHeadersHtml = '';
            let tableFooterHtml = '';
            if (isAssetTransfer) {
                const escapePrintHtml = function(value) {
                    return String(value == null ? '' : value).replace(/[&<>"']/g, function(char) {
                        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char];
                    });
                };
                rowsHtml = assetItems.map((item, index) => {
                    const qty = Math.max(1, parseInt(item.qty || 1, 10));
                    totalQty += qty;
                    return `<tr>
                        <td style="text-align:center;">${index + 1}</td>
                        <td style="font-family:monospace;">${escapePrintHtml(item.unit_code || item.asset_code || '-')}</td>
                        <td style="font-family:monospace;">${escapePrintHtml(item.asset_code || '-')}</td>
                        <td><strong>${escapePrintHtml(item.asset_name || '-')}</strong></td>
                        <td>${escapePrintHtml(item.category || 'General')}</td>
                        <td>${escapePrintHtml(item.location || '-')}</td>
                        <td style="text-align:right;font-weight:700;">${qty}</td>
                    </tr>`;
                }).join('');
                tableHeadersHtml = '<tr><th>#</th><th>Unit Label Code</th><th>Asset Code</th><th>Asset Name</th><th>Category</th><th>Location</th><th style="text-align:right;">Qty</th></tr>';
                tableFooterHtml = `<tr><th colspan="6" style="text-align:right;">TOTAL ASSETS</th><th style="text-align:right;">${totalQty}</th></tr>`;
            } else {
                rowsHtml = items.map((it, idx) => {
                    const qty = parseInt(it.qty || 0, 10);
                    const price = parseFloat(it.price || it.unit_price || 0);
                    const lineTotal = qty * price;
                    totalQty += qty;
                    totalAmt += lineTotal;
                    const rawCode = String(it.product_code || '').trim();
                    const variantCode = /^\d+$/.test(rawCode)
                        ? 'GRMV' + rawCode.padStart(3, '0')
                        : (rawCode || (it.variant_id ? 'GRMV' + String(it.variant_id).padStart(3, '0') : '-'));
                    const hierarchy = it.hierarchy_path || [it.category_name, it.subcategory_name].filter(Boolean).join(' › ');
                    const weightText = parseFloat(it.weight || 0) > 0 ? `<div style="font-size:10px;color:#666;">Wt: ${parseFloat(it.weight)} ${it.weight_unit || 'kg'}</div>` : '';
                    return `<tr>
                        <td style="text-align:center;">${idx + 1}</td>
                        <td><strong>${it.variant_name || '-'}</strong>${hierarchy ? `<div style="font-size:11px;color:#555;">${hierarchy}</div>` : ''}${it.style_code ? `<div style="font-size:10px;color:#666;">Style: ${it.style_code}</div>` : ''}</td>
                        <td style="font-family:monospace;">${variantCode}</td>
                        <td>${it.size || '-'}${it.color ? ' / ' + it.color : ''}${weightText}</td>
                        <td>${it.hsn_code || '-'}${it.gst_rate ? ` (${parseFloat(it.gst_rate)}%)` : ''}</td>
                        <td style="text-align:right;">₹${price.toFixed(2)}</td>
                        <td style="text-align:right;font-weight:700;">${qty} pcs</td>
                        <td style="text-align:right;font-weight:700;">₹${lineTotal.toFixed(2)}</td>
                    </tr>`;
                }).join('');
                tableHeadersHtml = '<tr><th>#</th><th>Product &amp; Catalog</th><th>Variant ID</th><th>Size / Color</th><th>HSN / GST</th><th style="text-align:right;">Price</th><th style="text-align:right;">Qty</th><th style="text-align:right;">Amount</th></tr>';
                tableFooterHtml = `<tr><th colspan="6" style="text-align:right;">TOTAL</th><th style="text-align:right;">${totalQty} pcs</th><th style="text-align:right;">₹${totalAmt.toFixed(2)}</th></tr>`;
            }

            const w = window.open('', '_blank', 'width=900,height=700');
            if (!w) { alert('Please allow pop-ups to print A4 outward sheet.'); return; }
            w.document.write(`<!DOCTYPE html><html><head><title>Outward Dispatch ${data.outward_no || ''}</title>
                <style>
                    @page { size: A4; margin: 12mm; }
                    body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 0; }
                    .hdr { display: flex; justify-content: space-between; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 12px; }
                    .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px; font-size: 12px; }
                    .box { border: 1px solid #ccc; padding: 8px 10px; border-radius: 4px; line-height: 1.5; }
                    table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
                    th, td { border: 1px solid #ccc; padding: 6px 8px; vertical-align: top; }
                    th { background: #f3f4f6; text-align: left; font-size: 11px; text-transform: uppercase; }
                    .signs { display: flex; justify-content: space-between; margin-top: 40px; font-size: 11px; }
                    .sign-line { border-top: 1px solid #333; width: 180px; text-align: center; padding-top: 4px; }
                </style></head><body>
                <div class="hdr">
                    <div>
                        <h2 style="margin:0;">OUTWARD DISPATCH CHALLAN</h2>
                        <div style="font-weight:600;">${data.source_concern || '-'}</div>
                        <div style="font-size:11px;color:#555;">Unit: ${data.production_unit || '-'} &bull; Batch: ${data.batch_no || '-'}</div>
                    </div>
                    <div style="text-align:right;line-height:1.5;">
                        <strong>Outward No:</strong> ${data.outward_no || '-'}<br>
                        <strong>Date:</strong> ${data.dispatched_at || '-'}<br>
                        <strong>Status:</strong> ${(data.status || 'DISPATCHED').toUpperCase()}
                    </div>
                </div>
                <div class="meta">
                    <div class="box">
                        <strong>Dispatched From:</strong><br>
                        ${data.source_concern || '-'}<br>
                        <span style="color:#555;">Dispatched By: ${data.dispatched_by || '-'}</span>
                    </div>
                    <div class="box">
                        <strong>Destination &amp; Transport:</strong><br>
                        <strong>${data.destination || '-'}</strong><br>
                        Vehicle: ${data.vehicle_number || '-'} &bull; Driver: ${data.driver_name || '-'} (${data.driver_contact || '-'})
                    </div>
                </div>
                <table>
                    <thead>${tableHeadersHtml}</thead>
                    <tbody>${rowsHtml || `<tr><td colspan="${isAssetTransfer ? 7 : 8}" style="text-align:center;">${isAssetTransfer ? 'No assets' : 'No items'}</td></tr>`}</tbody>
                    <tfoot>${tableFooterHtml}</tfoot>
                </table>
                <div class="signs">
                    <div class="sign-line">Prepared By</div>
                    <div class="sign-line">Dispatched / Driver</div>
                    <div class="sign-line">Received By</div>
                </div>
                <script>window.onload = function() { window.print(); };<\/script>
            </body></html>`);
            w.document.close();
        })
        .catch(() => alert('Failed to load outward details for printing.'));
}

function openTraceabilityModal(outwardNo, id, concernId) {
    document.getElementById('traceBody').innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-primary" role="status"></div>
            <div class="small text-muted mt-2">Loading traceability timeline for ${outwardNo}...</div>
        </div>
    `;
    new bootstrap.Modal(document.getElementById('modalTraceability')).show();

    const concernScope = concernId ? '?concern_id=' + encodeURIComponent(concernId) : '';
    fetch('<?= \App\Core\Controller::url('/m/outward/traceability/') ?>' + id + concernScope)
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (!data.success) {
                document.getElementById('traceBody').innerHTML = '<div class="alert alert-danger">' + (data.error || 'Failed to load') + '</div>';
                return;
            }

            let itemsHtml = '';
            if (data.items && data.items.length > 0) {
                itemsHtml = `
                    <div class="mt-2">
                        <div class="fw-bold text-dark text-uppercase small mb-1" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                            <i class="bi bi-box-seam text-primary me-1"></i>Itemized Product Details (${data.items.length})
                        </div>
                        <div class="table-responsive border rounded-3 bg-white">
                            <table class="table table-sm table-bordered table-hover align-middle mb-0 trace-compact-table trace-items-table">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width: 32px;">#</th>
                                        <th>Product Details</th>
                                        <th>Variant ID</th>
                                        <th class="text-center">Size</th>
                                        <th class="text-center">Color</th>
                                        <th>Specs / Weight</th>
                                        <th class="text-center">HSN</th>
                                        <th class="text-center">GST</th>
                                        <th class="text-end">Price</th>
                                        <th class="text-end">MRP</th>
                                        <th class="text-end">Cost</th>
                                        <th class="text-end">Dispatched Qty</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${data.items.map((it, idx) => {
                                        const hierarchy = it.hierarchy_path || [it.category_name, it.subcategory_name].filter(Boolean).join(' › ');
                                        const extraAttrs = Object.entries(it.custom_attributes || {}).map(([k, v]) => `<span class="badge bg-light text-dark border me-1">${k}: ${v}</span>`).join('');
                                        const weightInfo = parseFloat(it.weight || 0) > 0 ? `${parseFloat(it.weight)} ${it.weight_unit || 'kg'}` : '';
                                        const specsText = [extraAttrs, weightInfo ? `<span class="text-muted">Wt: ${weightInfo}</span>` : ''].filter(Boolean).join(' ');
                                        const hsnInfo = it.hsn_code ? `<span class="font-monospace fw-semibold">${it.hsn_code}</span>` : '<span class="text-muted">—</span>';
                                        const gstInfo = (it.gst_rate !== null && it.gst_rate !== undefined && it.gst_rate !== '') ? `${parseFloat(it.gst_rate)}%` : '—';
                                        const priceVal = parseFloat(it.price || it.unit_price || 0);
                                        const mrpVal = parseFloat(it.mrp || 0);
                                        const costVal = parseFloat(it.cost_price || 0);
                                        const rawCode = String(it.product_code || '').trim();
                                        const variantCode = /^\d+$/.test(rawCode)
                                            ? 'GRMV' + rawCode.padStart(3, '0')
                                            : (rawCode || (it.variant_id ? 'GRMV' + String(it.variant_id).padStart(3, '0') : '-'));
                                        return `
                                        <tr>
                                            <td class="text-center text-muted font-monospace">${idx + 1}</td>
                                            <td>
                                                <span class="fw-bold text-dark">${it.variant_name || '-'}</span>
                                                ${hierarchy ? `<span class="text-muted ms-1" style="font-size:0.71rem;">(${hierarchy})</span>` : ''}
                                                ${it.style_code ? `<span class="font-monospace text-secondary ms-1" style="font-size:0.70rem;">[${it.style_code}]</span>` : ''}
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border font-monospace">${variantCode}</span>
                                            </td>
                                            <td class="text-center">
                                                ${it.size ? `<span class="badge bg-primary-subtle text-primary border border-primary-subtle">${it.size}</span>` : '<span class="text-muted">—</span>'}
                                            </td>
                                            <td class="text-center">
                                                ${it.color ? `<span class="badge bg-secondary-subtle text-dark border">${it.color}</span>` : '<span class="text-muted">—</span>'}
                                            </td>
                                            <td>${specsText || '<span class="text-muted">—</span>'}</td>
                                            <td class="text-center">${hsnInfo}</td>
                                            <td class="text-center text-muted">${gstInfo}</td>
                                            <td class="text-end fw-semibold text-dark">₹${priceVal.toFixed(2)}</td>
                                            <td class="text-end text-muted">${mrpVal > 0 ? '₹' + mrpVal.toFixed(2) : '—'}</td>
                                            <td class="text-end text-muted">${costVal > 0 ? '₹' + costVal.toFixed(2) : '—'}</td>
                                            <td class="text-end fw-bold text-success">${parseInt(it.qty)} pcs</td>
                                        </tr>`;
                                    }).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>
                `;
            } else if (data.is_asset_transfer && Array.isArray(data.asset_items) && data.asset_items.length > 0) {
                itemsHtml = `
                    <div class="mt-2">
                        <div class="fw-bold text-dark text-uppercase small mb-1" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                            <i class="bi bi-qr-code me-1 text-primary"></i>Dispatched Asset Units (${data.asset_items.length})
                        </div>
                        <div class="table-responsive border rounded-3 bg-white">
                            <table class="table table-sm table-bordered table-hover align-middle mb-0 trace-compact-table trace-items-table">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width: 32px;">#</th>
                                        <th>Unit Label Code</th>
                                        <th>Asset Name</th>
                                        <th>Category</th>
                                        <th>Location</th>
                                        <th class="text-end">Qty</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${data.asset_items.map(function(ai, idx) {
                                        return `
                                        <tr>
                                            <td class="text-center text-muted font-monospace">${idx + 1}</td>
                                            <td><span class="badge bg-dark font-monospace">${ai.unit_code || ai.asset_code || '-'}</span></td>
                                            <td class="fw-bold text-dark">${ai.asset_name || '-'}</td>
                                            <td>${ai.category || 'General'}</td>
                                            <td>${ai.location || '-'}</td>
                                            <td class="text-end fw-bold text-success">1</td>
                                        </tr>`;
                                    }).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>
                `;
            }

            var qtySummaryCellHtml = data.is_asset_transfer
                ? `<span class="trace-meta-label">Asset &amp; Total Quantity</span>
                   <span class="fw-bold text-dark">${data.product_name || '-'}</span>
                   <span class="fw-bold text-success ms-1">(${data.pieces_count || 0} asset(s))</span>`
                : `<span class="trace-meta-label">Product &amp; Total Quantity</span>
                   <span class="fw-bold text-dark">${data.product_name} (${data.size})</span>
                   <span class="fw-bold text-success ms-1">${data.pieces_count} pcs</span> <span class="text-muted">(${data.cartons_count} box)</span>`;

            var html = `
                <style>
                    .trace-compact-table {
                        font-size: 0.78rem;
                        font-variant-numeric: tabular-nums;
                    }
                    .trace-compact-table > :not(caption) > * > * {
                        padding: 0.24rem 0.45rem;
                        vertical-align: middle;
                        line-height: 1.25;
                    }
                    .trace-compact-table thead th {
                        font-size: 0.67rem;
                        letter-spacing: 0.03em;
                        text-transform: uppercase;
                        color: #64748b;
                        white-space: nowrap;
                        padding-top: 0.34rem;
                        padding-bottom: 0.34rem;
                    }
                    .trace-compact-table .badge {
                        font-size: 0.67rem;
                        padding: 0.22em 0.45em;
                    }
                    .trace-meta-label {
                        font-size: 0.65rem;
                        text-transform: uppercase;
                        letter-spacing: 0.03em;
                        color: #64748b;
                        font-weight: 600;
                        display: block;
                        margin-bottom: 1px;
                    }
                    .trace-items-table th,
                    .trace-items-table td:not([colspan]) {
                        white-space: nowrap;
                    }
                </style>
                <div class="table-responsive border rounded-3 mb-2 bg-white">
                    <table class="table table-sm table-bordered mb-0 trace-compact-table">
                        <tbody>
                            <tr>
                                <td>
                                    <span class="trace-meta-label">Outward Gate Pass</span>
                                    <span class="fw-bold font-monospace text-primary">${data.outward_no}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Dispatch Type / Batch</span>
                                    <span class="fw-semibold text-dark font-monospace">${data.batch_no}</span>
                                </td>
                                <td>
                                    ${qtySummaryCellHtml}
                                </td>
                                <td rowspan="3" class="text-center align-middle bg-light" style="width: 120px;">
                                    <div id="outwardMasterQrBox" class="bg-white p-1 rounded border d-inline-block mb-1"></div>
                                    <div class="font-monospace fw-bold text-dark" style="font-size: 0.68rem;">${data.outward_no}</div>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 mt-1" style="font-size: 0.68rem;" onclick="printOutwardMasterQr('${String(data.outward_no).replace(/'/g, "\\'")}', '${String(data.destination || '').replace(/'/g, "\\'")}', '${data.pieces_count || 0}')">
                                        <i class="bi bi-printer me-1"></i>Print QR
                                    </button>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <span class="trace-meta-label">Origin Facility / Unit</span>
                                    <span class="fw-semibold text-dark">${data.source_concern || '-'}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Destination Target</span>
                                    <span class="fw-semibold text-dark">${data.destination}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Carrier / Vehicle</span>
                                    <span class="badge bg-dark font-monospace">${data.vehicle_number}</span>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <span class="trace-meta-label">Driver Details</span>
                                    <span class="fw-semibold text-dark">${data.driver_name} (${data.driver_contact})</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Dispatched At</span>
                                    <span class="fw-semibold text-dark">${data.dispatched_at}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Status</span>
                                    <span class="badge bg-success">${data.status}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                ${itemsHtml}
            `;
            document.getElementById('traceBody').innerHTML = html;
            const qrBox = document.getElementById('outwardMasterQrBox');
            if (qrBox && data.outward_no) {
                qrBox.innerHTML = '';
                if (window.GlobalQrPrinter) {
                    window.GlobalQrPrinter.generateQr(qrBox, String(data.outward_no), { display_px: 72 });
                } else if (typeof QRCode !== 'undefined') {
                    new QRCode(qrBox, {
                        text: String(data.outward_no),
                        width: 72,
                        height: 72,
                        correctLevel: QRCode.CorrectLevel ? QRCode.CorrectLevel.H : 2
                    });
                }
            }
        })
        .catch(function(err) {
            document.getElementById('traceBody').innerHTML = '<div class="alert alert-danger">Error: ' + err.message + '</div>';
        });
}

function printOutwardMasterQr(outwardNo, destination, piecesCount) {
    const qrSource = document.querySelector('#outwardMasterQrBox img, #outwardMasterQrBox canvas');
    const qrDataUrl = qrSource
        ? (qrSource.tagName === 'IMG' ? qrSource.src : qrSource.toDataURL('image/png'))
        : '';
    const win = window.open('', '_blank', 'width=420,height=480');
    if (!win) return;
    win.document.write(`<!doctype html><html><head><title>Outward QR - ${outwardNo}</title>
        <style>body{font-family:Arial,sans-serif;text-align:center;padding:24px;} .box{border:1px solid #cbd5e1;border-radius:10px;padding:18px;display:inline-block;} .code{font-family:monospace;font-size:18px;font-weight:bold;margin-top:10px;} .meta{font-size:12px;color:#475569;margin-top:6px;}</style>
        </head><body><div class="box">
        ${qrDataUrl ? `<img src="${qrDataUrl}" style="width:180px;height:180px;" alt="Outward QR">` : ''}
        <div class="code">${outwardNo}</div>
        <div class="meta">Destination: ${destination || '-'} &bull; ${piecesCount} pcs</div>
        </div><script>window.onload=function(){window.print();};<\/script></body></html>`);
    win.document.close();
}

</script>


<!-- Upload Outward Print with Authorized Sign Modal -->
<div class="modal fade" id="modalUploadSignedDoc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= \App\Core\Controller::url('/production/outward/upload-signed-doc') ?>" enctype="multipart/form-data" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="outward_id" id="uploadSignedOutwardId" value="">
            <div class="modal-header bg-dark text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-file-earmark-arrow-up me-1"></i> Upload Outward Print with Authorized Sign</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-2 small text-muted">Outward #: <strong id="uploadSignedOutwardNo" class="text-dark"></strong></div>
                <div id="uploadSignedExistingWrap" class="mb-3 d-none">
                    <img id="uploadSignedExistingPreview" src="" alt="Current Signed Print" class="img-thumbnail mb-2 d-none" style="max-height: 110px; object-fit: contain;">
                    <div>
                        <a id="uploadSignedExistingLink" href="#" target="_blank" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-eye me-1"></i> View Uploaded Signed Print
                        </a>
                    </div>
                </div>
                <label for="uploadSignedFileInput" class="form-label small fw-semibold">Select Image / PDF <span class="text-danger">*</span></label>
                <input type="file" id="uploadSignedFileInput" name="signed_doc" class="form-control" accept="image/*,.pdf" required onchange="previewSelectedDoc(this, 'uploadSignedNewPreview')">
                <img id="uploadSignedNewPreview" src="" alt="Selected Preview" class="img-thumbnail mt-2 d-none" style="max-height: 110px; object-fit: contain;">
                <div class="form-text mb-3">Accepted: JPG, PNG, WEBP, PDF (max 5 MB).</div>
                <div id="uploadSignedReasonWrap" class="mb-3 d-none">
                    <label for="uploadSignedReasonInput" class="form-label small fw-semibold">Reason for Changing Image <span class="text-danger">*</span></label>
                    <textarea id="uploadSignedReasonInput" name="change_reason" class="form-control form-control-sm" rows="2" placeholder="Enter reason for replacing the existing signed print..."></textarea>
                </div>
                <div id="uploadSignedHistoryWrap" class="mt-2">
                    <div class="small fw-bold text-secondary mb-1"><i class="bi bi-clock-history me-1"></i> Document Change Ledger</div>
                    <div class="table-responsive" style="max-height: 180px; overflow-y: auto;">
                        <table class="table table-sm table-bordered mb-0" style="font-size: 0.75rem;">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>By</th>
                                    <th>Reason</th>
                                    <th>Old</th>
                                    <th>New</th>
                                </tr>
                            </thead>
                            <tbody id="uploadSignedHistoryBody">
                                <tr><td colspan="5" class="text-center text-muted py-2">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-3">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold"><i class="bi bi-upload me-1"></i> Upload</button>
            </div>
        </form>
    </div>
</div>
<script>
function previewSelectedDoc(input, imgId) {
    const img = document.getElementById(imgId);
    if (!img) return;
    const file = input.files && input.files[0];
    if (file && file.type && file.type.startsWith('image/')) {
        img.src = URL.createObjectURL(file);
        img.classList.remove('d-none');
    } else {
        img.src = '';
        img.classList.add('d-none');
    }
}
function openUploadSignedDocModal(outwardId, outwardNo, existingPath) {
    document.getElementById('uploadSignedOutwardId').value = outwardId;
    document.getElementById('uploadSignedOutwardNo').textContent = outwardNo || ('#' + outwardId);
    const wrap = document.getElementById('uploadSignedExistingWrap');
    const link = document.getElementById('uploadSignedExistingLink');
    const reasonWrap = document.getElementById('uploadSignedReasonWrap');
    const reasonInput = document.getElementById('uploadSignedReasonInput');
    const prevImg = document.getElementById('uploadSignedExistingPreview');
    const newPrev = document.getElementById('uploadSignedNewPreview');
    if (newPrev) { newPrev.src = ''; newPrev.classList.add('d-none'); }
    if (existingPath) {
        const resolvedUrl = /^https?:\/\//i.test(existingPath) ? existingPath : (<?= json_encode(\App\Core\Controller::url('/')) ?> + existingPath.replace(/^\/+/, ''));
        link.href = resolvedUrl;
        if (prevImg) {
            if (!/\.pdf(\?|$)/i.test(resolvedUrl)) {
                prevImg.src = resolvedUrl;
                prevImg.classList.remove('d-none');
            } else {
                prevImg.src = '';
                prevImg.classList.add('d-none');
            }
        }
        wrap.classList.remove('d-none');
        reasonWrap.classList.remove('d-none');
        reasonInput.required = true;
        reasonInput.value = '';
    } else {
        wrap.classList.add('d-none');
        reasonWrap.classList.add('d-none');
        reasonInput.required = false;
        reasonInput.value = '';
    }
    const histBody = document.getElementById('uploadSignedHistoryBody');
    const histMap = <?= json_encode($docHistoryMap ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const rows = histMap[String(outwardId)] || [];
    if (rows.length > 0) {
        const renderDocThumb = (url, label) => {
            if (!url) return '-';
            if (/\.pdf(\?|$)/i.test(url)) return `<a href="${url}" target="_blank" class="badge bg-light text-dark border">${label} PDF</a>`;
            return `<a href="${url}" target="_blank" title="Open ${label}"><img src="${url}" alt="${label}" class="img-thumbnail" style="width: 44px; height: 44px; object-fit: cover;"></a>`;
        };
        histBody.innerHTML = rows.map(h => `<tr>
            <td class="text-nowrap">${(h.created_at || '').substring(0, 16)}</td>
            <td>${h.changed_by_name || 'System'}</td>
            <td>${(h.reason || '-').replace(/</g, '&lt;')}</td>
            <td class="text-center">${renderDocThumb(h.old_url, 'Old')}</td>
            <td class="text-center">${renderDocThumb(h.new_url, 'New')}</td>
        </tr>`).join('');
    } else {
        histBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-2">No change history recorded yet.</td></tr>';
    }
    const modalEl = document.getElementById('modalUploadSignedDoc');
    if (modalEl && modalEl.parentElement !== document.body) document.body.appendChild(modalEl);
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
</script>
