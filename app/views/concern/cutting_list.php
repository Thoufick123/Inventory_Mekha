<?php
/**
 * View: Fabric Cutting & Wastage Tracking + Wastage Selling Register
 * Location: inventory_mekha/app/views/concern/cutting_list.php
 * Matches Image 3 (Cutting Wastage Selling Modal & Registry)
 */
?>
<style>
.cutting-table-format {
    border-collapse: collapse;
    font-size: 0.84rem;
}
.cutting-table-format thead th {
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
.cutting-table-format tbody td {
    padding: 0.55rem 0.75rem;
    border-color: #e2e8f0 !important;
    vertical-align: middle;
    white-space: nowrap;
}
.cutting-table-format tbody tr:hover {
    background-color: #f8fafc;
}
</style>
<div class="container-fluid px-4 py-3">

    <?php
    $eligibleOutwardBatches = array_values(array_filter(
        $batches ?? [],
        static fn($b) => empty($b['outward_id'])
            && (
                (!empty($b['inward_source_outward_id']) && !empty($b['has_completed_stitching']))
                || (empty($b['inward_source_outward_id']) && empty($b['has_any_stitching']))
            )
    ));
    $outwardedBatches = array_values(array_filter(
        $batches ?? [],
        static fn($b) => !empty($b['outward_id'])
    ));
    ?>

    <!-- TOP BAR: TABS & ACTIONS -->
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3 border-bottom pb-2 flex-wrap flex-xxl-nowrap">
        <ul class="nav nav-pills bg-light p-1 rounded-3 border gap-1 mb-0 flex-nowrap">
            <li class="nav-item">
                <a class="nav-link py-1.5 px-2.5 rounded-2 small text-nowrap <?= ($activeTab !== 'wastage' && $activeTab !== 'outward') ? 'active shadow-sm' : 'text-secondary' ?> fw-semibold d-inline-flex align-items-center gap-1.5" 
                   href="<?= \App\Core\Controller::url('/production/cutting?tab=batches') ?>">
                    <i class="bi bi-collection"></i> Cutting Batches
                    <span class="badge bg-white text-dark border ms-1"><?= count($batches) ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link py-1.5 px-2.5 rounded-2 small text-nowrap <?= $activeTab === 'wastage' ? 'active shadow-sm' : 'text-secondary' ?> fw-semibold d-inline-flex align-items-center gap-1.5" 
                   href="<?= \App\Core\Controller::url('/production/cutting?tab=wastage') ?>">
                    <i class="bi bi-cash-stack"></i> Wastage &amp; Scrap
                    <span class="badge bg-white text-dark border ms-1"><?= count($scrapSales) ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link py-1.5 px-2.5 rounded-2 small text-nowrap <?= $activeTab === 'outward' ? 'active shadow-sm' : 'text-secondary' ?> fw-semibold d-inline-flex align-items-center gap-1.5" 
                   href="<?= \App\Core\Controller::url('/production/cutting?tab=outward') ?>">
                    <i class="bi bi-send"></i> Cutting Outward
                    <span class="badge bg-white text-dark border ms-1"><?= count($outwardedBatches) ?></span>
                </a>
            </li>
        </ul>

        <div class="d-flex align-items-center gap-2 flex-nowrap">
            <?php if (\App\Core\Auth::can('cutting_wastage', 'add')): ?>
            <a href="<?= \App\Core\Controller::url('/production/cutting?tab=outward') ?>"
               class="btn btn-sm btn-success shadow-xs d-inline-flex align-items-center gap-1.5 fw-semibold text-nowrap py-1.5 px-2.5">
                <i class="bi bi-send"></i> Cutting Outward
            </a>
            <button class="btn btn-sm btn-outline-danger shadow-xs d-inline-flex align-items-center gap-1.5 fw-semibold text-nowrap py-1.5 px-2.5" 
                    data-bs-toggle="modal" data-bs-target="#modalSellWastage">
                <i class="bi bi-recycle"></i> Record Scrap Sale
            </button>
            <a href="<?= \App\Core\Controller::url('/production/cutting/create') ?>" 
               class="btn btn-sm btn-primary shadow-xs d-inline-flex align-items-center gap-1.5 fw-semibold text-nowrap py-1.5 px-2.5">
                <i class="bi bi-plus-circle"></i> New Cutting Batch
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Export Toolbar Card -->
    <?php
    $exportTitle = 'Export Fabric Cutting & Material Wastage (Excel, PDF, CSV)';
    $exportSubtitle = 'Download production cutting batches, consumed fabric weights, cut pieces output & scrap records';
    $exportUrl = \App\Core\Controller::url('/production/cutting/export');
    $currentModule = 'cutting_wastage';
    $prefix = 'cut_exp';
    include dirname(__DIR__) . '/partials/export_card.php';
    ?>

    <?php if ($activeTab === 'outward'): ?>
        <!-- ========================================== -->
        <!-- TAB 3: CUTTING OUTWARD TO CONCERN -->
        <!-- ========================================== -->
        <?php if (\App\Core\Auth::can('cutting_wastage', 'add')): ?>
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-send text-success"></i> Dispatch Cutting Batch to Outward
                </h6>
                <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <?= count($eligibleOutwardBatches) ?> Available to Outward
                </span>
            </div>
            <div class="card-body p-4">
                <?php if (empty($eligibleOutwardBatches)): ?>
                    <div class="alert alert-light border text-muted mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-info-circle text-primary fs-5"></i>
                        <span>No cutting batches are currently eligible. Received batches become available after their stitching process is completed.</span>
                    </div>
                <?php else: ?>
                    <form action="<?= \App\Core\Controller::url('/production/cutting/outward') ?>" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label for="cuttingOutwardScanner" class="form-label small fw-bold text-dark">Scan Batch Number</label>
                                <input type="text" id="cuttingOutwardScanner" class="form-control" autocomplete="off" placeholder="Scan or enter batch number">
                                <div id="cuttingOutwardScanFeedback" class="form-text" aria-live="polite">Scans match an eligible batch number or log number.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-dark">Select Cutting Batch <span class="text-danger">*</span></label>
                                <select name="cutting_id" id="cuttingOutwardBatchSelect" class="form-select" required>
                                    <option value="">-- Select Cutting Batch --</option>
                                    <?php foreach ($eligibleOutwardBatches as $eb):
                                        $ebNo = $eb['batch_no'] ?: $eb['log_no'];
                                        $ebLogNo = $eb['log_no'] ?? '';
                                        $ebPcs = (int)($eb['cut_pieces'] ?: $eb['total_cut_pieces_sum'] ?? 0);
                                        $ebName = $eb['cutting_name'] ?: ($eb['program_name'] ?: 'Lot #' . $eb['id']);
                                    ?>
                                        <option value="<?= (int)$eb['id'] ?>"
                                                data-batch-no="<?= htmlspecialchars($ebNo) ?>"
                                                data-log-no="<?= htmlspecialchars($ebLogNo) ?>">
                                            <?= htmlspecialchars($ebNo) ?> — <?= htmlspecialchars($ebName) ?> (<?= $ebPcs ?> pcs)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-dark">Destination Concern <span class="text-danger">*</span></label>
                                <select name="destination_concern_id" class="form-select" required>
                                    <option value="">-- Select Destination Concern --</option>
                                    <?php foreach ($concerns ?? [] as $con): ?>
                                        <option value="<?= (int)$con['id'] ?>"><?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-muted">Vehicle Number (Optional)</label>
                                <input type="text" name="vehicle_number" class="form-control form-control-sm" placeholder="Optional">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-muted">Driver Name</label>
                                <input type="text" name="driver_name" class="form-control form-control-sm" placeholder="Optional">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-muted">Notes</label>
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional dispatch remarks">
                            </div>
                            <div class="col-12 d-flex justify-content-end">
                                <button type="submit" class="btn btn-success fw-semibold shadow-sm">
                                    <i class="bi bi-send me-1"></i> Put in Outward
                                </button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Outwarded Cutting Batches History -->
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-truck text-primary"></i> Cutting Outward Register
                </h6>
                <span class="badge bg-light text-dark border"><?= count($outwardedBatches) ?> Outwarded</span>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover align-middle mb-0 cutting-table-format">
                    <thead>
                        <tr>
                            <th class="ps-4">Outward No</th>
                            <th>Cutting Batch</th>
                            <th>Cutting Name</th>
                            <th>Cut Pieces</th>
                            <th>Destination Concern</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th class="text-center pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($outwardedBatches)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="bi bi-send fs-2 d-block mb-2 opacity-25"></i>
                                    No cutting batches have been outwarded yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($outwardedBatches as $ob):
                                $obNo = $ob['batch_no'] ?: $ob['log_no'];
                                $obPcs = (int)($ob['cut_pieces'] ?: $ob['total_cut_pieces_sum'] ?? 0);
                                $canManageOutward = strtolower((string)($ob['outward_record_status'] ?? '')) !== 'received'
                                    && empty($ob['outward_received_at'])
                                    && strtoupper((string)($ob['outward_status'] ?? '')) !== 'RECEIVED';
                            ?>
                                <tr>
                                    <td class="ps-4 font-monospace fw-bold text-primary"><?= htmlspecialchars($ob['outward_no'] ?: ('OUT #' . $ob['outward_id'])) ?></td>
                                    <td><span class="badge bg-primary-subtle text-primary font-monospace"><?= htmlspecialchars($obNo) ?></span></td>
                                    <td class="fw-semibold text-dark"><?= htmlspecialchars($ob['cutting_name'] ?: ('Lot #' . $ob['id'])) ?></td>
                                    <td><span class="badge bg-success-subtle text-success fw-bold"><?= $obPcs ?> pcs</span></td>
                                    <td class="fw-semibold text-dark">
                                        <?= htmlspecialchars($ob['destination_concern_name'] ?: 'Concern #' . (int)$ob['destination_concern_id']) ?>
                                        <?php if (!empty($ob['destination_concern_code'])): ?>
                                            <span class="text-muted small">(<?= htmlspecialchars($ob['destination_concern_code']) ?>)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (strtoupper((string)($ob['outward_status'] ?? '')) === 'RECEIVED'): ?>
                                            <span class="badge bg-success text-white">Received in Concern</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Dispatched (In Transit)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small text-muted"><?= !empty($ob['outward_date']) ? date('d M Y', strtotime($ob['outward_date'])) : date('d M Y', strtotime($ob['created_at'])) ?></td>
                                    <td class="text-center pe-4">
                                        <div class="btn-group btn-group-sm flex-nowrap">
                                            <?php if (\App\Core\Auth::can('cutting_wastage', 'view')): ?>
                                            <button type="button" class="btn btn-outline-secondary" title="View Outward Details"
                                                    data-bs-toggle="modal" data-bs-target="#modalViewCuttingOutward"
                                                    data-outward-no="<?= htmlspecialchars($ob['outward_no'] ?? '') ?>"
                                                    data-batch-no="<?= htmlspecialchars($obNo) ?>"
                                                    data-cutting-name="<?= htmlspecialchars($ob['cutting_name'] ?: ('Lot #' . $ob['id'])) ?>"
                                                    data-pieces="<?= $obPcs ?>"
                                                    data-destination="<?= htmlspecialchars($ob['destination_concern_name'] ?: 'Concern #' . (int)$ob['destination_concern_id']) ?>"
                                                    data-status="<?= htmlspecialchars(strtoupper((string)($ob['outward_record_status'] ?? $ob['outward_status'] ?? 'DISPATCHED'))) ?>"
                                                    data-date="<?= htmlspecialchars(!empty($ob['outward_date']) ? date('d M Y', strtotime($ob['outward_date'])) : date('d M Y', strtotime($ob['created_at']))) ?>"
                                                    data-vehicle="<?= htmlspecialchars($ob['outward_vehicle_number'] ?? '') ?>"
                                                    data-driver="<?= htmlspecialchars($ob['outward_driver_name'] ?? '') ?>"
                                                    data-notes="<?= htmlspecialchars($ob['outward_notes'] ?? '') ?>">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if ($canManageOutward && \App\Core\Auth::can('cutting_wastage', 'edit')): ?>
                                            <button type="button" class="btn btn-outline-primary" title="Edit Dispatch Details"
                                                    data-bs-toggle="modal" data-bs-target="#modalEditCuttingOutward"
                                                    data-outward-id="<?= (int)$ob['outward_id'] ?>"
                                                    data-vehicle="<?= htmlspecialchars($ob['outward_vehicle_number'] ?? '') ?>"
                                                    data-driver="<?= htmlspecialchars($ob['outward_driver_name'] ?? '') ?>"
                                                    data-notes="<?= htmlspecialchars($ob['outward_notes'] ?? '') ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if ($canManageOutward && \App\Core\Auth::can('cutting_wastage', 'delete')): ?>
                                            <button type="button" class="btn btn-outline-danger" title="Cancel Unreceived Outward"
                                                    data-bs-toggle="modal" data-bs-target="#modalDeleteCuttingOutward"
                                                    data-outward-id="<?= (int)$ob['outward_id'] ?>"
                                                    data-batch-no="<?= htmlspecialchars($obNo) ?>">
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

    <?php elseif ($activeTab === 'wastage'): ?>
        <!-- ========================================== -->
        <!-- TAB 2: WASTAGE SELLING & SCRAP SALES (IMAGE 3) -->
        <!-- ========================================== -->
        
        <!-- Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Total Wastage Generated</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-dark"><?= number_format($totalWastageGen, 2) ?> kg</span>
                        <span class="badge bg-danger-subtle text-danger rounded-pill p-2"><i class="bi bi-trash3 fs-6"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Total Wastage Sold</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-info"><?= number_format($totalWastageSold, 2) ?> kg</span>
                        <span class="badge bg-info-subtle text-info rounded-pill p-2"><i class="bi bi-check2-all fs-6"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Available Scrap to Sell</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-success"><?= number_format($availableWastage, 2) ?> kg</span>
                        <span class="badge bg-success-subtle text-success rounded-pill p-2"><i class="bi bi-recycle fs-6"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Total Scrap Revenue</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-success font-monospace">₹<?= number_format($totalScrapRevenue, 2) ?></span>
                        <span class="badge bg-success-subtle text-success rounded-pill p-2"><i class="bi bi-currency-rupee fs-6"></i></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Scrap Sales History Table -->
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-clock-history text-primary"></i> Wastage Scrap Sales History
                </h6>
                <?php if (\App\Core\Auth::can('cutting_wastage', 'add')): ?>
                <button class="btn btn-sm btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#modalSellWastage">
                    <i class="bi bi-plus-circle me-1"></i> New Scrap Sale
                </button>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover align-middle mb-0 cutting-table-format">
                    <thead>
                        <tr>
                            <th>Sale No</th>
                            <th>Cutting Batch &amp; Program</th>
                            <th>Buyer Details</th>
                            <th>Wastage Category</th>
                            <th class="text-end">Sold Weight</th>
                            <th class="text-end">Rate (₹/kg)</th>
                            <th class="text-end">Total Price</th>
                            <th class="text-end">Received</th>
                            <th>Date</th>
                            <th class="text-center" style="width: 120px;">ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($scrapSales)): ?>
                            <tr>
                                <td colspan="10" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary"></i>
                                    No scrap sales recorded yet. Click <strong>"Record Scrap Sale"</strong> to sell accumulated cutting wastage.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($scrapSales as $s):
                                $batchTitle = ($s['batch_no'] ?? '') . ' — ' . ($s['cutting_name'] ?? '') . ' (' . ($s['program_no'] ?? '-') . ')';
                                $buyerTitle = ($s['buyer_name'] ?? '') . (!empty($s['buyer_phone']) ? ' | ' . $s['buyer_phone'] : '') . (!empty($s['buyer_company']) ? ' • ' . $s['buyer_company'] : '');
                            ?>
                                <tr>
                                    <td class="font-monospace fw-bold text-dark">
                                        <?= htmlspecialchars($s['sale_no']) ?>
                                    </td>
                                    <td>
                                        <div class="text-truncate" style="max-width: 210px;" title="<?= htmlspecialchars($batchTitle) ?>">
                                            <span class="fw-semibold text-dark"><?= htmlspecialchars($s['batch_no']) ?></span>
                                            <span class="text-muted small ms-1">• <?= htmlspecialchars($s['cutting_name']) ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($buyerTitle) ?>">
                                            <span class="fw-semibold text-dark"><?= htmlspecialchars($s['buyer_name']) ?></span>
                                            <?php if (!empty($s['buyer_phone'])): ?>
                                                <span class="text-muted small ms-1">(<?= htmlspecialchars($s['buyer_phone']) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($s['wastage_category']) ?>">
                                            <span class="badge bg-light text-secondary border"><?= htmlspecialchars($s['wastage_category']) ?></span>
                                        </div>
                                    </td>
                                    <td class="text-end fw-bold text-danger">
                                        <?= number_format($s['wastage_weight'], 2) ?> kg
                                    </td>
                                    <td class="text-end font-monospace">
                                        ₹<?= number_format($s['selling_rate'], 2) ?>
                                    </td>
                                    <td class="text-end fw-bold text-success font-monospace">
                                        ₹<?= number_format($s['total_price'], 2) ?>
                                    </td>
                                    <td class="text-end font-monospace">
                                        <span class="badge <?= (float)$s['amount_received'] >= (float)$s['total_price'] ? 'bg-success' : 'bg-warning text-dark' ?>">
                                            ₹<?= number_format($s['amount_received'], 2) ?>
                                        </span>
                                    </td>
                                    <td class="text-muted font-monospace small">
                                        <?= date('d M Y', strtotime($s['sale_date'])) ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm flex-nowrap">
                                            <?php if (\App\Core\Auth::can('cutting_wastage', 'view')): ?>
                                            <button type="button" class="btn btn-outline-info" title="View Details"
                                                    onclick="showScrapSaleDetails(<?= $s['id'] ?>)">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Auth::can('cutting_wastage', 'edit')): ?>
                                            <button type="button" class="btn btn-outline-primary" title="Edit Scrap Sale"
                                                    onclick='openEditScrapSaleModal(<?= json_encode($s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Auth::can('cutting_wastage', 'delete')): ?>
                                            <button type="button" class="btn btn-outline-danger" title="Delete Scrap Sale"
                                                    onclick="confirmDeleteScrapSale(<?= $s['id'] ?>, '<?= htmlspecialchars(addslashes($s['sale_no'])) ?>', '<?= number_format($s['total_price'], 2) ?>')">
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

    <?php else: ?>
        <!-- ========================================== -->
        <!-- TAB 1: CUTTING BATCHES REGISTER -->
        <!-- ========================================== -->
        <?php
        $totalCutPiecesAll = 0;
        $totalConsumedKg = 0.00;
        $totalVariantsAll = 0;
        foreach ($batches ?? [] as $bRow) {
            $totalCutPiecesAll += (int)($bRow['cut_pieces'] ?? 0);
            $totalConsumedKg += (float)($bRow['consumed_qty'] ?? 0);
            $totalVariantsAll += (int)($bRow['variant_count'] ?? 0);
        }
        ?>
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Total Cutting Batches</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-dark"><?= count($batches) ?> <span class="fs-6 fw-normal text-muted">Batches</span></span>
                        <span class="badge bg-primary-subtle text-primary rounded-pill p-2"><i class="bi bi-collection fs-6"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Total Cut Items</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-success"><?= number_format($totalCutPiecesAll) ?> <span class="fs-6 fw-normal text-muted">pcs (<?= $totalVariantsAll ?> var)</span></span>
                        <span class="badge bg-success-subtle text-success rounded-pill p-2"><i class="bi bi-scissors fs-6"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Total Consumed Fabric</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-info"><?= number_format($totalConsumedKg, 2) ?> <span class="fs-6 fw-normal text-muted">kg</span></span>
                        <span class="badge bg-info-subtle text-info rounded-pill p-2"><i class="bi bi-layers fs-6"></i></span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <small class="text-muted d-block small mb-1">Total Wastage</small>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5 text-danger"><?= number_format($totalWastageGen, 2) ?> <span class="fs-6 fw-normal text-muted">kg</span></span>
                        <span class="badge bg-danger-subtle text-danger rounded-pill p-2"><i class="bi bi-trash3 fs-6"></i></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-scissors text-primary"></i> Production Cutting Lots Register
                </h6>
                <span class="badge bg-light text-dark border"><?= count($batches) ?> Batches</span>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover align-middle mb-0 cutting-table-format">
                    <thead>
                        <tr>
                            <th>Batch No</th>
                            <th>Cutting Name &amp; Program</th>
                            <th>Master / Operator</th>
                            <th class="text-end">Consumed Fabric</th>
                            <th class="text-end">Cut Output</th>
                            <th class="text-end">Wastage (kg / %)</th>
                            <th class="text-end">Fabric Cost / Pc</th>
                            <th>Created Date</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($batches)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="bi bi-scissors fs-2 d-block mb-2 text-secondary"></i>
                                    No cutting batches found. Click <strong>"New Cutting Batch"</strong> to create a production cutting lot.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($batches as $b): 
                                $bNo = $b['batch_no'] ?: $b['log_no'];
                                $canOutwardBatch = empty($b['outward_id'])
                                    && (empty($b['inward_source_outward_id']) || !empty($b['has_completed_stitching']));
                                $availScrap = max(0.00, (float)$b['wastage_qty'] - (float)$b['sold_wastage_qty']);
                                $catLabels = [];
                                if (!empty($b['catalogs'])) {
                                    foreach ($b['catalogs'] as $catItem) {
                                        $catLabels[] = (!empty($catItem['style_code']) ? '[' . $catItem['style_code'] . '] ' : '') . $catItem['name'];
                                    }
                                } elseif (!empty($b['catalog_name'])) {
                                    $catLabels[] = ($b['catalog_code'] ? '[' . $b['catalog_code'] . '] ' : '') . $b['catalog_name'];
                                }
                                $progLabel = trim(($b['program_no'] ?? 'Unscheduled') . (!empty($b['program_name']) ? ' • ' . $b['program_name'] : ''));
                                $fullDescTitle = ($b['cutting_name'] ?: 'Lot #' . $b['id']) . ' | ' . $progLabel . (!empty($catLabels) ? ' | ' . implode(', ', $catLabels) : '');
                            ?>
                                <tr>
                                    <td class="font-monospace fw-bold text-primary">
                                        <?= htmlspecialchars($bNo) ?>
                                    </td>
                                    <td>
                                        <div class="text-truncate" style="max-width: 240px;" title="<?= htmlspecialchars($fullDescTitle) ?>">
                                            <span class="fw-semibold text-dark"><?= htmlspecialchars($b['cutting_name'] ?: 'Lot #' . $b['id']) ?></span>
                                            <span class="text-muted small ms-1">• <?= htmlspecialchars($b['program_no'] ?? 'Unscheduled') ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="text-secondary"><?= htmlspecialchars($b['master_name'] ?: 'Not Assigned') ?></span>
                                    </td>
                                    <td class="text-end" title="Val: ₹<?= number_format($b['total_roll_price'], 2) ?>">
                                        <span class="fw-semibold text-dark"><?= number_format($b['consumed_qty'], 2) ?> kg</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold">
                                            <?= number_format($b['cut_pieces']) ?> pcs
                                        </span>
                                        <span class="text-muted small ms-1">(<?= (int)$b['variant_count'] ?>)</span>
                                    </td>
                                    <td class="text-end" title="<?= $availScrap > 0.01 ? number_format($availScrap, 2) . ' kg avail' : '' ?>">
                                        <span class="fw-semibold text-danger"><?= number_format($b['wastage_qty'], 2) ?> kg</span>
                                        <span class="text-muted small">(<?= number_format($b['wastage_percent'], 1) ?>%)</span>
                                    </td>
                                    <td class="text-end fw-bold font-monospace text-primary">
                                        ₹<?= number_format($b['fabric_cost_per_piece'], 2) ?>
                                    </td>
                                    <td class="text-muted font-monospace small">
                                        <?= date('d M Y', strtotime($b['created_at'])) ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm flex-nowrap">
                                            <?php if (\App\Core\Auth::can('cutting_wastage', 'view')): ?>
                                            <a href="<?= \App\Core\Controller::url('/production/cutting/view?id=' . $b['id']) ?>" 
                                               class="btn btn-outline-secondary" title="View Details">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Auth::can('cutting_wastage', 'edit')): ?>
                                            <a href="<?= \App\Core\Controller::url('/production/cutting/edit?id=' . $b['id']) ?>" 
                                               class="btn btn-outline-primary" title="Edit Cutting Batch">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <?php endif; ?>
                                            <?php if ($canOutwardBatch && \App\Core\Auth::can('cutting_wastage', 'add')): ?>
                                                <button type="button" class="btn btn-outline-success text-nowrap" title="Cutting Outward to Concern"
                                                        onclick="openCuttingOutwardModal(<?= (int)$b['id'] ?>, '<?= htmlspecialchars(addslashes($bNo)) ?>', '<?= htmlspecialchars(addslashes($b['cutting_name'] ?: ('Lot #' . $b['id']))) ?>', <?= (int)($b['cut_pieces'] ?? 0) ?>)">
                                                    <i class="bi bi-send"></i> Outward
                                                </button>
                                            <?php elseif (!empty($b['outward_id'])): ?>
                                                <span class="btn btn-sm btn-success disabled text-nowrap" title="Already Outwarded"><i class="bi bi-check2"></i> Outwarded</span>
                                            <?php elseif (!empty($b['inward_source_outward_id'])): ?>
                                                <span class="btn btn-sm btn-outline-secondary disabled text-nowrap" title="Complete stitching before outward"><i class="bi bi-hourglass-split"></i> Stitching Required</span>
                                            <?php endif; ?>
                                            <?php if ($availScrap > 0.01 && \App\Core\Auth::can('cutting_wastage', 'add')): ?>
                                                <button type="button" class="btn btn-outline-danger btn-sell-scrap" 
                                                        data-batch-id="<?= $b['id'] ?>"
                                                        title="Sell Wastage Scrap">
                                                    <i class="bi bi-recycle"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Auth::can('cutting_wastage', 'delete')): ?>
                                            <button type="button" class="btn btn-outline-danger" title="Delete Cutting Batch"
                                                    onclick="confirmDeleteCutting(<?= $b['id'] ?>, '<?= htmlspecialchars(addslashes($bNo)) ?>', <?= (float)($b['sold_wastage_qty'] ?? 0) ?>)">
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
    <?php endif; ?>

