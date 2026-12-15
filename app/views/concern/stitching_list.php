<?php
/**
 * View: Garment Stitching & Wastage Tracking + Wastage Selling Register
 * Location: inventory_mekha/app/views/concern/stitching_list.php
 * Matches Image 2 (Stitching Wastage Selling Modal & Registry)
 */
?>
<style>
.stitching-table-format {
    border-collapse: collapse;
    font-size: 0.84rem;
}
.stitching-table-format thead th {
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
.stitching-table-format tbody td {
    padding: 0.55rem 0.75rem;
    border-color: #e2e8f0 !important;
    vertical-align: middle;
    white-space: nowrap;
}
.stitching-table-format tbody tr:hover {
    background-color: #f8fafc;
}
</style>
<div class="container-fluid px-3 pt-1 pb-3">

    <!-- SUMMARY METRICS CARDS -->
    <div class="row g-3 mb-3">
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100 bg-white">
                <div class="text-muted small fw-semibold text-uppercase">Total Batches</div>
                <div class="fs-4 fw-bold text-dark mt-1"><?= number_format($totalBatches) ?></div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100 bg-white">
                <div class="text-muted small fw-semibold text-uppercase">Cut Pieces Received</div>
                <div class="fs-4 fw-bold text-primary mt-1"><?= number_format($totalCutPcs) ?></div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100 bg-white">
                <div class="text-muted small fw-semibold text-uppercase">Stitched Units</div>
                <div class="fs-4 fw-bold text-success mt-1"><?= number_format($totalStitchedPcs) ?></div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100 bg-white">
                <div class="text-muted small fw-semibold text-uppercase">Stitch Fabric Weight</div>
                <div class="fs-4 fw-bold text-info-emphasis mt-1"><?= number_format($totalStitchWeight, 2) ?> <span class="fs-6 fw-normal text-muted">kg</span></div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100 bg-white">
                <div class="text-muted small fw-semibold text-uppercase">Scrap Sold</div>
                <div class="fs-4 fw-bold text-danger mt-1"><?= number_format($totalScrapSold, 2) ?></div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100 bg-white">
                <div class="text-muted small fw-semibold text-uppercase">Scrap Revenue</div>
                <div class="fs-4 fw-bold text-dark mt-1">₹<?= number_format($totalScrapRevenue, 2) ?></div>
            </div>
        </div>
    </div>

    <!-- Export Toolbar Card -->
    <?php
    $exportTitle = 'Export Garment Stitching & Wastage Tracking (Excel, PDF, CSV)';
    $exportSubtitle = 'Download stitching batches, tailor piece rates, stitched units & scrap liquidation';
    $exportUrl = \App\Core\Controller::url('/production/stitching/export');
    $currentModule = 'stitching_wastage';
    $prefix = 'stitch_exp';
    include dirname(__DIR__) . '/partials/export_card.php';
    ?>

    <!-- TABS NAVIGATION -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-header bg-white border-bottom px-4 pt-2 pb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <ul class="nav nav-tabs card-header-tabs mb-0" id="stitchingTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= ($tab !== 'wastage') ? 'active fw-bold text-primary' : 'text-secondary' ?> py-2.5 px-3 d-flex align-items-center gap-2" 
                            id="batches-tab" data-bs-toggle="tab" data-bs-target="#tab-batches" type="button" role="tab">
                        <i class="bi bi-stack"></i> Stitching Batches
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill"><?= count($batches) ?></span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= ($tab === 'wastage') ? 'active fw-bold text-danger' : 'text-secondary' ?> py-2.5 px-3 d-flex align-items-center gap-2" 
                            id="wastage-tab" data-bs-toggle="tab" data-bs-target="#tab-wastage" type="button" role="tab">
                        <i class="bi bi-recycle"></i> Wastage Selling Register
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill"><?= count($wastageSales) ?></span>
                    </button>
                </li>
            </ul>
            <?php if (\App\Core\Auth::can('stitching_wastage', 'add')): ?>
            <div class="d-flex align-items-center gap-2 pb-2">
                <button class="btn btn-sm btn-outline-danger shadow-xs d-inline-flex align-items-center gap-1.5 fw-semibold text-nowrap" 
                        data-bs-toggle="modal" data-bs-target="#modalSellStitchingWastage">
                    <i class="bi bi-recycle"></i> Record Scrap Sale
                </button>
                <a href="<?= \App\Core\Controller::url('/production/stitching/create') ?>" 
                   class="btn btn-sm btn-primary shadow-xs d-inline-flex align-items-center gap-1.5 fw-semibold text-nowrap">
                    <i class="bi bi-plus-circle"></i> New Stitching Batch
                </a>
            </div>
            <?php endif; ?>
        </div>

        <div class="card-body p-4">
            <div class="tab-content" id="stitchingTabsContent">

                <!-- TAB 1: STITCHING BATCHES -->
                <div class="tab-pane fade <?= ($tab !== 'wastage') ? 'show active' : '' ?>" id="tab-batches" role="tabpanel">
                    
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="input-group" style="max-width: 320px;">
                            <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" id="filterBatchesInput" class="form-control border-start-0" placeholder="Search batch, name, tailor...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover align-middle mb-0 stitching-table-format" id="batchesTable">
                            <thead>
                                <tr>
                                    <th>Batch Number</th>
                                    <th>Stitching Name</th>
                                    <th>Source Cutting Batch</th>
                                    <th>Tailor / Master</th>
                                    <th class="text-center">Cut Pcs</th>
                                    <th class="text-center">Stitched Pcs</th>
                                    <th class="text-end">Cut Wt</th>
                                    <th class="text-end">Stitch Wt</th>
                                    <th>Created</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($batches)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center py-5 text-muted">
                                            <i class="bi bi-stack fs-1 d-block mb-2 text-secondary"></i>
                                            No stitching batches found. Click <strong>"New Stitching Batch"</strong> to start production.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($batches as $b):
                                        $srcCutTitle = ($b['cutting_name'] ?: ($b['cutting_batch_no'] ?: 'Direct Entry')) . ($b['cutting_batch_no'] ? ' (' . $b['cutting_batch_no'] . ')' : '');
                                    ?>
                                        <tr>
                                            <td class="fw-bold font-monospace">
                                                <a href="<?= \App\Core\Controller::url('/production/stitching/view?id=' . $b['id']) ?>" class="text-decoration-none text-primary" title="View Batch Details">
                                                    <?= htmlspecialchars($b['display_batch_no']) ?>
                                                </a>
                                            </td>
                                            <td class="fw-semibold text-dark text-uppercase">
                                                <a href="<?= \App\Core\Controller::url('/production/stitching/view?id=' . $b['id']) ?>" class="text-decoration-none text-dark" title="View Batch Details">
                                                    <?= htmlspecialchars($b['stitching_name'] ?: 'Stitching Batch') ?>
                                                </a>
                                                <?php if ($b['variant_count'] > 0): ?>
                                                    <span class="text-muted small fw-normal ms-1">(<?= (int)$b['variant_count'] ?>)</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="text-truncate" style="max-width: 200px;" title="<?= htmlspecialchars($srcCutTitle) ?>">
                                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($b['cutting_name'] ?: ($b['cutting_batch_no'] ?: 'Direct Entry')) ?></span>
                                                    <?php if ($b['cutting_batch_no']): ?>
                                                        <span class="text-muted font-monospace small ms-1">• <?= htmlspecialchars($b['cutting_batch_no']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="text-secondary">
                                                <?= htmlspecialchars($b['tailor_display_name'] ?: 'Not Assigned') ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace">
                                                    <?= (int)$b['cut_pieces'] ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace">
                                                    <?= (int)$b['stitched_pieces'] ?>
                                                </span>
                                            </td>
                                            <td class="text-end font-monospace">
                                                <?= number_format((float)$b['cut_weight'], 2) ?> kg
                                            </td>
                                            <td class="text-end font-monospace fw-bold text-dark">
                                                <?= number_format((float)$b['stitch_weight'], 2) ?> kg
                                            </td>
                                            <td class="text-muted font-monospace small">
                                                <?= date('d M Y', strtotime($b['created_at'])) ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="btn-group btn-group-sm flex-nowrap">
                                                    <?php if (\App\Core\Auth::can('stitching_wastage', 'view')): ?>
                                                    <a href="<?= \App\Core\Controller::url('/production/stitching/view?id=' . $b['id']) ?>" 
                                                       class="btn btn-outline-secondary" title="View Batch Details">
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('label_generation', 'add') || \App\Core\Auth::can('stitching_wastage', 'view')): ?>
                                                    <button type="button" class="btn btn-outline-dark"
                                                            title="Print All Variant Labels"
                                                            onclick='openStitchingBatchLabelModal(<?= (int)$b['id'] ?>, <?= htmlspecialchars(json_encode($b['label_items'] ?? []), ENT_QUOTES) ?>)'>
                                                        <i class="bi bi-printer"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('stitching_wastage', 'edit')): ?>
                                                    <a href="<?= \App\Core\Controller::url('/production/stitching/edit?id=' . $b['id']) ?>" 
                                                       class="btn btn-outline-primary" title="Edit Batch">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('stitching_wastage', 'delete')): ?>
                                                    <button type="button" class="btn btn-outline-danger" 
                                                            title="Delete Batch"
                                                            onclick="confirmDeleteBatch(<?= $b['id'] ?>, '<?= htmlspecialchars($b['display_batch_no']) ?>')">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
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

                <!-- TAB 2: WASTAGE SELLING REGISTER -->
                <div class="tab-pane fade <?= ($tab === 'wastage') ? 'show active' : '' ?>" id="tab-wastage" role="tabpanel">
                    
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="input-group" style="max-width: 320px;">
                            <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" id="filterSalesInput" class="form-control border-start-0" placeholder="Search sale #, buyer, phone...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover align-middle mb-0 stitching-table-format" id="salesTable">
                            <thead>
                                <tr>
                                    <th>Sale #</th>
                                    <th>Stitching Batch</th>
                                    <th>Buyer Details</th>
                                    <th>Wastage Category</th>
                                    <th class="text-end">Qty Sold</th>
                                    <th class="text-end">Rate</th>
                                    <th class="text-end">Total Value</th>
                                    <th class="text-end">Received</th>
                                    <th>Sale Date</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center" style="width: 120px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($wastageSales)): ?>
                                    <tr>
                                        <td colspan="11" class="text-center py-5 text-muted">
                                            <i class="bi bi-recycle fs-1 d-block mb-2 text-danger opacity-50"></i>
                                            No stitching scrap sales recorded yet. Liquidate trimmings and thread waste via <strong>"Record Scrap Sale"</strong>.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($wastageSales as $s):
                                        $batchTitle = ($s['stitching_name'] ?: $s['stitching_batch_no']) . ' (' . $s['stitching_batch_no'] . ')';
                                        $buyerTitle = ($s['buyer_name'] ?? '') . (!empty($s['buyer_phone']) ? ' | ' . $s['buyer_phone'] : '') . (!empty($s['buyer_company']) ? ' • ' . $s['buyer_company'] : '');
                                    ?>
                                        <tr>
                                            <td class="fw-bold font-monospace text-danger">
                                                <?= htmlspecialchars($s['sale_no']) ?>
                                            </td>
                                            <td>
                                                <div class="text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($batchTitle) ?>">
                                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($s['stitching_name'] ?: $s['stitching_batch_no']) ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="text-truncate" style="max-width: 170px;" title="<?= htmlspecialchars($buyerTitle) ?>">
                                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($s['buyer_name']) ?></span>
                                                    <?php if (!empty($s['buyer_phone'])): ?>
                                                        <span class="text-muted small ms-1">(<?= htmlspecialchars($s['buyer_phone']) ?>)</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border">
                                                    <?= htmlspecialchars($s['wastage_category']) ?>
                                                </span>
                                            </td>
                                            <td class="text-end fw-bold font-monospace">
                                                <?= number_format((float)$s['quantity'], 2) ?> <?= htmlspecialchars($s['unit_type'] ?: 'KG') ?>
                                            </td>
                                            <td class="text-end font-monospace small">
                                                ₹<?= number_format((float)$s['selling_rate'], 2) ?>/<?= htmlspecialchars($s['unit_type'] ?: 'kg') ?>
                                            </td>
                                            <td class="text-end font-monospace fw-bold text-dark">
                                                ₹<?= number_format((float)$s['total_price'], 2) ?>
                                            </td>
                                            <td class="text-end font-monospace fw-bold text-success">
                                                ₹<?= number_format((float)$s['amount_received'], 2) ?>
                                            </td>
                                            <td class="small text-muted font-monospace">
                                                <?= date('d M Y', strtotime($s['sale_date'])) ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($s['payment_status'] === 'paid'): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Paid</span>
                                                <?php elseif ($s['payment_status'] === 'partial'): ?>
                                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">Partial</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="btn-group btn-group-sm flex-nowrap">
                                                    <?php if (\App\Core\Auth::can('stitching_wastage', 'view')): ?>
                                                    <button type="button" class="btn btn-outline-info" title="View Details"
                                                            onclick="showStitchingScrapSaleDetails(<?= $s['id'] ?>)">
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('stitching_wastage', 'edit')): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-primary p-1.5 rounded-3" title="Edit Scrap Sale"
                                                            onclick='openEditStitchingScrapSaleModal(<?= json_encode($s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('stitching_wastage', 'delete')): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-danger p-1.5 rounded-3" title="Delete Scrap Sale"
                                                            onclick="confirmDeleteStitchingScrapSale(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['sale_no'])) ?>', '<?= number_format($s['total_price'], 2) ?>')">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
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
        </div>
    </div>
