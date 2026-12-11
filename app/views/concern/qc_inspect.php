<?php $isReview = strtoupper((string)$qc['status']) !== 'PENDING'; ?>
<?php
// app/views/concern/qc_inspect.php
// 2D QR Garment Scanner Inspection View (Matches Screenshot 4)
?>
<style>
.qc-inspect-table-format {
    border-collapse: collapse;
    font-size: 0.84rem;
}
.qc-inspect-table-format thead th {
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
.qc-inspect-table-format tbody td {
    padding: 0.5rem 0.75rem;
    border-color: #e2e8f0 !important;
    vertical-align: middle;
    white-space: nowrap;
}
.qc-inspect-table-format tbody tr:hover {
    background-color: #f8fafc;
}
</style>
<div class="container-fluid px-3 pt-1 pb-3">

    <!-- Top Info Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h5 class="fw-bold mb-0 text-dark">
                Dynamic 2D QR Piece Inspection for <?= htmlspecialchars($qc['stitching_batch_no'] ?: $qc['qc_no']) ?>
            </h5>
            <div class="text-muted small">Program: <?= htmlspecialchars(($qc['program_no'] ?? 'PRG') . ' — ' . ($qc['program_name'] ?? 'Production Program')) ?> &bull; Inspector: <?= htmlspecialchars($qc['inspector_name'] ?? 'System Administrator') ?></div>
        </div>
        <div>
            <a href="<?= \App\Core\Controller::url('/production/qc') ?>" class="btn btn-outline-secondary btn-sm px-3 fw-semibold">
                <i class="bi bi-x-circle me-1"></i> Exit Inspection
            </a>
        </div>
    </div>

    <!-- Compact Inline QR Scan Bar -->
    <div class="row g-2 align-items-center mb-3">
        <div class="col-md-9 col-sm-8">
            <div class="input-group input-group-sm shadow-sm">
                <span class="input-group-text bg-white border-end-0 text-primary">
                    <i class="bi bi-upc-scan"></i>
                </span>
                <input type="text" id="inputQrScanner" class="form-control border-start-0 font-monospace fw-semibold"
                       placeholder="Scan QR sticker tag (e.g. <?= htmlspecialchars($pieces[0]['tag_code'] ?? 'GRMV010') ?>)..."
                       autofocus autocomplete="off">
            </div>
        </div>
        <div class="col-md-3 col-sm-4">
            <button type="button" class="btn btn-primary btn-sm w-100 fw-semibold shadow-sm d-flex align-items-center justify-content-center gap-1" onclick="onScanLocate()">
                <i class="bi bi-search"></i> Scan &amp; Locate
            </button>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- PIECE TABLE & FILTER TABS                  -->
    <!-- ========================================== -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-grid-3x3 text-primary"></i>
                <h6 class="mb-0 fw-bold text-dark">Dynamically Fetched Products &amp; Inspection</h6>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace" style="font-size:0.75rem;">
                    <?= count(array_unique(array_filter(array_column($pieces, 'catalog_name')))) ?: 1 ?> Catalog(s)
                </span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-success fw-bold px-3 shadow-sm" <?= $isReview ? 'disabled' : '' ?> onclick="passAllPieces()">
                    <i class="bi bi-check2-all me-1"></i> Pass All
                </button>
            </div>
        </div>

        <!-- Filter Tabs (Matches Image 4) -->
        <div class="px-3 pt-3 pb-2 border-bottom bg-light bg-opacity-25">
            <ul class="nav nav-pills gap-1" id="filterTabs">
                <li class="nav-item">
                    <button class="nav-link active px-3 py-1.5 fw-semibold small" onclick="filterPieces('all', this)" id="tabAll">
                        All (<span id="cntAll"><?= count($pieces) ?></span>)
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link px-3 py-1.5 fw-semibold small text-success" onclick="filterPieces('PASSED', this)" id="tabPassed">
                        <i class="bi bi-check-circle me-1"></i> Passed (<span id="cntPassed"><?= count(array_filter($pieces, fn($p) => $p['verdict'] === 'PASSED')) ?></span>)
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link px-3 py-1.5 fw-semibold small text-secondary" onclick="filterPieces('PENDING', this)" id="tabPending">
                        <i class="bi bi-clock-history me-1"></i> Pending (<span id="cntPending"><?= count(array_filter($pieces, fn($p) => $p['verdict'] === 'PENDING')) ?></span>)
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link px-3 py-1.5 fw-semibold small text-danger" onclick="filterPieces('REJECTED', this)" id="tabRejected">
                        <i class="bi bi-x-circle me-1"></i> Rejected (<span id="cntRejected"><?= count(array_filter($pieces, fn($p) => $p['verdict'] === 'REJECTED')) ?></span>)
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link px-3 py-1.5 fw-semibold small text-warning" onclick="filterPieces('REWORK', this)" id="tabRework">
                        <i class="bi bi-arrow-repeat me-1"></i> Rework (<span id="cntRework"><?= count(array_filter($pieces, fn($p) => $p['verdict'] === 'REWORK')) ?></span>)
                    </button>
                </li>
            </ul>
        </div>

        <!-- Pieces Table -->
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 540px; overflow-y: auto;">
                <table class="table table-bordered table-striped table-hover table-sm align-middle mb-0 qc-inspect-table-format" id="tablePieces">
                    <thead class="sticky-top" style="z-index: 5;">
                        <tr>
                            <th class="text-center" style="width: 48px;">#</th>
                            <th>Tag Code</th>
                            <th>Catalog &amp; Variant</th>
                            <th class="text-center" style="width: 115px;">QC Verdict</th>
                            <th style="min-width: 240px;">Defect / Rework Reason &amp; Notes</th>
                            <th class="text-center" style="width: 230px;">Piece QC Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyPieces">
                        <?php foreach ($pieces as $idx => $p):
                            $catName = $p['catalog_name'] ?: 'Garment Product';
                            $varMeta = ($p['size'] ?: 'Free') . ' / ' . ($p['color'] ?: 'STD') . ' • #' . (int)$p['piece_number'] . '/' . (int)$p['total_variant_pieces'];
                        ?>
                            <tr id="row_piece_<?= $p['id'] ?>" data-tag="<?= htmlspecialchars($p['tag_code']) ?>" data-verdict="<?= htmlspecialchars($p['verdict']) ?>">
                                <td class="text-center font-monospace fw-bold text-muted">
                                    <?= (int)$p['piece_number'] ?>
                                </td>
                                <td class="font-monospace fw-bold text-dark">
                                    <?= htmlspecialchars($p['tag_code']) ?>
                                </td>
                                <td>
                                    <div class="text-truncate" style="max-width: 280px;" title="<?= htmlspecialchars($catName . ' (' . $varMeta . ')') ?>">
                                        <span class="fw-semibold text-primary"><?= htmlspecialchars($catName) ?></span>
                                        <span class="text-muted small ms-1">(<?= htmlspecialchars($p['size'] ?: 'Free') ?> / <?= htmlspecialchars($p['color'] ?: 'STD') ?> • #<?= (int)$p['piece_number'] ?>/<?= (int)$p['total_variant_pieces'] ?>)</span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <?php
                                    $vClass = 'bg-secondary';
                                    if ($p['verdict'] === 'PASSED') $vClass = 'bg-success';
                                    elseif ($p['verdict'] === 'REJECTED') $vClass = 'bg-danger';
                                    elseif ($p['verdict'] === 'REWORK') $vClass = 'bg-warning text-dark';
                                    ?>
                                    <span class="badge <?= $vClass ?> px-2.5 py-1 font-monospace fw-bold verdict-badge" id="badge_v_<?= $p['id'] ?>">
                                        <?= htmlspecialchars($p['verdict']) ?>
                                    </span>
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm input-defect-note" 
                                           id="note_<?= $p['id'] ?>"
                                           value="<?= htmlspecialchars($p['defect_reason'] ?? '') ?>" 
                                           placeholder="Specific defect / rework notes...">
                                </td>
                                <td class="text-center">
                                    <fieldset class="btn-group btn-group-sm flex-nowrap" <?= $isReview && !in_array($p['verdict'], ['REJECTED','REWORK'], true) ? 'disabled' : '' ?>>
                                        <button type="button" class="btn btn-outline-success fw-semibold text-nowrap px-2.5" onclick="setPieceVerdict(<?= $p['id'] ?>, 'PASSED')" title="Pass Garment">
                                            <i class="bi bi-check-lg me-1"></i>Pass
                                        </button>
                                        <button type="button" class="btn btn-outline-danger fw-semibold text-nowrap px-2.5" 
                                                onclick="openRejectModal(<?= $p['id'] ?>, '<?= htmlspecialchars($p['tag_code'], ENT_QUOTES) ?>', '<?= htmlspecialchars(($p['size'] ?: 'STD') . ' / ' . ($p['color'] ?: 'STD'), ENT_QUOTES) ?>')" 
                                                title="Reject / Damage">
                                            <i class="bi bi-x-lg"></i> Reject
                                        </button>
                                        <button type="button" class="btn btn-outline-warning fw-semibold px-2.5 py-1 text-dark" 
                                                onclick="openReworkModal(<?= $p['id'] ?>, '<?= htmlspecialchars($p['tag_code'], ENT_QUOTES) ?>', '<?= htmlspecialchars(($p['size'] ?: 'STD') . ' / ' . ($p['color'] ?: 'STD'), ENT_QUOTES) ?>')" 
                                                title="Send to Rework">
                                            <i class="bi bi-arrow-repeat"></i> Rework
                                        </button>
                                    </fieldset>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bottom Action Bar -->
        <div class="card-footer bg-white border-top py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <a href="<?= \App\Core\Controller::url('/production/qc') ?>" class="btn btn-outline-secondary px-4 fw-semibold">
                Cancel
            </a>

            <form action="<?= \App\Core\Controller::url('/production/qc/save-inspection') ?>" method="POST" id="formCompleteInspection" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="qc_id" value="<?= (int)$qc['id'] ?>">
                <?php if ($isReview): ?><input type="hidden" name="review_decisions"><?php endif; ?>
                <button type="submit" id="saveInspectionButton" class="btn btn-success px-4 py-2 fw-semibold shadow-sm fs-6">
                    <i class="bi bi-save me-1"></i> Save Inspection
                </button>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: REJECT GARMENT & CAPTURE DEFECT (Screenshot 1)   -->
<!-- ======================================================== -->
<div class="modal fade" id="modalRejectGarment" tabindex="-1" aria-labelledby="modalRejectGarmentLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <!-- Modal Header (Red header with Warning icon and title) -->
            <div class="modal-header py-3 px-4 text-white d-flex align-items-center justify-content-between" style="background-color: #ef4444;">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="modalRejectGarmentLabel">Reject Garment &amp; Capture Defect</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="rejectPieceId" value="">

                <!-- Garment Tag Code & Size -->
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">Garment Tag Code &amp; Size</label>
                    <div class="p-2.5 bg-light rounded-3 border d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark font-monospace" id="rejectPieceVariantDesc">-</span>
                        <span class="badge bg-dark font-monospace px-2 py-1 text-white" id="rejectPieceTagCode">-</span>
                    </div>
                </div>

                <!-- Defect Classification Reason -->
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">Defect Classification Reason</label>
                    <select class="form-select" id="rejectReasonSelect" onchange="onRejectReasonChange(this)">
                        <option value="">-- Choose Reason --</option>
                        <option value="Fabric Tear / Hole">Fabric Tear / Hole</option>
                        <option value="Severe Stains / Soil">Severe Stains / Soil</option>
                        <option value="Color Bleed / Dye Variation">Color Bleed / Dye Variation</option>
                        <option value="Severe Cutting Mistake / Asymmetry">Severe Cutting Mistake / Asymmetry</option>
                        <option value="Wrong Measurements Out of Tolerance">Wrong Measurements Out of Tolerance</option>
                        <option value="Permanent Fabric Damage">Permanent Fabric Damage</option>
                        <option value="Broken Needle / Needle Holes">Broken Needle / Needle Holes</option>
                        <option value="Other Irreparable Defect">Other Irreparable Defect</option>
                    </select>
                </div>

                <!-- Specific Defect Notes (Optional) -->
                <div class="mb-2">
                    <label class="form-label small fw-bold text-dark mb-1">Specific Defect Notes (Optional)</label>
                    <textarea class="form-control" id="rejectDefectNotes" rows="3" placeholder="e.g. Left sleeve seam loose, needs restitching..."></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light px-4 py-3 d-flex justify-content-end gap-2 border-top">
                <button type="button" class="btn btn-outline-secondary px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger px-4 fw-semibold d-flex align-items-center gap-1.5" style="background-color: #ef4444; border-color: #ef4444;" onclick="submitRejectModal()">
                    <i class="bi bi-x-circle"></i> Record Rejection
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: SEND GARMENT FOR REWORK / ALTERATION (Screenshot 2) -->
<!-- ======================================================== -->
<div class="modal fade" id="modalReworkGarment" tabindex="-1" aria-labelledby="modalReworkGarmentLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <!-- Modal Header (Yellow/Amber header with Repeat/Alteration icon) -->
            <div class="modal-header py-3 px-4 text-dark d-flex align-items-center justify-content-between" style="background-color: #f59e0b;">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-arrow-repeat fs-5 fw-bold"></i>
                    <h5 class="modal-title fw-bold fs-6 mb-0 text-white" id="modalReworkGarmentLabel">Send Garment for Rework / Alteration</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="reworkPieceId" value="">

                <!-- Garment Tag Code & Size -->
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">Garment Tag Code &amp; Size</label>
                    <div class="p-2.5 bg-light rounded-3 border d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark font-monospace" id="reworkPieceVariantDesc">-</span>
                        <span class="badge bg-dark font-monospace px-2 py-1 text-white" id="reworkPieceTagCode">-</span>
                    </div>
                </div>

                <!-- Rework / Repair Reason -->
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">Rework / Repair Reason</label>
                    <select class="form-select" id="reworkReasonSelect" onchange="onReworkReasonChange(this)">
                        <option value="">-- Choose Reason --</option>
                        <option value="Loose Stitching / Seam Open">Loose Stitching / Seam Open</option>
                        <option value="Skipped Stitches">Skipped Stitches</option>
                        <option value="Button / Zipper Defect (Needs Replacement)">Button / Zipper Defect (Needs Replacement)</option>
                        <option value="Puckering at Hem / Collar">Puckering at Hem / Collar</option>
                        <option value="Label Missing or Misaligned">Label Missing or Misaligned</option>
                        <option value="Minor Stain (Washable / Spot Clean)">Minor Stain (Washable / Spot Clean)</option>
                        <option value="Loose Thread Trimming Required">Loose Thread Trimming Required</option>
                        <option value="Pressing / Ironing Wrinkles">Pressing / Ironing Wrinkles</option>
                        <option value="Other Alteration Required">Other Alteration Required</option>
                    </select>
                </div>

                <!-- Specific Repair Instructions (Optional) -->
                <div class="mb-2">
                    <label class="form-label small fw-bold text-dark mb-1">Specific Repair Instructions (Optional)</label>
                    <textarea class="form-control" id="reworkRepairNotes" rows="3" placeholder="e.g. Left sleeve seam loose, needs restitching..."></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light px-4 py-3 d-flex justify-content-end gap-2 border-top">
                <button type="button" class="btn btn-outline-secondary px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning px-4 fw-semibold text-white d-flex align-items-center gap-1.5" style="background-color: #f59e0b; border-color: #f59e0b;" onclick="submitReworkModal()">
                    <i class="bi bi-arrow-repeat"></i> Mark for Rework
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Confirm Pass All Pending Pieces -->
<div class="modal fade" id="modalPassAllConfirm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-success text-white py-3">
                <h6 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-check2-all"></i> Confirm Pass All
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="rounded-circle bg-success-subtle text-success d-inline-flex align-items-center justify-content-center mb-3" style="width: 52px; height: 52px;">
                    <i class="bi bi-check-circle-fill fs-3"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">Mark all pending pieces as PASSED?</h6>
                <p class="text-muted small mb-0">
                    <strong id="passAllPendingCountText">0</strong> pending piece(s) will be marked as <strong>PASSED</strong>.
                </p>
            </div>
            <div class="modal-footer bg-light border-top px-4 py-2.5 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary px-3 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-success px-3 fw-semibold" id="btnConfirmPassAll" onclick="executePassAllPieces()">
                    <i class="bi bi-check2-all me-1"></i> Yes, Pass All
                </button>
            </div>
        </div>
    </div>
</div>

<!-- JAVASCRIPT LOGIC -->
<script>
let currentFilter = 'all';

function filterPieces(verdict, btnElem) {
    currentFilter = verdict;
    document.querySelectorAll('#filterTabs .nav-link').forEach(el => el.classList.remove('active'));
    if (btnElem) btnElem.classList.add('active');

    const rows = document.querySelectorAll('#tbodyPieces tr');
    rows.forEach(tr => {
        const v = tr.dataset.verdict;
        if (verdict === 'all' || v === verdict) {
            tr.style.display = '';
        } else {
            tr.style.display = 'none';
        }
    });
}

function onScanLocate() {
    const input = document.getElementById('inputQrScanner');
    let val = input.value.trim().toUpperCase();
    if (!val) return;

    // Support both raw variant code and code with piece suffix
    let baseVal = val;
    if (baseVal.match(/-\d{1,4}$/)) {
        baseVal = baseVal.replace(/-\d{1,4}$/, '');
    }

    let candidateRows = [];
    document.querySelectorAll('#tbodyPieces tr').forEach(tr => {
        const tag = (tr.dataset.tag || '').toUpperCase();
        if (tag === val || tag === baseVal || tag.includes(val) || tag.includes(baseVal)) {
            candidateRows.push(tr);
        }
    });

    if (candidateRows.length > 0) {
        // Priority 1: Pick the first matching garment that is still PENDING inspection
        let matchedRow = candidateRows.find(tr => tr.dataset.verdict === 'PENDING');
        // Priority 2: If all are already inspected, focus the first candidate
        if (!matchedRow) {
            matchedRow = candidateRows[0];
        }

        matchedRow.style.display = '';
        matchedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        matchedRow.classList.add('table-warning');
        setTimeout(() => matchedRow.classList.remove('table-warning'), 2500);

        // Focus defect note or action
        const noteInput = matchedRow.querySelector('.input-defect-note');
        if (noteInput) noteInput.focus();
        input.value = '';
    } else {
        alert('QR Sticker Tag "' + val + '" not found in this QC inspection batch.');
        input.select();
    }
}

// Scanner enter key
const scannerInputEl = document.getElementById('inputQrScanner');
if (scannerInputEl) {
    scannerInputEl.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            onScanLocate();
        }
    });
}

