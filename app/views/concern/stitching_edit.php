<?php
/**
 * View: Edit Stitching Batch
 * Location: inventory_mekha/app/views/concern/stitching_edit.php
 * Matches Image 3 (Populated batch, Dynamic Multi-Catalog breakdown, Live Weights & Prices, Weight Matched Badge)
 */
?>
<div class="container-fluid px-3 py-2">

    <!-- BREADCRUMBS -->
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/dashboard') ?>" class="text-decoration-none text-muted">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/production/catalog') ?>" class="text-decoration-none text-muted">Production</a></li>
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/production/stitching') ?>" class="text-decoration-none text-muted">Stitching</a></li>
            <li class="breadcrumb-item active text-dark fw-semibold" aria-current="page">Edit: <?= htmlspecialchars($batch['display_batch_no']) ?></li>
        </ol>
    </nav>

    <!-- HEADER & ACTIONS BAR -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                <i class="bi bi-stack text-primary"></i> Edit Stitching Batch
                <span class="badge bg-light text-primary font-monospace border fs-6"><?= htmlspecialchars($batch['display_batch_no']) ?></span>
            </h4>
            <p class="text-muted small mb-0">
                Edit variant-wise quantities, per-piece weights, base & discount prices for Stitching Batch <strong class="text-dark font-monospace"><?= htmlspecialchars($batch['display_batch_no']) ?></strong>.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if (\App\Core\Auth::can('label_generation', 'add') || \App\Core\Auth::can('stitching_wastage', 'view')): ?>
            <button type="button" class="btn btn-dark shadow-sm fw-semibold" onclick="openStitchingBatchModalFromEditTable(<?= (int)$batch['id'] ?>)">
                <i class="bi bi-printer-fill me-1"></i> Print All Labels
            </button>
            <?php endif; ?>
            <a href="<?= \App\Core\Controller::url('/production/stitching') ?>" class="btn btn-light border shadow-sm fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Back to List
            </a>
        </div>
    </div>

    <form action="<?= \App\Core\Controller::url('/production/stitching/update') ?>" method="POST" id="formEditStitching" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="id" value="<?= (int)$batch['id'] ?>">

        <div class="row g-3">
            <!-- ========================================== -->
            <!-- TOP CARD: 1. STITCHING BATCH DETAILS       -->
            <!-- ========================================== -->
            <div class="col-12">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-header bg-white border-bottom py-2.5 px-3">
                        <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                            <i class="bi bi-info-circle text-primary"></i>
                            1. Stitching Batch Details
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3 align-items-start">
                        <!-- Stitching Name * -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                Stitching Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="stitching_name" id="stitchingName" 
                                   class="form-control form-control-sm text-uppercase fw-semibold" 
                                   value="<?= htmlspecialchars(strtoupper($batch['stitching_name'] ?? '')) ?>"
                                   oninput="this.value = this.value.toUpperCase();" required>
                            <div class="invalid-feedback">Please enter a Stitching Name.</div>
                        </div>

                        <!-- Batch Number -->
                        <div class="col-md-2 col-sm-6">
                            <input type="hidden" name="status" value="<?= htmlspecialchars($batch['status'] ?? 'in_progress') ?>">
                            <label class="form-label small fw-semibold text-dark mb-1">Batch Number</label>
                            <input type="text" class="form-control form-control-sm bg-light fw-bold text-secondary font-monospace" 
                                   value="<?= htmlspecialchars($batch['display_batch_no']) ?>" readonly>
                        </div>

                        <!-- Stitching Date (Optional) -->
                        <?php
                            $editStitchDate = !empty($batch['stitching_date'])
                                ? date('Y-m-d', strtotime((string)$batch['stitching_date']))
                                : '';
                        ?>
                        <div class="col-md-2 col-sm-6">
                            <label class="form-label small fw-semibold text-dark mb-1" for="stitchingDate">
                                Stitching Date <span class="text-muted fw-normal">(Optional)</span>
                            </label>
                            <input type="date" name="stitching_date" id="stitchingDate"
                                   class="form-control form-control-sm fw-semibold"
                                   value="<?= htmlspecialchars($editStitchDate) ?>">
                        </div>

                        <!-- Source Cutting Batch Card -->
                        <div class="col-md-5 col-sm-6">
                            <label class="form-label small fw-semibold text-dark mb-1">
                                <i class="bi bi-scissors text-danger me-1"></i> Source Cutting Batch
                            </label>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <input type="text" class="form-control form-control-sm bg-light text-dark fw-semibold flex-grow-1" style="min-width: 180px;"
                                       value="<?= htmlspecialchars(($batch['cutting_name'] ? $batch['cutting_name'] . ' (' . ($batch['cutting_batch_no'] ?: 'CUT') . ')' : ($batch['cutting_batch_no'] ?: 'Cutting Batch'))) ?>" readonly>
                                <span class="badge bg-success-subtle text-success border border-success-subtle py-1.5 px-2">
                                    <?= number_format((float)$batch['cut_weight'], 2) ?> kg Usable
                                </span>
                            </div>
                            <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                <span class="font-monospace fw-semibold text-dark">[<?= htmlspecialchars($batch['program_no'] ?: 'PRG') ?>] [<?= htmlspecialchars($batch['cutting_batch_no'] ?: 'CUT') ?>]</span>
                                &bull; Assigned Catalog:
                                <?php 
                                    $catNames = array_unique(array_filter(array_column($items, 'catalog_name')));
                                    echo htmlspecialchars(!empty($catNames) ? implode(', ', $catNames) : 'Production Garments');
                                ?>
                            </div>
                        </div>

                        <!-- Tailor / Stitching Master -->
                        <div class="col-md-4">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-semibold text-dark mb-0">
                                    Tailor / Stitching Master <span class="text-muted">(Optional)</span>
                                </label>
                                <button type="button" class="btn btn-link btn-sm text-primary p-0 text-decoration-none fw-semibold" style="font-size: 0.75rem;"
                                        data-bs-toggle="modal" data-bs-target="#modalAddTailor">
                                    <i class="bi bi-plus"></i> Add Tailor
                                </button>
                            </div>
                            <?php
                                $selectedTailorIds = array_filter(array_map('intval', explode(',', (string)($batch['tailor_ids'] ?? ($batch['tailor_id'] ?? '')))));
                            ?>
                            <div class="dropdown" id="tailorMultiDropdown">
                                <button class="form-select form-select-sm text-start text-truncate" type="button" id="tailorDropdownBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                                    -- Optional --
                                </button>
                                <div class="dropdown-menu w-100 p-2 shadow-sm" style="max-height: 260px; overflow-y: auto;" id="tailorDropdownMenu">
                                    <?php if (empty($tailors)): ?>
                                        <div class="text-muted small px-2 py-1">No tailors found</div>
                                    <?php else: ?>
                                        <div class="d-flex align-items-center gap-1 mb-2 pb-2 border-bottom">
                                            <input type="text" class="form-control form-control-sm" id="tailorSearchInput" placeholder="Search master..." autocomplete="off">
                                            <button type="button" class="btn btn-outline-primary btn-sm text-nowrap px-2" id="tailorSelectAllBtn" title="Select All">All</button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap px-2" id="tailorClearAllBtn" title="Clear All">Clear</button>
                                        </div>
                                        <div id="tailorCheckboxList">
                                            <?php foreach ($tailors as $t): ?>
                                                <label class="dropdown-item rounded d-flex align-items-center gap-2 py-1 px-2 tailor-option-item" style="cursor:pointer;">
                                                    <input type="checkbox" class="form-check-input mt-0 tailor-multi-cb" name="tailor_ids[]" value="<?= $t['id'] ?>" data-label="<?= htmlspecialchars($t['name']) ?>" <?= in_array((int)$t['id'], $selectedTailorIds, true) ? 'checked' : '' ?>>
                                                    <span class="small"><?= htmlspecialchars($t['name'] . ($t['phone'] ? ' (' . $t['phone'] . ')' : '')) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <script>
                            document.addEventListener('DOMContentLoaded', function() {
                                const btn = document.getElementById('tailorDropdownBtn');
                                const menu = document.getElementById('tailorDropdownMenu');
                                const searchInput = document.getElementById('tailorSearchInput');
                                const selectAllBtn = document.getElementById('tailorSelectAllBtn');
                                const clearAllBtn = document.getElementById('tailorClearAllBtn');
                                if (!btn || !menu) return;
                                const syncBtn = () => {
                                    const checked = Array.from(menu.querySelectorAll('.tailor-multi-cb:checked')).map(cb => cb.dataset.label || '');
                                    btn.textContent = checked.length ? checked.join(', ') : '-- Optional --';
                                };
                                menu.addEventListener('change', syncBtn);
                                searchInput?.addEventListener('input', function() {
                                    const q = this.value.trim().toLowerCase();
                                    menu.querySelectorAll('.tailor-option-item').forEach(item => {
                                        const match = !q || item.textContent.toLowerCase().includes(q);
                                        item.classList.toggle('d-none', !match);
                                    });
                                });
                                selectAllBtn?.addEventListener('click', function() {
                                    menu.querySelectorAll('.tailor-option-item:not(.d-none) .tailor-multi-cb').forEach(cb => { cb.checked = true; });
                                    syncBtn();
                                });
                                clearAllBtn?.addEventListener('click', function() {
                                    menu.querySelectorAll('.tailor-multi-cb').forEach(cb => { cb.checked = false; });
                                    syncBtn();
                                });
                                syncBtn();
                            });
                            </script>
                        </div>

                        <!-- Notes & Remarks -->
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold text-dark mb-1">Notes & Remarks</label>
                            <input type="text" name="notes" class="form-control form-control-sm" 
                                   value="<?= htmlspecialchars($batch['notes'] ?? '') ?>"
                                   placeholder="Stitching instructions, lot details, etc...">
                        </div>

                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================================== -->
            <!-- FULL-WIDTH TABLE: 2. STITCHING QUANTITIES, WEIGHTS & PRICING     -->
            <!-- =============================================================== -->
            <div class="col-12">
                <div class="card border-0 shadow-sm rounded-4 mb-3">
                    <div class="card-header bg-white border-bottom py-2.5 px-3">
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                            <div>
                                <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                                    <i class="bi bi-grid-3x3-gap text-primary"></i>
                                    2. Stitching Quantities, Weights & Pricing
                                </h6>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2 justify-content-md-end">
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle py-1.5 px-2.5" id="badgeCutPcs">
                                    <?= (int)$batch['cut_pieces'] ?> Cut pcs
                                </span>
                                <span class="badge bg-success-subtle text-success border border-success-subtle py-1.5 px-2.5" id="badgeStitchedPcs">
                                    <?= (int)$batch['stitched_pieces'] ?> Stitched pcs
                                </span>
                                <span class="badge bg-light text-secondary border py-1.5 px-2.5" id="badgeCutWt">
                                    Cut Wt: <?= number_format((float)$batch['cut_weight'], 2) ?> kg
                                </span>
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle py-1.5 px-2.5" id="badgeStitchWt">
                                    Stitch Wt: <?= number_format((float)$batch['stitch_weight'], 2) ?> kg
                                </span>
                                <span class="badge bg-success text-white py-1.5 px-2.5" id="badgeWeightMatched">
                                    <i class="bi bi-check2-circle me-1"></i>Weight Matched
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- BULK CATALOG PRICING TOOLBAR -->
                    <?php
                        $editCatalogGroups = [];
                        foreach ($items as $it) {
                            $hParts = array_filter([trim((string)($it['category_name'] ?? '')), trim((string)($it['subcategory_name'] ?? ''))]);
                            $hLabel = implode(' › ', $hParts);
                            $cName = trim((string)($it['catalog_name'] ?? ''));
                            $gLabel = ($cName !== '' && $cName !== 'Catalog Item') ? ($hLabel ? "$cName ($hLabel)" : $cName) : ($hLabel ?: 'Catalog Item');
                            $gKey = ((int)($it['catalog_id'] ?? 0) > 0) ? (string)(int)$it['catalog_id'] : ('hier:' . $gLabel);
                            if (!isset($editCatalogGroups[$gKey])) {
                                $editCatalogGroups[$gKey] = [
                                    'key'        => $gKey,
                                    'label'      => $gLabel,
                                    'count'      => 0,
                                    'label_name' => trim((string)($it['catalog_label_name'] ?? '')),
                                ];
                            } elseif ($editCatalogGroups[$gKey]['label_name'] === '' && !empty($it['catalog_label_name'])) {
                                $editCatalogGroups[$gKey]['label_name'] = trim((string)$it['catalog_label_name']);
                            }
                            $editCatalogGroups[$gKey]['count']++;
                        }
                    ?>
                    <?php if (!empty($editCatalogGroups)):
                        $editLabelNameMode = (($batch['label_name_mode'] ?? 'subcategory') === 'product') ? 'product' : 'subcategory';
                    ?>
                    <div id="catalogNamesToolbar" class="bg-light bg-opacity-50 px-3 py-2.5 border-bottom">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="small fw-bold text-dark d-flex align-items-center gap-1">
                                <i class="bi bi-pencil-square text-primary"></i> Catalog Label Names
                                <span class="text-muted fw-normal d-none d-sm-inline">(printed on labels)</span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="small text-muted fw-semibold">Show on Label:</span>
                                <div class="btn-group btn-group-sm" role="group" aria-label="Label name display mode">
                                    <input type="radio" class="btn-check" name="label_name_mode" id="editModeSubcat" value="subcategory" <?= $editLabelNameMode === 'subcategory' ? 'checked' : '' ?>>
                                    <label class="btn btn-outline-primary fw-semibold px-2.5" for="editModeSubcat">Subcategory</label>
                                    <input type="radio" class="btn-check" name="label_name_mode" id="editModeProduct" value="product" <?= $editLabelNameMode === 'product' ? 'checked' : '' ?>>
                                    <label class="btn btn-outline-primary fw-semibold px-2.5" for="editModeProduct">Product Name</label>
                                </div>
                            </div>
                        </div>
                        <div class="row g-2">
                            <?php foreach ($editCatalogGroups as $cg): ?>
                                <div class="col-md-4 col-sm-6">
                                    <div class="border rounded-3 p-2 bg-white">
                                        <label class="form-label small fw-semibold text-secondary mb-1 text-truncate d-block" style="font-size: 0.74rem;" title="<?= htmlspecialchars($cg['label']) ?>">
                                            <i class="bi bi-tag text-primary me-1"></i><?= htmlspecialchars($cg['label']) ?>
                                        </label>
                                        <input type="text"
                                               class="form-control form-control-sm catalog-label-name-input"
                                               data-cat-group="<?= htmlspecialchars($cg['key']) ?>"
                                               value="<?= htmlspecialchars($cg['label_name']) ?>"
                                               maxlength="255"
                                               placeholder="Enter label name...">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div id="pricingToolbar" class="bg-light px-3 py-2 border-bottom">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="small fw-bold text-secondary d-flex align-items-center gap-1 text-nowrap">
                                <i class="bi bi-tags-fill text-primary"></i> Catalog Pricing:
                            </span>
                            <div class="flex-grow-1" style="min-width: 150px; max-width: 220px;">
                                <select id="bulkCatalogSelect" class="form-select form-select-sm">
                                    <option value="">-- All Catalogs in Batch --</option>
                                    <?php foreach ($editCatalogGroups as $cg): ?>
                                        <option value="<?= htmlspecialchars($cg['key']) ?>"><?= htmlspecialchars($cg['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div style="width: 96px;">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text px-1.5">₹</span>
                                    <input type="number" step="0.01" min="0" id="bulkPurchaseCost" class="form-control px-1.5" placeholder="Cost">
                                </div>
                            </div>
                            <div style="width: 96px;">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text px-1.5">₹</span>
                                    <input type="number" step="0.01" id="bulkBasePrice" class="form-control px-1.5" placeholder="Base">
                                </div>
                            </div>
                            <div style="width: 96px;">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text px-1.5">₹</span>
                                    <input type="number" step="0.01" id="bulkDiscPrice" class="form-control px-1.5" placeholder="Disc">
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-dark fw-semibold text-nowrap px-2.5" id="btnApplyBulkPricing">
                                Set Prices to Table
                            </button>
                        </div>
                    </div>
                    <?php if (!empty($editCatalogGroups)): ?>
                        <div class="px-3 py-2 bg-white border-bottom d-flex flex-wrap align-items-center gap-2" id="stitchingCatalogFilterBar">
                            <span class="small text-muted fw-semibold"><i class="bi bi-funnel me-1"></i>Catalog Filter:</span>
                            <button type="button" class="btn btn-sm btn-primary py-0 px-2 stitch-cat-filter-btn active" data-filter-key="">
                                All Catalogs <span class="badge bg-white text-primary ms-1"><?= count($items) ?></span>
                            </button>
                            <?php foreach ($editCatalogGroups as $cg): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 stitch-cat-filter-btn" data-filter-key="<?= htmlspecialchars($cg['key']) ?>">
                                    <?= htmlspecialchars($cg['label']) ?> <span class="badge bg-secondary-subtle text-dark ms-1"><?= (int)$cg['count'] ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="card-body p-0">
                        <style>
                            #tableStitchingItems {
                                font-size: 0.77rem;
                                font-variant-numeric: tabular-nums;
                            }
                            #tableStitchingItems > :not(caption) > * > * {
                                padding: 0.24rem 0.4rem;
                                vertical-align: middle;
                                line-height: 1.25;
                            }
                            #tableStitchingItems thead th {
                                font-size: 0.68rem;
                                letter-spacing: 0.03em;
                                text-transform: uppercase;
                                color: #64748b;
                                white-space: nowrap;
                                padding-top: 0.34rem;
                                padding-bottom: 0.34rem;
                                background-color: #f8fafc;
                            }
                            #tableStitchingItems .form-control-sm,
                            #tableStitchingItems .input-group-sm > .form-control {
                                height: 26px;
                                min-height: 26px;
                                padding: 0.12rem 0.35rem;
                                font-size: 0.76rem;
                            }
                            #tableStitchingItems .input-group-sm > .input-group-text {
                                height: 26px;
                                padding: 0.12rem 0.35rem;
                                font-size: 0.72rem;
                            }
                            #tableStitchingItems .stitch-cut-badge {
                                font-size: 0.71rem;
                                padding: 0.22em 0.45em;
                                white-space: nowrap;
                            }
                            #tableStitchingItems .stitch-print-btn {
                                padding: 0.15rem 0.45rem;
                                font-size: 0.73rem;
                                line-height: 1.25;
                            }
                        </style>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered table-striped table-hover align-middle mb-0" id="tableStitchingItems">
                                <thead>
                                    <tr>
                                        <th style="min-width: 210px;">Catalog &amp; Variant</th>
                                        <th class="text-center" style="width: 70px;">Cut Qty</th>
                                        <th class="text-center" style="width: 82px;">Stitch Qty <span class="text-danger">*</span></th>
                                        <th class="text-center" style="width: 92px;">Per Pc Wt <span class="text-danger">*</span></th>
                                        <th class="text-center" style="width: 92px;">Total Wt <span class="text-danger">*</span></th>
                                        <th class="text-center" style="width: 112px;">Cost (₹)</th>
                                        <th class="text-center" style="width: 112px;">Base (₹) <span class="text-danger">*</span></th>
                                        <th class="text-center" style="width: 112px;">Disc (₹) <span class="text-danger">*</span></th>
                                        <?php if (\App\Core\Auth::can('label_generation', 'add') || \App\Core\Auth::can('stitching_wastage', 'view')): ?>
                                        <th class="text-center" style="width: 68px;">Labels</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody id="tbodyStitchingItems">
                                    <?php foreach ($items as $it):
                                        $rowHParts = array_filter([trim((string)($it['category_name'] ?? '')), trim((string)($it['subcategory_name'] ?? ''))]);
                                        $rowHLabel = implode(' › ', $rowHParts);
                                        $rowCName = trim((string)($it['catalog_name'] ?? ''));
                                        $rowGLabel = ($rowCName !== '' && $rowCName !== 'Catalog Item') ? ($rowHLabel ? "$rowCName ($rowHLabel)" : $rowCName) : ($rowHLabel ?: 'Catalog Item');
                                        $rowGKey = ((int)($it['catalog_id'] ?? 0) > 0) ? (string)(int)$it['catalog_id'] : ('hier:' . $rowGLabel);
                                        $rowAttributeParts = [];
                                        if (trim((string)($it['size'] ?? '')) !== '') $rowAttributeParts[] = 'Size: ' . trim((string)$it['size']);
                                        if (trim((string)($it['color'] ?? '')) !== '') $rowAttributeParts[] = 'Color: ' . trim((string)$it['color']);
                                        $rowVariantAttributes = json_decode((string)($it['variant_attributes'] ?? ''), true);
                                        if (is_array($rowVariantAttributes)) {
                                            foreach ($rowVariantAttributes as $attributeName => $attributeValue) {
                                                $attributeKey = strtolower(trim((string)$attributeName));
                                                if (in_array($attributeKey, ['size', 'color', 'hsn', 'hsn_code', 'weight', 'allocated_qty'], true) || !is_scalar($attributeValue)) continue;
                                                $attributeText = trim((string)$attributeValue);
                                                if ($attributeText !== '') $rowAttributeParts[] = ucwords(str_replace('_', ' ', $attributeKey)) . ': ' . $attributeText;
                                            }
                                        }
                                    ?>
                                        <tr data-catalog-id="<?= htmlspecialchars($rowGKey) ?>"
                                            data-item-id="<?= (int)$it['id'] ?>"
                                            data-product-code="<?= htmlspecialchars($it['product_code'] ?: '') ?>"
                                            data-category="<?= htmlspecialchars((string)($it['category_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                            data-subcategory="<?= htmlspecialchars((string)($it['subcategory_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                            data-item-name="<?= htmlspecialchars((string)($it['sub_subcategory_name'] ?? ($it['catalog_name'] ?? $it['variant_name'] ?? 'Variant')), ENT_QUOTES, 'UTF-8') ?>"
                                            data-attributes="<?= htmlspecialchars(implode(' · ', array_unique($rowAttributeParts)), ENT_QUOTES, 'UTF-8') ?>">
                                            <td>
                                                <input type="hidden" name="items[<?= (int)$it['id'] ?>][cut_qty]" class="input-cut-qty" value="<?= (int)$it['cut_qty'] ?>">
                                                <input type="hidden" name="items[<?= (int)$it['id'] ?>][catalog_label_name]" class="row-catalog-label-name" data-cat-group="<?= htmlspecialchars($rowGKey) ?>" value="<?= htmlspecialchars((string)($it['catalog_label_name'] ?? '')) ?>">
                                                <?php
                                                    $compactVarLabel = $it['variant_name'] ?: ($it['size'] . ' - ' . $it['color']);
                                                    $compactCatLabel = ($rowCName !== '' && $rowCName !== 'Catalog Item') ? ($rowHLabel !== '' ? "$rowCName ($rowHLabel)" : $rowCName) : ($rowHLabel !== '' ? $rowHLabel : 'Catalog Item');
                                                ?>
                                                <div class="d-flex align-items-center gap-1 text-truncate" style="max-width: 310px;" title="<?= htmlspecialchars($compactVarLabel . ' | ' . $compactCatLabel) ?>">
                                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($compactVarLabel) ?></span>
                                                    <span class="text-muted">·</span>
                                                    <span class="badge bg-light text-secondary border fw-normal text-truncate" style="font-size: 0.66rem; padding: 0.16em 0.4em; max-width: 160px;">
                                                        <?= htmlspecialchars($compactCatLabel) ?>
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace stitch-cut-badge">
                                                    <?= (int)$it['cut_qty'] ?> pcs
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <input type="number" name="items[<?= (int)$it['id'] ?>][stitching_qty]" 
                                                       class="form-control form-control-sm text-center fw-bold input-stitch-qty" 
                                                       value="<?= (int)$it['stitching_qty'] ?>" min="0" required placeholder="0">
                                                <div class="invalid-feedback">Required</div>
                                            </td>
                                            <td class="text-center">
                                                <input type="number" step="0.001" name="items[<?= (int)$it['id'] ?>][per_pc_weight]" 
                                                       class="form-control form-control-sm text-center font-monospace input-per-pc-wt" 
                                                       value="<?= number_format((float)$it['per_pc_weight'], 3, '.', '') ?>" min="0.001" required placeholder="0.000">
                                                <div class="invalid-feedback">Required</div>
                                            </td>
                                            <td class="text-center">
                                                <input type="number" step="0.01" name="items[<?= (int)$it['id'] ?>][total_weight]" 
                                                       class="form-control form-control-sm text-center font-monospace bg-light fw-bold input-row-total-wt" 
                                                       value="<?= number_format((float)$it['total_weight'], 2, '.', '') ?>" min="0.01" required placeholder="0.00">
                                                <div class="invalid-feedback">Required</div>
                                            </td>
                                            <td class="text-center">
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text">₹</span>
                                                    <input type="number" step="0.01" min="0" name="items[<?= (int)$it['id'] ?>][purchase_cost]" 
                                                           class="form-control form-control-sm text-end input-purchase-cost" 
                                                           value="<?= number_format((float)($it['purchase_cost'] ?? $it['variant_cost_price'] ?? 0), 2, '.', '') ?>" placeholder="0.00">
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <div class="input-group input-group-sm has-validation">
                                                    <span class="input-group-text">₹</span>
                                                    <input type="number" step="0.01" name="items[<?= (int)$it['id'] ?>][base_price]" 
                                                           class="form-control form-control-sm text-end input-base-price" 
                                                           value="<?= number_format((float)$it['base_price'], 2, '.', '') ?>" min="0" required placeholder="0.00">
                                                    <div class="invalid-feedback">Required; must be greater than Discount Price.</div>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <div class="input-group input-group-sm has-validation">
                                                    <span class="input-group-text">₹</span>
                                                    <input type="number" step="0.01" name="items[<?= (int)$it['id'] ?>][discount_price]" 
                                                           class="form-control form-control-sm text-end input-disc-price" 
                                                           value="<?= number_format((float)$it['discount_price'], 2, '.', '') ?>" min="0" required placeholder="0.00">
                                                    <div class="invalid-feedback">Required; must be less than Base Price.</div>
                                                </div>
                                            </td>
                                            <?php if (\App\Core\Auth::can('label_generation', 'add') || \App\Core\Auth::can('stitching_wastage', 'view')): ?>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-dark text-nowrap stitch-print-btn"
                                                        title="Print Labels for this Variant"
                                                        data-item-id="<?= (int)$it['id'] ?>"
                                                        data-variant-name="<?= htmlspecialchars($it['variant_name'] ?: ($it['size'] . ' - ' . $it['color'])) ?>"
                                                        data-product-code="<?= htmlspecialchars($it['product_code'] ?: 'N/A') ?>"
                                                        data-default-qty="<?= (int)$it['stitching_qty'] ?>"
                                                        data-category="<?= htmlspecialchars((string)($it['category_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-subcategory="<?= htmlspecialchars((string)($it['subcategory_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-item-name="<?= htmlspecialchars((string)($it['sub_subcategory_name'] ?? ($it['catalog_name'] ?? $it['variant_name'] ?? 'Variant')), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-attributes="<?= htmlspecialchars(implode(' · ', array_unique($rowAttributeParts)), ENT_QUOTES, 'UTF-8') ?>"
                                                        onclick="openStitchingVariantModalFromRow(this)">
                                                    <i class="bi bi-printer me-1"></i>Print
                                                </button>
                                            </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- VALIDATION ERROR ALERT -->
                <div id="stitchingValidationError" class="alert alert-danger align-items-center gap-2 mb-3 py-2 px-3 shadow-sm rounded-3" style="display: none;">
                    <i class="bi bi-exclamation-triangle-fill fs-5 text-danger flex-shrink-0"></i>
                    <div class="fw-semibold small" id="stitchingValidationMessage">Please fill in all empty required fields before saving.</div>
                </div>

                <!-- BOTTOM ACTIONS BAR -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <a href="<?= \App\Core\Controller::url('/production/stitching') ?>" class="btn btn-outline-secondary px-4 fw-semibold">
                        <i class="bi bi-x-circle me-1"></i> Cancel
                    </a>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm" id="btnUpdateStitching">
                        <i class="bi bi-check2-circle me-1"></i> Update Stitching Batch
                    </button>
                </div>

            </div>
        </div>
    </form>
</div>

<!-- ============================================================== -->
<!-- MODAL: QUICK ADD TAILOR / STITCHING MASTER                    -->
<!-- ============================================================== -->
<div class="modal fade" id="modalAddTailor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi bi-person-badge text-primary"></i> Add Tailor / Stitching Master
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formQuickAddTailor">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-dark">Tailor Name <span class="text-danger">*</span></label>
                        <input type="text" id="quickTailorName" class="form-control" placeholder="e.g. Master Ramesh, Suresh Tailor" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-dark">Phone Number</label>
                        <input type="tel" id="quickTailorPhone" class="form-control" placeholder="10-digit mobile number" maxlength="10">
                        <div id="quickTailorPhoneError" class="text-danger small mt-1 d-none" style="font-size: 0.75rem;"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-dark">Employee / Master Code</label>
                        <input type="text" id="quickTailorCode" class="form-control" placeholder="e.g. TL-004">
                    </div>
                    <div id="quickTailorError" class="alert alert-danger py-2 small mb-0" style="display:none;"></div>
                </div>
                <div class="modal-footer border-top bg-light py-2 px-4 d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold" id="btnSaveQuickTailor">Save Tailor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="bulkPricingUpdatedModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-success-subtle">
                <h5 class="modal-title fw-bold text-success">Pricing Updated</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="bulkPricingUpdatedMessage"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-success px-4" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<!-- JAVASCRIPT LOGIC -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.getElementById('tbodyStitchingItems');
    const badgeCutPcs = document.getElementById('badgeCutPcs');
    const badgeStitchedPcs = document.getElementById('badgeStitchedPcs');
    const badgeCutWt = document.getElementById('badgeCutWt');
    const badgeStitchWt = document.getElementById('badgeStitchWt');
    const badgeWeightMatched = document.getElementById('badgeWeightMatched');

    const btnCopyCutQty = document.getElementById('btnCopyCutQty');
    const btnApplyBulkPricing = document.getElementById('btnApplyBulkPricing');
    const bulkCatalogSelect = document.getElementById('bulkCatalogSelect');

    document.querySelectorAll('.catalog-label-name-input').forEach(inp => {
        inp.addEventListener('input', function () {
            const grp = this.dataset.catGroup;
            const val = this.value;
            document.querySelectorAll('.row-catalog-label-name').forEach(hid => {
                if (hid.dataset.catGroup === grp) hid.value = val;
            });
        });
    });

    const cutWeight = <?= (float)$batch['cut_weight'] ?>;

    function attachRowEvents() {
        const rows = tbody.querySelectorAll('tr');
        rows.forEach(tr => {
            const stitchQtyInput = tr.querySelector('.input-stitch-qty');
            const perPcWtInput = tr.querySelector('.input-per-pc-wt');
            const rowTotalWtInput = tr.querySelector('.input-row-total-wt');

            function updateRowWeight() {
                const qty = parseInt(stitchQtyInput.value) || 0;
                const perWt = parseFloat(perPcWtInput.value) || 0;
                const totWt = (qty * perWt).toFixed(2);
                rowTotalWtInput.value = totWt;
                recalculateTotals();
            }

            stitchQtyInput.addEventListener('input', updateRowWeight);
            perPcWtInput.addEventListener('input', updateRowWeight);
            rowTotalWtInput.addEventListener('input', recalculateTotals);

            const purchaseCostInput = tr.querySelector('.input-purchase-cost');
            const basePriceInput = tr.querySelector('.input-base-price');
            const discPriceInput = tr.querySelector('.input-disc-price');

            function validateRowPricesImmediate() {
                const costVal = purchaseCostInput && purchaseCostInput.value.trim() !== '' ? Number(purchaseCostInput.value) : 0;
                const baseVal = basePriceInput && basePriceInput.value.trim() !== '' ? Number(basePriceInput.value) : NaN;
                const discVal = discPriceInput && discPriceInput.value.trim() !== '' ? Number(discPriceInput.value) : NaN;

                [purchaseCostInput, basePriceInput, discPriceInput].forEach(el => {
                    if (el) el.classList.remove('is-invalid');
                });

                if (purchaseCostInput && costVal < 0) {
                    purchaseCostInput.classList.add('is-invalid');
                }
                if (!isNaN(baseVal) && !isNaN(discVal) && baseVal <= discVal) {
                    basePriceInput.classList.add('is-invalid');
                    discPriceInput.classList.add('is-invalid');
                }
                if (costVal > 0) {
                    if (!isNaN(discVal) && costVal >= discVal) {
                        if (purchaseCostInput) purchaseCostInput.classList.add('is-invalid');
                        if (discPriceInput) discPriceInput.classList.add('is-invalid');
                    }
                    if (!isNaN(baseVal) && costVal >= baseVal) {
                        if (purchaseCostInput) purchaseCostInput.classList.add('is-invalid');
                        if (basePriceInput) basePriceInput.classList.add('is-invalid');
                    }
                }
            }

            [purchaseCostInput, basePriceInput, discPriceInput].forEach(el => {
                if (!el) return;
                el.addEventListener('blur', validateRowPricesImmediate);
                el.addEventListener('change', validateRowPricesImmediate);
            });
        });
    }

    // Copy Cut Qty button
    btnCopyCutQty?.addEventListener('click', function () {
        const rows = tbody.querySelectorAll('tr');
        rows.forEach(tr => {
            const cutVal = tr.querySelector('.input-cut-qty').value;
            const stitchInput = tr.querySelector('.input-stitch-qty');
            stitchInput.value = cutVal;
            stitchInput.dispatchEvent(new Event('input'));
        });
    });

    document.querySelectorAll('.stitch-cat-filter-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const key = this.dataset.filterKey || '';
            document.querySelectorAll('.stitch-cat-filter-btn').forEach(b => {
                b.classList.remove('btn-primary', 'active');
                b.classList.add('btn-outline-secondary');
            });
            this.classList.remove('btn-outline-secondary');
            this.classList.add('btn-primary', 'active');
            tbody.querySelectorAll('tr').forEach(tr => {
                tr.style.display = (!key || tr.dataset.catalogId === key) ? '' : 'none';
            });
        });
    });

    // Apply Bulk Pricing
    btnApplyBulkPricing.addEventListener('click', function () {
        const targetCatalogId = bulkCatalogSelect.value;
        const costVal = parseFloat(document.getElementById('bulkPurchaseCost').value);
        const baseVal = parseFloat(document.getElementById('bulkBasePrice').value);
        const discVal = parseFloat(document.getElementById('bulkDiscPrice').value);

        if (isNaN(costVal) && isNaN(baseVal) && isNaN(discVal)) {
            alert('Please enter a Purchase Cost, Base Price, or Discount Price.');
            return;
        }

        const rows = tbody.querySelectorAll('tr');
        let matchedCount = 0;
        rows.forEach(tr => {
            if (!targetCatalogId || tr.dataset.catalogId === targetCatalogId) {
                if (!isNaN(costVal) && tr.querySelector('.input-purchase-cost')) {
                    tr.querySelector('.input-purchase-cost').value = Math.max(0, costVal).toFixed(2);
                }
                if (!isNaN(baseVal)) {
                    tr.querySelector('.input-base-price').value = baseVal.toFixed(2);
                }
                if (!isNaN(discVal)) {
                    tr.querySelector('.input-disc-price').value = discVal.toFixed(2);
                }
                matchedCount++;
            }
        });

        document.getElementById('bulkPricingUpdatedMessage').textContent = `Updated prices for ${matchedCount} variant row(s).`;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkPricingUpdatedModal')).show();
    });

    function recalculateTotals() {
        let totalCut = 0;
        let totalStitched = 0;
        let totalStitchWeight = 0;

        const rows = tbody.querySelectorAll('tr');
        rows.forEach(tr => {
            const cutQ = parseInt(tr.querySelector('.input-cut-qty')?.value) || 0;
            const stitchQ = parseInt(tr.querySelector('.input-stitch-qty')?.value) || 0;
            const totWt = parseFloat(tr.querySelector('.input-row-total-wt')?.value) || 0;

            totalCut += cutQ;
            totalStitched += stitchQ;
            totalStitchWeight += totWt;
        });

        badgeCutPcs.textContent = `${totalCut} Cut pcs`;
        badgeStitchedPcs.textContent = `${totalStitched} Stitched pcs`;
        badgeCutWt.textContent = `Cut Wt: ${cutWeight.toFixed(2)} kg`;
        badgeStitchWt.textContent = `Stitch Wt: ${totalStitchWeight.toFixed(2)} kg`;

        // Check if weight matches cut weight (within 0.05 kg tolerance)
        const diff = Math.abs(totalStitchWeight - cutWeight);
        if (cutWeight > 0 && diff <= 0.05) {
            badgeWeightMatched.style.display = 'inline-block';
            badgeWeightMatched.className = 'badge bg-success text-white py-1.5 px-2';
            badgeWeightMatched.innerHTML = '<i class="bi bi-check2-circle"></i> Weight Matched';
        } else if (totalStitchWeight > cutWeight) {
            badgeWeightMatched.style.display = 'inline-block';
            badgeWeightMatched.className = 'badge bg-danger text-white py-1.5 px-2';
            badgeWeightMatched.innerHTML = `<i class="bi bi-exclamation-triangle"></i> Exceeds Cut Wt by ${(totalStitchWeight - cutWeight).toFixed(2)} kg`;
        } else {
            badgeWeightMatched.style.display = 'none';
        }
    }

    attachRowEvents();
    recalculateTotals();

    // ==========================================
    // CLIENT-SIDE FORM VALIDATION
    // ==========================================
    const form = document.getElementById('formEditStitching');
    const errorAlert = document.getElementById('stitchingValidationError');
    const errorMessage = document.getElementById('stitchingValidationMessage');

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        if (errorAlert) errorAlert.style.display = 'none';
    }

    form.addEventListener('input', function (e) {
        if (e.target.classList.contains('is-invalid')) {
            e.target.classList.remove('is-invalid');
            if (form.querySelectorAll('.is-invalid').length === 0 && errorAlert) {
                errorAlert.style.display = 'none';
            }
        }
    });

    form.addEventListener('change', function (e) {
        if (e.target.classList.contains('is-invalid')) {
            e.target.classList.remove('is-invalid');
            if (form.querySelectorAll('.is-invalid').length === 0 && errorAlert) {
                errorAlert.style.display = 'none';
            }
        }
    });

    form.addEventListener('submit', function (e) {
        clearErrors();
        let hasError = false;
        let firstInvalid = null;
        let missingFieldNames = [];
        let pricingError = false;

        function markInvalid(elem, fieldName) {
            if (!elem) return;
            elem.classList.add('is-invalid');
            if (!firstInvalid) firstInvalid = elem;
            if (fieldName && !missingFieldNames.includes(fieldName)) {
                missingFieldNames.push(fieldName);
            }
            hasError = true;
        }

        const stitchingName = document.getElementById('stitchingName');
        if (!stitchingName || !stitchingName.value.trim()) {
            markInvalid(stitchingName, 'Stitching Name');
        }

        const rows = tbody.querySelectorAll('tr');
        if (rows.length === 0) {
            hasError = true;
            missingFieldNames.push('Variant Items');
        }

        rows.forEach(tr => {
            const stitchQty = tr.querySelector('.input-stitch-qty');
            const perPcWt = tr.querySelector('.input-per-pc-wt');
            const totalWt = tr.querySelector('.input-row-total-wt');
            const purchaseCost = tr.querySelector('.input-purchase-cost');
            const basePrice = tr.querySelector('.input-base-price');
            const discPrice = tr.querySelector('.input-disc-price');

            if (!stitchQty || stitchQty.value.trim() === '' || isNaN(stitchQty.value) || Number(stitchQty.value) < 0) {
                markInvalid(stitchQty, 'Stitching Qty');
            }
            if (!perPcWt || perPcWt.value.trim() === '' || isNaN(perPcWt.value) || Number(perPcWt.value) <= 0) {
                markInvalid(perPcWt, 'Per Pc Wt');
            }
            if (!totalWt || totalWt.value.trim() === '' || isNaN(totalWt.value) || Number(totalWt.value) <= 0) {
                markInvalid(totalWt, 'Total Wt');
            }
            if (purchaseCost && purchaseCost.value.trim() !== '' && (isNaN(purchaseCost.value) || Number(purchaseCost.value) < 0)) {
                markInvalid(purchaseCost, 'Purchase Cost');
            }
            if (!basePrice || basePrice.value.trim() === '' || isNaN(basePrice.value) || Number(basePrice.value) < 0) {
                markInvalid(basePrice, 'Base Price');
            }
            if (!discPrice || discPrice.value.trim() === '' || isNaN(discPrice.value) || Number(discPrice.value) < 0) {
                markInvalid(discPrice, 'Discount Price');
            }
            const costVal = purchaseCost ? (Number(purchaseCost.value) || 0) : 0;
            const baseVal = basePrice ? Number(basePrice.value) : 0;
            const discVal = discPrice ? Number(discPrice.value) : 0;
            if (basePrice && discPrice && basePrice.value.trim() !== '' && discPrice.value.trim() !== ''
                && !isNaN(baseVal) && !isNaN(discVal)
                && (baseVal <= discVal || (costVal > 0 && (costVal >= discVal || costVal >= baseVal)))) {
                if (purchaseCost && costVal > 0 && (costVal >= discVal || costVal >= baseVal)) {
                    markInvalid(purchaseCost);
                }
                markInvalid(basePrice);
                markInvalid(discPrice);
                pricingError = true;
            }
        });

        if (hasError) {
            e.preventDefault();
            e.stopPropagation();
            if (errorAlert) {
                errorAlert.style.display = 'flex';
                if (pricingError) {
                    errorMessage.textContent = 'Prices must follow: Purchase Cost < Discount Price (Selling) < Base Price (MRP) for every variant.';
                } else if (missingFieldNames.length > 0) {
                    errorMessage.textContent = 'Please fill the empty input fields: ' + missingFieldNames.join(', ');
                } else {
                    errorMessage.textContent = 'Please fill in all empty required fields before saving.';
                }
            }
            if (firstInvalid) {
                firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstInvalid.focus();
            }
            return false;
        }
    });

    // Quick Add Tailor AJAX with Inline Mobile Validation
    const formQuickAddTailor = document.getElementById('formQuickAddTailor');
    const quickTailorPhone = document.getElementById('quickTailorPhone');
    const quickTailorPhoneError = document.getElementById('quickTailorPhoneError');

    function validateTailorPhoneInline() {
        if (!quickTailorPhone) return true;
        const val = quickTailorPhone.value.trim();
        if (!val) {
            quickTailorPhone.classList.remove('is-invalid', 'is-valid');
            quickTailorPhoneError.classList.add('d-none');
            quickTailorPhoneError.textContent = '';
            return true;
        }
        if (!/^[6-9]/.test(val)) {
            quickTailorPhone.classList.add('is-invalid');
            quickTailorPhone.classList.remove('is-valid');
            quickTailorPhoneError.classList.remove('d-none');
            quickTailorPhoneError.textContent = 'Mobile number must start with 6, 7, 8, or 9.';
            return false;
        }
        if (val.length < 10) {
            quickTailorPhone.classList.add('is-invalid');
            quickTailorPhone.classList.remove('is-valid');
            quickTailorPhoneError.classList.remove('d-none');
            quickTailorPhoneError.textContent = `Mobile number must be 10 digits (${val.length}/10 entered).`;
            return false;
        }
        quickTailorPhone.classList.remove('is-invalid');
        quickTailorPhone.classList.add('is-valid');
        quickTailorPhoneError.classList.add('d-none');
        quickTailorPhoneError.textContent = '';
        return true;
    }

    if (quickTailorPhone) {
        quickTailorPhone.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 10);
            validateTailorPhoneInline();
        });
        quickTailorPhone.addEventListener('blur', function() {
            validateTailorPhoneInline();
        });
    }

    if (formQuickAddTailor) {
        formQuickAddTailor.addEventListener('submit', function (e) {
            e.preventDefault();
            const name = document.getElementById('quickTailorName').value.trim();
            const phone = quickTailorPhone ? quickTailorPhone.value.trim() : '';
            const code = document.getElementById('quickTailorCode').value.trim();
            const errDiv = document.getElementById('quickTailorError');

            if (!name) return;

            if (phone && !validateTailorPhoneInline()) {
                quickTailorPhone.focus();
                return;
            }

            const formData = new FormData();
            formData.append('name', name);
            formData.append('phone', phone);
            formData.append('employee_code', code);
            formData.append('cutting_id', <?= (int)($batch['cutting_id'] ?? 0) ?>);

            fetch('<?= \App\Core\Controller::url('/api/stitching/quick-tailor') ?>', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const selectTailor = document.getElementById('selectTailor');
                    if (selectTailor) {
                        const opt = document.createElement('option');
                        opt.value = data.id;
                        opt.textContent = `${data.name} ${data.phone ? '(' + data.phone + ')' : ''}`.trim();
                        opt.selected = true;
                        selectTailor.appendChild(opt);
                    }

                    const tailorMenu = document.getElementById('tailorDropdownMenu');
                    if (tailorMenu) {
                        let checkboxList = document.getElementById('tailorCheckboxList');
                        if (!checkboxList) {
                            tailorMenu.innerHTML = '';
                            checkboxList = document.createElement('div');
                            checkboxList.id = 'tailorCheckboxList';
                            tailorMenu.appendChild(checkboxList);
                        }
                        const itemLabel = document.createElement('label');
                        itemLabel.className = 'dropdown-item rounded d-flex align-items-center gap-2 py-1 px-2 tailor-option-item';
                        itemLabel.style.cursor = 'pointer';

                        const cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.className = 'form-check-input mt-0 tailor-multi-cb';
                        cb.name = 'tailor_ids[]';
                        cb.value = String(data.id);
                        cb.dataset.label = data.name || '';
                        cb.checked = true;

                        const span = document.createElement('span');
                        span.className = 'small';
                        span.textContent = `${data.name}${data.phone ? ' (' + data.phone + ')' : ''}`;

                        itemLabel.appendChild(cb);
                        itemLabel.appendChild(span);
                        checkboxList.appendChild(itemLabel);
                        tailorMenu.dispatchEvent(new Event('change', { bubbles: true }));
                    }

                    // Close modal
                    const modalEl = document.getElementById('modalAddTailor');
                    if (modalEl && window.bootstrap) {
                        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                    }
                    formQuickAddTailor.reset();
                    if (quickTailorPhone) {
                        quickTailorPhone.classList.remove('is-invalid', 'is-valid');
                    }
                    errDiv.style.display = 'none';
                } else {
                    errDiv.textContent = data.message || 'Failed to save tailor.';
                    errDiv.style.display = 'block';
                }
            })
            .catch(err => {
                console.error(err);
                errDiv.textContent = 'Network error while saving tailor.';
                errDiv.style.display = 'block';
            });
        });
    }
});
</script>
<?php include __DIR__ . '/partials/stitching_label_print_js.php'; ?>
<script>
function buildStitchRowDisplayName(tr, fallbackName) {
    if (!tr) return fallbackName || 'Variant';
    const nameEl = tr.querySelector('.fw-bold.text-dark.small');
    const baseName = nameEl ? nameEl.textContent.trim() : (fallbackName || 'Variant');
    const lblInput = tr.querySelector('.row-catalog-label-name');
    const labelPrefix = lblInput ? lblInput.value.trim() : '';
    const hierEl = tr.querySelector('.bi-diagram-3')?.parentElement;
    const hierText = hierEl ? hierEl.textContent.trim() : '';
    const subcat = hierText.includes('›') ? hierText.split('›').pop().trim() : hierText;
    if (labelPrefix !== '') {
        return labelPrefix + ' — ' + baseName + (subcat !== '' ? ' (' + subcat + ')' : '');
    }
    if (subcat !== '') {
        return subcat + ' — ' + baseName;
    }
    return baseName;
}

