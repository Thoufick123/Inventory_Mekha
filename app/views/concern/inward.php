<?php
// app/views/concern/inward.php - Production Inward (GRN) Management
?>
<style>
.inward-table-format {
    border-collapse: collapse;
    font-size: 0.84rem;
}
.inward-table-format thead th {
    background-color: #f1f5f9 !important;
    color: #475569 !important;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 0.65rem 0.75rem;
    border-bottom: 2px solid #cbd5e1 !important;
    white-space: nowrap;
}
.inward-table-format tbody td {
    padding: 0.55rem 0.75rem;
    border-color: #e2e8f0 !important;
    vertical-align: middle;
    white-space: nowrap;
}
.inward-table-format tbody tr:hover {
    background-color: #f8fafc;
}
</style>
<div class="container-fluid px-0">
    <!-- 1. Top 3 KPI Summary Cards -->
    <div class="row g-3 mb-3">
        <!-- Awaiting GRN -->
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3" style="border-left: 4px solid #ef4444 !important; background: #fff;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small fw-semibold text-uppercase text-muted" style="letter-spacing: 0.05em; font-size: 0.72rem;">AWAITING GRN (MISSING STOCK)</div>
                        <div class="fs-3 fw-bold text-dark mt-1"><?= (int)$awaitingBatchesCount ?> Dispatches</div>
                        <div class="small text-danger mt-1 fw-medium">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= number_format($pendingPcsSum) ?> pcs pending verification
                        </div>
                    </div>
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: #fee2e2; color: #ef4444;">
                        <i class="bi bi-hourglass-split fs-5"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Received & Stock Credited -->
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3" style="border-left: 4px solid #10b981 !important; background: #fff;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small fw-semibold text-uppercase text-muted" style="letter-spacing: 0.05em; font-size: 0.72rem;">RECEIVED & STOCK CREDITED</div>
                        <div class="fs-3 fw-bold text-dark mt-1"><?= (int)$receivedBatchesCount ?> Dispatches</div>
                        <div class="small text-success mt-1 fw-medium">
                            <i class="bi bi-shield-check me-1"></i> <?= number_format($warehouseStockPcsSum) ?> pcs in warehouse stock
                        </div>
                    </div>
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: #d1fae5; color: #10b981;">
                        <i class="bi bi-shield-check fs-5"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Inward Dispatches -->
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3" style="border-left: 4px solid var(--primary) !important; background: #fff;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small fw-semibold text-uppercase text-muted" style="letter-spacing: 0.05em; font-size: 0.72rem;">TOTAL INWARD DISPATCHES</div>
                        <div class="fs-3 fw-bold text-dark mt-1"><?= (int)$totalDispatchesCount ?> Dispatches</div>
                        <div class="small text-muted mt-1 fw-medium">
                            <i class="bi bi-box-seam me-1"></i> <?= number_format($totalDispatchedPcsSum) ?> total dispatched pcs
                        </div>
                    </div>
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: var(--primary-light); color: var(--primary);">
                        <i class="bi bi-box-seam fs-5"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Export Toolbar Card -->
    <?php
    $exportTitle = 'Export Production Inward Consignments (Excel, PDF, CSV)';
    $exportSubtitle = 'Download incoming outward shipments, warehouse stock credits & verified GRN pieces';
    $exportUrl = \App\Core\Controller::url('/m/inward/export');
    $currentModule = 'inward';
    $prefix = 'inw_exp';
    include dirname(__DIR__) . '/partials/export_card.php';
    ?>

    <!-- Search & Filter Bar -->
    <div class="card border-0 shadow-sm rounded-3 mb-4 p-3 bg-white">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1 fw-semibold">Search Filter</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" class="form-control form-control-sm border-start-0" id="filterSearch" placeholder="Search outward, product, source, vehicle..." oninput="filterBatches()" onkeyup="filterBatches()">
                </div>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1 fw-semibold">Inward Type</label>
                <select class="form-select form-select-sm" id="filterType" onchange="filterBatches()" onkeyup="filterBatches()">
                    <option value="">All Types</option>
                    <option value="stock">Stock Inward</option>
                    <option value="damage">Damage Inward</option>
                    <option value="cutting">Cutting Inward</option>
                    <option value="asset">Asset</option>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1 fw-semibold">Source</label>
                <select class="form-select form-select-sm" id="filterSource" onchange="filterBatches()" onkeyup="filterBatches()">
                    <option value="">All Sources</option>
                    <?php foreach ($allConcerns as $c): ?>
                        <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-2">
                <label class="form-label small text-muted mb-1 fw-semibold">Inward Status</label>
                <select class="form-select form-select-sm" id="filterStatus" onchange="filterBatches()" onkeyup="filterBatches()">
                    <option value="">All Statuses</option>
                    <option value="partial">Partial Short</option>
                    <option value="awaiting">Awaiting Scan</option>
                    <option value="completed">Completed / Credited</option>
                </select>
            </div>
            <div class="col-12 col-md-1 d-flex gap-1">
                <button type="button" class="btn btn-sm btn-primary w-100" onclick="filterBatches()" title="Filter"><i class="bi bi-funnel-fill"></i></button>
                <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="resetFilters()" title="Reset Filters"><i class="bi bi-arrow-clockwise"></i></button>
            </div>
        </div>
    </div>

    <!-- 4. VIEW A: Detailed Ledger Table -->
    <div class="card border-0 shadow-sm rounded-3 overflow-hidden bg-white mb-4" id="viewLedgerContainer">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                <i class="bi bi-table text-primary"></i> All Inward Dispatches Detailed Ledger
            </h6>
            <span class="badge bg-light text-dark border font-monospace" id="dispatchesCounter">Showing <?= count($inwardBatches) ?> Dispatches</span>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover align-middle mb-0 inward-table-format" id="inwardLedgerTable">
                <thead>
                    <tr>
                        <th>Batch / Outward</th>
                        <th>Program &amp; Product</th>
                        <th>Source &rarr; Destination</th>
                        <th class="text-end">Qty (Boxes)</th>
                        <th>Stocks</th>
                        <th>Dispatch Date &amp; Vehicle</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($inwardBatches)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                <div class="fw-bold fs-6 text-dark mb-1">No Incoming Outward Dispatches For This Concern</div>
                                <div class="small">Only outward consignments specifically dispatched to this destination concern appear here. Use <strong>Receive Inward Consignment</strong> below to record direct vendor receipts.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($inwardBatches as $ib): 
                            $scanQty = $ib['short_qty'] > 0 ? (int)$ib['short_qty'] : (int)$ib['total_qty'];
                            $scanUrl = \App\Core\Controller::url('/m/inward/scan/' . $ib['outward_id']);
                            $productTitle = $ib['product_name'] ?: ($ib['cutting_name'] ?: 'Garments');
                            $sourceConcernName = $ib['source_concern_name'] ?: '—';
                            $inwardTypeKey = !empty($ib['asset_transfer'])
                                ? 'asset'
                                : (!empty($ib['cutting_id'])
                                    ? 'cutting'
                                    : (!empty($ib['damage_transfer']) ? 'damage' : 'stock'));
                            $inwardTypeLabel = match ($inwardTypeKey) {
                                'asset' => 'fixed asset outward asset inward',
                                'cutting' => 'cutting outward cutting inward',
                                'damage' => 'damaged stock damage inward',
                                default => 'stock inward',
                            };
                        ?>
                        <tr class="inward-batch-row" 
                            data-search="<?= htmlspecialchars(strtolower($ib['outward_no'] . ' ' . $productTitle . ' ' . ($ib['asset_codes'] ?? '') . ' ' . $sourceConcernName . ' ' . ($ib['vehicle_number'] ?? '') . ' ' . $inwardTypeLabel)) ?>"
                            data-type="<?= htmlspecialchars($inwardTypeKey) ?>"
                            data-source="<?= htmlspecialchars($sourceConcernName) ?>"
                            data-status="<?= htmlspecialchars($ib['status_badge']) ?>">
                            <td class="ps-3">
                                <div>
                                    <?php if (!empty($ib['asset_transfer'])): ?>
                                        <span class="fw-bold text-primary font-monospace"><?= htmlspecialchars($ib['outward_no']) ?></span>
                                    <?php else: ?>
                                        <a href="<?= $scanUrl ?>" class="fw-bold text-decoration-none text-primary font-monospace"><?= htmlspecialchars($ib['outward_no']) ?></a>
                                    <?php endif; ?>
                                    <div>
                                        <?php if (!empty($ib['asset_transfer'])): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">ASSET</span>
                                        <?php elseif (!empty($ib['cutting_id'])): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.68rem;">CUTTING OUTWARD</span>
                                        <?php elseif (!empty($ib['damage_transfer'])): ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.68rem;">DAMAGED STOCK</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($productTitle) ?></div>
                                <?php if (!empty($ib['damage_transfer'])): ?>
                                    <?php
                                        $damagePhotoUrls = array_filter(array_unique(explode('||', (string)($ib['damage_item_photo_urls'] ?? ''))));
                                        if (!$damagePhotoUrls && !empty($ib['damage_photo_url'])) {
                                            $damagePhotoUrls = [$ib['damage_photo_url']];
                                        }
                                    ?>
                                    <?php foreach ($damagePhotoUrls as $damagePhoto): ?>
                                        <?php $damagePhotoUrl = \App\Services\CloudinaryService::url($damagePhoto); ?>
                                        <a href="<?= htmlspecialchars($damagePhotoUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="d-inline-block mt-1 me-1" title="View damage item image">
                                            <img src="<?= htmlspecialchars($damagePhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Damage item" class="rounded border" style="width: 40px; height: 40px; object-fit: cover;">
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($sourceConcernName) ?></span>
                            </td>
                            <td class="text-end">
                                <span class="fw-bold text-success">+<?= number_format($ib['total_qty']) ?> <?= !empty($ib['asset_transfer']) ? 'asset(s)' : 'pcs' ?></span>
                                <?php if (empty($ib['asset_transfer'])): ?>
                                    <span class="text-muted small ms-1">(<?= (int)$ib['total_boxes'] ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                    $isAssetInw = !empty($ib['asset_transfer']);
                                    $inwUnitLabel = $isAssetInw ? 'asset(s)' : 'pcs';
                                    $inwTotal = (int)round((float)($ib['total_qty'] ?? 0));
                                    $inwStockQty = (int)round((float)($ib['credited_qty'] ?? 0));
                                    $inwDamagedQty = $isAssetInw ? 0 : (int)round((float)($ib['damaged_qty'] ?? 0));
                                    $inwPendingQty = max(0, $inwTotal - $inwStockQty - $inwDamagedQty);
                                ?>
                                <div class="d-flex flex-column gap-1">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle text-start">
                                        In Stock: <?= $inwStockQty ?> <?= $inwUnitLabel ?>
                                    </span>
                                    <?php if ($inwPendingQty > 0): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle text-start">
                                            Pending: <?= $inwPendingQty ?> <?= $inwUnitLabel ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border text-start">
                                            Pending: 0 <?= $inwUnitLabel ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($inwDamagedQty > 0): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle text-start">
                                            Damaged: <?= $inwDamagedQty ?> <?= $inwUnitLabel ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="small text-dark"><?= date('d M Y', strtotime($ib['created_at'] ?: $ib['outward_date'])) ?></span>
                                <span class="text-muted small ms-1"><i class="bi bi-truck"></i> <?= htmlspecialchars($ib['vehicle_number'] ?: '-') ?></span>
                            </td>
                            <td class="text-center">
                                <?php if (!empty($ib['asset_transfer']) && $ib['status_badge'] === 'completed'): ?>
                                    <span class="badge bg-success text-white border border-success fw-semibold" style="font-size: 0.72rem;">Assets Restocked</span>
                                <?php elseif ($ib['status_badge'] === 'partial'): ?>
                                    <span class="badge bg-warning text-dark border border-warning fw-semibold" style="font-size: 0.72rem;">
                                        Partial (<?= (int)$ib['short_qty'] ?> Short)
                                    </span>
                                <?php elseif ($ib['status_badge'] === 'awaiting'): ?>
                                    <span class="badge bg-info text-dark border border-info fw-semibold" style="font-size: 0.72rem;">
                                        Awaiting (<?= (int)$ib['short_qty'] ?>)
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success text-white border border-success fw-semibold" style="font-size: 0.72rem;">
                                        Credited
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-3">
                                <div class="d-flex align-items-center justify-content-end gap-1">
                                    <button type="button" class="btn btn-sm <?= !empty($ib['inward_authorized_path']) ? 'btn-success' : 'btn-outline-dark' ?>" title="<?= !empty($ib['inward_authorized_path']) ? 'View / Replace Inward Authorized Content' : 'Upload Inward Authorized Content' ?>" onclick="openUploadInwardAuthModal(<?= (int)($ib['outward_id'] ?? $ib['id'] ?? 0) ?>, <?= htmlspecialchars(json_encode($ib['outward_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($ib['inward_authorized_path'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-file-earmark-arrow-up"></i>
                                    </button>
                                    <?php if (empty($ib['asset_transfer'])): ?>
                                        <a href="<?= $scanUrl ?>" class="btn btn-sm btn-outline-primary" title="View Details"><i class="bi bi-eye"></i></a>
                                    <?php else: ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                title="View Asset Inward Details"
                                                aria-label="View asset inward details"
                                                data-outward-no="<?= htmlspecialchars((string)$ib['outward_no'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-source="<?= htmlspecialchars((string)$sourceConcernName, ENT_QUOTES, 'UTF-8') ?>"
                                                data-destination="<?= htmlspecialchars((string)($ib['dest_warehouse_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                data-asset-names="<?= htmlspecialchars((string)$productTitle, ENT_QUOTES, 'UTF-8') ?>"
                                                data-asset-codes="<?= htmlspecialchars((string)($ib['asset_codes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                data-assets="<?= htmlspecialchars(json_encode($ib['asset_items'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>"
                                                data-quantity="<?= (int)$ib['total_qty'] ?>"
                                                data-date="<?= htmlspecialchars((string)($ib['outward_date'] ?? $ib['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                data-vehicle="<?= htmlspecialchars((string)($ib['vehicle_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= htmlspecialchars((string)$ib['status_label'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-notes="<?= htmlspecialchars((string)($ib['notes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="openAssetInwardView(this)">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    <?php endif; ?>
                                    <?php if (\App\Core\Auth::can('inward', 'edit')): ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-warning"
                                            title="Edit Consignment"
                                            data-outward-id="<?= (int)$ib['outward_id'] ?>"
                                            data-outward-no="<?= htmlspecialchars((string)$ib['outward_no'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-vehicle="<?= htmlspecialchars((string)($ib['vehicle_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-date="<?= htmlspecialchars((string)($ib['outward_date'] ?? date('Y-m-d')), ENT_QUOTES, 'UTF-8') ?>"
                                            data-source-concern="<?= htmlspecialchars((string)$sourceConcernName, ENT_QUOTES, 'UTF-8') ?>"
                                            data-notes="<?= htmlspecialchars((string)($ib['notes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            onclick="openEditInwardModal(this)">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (\App\Core\Auth::can('inward', 'delete') && !empty($ib['received_inward_id'])): ?>
                                    <form action="<?= \App\Core\Controller::url('/m/inward/delete') ?>" method="POST" class="d-inline" onsubmit="return confirm('Delete this inward receipt? Any received stock or asset assignment will be reversed.');">
                                        <?= \App\Core\Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$ib['received_inward_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Inward Receipt" aria-label="Delete inward receipt">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <?php if (!empty($ib['asset_transfer'])): ?>
                                        <?php if ($ib['status_badge'] !== 'completed' && (\App\Core\Auth::can('inward', 'edit') || \App\Core\Auth::can('inward', 'add'))): ?>
                                            <form action="<?= \App\Core\Controller::url('/m/inward/receive-assets') ?>" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
                                                <input type="hidden" name="outward_id" value="<?= (int)$ib['outward_id'] ?>">
                                                <input type="hidden" name="destination_concern_id" value="<?= (int)$ib['destination_concern_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-success fw-bold px-3 shadow-sm">
                                                    <i class="bi bi-box-arrow-in-down me-1"></i> Receive <?= (int)$ib['short_qty'] ?> Asset(s)
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    <?php elseif (!empty($ib['cutting_id'])): ?>
                                        <?php if ($ib['status_badge'] === 'completed'): ?>
                                            <a href="<?= \App\Core\Controller::url('/production/cutting') ?>" class="btn btn-sm btn-success fw-bold px-3 shadow-sm d-flex align-items-center gap-1">
                                                <i class="bi bi-scissors"></i> View in Cutting
                                            </a>
                                        <?php elseif (\App\Core\Auth::can('inward', 'edit') || \App\Core\Auth::can('inward', 'add')): ?>
                                            <form action="<?= \App\Core\Controller::url('/m/inward/receive-cutting') ?>" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
                                                <input type="hidden" name="outward_id" value="<?= (int)$ib['outward_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-success fw-bold px-3 shadow-sm d-flex align-items-center gap-1">
                                                    <i class="bi bi-box-arrow-in-down"></i> Add to Cutting (<?= $scanQty ?>)
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    <?php elseif (\App\Core\Auth::can('inward', 'edit') || \App\Core\Auth::can('inward', 'add')): ?>
                                    <a href="<?= $scanUrl ?>" class="btn btn-sm btn-warning text-dark fw-bold px-3 shadow-sm d-flex align-items-center gap-1">
                                        <i class="bi bi-box-arrow-in-down"></i> <?= !empty($ib['damage_transfer']) ? 'Receive Damage' : 'Inward' ?> (<?= $scanQty ?>)
                                    </a>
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

<!-- Edit Inward Consignment Modal -->
<div class="modal fade" id="modalEditInward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= \App\Core\Controller::url('/m/inward/update') ?>" class="modal-content border-0 shadow">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="outward_id" id="editInwardOutwardId" value="">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-pencil-square text-warning me-1"></i> Edit Consignment <span id="editInwardOutwardNo" class="text-primary font-monospace"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Dispatch / Inward Date</label>
                    <input type="date" name="inward_date" id="editInwardDate" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Vehicle Number</label>
                    <input type="text" name="vehicle_number" id="editInwardVehicle" class="form-control" placeholder="e.g. TN-39-AB-1234">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Source</label>
                    <input type="text" id="editInwardSource" class="form-control" readonly>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold">Consignment Notes / Remarks</label>
                    <textarea name="remarks" id="editInwardNotes" class="form-control" rows="3" placeholder="Enter notes or remarks..."></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-warning fw-semibold px-3"><i class="bi bi-check2 me-1"></i>Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- View Fixed Asset Inward Details Modal -->
<div class="modal fade" id="modalViewAssetInward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-box-seam text-primary me-1"></i> Asset Inward <span id="viewAssetInwardOutwardNo" class="text-primary font-monospace"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Source</dt>
                    <dd class="col-sm-8" id="viewAssetInwardSource">—</dd>
                    <dt class="col-sm-4">Destination</dt>
                    <dd class="col-sm-8" id="viewAssetInwardDestination">—</dd>
                    <dt class="col-sm-4">Asset(s)</dt>
                    <dd class="col-sm-8" id="viewAssetInwardNames">—</dd>
                    <dt class="col-sm-4">Asset Code(s)</dt>
                    <dd class="col-sm-8 text-break" id="viewAssetInwardCodes">—</dd>
                    <dt class="col-sm-4">Quantity</dt>
                    <dd class="col-sm-8" id="viewAssetInwardQuantity">—</dd>
                    <dt class="col-sm-4">Dispatch Date</dt>
                    <dd class="col-sm-8" id="viewAssetInwardDate">—</dd>
                    <dt class="col-sm-4">Vehicle</dt>
                    <dd class="col-sm-8" id="viewAssetInwardVehicle">—</dd>
                    <dt class="col-sm-4">Status</dt>
                    <dd class="col-sm-8" id="viewAssetInwardStatus">—</dd>
                    <dt class="col-sm-4">Notes</dt>
                    <dd class="col-sm-8" id="viewAssetInwardNotes">—</dd>
                </dl>
                <div class="border-top mt-3 pt-3">
                    <div class="fw-semibold small mb-2">Asset Label(s)</div>
                    <div id="viewAssetInwardQrList" class="d-flex flex-wrap gap-2"></div>
                    <div id="viewAssetInwardQrError" class="small text-danger mt-2 d-none" role="status"></div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Dynamic Filter Scripts -->
<script>
function openAssetInwardView(btn) {
    const value = (name, fallback = '—') => btn.getAttribute(name) || fallback;
    document.getElementById('viewAssetInwardOutwardNo').textContent = '#' + value('data-outward-no', '');
    document.getElementById('viewAssetInwardSource').textContent = value('data-source');
    document.getElementById('viewAssetInwardDestination').textContent = value('data-destination');
    document.getElementById('viewAssetInwardNames').textContent = value('data-asset-names');
    document.getElementById('viewAssetInwardCodes').textContent = value('data-asset-codes');
    document.getElementById('viewAssetInwardQuantity').textContent = value('data-quantity');
    document.getElementById('viewAssetInwardDate').textContent = value('data-date');
    document.getElementById('viewAssetInwardVehicle').textContent = value('data-vehicle');
    document.getElementById('viewAssetInwardStatus').textContent = value('data-status');
    document.getElementById('viewAssetInwardNotes').textContent = value('data-notes');

    const qrList = document.getElementById('viewAssetInwardQrList');
    const qrError = document.getElementById('viewAssetInwardQrError');
    qrList.replaceChildren();
    qrError.classList.add('d-none');
    const assetItems = JSON.parse(btn.getAttribute('data-assets') || '[]');
    if (typeof QRCode !== 'function') {
        qrError.textContent = 'The QR code generator could not be loaded.';
        qrError.classList.remove('d-none');
    } else if (assetItems.length === 0) {
        qrError.textContent = 'No asset labels are available for this inward record.';
        qrError.classList.remove('d-none');
    } else {
        assetItems.forEach(asset => {
            const card = document.createElement('div');
            card.className = 'border rounded p-2 d-flex align-items-center gap-3';

            const qr = document.createElement('div');
            qr.className = 'd-flex justify-content-center flex-shrink-0';
            const displayCode = asset.unit_label_code || asset.asset_code || '';
            qr.setAttribute('aria-label', 'QR code for ' + (displayCode || 'asset'));
            const qrPayload = String(displayCode || asset.id || '');
            if (window.GlobalQrPrinter) {
                window.GlobalQrPrinter.generateQr(qr, qrPayload, { display_px: 96 });
            } else {
                new QRCode(qr, {
                    text: qrPayload,
                    width: 96,
                    height: 96,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.H
                });
            }

            const details = document.createElement('div');
            const addLine = (className, text) => {
                const line = document.createElement('div');
                line.className = className;
                line.textContent = text;
                details.appendChild(line);
            };
            addLine('font-monospace fw-bold', displayCode);
            addLine('fw-semibold', asset.name || 'Asset');
            addLine('small text-muted', asset.category || 'General');
            addLine('small text-muted', [
                asset.concern_name || 'Concern assignment required',
                asset.location || ''
            ].filter(Boolean).join(' | '));
            card.append(qr, details);
            qrList.appendChild(card);
        });
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalViewAssetInward')).show();
}

function openEditInwardModal(btn) {
    document.getElementById('editInwardOutwardId').value = btn.getAttribute('data-outward-id') || '';
    document.getElementById('editInwardOutwardNo').textContent = btn.getAttribute('data-outward-no') ? ('#' + btn.getAttribute('data-outward-no')) : '';
    document.getElementById('editInwardDate').value = (btn.getAttribute('data-date') || '').substring(0, 10);
    document.getElementById('editInwardVehicle').value = btn.getAttribute('data-vehicle') || '';
    document.getElementById('editInwardSource').value = btn.getAttribute('data-source-concern') || '';
    document.getElementById('editInwardNotes').value = btn.getAttribute('data-notes') || '';
    const modal = new bootstrap.Modal(document.getElementById('modalEditInward'));
    modal.show();
}

function filterBatches() {
    const q = (document.getElementById('filterSearch').value || '').toLowerCase().trim();
    const type = (document.getElementById('filterType')?.value || '').trim();
    const source = (document.getElementById('filterSource').value || '').trim();
    const status = (document.getElementById('filterStatus').value || '').trim();

    // Table rows
    const rows = document.querySelectorAll('.inward-batch-row');
    let visibleCount = 0;

    rows.forEach(row => {
        const rowSearch = row.getAttribute('data-search') || '';
        const rowType = row.getAttribute('data-type') || '';
        const rowSource = row.getAttribute('data-source') || '';
        const rowStatus = row.getAttribute('data-status') || '';

        const matchQ = !q || rowSearch.includes(q);
        const matchType = !type || rowType === type;
        const matchSource = !source || rowSource === source;
        const matchStatus = !status || rowStatus === status;

        if (matchQ && matchType && matchSource && matchStatus) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const counter = document.getElementById('dispatchesCounter');
    if (counter) {
        counter.textContent = `Showing ${visibleCount} Dispatches`;
    }
}

function resetFilters() {
    document.getElementById('filterSearch').value = '';
    if (document.getElementById('filterType')) {
        document.getElementById('filterType').value = '';
    }
    document.getElementById('filterSource').value = '';
    document.getElementById('filterStatus').value = '';
    filterBatches();
}
</script>

<?php if (!empty($forceDeleteConfirm)): ?>
<div class="modal fade" id="modalInwardForceDeleteConfirm" tabindex="-1" aria-hidden="true" style="z-index: 1090;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
            <div class="modal-body p-0">
                <div class="mb-3">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis" style="width: 64px; height: 64px;">
                        <i class="bi bi-exclamation-triangle-fill fs-1"></i>
                    </span>
                </div>
                <h5 class="fw-bold text-dark mb-2">Confirm Delete</h5>
                <p class="text-secondary small mb-4">
                    <?= htmlspecialchars((string)($forceDeleteConfirm['message'] ?? '')) ?><br>
                    Do you still want to delete this inward record and reverse the remaining available stock?
                </p>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary w-50 rounded-pill py-2 fw-semibold" data-bs-dismiss="modal">
                        No
                    </button>
                    <form action="<?= \App\Core\Controller::url('/m/inward/delete') ?>" method="POST" class="w-50 m-0">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
                        <input type="hidden" name="id" value="<?= (int)($forceDeleteConfirm['id'] ?? 0) ?>">
                        <input type="hidden" name="force_delete" value="1">
                        <button type="submit" class="btn btn-danger w-100 rounded-pill py-2 fw-semibold shadow-sm">
                            Yes
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var el = document.getElementById('modalInwardForceDeleteConfirm');
        if (el && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(el).show();
        }
    });
</script>
<?php endif; ?>


<!-- Upload Inward Authorized Content Modal -->
<div class="modal fade" id="modalUploadInwardAuth" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= \App\Core\Controller::url('/m/inward/upload-authorized-doc') ?>" enctype="multipart/form-data" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="outward_id" id="uploadInwardAuthOutwardId" value="">
            <div class="modal-header bg-dark text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-file-earmark-arrow-up me-1"></i> Upload Inward Authorized Content</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-2 small text-muted">Batch / Outward #: <strong id="uploadInwardAuthOutwardNo" class="text-dark"></strong></div>
                <div id="uploadInwardAuthExistingWrap" class="mb-3 d-none">
                    <img id="uploadInwardAuthExistingPreview" src="" alt="Current Authorized Content" class="img-thumbnail mb-2 d-none" style="max-height: 110px; object-fit: contain;">
                    <div>
                        <a id="uploadInwardAuthExistingLink" href="#" target="_blank" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-eye me-1"></i> View Uploaded Authorized Content
                        </a>
                    </div>
                </div>
                <label for="uploadInwardAuthFileInput" class="form-label small fw-semibold">Select Image / PDF <span class="text-danger">*</span></label>
                <input type="file" id="uploadInwardAuthFileInput" name="authorized_doc" class="form-control" accept="image/*,.pdf" required onchange="previewSelectedDoc(this, 'uploadInwardAuthNewPreview')">
                <img id="uploadInwardAuthNewPreview" src="" alt="Selected Preview" class="img-thumbnail mt-2 d-none" style="max-height: 110px; object-fit: contain;">
                <div class="form-text mb-3">Accepted: JPG, PNG, WEBP, PDF (max 5 MB).</div>
                <div id="uploadInwardAuthReasonWrap" class="mb-3 d-none">
                    <label for="uploadInwardAuthReasonInput" class="form-label small fw-semibold">Reason for Changing Image <span class="text-danger">*</span></label>
                    <textarea id="uploadInwardAuthReasonInput" name="change_reason" class="form-control form-control-sm" rows="2" placeholder="Enter reason for replacing the existing authorized content..."></textarea>
                </div>
                <div id="uploadInwardAuthHistoryWrap" class="mt-2">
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
                            <tbody id="uploadInwardAuthHistoryBody">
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
function openUploadInwardAuthModal(outwardId, outwardNo, existingPath) {
    document.getElementById('uploadInwardAuthOutwardId').value = outwardId;
    document.getElementById('uploadInwardAuthOutwardNo').textContent = outwardNo || ('#' + outwardId);
    const wrap = document.getElementById('uploadInwardAuthExistingWrap');
    const link = document.getElementById('uploadInwardAuthExistingLink');
    const reasonWrap = document.getElementById('uploadInwardAuthReasonWrap');
    const reasonInput = document.getElementById('uploadInwardAuthReasonInput');
    const prevImg = document.getElementById('uploadInwardAuthExistingPreview');
    const newPrev = document.getElementById('uploadInwardAuthNewPreview');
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
    const histBody = document.getElementById('uploadInwardAuthHistoryBody');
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
    const modalEl = document.getElementById('modalUploadInwardAuth');
    if (modalEl && modalEl.parentElement !== document.body) document.body.appendChild(modalEl);
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
</script>