const pendingVerdictRequests = new Set();
const saveInspectionButton = document.getElementById('saveInspectionButton');
let submitAfterVerdictsComplete = false;

function trackVerdictRequest(request) {
    let trackedRequest;
    trackedRequest = request.finally(() => {
        pendingVerdictRequests.delete(trackedRequest);
        saveInspectionButton.disabled = pendingVerdictRequests.size > 0;
    });
    pendingVerdictRequests.add(trackedRequest);
    saveInspectionButton.disabled = true;
    return trackedRequest;
}

const reviewDraft = <?= $isReview ? '{}' : 'null' ?>;
function setPieceVerdict(pieceId, verdict, explicitNote = null) {
    const note = explicitNote !== null ? explicitNote : (document.getElementById('note_' + pieceId)?.value || '');

    if (reviewDraft) {
        const row = document.getElementById('row_piece_' + pieceId);
        const original = row.dataset.original || row.dataset.verdict;
        row.dataset.original = original;
        row.dataset.verdict = verdict;
        if (original === verdict) delete reviewDraft[pieceId];
        else reviewDraft[pieceId] = {original, verdict, note};
        const badge = row.querySelector('.verdict-badge');
        badge.textContent = verdict;
        badge.className = 'badge verdict-badge ' + ({PASSED:'bg-success', REJECTED:'bg-danger', REWORK:'bg-warning text-dark'})[verdict];
        const rows = Array.from(document.querySelectorAll('#tbodyPieces tr[data-verdict]'));
        const counts = {total: rows.length};
        rows.forEach(r => { const key = r.dataset.verdict.toLowerCase(); counts[key] = (counts[key] || 0) + 1; });
        updateBadgeCounts(counts);
        if (currentFilter !== 'all' && currentFilter !== verdict) row.style.display = 'none';
        return Promise.resolve(true);
    }
    const formData = new FormData();
    formData.append('csrf_token', '<?= htmlspecialchars($csrfToken) ?>');
    formData.append('piece_id', pieceId);
    formData.append('verdict', verdict);
    formData.append('defect_reason', note);

    return trackVerdictRequest(fetch('<?= \App\Core\Controller::url('/production/qc/update-piece') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(res => {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
    })
    .then(data => {
        if (data.success) {
            const tr = document.getElementById('row_piece_' + pieceId);
            tr.dataset.verdict = verdict;

            const badge = document.getElementById('badge_v_' + pieceId);
            badge.textContent = verdict;
            badge.className = 'badge px-3 py-1.5 font-monospace fw-bold verdict-badge ' +
                (verdict === 'PASSED' ? 'bg-success' : (verdict === 'REJECTED' ? 'bg-danger' : (verdict === 'REWORK' ? 'bg-warning text-dark' : 'bg-secondary')));

            const noteInput = document.getElementById('note_' + pieceId);
            if (noteInput && note) {
                noteInput.value = note;
            }

            if (data.counts) {
                updateBadgeCounts(data.counts);
            }

            // If a filter is currently active, hide row if not matched
            if (currentFilter !== 'all' && currentFilter !== verdict) {
                tr.style.display = 'none';
            }
            return true;
        } else {
            alert(data.message || 'Error updating piece verdict.');
            return false;
        }
    })
    .catch(err => {
        console.error(err);
        alert('Network or server error updating piece verdict.');
        return false;
    }));
}

