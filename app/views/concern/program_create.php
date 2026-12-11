<?php
// app/views/concern/program_create.php - Create Production Program with Multi-Roll Allocation & Out-of-Qty Tracking
?>
<div class="container-fluid px-0">
    <!-- Breadcrumbs matching Image 2 -->
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb small mb-1">
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/') ?>" class="text-decoration-none text-muted">Home</a></li>
            <li class="breadcrumb-item text-muted">Production</li>
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/production/catalog?tab=programs') ?>" class="text-decoration-none text-muted">Programs</a></li>
            <li class="breadcrumb-item active fw-semibold text-dark" aria-current="page">Create Program</li>
        </ol>
    </nav>

    <!-- Header Section matching Image 2 -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-3">
            <div class="p-2 rounded-3 bg-primary-subtle text-primary border border-primary-subtle shadow-xs">
                <i class="bi bi-calendar-plus fs-4"></i>
            </div>
            <div>
                <h4 class="fw-bold mb-0 text-dark">Create Production Program</h4>
            </div>
        </div>
        <div>
            <a href="<?= \App\Core\Controller::url('/production/catalog?tab=programs') ?>" class="btn btn-outline-secondary rounded-3 d-inline-flex align-items-center gap-2 shadow-sm fw-semibold">
                <i class="bi bi-arrow-left"></i> Back to Programs
            </a>
        </div>
    </div>

    <!-- Main Form matching Image 2 layout -->
    <form action="<?= \App\Core\Controller::url('/production/programs/store') ?>" method="POST" id="formCreateProgram" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">

        <div class="row g-4">
            <!-- ========================================== -->
            <!-- LEFT COLUMN: SECTION 1 & SECTION 2         -->
            <!-- ========================================== -->
            <div class="col-lg-7">
                
                <!-- 1. PROGRAM OVERVIEW -->
                <div class="card border-0 shadow-sm rounded-3 mb-4">
                    <div class="card-header bg-white py-3 border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-tag-fill text-primary"></i>
                            <h6 class="mb-0 fw-bold text-dark">1. Program Overview</h6>
                        </div>
                        <small class="text-secondary" style="font-size: 0.78rem;">Define the unique program title and reference code.</small>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark mb-1">Program Name <span class="text-danger">*</span></label>
                            <input type="text" name="program_name" id="inputProgramName" class="form-control" placeholder="E.G. SUMMER MATERNITY COLLECTION 2026" required autofocus>
                            <small class="text-muted d-block mt-1" style="font-size: 0.75rem;">Enter a descriptive title for this manufacturing run.</small>
                            <div class="invalid-feedback">Program title is required (minimum 3 characters).</div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-dark mb-1">Program Code / Number <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-muted font-monospace">#</span>
                                    <input type="text" name="program_no" id="inputProgramNo" class="form-control font-monospace fw-bold bg-light" value="<?= htmlspecialchars($suggestedCode) ?>" readonly required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-dark mb-1">Person Name (Planner / Creator) <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-muted"><i class="bi bi-person-fill"></i></span>
                                    <input type="text" name="planner_name" class="form-control bg-light fw-semibold" value="<?= htmlspecialchars($plannerName) ?>" readonly required>
                                </div>
                                <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">Person creating or planning this production program.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. RAW MATERIAL ROLLS & PER-ROLL CATALOG HIERARCHY -->
                <div class="card border-0 shadow-sm rounded-3 mb-4">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi bi-layers-fill text-primary"></i>
                                <h6 class="mb-0 fw-bold text-dark">2. Raw Material Rolls & Per-Roll Catalog Hierarchy</h6>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-primary rounded-3 fw-semibold shadow-xs" id="btnAddRollCard">
                                <i class="bi bi-plus-circle me-1"></i> Add Roll
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        
                        <!-- Scanner Banner matching Image 2 -->
                        <div class="p-3 rounded-3 border mb-4" style="background: #f0fdf4; border-color: #bbf7d0 !important;">
                            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-1">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-upc-scan text-success fs-5"></i>
                                    <span class="fw-bold small text-dark">Scan Fabric Roll Barcode / QR Tag</span>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1" style="font-size: 0.68rem;">Auto-Add Ready</span>
                                </div>
                            </div>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 text-success"><i class="bi bi-qr-code-scan"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="scanRollInput" placeholder="Scan roll QR or type piece tag (e.g. FB1126141) and press Enter to auto-add..." autocomplete="off">
                                <button type="button" class="btn btn-success fw-semibold px-3" id="btnTriggerScan">
                                    <i class="bi bi-check2-circle me-1"></i> Scan / Add
                                </button>
                            </div>
                            <div class="small text-danger mt-1 d-none" id="scanErrorMsg"></div>
                        </div>

                        <!-- Dynamic Rolls Container -->
                        <div id="rollCardsContainer" class="d-flex flex-column gap-3">
                            <!-- Populated dynamically via JavaScript with Roll #1 -->
                        </div>

                        <div class="small text-danger mt-2 d-none" id="rollValidationMsg">
                            <i class="bi bi-exclamation-circle me-1"></i> Please assign at least one raw material fabric roll with valid quantity.
                        </div>
                    </div>
                </div>

            </div>

            <!-- ========================================== -->
            <!-- RIGHT COLUMN: SECTION 3 TIMELINE           -->
            <!-- (SECTION 4 OMITTED AS HIGHLIGHTED IN RED)  -->
            <!-- ========================================== -->
            <div class="col-lg-5">
                
                <!-- 3. PROGRAMMING TIMELINE & SCHEDULING -->
                <div class="card border-0 shadow-sm rounded-3 mb-4">
                    <div class="card-header bg-white py-3 border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-calendar-range-fill text-primary"></i>
                            <h6 class="mb-0 fw-bold text-dark">3. Programming Timeline & Scheduling</h6>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark mb-1">Programming Start Date <span class="text-danger">*</span></label>
                            <input type="date" name="start_date" id="inputStartDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold text-dark mb-1">Target Completion / End Date <span class="text-danger">*</span></label>
                            <input type="date" name="target_date" id="inputTargetDate" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
                            <div class="invalid-feedback">Target date cannot precede start date.</div>
                        </div>
                    </div>
                </div>

                <!-- LIVE FABRIC ROLLS SUMMARY CARD -->
                <div class="card border-0 shadow-sm rounded-3 mb-4 bg-light">
                    <div class="card-header bg-transparent py-3 border-bottom">
                        <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                            <i class="bi bi-calculator text-primary"></i> Program Allocation Summary
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="small text-secondary">Total Rolls Assigned:</span>
                            <span class="fw-bold font-monospace text-dark" id="summaryTotalRolls">0</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="small text-secondary">Total Allocated Qty:</span>
                            <span class="fw-bold font-monospace text-primary fs-6" id="summaryTotalQty">0.00 kg</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="small text-secondary">Total Fabric Weight:</span>
                            <span class="fw-bold font-monospace text-info fs-6" id="summaryTotalWeight">0.00 kg</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center py-2">
                            <span class="small text-secondary">Estimated Fabric Value:</span>
                            <span class="fw-bold font-monospace text-success fs-6" id="summaryTotalValue">₹0.00</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- BOTTOM ACTIONS BAR matching Image 2 -->
        <div class="d-flex justify-content-between align-items-center p-3 bg-white rounded-3 shadow-sm border mt-2">
            <a href="<?= \App\Core\Controller::url('/production/catalog?tab=programs') ?>" class="btn btn-light border px-4 py-2 fw-semibold text-secondary">
                Cancel
            </a>
            <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold shadow-sm d-inline-flex align-items-center gap-2" id="btnSaveProgram">
                <i class="bi bi-check2-circle fs-5"></i> Save Production Program
            </button>
        </div>
    </form>