</div>

<!-- VIEW CUTTING OUTWARD DETAILS -->
<div class="modal fade" id="modalViewCuttingOutward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold"><i class="bi bi-truck me-2 text-primary"></i>Cutting Outward Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0 small">
                    <dt class="col-5">Outward No</dt><dd class="col-7" id="viewCuttingOutwardNo">-</dd>
                    <dt class="col-5">Batch</dt><dd class="col-7" id="viewCuttingOutwardBatch">-</dd>
                    <dt class="col-5">Cutting Name</dt><dd class="col-7" id="viewCuttingOutwardName">-</dd>
                    <dt class="col-5">Cut Pieces</dt><dd class="col-7" id="viewCuttingOutwardPieces">-</dd>
                    <dt class="col-5">Destination</dt><dd class="col-7" id="viewCuttingOutwardDestination">-</dd>
                    <dt class="col-5">Status</dt><dd class="col-7" id="viewCuttingOutwardStatus">-</dd>
                    <dt class="col-5">Dispatch Date</dt><dd class="col-7" id="viewCuttingOutwardDate">-</dd>
                    <dt class="col-5">Vehicle</dt><dd class="col-7" id="viewCuttingOutwardVehicle">-</dd>
                    <dt class="col-5">Driver</dt><dd class="col-7" id="viewCuttingOutwardDriver">-</dd>
                    <dt class="col-5">Notes</dt><dd class="col-7 text-break" id="viewCuttingOutwardNotes">-</dd>
                </dl>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- EDIT CUTTING OUTWARD DISPATCH DETAILS -->