// Modal open and submit functions for Reject
function openRejectModal(pieceId, tagCode, variantDesc) {
    document.getElementById('rejectPieceId').value = pieceId;
    document.getElementById('rejectPieceTagCode').textContent = tagCode;
    document.getElementById('rejectPieceVariantDesc').textContent = variantDesc;
    document.getElementById('rejectReasonSelect').value = '';
    
    // Pre-fill existing note if available
    const existingNote = document.getElementById('note_' + pieceId)?.value || '';
    document.getElementById('rejectDefectNotes').value = existingNote;

    const modal = new bootstrap.Modal(document.getElementById('modalRejectGarment'));
    modal.show();
}

function onRejectReasonChange(sel) {
    const reason = sel.value;
    const noteArea = document.getElementById('rejectDefectNotes');
    if (reason && !noteArea.value.trim()) {
        noteArea.value = reason;
    }
}

function submitRejectModal() {
    const pieceId = document.getElementById('rejectPieceId').value;
    const reasonSelect = document.getElementById('rejectReasonSelect').value;
    const notes = document.getElementById('rejectDefectNotes').value.trim();

    let fullReason = reasonSelect;
    if (notes && notes !== reasonSelect) {
        fullReason = reasonSelect ? (reasonSelect + ' - ' + notes) : notes;
    } else if (!fullReason) {
        fullReason = notes || 'Defect';
    }

    const modalEl = document.getElementById('modalRejectGarment');
    const modalInstance = bootstrap.Modal.getInstance(modalEl);
    if (modalInstance) {
        modalInstance.hide();
    }

    setPieceVerdict(pieceId, 'REJECTED', fullReason);
}