</div>

<!-- ============================================================== -->
<!-- MODAL: STITCHING WASTAGE SELLING (MATCHING IMAGE 2)            -->
<!-- ============================================================== -->
<style>
    #modalSellStitchingWastage .dropdown-menu.show {
        position: static !important;
        transform: none !important;
        width: 100% !important;
        float: none !important;
        background-color: #ffffff !important;
        border: 1px solid #cbd5e1 !important;
        margin-top: 0.25rem !important;
    }
</style>
<div class="modal fade" id="modalSellStitchingWastage" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-2 px-3">
                <div>
                    <h6 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                        <i class="bi bi-recycle text-danger"></i> Stitching Wastage Selling
                    </h6>
                    <div class="text-muted" style="font-size: 0.78rem;">
                        Liquidate and invoice thread waste, fabric trimmings, rejected panels &amp; production scrap generated from stitching.
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="<?= \App\Core\Controller::url('/production/stitching/wastage/sell') ?>" method="POST" id="formSellStitchingWastage" class="d-flex flex-column overflow-hidden">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                
                <div class="modal-body p-3">
                    
                    <!-- 1. SELECT STITCHING BATCH -->
                    <div class="mb-2">
                        <label class="form-label small fw-semibold text-dark mb-1">
                            Select Stitching Module Batch / Program <span class="text-danger">*</span>
                        </label>
                        <?php if (empty($saleEligibleBatches)): ?>
                            <select name="stitching_id" id="scrapStitchingBatch" class="form-select form-select-sm" disabled>
                                <option value="" disabled selected>-- No Available Stitching Batches --</option>
                            </select>
                        <?php else: ?>
                            <div class="dropdown" id="scrapBatchMultiDropdown">
                                <button class="form-select form-select-sm text-start text-truncate" type="button" id="scrapBatchDropdownBtn" data-bs-toggle="dropdown" data-bs-display="static" data-bs-auto-close="outside" aria-expanded="false">
                                    -- Select Completed / In-Progress Stitching Batch --
                                </button>
                                <div class="dropdown-menu w-100 p-2 mt-1 shadow-sm" style="max-height: 220px; overflow-y: auto;" id="scrapBatchDropdownMenu">
                                    <div class="d-flex align-items-center gap-1 mb-2 pb-2 border-bottom">
                                        <input type="text" class="form-control form-control-sm" id="scrapBatchSearchInput" placeholder="Search batch..." autocomplete="off">
                                        <button type="button" class="btn btn-outline-primary btn-sm text-nowrap px-2" id="scrapBatchSelectAllBtn">All</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap px-2" id="scrapBatchClearAllBtn">Clear</button>
                                    </div>
                                    <?php foreach ($saleEligibleBatches as $sb): ?>
                                        <label class="dropdown-item rounded d-flex align-items-center gap-2 py-1 px-2 scrap-batch-opt-item" style="cursor:pointer;">
                                            <input type="checkbox" class="form-check-input mt-0 scrap-batch-cb" name="stitching_ids[]" value="<?= $sb['id'] ?>"
                                                   data-name="<?= htmlspecialchars($sb['stitching_name'] ?: 'Stitching Batch') ?>"
                                                   data-batch="<?= htmlspecialchars($sb['display_batch_no']) ?>"
                                                   data-cut="<?= (int)$sb['cut_pieces'] ?>"
                                                   data-stitched="<?= (int)$sb['stitched_pieces'] ?>"
                                                   data-weight="<?= (float)$sb['stitch_weight'] ?>"
                                                   data-sold="<?= (float)$sb['sold_wastage_qty'] ?>"
                                                   data-wastage="<?= (float)$sb['wastage_weight'] ?>">
                                            <span class="small text-wrap"><?= htmlspecialchars($sb['display_batch_no'] . ' - ' . ($sb['stitching_name'] ?: 'Lot') . ' (Cut: ' . (int)$sb['cut_pieces'] . ' pcs | Stitched: ' . (int)$sb['stitched_pieces'] . ' pcs)') ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (empty($saleEligibleBatches)): ?>
                            <div class="alert alert-warning border-warning-subtle py-2 px-3 small mt-2 mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-exclamation-triangle-fill text-warning fs-6"></i>
                                <div><strong>No Available Batches:</strong> All existing stitching batches have already completed scrap selling, or no active batches are found.</div>
                            </div>
                        <?php endif; ?>

                        <!-- Selected Batch Chip -->
                        <div id="scrapBatchChip" class="badge bg-light text-primary border p-2 mt-2" style="display:none; font-size: 0.80rem;">
                            <i class="bi bi-check2-circle me-1"></i> <span id="scrapBatchChipText">Batch info</span>
                        </div>

                        <!-- Batch Info Box (Matching Image 2) -->
                        <div id="scrapBatchInfoBox" class="alert alert-light border rounded-3 py-2 px-3 small mt-2 mb-0" style="display:none;">
                            <div class="d-flex flex-wrap justify-content-between text-secondary">
                                <span>Received: <strong class="text-dark" id="scrapInfoReceived">0 pcs</strong></span>
                                <span>Stitched: <strong class="text-dark" id="scrapInfoStitched">0 pcs</strong></span>
                                <span>Batch Weight: <strong class="text-dark" id="scrapInfoWeight">0.00 kg</strong></span>
                                <span>Past Wastage Sold: <strong class="text-danger" id="scrapInfoSold">0.00 kg</strong></span>
                            </div>
                        </div>
                    </div>

                    <!-- 2. BUYER INFORMATION -->
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Scrap Buyer Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="buyer_name" class="form-control form-control-sm" placeholder="e.g. City Scrap Traders" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Buyer Phone (10 digits) <span class="text-danger">*</span>
                            </label>
                            <input type="tel" name="buyer_phone" id="buyerPhone" class="form-control form-control-sm font-monospace" 
                                   placeholder="e.g. 9876543210" pattern="[0-9]{10}" maxlength="10" required>
                            <div class="form-text text-muted" style="font-size: 0.72rem;">Must be exactly 10 numeric digits.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Buyer Company / Organization
                            </label>
                            <input type="text" name="buyer_company" class="form-control form-control-sm" placeholder="e.g. City Scrap & Recycling Co.">
                        </div>
                    </div>

                    <!-- 3. WASTAGE CATEGORY & UNIT -->
                    <div class="row g-2 mb-2">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Stitching Waste Category <span class="text-danger">*</span>
                            </label>
                            <?php
                                $wasteCats = [
                                    'Thread & Yarn Waste',
                                    'Fabric Trimming / Strips',
                                    'Rejected Cut Pieces / Defective Garments',
                                    'Bale Scrap',
                                    'General Production Waste',
                                ];
                            ?>
                            <div class="dropdown" id="scrapWasteCatMultiDropdown">
                                <button class="form-select form-select-sm text-start text-truncate" type="button" id="scrapWasteCatDropdownBtn" data-bs-toggle="dropdown" data-bs-display="static" data-bs-auto-close="outside" aria-expanded="false">
                                    Thread &amp; Yarn Waste
                                </button>
                                <div class="dropdown-menu w-100 p-2 mt-1 shadow-sm" style="max-height: 210px; overflow-y: auto;" id="scrapWasteCatDropdownMenu">
                                    <div class="d-flex align-items-center gap-1 mb-2 pb-2 border-bottom">
                                        <input type="text" class="form-control form-control-sm" id="scrapWasteCatSearchInput" placeholder="Search category..." autocomplete="off">
                                        <button type="button" class="btn btn-outline-primary btn-sm text-nowrap px-2" id="scrapWasteCatSelectAllBtn">All</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap px-2" id="scrapWasteCatClearAllBtn">Clear</button>
                                    </div>
                                    <?php foreach ($wasteCats as $idx => $wc): ?>
                                        <label class="dropdown-item rounded d-flex align-items-center gap-2 py-1 px-2 scrap-cat-opt-item" style="cursor:pointer;">
                                            <input type="checkbox" class="form-check-input mt-0 scrap-cat-cb" name="wastage_categories[]" value="<?= htmlspecialchars($wc) ?>" <?= $idx === 0 ? 'checked' : '' ?>>
                                            <span class="small"><?= htmlspecialchars($wc) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Unit Type <span class="text-danger">*</span>
                            </label>
                            <select name="unit_type" id="scrapUnitType" class="form-select form-select-sm fw-semibold" required>
                                <option value="KG" selected>Kilograms (KG)</option>
                                <option value="Pcs">Pieces (Pcs)</option>
                            </select>
                        </div>
                    </div>

                    <!-- 4. QUANTITY, RATE & DYNAMIC TOTAL PRICE (MATCHING IMAGE 2) -->
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Quantity <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" name="quantity" id="scrapQuantity" class="form-control font-monospace fw-bold" placeholder="0.00" min="0.01" required>
                                <span class="input-group-text font-monospace small" id="lblScrapUnit">KG</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Selling Rate (₹ per unit) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" name="selling_rate" id="scrapSellingRate" class="form-control font-monospace fw-bold" placeholder="0.00" min="0.01" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Total Sale Price (₹) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" name="total_price" id="scrapTotalPrice" class="form-control font-monospace fw-bold text-success" placeholder="0.00" min="0.01" required>
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic calculation label (Matching Image 2) -->
                    <div class="py-1 px-2 mb-2 bg-light rounded-3 text-center small text-secondary font-monospace" id="scrapCalcDisplay">
                        0.00 KG × ₹0.00/KG = ₹0.00
                    </div>

                    <!-- 5. AMOUNT RECEIVED & SALE DATE -->
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Amount Received (₹) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" name="amount_received" id="scrapAmountReceived" class="form-control font-monospace fw-bold" placeholder="0.00" required>
                            </div>
                            <div class="form-text text-muted" style="font-size: 0.72rem;">Directly inwards cash into Concern financial cash account.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Sale Date <span class="text-danger">*</span>
                            </label>
                            <input type="date" name="sale_date" class="form-control form-control-sm font-monospace" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>

                </div>
                <div class="modal-footer border-top bg-light py-2 px-3 d-flex justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-sm btn-danger fw-semibold shadow-sm" id="btnSubmitScrapSale" <?= empty($saleEligibleBatches) ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i> Record Wastage Sale &amp; Inward Cash
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================== -->
<!-- QUICK VIEW STITCHING SCRAP SALE MODAL                         -->
<!-- ============================================================== -->
<div class="modal fade" id="modalViewStitchingScrapSale" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-light border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <i class="bi bi-receipt-cutoff text-danger"></i> Stitching Wastage Scrap Sale Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="viewStitchingScrapSaleContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-danger" role="status"></div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 px-4 d-flex justify-content-between">
                <span class="text-muted small" id="viewStitchingRecordedBy"></span>
                <button type="button" class="btn btn-secondary btn-sm px-3 fw-semibold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================== -->