<div class="modal fade" id="modalEditCuttingOutward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/cutting/outward/update') ?>" method="POST" class="modal-content border-0 shadow-lg rounded-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
            <input type="hidden" name="outward_id" id="editCuttingOutwardId" value="">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Dispatch Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Vehicle Number (Optional)</label>
                <input type="text" name="vehicle_number" id="editCuttingOutwardVehicle" maxlength="100" class="form-control mb-3">
                <label class="form-label small fw-semibold">Driver Name</label>
                <input type="text" name="driver_name" id="editCuttingOutwardDriver" maxlength="150" class="form-control mb-3">
                <label class="form-label small fw-semibold">Notes</label>
                <textarea name="notes" id="editCuttingOutwardNotes" maxlength="5000" rows="3" class="form-control"></textarea>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- CANCEL UNRECEIVED CUTTING OUTWARD -->
<div class="modal fade" id="modalDeleteCuttingOutward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/cutting/outward/delete') ?>" method="POST" class="modal-content border-0 shadow-lg rounded-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
            <input type="hidden" name="outward_id" id="deleteCuttingOutwardId" value="">
            <div class="modal-header bg-danger text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle me-2"></i>Cancel Cutting Outward</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Cancel the unreceived outward for batch <strong id="deleteCuttingOutwardBatch">-</strong>?
                This restores the source batch so it can be dispatched again. Received outwards cannot be cancelled.
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Keep Outward</button>
                <button type="submit" class="btn btn-danger btn-sm"><i class="bi bi-trash me-1"></i>Cancel Outward</button>
            </div>
        </form>
    </div>
