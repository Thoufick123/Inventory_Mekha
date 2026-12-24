<div class="container-fluid px-0">
    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-xs d-flex align-items-center mb-3" role="alert">
            <i class="bi bi-check-circle-fill fs-5 me-2"></i>
            <div><?= htmlspecialchars($flashSuccess) ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-xs d-flex align-items-center mb-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
            <div><?= htmlspecialchars($flashError) ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php
    $exportTitle = 'Export Catalog Management (Excel, PDF & CSV)';
    $exportSubtitle = 'Download categories, hierarchy, attributes and HSN master data';
    $exportUrl = \App\Core\Controller::url('/production/catalog-mapping/export');
    $prefix = 'catalog_mapping_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('catalog_mapping', 'export') || \App\Core\Auth::can('catalog_mapping', 'add')): ?>
        <div class="d-flex justify-content-end gap-2 mb-3">
            <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('catalog_mapping', 'add')): ?>
                <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#catalogExcelImportModal">
                    <i class="bi bi-file-earmark-arrow-up me-1"></i>Import Excel / CSV
                </button>
            <?php endif; ?>
            <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('catalog_mapping', 'export')): ?>
                <div class="d-flex align-items-center gap-2">
                    <select id="catalogExportScope" class="form-select form-select-sm" style="width: auto; min-width: 185px;" aria-label="Export section">
                        <option value="all">All Catalog (Merged)</option>
                        <option value="categories">Main Categories Only</option>
                        <option value="subcategories">Subcategories Only</option>
                        <option value="items">Item Names Only</option>
                        <option value="attributes">Product Attributes Only</option>
                        <option value="hsn">HSN Master Only</option>
                        <option value="variants">Variant IDs Only</option>
                    </select>
                    <div class="dropdown">
                        <button class="btn btn-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-download me-1"></i>Export Catalog
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="exportCatalogWithScope('excel')"><i class="bi bi-file-earmark-excel text-success me-2"></i>Excel</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="exportCatalogWithScope('pdf')"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>PDF</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0)" onclick="exportCatalogWithScope('csv')"><i class="bi bi-file-earmark-arrow-down text-secondary me-2"></i>CSV</a></li>
                        </ul>
                    </div>
                </div>
                <script>
                function exportCatalogWithScope(fmt) {
                    const scope = document.getElementById('catalogExportScope')?.value || 'all';
                    const base = <?= json_encode(\App\Core\Controller::url('/production/catalog-mapping/export')) ?>;
                    openExportPreview(fmt, base + '?format=' + encodeURIComponent(fmt) + '&scope=' + encodeURIComponent(scope));
                }
                </script>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($canEditExpiryAlert)): ?>
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h6 class="mb-1 fw-bold text-dark"><i class="bi bi-calendar2-week text-warning me-2"></i>Stock Expiry Alerts</h6>
                    <small class="text-muted">Highlight stocked products expiring within this many days; expired products are included, and 0 means expired or expiring today. <?= !empty($isSuperAdmin) ? 'Set per concern or leave on All Concerns for the global default.' : 'Saved separately for your concern.' ?></small>
                </div>
                <form method="post" action="<?= \App\Core\Controller::url('/production/catalog-mapping/update-expiry-alert-days') ?>" class="d-flex flex-wrap align-items-end gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <?php if (!empty($isSuperAdmin)): ?>
                        <div>
                            <label for="expiryAlertConcernId" class="form-label small fw-semibold mb-1">Concern</label>
                            <select name="concern_id" id="expiryAlertConcernId" class="form-select form-select-sm" style="width: 210px;" onchange="const url = new URL(window.location.href); if (this.value && this.value !== '0') { url.searchParams.set('stock_alert_concern_id', this.value); } else { url.searchParams.delete('stock_alert_concern_id'); } window.location.assign(url.toString());">
                                <option value="0" <?= empty($stockAlertConcernId) ? 'selected' : '' ?>>All Concerns (Global Default)</option>
                                <?php foreach ($stockAlertConcerns as $concern): ?>
                                    <option value="<?= (int)$concern['id'] ?>" <?= ((int)$concern['id'] === (int)$stockAlertConcernId ? 'selected' : '') ?>>
                                        <?= htmlspecialchars($concern['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($concern['code'], ENT_QUOTES, 'UTF-8') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div>
                        <label for="expiryAlertDays" class="form-label small fw-semibold mb-1">Warning window</label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="expiryAlertDays" name="expiry_alert_days" class="form-control" min="0" max="3650" step="1" value="<?= (int)($expiryAlertDays ?? 30) ?>" required style="width: 100px;">
                            <span class="input-group-text">days</span>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1"></i>Save</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($canEditLowStockAlert)): ?>
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h6 class="mb-1 fw-bold text-dark"><i class="bi bi-exclamation-triangle text-danger me-2"></i>Low Stock Alerts</h6>
                    <small class="text-muted">Flag stock at or below this quantity. This threshold is saved separately for each concern.</small>
                </div>
                <form method="post" action="<?= \App\Core\Controller::url('/production/catalog-mapping/update-low-stock-alert-threshold') ?>" class="d-flex flex-wrap align-items-end gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <?php if (!empty($isSuperAdmin)): ?>
                        <div>
                            <label for="stockAlertConcernId" class="form-label small fw-semibold mb-1">Concern</label>
                            <select name="concern_id" id="stockAlertConcernId" class="form-select form-select-sm" style="width: 210px;" onchange="const url = new URL(window.location.href); if (this.value && this.value !== '0') { url.searchParams.set('stock_alert_concern_id', this.value); } else { url.searchParams.delete('stock_alert_concern_id'); } window.location.assign(url.toString());">
                                <option value="0" <?= empty($stockAlertConcernId) ? 'selected' : '' ?>>All Concerns (Global Default)</option>
                                <?php foreach ($stockAlertConcerns as $concern): ?>
                                    <option value="<?= (int)$concern['id'] ?>" <?= ((int)$concern['id'] === (int)$stockAlertConcernId ? 'selected' : '') ?>>
                                        <?= htmlspecialchars($concern['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($concern['code'], ENT_QUOTES, 'UTF-8') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div>
                        <label for="lowStockAlertThreshold" class="form-label small fw-semibold mb-1">Alert at or below</label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="lowStockAlertThreshold" name="low_stock_threshold" class="form-control" min="1" max="1000000" step="1" value="<?= (int)$lowStockAlertThreshold ?>" required style="width: 110px;">
                            <span class="input-group-text">units</span>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-danger" <?= !empty($isSuperAdmin) && empty($stockAlertConcerns) ? 'disabled' : '' ?>>
                        <i class="bi bi-check2 me-1"></i>Save
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php
        $hierarchyPermissionModule = 'catalog_mapping';
        $hierarchyReturnUrl = '/production/catalog-mapping';
        $hierarchyRoutePrefix = '/production/catalog-mapping';
        require __DIR__ . '/partials/hierarchy_attributes_hsn.php';
    ?>
</div>

<?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('catalog_mapping', 'add')): ?>
<div class="modal fade" id="catalogExcelImportModal" tabindex="-1" aria-labelledby="catalogExcelImportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-light border-bottom px-4 py-3">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="catalogExcelImportModalLabel">
                        <i class="bi bi-file-earmark-spreadsheet text-primary me-2"></i>Import Catalog Master (Excel / CSV)
                    </h5>
                    <small class="text-muted">Upload your Excel workbook (.xlsx) or CSV to preview extracted Categories, Subcategories, Item Names &amp; HSNs per sheet. Existing records are automatically skipped.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-2 align-items-end mb-3">
                    <div class="col-md-8">
                        <label for="catalogImportFileInput" class="form-label small fw-semibold mb-1">Select Excel (.xlsx) or CSV (.csv) File</label>
                        <input type="file" class="form-control form-control-sm" id="catalogImportFileInput" accept=".xlsx,.csv">
                    </div>
                    <div class="col-md-4 d-flex gap-2">
                        <button type="button" class="btn btn-primary btn-sm flex-grow-1" id="btnCatalogImportPreview">
                            <i class="bi bi-search me-1"></i>Extract &amp; Preview
                        </button>
                    </div>
                </div>

                <div id="catalogImportAlert" class="alert d-none mb-3" role="alert"></div>

                <div id="catalogImportPreviewWrap" class="d-none">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <ul class="nav nav-pills nav-sm gap-1" id="catalogImportSheetTabs"></ul>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCatalogImportToggleFilters" data-bs-toggle="collapse" data-bs-target="#catalogImportFilterCollapse" aria-expanded="false" aria-controls="catalogImportFilterCollapse">
                                <i class="bi bi-funnel me-1"></i>Filters <i class="bi bi-chevron-down ms-1 small" id="catalogImportFilterChevron"></i>
                            </button>
                            <input type="text" class="form-control form-control-sm" id="catalogImportSearchInput" placeholder="Quick search..." style="width: 190px;">
                        </div>
                    </div>

                    <div class="collapse mb-3" id="catalogImportFilterCollapse">
                        <div class="card card-body bg-light border rounded-3 p-3">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label for="catalogImportFilterCat" class="form-label small fw-semibold mb-1">Main Category</label>
                                    <select id="catalogImportFilterCat" class="form-select form-select-sm">
                                        <option value="">All Main Categories</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="catalogImportFilterSub" class="form-label small fw-semibold mb-1">Sub Category</label>
                                    <select id="catalogImportFilterSub" class="form-select form-select-sm">
                                        <option value="">All Sub Categories</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="catalogImportFilterItem" class="form-label small fw-semibold mb-1">Item Name</label>
                                    <input type="text" id="catalogImportFilterItem" class="form-control form-control-sm" placeholder="Filter by item name...">
                                </div>
                                <div class="col-md-2">
                                    <label for="catalogImportFilterHsn" class="form-label small fw-semibold mb-1">HSN Code</label>
                                    <input type="text" id="catalogImportFilterHsn" class="form-control form-control-sm" placeholder="Filter HSN...">
                                </div>
                                <div class="col-md-1 d-grid">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCatalogImportResetFilters" title="Reset Filters">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div class="btn-group btn-group-sm" role="group" id="catalogImportModePills">
                            <button type="button" class="btn btn-primary active" data-view-mode="new">
                                <i class="bi bi-plus-circle me-1"></i>Only New (To Feed) <span class="badge bg-white text-primary ms-1" id="cntModeNew">0</span>
                            </button>
                            <button type="button" class="btn btn-outline-danger" data-view-mode="existing">
                                <i class="bi bi-exclamation-circle me-1"></i>Already in Catalog <span class="badge bg-danger text-white ms-1" id="cntModeExisting">0</span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-view-mode="all">
                                All Rows <span class="badge bg-secondary text-white ms-1" id="cntModeAll">0</span>
                            </button>
                        </div>
                        <div id="catalogImportStatsBar" class="d-flex flex-wrap gap-2"></div>
                    </div>

                    <div class="table-responsive border rounded-3" style="max-height: 380px;">
                        <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.82rem;">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="width: 36px;" class="text-center">
                                        <input type="checkbox" class="form-check-input" id="catalogImportSelectAll" checked title="Select / Deselect All">
                                    </th>
                                    <th>Sheet</th>
                                    <th>Row</th>
                                    <th>Category</th>
                                    <th>Subcategory</th>
                                    <th>Item Name</th>
                                    <th>HSN Code</th>
                                    <th>GST %</th>
                                </tr>
                            </thead>
                            <tbody id="catalogImportPreviewBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-top px-4 py-3 d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm d-none" id="btnCatalogImportCommitSheet">
                        <i class="bi bi-check2-circle me-1"></i>Update Picked (Selected Sheet)
                    </button>
                    <button type="button" class="btn btn-success btn-sm d-none" id="btnCatalogImportCommitAll">
                        <i class="bi bi-cloud-upload me-1"></i>Update Picked (All Sheets)
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const csrfToken = <?= json_encode($csrfToken ?? '') ?>;
    const previewUrl = <?= json_encode(\App\Core\Controller::url('/production/catalog-mapping/import-preview')) ?>;
    const commitUrl = <?= json_encode(\App\Core\Controller::url('/production/catalog-mapping/import-commit')) ?>;

    const fileInput = document.getElementById('catalogImportFileInput');
    const previewBtn = document.getElementById('btnCatalogImportPreview');
    const alertEl = document.getElementById('catalogImportAlert');
    const previewWrap = document.getElementById('catalogImportPreviewWrap');
    const tabsEl = document.getElementById('catalogImportSheetTabs');
    const statsEl = document.getElementById('catalogImportStatsBar');
    const tbodyEl = document.getElementById('catalogImportPreviewBody');
    const searchEl = document.getElementById('catalogImportSearchInput');
    const filterCatEl = document.getElementById('catalogImportFilterCat');
    const filterSubEl = document.getElementById('catalogImportFilterSub');
    const filterItemEl = document.getElementById('catalogImportFilterItem');
    const filterHsnEl = document.getElementById('catalogImportFilterHsn');
    const resetFiltersBtn = document.getElementById('btnCatalogImportResetFilters');
    const filterCollapseEl = document.getElementById('catalogImportFilterCollapse');
    const filterChevronEl = document.getElementById('catalogImportFilterChevron');
    const modePillsEl = document.getElementById('catalogImportModePills');
    const selectAllEl = document.getElementById('catalogImportSelectAll');
    const commitSheetBtn = document.getElementById('btnCatalogImportCommitSheet');
    const commitAllBtn = document.getElementById('btnCatalogImportCommitAll');

    let parsedSheets = [];
    let activeSheetIndex = -1; // -1 = All Sheets
    let activeViewMode = 'new'; // 'new' | 'existing' | 'all'

    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    }

    function showAlert(type, msg) {
        alertEl.className = 'alert alert-' + type + ' mb-3';
        alertEl.textContent = msg;
        alertEl.classList.remove('d-none');
    }

    function hideAlert() {
        alertEl.classList.add('d-none');
    }

    function statusBadge(status) {
        if (status === 'new') return '<span class="badge bg-success-subtle text-success border border-success-subtle ms-1" style="font-size:0.65rem;">NEW</span>';
        if (status === 'exists') return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1" style="font-size:0.65rem;">ALREADY EXISTS</span>';
        return '';
    }

    function isNewRow(r) {
        return r.cat_status === 'new' || r.sub_status === 'new' || r.item_status === 'new' || r.hsn_status === 'new';
    }

    function getSheetRows(mode = 'all') {
        const list = [];
        const addFromSheet = (s, sIdx) => {
            (s.rows || []).forEach((r, rIdx) => {
                const rowIsNew = isNewRow(r);
                if (mode === 'new' && !rowIsNew) return;
                if (mode === 'existing' && rowIsNew) return;
                list.push(Object.assign({ sheet_name: s.name, _sIdx: sIdx, _rIdx: rIdx, _isNew: rowIsNew }, r));
            });
        };
        if (activeSheetIndex === -1) {
            parsedSheets.forEach((s, sIdx) => addFromSheet(s, sIdx));
        } else if (parsedSheets[activeSheetIndex]) {
            addFromSheet(parsedSheets[activeSheetIndex], activeSheetIndex);
        }
        return list;
    }

    function syncFilterDropdowns() {
        const allInSheet = getSheetRows('all');
        const prevCat = filterCatEl ? filterCatEl.value : '';
        const prevSub = filterSubEl ? filterSubEl.value : '';

        const cats = new Set();
        allInSheet.forEach((r) => {
            if (r.category) cats.add(r.category);
        });
        if (filterCatEl) {
            filterCatEl.innerHTML = '<option value="">All Main Categories</option>'
                + Array.from(cats).sort((a, b) => a.localeCompare(b)).map((c) => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
            if (prevCat && cats.has(prevCat)) filterCatEl.value = prevCat;
        }

        const chosenCat = filterCatEl ? filterCatEl.value.toLowerCase() : '';
        const subs = new Set();
        allInSheet.forEach((r) => {
            if (r.subcategory && (!chosenCat || String(r.category || '').toLowerCase() === chosenCat)) {
                subs.add(r.subcategory);
            }
        });
        if (filterSubEl) {
            filterSubEl.innerHTML = '<option value="">All Sub Categories</option>'
                + Array.from(subs).sort((a, b) => a.localeCompare(b)).map((s) => `<option value="${esc(s)}">${esc(s)}</option>`).join('');
            if (prevSub && subs.has(prevSub)) filterSubEl.value = prevSub;
        }
    }

    function renderTabs() {
        let totalNewAll = 0;
        parsedSheets.forEach((s) => {
            (s.rows || []).forEach((r) => { if (isNewRow(r)) totalNewAll++; });
        });
        let html = `<li class="nav-item"><button type="button" class="nav-link py-1 px-2 small ${activeSheetIndex === -1 ? 'active' : ''}" data-sheet-idx="-1">All Sheets (${totalNewAll} new)</button></li>`;
        parsedSheets.forEach((s, idx) => {
            let newCnt = 0;
            (s.rows || []).forEach((r) => { if (isNewRow(r)) newCnt++; });
            html += `<li class="nav-item"><button type="button" class="nav-link py-1 px-2 small ${activeSheetIndex === idx ? 'active' : ''}" data-sheet-idx="${idx}">${esc(s.name)} (${newCnt} new)</button></li>`;
        });
        tabsEl.innerHTML = html;
        tabsEl.querySelectorAll('[data-sheet-idx]').forEach((btn) => {
            btn.addEventListener('click', () => {
                activeSheetIndex = Number(btn.getAttribute('data-sheet-idx'));
                renderTabs();
                syncFilterDropdowns();
                renderPreview();
            });
        });
    }

    function updateModePillsAndStats() {
        const allRows = getSheetRows('all');
        const newRows = allRows.filter((r) => r._isNew);
        const existingRows = allRows.filter((r) => !r._isNew);

        const cntNew = document.getElementById('cntModeNew');
        const cntExisting = document.getElementById('cntModeExisting');
        const cntAll = document.getElementById('cntModeAll');
        if (cntNew) cntNew.textContent = newRows.length;
        if (cntExisting) cntExisting.textContent = existingRows.length;
        if (cntAll) cntAll.textContent = allRows.length;

        if (modePillsEl) {
            modePillsEl.querySelectorAll('[data-view-mode]').forEach((btn) => {
                const m = btn.getAttribute('data-view-mode');
                const isActive = m === activeViewMode;
                btn.classList.remove('btn-primary', 'btn-outline-primary', 'btn-danger', 'btn-outline-danger', 'btn-secondary', 'btn-outline-secondary', 'active');
                if (m === 'new') btn.classList.add(isActive ? 'btn-primary' : 'btn-outline-primary');
                if (m === 'existing') btn.classList.add(isActive ? 'btn-danger' : 'btn-outline-danger');
                if (m === 'all') btn.classList.add(isActive ? 'btn-secondary' : 'btn-outline-secondary');
                if (isActive) btn.classList.add('active');
            });
        }

        const pickedCount = newRows.filter((r) => r._picked !== false).length;
        let newCat = 0, newSub = 0, newItm = 0, newHsn = 0;
        const seenCat = new Set(), seenSub = new Set(), seenItm = new Set(), seenHsn = new Set();
        newRows.forEach((r) => {
            if (r._picked === false) return;
            if (r.cat_status === 'new' && !seenCat.has(r.category.toLowerCase())) { seenCat.add(r.category.toLowerCase()); newCat++; }
            if (r.sub_status === 'new' && !seenSub.has((r.category + '|' + r.subcategory).toLowerCase())) { seenSub.add((r.category + '|' + r.subcategory).toLowerCase()); newSub++; }
            if (r.item_status === 'new' && !seenItm.has((r.category + '|' + r.subcategory + '|' + r.item_name).toLowerCase())) { seenItm.add((r.category + '|' + r.subcategory + '|' + r.item_name).toLowerCase()); newItm++; }
            if (r.hsn_status === 'new' && !seenHsn.has(r.hsn_code.toUpperCase())) { seenHsn.add(r.hsn_code.toUpperCase()); newHsn++; }
        });

        statsEl.innerHTML = `
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Picked: ${pickedCount} / ${newRows.length}</span>
            <span class="badge bg-success-subtle text-success border border-success-subtle">New Cat: ${newCat}</span>
            <span class="badge bg-success-subtle text-success border border-success-subtle">New Sub: ${newSub}</span>
            <span class="badge bg-success-subtle text-success border border-success-subtle">New Item: ${newItm}</span>
            <span class="badge bg-success-subtle text-success border border-success-subtle">New HSN: ${newHsn}</span>
        `;

        const totalAllPicked = parsedSheets.reduce((acc, s) => acc + (s.rows || []).filter((r) => isNewRow(r) && r._picked !== false).length, 0);
        commitAllBtn.classList.toggle('d-none', parsedSheets.length === 0);
        commitAllBtn.disabled = totalAllPicked === 0;
        commitSheetBtn.classList.toggle('d-none', activeSheetIndex === -1 || newRows.length === 0);
        commitSheetBtn.disabled = pickedCount === 0;
    }

    function renderPreview() {
        const rows = getSheetRows(activeViewMode);
        const q = (searchEl?.value || '').trim().toLowerCase();
        const fCat = (filterCatEl?.value || '').trim().toLowerCase();
        const fSub = (filterSubEl?.value || '').trim().toLowerCase();
        const fItem = (filterItemEl?.value || '').trim().toLowerCase();
        const fHsn = (filterHsnEl?.value || '').trim().toLowerCase();

        const filtered = rows.filter((r) => {
            if (fCat && String(r.category || '').toLowerCase() !== fCat) return false;
            if (fSub && String(r.subcategory || '').toLowerCase() !== fSub) return false;
            if (fItem && !String(r.item_name || '').toLowerCase().includes(fItem)) return false;
            if (fHsn && !String(r.hsn_code || '').toLowerCase().includes(fHsn)) return false;
            if (q && ![r.sheet_name, r.category, r.subcategory, r.item_name, r.hsn_code].some((v) => String(v || '').toLowerCase().includes(q))) return false;
            return true;
        });

        updateModePillsAndStats();

        if (filtered.length === 0) {
            const msg = activeViewMode === 'new'
                ? 'No new catalog rows match the current filter.'
                : (activeViewMode === 'existing' ? 'No already-existing catalog rows on this sheet.' : 'No rows match the current filter.');
            tbodyEl.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">${msg}</td></tr>`;
            if (selectAllEl) selectAllEl.checked = false;
        } else {
            tbodyEl.innerHTML = filtered.map((r) => {
                const rowClass = r._isNew ? '' : 'table-danger';
                const cbDisabled = r._isNew ? '' : 'disabled';
                const cbChecked = r._isNew && r._picked !== false ? 'checked' : '';
                return `
                    <tr class="${rowClass}">
                        <td class="text-center">
                            <input type="checkbox" class="form-check-input catalog-import-row-check" data-s-idx="${r._sIdx}" data-r-idx="${r._rIdx}" ${cbChecked} ${cbDisabled}>
                        </td>
                        <td><span class="badge bg-light text-dark border">${esc(r.sheet_name)}</span></td>
                        <td class="text-muted">${esc(r.row_num)}</td>
                        <td>${esc(r.category || '-')}${statusBadge(r.cat_status)}</td>
                        <td>${esc(r.subcategory || '-')}${statusBadge(r.sub_status)}</td>
                        <td>${esc(r.item_name || '-')}${statusBadge(r.item_status)}</td>
                        <td>${esc(r.hsn_code || '-')}${statusBadge(r.hsn_status)}</td>
                        <td>${r.gst_rate !== null && r.gst_rate !== '' ? esc(r.gst_rate) + '%' : '-'}</td>
                    </tr>
                `;
            }).join('');

            const enabledBoxes = Array.from(tbodyEl.querySelectorAll('.catalog-import-row-check:not(:disabled)'));
            if (selectAllEl) selectAllEl.checked = enabledBoxes.length > 0 && enabledBoxes.every((b) => b.checked);

            tbodyEl.querySelectorAll('.catalog-import-row-check:not(:disabled)').forEach((cb) => {
                cb.addEventListener('change', () => {
                    const sIdx = Number(cb.getAttribute('data-s-idx'));
                    const rIdx = Number(cb.getAttribute('data-r-idx'));
                    if (parsedSheets[sIdx] && parsedSheets[sIdx].rows && parsedSheets[sIdx].rows[rIdx]) {
                        parsedSheets[sIdx].rows[rIdx]._picked = cb.checked;
                    }
                    if (selectAllEl) {
                        const boxes = Array.from(tbodyEl.querySelectorAll('.catalog-import-row-check:not(:disabled)'));
                        selectAllEl.checked = boxes.length > 0 && boxes.every((b) => b.checked);
                    }
                    updateModePillsAndStats();
                });
            });
        }
    }

    if (modePillsEl) {
        modePillsEl.querySelectorAll('[data-view-mode]').forEach((btn) => {
            btn.addEventListener('click', () => {
                activeViewMode = btn.getAttribute('data-view-mode') || 'new';
                renderPreview();
            });
        });
    }

    if (filterCollapseEl && filterChevronEl) {
        filterCollapseEl.addEventListener('show.bs.collapse', () => {
            filterChevronEl.classList.remove('bi-chevron-down');
            filterChevronEl.classList.add('bi-chevron-up');
        });
        filterCollapseEl.addEventListener('hide.bs.collapse', () => {
            filterChevronEl.classList.remove('bi-chevron-up');
            filterChevronEl.classList.add('bi-chevron-down');
        });
    }

    if (filterCatEl) {
        filterCatEl.addEventListener('change', () => {
            syncFilterDropdowns();
            renderPreview();
        });
    }
    if (filterSubEl) filterSubEl.addEventListener('change', renderPreview);
    if (filterItemEl) filterItemEl.addEventListener('input', renderPreview);
    if (filterHsnEl) filterHsnEl.addEventListener('input', renderPreview);
    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', () => {
            if (filterCatEl) filterCatEl.value = '';
            syncFilterDropdowns();
            if (filterSubEl) filterSubEl.value = '';
            if (filterItemEl) filterItemEl.value = '';
            if (filterHsnEl) filterHsnEl.value = '';
            if (searchEl) searchEl.value = '';
            renderPreview();
        });
    }

    if (selectAllEl) {
        selectAllEl.addEventListener('change', () => {
            const checked = selectAllEl.checked;
            tbodyEl.querySelectorAll('.catalog-import-row-check:not(:disabled)').forEach((cb) => {
                cb.checked = checked;
                const sIdx = Number(cb.getAttribute('data-s-idx'));
                const rIdx = Number(cb.getAttribute('data-r-idx'));
                if (parsedSheets[sIdx] && parsedSheets[sIdx].rows && parsedSheets[sIdx].rows[rIdx]) {
                    parsedSheets[sIdx].rows[rIdx]._picked = checked;
                }
            });
            updateModePillsAndStats();
        });
    }

    if (previewBtn) {
        previewBtn.addEventListener('click', async () => {
            hideAlert();
            if (!fileInput.files || !fileInput.files[0]) {
                showAlert('warning', 'Please choose an .xlsx or .csv file first.');
                return;
            }
            previewBtn.disabled = true;
            previewBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Extracting...';
            try {
                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('catalog_file', fileInput.files[0]);
                const res = await fetch(previewUrl, { method: 'POST', body: fd });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Failed to parse uploaded file.');
                }
                parsedSheets = (data.sheets || []).map((s) => {
                    (s.rows || []).forEach((r) => { r._picked = isNewRow(r); });
                    return s;
                });
                activeSheetIndex = parsedSheets.length > 0 ? 0 : -1;
                activeViewMode = 'new';
                previewWrap.classList.remove('d-none');
                renderTabs();
                syncFilterDropdowns();
                renderPreview();
            } catch (err) {
                showAlert('danger', err.message || 'Error extracting Excel data.');
            } finally {
                previewBtn.disabled = false;
                previewBtn.innerHTML = '<i class="bi bi-search me-1"></i>Extract &amp; Preview';
            }
        });
    }

    if (searchEl) {
        searchEl.addEventListener('input', renderPreview);
    }

    async function commitRows(rowsToCommit, triggerBtn) {
        if (!rowsToCommit.length) {
            showAlert('warning', 'Please pick at least one row to update.');
            return;
        }
        hideAlert();
        const origHtml = triggerBtn.innerHTML;
        triggerBtn.disabled = true;
        triggerBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Updating...';
        try {
            const fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('rows_json', JSON.stringify(rowsToCommit));
            const res = await fetch(commitUrl, { method: 'POST', body: fd });
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Import failed.');
            }
            showAlert('success', data.message || 'Catalog updated successfully.');
            setTimeout(() => window.location.reload(), 1200);
        } catch (err) {
            showAlert('danger', err.message || 'Failed to update catalog.');
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = origHtml;
        }
    }

    if (commitSheetBtn) {
        commitSheetBtn.addEventListener('click', () => {
            const picked = getSheetRows('new').filter((r) => r._picked !== false);
            commitRows(picked, commitSheetBtn);
        });
    }
    if (commitAllBtn) {
        commitAllBtn.addEventListener('click', () => {
            const allPicked = [];
            parsedSheets.forEach((s) => (s.rows || []).forEach((r) => {
                if (isNewRow(r) && r._picked !== false) allPicked.push(r);
            }));
            commitRows(allPicked, commitAllBtn);
        });
    }
})();
</script>
<?php endif; ?>