<!-- EDIT STITCHING SCRAP SALE MODAL                               -->
<!-- ============================================================== -->
<div class="modal fade" id="modalEditStitchingScrapSale" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0">
                    <i class="bi bi-pencil-square text-primary"></i> Edit Stitching Scrap Sale
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="<?= \App\Core\Controller::url('/production/stitching/wastage/update') ?>" method="POST" id="formEditStitchingWastage">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="id" id="edit_sale_id" value="">

                <div class="modal-body p-4">
                    <!-- Batch Info Card (Readonly) -->
                    <div class="card border rounded-3 p-3 bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <div class="text-muted small">Associated Stitching Batch</div>
                                <strong class="font-monospace text-dark fs-6" id="edit_sale_batch_no">-</strong>
                                <div class="small text-muted" id="edit_sale_stitching_name">-</div>
                            </div>
                            <div class="text-md-end">
                                <span class="badge bg-danger font-monospace fs-6" id="edit_sale_no_badge">-</span>
                                <div class="small text-muted mt-1" id="edit_sale_program_info"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Buyer Info -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Scrap Buyer Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="buyer_name" id="edit_buyer_name" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Buyer Phone (10 digits) <span class="text-danger">*</span>
                            </label>
                            <input type="tel" name="buyer_phone" id="edit_buyer_phone" class="form-control font-monospace" 
                                   pattern="[0-9]{10}" maxlength="10" required>
                            <div class="form-text small text-muted">Must be exactly 10 numeric digits.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Buyer Company / Organization
                            </label>
                            <input type="text" name="buyer_company" id="edit_buyer_company" class="form-control">
                        </div>
                    </div>

                    <!-- Wastage Category & Unit -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Stitching Waste Category <span class="text-danger">*</span>
                            </label>
                            <select name="wastage_category" id="edit_wastage_category" class="form-select" required>
                                <option value="Thread & Yarn Waste">Thread & Yarn Waste</option>
                                <option value="Fabric Trimming / Strips">Fabric Trimming / Strips</option>
                                <option value="Rejected Cut Pieces / Defective Garments">Rejected Cut Pieces / Defective Garments</option>
                                <option value="Bale Scrap">Bale Scrap</option>
                                <option value="General Production Waste">General Production Waste</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Unit Type <span class="text-danger">*</span>
                            </label>
                            <select name="unit_type" id="edit_unit_type" class="form-select fw-semibold" required>
                                <option value="KG">Kilograms (KG)</option>
                                <option value="Pcs">Pieces (Pcs)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Quantity, Rate & Dynamic Total Price -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Quantity <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="number" step="0.01" name="quantity" id="edit_quantity" class="form-control font-monospace fw-bold" min="0.01" required>
                                <span class="input-group-text font-monospace small" id="edit_lbl_unit">KG</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Selling Rate (₹ per unit) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" name="selling_rate" id="edit_selling_rate" class="form-control font-monospace fw-bold" min="0.01" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Total Sale Price (₹) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" name="total_price" id="edit_total_price" class="form-control font-monospace fw-bold text-success" min="0.01" required>
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic calculation label -->
                    <div class="p-2 mb-3 bg-light rounded-3 text-center small text-secondary font-monospace" id="edit_calc_display">
                        0.00 KG × ₹0.00/KG = ₹0.00
                    </div>

                    <!-- Amount Received, Sale Date & Notes -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Amount Received (₹) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" name="amount_received" id="edit_amount_received" class="form-control font-monospace fw-bold" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold text-dark mb-1">
                                Sale Date <span class="text-danger">*</span>
                            </label>
                            <input type="date" name="sale_date" id="edit_sale_date" class="form-control font-monospace" required>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-semibold text-dark mb-1">Notes / Remarks</label>
                        <textarea name="notes" id="edit_notes" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
                    </div>

                </div>
                <div class="modal-footer border-top bg-light py-3 px-4 d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold shadow-sm">
                        <i class="bi bi-check2-circle me-1"></i> Update Scrap Sale
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================================== -->
<!-- CONFIRM DELETE STITCHING SCRAP SALE MODAL                      -->
<!-- ============================================================== -->
<div class="modal fade" id="modalDeleteStitchingScrapSale" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/stitching/wastage/delete') ?>" method="POST" class="modal-content border-0 shadow-lg rounded-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="delete_stitching_sale_id" value="">
            <div class="modal-header bg-danger text-white py-3">
                <h6 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0">
                    <i class="bi bi-trash3 me-1"></i> Delete Stitching Scrap Sale
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <i class="bi bi-exclamation-triangle-fill text-danger fs-1 mb-3 d-block"></i>
                <h5 class="fw-bold text-dark mb-2">Delete Wastage Scrap Sale?</h5>
                <div class="badge bg-dark font-monospace fs-6 mb-2" id="delete_stitching_sale_code">-</div>
                <div class="text-success fw-bold font-monospace fs-5 mb-3" id="delete_stitching_sale_amount">-</div>
                <p class="text-secondary small mb-0">
                    Are you sure you want to delete this scrap sale record? The sold scrap quantity will be reversed, and the associated stitching batch will become available again for wastage recording.
                </p>
            </div>
            <div class="modal-footer bg-light py-2.5 px-4 d-flex justify-content-between">
                <button type="button" class="btn btn-secondary btn-sm px-3 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm px-3 fw-semibold">
                    <i class="bi bi-trash me-1"></i> Confirm Delete Sale
                </button>
            </div>
        </form>
    </div>