</div>

<?php if (\App\Core\Auth::can('cutting_wastage', 'add')): ?>
<!-- CUTTING OUTWARD TO CONCERN MODAL -->
<div class="modal fade" id="modalCuttingOutward" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/cutting/outward') ?>" method="POST" class="modal-content border-0 shadow-lg rounded-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
            <input type="hidden" name="cutting_id" id="outwardCuttingId" value="">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-send me-2"></i> Cutting Outward to Concern</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light border rounded-3 mb-3 small">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Cutting Batch:</span>
                        <strong class="font-monospace text-primary" id="outwardCuttingBatchNo">-</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Lot Name:</span>
                        <strong class="text-dark" id="outwardCuttingName">-</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Cut Pieces:</span>
                        <strong class="text-success" id="outwardCuttingPcs">0 pcs</strong>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Destination Concern <span class="text-danger">*</span></label>
                    <select name="destination_concern_id" class="form-select form-select-sm" required>
                        <option value="">-- Select Destination Concern --</option>
                        <?php foreach ($concerns ?? [] as $con): ?>
                            <option value="<?= (int)$con['id'] ?>"><?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Vehicle Number (Optional)</label>
                        <input type="text" name="vehicle_number" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Driver Name</label>
                        <input type="text" name="driver_name" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold">Notes</label>
                    <input type="text" name="notes" class="form-control form-control-sm">
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success btn-sm px-3 fw-semibold"><i class="bi bi-send me-1"></i> Dispatch Cutting Outward</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<script>
function openCuttingOutwardModal(id, batchNo, name, pcs) {
    const outwardModalEl = document.getElementById('modalCuttingOutward');
    if (!outwardModalEl) return;
    document.getElementById('outwardCuttingId').value = id;
    document.getElementById('outwardCuttingBatchNo').textContent = batchNo || '-';
    document.getElementById('outwardCuttingName').textContent = name || '-';
    document.getElementById('outwardCuttingPcs').textContent = (pcs || 0) + ' pcs';
    bootstrap.Modal.getOrCreateInstance(outwardModalEl).show();
}

const cuttingOutwardScanner = document.getElementById('cuttingOutwardScanner');
const cuttingOutwardBatchSelect = document.getElementById('cuttingOutwardBatchSelect');
const cuttingOutwardScanFeedback = document.getElementById('cuttingOutwardScanFeedback');

function selectScannedCuttingBatch() {
    if (!cuttingOutwardScanner || !cuttingOutwardBatchSelect) return false;
    const scan = cuttingOutwardScanner.value.trim().toLocaleUpperCase();
    const match = Array.from(cuttingOutwardBatchSelect.options).find(option =>
        option.value && [option.dataset.batchNo, option.dataset.logNo]
            .some(value => value && value.trim().toLocaleUpperCase() === scan)
    );
    if (!match) {
        cuttingOutwardBatchSelect.value = '';
        cuttingOutwardScanFeedback.textContent = 'No eligible cutting batch matches that scan.';
        cuttingOutwardScanFeedback.className = 'form-text text-danger';
        return false;
    }
    cuttingOutwardBatchSelect.value = match.value;
    cuttingOutwardScanFeedback.textContent = 'Batch selected: ' + match.dataset.batchNo;
    cuttingOutwardScanFeedback.className = 'form-text text-success';
    return true;
}

cuttingOutwardScanner?.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
        event.preventDefault();
        selectScannedCuttingBatch();
    }
});

cuttingOutwardScanner?.addEventListener('change', selectScannedCuttingBatch);

document.getElementById('modalViewCuttingOutward')?.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    const fields = {
        viewCuttingOutwardNo: button.dataset.outwardNo,
        viewCuttingOutwardBatch: button.dataset.batchNo,
        viewCuttingOutwardName: button.dataset.cuttingName,
        viewCuttingOutwardPieces: button.dataset.pieces + ' pcs',
        viewCuttingOutwardDestination: button.dataset.destination,
        viewCuttingOutwardStatus: button.dataset.status,
        viewCuttingOutwardDate: button.dataset.date,
        viewCuttingOutwardVehicle: button.dataset.vehicle,
        viewCuttingOutwardDriver: button.dataset.driver,
        viewCuttingOutwardNotes: button.dataset.notes
    };
    Object.entries(fields).forEach(([id, value]) => {
        document.getElementById(id).textContent = value || '-';
    });
});

document.getElementById('modalEditCuttingOutward')?.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    document.getElementById('editCuttingOutwardId').value = button.dataset.outwardId;
    document.getElementById('editCuttingOutwardVehicle').value = button.dataset.vehicle;
    document.getElementById('editCuttingOutwardDriver').value = button.dataset.driver;
    document.getElementById('editCuttingOutwardNotes').value = button.dataset.notes;
});

document.getElementById('modalDeleteCuttingOutward')?.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    document.getElementById('deleteCuttingOutwardId').value = button.dataset.outwardId;
    document.getElementById('deleteCuttingOutwardBatch').textContent = button.dataset.batchNo;
});
</script>

