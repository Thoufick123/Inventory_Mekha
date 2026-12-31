<?php
// app/views/concern/catalog_program.php - Production Programs Register
?>
<style>
.catalog-table-format {
    border-collapse: collapse;
    font-size: 0.85rem;
}
.catalog-table-format thead th {
    background-color: #f1f5f9 !important;
    color: #475569 !important;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 0.65rem 0.8rem;
    border-bottom: 2px solid #cbd5e1 !important;
    white-space: nowrap;
}
.catalog-table-format tbody td {
    padding: 0.55rem 0.8rem;
    border-color: #e2e8f0 !important;
    vertical-align: middle;
    white-space: nowrap;
}
.catalog-table-format tbody tr:hover {
    background-color: #f8fafc;
}
</style>
<div class="container-fluid px-0">
    <!-- Export Intelligence Toolbar -->
    <?php
    $exportTitle = 'Export Production Programs (Excel & PDF)';
    $exportSubtitle = 'Download production schedules, planned quantities & fulfillment status';
    $exportUrl = \App\Core\Controller::url('/m/catalog_program/export');
    $prefix = 'prog_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <!-- Production Programs -->
    <div class="tab-content">
        <div class="tab-pane fade show active" id="tab-programs" role="tabpanel">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-calendar-range text-primary me-2"></i> Scheduled Production Orders</h6>
                    <?php if (\App\Core\Auth::can('catalog_program', 'add')): ?>
                    <a href="<?= \App\Core\Controller::url('/production/programs/create') ?>" class="btn btn-sm btn-primary shadow-sm">
                        <i class="bi bi-calendar-plus me-1"></i> New Production Program
                    </a>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover align-middle mb-0 catalog-table-format">
                        <thead>
                            <tr>
                                <th>Program Code & Name</th>
                                <th>Planner</th>
                                <th>Rolls Assigned</th>
                                <th>Catalog Style</th>
                                <th>Planned Qty</th>
                                <th>Start Date</th>
                                <th>Target Date</th>
                                <th class="text-center" style="width: 130px;">ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($programs)): ?>
                                <tr><td colspan="8" class="text-center py-4 text-muted">No scheduled production programs.</td></tr>
                            <?php else: ?>
                                <?php foreach ($programs as $p): ?>
                                    <tr>
                                        <td>
                                            <span class="badge bg-dark font-monospace me-1"><?= htmlspecialchars($p['program_no']) ?></span>
                                            <span class="fw-semibold text-dark small"><?= htmlspecialchars($p['program_name'] ?? 'Production Run') ?></span>
                                        </td>
                                        <td>
                                            <span class="small text-muted"><i class="bi bi-person me-1"></i><?= htmlspecialchars($p['planner_name'] ?? 'Planner') ?></span>
                                        </td>
                                        <td>
                                            <?php if (!empty($p['rolls'])):
                                                $rollSummaries = [];
                                                foreach ($p['rolls'] as $rIdx => $r) {
                                                    $tag = $r['roll_piece_tag'] ?: ($r['original_piece_tag'] ?: 'Roll #' . ($rIdx + 1));
                                                    $qty = (int)floor((float)$r['allocated_qty']) . ' ' . ($r['unit'] ?? 'pcs');
                                                    $fab = $r['fabric_name'] ?: ($r['roll_material'] ?? 'Fabric Roll');
                                                    $col = !empty($r['color']) ? ' (' . $r['color'] . ')' : '';
                                                    $rollSummaries[] = "{$tag} [{$qty}] {$fab}{$col}";
                                                }
                                                $rollsTitle = implode("\n", $rollSummaries);
                                            ?>
                                                <div class="text-truncate small" style="max-width: 240px;" title="<?= htmlspecialchars($rollsTitle) ?>">
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1"><?= count($p['rolls']) ?> Rolls</span>
                                                    <span class="text-dark"><?= htmlspecialchars(implode(', ', $rollSummaries)) ?></span>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border">0 Rolls</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($p['rolls'])):
                                                $styleSummaries = [];
                                                foreach ($p['rolls'] as $r) {
                                                    $style = $r['catalog_style_name'] ?? '';
                                                    $code = $r['catalog_style_code'] ?? '';
                                                    if ($style !== '') {
                                                        $styleSummaries[] = (!empty($code) ? "[{$code}] " : '') . $style;
                                                    }
                                                }
                                                $styleSummaries = array_values(array_unique($styleSummaries));
                                                $styleDisplay = !empty($styleSummaries) ? implode(', ', $styleSummaries) : ($p['catalog_name'] ?? 'General / Unmapped');
                                            ?>
                                                <div class="text-truncate small fw-semibold text-dark" style="max-width: 240px;" title="<?= htmlspecialchars($styleDisplay) ?>">
                                                    <i class="bi bi-tag-fill text-primary me-1"></i><?= htmlspecialchars($styleDisplay) ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="small text-dark"><?= htmlspecialchars($p['catalog_name'] ?? 'General / Per-Roll') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="fw-bold text-primary"><?= number_format((float)($p['planned_qty'] ?? 0), 0) ?></span> <span class="small text-muted">Units</span></td>
                                        <td><?= date('d M Y', strtotime($p['start_date'])) ?></td>
                                        <td><?= date('d M Y', strtotime($p['target_date'])) ?></td>
                                        <td class="text-center">
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <?php if (\App\Core\Auth::can('catalog_program', 'view')): ?>
                                                <button type="button" class="btn btn-sm btn-outline-info rounded-3 p-1.5" title="Quick View Program" onclick="showProgramDetails(<?= $p['id'] ?>)">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                <?php endif; ?>
                                                <?php if (\App\Core\Auth::can('catalog_program', 'edit')): ?>
                                                <a href="<?= \App\Core\Controller::url('/production/programs/edit?id=' . $p['id']) ?>" class="btn btn-sm btn-outline-primary rounded-3 p-1.5" title="Edit Program">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <?php endif; ?>
                                                <?php if (\App\Core\Auth::can('catalog_program', 'delete')): ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger rounded-3 p-1.5" title="Delete Program" onclick="confirmDeleteProgram(<?= $p['id'] ?>, '<?= htmlspecialchars(addslashes($p['program_no'])) ?>', '<?= htmlspecialchars(addslashes($p['program_name'] ?? '')) ?>')">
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