// Modal open and submit functions for Rework
function openReworkModal(pieceId, tagCode, variantDesc) {
    document.getElementById('reworkPieceId').value = pieceId;
    document.getElementById('reworkPieceTagCode').textContent = tagCode;
    document.getElementById('reworkPieceVariantDesc').textContent = variantDesc;
    document.getElementById('reworkReasonSelect').value = '';
    
    // Pre-fill existing note if available
    const existingNote = document.getElementById('note_' + pieceId)?.value || '';
    document.getElementById('reworkRepairNotes').value = existingNote;

    const modal = new bootstrap.Modal(document.getElementById('modalReworkGarment'));
    modal.show();
}

function onReworkReasonChange(sel) {
    const reason = sel.value;
    const noteArea = document.getElementById('reworkRepairNotes');
    if (reason && !noteArea.value.trim()) {
        noteArea.value = reason;
    }
}

function submitReworkModal() {
    const pieceId = document.getElementById('reworkPieceId').value;
    const reasonSelect = document.getElementById('reworkReasonSelect').value;
    const notes = document.getElementById('reworkRepairNotes').value.trim();

    let fullReason = reasonSelect;
    if (notes && notes !== reasonSelect) {
        fullReason = reasonSelect ? (reasonSelect + ' - ' + notes) : notes;
    } else if (!fullReason) {
        fullReason = notes || 'Alteration Required';
    }

    const modalEl = document.getElementById('modalReworkGarment');
    const modalInstance = bootstrap.Modal.getInstance(modalEl);
    if (modalInstance) {
        modalInstance.hide();
    }

    setPieceVerdict(pieceId, 'REWORK', fullReason);
}