<!-- CONFIRM DELETE CUTTING BATCH MODAL -->
<div class="modal fade" id="modalDeleteCutting" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/cutting/delete') ?>" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
            <input type="hidden" name="id" id="deleteCuttingId" value="">
            <div class="modal-header bg-danger text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Cutting Batch</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <i class="bi bi-trash3 text-danger fs-1 mb-3 d-block"></i>
                <h5 class="fw-bold text-dark mb-2" id="deleteCuttingTitle">Delete Cutting Batch?</h5>
                <div class="badge bg-dark font-monospace fs-6 mb-3" id="deleteCuttingCode"></div>
                
                <div id="deleteCuttingWastageWarning" class="alert alert-warning text-start small border-warning-subtle mb-3 d-none">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                    <strong>Notice:</strong> Wastage scrap sales have already been recorded against this cutting batch. Deleting this cutting batch will also remove its associated scrap sales records.
                </div>

                <p class="text-secondary small mb-0">
                    Are you sure you want to delete this cutting batch? This action will permanently remove the cutting batch, its item breakdowns, and associated wastage records.
                </p>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm px-3"><i class="bi bi-trash me-1"></i> Confirm Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- CONFIRM DELETE SCRAP SALE MODAL -->
<div class="modal fade" id="modalDeleteScrapSale" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/cutting/wastage/delete') ?>" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
            <input type="hidden" name="id" id="deleteScrapSaleId" value="">
            <div class="modal-header bg-danger text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-trash3 me-2"></i> Delete Scrap Sale</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <i class="bi bi-exclamation-circle text-danger fs-1 mb-3 d-block"></i>
                <h5 class="fw-bold text-dark mb-2">Delete Scrap Sale?</h5>
                <div class="badge bg-dark font-monospace fs-6 mb-2" id="deleteScrapSaleCode"></div>
                <div class="text-success fw-bold font-monospace fs-5 mb-3" id="deleteScrapSaleAmount"></div>
                <p class="text-secondary small mb-0">
                    Are you sure you want to delete this wastage scrap sale? The sold wastage quantity will be returned to available scrap.
                </p>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm px-3"><i class="bi bi-trash me-1"></i> Delete Sale</button>
            </div>
        </form>
    </div>
</div>