</div>

<!-- DELETE CONFIRMATION FORM FOR BATCH -->
<form id="formDeleteBatch" action="<?= \App\Core\Controller::url('/production/stitching/delete') ?>" method="POST" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <input type="hidden" name="id" id="deleteBatchId">
</form>

<script>
function confirmDeleteBatch(id, batchNo) {
    if (confirm(`Are you sure you want to delete Stitching Batch "${batchNo}"?\nAll associated variant items and finished stock entries will be reversed.`)) {
        document.getElementById('deleteBatchId').value = id;
        document.getElementById('formDeleteBatch').submit();
    }
}

function confirmDeleteStitchingScrapSale(id, code, amt) {
    document.getElementById('delete_stitching_sale_id').value = id;
    document.getElementById('delete_stitching_sale_code').textContent = code;
    document.getElementById('delete_stitching_sale_amount').textContent = '₹' + amt;
    new bootstrap.Modal(document.getElementById('modalDeleteStitchingScrapSale')).show();
}

function showStitchingScrapSaleDetails(id) {
    const modalEl = document.getElementById('modalViewStitchingScrapSale');
    const container = document.getElementById('viewStitchingScrapSaleContent');
    const recordedByEl = document.getElementById('viewStitchingRecordedBy');
    container.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-danger"></div></div>';
    recordedByEl.textContent = '';
    const modal = new bootstrap.Modal(modalEl);
    modal.show();

    fetch('<?= \App\Core\Controller::url('/api/stitching/wastage/details?id=') ?>' + id)
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                container.innerHTML = `<div class="alert alert-danger">${res.message || 'Error loading details'}</div>`;
                return;
            }
            const s = res.sale;
            const statusBadge = (s.payment_status === 'paid')
                ? '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">PAID</span>'
                : (s.payment_status === 'partial' ? '<span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">PARTIAL</span>' : '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">PENDING</span>');

            recordedByEl.textContent = s.recorded_by_name ? `Recorded by ${s.recorded_by_name} on ${s.created_at || ''}` : '';

            container.innerHTML = `
                <div class="d-flex justify-content-between align-items-center pb-3 mb-3 border-bottom">
                    <div>
                        <span class="badge bg-dark font-monospace fs-6">${s.sale_no}</span>
                        <div class="text-muted small mt-1"><i class="bi bi-calendar-event me-1"></i>Date: <strong>${s.sale_date || '-'}</strong></div>
                    </div>
                    <div>${statusBadge}</div>
                </div>

                <div class="row g-3 mb-3 small">
                    <div class="col-md-6">
                        <div class="text-muted small">Stitching Batch</div>
                        <div class="fw-bold font-monospace text-dark fs-6">${s.stitching_batch_no || '-'}</div>
                        <div class="text-muted">${s.stitching_name || ''}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Source Cutting & Program</div>
                        <div class="fw-semibold text-primary font-monospace">${s.cutting_batch_no || 'Direct'}</div>
                        <div class="text-muted">${s.program_no ? s.program_no + ' (' + (s.program_name || '') + ')' : ''}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Buyer / Vendor</div>
                        <div class="fw-semibold text-dark fs-6">${s.buyer_name || '-'}</div>
                        <div class="text-muted">${s.buyer_phone ? '📞 ' + s.buyer_phone : ''}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Company / Business</div>
                        <div class="fw-semibold text-dark">${s.buyer_company || '-'}</div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted small">Wastage Category</div>
                        <span class="badge bg-light text-dark border mt-1">${s.wastage_category || '-'}</span>
                    </div>
                </div>

                <div class="card border rounded-3 bg-light p-3 mb-3 small">
                    <div class="d-flex justify-content-between mb-1.5">
                        <span class="text-muted">Quantity Sold:</span>
                        <strong class="text-danger font-monospace fs-6">${parseFloat(s.quantity || 0).toFixed(2)} ${s.unit_type || 'KG'}</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1.5">
                        <span class="text-muted">Selling Rate:</span>
                        <strong class="font-monospace">₹${parseFloat(s.selling_rate || 0).toFixed(2)} / ${s.unit_type || 'KG'}</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1.5 border-top pt-1.5">
                        <span class="fw-bold text-dark">Total Sale Price:</span>
                        <strong class="text-dark fs-5 font-monospace">₹${parseFloat(s.total_price || 0).toFixed(2)}</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Amount Received:</span>
                        <strong class="text-success font-monospace">₹${parseFloat(s.amount_received || 0).toFixed(2)}</strong>
                    </div>
                </div>

                ${s.notes ? `<div class="small text-muted p-2 bg-light rounded border"><i class="bi bi-card-text me-1"></i><strong>Notes:</strong> ${s.notes}</div>` : ''}
            `;
        })
        .catch(err => {
            container.innerHTML = `<div class="alert alert-danger">Network error loading details.</div>`;
        });
}