</div>

<?php $programHierarchyEndpoint = '/api/programs/hierarchy/create'; include __DIR__ . '/partials/program_hierarchy_quick_create.php'; ?>
<?php include __DIR__ . '/partials/program_roll_picker_assets.php'; ?>
<?php include __DIR__ . '/partials/program_catalog_attributes_assets.php'; ?>
<script>
// Available Rolls JSON data from backend with out-of-qty calculations
const availableRollsData = <?= json_encode($availableRolls ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>;
const categoriesData = <?= json_encode($categories ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>;
const catalogsData = <?= json_encode($catalogs ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>;
const CATALOGS = catalogsData;
window.ProgramCatalogAttributes.init(<?= json_encode($hierarchyAttributes ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]' ?>);

let rollCardCounter = 0;

// Dynamic effective balance calculation across all roll cards for a given roll
function getEffectiveRollStock(rollItemId, currentCardElementOrIndex = null) {
    const roll = availableRollsData.find(r => String(r.id) === String(rollItemId));
    if (!roll) return { totalAvailable: 0, allocatedInOthers: 0, remainingForCard: 0, unit: 'pcs' };

    const groupKey = window.ProgramRollPicker.getGroupKey(roll);
    const groupRolls = availableRollsData.filter(r => window.ProgramRollPicker.getGroupKey(r) === groupKey);
    const totalAvailable = groupRolls.reduce((sum, item) => sum + (parseFloat(item.remaining_qty || 0) || 0), 0);
    const unit = roll.unit || 'kg';

    let allocatedInOthers = 0;
    const cards = document.querySelectorAll('.roll-card');
    cards.forEach(card => {
        if (currentCardElementOrIndex !== null && currentCardElementOrIndex !== undefined) {
            if (typeof currentCardElementOrIndex === 'object' && card === currentCardElementOrIndex) return;
            const idx = card.getAttribute('data-index');
            if (String(idx) === String(currentCardElementOrIndex)) return;
        }
        const sel = card.querySelector('.select-roll-item');
        const qtyInp = card.querySelector('.input-allocated-qty');
        const selectedRoll = sel
            ? availableRollsData.find(r => String(r.id) === String(sel.value))
            : null;
        if (selectedRoll && window.ProgramRollPicker.getGroupKey(selectedRoll) === groupKey && qtyInp) {
            const val = parseFloat(qtyInp.value);
            if (!isNaN(val) && val > 0) {
                allocatedInOthers += val;
            }
        }
    });

    const remainingForCard = Math.max(0, totalAvailable - allocatedInOthers);
    return {
        totalAvailable,
        allocatedInOthers,
        remainingForCard,
        unit
    };
}

function createRollCardHtml(index, preselectedRollId = null) {
    const rollOptionsHtml = window.ProgramRollPicker.buildSelectOptionsHtml(availableRollsData, preselectedRollId);

    let catOptionsHtml = '<option value="">-- Select Main Category --</option>';
    categoriesData.forEach(c => {
        catOptionsHtml += `<option value="${c.id}" data-name="${c.name}">${c.name}</option>`;
    });

    return `
        <div class="card border rounded-3 p-3 bg-white roll-card shadow-xs" id="rollCard_${index}" data-index="${index}">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace px-2 py-1">Roll #${index}</span>
                <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 btn-remove-roll" title="Remove this roll">
                    <i class="bi bi-trash me-1"></i> Remove
                </button>
            </div>

            <!-- 1. Select Raw Material Roll * -->
            <div class="row g-2 mb-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-dark mb-1">Supplier Filter</label>
                    <select class="form-select roll-supplier-filter-select">
                        <option value="">All Suppliers</option>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label small fw-semibold text-dark mb-1">Select Raw Material Roll <span class="text-danger">*</span></label>
                    <select name="rolls[${index}][purchase_bill_item_id]" class="form-select select-roll-item d-none" required>
                        ${rollOptionsHtml}
                    </select>
                    <div class="roll-picker-wrap">
                        <button type="button" class="roll-picker-btn" aria-expanded="false">
                            <div class="roll-picker-btn-main"></div>
                            <i class="bi bi-chevron-down text-muted flex-shrink-0 small"></i>
                        </button>
                        <div class="roll-picker-menu d-none">
                            <div class="roll-picker-search-bar">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control border-start-0 ps-0 roll-picker-search" placeholder="Search fabric, color, code, supplier, or bill #...">
                                </div>
                            </div>
                            <div class="roll-picker-list"></div>
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="roll-selected-summary d-none"></div>
                </div>
            </div>

            <!-- 2. Roll Qty, Roll Weight, Roll Price matching Image 1 -->
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold text-dark mb-0">Roll Qty (<span class="roll-unit-label">pcs</span>) <span class="text-danger">*</span></label>
                        <span class="roll-stock-badge text-muted small" style="font-size: 0.72rem;">Stock: 0 pcs</span>
                    </div>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light text-muted"><i class="bi bi-box-seam"></i></span>
                        <input type="number" step="1" min="1" name="rolls[${index}][allocated_qty]" class="form-control input-allocated-qty" placeholder="Select Roll" required>
                        <span class="input-group-text bg-light text-muted roll-unit-text">pcs</span>
                    </div>
                    <small class="text-danger small d-none roll-exceed-msg" style="font-size: 0.70rem;">Exceeds available stock!</small>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-dark mb-1">Roll Weight (kg)</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light text-muted"><i class="bi bi-speedometer2"></i></span>
                        <input type="number" step="0.01" min="0.00" name="rolls[${index}][roll_weight]" class="form-control input-roll-weight bg-light fw-semibold" value="0.00" readonly tabindex="-1" title="Calculated dynamically based on Roll Qty">
                        <span class="input-group-text bg-light text-muted">kg</span>
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-dark mb-1">Roll Price (₹)</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light text-muted">₹</span>
                        <input type="number" step="0.01" min="0.00" name="rolls[${index}][roll_price]" class="form-control input-roll-price font-monospace bg-light fw-bold" value="0.00" readonly tabindex="-1" title="Calculated dynamically based on Roll Qty">
                    </div>
                </div>
            </div>

            <!-- Hidden target pieces input so calculations remain compatible -->
            <input type="hidden" name="rolls[${index}][target_pieces]" class="input-target-pieces" value="0">

            <!-- 3. Catalog Hierarchy for this Roll matching Image 1 -->
            <div class="card border rounded-3 p-3 bg-light">
                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                    <div class="d-flex align-items-center gap-2 small fw-bold text-primary">
                        <i class="bi bi-diagram-3"></i>
                        <span>Catalog Hierarchy for this Roll</span>
                    </div>
                    <span class="badge bg-white text-secondary border roll-catalog-badge">No Catalog Selected</span>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Main Category</label>
                        <input type="text" name="rolls[${index}][category_name]" class="form-control form-control-sm select-roll-cat" list="progCategoryDatalist_${index}" placeholder="Enter Main Category..." autocomplete="off">
                        <datalist id="progCategoryDatalist_${index}">
                            ${(typeof categoriesData !== 'undefined' ? categoriesData : []).map(c => `<option value="${escapeHtml(c.name)}"></option>`).join('')}
                        </datalist>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Sub Category</label>
                        <input type="text" name="rolls[${index}][subcategory_name]" class="form-control form-control-sm select-roll-subcat" list="progSubcategoryDatalist_${index}" placeholder="Enter Sub Category..." autocomplete="off">
                        <datalist id="progSubcategoryDatalist_${index}"></datalist>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Item Name <span class="text-danger">*</span></label>
                        <input type="text" name="rolls[${index}][sub_subcategory_name]" class="form-control form-control-sm select-roll-subsubcat" list="progSubSubcategoryDatalist_${index}" required placeholder="Enter Item Name..." autocomplete="off">
                        <datalist id="progSubSubcategoryDatalist_${index}"></datalist>
                    </div>
                </div>

                <input type="hidden" name="rolls[${index}][catalog_id]" class="select-roll-catalog">

                ${window.ProgramCatalogAttributes.buildSectionHtml(index)}
            </div>
        </div>
    `;
}

document.addEventListener('DOMContentLoaded', function() {
    const rollCardsContainer = document.getElementById('rollCardsContainer');
    const scanRollInput = document.getElementById('scanRollInput');
    const scanErrorMsg = document.getElementById('scanErrorMsg');
    const rollValidationMsg = document.getElementById('rollValidationMsg');

    document.getElementById('btnAddRollCard').addEventListener('click', function() {
        addRollCard();
    });

    // Add first roll card initially
    try {
        addRollCard();
    } catch (e) {
        console.error('Failed to initialize first roll card:', e);
    }

    function addRollCard(preselectedRollId = null) {
        rollCardCounter++;
        const cardHtml = createRollCardHtml(rollCardCounter, preselectedRollId);
        rollCardsContainer.insertAdjacentHTML('beforeend', cardHtml);
        const cardElement = document.getElementById(`rollCard_${rollCardCounter}`);
        bindRollCardEvents(cardElement);

        if (preselectedRollId) {
            const selectEl = cardElement.querySelector('.select-roll-item');
            selectEl.value = preselectedRollId;
            selectEl.dispatchEvent(new Event('change'));
        }
        updateSummary();
        updateAllCreateCardsStock();
    }

    function bindRollCardEvents(card) {
        const rollSelect = card.querySelector('.select-roll-item');
        const stockBadge = card.querySelector('.roll-stock-badge');
        const unitLabels = card.querySelectorAll('.roll-unit-label, .roll-unit-text');
        const allocatedInput = card.querySelector('.input-allocated-qty');
        const weightInput = card.querySelector('.input-roll-weight');
        const priceInput = card.querySelector('.input-roll-price');
        const exceedMsg = card.querySelector('.roll-exceed-msg');
        const removeBtn = card.querySelector('.btn-remove-roll');

        const catalogBadge = card.querySelector('.roll-catalog-badge');
        const catSelect = card.querySelector('.select-roll-cat');
        const subcatSelect = card.querySelector('.select-roll-subcat');
        const subsubcatSelect = card.querySelector('.select-roll-subsubcat');
        const catalogSelect = card.querySelector('.select-roll-catalog');
        window.ProgramCatalogAttributes?.bindCardEvents(card);
        window.ProgramHierarchyQuickCreate?.syncCard(card);

        window.ProgramRollPicker.attach(card, availableRollsData, id => getEffectiveRollStock(id, card));

        // Roll selection change -> auto-populate Qty, Weight, Price, and Catalog
        rollSelect.addEventListener('change', function() {
            const opt = this.selectedOptions[0];
            if (!opt || !opt.value) {
                stockBadge.textContent = 'Stock: 0 pcs';
                stockBadge.className = 'roll-stock-badge text-muted small';
                unitLabels.forEach(el => el.textContent = 'pcs');
                allocatedInput.value = '';
                weightInput.value = '0.00';
                priceInput.value = '0.00';
                catalogBadge.textContent = 'No Catalog Selected';
                catalogBadge.className = 'badge bg-white text-secondary border roll-catalog-badge';
                catSelect.value = '';
                subcatSelect.value = '';
                if (subsubcatSelect) subsubcatSelect.value = '';
                catalogSelect.value = '';
                exceedMsg.classList.add('d-none');
                allocatedInput.classList.remove('is-invalid');
                window.ProgramRollPicker.refreshCard(card, availableRollsData, id => getEffectiveRollStock(id, card));
                updateAllCreateCardsStock(card);
                updateSummary();
                return;
            }

            const rollId = opt.value;
            const stockInfo = getEffectiveRollStock(rollId, card);
            const stock = stockInfo.remainingForCard;
            const unit = stockInfo.unit || opt.getAttribute('data-unit') || 'kg';
            const weight = parseFloat(opt.getAttribute('data-weight') || '0');
            const price = parseFloat(opt.getAttribute('data-price') || '0');

            // 1. Update Unit Labels
            unitLabels.forEach(el => el.textContent = unit);

            // 2. Update Stock Badge with dynamic remaining balance
            if (stock > 0) {
                if (stockInfo.allocatedInOthers > 0) {
                    stockBadge.innerHTML = `Stock: <strong class="text-success">${stock.toFixed(2)} ${unit}</strong> <span class="text-muted small">(${stockInfo.allocatedInOthers.toFixed(2)} in other rolls)</span>`;
                } else {
                    stockBadge.innerHTML = `Stock: <strong class="text-success">${stock.toFixed(2)} ${unit}</strong>`;
                }
            } else {
                stockBadge.innerHTML = `Stock: <strong class="text-danger">0.00 ${unit} (Fully Allocated)</strong>`;
            }

            // 3. Auto-populate Roll Qty (Strict Integer only)
            const intStock = Math.floor(stock);
            if (!allocatedInput.value || parseInt(allocatedInput.value, 10) <= 0) {
                allocatedInput.value = intStock > 0 ? intStock : (stock > 0 ? 1 : '0');
            }
            allocatedInput.max = intStock > 0 ? intStock : '1';
            allocatedInput.step = '1';
            allocatedInput.min = '1';

            // 4 & 5. Dynamically calculate Weight & Price based on selected Qty
            calculateCardWeightAndPrice();

            // Catalog hierarchy is selected explicitly for each program.
            catalogSelect.value = '';
            catalogBadge.textContent = 'No Catalog Selected';
            catalogBadge.className = 'badge bg-white text-secondary border roll-catalog-badge';
            catSelect.value = '';
            subcatSelect.value = '';
            if (subsubcatSelect) subsubcatSelect.value = '';
            window.ProgramCatalogAttributes.syncForCard(card);

            validateRollAllocation(allocatedInput, stock, exceedMsg);
            updateAllCreateCardsStock(card);
            updateSummary();
        });

        function calculateCardWeightAndPrice() {
            const opt = rollSelect.selectedOptions[0];
            if (!opt || !opt.value) {
                weightInput.value = '0.00';
                priceInput.value = '0.00';
                return;
            }

            const qty = parseInt(allocatedInput.value, 10) || 0;
            const unit = (opt.getAttribute('data-unit') || 'kg').toLowerCase();
            const totalQty = parseFloat(opt.getAttribute('data-total') || '0');
            const totalWeight = parseFloat(opt.getAttribute('data-weight') || '0');
            const unitRate = parseFloat(opt.getAttribute('data-price') || '0');

            // 1. Dynamic Weight Calculation based on selected Qty
            let calcWeight = 0;
            if (unit === 'kg') {
                calcWeight = qty;
            } else if (totalQty > 0 && totalWeight > 0) {
                calcWeight = (qty / totalQty) * totalWeight;
            } else if (totalWeight > 0) {
                calcWeight = totalWeight;
            }
            weightInput.value = calcWeight.toFixed(2);

            // 2. Dynamic Price Calculation based on selected Qty
            let calcPrice = 0;
            if (unitRate > 0 && qty > 0) {
                calcPrice = qty * unitRate;
            }
            priceInput.value = calcPrice.toFixed(2);
        }

        allocatedInput.addEventListener('keydown', function(e) {
            if (e.key === '.' || e.key === ',' || e.key === 'e' || e.key === 'E' || e.key === '+' || e.key === '-') {
                e.preventDefault();
            }
        });

        // Allocated Qty input change -> dynamic recalculation of weight & price + validation
        allocatedInput.addEventListener('input', function() {
            let val = this.value;
            if (val.includes('.') || val.includes(',')) {
                val = Math.floor(parseFloat(val)) || '';
                this.value = val;
            }
            if (val !== '' && parseInt(val, 10) < 1) {
                this.value = 1;
            }
            calculateCardWeightAndPrice();
            const opt = rollSelect.selectedOptions[0];
            const rollId = opt ? opt.value : null;
            const stockInfo = rollId ? getEffectiveRollStock(rollId, card) : null;
            const stock = stockInfo ? stockInfo.remainingForCard : 0;

            validateRollAllocation(this, stock, exceedMsg);
            updateAllCreateCardsStock(card);
            updateSummary();
        });

        weightInput.addEventListener('input', updateSummary);
        priceInput.addEventListener('input', updateSummary);

        // 3-Tier category cascade (strictly Catalog Management values only)
        const validateCatalogHierarchyInput = function(inputEl, tierLabel, items) {
            if (!inputEl) return true;
            const raw = String(inputEl.value || '').trim();
            if (!raw) {
                inputEl.classList.remove('is-invalid');
                return true;
            }
            const list = Array.isArray(items) ? items : [];
            const matched = list.find(i => String(i.name || '').trim().toLowerCase() === raw.toLowerCase());
            if (!matched) {
                inputEl.classList.add('is-invalid');
                return false;
            }
            inputEl.value = matched.name;
            inputEl.classList.remove('is-invalid');
            return true;
        };

        const onCategoryChanged = function(validateStrict = false) {
            if (catalogSelect) catalogSelect.value = '';
            if (validateStrict && !validateCatalogHierarchyInput(catSelect, 'Main Category', typeof categoriesData !== 'undefined' ? categoriesData : [])) {
                alert(`Main Category "${catSelect.value.trim()}" does not exist in Catalog Management. Please go to Catalog Management and create it first.`);
                catSelect.value = '';
                catSelect.classList.remove('is-invalid');
            }
            loadSubcatsForCard(catSelect, subcatSelect, subsubcatSelect);
            updateHierarchyBadgeFromCats(catSelect, subcatSelect, subsubcatSelect, catalogBadge, catalogSelect);
        };
        catSelect.addEventListener('change', () => onCategoryChanged(true));
        catSelect.addEventListener('input', () => onCategoryChanged(false));

        const onSubcategoryChanged = function(validateStrict = false) {
            if (catalogSelect) catalogSelect.value = '';
            let subItems = [];
            try { subItems = JSON.parse(subcatSelect.dataset.subcatItems || '[]'); } catch (e) {}
            if (validateStrict && !validateCatalogHierarchyInput(subcatSelect, 'Sub Category', subItems)) {
                alert(`Sub Category "${subcatSelect.value.trim()}" does not exist in Catalog Management. Please go to Catalog Management and create it first.`);
                subcatSelect.value = '';
                subcatSelect.classList.remove('is-invalid');
            }
            loadSubSubcatsForCard(subcatSelect, subsubcatSelect);
            updateHierarchyBadgeFromCats(catSelect, subcatSelect, subsubcatSelect, catalogBadge, catalogSelect);
        };
        subcatSelect.addEventListener('change', () => onSubcategoryChanged(true));
        subcatSelect.addEventListener('input', () => onSubcategoryChanged(false));

        const onSubSubcategoryChanged = function(validateStrict = false) {
            if (catalogSelect) catalogSelect.value = '';
            let subSubItems = [];
            try { subSubItems = JSON.parse(subsubcatSelect.dataset.subsubItems || '[]'); } catch (e) {}
            if (validateStrict && !validateCatalogHierarchyInput(subsubcatSelect, 'Item Name', subSubItems)) {
                alert(`Item Name "${subsubcatSelect.value.trim()}" does not exist in Catalog Management. Please go to Catalog Management and create it first.`);
                if (subsubcatSelect) subsubcatSelect.value = '';
                subsubcatSelect.classList.remove('is-invalid');
            }
            updateHierarchyBadgeFromCats(catSelect, subcatSelect, subsubcatSelect, catalogBadge, catalogSelect);
        };
        if (subsubcatSelect) {
            subsubcatSelect.addEventListener('change', () => onSubSubcategoryChanged(true));
            subsubcatSelect.addEventListener('input', () => onSubSubcategoryChanged(false));
        }

        // Remove roll button
        removeBtn.addEventListener('click', function() {
            const totalCards = rollCardsContainer.querySelectorAll('.roll-card').length;
            if (totalCards <= 1) {
                alert('A production program must have at least one roll assigned.');
                return;
            }
            card.remove();
            renumberRollCards();
            updateAllCreateCardsStock();
            updateSummary();
        });
    }

    function updateAllCreateCardsStock(skipCard = null) {
        const cards = rollCardsContainer.querySelectorAll('.roll-card');
        cards.forEach(c => {
            const sel = c.querySelector('.select-roll-item');
            const input = c.querySelector('.input-allocated-qty');
            const stockBadge = c.querySelector('.roll-stock-badge');
            const exceedMsg = c.querySelector('.roll-exceed-msg');

            if (!sel || !sel.value) return;

            const rollId = sel.value;
            const stockInfo = getEffectiveRollStock(rollId, c);
            const rem = stockInfo.remainingForCard;
            const unit = stockInfo.unit;

            if (stockBadge) {
                if (rem > 0) {
                    if (stockInfo.allocatedInOthers > 0) {
                        stockBadge.innerHTML = `Stock: <strong class="text-success">${rem.toFixed(2)} ${unit}</strong> <span class="text-muted small">(${stockInfo.allocatedInOthers.toFixed(2)} in other rolls)</span>`;
                    } else {
                        stockBadge.innerHTML = `Stock: <strong class="text-success">${rem.toFixed(2)} ${unit}</strong>`;
                    }
                } else {
                    stockBadge.innerHTML = `Stock: <strong class="text-danger">0.00 ${unit} (Fully Allocated)</strong>`;
                }
            }

            if (input) {
                input.setAttribute('max', Math.floor(rem) > 0 ? Math.floor(rem) : '1');
                input.setAttribute('step', '1');
                input.setAttribute('min', '1');
            }

            if (skipCard === null || c !== skipCard) {
                if (input && input.value !== '') {
                    validateRollAllocation(input, rem, exceedMsg);
                }
            }
        });

        // Update option labels and custom picker summary across all roll cards
        cards.forEach(c => {
            const sel = c.querySelector('.select-roll-item');
            if (sel) {
                Array.from(sel.options).forEach(opt => {
                    if (!opt.value) return;
                    const optRollId = opt.value;
                    const baseRoll = availableRollsData.find(r => String(r.id) === String(optRollId));
                    if (!baseRoll) return;

                    const info = getEffectiveRollStock(optRollId, c);
                    opt.dataset.remaining = info.remainingForCard;

                    const specTitle = `${(baseRoll.design_name || baseRoll.pattern || baseRoll.item_name || 'Fabric Roll').toUpperCase()} • ${(baseRoll.color || 'STANDARD').toUpperCase()}`;
                    const supInfo = baseRoll.supplier_display ? ` • ${baseRoll.supplier_display}` : '';
                    const billInfo = baseRoll.bill_no ? ` • Bill #${baseRoll.bill_no}` : '';
                    const stockStr = info.remainingForCard <= 0
                        ? ` • OUT OF STOCK (0.00 ${baseRoll.unit || 'kg'})`
                        : ` • Stock: ${info.remainingForCard.toFixed(2)} ${baseRoll.unit || 'kg'}`;

                    opt.text = `${specTitle}${supInfo}${billInfo}${stockStr}`;
                });
            }
            window.ProgramRollPicker.refreshCard(c, availableRollsData, id => getEffectiveRollStock(id, c));
        });
    }

    function resolveCategoryIdByName(nameVal) {
        const v = String(nameVal || '').trim().toLowerCase();
        if (!v || typeof categoriesData === 'undefined') return '';
        const found = categoriesData.find(c => String(c.name || '').trim().toLowerCase() === v || String(c.id) === v);
        return found ? String(found.id) : '';
    }

    function loadSubcatsForCard(catSelect, subcatSelect, subsubcatSelect, preselectSubId = null, preselectSubSubId = null) {
        const catId = resolveCategoryIdByName(catSelect.value);
        const subDl = document.getElementById(subcatSelect.getAttribute('list') || '');
        const subSubDl = subsubcatSelect ? document.getElementById(subsubcatSelect.getAttribute('list') || '') : null;
        if (subDl) subDl.innerHTML = '';
        if (subSubDl) subSubDl.innerHTML = '';

        if (!catId) {
            return Promise.resolve();
        }

        return fetch('<?= \App\Core\Controller::url('/api/categories/subcategories?category_id=') ?>' + encodeURIComponent(catId))
            .then(r => r.json())
            .then(res => {
                const items = Array.isArray(res) ? res : (res.data || []);
                if (subDl) {
                    subDl.innerHTML = items.map(item => `<option value="${escapeHtml(item.name)}" data-id="${item.id}"></option>`).join('');
                }
                subcatSelect.dataset.subcatItems = JSON.stringify(items);
                if (preselectSubId) {
                    const matched = items.find(i => String(i.id) === String(preselectSubId));
                    if (matched) subcatSelect.value = matched.name;
                    loadSubSubcatsForCard(subcatSelect, subsubcatSelect, preselectSubSubId);
                }
            })
            .catch(() => {});
    }

    function loadSubSubcatsForCard(subcatSelect, subsubcatSelect, preselectSubSubId = null) {
        if (!subsubcatSelect) return Promise.resolve();
        const subVal = String(subcatSelect.value || '').trim().toLowerCase();
        let subItems = [];
        try { subItems = JSON.parse(subcatSelect.dataset.subcatItems || '[]'); } catch (e) {}
        const matchedSub = subItems.find(i => String(i.name || '').trim().toLowerCase() === subVal || String(i.id) === subVal);
        const subId = matchedSub ? String(matchedSub.id) : '';
        const subSubDl = document.getElementById(subsubcatSelect.getAttribute('list') || '');
        if (subSubDl) subSubDl.innerHTML = '';

        if (!subId) {
            return Promise.resolve();
        }

        return fetch('<?= \App\Core\Controller::url('/api/categories/subsubcategories?subcategory_id=') ?>' + encodeURIComponent(subId))
            .then(r => r.json())
            .then(res => {
                const items = Array.isArray(res) ? res : (res.data || []);
                if (subSubDl) {
                    subSubDl.innerHTML = items.map(item => `<option value="${escapeHtml(item.name)}" data-id="${item.id}"></option>`).join('');
                }
                subsubcatSelect.dataset.subsubItems = JSON.stringify(items);
                if (preselectSubSubId) {
                    const matched = items.find(i => String(i.id) === String(preselectSubSubId));
                    if (matched) subsubcatSelect.value = matched.name;
                }
            })
            .catch(() => {});
    }

    window.programHierarchyCreated = async function(item, card, tier) {
        const categorySelect = card.querySelector('.select-roll-cat');
        const subcategorySelect = card.querySelector('.select-roll-subcat');
        const subsubcategorySelect = card.querySelector('.select-roll-subsubcat');
        const catalogSelect = card.querySelector('.select-roll-catalog');
        const catalogBadge = card.querySelector('.roll-catalog-badge');
        const addOption = (select, value, label) => {
            if (!select.querySelector(`option[value="${value}"]`)) {
                const option = new Option(label, value);
                option.dataset.name = label;
                select.add(option);
            }
        };

        if (tier === 'category') {
            if (!categoriesData.some(category => String(category.id) === String(item.id))) {
                categoriesData.push(item);
            }
            document.querySelectorAll('.select-roll-cat').forEach(select => addOption(select, item.id, item.name));
            categorySelect.value = item.id;
            categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
        } else if (tier === 'subcategory') {
            await loadSubcatsForCard(categorySelect, subcategorySelect, subsubcategorySelect, item.id);
            addOption(subcategorySelect, item.id, item.name);
            subcategorySelect.value = item.id;
            subcategorySelect.dispatchEvent(new Event('change', { bubbles: true }));
        } else {
            await loadSubSubcatsForCard(subcategorySelect, subsubcategorySelect, item.id);
            addOption(subsubcategorySelect, item.id, item.name);
            subsubcategorySelect.value = item.id;
            subsubcategorySelect.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (catalogSelect) catalogSelect.value = '';
        if (catalogBadge) {
            catalogBadge.textContent = 'No Catalog Selected';
            catalogBadge.className = 'badge bg-white text-secondary border roll-catalog-badge';
        }
        window.ProgramHierarchyQuickCreate.syncCard(card);
    };

    function updateHierarchyBadgeFromCats(catSelect, subcatSelect, subsubcatSelect, badgeEl, catalogSelect) {
        const card = badgeEl ? badgeEl.closest('.roll-card') : null;
        if (catalogSelect && catalogSelect.value) {
            const selectedCatalog = CATALOGS.find(c => String(c.id) === String(catalogSelect.value));
            if (badgeEl && selectedCatalog) {
                badgeEl.textContent = `${selectedCatalog.style_code ? '[' + selectedCatalog.style_code + '] ' : ''}${selectedCatalog.name}`;
                badgeEl.className = 'badge bg-primary text-white border-0 roll-catalog-badge';
            }
            window.ProgramCatalogAttributes.syncForCard(card);
            return;
        }

        // Auto-match catalog from CATALOGS
        const catId = resolveCategoryIdByName(catSelect ? catSelect.value : '');
        let subItems = [];
        try { subItems = JSON.parse(subcatSelect?.dataset.subcatItems || '[]'); } catch (e) {}
        const subVal = String(subcatSelect?.value || '').trim().toLowerCase();
        const matchedSub = subItems.find(i => String(i.name || '').trim().toLowerCase() === subVal);
        const subcatId = matchedSub ? String(matchedSub.id) : '';
        let subsubItems = [];
        try { subsubItems = JSON.parse(subsubcatSelect?.dataset.subsubItems || '[]'); } catch (e) {}
        const subsubVal = String(subsubcatSelect?.value || '').trim().toLowerCase();
        const matchedSubSub = subsubItems.find(i => String(i.name || '').trim().toLowerCase() === subsubVal);
        const subsubId = matchedSubSub ? String(matchedSubSub.id) : '';

        if (catalogSelect && typeof CATALOGS !== 'undefined' && CATALOGS.length > 0) {
            let matched = null;
            if (subsubId) {
                matched = CATALOGS.find(c => String(c.sub_sub_category_id) === String(subsubId));
            }
            if (!matched && subcatId && catId) {
                matched = CATALOGS.find(c => String(c.subcategory_id) === String(subcatId) && String(c.category_id) === String(catId));
            }
            if (!matched && catId) {
                matched = CATALOGS.find(c => String(c.category_id) === String(catId) && (!c.subcategory_id || String(c.subcategory_id) === String(subcatId)));
            }
            if (matched) {
                catalogSelect.value = matched.id;
                if (badgeEl) {
                    badgeEl.textContent = `${matched.style_code ? '[' + matched.style_code + '] ' : ''}${matched.name}`;
                    badgeEl.className = 'badge bg-primary text-white border-0 roll-catalog-badge';
                }
                window.ProgramCatalogAttributes.syncForCard(card);
                return;
            }
        }

        const c1 = catSelect ? catSelect.value.trim() : '';
        const c2 = subcatSelect ? subcatSelect.value.trim() : '';
        const c3 = subsubcatSelect ? subsubcatSelect.value.trim() : '';
        const parts = [c1, c2, c3].filter(Boolean);
        if (parts.length > 0) {
            badgeEl.textContent = parts.join(' > ');
            badgeEl.className = 'badge bg-info-subtle text-info-emphasis border border-info-subtle roll-catalog-badge';
        } else {
            badgeEl.textContent = 'No Catalog Selected';
            badgeEl.className = 'badge bg-white text-secondary border roll-catalog-badge';
        }
        window.ProgramCatalogAttributes.syncForCard(card);
    }

    function validateRollAllocation(input, remaining, msgEl) {
        const val = parseFloat(input.value);
        if (isNaN(val) || val <= 0) {
            input.classList.add('is-invalid');
            msgEl.textContent = 'Allocated quantity must be greater than zero.';
            msgEl.classList.remove('d-none');
            return false;
        } else if (val > (remaining + 0.001)) {
            input.classList.add('is-invalid');
            msgEl.textContent = `Exceeds available stock balance (max: ${remaining.toFixed(2)})!`;
            msgEl.classList.remove('d-none');
            return false;
        } else {
            input.classList.remove('is-invalid');
            msgEl.classList.add('d-none');
            return true;
        }
    }

    function renumberRollCards() {
        const cards = rollCardsContainer.querySelectorAll('.roll-card');
        cards.forEach((c, idx) => {
            const num = idx + 1;
            c.querySelector('.badge').textContent = `Roll #${num}`;
        });
    }

    function updateSummary() {
        const cards = rollCardsContainer.querySelectorAll('.roll-card');
        let totalRolls = 0;
        let totalQty = 0;
        let totalWeight = 0;
        let totalValue = 0;

        cards.forEach(c => {
            const rollSelect = c.querySelector('.select-roll-item');
            const qtyInput = c.querySelector('.input-allocated-qty');
            const weightInput = c.querySelector('.input-roll-weight');
            const priceInput = c.querySelector('.input-roll-price');

            if (rollSelect && rollSelect.value) {
                totalRolls++;
                const q = parseFloat(qtyInput?.value) || 0;
                const w = parseFloat(weightInput?.value) || 0;
                const p = parseFloat(priceInput?.value) || 0;

                totalQty += q;
                totalWeight += w;
                totalValue += p; // p is already the dynamically calculated roll price (qty * unit_rate)
            }
        });

        document.getElementById('summaryTotalRolls').textContent = totalRolls;
        document.getElementById('summaryTotalQty').textContent = `${totalQty.toFixed(2)}`;
        document.getElementById('summaryTotalWeight').textContent = `${totalWeight.toFixed(2)} kg`;
        document.getElementById('summaryTotalValue').textContent = `₹${totalValue.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

        if (totalRolls > 0) {
            rollValidationMsg.classList.add('d-none');
        }
    }

    // ==========================================
    // BARCODE / QR SCANNER ACTION
    // ==========================================
    function handleScanLookup() {
        const tag = scanRollInput.value.trim();
        if (!tag) return;

        scanErrorMsg.classList.add('d-none');

        fetch('<?= \App\Core\Controller::url('/api/programs/roll-lookup?tag=') ?>' + encodeURIComponent(tag))
            .then(r => r.json())
            .then(res => {
                if (res.success && res.roll) {
                    const roll = res.roll;
                    if (!availableRollsData.some(r => String(r.id) === String(roll.id))) {
                        availableRollsData.push(roll);
                    }
                    const scannedGroupKey = window.ProgramRollPicker.getGroupKey(roll);
                    const resolveSelectOptionId = (selEl) => {
                        if (!selEl) return String(roll.id);
                        const directOpt = Array.from(selEl.options).find(o => String(o.value) === String(roll.id));
                        if (directOpt) return String(directOpt.value);
                        const groupOpt = Array.from(selEl.options).find(o => (o.dataset.groupKey || '') === scannedGroupKey);
                        if (groupOpt) return String(groupOpt.value);
                        selEl.innerHTML = window.ProgramRollPicker.buildSelectOptionsHtml(availableRollsData, roll.id);
                        return String(roll.id);
                    };

                    let existingEmptyCard = null;
                    const cards = rollCardsContainer.querySelectorAll('.roll-card');
                    cards.forEach(c => {
                        const sel = c.querySelector('.select-roll-item');
                        if (!sel.value && !existingEmptyCard) {
                            existingEmptyCard = c;
                        }
                    });

                    if (existingEmptyCard) {
                        const sel = existingEmptyCard.querySelector('.select-roll-item');
                        sel.value = resolveSelectOptionId(sel);
                        sel.dispatchEvent(new Event('change'));
                        existingEmptyCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    } else {
                        const matchInFirst = cards.length ? resolveSelectOptionId(cards[0].querySelector('.select-roll-item')) : String(roll.id);
                        addRollCard(matchInFirst);
                    }
                    scanRollInput.value = '';
                    scanRollInput.focus();
                } else {
                    scanErrorMsg.textContent = res.message || 'Roll piece tag not found in purchase stocks.';
                    scanErrorMsg.classList.remove('d-none');
                }
            })
            .catch(() => {
                scanErrorMsg.textContent = 'Network error looking up roll.';
                scanErrorMsg.classList.remove('d-none');
            });
    }

    document.getElementById('btnTriggerScan').addEventListener('click', handleScanLookup);
    scanRollInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            handleScanLookup();
        }
    });

    // ==========================================
    // FINAL FORM VALIDATION
    // ==========================================
    document.getElementById('formCreateProgram').addEventListener('submit', function(e) {
        let valid = true;

        const nameInput = document.getElementById('inputProgramName');
        if (!nameInput.value.trim() || nameInput.value.trim().length < 3) {
            nameInput.classList.add('is-invalid');
            valid = false;
        } else {
            nameInput.classList.remove('is-invalid');
        }

        const startDate = document.getElementById('inputStartDate').value;
        const targetDate = document.getElementById('inputTargetDate').value;
        if (new Date(targetDate) < new Date(startDate)) {
            document.getElementById('inputTargetDate').classList.add('is-invalid');
            valid = false;
        } else {
            document.getElementById('inputTargetDate').classList.remove('is-invalid');
        }

        const cards = rollCardsContainer.querySelectorAll('.roll-card');
        if (cards.length === 0) {
            rollValidationMsg.classList.remove('d-none');
            valid = false;
        }

        let hasValidRoll = false;
        cards.forEach(c => {
            const sel = c.querySelector('.select-roll-item');
            const pickerBtn = c.querySelector('.roll-picker-btn');
            const qtyInput = c.querySelector('.input-allocated-qty');
            const exceedMsg = c.querySelector('.roll-exceed-msg');

            if (!sel.value) {
                sel.classList.add('is-invalid');
                if (pickerBtn) pickerBtn.classList.add('is-invalid');
                valid = false;
            } else {
                sel.classList.remove('is-invalid');
                if (pickerBtn) pickerBtn.classList.remove('is-invalid');
                const rollId = sel.value;
                const stockInfo = getEffectiveRollStock(rollId, c);
                const rem = stockInfo.remainingForCard;
                if (!validateRollAllocation(qtyInput, rem, exceedMsg)) {
                    valid = false;
                } else {
                    hasValidRoll = true;
                }
            }

            const catInp = c.querySelector('.select-roll-cat');
            const subInp = c.querySelector('.select-roll-subcat');
            const subSubInp = c.querySelector('.select-roll-subsubcat');
            if (catInp && catInp.value.trim() !== '' && !resolveCategoryIdByName(catInp.value)) {
                catInp.classList.add('is-invalid');
                alert(`Main Category "${catInp.value.trim()}" is not in Catalog Management. Please create it in Catalog Management first.`);
                valid = false;
            }
            if (subInp && subInp.value.trim() !== '') {
                let subItems = [];
                try { subItems = JSON.parse(subInp.dataset.subcatItems || '[]'); } catch (ex) {}
                if (!subItems.some(i => String(i.name || '').trim().toLowerCase() === subInp.value.trim().toLowerCase())) {
                    subInp.classList.add('is-invalid');
                    alert(`Sub Category "${subInp.value.trim()}" is not in Catalog Management. Please create it in Catalog Management first.`);
                    valid = false;
                }
            }
            if (subSubInp && subSubInp.value.trim() !== '') {
                let subSubItems = [];
                try { subSubItems = JSON.parse(subSubInp.dataset.subsubItems || '[]'); } catch (ex) {}
                if (!subSubItems.some(i => String(i.name || '').trim().toLowerCase() === subSubInp.value.trim().toLowerCase())) {
                    subSubInp.classList.add('is-invalid');
                    alert(`Sub Sub Category "${subSubInp.value.trim()}" is not in Catalog Management. Please create it in Catalog Management first.`);
                    valid = false;
                }
            }
        });

        if (!hasValidRoll) {
            rollValidationMsg.classList.remove('d-none');
            valid = false;
        }

        if (!valid) {
            e.preventDefault();
            e.stopPropagation();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });
});
</script>