<!-- QUICK VIEW SCRAP SALE MODAL -->
<div class="modal fade" id="modalViewScrapSale" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-receipt-cutoff text-primary"></i> Wastage Scrap Sale Details
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="viewScrapSaleContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- EDIT SCRAP SALE MODAL -->
<div class="modal fade" id="modalEditScrapSale" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/cutting/wastage/update') ?>" method="POST" class="modal-content border-0 shadow-lg rounded-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="edit_sale_id" value="">

            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-pencil-square text-primary"></i> Edit Wastage Scrap Sale
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-4">
                <!-- Batch Info Chip (Readonly) -->
                <div class="card border rounded-3 p-3 bg-light mb-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <div class="text-muted small">Associated Cutting Batch</div>
                            <strong class="font-monospace text-dark fs-6" id="edit_sale_batch_no">-</strong>
                            <div class="small text-muted" id="edit_sale_cutting_name"></div>
                        </div>
                        <div class="text-md-end">
                            <span class="badge bg-dark font-monospace fs-6" id="edit_sale_no_badge">-</span>
                            <div class="small text-muted mt-1">Available Scrap in Batch: <strong class="text-success" id="edit_sale_max_weight">-</strong></div>
                        </div>
                    </div>
                </div>

                <!-- Buyer Info -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Scrap Buyer / Vendor Name <span class="text-danger">*</span></label>
                        <input type="text" name="buyer_name" id="edit_buyer_name" class="form-control" required placeholder="e.g. Ramesh Thread Waste Traders">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Buyer Phone / Mobile <span class="text-danger">*</span> (10 digits)</label>
                        <input type="tel" name="buyer_phone" id="edit_buyer_phone" class="form-control" required maxlength="10" inputmode="numeric" pattern="[0-9]{10}" placeholder="10-digit mobile number">
                        <div class="invalid-feedback" id="edit_buyer_phone_error">Enter a valid 10-digit mobile number (numbers only).</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Buyer Company / Business Name</label>
                        <input type="text" name="buyer_company" id="edit_buyer_company" class="form-control" placeholder="e.g. Tirupur Recycled Cotton Co.">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Wastage Category <span class="text-danger">*</span></label>
                        <select name="wastage_category" id="edit_wastage_category" class="form-select" required>
                            <option value="Cutting End-Bits (Short length ends & trims)">Cutting End-Bits (Short length ends & trims)</option>
                            <option value="Fabric Selvage & Edge Trimmings">Fabric Selvage & Edge Trimmings</option>
                            <option value="Chindi / Small Fabric Rags">Chindi / Small Fabric Rags</option>
                            <option value="Defective Fabric Scraps">Defective Fabric Scraps</option>
                            <option value="Mixed Cutting Lay Waste">Mixed Cutting Lay Waste</option>
                        </select>
                    </div>
                </div>

                <!-- Pricing Card -->
                <div class="card border rounded-3 p-3 bg-light mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold text-dark small"><i class="bi bi-calculator me-1"></i> SELLING PRICE & QUANTITY</span>
                        <span class="badge bg-secondary-subtle text-secondary small">Real-time Calculation</span>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Sold Weight (kg) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0.01" name="wastage_weight" id="edit_wastage_weight" class="form-control fw-bold" required>
                                <span class="input-group-text">kg</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Selling Rate (₹/kg) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" min="0.00" name="selling_rate" id="edit_selling_rate" class="form-control fw-bold" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-secondary">Total Sale Price (₹) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-success-subtle text-success">₹</span>
                                <input type="number" step="0.01" min="0.00" name="total_price" id="edit_total_price" class="form-control fw-bold text-success" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Amount Received (₹) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" min="0.00" name="amount_received" id="edit_amount_received" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Sale Date <span class="text-danger">*</span></label>
                            <input type="date" name="sale_date" id="edit_sale_date" class="form-control" required>
                        </div>
                    </div>
                </div>

                <div class="mb-0">
                    <label class="form-label small fw-semibold text-secondary">Notes / Remarks</label>
                    <textarea name="notes" id="edit_notes" class="form-control" rows="2" placeholder="Payment mode, scrap pickup details, etc."></textarea>
                </div>
            </div>

            <div class="modal-footer border-top bg-light py-3 d-flex justify-content-between">
                <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 shadow-sm">
                    <i class="bi bi-check2-circle me-1"></i> Update Wastage Sale
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: RECORD CUTTING WASTAGE SCRAP SALE (MATCHING IMAGE 3) -->
<!-- ======================================================== -->
<div class="modal fade" id="modalSellWastage" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/cutting/wastage/sell') ?>" method="POST" class="modal-content border-0 shadow-lg rounded-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-scissors text-danger"></i> Select Cutting Module Wastage / Scrap Batch <span class="text-danger">*</span>
                </h5>
                <span class="badge bg-light text-secondary border px-2 py-1 small">
                    <i class="bi bi-check2-square me-1"></i> Multi-Batch Checkbox
                </span>
            </div>

            <div class="modal-body p-4">
                
                <!-- Multi-Batch Checkbox Selection -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold text-dark mb-0">Select Cutting Batches <span class="text-danger">*</span></label>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5" id="modalBatchCountPill"><?= count($availableWastages) ?> available</span>
                    </div>
                    <?php if (!empty($availableWastages)): ?>
                        <div id="modalBatchCheckboxList" class="border rounded-3 p-2 bg-white" style="max-height: 175px; overflow-y: auto;">
                            <?php foreach ($availableWastages as $aw):
                                $bNo = $aw['batch_no'] ?: $aw['log_no'];
                                $avail = (float)$aw['available_wastage_qty'];
                                $rate = (float)$aw['fabric_rate_per_kg'];
                            ?>
                                <label class="d-flex align-items-center justify-content-between gap-2 px-2 py-1.5 rounded-2 mb-1 border bg-light bg-opacity-50" style="cursor: pointer;">
                                    <span class="d-flex align-items-center gap-2">
                                        <input type="checkbox"
                                               name="cutting_ids[]"
                                               value="<?= (int)$aw['id'] ?>"
                                               class="form-check-input mt-0 sell-wastage-batch-checkbox"
                                               data-batch-no="<?= htmlspecialchars($bNo) ?>"
                                               data-name="<?= htmlspecialchars($aw['cutting_name']) ?>"
                                               data-program="<?= htmlspecialchars($aw['program_no'] ?? '-') ?>"
                                               data-supplier="<?= htmlspecialchars($aw['supplier_display']) ?>"
                                               data-total="<?= number_format((float)$aw['wastage_qty'], 2, '.', '') ?>"
                                               data-sold="<?= number_format((float)$aw['sold_wastage_qty'], 2, '.', '') ?>"
                                               data-avail="<?= number_format($avail, 2, '.', '') ?>"
                                               data-rate="<?= number_format($rate, 2, '.', '') ?>">
                                        <span class="small fw-semibold text-dark">
                                            [<?= htmlspecialchars($bNo) ?>] <?= htmlspecialchars($aw['cutting_name']) ?>
                                        </span>
                                    </span>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace">
                                        Avail: <?= number_format($avail, 2) ?> kg
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="text-muted d-block mt-1" id="modalBatchSelectError" style="font-size: 0.72rem;">Check one or more batches to auto-calculate total wastage weight.</small>
                    <?php else: ?>
                        <div class="alert alert-info py-2 px-3 small mt-2 mb-0 rounded-3">
                            <i class="bi bi-info-circle me-1"></i> No cutting batches currently have available scrap to sell. Record a cutting batch with wastage first.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Selected Chip matching Image 3 -->
                <div id="modalSelectedChip" class="mb-3 d-none">
                    <span class="badge bg-light text-dark border px-3 py-1.5 fs-7 d-inline-flex align-items-center gap-2">
                        <i class="bi bi-tag-fill text-primary"></i>
                        <span id="chipText">Selected (1): CUT-20261113-0001 (10.00 kg)</span>
                        <button type="button" class="btn-close btn-close-sm" id="btnRemoveSelectedChip" aria-label="Remove" style="font-size: 0.65rem;"></button>
                    </span>
                </div>

                <!-- Selected Batch Info Box matching Image 3 -->
                <div id="modalBatchInfoBox" class="card border rounded-3 p-3 bg-light mb-3 d-none">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                        <div class="fw-bold text-dark" id="infoBatchTitle">
                            CUT-20261113-0001 - CUTTING - KIDS DRESS (PRG-20261113-0001)
                        </div>
                        <span class="small text-muted" id="infoBatchSupplier">Supplier: VANAJA J</span>
                    </div>
                    <div class="row g-2 text-center small font-monospace">
                        <div class="col-3">
                            <span class="text-secondary d-block">Total Cut Wastage:</span>
                            <strong class="text-dark" id="infoTotalCutWastage">10.00 kg</strong>
                        </div>
                        <div class="col-3">
                            <span class="text-secondary d-block">Already Sold:</span>
                            <strong class="text-secondary" id="infoAlreadySold">0.00 kg</strong>
                        </div>
                        <div class="col-3">
                            <span class="text-secondary d-block">Available To Sell:</span>
                            <strong class="text-success" id="infoAvailToSell">10.00 kg</strong>
                        </div>
                        <div class="col-3">
                            <span class="text-secondary d-block">Fabric Cost:</span>
                            <strong class="text-primary" id="infoFabricCost">₹20.00/kg</strong>
                        </div>
                    </div>
                </div>

                <!-- Buyer Info Form Fields matching Image 3 -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">Scrap Buyer / Vendor Name <span class="text-danger">*</span></label>
                        <input type="text" name="buyer_name" class="form-control form-control-sm" placeholder="e.g. Krishna Scrap Traders" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">Buyer Phone / Mobile <span class="text-danger">* (10 digits)</span></label>
                        <input type="tel" name="buyer_phone" id="inputBuyerPhone" class="form-control form-control-sm" placeholder="10-digit mobile (e.g. 9876543210)" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" required>
                        <div class="invalid-feedback" id="inputBuyerPhoneError">Enter a valid 10-digit mobile number (numbers only).</div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">Buyer Company / Business Name</label>
                        <input type="text" name="buyer_company" class="form-control form-control-sm" placeholder="e.g. Sri Waste Recycling Mills">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">Wastage Category <span class="text-danger">*</span></label>
                        <?php
                            $cutWasteCats = [
                                'Cutting End-Bits (Short length ends & trims)',
                                'Fabric Selvage & Edge Trimmings',
                                'Chindi / Small Fabric Rags',
                                'Defective Fabric Scraps',
                                'Mixed Cutting Lay Waste',
                            ];
                        ?>
                        <div class="dropdown" id="cutWasteCatMultiDropdown">
                            <button class="form-select form-select-sm text-start text-truncate" type="button" id="cutWasteCatDropdownBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                Cutting End-Bits (Short length ends &amp; trims)
                            </button>
                            <div class="dropdown-menu w-100 p-2 shadow-sm" style="max-height: 240px; overflow-y: auto;" id="cutWasteCatDropdownMenu">
                                <div class="d-flex align-items-center gap-1 mb-2 pb-2 border-bottom">
                                    <input type="text" class="form-control form-control-sm" id="cutWasteCatSearchInput" placeholder="Search category..." autocomplete="off">
                                    <button type="button" class="btn btn-outline-primary btn-sm text-nowrap px-2" id="cutWasteCatSelectAllBtn">All</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap px-2" id="cutWasteCatClearAllBtn">Clear</button>
                                </div>
                                <?php foreach ($cutWasteCats as $idx => $cwc): ?>
                                    <label class="dropdown-item rounded d-flex align-items-center gap-2 py-1 px-2 cut-cat-opt-item" style="cursor:pointer;">
                                        <input type="checkbox" class="form-check-input mt-0 cut-cat-cb" name="wastage_categories[]" value="<?= htmlspecialchars($cwc) ?>" <?= $idx === 0 ? 'checked' : '' ?>>
                                        <span class="small text-wrap"><?= htmlspecialchars($cwc) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <script>
                        document.addEventListener('DOMContentLoaded', function() {
                            const menu = document.getElementById('cutWasteCatDropdownMenu');
                            const btn = document.getElementById('cutWasteCatDropdownBtn');
                            if (!menu || !btn) return;
                            const syncCat = () => {
                                const checked = Array.from(menu.querySelectorAll('.cut-cat-cb:checked')).map(cb => cb.value);
                                btn.textContent = checked.length ? checked.join(', ') : '-- Select Wastage Category --';
                            };
                            menu.addEventListener('change', syncCat);
                            document.getElementById('cutWasteCatSearchInput')?.addEventListener('input', function() {
                                const q = this.value.trim().toLowerCase();
                                menu.querySelectorAll('.cut-cat-opt-item').forEach(item => {
                                    item.classList.toggle('d-none', q !== '' && !item.textContent.toLowerCase().includes(q));
                                });
                            });
                            document.getElementById('cutWasteCatSelectAllBtn')?.addEventListener('click', function() {
                                menu.querySelectorAll('.cut-cat-opt-item:not(.d-none) .cut-cat-cb').forEach(cb => { cb.checked = true; });
                                syncCat();
                            });
                            document.getElementById('cutWasteCatClearAllBtn')?.addEventListener('click', function() {
                                menu.querySelectorAll('.cut-cat-cb').forEach(cb => { cb.checked = false; });
                                syncCat();
                            });
                            syncCat();
                        });
                        </script>
                    </div>
                </div>

                <!-- SELLING PRICE & QUANTITY (MANUAL ENTRY) matching Image 3 -->
                <div class="card border rounded-3 p-3 bg-light mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                        <span class="small fw-bold text-success d-flex align-items-center gap-1.5">
                            <i class="bi bi-calculator"></i> SELLING PRICE & QUANTITY (MANUAL ENTRY) <span class="text-danger">*</span>
                        </span>
                        <span class="small text-muted" style="font-size: 0.75rem;">Type Rate or Total Price directly</span>
                    </div>

                    <!-- Wastage Weight (kg) -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold text-dark mb-0">Wastage Weight (kg) <span class="text-danger">*</span></label>
                            <span class="badge bg-secondary-subtle text-secondary border px-1.5 py-0.5" style="font-size: 0.68rem;">Auto-Calculated (Locked)</span>
                        </div>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.01" min="0.01" name="wastage_weight" id="inputSaleWeight" class="form-control fw-bold bg-light" placeholder="0.00" readonly required>
                            <span class="input-group-text bg-light text-muted">kg</span>
                        </div>
                        <small class="text-muted" style="font-size: 0.72rem;">Total available weight from selected batches (cannot be edited)</small>
                    </div>

                    <!-- Selling Rate & Total Sale Price Row -->
                    <div class="row g-3 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-dark mb-1">Selling Rate (₹ / kg) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">₹</span>
                                <input type="number" step="0.01" min="0.00" name="selling_rate" id="inputSaleRate" class="form-control fw-bold font-monospace" placeholder="0.00" required>
                                <span class="input-group-text bg-light text-muted">/ kg</span>
                            </div>
                            <small class="text-muted" style="font-size: 0.72rem;">Enter manual scrap rate per kg</small>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-semibold text-dark mb-0">Total Sale Price (₹) <span class="text-danger">*</span></label>
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-1.5 py-0.5" style="font-size: 0.68rem;">Editable</span>
                            </div>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-success-subtle text-success fw-bold">₹</span>
                                <input type="number" step="0.01" min="0.00" name="total_price" id="inputSaleTotalPrice" class="form-control fw-bolder font-monospace text-success bg-white" placeholder="0.00" required>
                            </div>
                            <small class="text-muted" style="font-size: 0.72rem;">Or enter lump-sum total price</small>
                        </div>
                    </div>

                    <!-- Footnote Calculation display matching Image 3 -->
                    <div class="small text-muted font-monospace mt-1" id="saleCalcFootnote" style="font-size: 0.75rem;">
                        Calculated: 0.00 kg × ₹0.00/kg = ₹0.00
                    </div>
                </div>

                <!-- Settlement Row matching Image 3 -->
                <div class="row g-3 mb-0">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">Amount Received (₹) <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted">₹</span>
                            <input type="number" step="0.01" min="0.00" name="amount_received" id="inputAmountReceived" class="form-control font-monospace" placeholder="0.00" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">Sale Date <span class="text-danger">*</span></label>
                        <input type="date" name="sale_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>

            </div>

            <div class="modal-footer border-top bg-light py-3 d-flex justify-content-between">
                <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success px-4 fw-semibold shadow-sm d-inline-flex align-items-center gap-2">
                    <i class="bi bi-check2-circle fs-5"></i> Confirm Wastage Sale
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const batchCheckboxes = Array.from(document.querySelectorAll('.sell-wastage-batch-checkbox'));
    const sellWastageForm = document.querySelector('#modalSellWastage form');
    const modalBatchCountPill = document.getElementById('modalBatchCountPill');
    const modalBatchSelectError = document.getElementById('modalBatchSelectError');
    const modalSelectedChip = document.getElementById('modalSelectedChip');
    const chipText = document.getElementById('chipText');
    const btnRemoveSelectedChip = document.getElementById('btnRemoveSelectedChip');

    const modalBatchInfoBox = document.getElementById('modalBatchInfoBox');
    const infoBatchTitle = document.getElementById('infoBatchTitle');
    const infoBatchSupplier = document.getElementById('infoBatchSupplier');
    const infoTotalCutWastage = document.getElementById('infoTotalCutWastage');
    const infoAlreadySold = document.getElementById('infoAlreadySold');
    const infoAvailToSell = document.getElementById('infoAvailToSell');
    const infoFabricCost = document.getElementById('infoFabricCost');

    const inputSaleWeight = document.getElementById('inputSaleWeight');
    const inputSaleRate = document.getElementById('inputSaleRate');
    const inputSaleTotalPrice = document.getElementById('inputSaleTotalPrice');
    const inputAmountReceived = document.getElementById('inputAmountReceived');
    const saleCalcFootnote = document.getElementById('saleCalcFootnote');

    let maxAvailWeight = 0;
    let pricingMode = null;

    function clearSalePricing() {
        inputSaleRate.value = '';
        inputSaleTotalPrice.value = '';
        inputAmountReceived.value = '';
        saleCalcFootnote.textContent = 'Enter a selling rate or total sale price to calculate.';
    }

    function syncSelectedBatches() {
        const selected = batchCheckboxes.filter(cb => cb.checked);
        if (selected.length === 0) {
            if (modalBatchCountPill) {
                modalBatchCountPill.textContent = `${batchCheckboxes.length} available`;
            }
            modalSelectedChip.classList.add('d-none');
            modalBatchInfoBox.classList.add('d-none');
            inputSaleWeight.value = '';
            pricingMode = null;
            clearSalePricing();
            maxAvailWeight = 0;
            return;
        }

        let totalCut = 0;
        let totalSold = 0;
        let totalAvail = 0;
        let weightedRateSum = 0;
        const batchLabels = [];
        const suppliers = new Set();

        selected.forEach(cb => {
            const avail = parseFloat(cb.dataset.avail || 0);
            const rate = parseFloat(cb.dataset.rate || 0);
            totalCut += parseFloat(cb.dataset.total || 0);
            totalSold += parseFloat(cb.dataset.sold || 0);
            totalAvail += avail;
            weightedRateSum += avail * rate;
            batchLabels.push(cb.dataset.batchNo);
            if (cb.dataset.supplier) suppliers.add(cb.dataset.supplier);
        });

        const avgRate = totalAvail > 0 ? (weightedRateSum / totalAvail) : 0;
        maxAvailWeight = totalAvail;

        if (modalBatchCountPill) {
            modalBatchCountPill.textContent = `${selected.length} batch${selected.length === 1 ? '' : 'es'} selected`;
        }
        if (modalBatchSelectError) {
            modalBatchSelectError.classList.remove('text-danger', 'fw-semibold');
            modalBatchSelectError.classList.add('text-muted');
            modalBatchSelectError.textContent = 'Check one or more batches to auto-calculate total wastage weight.';
        }

        chipText.textContent = `Selected (${selected.length}): ${batchLabels.join(', ')} (${totalAvail.toFixed(2)} kg)`;
        modalSelectedChip.classList.remove('d-none');

        if (selected.length === 1) {
            const cb = selected[0];
            infoBatchTitle.textContent = `${cb.dataset.batchNo} - ${cb.dataset.name} (${cb.dataset.program})`;
        } else {
            infoBatchTitle.textContent = `${selected.length} Cutting Batches Selected (${batchLabels.join(', ')})`;
        }
        infoBatchSupplier.textContent = `Supplier: ${Array.from(suppliers).join(', ') || '-'}`;
        infoTotalCutWastage.textContent = `${totalCut.toFixed(2)} kg`;
        infoAlreadySold.textContent = `${totalSold.toFixed(2)} kg`;
        infoAvailToSell.textContent = `${totalAvail.toFixed(2)} kg`;
        infoFabricCost.textContent = `₹${avgRate.toFixed(2)}/kg`;
        modalBatchInfoBox.classList.remove('d-none');

        inputSaleWeight.value = totalAvail.toFixed(2);
        inputSaleWeight.max = totalAvail;
        if (pricingMode) {
            recalcSalePricing(pricingMode);
        } else {
            clearSalePricing();
        }
    }

    batchCheckboxes.forEach(cb => {
        cb.addEventListener('change', syncSelectedBatches);
    });

    if (sellWastageForm) {
        sellWastageForm.addEventListener('submit', function(e) {
            if (!batchCheckboxes.some(cb => cb.checked)) {
                e.preventDefault();
                if (modalBatchSelectError) {
                    modalBatchSelectError.classList.remove('text-muted');
                    modalBatchSelectError.classList.add('text-danger', 'fw-semibold');
                    modalBatchSelectError.textContent = 'Please select at least one Cutting Batch.';
                }
            }
        });
    }

    btnRemoveSelectedChip.addEventListener('click', function() {
        batchCheckboxes.forEach(cb => { cb.checked = false; });
        syncSelectedBatches();
    });

    // Bidirectional pricing calculations matching Image 3
    inputSaleWeight.addEventListener('input', () => {
        if (pricingMode) recalcSalePricing(pricingMode);
    });
    inputSaleRate.addEventListener('input', () => {
        pricingMode = inputSaleRate.value.trim()
            ? 'rate'
            : (inputSaleTotalPrice.value.trim() ? 'price' : null);
        if (pricingMode) recalcSalePricing(pricingMode);
        else clearSalePricing();
    });
    inputSaleTotalPrice.addEventListener('input', () => {
        pricingMode = inputSaleTotalPrice.value.trim()
            ? 'price'
            : (inputSaleRate.value.trim() ? 'rate' : null);
        if (pricingMode) recalcSalePricing(pricingMode);
        else clearSalePricing();
    });

    function recalcSalePricing(trigger = 'rate') {
        const weight = parseFloat(inputSaleWeight.value) || 0;
        let rate = parseFloat(inputSaleRate.value) || 0;
        let price = parseFloat(inputSaleTotalPrice.value) || 0;

        if (trigger === 'rate') {
            price = weight * rate;
            inputSaleTotalPrice.value = price.toFixed(2);
        } else if (trigger === 'price') {
            rate = weight > 0 ? (price / weight) : 0;
            inputSaleRate.value = weight > 0 ? rate.toFixed(2) : '';
        }

        inputAmountReceived.value = price.toFixed(2);
        saleCalcFootnote.textContent = `Calculated: ${weight.toFixed(2)} kg × ₹${rate.toFixed(2)}/kg = ₹${price.toFixed(2)}`;
    }

    // Direct trigger from batch row "Sell Scrap" button
    document.querySelectorAll('.btn-sell-scrap').forEach(btn => {
        btn.addEventListener('click', function() {
            const batchId = String(this.dataset.batchId || '');
            batchCheckboxes.forEach(cb => {
                cb.checked = (cb.value === batchId);
            });
            syncSelectedBatches();
            const modal = new bootstrap.Modal(document.getElementById('modalSellWastage'));
            modal.show();
        });
    });
});