function openEditStitchingScrapSaleModal(s) {
    if (!s) return;
    document.getElementById('edit_sale_id').value = s.id;
    document.getElementById('edit_sale_no_badge').textContent = s.sale_no || '-';
    document.getElementById('edit_sale_batch_no').textContent = s.stitching_batch_no || '-';
    document.getElementById('edit_sale_stitching_name').textContent = s.stitching_name || 'Stitching Batch';
    document.getElementById('edit_sale_program_info').textContent = s.program_no ? `Program: ${s.program_no}` : '';

    document.getElementById('edit_buyer_name').value = s.buyer_name || '';
    document.getElementById('edit_buyer_phone').value = s.buyer_phone || '';
    document.getElementById('edit_buyer_company').value = s.buyer_company || '';
    document.getElementById('edit_wastage_category').value = s.wastage_category || 'Thread & Yarn Waste';
    document.getElementById('edit_unit_type').value = s.unit_type || 'KG';
    document.getElementById('edit_lbl_unit').textContent = s.unit_type || 'KG';

    document.getElementById('edit_quantity').value = parseFloat(s.quantity || 0).toFixed(2);
    document.getElementById('edit_selling_rate').value = parseFloat(s.selling_rate || 0).toFixed(2);
    document.getElementById('edit_total_price').value = parseFloat(s.total_price || 0).toFixed(2);
    document.getElementById('edit_amount_received').value = parseFloat(s.amount_received || 0).toFixed(2);
    document.getElementById('edit_sale_date').value = s.sale_date ? s.sale_date.substring(0, 10) : '';
    document.getElementById('edit_notes').value = s.notes || '';

    updateEditCalculation();
    new bootstrap.Modal(document.getElementById('modalEditStitchingScrapSale')).show();
}

