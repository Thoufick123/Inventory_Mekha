<?php
// app/views/concern/outward.php
// Production Outward & Dispatch View (Unified Batch and Finished-Good Scanner)
?>
<div class="container-fluid px-3 py-1">
    <link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/outward.css') ?>">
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
window.OUTWARD_CONFIG = <?= json_encode([
    'availableVariants' => $stockVariants,
    'isPosInvoiceTransfer' => !empty($posInvoiceTransfer),
    'initialPosInvoiceItems' => $posInvoiceItems ?? [],
    'traceabilityUrl' => \App\Core\Controller::url('/m/outward/traceability/'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Core\Controller::assetUrl('/assets/js/outward.js') ?>"></script>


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