function confirmDeleteCutting(id, code, soldWastage) {
    document.getElementById('deleteCuttingId').value = id;
    document.getElementById('deleteCuttingCode').textContent = code;
    document.getElementById('deleteCuttingTitle').textContent = `Delete Batch "${code}"?`;

    const warnEl = document.getElementById('deleteCuttingWastageWarning');
    if (parseFloat(soldWastage || 0) > 0) {
        warnEl.classList.remove('d-none');
    } else {
        warnEl.classList.add('d-none');
    }

    new bootstrap.Modal(document.getElementById('modalDeleteCutting')).show();
}

function confirmDeleteScrapSale(id, code, amt) {
    document.getElementById('deleteScrapSaleId').value = id;
    document.getElementById('deleteScrapSaleCode').textContent = code;
    document.getElementById('deleteScrapSaleAmount').textContent = '₹' + amt;
    new bootstrap.Modal(document.getElementById('modalDeleteScrapSale')).show();
}

function showScrapSaleDetails(id) {
    const modal = new bootstrap.Modal(document.getElementById('modalViewScrapSale'));
    const container = document.getElementById('viewScrapSaleContent');
    container.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div></div>';
    modal.show();

    fetch('<?= \App\Core\Controller::url('/api/cutting/wastage/details?id=') ?>' + id)
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                container.innerHTML = `<div class="alert alert-danger">${res.message || 'Error loading details'}</div>`;
                return;
            }
            const s = res.sale;
            const statusBadge = (s.payment_status === 'paid')
                ? '<span class="badge bg-success">PAID</span>'
                : (s.payment_status === 'partial' ? '<span class="badge bg-warning text-dark">PARTIAL</span>' : '<span class="badge bg-danger">PENDING</span>');

            container.innerHTML = `
                <div class="d-flex justify-content-between align-items-center pb-3 mb-3 border-bottom">
                    <div>
                        <span class="badge bg-dark font-monospace fs-6">${s.sale_no}</span>
                        <div class="text-muted small mt-1"><i class="bi bi-calendar-event me-1"></i>Date: <strong>${s.sale_date || '-'}</strong></div>
                    </div>
                    <div>${statusBadge}</div>
                </div>

                <div class="row g-3 mb-3 small">
                    <div class="col-6">
                        <div class="text-muted small">Cutting Batch</div>
                        <div class="fw-bold font-monospace text-dark fs-6">${s.batch_no || '-'}</div>
                        <div class="text-muted">${s.cutting_name || ''}</div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted small">Production Program</div>
                        <div class="fw-semibold text-primary font-monospace">${s.program_no || '-'}</div>
                        <div class="text-muted">${s.program_name || ''}</div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted small">Buyer / Vendor</div>
                        <div class="fw-semibold text-dark">${s.buyer_name || '-'}</div>
                        <div class="text-muted">${s.buyer_phone ? '📞 ' + s.buyer_phone : ''}</div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted small">Company / Business</div>
                        <div class="fw-semibold text-dark">${s.buyer_company || '-'}</div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted small">Wastage Category</div>
                        <span class="badge bg-light text-secondary border mt-1">${s.wastage_category || '-'}</span>
                    </div>
                </div>

                <div class="card border rounded-3 bg-light p-3 mb-3 small">
                    <div class="d-flex justify-content-between mb-1.5">
                        <span class="text-muted">Sold Scrap Weight:</span>
                        <strong class="text-danger font-monospace fs-6">${parseFloat(s.wastage_weight || 0).toFixed(2)} kg</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1.5">
                        <span class="text-muted">Selling Rate:</span>
                        <strong class="font-monospace">₹${parseFloat(s.selling_rate || 0).toFixed(2)} / kg</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1.5 border-top pt-1.5">
                        <span class="fw-bold text-dark">Total Sale Price:</span>
                        <strong class="text-success fs-5 font-monospace">₹${parseFloat(s.total_price || 0).toFixed(2)}</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Amount Received:</span>
                        <strong class="text-dark font-monospace">₹${parseFloat(s.amount_received || 0).toFixed(2)}</strong>
                    </div>
                </div>

                ${s.notes ? `<div class="small text-muted p-2 bg-light rounded border"><i class="bi bi-card-text me-1"></i><strong>Notes:</strong> ${s.notes}</div>` : ''}
            `;
        })
        .catch(err => {
            container.innerHTML = `<div class="alert alert-danger">Network error loading details.</div>`;
        });
}