function passAllPieces() {
    const pendingEl = document.getElementById('cntPending');
    const pendingCountText = document.getElementById('passAllPendingCountText');
    if (pendingCountText && pendingEl) {
        pendingCountText.textContent = pendingEl.textContent.trim();
    }
    const modalEl = document.getElementById('modalPassAllConfirm');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function executePassAllPieces() {
    const modalEl = document.getElementById('modalPassAllConfirm');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
    }

    const formData = new FormData();
    formData.append('csrf_token', '<?= htmlspecialchars($csrfToken) ?>');
    formData.append('qc_id', '<?= (int)$qc['id'] ?>');

    return trackVerdictRequest(fetch('<?= \App\Core\Controller::url('/production/qc/pass-all') ?>', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(res => {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
    })
    .then(data => {
        if (data.success) {
            document.querySelectorAll('#tbodyPieces tr').forEach(tr => {
                if (tr.dataset.verdict === 'PENDING') {
                    tr.dataset.verdict = 'PASSED';
                    const badge = tr.querySelector('.verdict-badge');
                    if (badge) {
                        badge.textContent = 'PASSED';
                        badge.className = 'badge bg-success px-3 py-1.5 font-monospace fw-bold verdict-badge';
                    }
                }
            });
            if (data.counts) updateBadgeCounts(data.counts);
            return true;
        } else {
            alert(data.message || 'Error updating pieces.');
            return false;
        }
    })
    .catch(err => {
        console.error(err);
        alert('Network or server error updating pieces.');
        return false;
    }));
}

document.getElementById('formCompleteInspection').addEventListener('submit', async function(event) {
    if (submitAfterVerdictsComplete) {
        submitAfterVerdictsComplete = false;
        return;
    }

    event.preventDefault();
    if (pendingVerdictRequests.size > 0) {
        const results = await Promise.all(Array.from(pendingVerdictRequests));
        if (results.some(result => !result)) return;
    }

    const pendingCount = document.querySelectorAll('#tbodyPieces tr[data-verdict="PENDING"]').length;
    if (pendingCount > 0) {
        alert(`Record a verdict for each of the ${pendingCount} remaining garments before saving. Use Pass All only if every remaining garment passes.`);
        return;
    }

    if (reviewDraft) {
        if (!Object.keys(reviewDraft).length) { alert('Choose a new verdict before saving.'); return; }
        this.elements.review_decisions.value = JSON.stringify(reviewDraft);
    }
    submitAfterVerdictsComplete = true;
    this.requestSubmit();
});

function updateBadgeCounts(counts) {
    if (!counts) return;
    document.getElementById('cntAll').textContent = counts.total || 0;
    document.getElementById('cntPassed').textContent = counts.passed || 0;
    document.getElementById('cntPending').textContent = counts.pending || 0;
    document.getElementById('cntRejected').textContent = counts.rejected || 0;
    document.getElementById('cntRework').textContent = counts.rework || 0;
}
</script>