<!-- QUICK VIEW PROGRAM MODAL -->
<div class="modal fade" id="modalViewProgram" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h6 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-calendar-range-fill text-primary"></i> Production Program Details
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3" id="viewProgramContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 justify-content-between">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <div id="viewProgramActions"></div>
            </div>
        </div>
    </div>
</div>

<!-- CONFIRM DELETE PROGRAM MODAL -->
<div class="modal fade" id="modalDeleteProgram" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/production/programs/delete') ?>" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
            <input type="hidden" name="id" id="deleteProgramId" value="">
            <div class="modal-header bg-danger text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Production Program</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <i class="bi bi-trash3 text-danger fs-1 mb-3 d-block"></i>
                <h5 class="fw-bold text-dark mb-2" id="deleteProgramTitle">Are you sure?</h5>
                <div class="badge bg-dark font-monospace fs-6 mb-2" id="deleteProgramCode"></div>
                <p class="text-secondary small mb-0">
                    This will delete this production program and <strong>release its allocated raw material fabric rolls back into available stock</strong>. If active cutting logs exist, the program will be archived as Cancelled to protect ledger consistency.
                </p>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm px-3"><i class="bi bi-trash me-1"></i> Confirm Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- NEW PRODUCTION PROGRAM MODAL -->
<div class="modal fade" id="modalAddProgram" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/m/catalog_program/store') ?>" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Schedule Production Program</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Target Finished Variant *</label>
                    <select name="target_variant_id" class="form-select" required>
                        <option value="">Select Variant to Produce</option>
                        <?php foreach ($variants as $v): ?>
                            <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['product_code']) ?> &bull; <?= htmlspecialchars($v['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Catalog Style</label>
                    <select name="catalog_id" class="form-select">
                        <option value="">-- General / No Specific Style --</option>
                        <?php foreach ($catalogs as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['style_code'] ?? '') ?> - <?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Planned Quantity (Units) *</label>
                    <input type="number" step="0.01" name="planned_qty" class="form-control" required placeholder="500.00">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Start Date</label>
                        <input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Target Completion Date</label>
                        <input type="date" name="target_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-3">Schedule Program</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Program -->
<div class="modal fade" id="modalEditProgram" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/m/catalog_program/update') ?>" method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="edit_program_id" value="">

            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1 text-primary"></i> Edit Production Program</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Program No</label>
                    <input type="text" id="edit_program_no" class="form-control font-monospace" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Planned Production Qty *</label>
                    <input type="number" step="0.01" name="planned_qty" id="edit_program_qty" class="form-control" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Start Date *</label>
                        <input type="date" name="start_date" id="edit_program_start" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Target Completion *</label>
                        <input type="date" name="target_date" id="edit_program_target" class="form-control" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Status *</label>
                    <select name="status" id="edit_program_status" class="form-select" required>
                        <option value="planned">Planned</option>
                        <option value="in_progress">In Progress</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Program</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditProgramModal(p) {
    if (!p) return;
    document.getElementById('edit_program_id').value = p.id || '';
    document.getElementById('edit_program_no').value = p.program_no || '';
    document.getElementById('edit_program_qty').value = parseFloat(p.planned_qty || 0).toFixed(2);
    document.getElementById('edit_program_start').value = p.start_date ? p.start_date.substring(0, 10) : '';
    document.getElementById('edit_program_target').value = p.target_date ? p.target_date.substring(0, 10) : '';
    document.getElementById('edit_program_status').value = p.status || 'draft';

    const modal = new bootstrap.Modal(document.getElementById('modalEditProgram'));
    modal.show();
}

function showProgramDetails(id) {
    const modal = new bootstrap.Modal(document.getElementById('modalViewProgram'));
    const container = document.getElementById('viewProgramContent');
    const actionsContainer = document.getElementById('viewProgramActions');
    container.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div></div>';
    actionsContainer.innerHTML = '';
    modal.show();

    fetch('<?= \App\Core\Controller::url('/api/programs/details?id=') ?>' + id)
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                container.innerHTML = `<div class="alert alert-danger">${res.message || 'Error loading program details'}</div>`;
                return;
            }
            const p = res.program;
            const rolls = res.rolls || [];
            const cutting = res.cutting || {};
            const totalAllocatedWeight = rolls.reduce((total, roll) => {
                const weight = parseFloat(roll.roll_weight || 0);
                return total + (Number.isFinite(weight) ? weight : 0);
            }, 0);
            const allocatedRollQuantities = rolls.reduce((totals, roll) => {
                const quantity = Math.floor(parseFloat(roll.allocated_qty || 0));
                if (!Number.isFinite(quantity)) return totals;
                const unit = String(roll.unit || 'pcs').trim() || 'pcs';
                totals[unit] = (totals[unit] || 0) + quantity;
                return totals;
            }, {});
            const assignedRollSummary = Object.entries(allocatedRollQuantities)
                .map(([unit, quantity]) => `${quantity.toLocaleString('en-IN')} ${unit}`)
                .join(' / ') || '0 RQ';

            let statusBadge = '';
            if (p.status === 'completed') {
                statusBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle fs-6">Completed</span>';
            } else if (p.status === 'in_progress') {
                statusBadge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6">In Progress</span>';
            } else if (p.status === 'cancelled') {
                statusBadge = '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-6">Cancelled</span>';
            } else {
                statusBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">Planned</span>';
            }

            let rollRows = rolls.map((r, idx) => {
                const hier = [r.category_name, r.subcategory_name, r.subsub_name].filter(Boolean).join(' > ') || '-';
                const styleLabel = r.catalog_style_name ? `<span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-tag-fill me-1"></i>${r.catalog_style_code ? '[' + r.catalog_style_code + '] ' : ''}${r.catalog_style_name}</span>` : '<span class="text-muted">General</span>';
                const allocQtyInt = Math.floor(parseFloat(r.allocated_qty || 0));
                const totalRollQtyInt = Math.floor(parseFloat(r.total_roll_qty || 0));
                const weightVal = parseFloat(r.roll_weight || 0);
                const priceVal = parseFloat(r.roll_price || 0);
                const unitLabel = r.unit || 'pcs';
                let selSizes = [];
                try {
                    const parsed = typeof r.selected_sizes === 'string' ? JSON.parse(r.selected_sizes || '[]') : (r.selected_sizes || []);
                    if (Array.isArray(parsed)) selSizes = parsed;
                } catch (e) {}
                const attrBadges = selSizes.length
                    ? selSizes.map(s => `<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle me-1 mb-1">${String(s).replace(/</g, '&lt;')}</span>`).join('')
                    : '<span class="text-muted">-</span>';
                return `
                    <tr>
                        <td class="text-center font-monospace text-muted">${idx + 1}</td>
                        <td class="fw-bold font-monospace text-dark">${r.roll_piece_tag || r.original_piece_tag || '-'}</td>
                        <td class="text-dark">${r.fabric_name || r.roll_material || 'Fabric Roll'}</td>
                        <td class="text-center">${r.color ? `<span class="badge bg-light text-secondary border">${r.color}</span>` : '<span class="text-muted">-</span>'}</td>
                        <td class="text-end"><span class="fw-bold text-primary">${allocQtyInt} ${unitLabel}</span> <span class="text-muted">/ ${totalRollQtyInt} ${unitLabel}</span></td>
                        <td class="text-end font-monospace text-dark">${weightVal > 0 ? weightVal.toFixed(2) + ' kg' : '-'}</td>
                        <td class="text-end font-monospace fw-semibold text-dark">${priceVal > 0 ? '₹' + priceVal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '-'}</td>
                        <td class="text-end"><span class="fw-bold text-success">${parseInt(r.target_pieces || 0)}</span> <span class="text-muted">pcs</span></td>
                        <td>${styleLabel}</td>
                        <td class="text-secondary"><i class="bi bi-diagram-3 me-1"></i>${hier}</td>
                        <td>${attrBadges}</td>
                    </tr>
                `;
            }).join('');

            container.innerHTML = `
                <style>
                    .prog-view-table > :not(caption) > * > * {
                        padding: 0.28rem 0.48rem;
                        vertical-align: middle;
                        line-height: 1.25;
                    }
                    .prog-view-label {
                        font-size: 0.65rem;
                        text-transform: uppercase;
                        letter-spacing: 0.03em;
                        color: #64748b;
                        font-weight: 600;
                        display: block;
                        margin-bottom: 1px;
                    }
                    #programRollsViewTable {
                        font-size: 0.78rem;
                        font-variant-numeric: tabular-nums;
                    }
                    #programRollsViewTable > :not(caption) > * > * {
                        padding: 0.24rem 0.42rem;
                        vertical-align: middle;
                        line-height: 1.25;
                        white-space: nowrap;
                    }
                    #programRollsViewTable thead th {
                        font-size: 0.68rem;
                        letter-spacing: 0.03em;
                        padding-top: 0.34rem;
                        padding-bottom: 0.34rem;
                    }
                    #programRollsViewTable .badge {
                        font-size: 0.68rem;
                        padding: 0.22em 0.45em;
                    }
                </style>
                <div class="table-responsive border rounded-3 mb-3">
                    <table class="table table-sm table-bordered mb-0 small prog-view-table">
                        <tbody>
                            <tr>
                                <td>
                                    <span class="prog-view-label">Program #</span>
                                    <span class="badge bg-dark font-monospace">${p.program_no}</span>
                                </td>
                                <td>
                                    <span class="prog-view-label">Program Name</span>
                                    <span class="fw-bold text-dark">${p.program_name || 'Production Program'}</span>
                                </td>
                                <td>
                                    <span class="prog-view-label">Planner</span>
                                    <span class="fw-semibold text-dark"><i class="bi bi-person me-1 text-muted"></i>${p.planner_name || 'Planner'}</span>
                                </td>
                                <td>
                                    <span class="prog-view-label">Manufacturing Schedule</span>
                                    <span class="fw-semibold text-dark text-nowrap"><i class="bi bi-calendar-event me-1 text-primary"></i>${p.start_date || '-'} &rarr; ${p.target_date || '-'}</span>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <span class="prog-view-label">Allocated Fabric Weight</span>
                                    <span class="fw-bold text-primary font-monospace">${totalAllocatedWeight.toFixed(2)} kg</span>
                                </td>
                                <td>
                                    <span class="prog-view-label">Assigned Fabric Rolls</span>
                                    <span class="fw-bold text-dark font-monospace">${assignedRollSummary}</span>
                                </td>
                                <td colspan="2">
                                    <span class="prog-view-label">Cutting History</span>
                                    <span class="fw-bold text-success font-monospace">${cutting.total_lots || 0} Lot</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-bold text-dark mb-2 small text-uppercase d-flex align-items-center gap-1" style="letter-spacing: 0.03em;">
                    <i class="bi bi-layers-fill text-primary"></i> Assigned Fabric Rolls &amp; 3-Tier Categorization
                </h6>
                <div class="table-responsive border rounded-3 mb-0">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0 small" id="programRollsViewTable">
                        <thead class="table-light text-uppercase text-secondary">
                            <tr>
                                <th class="text-center" style="width: 34px;">#</th>
                                <th>Roll Tag</th>
                                <th>Material</th>
                                <th class="text-center">Color</th>
                                <th class="text-end">Allocated / Total</th>
                                <th class="text-end">Weight</th>
                                <th class="text-end">Price</th>
                                <th class="text-end">Target</th>
                                <th>Catalog Style</th>
                                <th>3-Tier Hierarchy</th>
                                <th>Attributes / Sizes</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${rollRows || '<tr><td colspan="11" class="text-center py-3 text-muted">No rolls assigned.</td></tr>'}
                        </tbody>
                    </table>
                </div>
            `;

            actionsContainer.innerHTML = '';
        })
        .catch(err => {
            container.innerHTML = `<div class="alert alert-danger">Network error loading program details.</div>`;
        });
}

function confirmDeleteProgram(id, no, name) {
    document.getElementById('deleteProgramId').value = id;
    document.getElementById('deleteProgramCode').textContent = no;
    document.getElementById('deleteProgramTitle').textContent = name ? `Delete "${name}"?` : 'Delete Program?';
    new bootstrap.Modal(document.getElementById('modalDeleteProgram')).show();
}
</script>