function openStitchingVariantModalFromRow(btn) {
    const row = btn.closest('tr');
    const itemId = parseInt(btn.getAttribute('data-item-id'), 10) || 0;
    const name = buildStitchRowDisplayName(row, btn.getAttribute('data-variant-name') || 'Variant');
    const code = btn.getAttribute('data-product-code') || 'N/A';
    const defQty = parseInt(btn.getAttribute('data-default-qty'), 10) || 1;
    const qtyEl = row ? row.querySelector('.input-stitch-qty') : null;
    const q = Math.max(1, parseInt(qtyEl ? qtyEl.value : defQty, 10) || defQty || 1);
    openStitchingVariantLabelModal(itemId, name, q + ' pcs', q, {
        category: btn.getAttribute('data-category') || '-',
        subcategory: btn.getAttribute('data-subcategory') || '-',
        itemName: btn.getAttribute('data-item-name') || name,
        attributes: btn.getAttribute('data-attributes') || '-'
    });
}

function openStitchingBatchModalFromEditTable(batchId) {
    const items = [];
    document.querySelectorAll('#tbodyStitchingItems tr').forEach(function(tr) {
        const id = parseInt(tr.getAttribute('data-item-id'), 10) || 0;
        const qtyEl = tr.querySelector('.input-stitch-qty');
        const codeText = (tr.getAttribute('data-product-code') || '').trim();
        items.push({
            id: id,
            name: buildStitchRowDisplayName(tr, 'Variant'),
            product_code: codeText,
            qty: Math.max(1, parseInt(qtyEl ? qtyEl.value : 1, 10) || 1),
            category: tr.dataset.category || '-',
            subcategory: tr.dataset.subcategory || '-',
            item_name: tr.dataset.itemName || 'Variant',
            attributes: tr.dataset.attributes || '-'
        });
    });
    openStitchingBatchLabelModal(batchId, items);
}
</script>