function openEditScrapSaleModal(s) {
    if (!s) return;
    document.getElementById('edit_sale_id').value = s.id;
    document.getElementById('edit_sale_no_badge').textContent = s.sale_no || '-';
    document.getElementById('edit_sale_batch_no').textContent = s.batch_no || '-';
    document.getElementById('edit_sale_cutting_name').textContent = s.cutting_name ? `${s.cutting_name} (${s.program_no || '-'})` : '';

    const maxAllowed = ((parseFloat(s.wastage_qty || 0) - parseFloat(s.sold_wastage_qty || 0)) + parseFloat(s.wastage_weight || 0));
    document.getElementById('edit_sale_max_weight').textContent = maxAllowed.toFixed(2) + ' kg';
    document.getElementById('edit_wastage_weight').max = maxAllowed.toFixed(2);

    document.getElementById('edit_buyer_name').value = s.buyer_name || '';
    document.getElementById('edit_buyer_phone').value = s.buyer_phone || '';
    document.getElementById('edit_buyer_company').value = s.buyer_company || '';
    const editCategorySelect = document.getElementById('edit_wastage_category');
    const savedCategory = s.wastage_category || 'Cutting End-Bits (Short length ends & trims)';
    if (savedCategory && !Array.from(editCategorySelect.options).some(opt => opt.value === savedCategory)) {
        const legacyOpt = document.createElement('option');
        legacyOpt.value = savedCategory;
        legacyOpt.textContent = savedCategory;
        editCategorySelect.appendChild(legacyOpt);
    }
    editCategorySelect.value = savedCategory;
    document.getElementById('edit_wastage_weight').value = parseFloat(s.wastage_weight || 0).toFixed(2);
    document.getElementById('edit_selling_rate').value = parseFloat(s.selling_rate || 0).toFixed(2);
    document.getElementById('edit_total_price').value = parseFloat(s.total_price || 0).toFixed(2);
    document.getElementById('edit_amount_received').value = parseFloat(s.amount_received || 0).toFixed(2);
    document.getElementById('edit_sale_date').value = s.sale_date ? s.sale_date.substring(0, 10) : '';
    document.getElementById('edit_notes').value = s.notes || '';

    new bootstrap.Modal(document.getElementById('modalEditScrapSale')).show();
}

// Real-time calculation for Edit modal
document.addEventListener('DOMContentLoaded', function() {
    const editWeight = document.getElementById('edit_wastage_weight');
    const editRate = document.getElementById('edit_selling_rate');
    const editTotal = document.getElementById('edit_total_price');
    const editReceived = document.getElementById('edit_amount_received');

    if (editWeight && editRate && editTotal) {
        function recalcEdit(trigger = 'rate') {
            const w = parseFloat(editWeight.value) || 0;
            let r = parseFloat(editRate.value) || 0;
            let p = parseFloat(editTotal.value) || 0;

            if (trigger === 'rate') {
                p = w * r;
                editTotal.value = p.toFixed(2);
            } else if (trigger === 'price') {
                r = w > 0 ? (p / w) : 0;
                editRate.value = r.toFixed(2);
            }
            if (editReceived) {
                editReceived.value = p.toFixed(2);
            }
        }

        editWeight.addEventListener('input', () => recalcEdit('rate'));
        editRate.addEventListener('input', () => recalcEdit('rate'));
        editTotal.addEventListener('input', () => recalcEdit('price'));
    }

    ['inputBuyerPhone', 'edit_buyer_phone'].forEach(function(phoneId) {
        const phoneEl = document.getElementById(phoneId);
        if (!phoneEl) return;
        const formEl = phoneEl.closest('form');
        const errEl = phoneEl.parentElement ? phoneEl.parentElement.querySelector('.invalid-feedback') : null;

        const validatePhone = function(showError) {
            const cleaned = (phoneEl.value || '').replace(/[^0-9]/g, '').slice(0, 10);
            if (phoneEl.value !== cleaned) {
                phoneEl.value = cleaned;
            }
            const isValid = /^[0-9]{10}$/.test(cleaned);
            if (showError || cleaned.length > 0) {
                phoneEl.classList.toggle('is-invalid', !isValid);
                phoneEl.classList.toggle('is-valid', isValid);
                if (errEl) {
                    errEl.textContent = cleaned.length === 0
                        ? 'Buyer phone number is required (10 digits).'
                        : (cleaned.length < 10 ? `Enter ${10 - cleaned.length} more digit(s) (${cleaned.length}/10).` : 'Enter a valid 10-digit mobile number.');
                    errEl.classList.toggle('d-block', !isValid);
                }
            } else {
                phoneEl.classList.remove('is-invalid', 'is-valid');
                if (errEl) errEl.classList.remove('d-block');
            }
            return isValid;
        };

        phoneEl.addEventListener('input', () => validatePhone(false));
        phoneEl.addEventListener('blur', () => validatePhone(true));
        if (formEl) {
            formEl.addEventListener('submit', function(e) {
                if (!validatePhone(true)) {
                    e.preventDefault();
                    e.stopPropagation();
                    phoneEl.focus();
                }
            });
        }
    });
});
</script>
