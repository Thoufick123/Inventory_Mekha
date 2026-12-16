<?php
// app/views/concern/qc_details.php
// Quality Control Record Details & Inspection Items (Matches Screenshot 2)
?>
<div class="container-fluid px-3 py-2">
    <style>
        .qc-details-table {
            font-size: 0.78rem;
            font-variant-numeric: tabular-nums;
        }
        .qc-details-table > :not(caption) > * > * {
            padding: 0.25rem 0.45rem;
            vertical-align: middle;
            line-height: 1.25;
        }
        .qc-details-table thead th {
            font-size: 0.68rem;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: #64748b;
            white-space: nowrap;
            padding-top: 0.34rem;
            padding-bottom: 0.34rem;
        }
        .qc-details-table .badge {
            font-size: 0.67rem;
            padding: 0.22em 0.45em;
        }
        .qc-meta-label {
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            font-weight: 600;
            display: block;
            margin-bottom: 1px;
        }
        .qc-items-table th,
        .qc-items-table td:not([colspan]) {
            white-space: nowrap;
        }
    </style>

    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb small text-muted mb-0">
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/dashboard') ?>" class="text-decoration-none text-muted">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/production/catalog') ?>" class="text-decoration-none text-muted">Production</a></li>
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/production/qc') ?>" class="text-decoration-none text-muted">Quality Control</a></li>
            <li class="breadcrumb-item active text-dark fw-semibold" aria-current="page">Details</li>
        </ol>
    </nav>

    <!-- Header Actions -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h5 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                <i class="bi bi-shield-check text-primary"></i> <?= htmlspecialchars($qc['qc_no']) ?> Details
            </h5>
            <div class="text-muted small">Read-only record details &amp; finished stock approval audit</div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="<?= \App\Core\Controller::url('/production/qc') ?>" class="btn btn-outline-secondary btn-sm px-3 fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Back to QC List
            </a>
            <?php if (\App\Core\Auth::can('qc_stocks', 'edit')): ?>
            <a href="<?= \App\Core\Controller::url('/production/qc/inspect?id=' . (int)$qc['id']) ?>" class="btn btn-outline-primary btn-sm px-3 fw-semibold">
                <i class="bi bi-qr-code-scan me-1"></i> Open QR Scanner
            </a>
            <?php endif; ?>
            <a href="<?= \App\Core\Controller::url('/m/stocks?tab=live_stock') ?>" class="btn btn-success btn-sm px-3 fw-semibold">
                <i class="bi bi-box-seam me-1"></i> View Live Stock
            </a>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- RECORD DETAILS TABLE                       -->
    <!-- ========================================== -->
    <?php
    $st = strtoupper(trim($qc['status'] ?? ''));
    $bg = 'bg-secondary';
    if ($st === 'PASSED' || $st === 'COMPLETED') $bg = 'bg-success';
    elseif ($st === 'REWORK') $bg = 'bg-warning text-dark';
    elseif ($st === 'PARTIAL') $bg = 'bg-primary';
    elseif ($st === 'REJECTED') $bg = 'bg-danger';
    ?>
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <h6 class="mb-0 fw-bold text-dark small text-uppercase" style="letter-spacing: 0.03em;">Record Details</h6>
        </div>
        <div class="card-body p-2">
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0 qc-details-table">
                    <tbody>
                        <tr>
                            <td>
                                <span class="qc-meta-label">Program</span>
                                <span class="fw-bold text-dark font-monospace"><?= htmlspecialchars($qc['program_no'] ?: 'PRG-GEN') ?></span>
                            </td>
                            <td colspan="2">
                                <span class="qc-meta-label">Product</span>
                                <span class="fw-bold text-dark"><?= htmlspecialchars($qc['catalog_name'] ?: ($qc['variant_name'] ?: ($qc['program_name'] ?: 'Garment Product'))) ?></span>
                            </td>
                            <td>
                                <span class="qc-meta-label">Inspector</span>
                                <span class="fw-bold text-dark"><?= htmlspecialchars($qc['inspector_name'] ?: 'System Administrator') ?></span>
                            </td>
                            <td>
                                <span class="qc-meta-label">Status</span>
                                <span class="badge <?= $bg ?> font-monospace fw-bold"><?= htmlspecialchars($st) ?></span>
                            </td>
                            <td>
                                <span class="qc-meta-label">Created At</span>
                                <span class="text-muted font-monospace"><?= date('Y-m-d H:i:s', strtotime($qc['created_at'])) ?></span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="qc-meta-label">Total Quantity</span>
                                <span class="fw-bold text-dark font-monospace"><?= (int)$qc['inspected_qty'] ?></span>
                            </td>
                            <td>
                                <span class="qc-meta-label">Passed</span>
                                <span class="fw-bold text-success font-monospace"><?= (int)$qc['passed_qty'] ?></span>
                            </td>
                            <td>
                                <span class="qc-meta-label">Rejected</span>
                                <span class="fw-bold text-danger font-monospace"><?= (int)$qc['rejected_qty'] ?></span>
                            </td>
                            <td>
                                <span class="qc-meta-label">Rework</span>
                                <span class="fw-bold text-warning-emphasis font-monospace"><?= (int)$qc['rework_qty'] ?></span>
                            </td>
                            <td colspan="2">
                                <span class="qc-meta-label">Inspection Notes</span>
                                <span class="text-muted"><?= $qc['defect_notes'] ? htmlspecialchars($qc['defect_notes']) : '—' ?></span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- READY TO ADD TO LIVE STOCK BANNER (When all pieces have verdicts & still PENDING) -->
    <?php if (strtoupper(trim((string)($qc['status'] ?? ''))) === 'PENDING' && (int)($qc['pending_pieces'] ?? 1) === 0): ?>
        <div class="alert alert-success border-0 shadow-sm rounded-3 py-2 px-3 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold text-dark mb-0 small d-flex align-items-center gap-2">
                    <i class="bi bi-box-arrow-in-down text-success"></i>
                    All Verdicts Recorded — Ready for Live Stock (<?= (int)$qc['passed_qty'] ?> passed pcs)
                </h6>
                <div class="small text-muted">
                    Click Add Passed Pieces to Stock to complete this QC inspection and credit Live Stocks.
                </div>
            </div>
            <?php if (\App\Core\Auth::can('qc_stocks', 'edit') || \App\Core\Auth::can('qc_stocks', 'add')): ?>
            <form action="<?= \App\Core\Controller::url('/production/qc/complete-inspection') ?>" method="POST" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
                <input type="hidden" name="qc_id" value="<?= (int)$qc['id'] ?>">
                <input type="hidden" name="location" value="<?= htmlspecialchars((string)($qc['location'] ?: 'Main Store')) ?>">
                <button type="submit" class="btn btn-sm btn-success fw-semibold px-3 shadow-sm">
                    <i class="bi bi-box-arrow-in-down me-1"></i> Add Passed Pieces to Stock
                </button>
            </form>
            <?php endif; ?>
        </div>
    <?php elseif ($reviewPieces && strtoupper($qc['status']) !== 'PENDING' && \App\Core\Auth::can('qc_stocks','edit')): ?>
        <section class="card border-0 shadow-sm rounded-3 py-2 px-3 mb-3 d-flex flex-row flex-wrap justify-content-between align-items-center gap-2" id="review-pieces">
            <h6 class="mb-0 fw-bold small text-dark">Re-inspect rework and rejected pieces</h6>
            <a class="btn btn-sm btn-outline-primary fw-semibold" href="<?= \App\Core\Controller::url('/production/qc/inspect?id=' . (int)$qc['id']) ?>">Review pieces and save inspection</a>
        </section>
    <?php elseif ((float)$qc['rework_qty'] > 0): ?>
        <div class="alert alert-warning border-0 shadow-sm rounded-3 py-2 px-3 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold text-dark mb-0 small d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill text-warning"></i>
                    Garments Pending Rework &amp; Repair (<?= (int)$qc['rework_qty'] ?> pcs)
                </h6>
                <div class="small text-muted">
                    When repaired by the tailor, re-inspect these items here to credit newly passed garments directly to Live Stock.
                </div>
            </div>
            <?php if (\App\Core\Auth::can('qc_stocks', 'edit') || \App\Core\Auth::can('qc_stocks', 'add')): ?>
            <button type="button" class="btn btn-sm btn-dark fw-semibold px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalReinspect">
                <i class="bi bi-arrow-repeat me-1"></i> Re-inspect Rework Garments
            </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- ========================================== -->
    <!-- INSPECTION ITEMS TABLE                     -->
    <!-- ========================================== -->
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark small text-uppercase" style="letter-spacing: 0.03em;">Inspection Items</h6>
            <span class="badge bg-light text-secondary border"><?= count($items) ?> Variants</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover align-middle mb-0 qc-details-table qc-items-table">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 34px;">#</th>
                            <th>Catalog</th>
                            <th>Variant ID</th>
                            <th class="text-center">Size</th>
                            <th class="text-center">Color</th>
                            <th class="text-end">Inspected</th>
                            <th class="text-end">Passed</th>
                            <th class="text-end">Rejected</th>
                            <th class="text-end">Rework</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-3 text-muted">No variant item breakdown recorded.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($items as $idx => $it): ?>
                                <?php
                                    $variantCodeDisplay = '';
                                    if (!empty($it['variant_id']) || !empty($it['product_code'])) {
                                        $variantCodeDisplay = \App\Services\QrService::formatBrandVariantCode((int)($it['variant_id'] ?? 0)) ?: (string)($it['product_code'] ?? '');
                                    }
                                ?>
                                <tr>
                                    <td class="text-center text-muted font-monospace"><?= $idx + 1 ?></td>
                                    <td class="fw-semibold text-dark">
                                        <?= htmlspecialchars($it['hierarchy_path'] ?: ($it['catalog_name'] ?: 'Production Catalog')) ?>
                                    </td>
                                    <td>
                                        <?php if ($variantCodeDisplay !== ''): ?>
                                            <span class="badge bg-light text-secondary border font-monospace"><?= htmlspecialchars($variantCodeDisplay) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-dark font-monospace">
                                            <?= htmlspecialchars($it['size'] ?: 'Free') ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace">
                                            <?= htmlspecialchars($it['color'] ?: 'STD') ?>
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold text-dark font-monospace">
                                        <?= (int)$it['inspected_qty'] ?>
                                    </td>
                                    <td class="text-end fw-bold text-success font-monospace">
                                        <?= (int)$it['passed_qty'] ?>
                                    </td>
                                    <td class="text-end fw-bold text-danger font-monospace">
                                        <?= (int)$it['rejected_qty'] ?>
                                    </td>
                                    <td class="text-end fw-bold text-warning-emphasis font-monospace">
                                        <?= (int)$it['rework_qty'] ?>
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