function updateEditCalculation() {
    const editQty = document.getElementById('edit_quantity');
    const editRate = document.getElementById('edit_selling_rate');
    const editTotal = document.getElementById('edit_total_price');
    const editReceived = document.getElementById('edit_amount_received');
    const editUnit = document.getElementById('edit_unit_type');
    const editCalcDisplay = document.getElementById('edit_calc_display');

    if (!editQty || !editRate || !editTotal) return;

    const qty = parseFloat(editQty.value) || 0;
    const rate = parseFloat(editRate.value) || 0;
    const unit = editUnit ? editUnit.value : 'KG';
    const tot = (qty * rate).toFixed(2);

    editTotal.value = tot;
    editReceived.value = tot;
    if (editCalcDisplay) {
        editCalcDisplay.textContent = `${qty.toFixed(2)} ${unit} × ₹${rate.toFixed(2)}/${unit} = ₹${tot}`;
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // Quick search filters
    const filterBatches = document.getElementById('filterBatchesInput');
    if (filterBatches) {
        filterBatches.addEventListener('input', function () {
            const q = this.value.toLowerCase();
            document.querySelectorAll('#batchesTable tbody tr').forEach(tr => {
                tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });
    }

    const filterSales = document.getElementById('filterSalesInput');
    if (filterSales) {
        filterSales.addEventListener('input', function () {
            const q = this.value.toLowerCase();
            document.querySelectorAll('#salesTable tbody tr').forEach(tr => {
                tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });
    }

    // Modal scrap calculation logic matching Image 2
    const batchSelect = document.getElementById('scrapStitchingBatch');
    const chipDiv = document.getElementById('scrapBatchChip');
    const chipText = document.getElementById('scrapBatchChipText');
    const infoBox = document.getElementById('scrapBatchInfoBox');
    const infoReceived = document.getElementById('scrapInfoReceived');
    const infoStitched = document.getElementById('scrapInfoStitched');
    const infoWeight = document.getElementById('scrapInfoWeight');
    const infoSold = document.getElementById('scrapInfoSold');

    const unitSelect = document.getElementById('scrapUnitType');
    const lblUnit = document.getElementById('lblScrapUnit');
    const inputQty = document.getElementById('scrapQuantity');
    const inputRate = document.getElementById('scrapSellingRate');
    const inputTotal = document.getElementById('scrapTotalPrice');
    const inputReceived = document.getElementById('scrapAmountReceived');
    const calcDisplay = document.getElementById('scrapCalcDisplay');
    let pricingMode = null;

    function clearScrapPricing() {
        if (inputTotal) inputTotal.value = '';
        if (inputReceived) inputReceived.value = '';
        if (calcDisplay) calcDisplay.textContent = 'Enter a selling rate or total sale price to calculate.';
    }

    const batchMenu = document.getElementById('scrapBatchDropdownMenu');
    const batchBtn = document.getElementById('scrapBatchDropdownBtn');
    const syncScrapBatchSelection = function () {
        if (!batchMenu || !batchBtn) return;
        const checked = Array.from(batchMenu.querySelectorAll('.scrap-batch-cb:checked'));
        if (!checked.length) {
            batchBtn.textContent = '-- Select Completed / In-Progress Stitching Batch --';
            if (chipDiv) chipDiv.style.display = 'none';
            if (infoBox) infoBox.style.display = 'none';
            pricingMode = null;
            if (inputRate) inputRate.value = '';
            clearScrapPricing();
            return;
        }
        const labels = checked.map(cb => cb.dataset.batch || cb.dataset.name);
        batchBtn.textContent = labels.join(', ');
        let totalCut = 0, totalStitched = 0, totalWeight = 0, totalSold = 0;
        checked.forEach(cb => {
            totalCut += parseFloat(cb.dataset.cut || '0');
            totalStitched += parseFloat(cb.dataset.stitched || '0');
            totalWeight += parseFloat(cb.dataset.weight || '0');
            totalSold += parseFloat(cb.dataset.sold || '0');
        });
        if (chipText) chipText.textContent = labels.join(', ');
        if (chipDiv) chipDiv.style.display = 'inline-block';
        if (infoReceived) infoReceived.textContent = totalCut + ' pcs';
        if (infoStitched) infoStitched.textContent = totalStitched + ' pcs';
        if (infoWeight) infoWeight.textContent = totalWeight.toFixed(2) + ' kg';
        if (infoSold) infoSold.textContent = totalSold.toFixed(2) + ' kg';
        if (infoBox) infoBox.style.display = 'block';
    };
    if (batchMenu) {
        batchMenu.addEventListener('change', syncScrapBatchSelection);
        document.getElementById('scrapBatchSearchInput')?.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            batchMenu.querySelectorAll('.scrap-batch-opt-item').forEach(item => {
                item.classList.toggle('d-none', q !== '' && !item.textContent.toLowerCase().includes(q));
            });
        });
        document.getElementById('scrapBatchSelectAllBtn')?.addEventListener('click', function () {
            batchMenu.querySelectorAll('.scrap-batch-opt-item:not(.d-none) .scrap-batch-cb').forEach(cb => { cb.checked = true; });
            syncScrapBatchSelection();
        });
        document.getElementById('scrapBatchClearAllBtn')?.addEventListener('click', function () {
            batchMenu.querySelectorAll('.scrap-batch-cb').forEach(cb => { cb.checked = false; });
            syncScrapBatchSelection();
        });
    }

    const catMenu = document.getElementById('scrapWasteCatDropdownMenu');
    const catBtn = document.getElementById('scrapWasteCatDropdownBtn');
    const syncScrapWasteCat = function () {
        if (!catMenu || !catBtn) return;
        const checked = Array.from(catMenu.querySelectorAll('.scrap-cat-cb:checked')).map(cb => cb.value);
        catBtn.textContent = checked.length ? checked.join(', ') : '-- Select Waste Category --';
    };
    if (catMenu) {
        catMenu.addEventListener('change', syncScrapWasteCat);
        document.getElementById('scrapWasteCatSearchInput')?.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            catMenu.querySelectorAll('.scrap-cat-opt-item').forEach(item => {
                item.classList.toggle('d-none', q !== '' && !item.textContent.toLowerCase().includes(q));
            });
        });
        document.getElementById('scrapWasteCatSelectAllBtn')?.addEventListener('click', function () {
            catMenu.querySelectorAll('.scrap-cat-opt-item:not(.d-none) .scrap-cat-cb').forEach(cb => { cb.checked = true; });
            syncScrapWasteCat();
        });
        document.getElementById('scrapWasteCatClearAllBtn')?.addEventListener('click', function () {
            catMenu.querySelectorAll('.scrap-cat-cb').forEach(cb => { cb.checked = false; });
            syncScrapWasteCat();
        });
        syncScrapWasteCat();
    }

    document.getElementById('formSellStitchingWastage')?.addEventListener('submit', function (e) {
        if (batchMenu && batchMenu.querySelectorAll('.scrap-batch-cb:checked').length === 0) {
            e.preventDefault();
            alert('Please select at least one Stitching Module Batch / Program.');
            return;
        }
        if (catMenu && catMenu.querySelectorAll('.scrap-cat-cb:checked').length === 0) {
            e.preventDefault();
            alert('Please select at least one Stitching Waste Category.');
        }
    });

    if (false && batchSelect) {
        batchSelect.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (!opt || !this.value) {
                if (chipDiv) chipDiv.style.display = 'none';
                if (infoBox) infoBox.style.display = 'none';
                pricingMode = null;
                if (inputRate) inputRate.value = '';
                clearScrapPricing();
                return;
            }

            const name = opt.dataset.name;
            const batch = opt.dataset.batch;
            const cut = opt.dataset.cut;
            const stitched = opt.dataset.stitched;
            const weight = parseFloat(opt.dataset.weight || 0).toFixed(2);
            const sold = parseFloat(opt.dataset.sold || 0).toFixed(2);

            if (chipDiv) {
                chipDiv.style.display = 'inline-flex';
                chipText.textContent = `${batch} - ${name} (Cut: ${cut} pcs | Stitched: ${stitched} pcs)`;
            }

            if (infoBox) {
                infoBox.style.display = 'block';
                infoReceived.textContent = `${cut} pcs`;
                infoStitched.textContent = `${stitched} pcs`;
                infoWeight.textContent = `${weight} kg`;
                infoSold.textContent = `${sold} kg`;
            }

            pricingMode = null;
            if (inputRate) inputRate.value = '';
            clearScrapPricing();
        });
    }

    if (unitSelect) {
        unitSelect.addEventListener('change', function () {
            if (lblUnit) lblUnit.textContent = this.value;
            updateCalculation();
        });
    }

    function updateCalculation() {
        if (!inputQty || !inputRate || !inputTotal) return;
        const qty = parseFloat(inputQty.value) || 0;
        const rate = parseFloat(inputRate.value) || 0;
        const unit = unitSelect ? unitSelect.value : 'KG';

        if (pricingMode === 'rate' && inputRate.value.trim()) {
            const tot = (qty * rate).toFixed(2);
            inputTotal.value = tot;
            if (inputReceived) inputReceived.value = tot;
            if (calcDisplay) calcDisplay.textContent = `${qty.toFixed(2)} ${unit} × ₹${rate.toFixed(2)}/${unit} = ₹${tot}`;
            return;
        }

        if (pricingMode === 'total' && inputTotal.value.trim()) {
            const total = parseFloat(inputTotal.value) || 0;
            if (inputReceived) inputReceived.value = total.toFixed(2);
            if (calcDisplay) calcDisplay.textContent = `Custom Sale Total: ₹${total.toFixed(2)}`;
            return;
        }

        clearScrapPricing();
    }

    if (inputQty) inputQty.addEventListener('input', updateCalculation);
    if (inputRate) {
        inputRate.addEventListener('input', function () {
            pricingMode = inputRate.value.trim()
                ? 'rate'
                : (inputTotal?.value.trim() ? 'total' : null);
            updateCalculation();
        });
    }

    if (inputTotal) {
        inputTotal.addEventListener('input', function () {
            pricingMode = this.value.trim()
                ? 'total'
                : (inputRate?.value.trim() ? 'rate' : null);
            updateCalculation();
        });
    }

    // Form validation for 10-digit phone on Create
    const formSell = document.getElementById('formSellStitchingWastage');
    if (formSell) {
        formSell.addEventListener('submit', function (e) {
            const phone = document.getElementById('buyerPhone').value.trim();
            const cleanPhone = phone.replace(/[^0-9]/g, '');
            if (cleanPhone.length !== 10) {
                e.preventDefault();
                alert('Buyer Phone number must be exactly 10 numeric digits (e.g. 9876543210).');
                document.getElementById('buyerPhone').focus();
            }
        });
    }

    // Edit modal listeners
    const editUnit = document.getElementById('edit_unit_type');
    const editLblUnit = document.getElementById('edit_lbl_unit');
    const editQty = document.getElementById('edit_quantity');
    const editRate = document.getElementById('edit_selling_rate');
    const editTotal = document.getElementById('edit_total_price');
    const editReceived = document.getElementById('edit_amount_received');

    if (editUnit) {
        editUnit.addEventListener('change', function () {
            if (editLblUnit) editLblUnit.textContent = this.value;
            updateEditCalculation();
        });
    }

    if (editQty) editQty.addEventListener('input', updateEditCalculation);
    if (editRate) editRate.addEventListener('input', updateEditCalculation);

    if (editTotal) {
        editTotal.addEventListener('input', function () {
            const tot = parseFloat(this.value) || 0;
            if (editReceived) editReceived.value = tot.toFixed(2);
            const editCalcDisplay = document.getElementById('edit_calc_display');
            if (editCalcDisplay) editCalcDisplay.textContent = `Custom Sale Total: ₹${tot.toFixed(2)}`;
        });
    }

    const formEdit = document.getElementById('formEditStitchingWastage');
    if (formEdit) {
        formEdit.addEventListener('submit', function (e) {
            const phone = document.getElementById('edit_buyer_phone').value.trim();
            const cleanPhone = phone.replace(/[^0-9]/g, '');
            if (cleanPhone.length !== 10) {
                e.preventDefault();
                alert('Buyer Phone number must be exactly 10 numeric digits (e.g. 9876543210).');
                document.getElementById('edit_buyer_phone').focus();
            }
        });
    }
});
</script>
<?php include __DIR__ . '/partials/stitching_label_print_js.php'; ?>