<?php if (\App\Core\Auth::can('qc_stocks', 'edit')): ?>
<!-- MODAL: RE-INSPECT REWORK -->
<div class="modal fade" id="modalReinspect" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/production/qc/reinspect') ?>" method="POST" class="modal-content border-0 shadow rounded-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" value="<?= (int)$qc['id'] ?>">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark">
                    <i class="bi bi-arrow-repeat text-warning me-1"></i> Re-inspect Rework Pieces
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-light border small text-muted mb-3">
                    Currently in Rework: <strong class="text-dark font-monospace"><?= (int)$qc['rework_qty'] ?> pcs</strong>.
                    Any newly passed pieces will immediately enter Live Stock.
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold text-success">Passed After Repair (Pcs) *</label>
                        <input type="number" name="passed_add" class="form-control fw-bold text-success" min="0" max="<?= (int)$qc['rework_qty'] ?>" value="<?= (int)$qc['rework_qty'] ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold text-danger">Permanently Rejected (Pcs)</label>
                        <input type="number" name="rejected_add" class="form-control fw-bold text-danger" min="0" max="<?= (int)$qc['rework_qty'] ?>" value="0">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold text-secondary">Repair &amp; Re-inspection Notes</label>
                    <textarea name="rework_notes" class="form-control" rows="3" placeholder="Repairs completed, seam re-stitched, etc..."></textarea>
                </div>
            </div>
            <div class="modal-footer border-top py-3">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success fw-semibold px-4">
                    <i class="bi bi-check2-circle me-1"></i> Pass to Live Stock
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
