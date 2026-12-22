<?php
$isSuperAdmin = $ctx['is_super_admin'];
$concerns = $ctx['concerns'];
$selectedCids = $ctx['concern_ids'];
$activeConcern = $ctx['active_concern'];
$warehouses = $ctx['warehouses'];
$enabledCodes = $ctx['enabled_codes'];
$detailLevel = $detailLevel ?? 'SUMMARY';

$totalModules = 0;
foreach ($categories as $items) {
    $totalModules += count($items);
}

$months = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December',
];
$currentYear = (int) date('Y');
$years = range($currentYear - 3, $currentYear + 1);
?>
<style>
.ec-top-cards { display:grid; grid-template-columns:repeat(3,1fr); gap:14px; margin-bottom:18px; }
@media (max-width: 991px) { .ec-top-cards { grid-template-columns:1fr; } }
.ec-info-card {
    background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:14px 16px;
    display:flex; align-items:center; justify-content:space-between; gap:12px;
    box-shadow:0 1px 2px rgba(15,23,42,.04);
}
.ec-info-label { font-size:.7rem; font-weight:700; letter-spacing:.04em; color:#64748b; text-transform:uppercase; margin-bottom:4px; }
.ec-info-title { font-size:1rem; font-weight:700; color:var(--primary); display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.ec-info-title.teal { color:#0f766e; }
.ec-info-title.blue { color:var(--primary); }
.ec-info-sub { font-size:.75rem; color:#64748b; margin-top:3px; }
.ec-info-icon {
    width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center;
    font-size:1.05rem; flex-shrink:0;
}
.ec-icon-rose { background:var(--primary-light); color:var(--primary); }
.ec-icon-teal { background:#ecfdf5; color:#047857; }
.ec-icon-blue { background:var(--primary-light); color:var(--primary); }

.ec-main-card { background:#fff; border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 1px 3px rgba(15,23,42,.04); overflow:hidden; }
.ec-main-header {
    padding:14px 20px; border-bottom:1px solid #f1f5f9;
    display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;
}
.ec-main-title { font-size:1rem; font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px; margin:0; }
.ec-badge-primary { background:var(--primary-light); color:var(--primary); border:1px solid rgba(var(--primary-rgb), .25); font-size:.74rem; font-weight:600; padding:4px 10px; border-radius:999px; }

.ec-section { padding:18px 20px; border-bottom:1px solid #f1f5f9; }
.ec-step-header { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px; }
.ec-step-title { font-size:.9rem; font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px; }
.ec-step-num {
    width:20px; height:20px; border-radius:50%; background:var(--primary); color:#fff;
    font-size:.72rem; font-weight:700; display:inline-flex; align-items:center; justify-content:center;
}
.ec-seg-group { display:inline-flex; border:1px solid #cbd5e1; border-radius:8px; overflow:hidden; background:#fff; }
.ec-seg-btn {
    border:0; background:transparent; padding:6px 14px; font-size:.78rem; font-weight:600; color:#475569; cursor:pointer;
}
.ec-seg-btn.active { background:var(--primary); color:#fff; }

.ec-box {
    background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:14px 16px;
}
.ec-concern-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-top:10px; }
@media (max-width: 991px) { .ec-concern-grid { grid-template-columns:1fr; } }
.ec-concern-card {
    background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:10px 14px;
    display:flex; align-items:flex-start; justify-content:space-between; gap:10px; cursor:pointer;
    transition:border-color .15s, box-shadow .15s;
}
.ec-concern-card.selected { border-color:var(--primary); box-shadow:0 0 0 2px rgba(var(--primary-rgb), .1); }
.ec-concern-code {
    background:var(--primary-light); color:var(--primary); border:1px solid rgba(var(--primary-rgb), .25); font-size:.68rem; font-weight:700;
    padding:2px 7px; border-radius:6px; white-space:nowrap;
}

.ec-cat-title {
    font-size:.73rem; font-weight:700; letter-spacing:.05em; color:#64748b; text-transform:uppercase;
    margin:18px 0 10px; display:flex; align-items:center; gap:6px;
}
.ec-mod-row { cursor: pointer; }
.ec-mod-row.selected > td { background: var(--primary-light); }
.ec-mod-row.dimmed { opacity: .45; }
.ec-rec-pill {
    font-size:.7rem; font-weight:700; padding:2px 8px; border-radius:6px; white-space:nowrap;
    background:#f1f5f9; color:#64748b;
}
.ec-rec-pill.has-data { background:#dcfce7; color:#15803d; }

.ec-footer-bar {
    padding:16px 20px; background:#f8fafc; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;
}
.ec-btn-primary {
    background:var(--primary); color:#fff; border:0; border-radius:8px; padding:9px 18px; font-size:.85rem; font-weight:600;
}
.ec-btn-primary:hover { background:var(--primary-hover); color:#fff; }

.ec-preview-modal { --bs-modal-width: 1320px; max-width: 1320px; }
.ec-preview-modal .modal-content { height: calc(100vh - 2rem); border: 0; border-radius: 14px; box-shadow: 0 20px 60px rgba(15,23,42,.22); }
.ec-preview-modal .modal-header { padding: 16px 20px; border-bottom-color: #e2e8f0; }
.ec-preview-modal .modal-body { padding: 16px 20px; background: #f8fafc; }
.ec-preview-modal .modal-footer { padding: 12px 20px; border-top-color: #e2e8f0; background: #fff; }
.ec-preview-title { display:flex; align-items:center; gap:10px; font-size:1.05rem; font-weight:750; color:#0f172a; }
.ec-preview-title-icon { width:34px; height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:10px; background:var(--primary-light); color:var(--primary); }
.ec-preview-meta { margin-top:5px; font-size:.78rem; color:#64748b; }
.ec-preview-tabs { border-bottom:1px solid #e2e8f0; gap:6px; margin-bottom:16px; }
.ec-preview-tabs .nav-link { color:#64748b; font-size:.85rem; font-weight:650; border:0; border-bottom:2px solid transparent; border-radius:0; padding:10px 12px; }
.ec-preview-tabs .nav-link.active { color:var(--primary); background:transparent; border-bottom-color:var(--primary); }
.ec-preview-tabs .badge { margin-left:6px; background:#f1f5f9; color:#475569; }
.ec-preview-tools { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
.ec-preview-search { max-width:360px; }
.ec-preview-search .form-control { min-height:38px; border-color:#cbd5e1; }
.ec-preview-accordion .accordion-item { overflow:hidden; border:1px solid #e2e8f0; border-radius:10px !important; background:#fff; box-shadow:0 1px 2px rgba(15,23,42,.03); }
.ec-preview-accordion .accordion-button { gap:10px; padding:13px 15px; background:#fff; box-shadow:none; color:#0f172a; }
.ec-preview-accordion .accordion-button:not(.collapsed) { color:var(--primary); background:var(--primary-light); }
.ec-preview-accordion .accordion-button::after { margin-left:8px; }
.ec-preview-module-name { font-size:.87rem; font-weight:700; }
.ec-preview-module-count { flex-shrink:0; border-radius:999px; padding:3px 9px; background:#f1f5f9; color:#475569; font-size:.72rem; font-weight:700; }
.ec-preview-grain { margin-left:auto; color:#64748b; font-size:.75rem; font-weight:400; }
.ec-preview-accordion .accordion-body { padding:0; }
.ec-preview-table { margin-bottom:0; font-size:.8rem; }
.ec-preview-table thead th { position:sticky; top:0; z-index:1; white-space:nowrap; background:#334155; color:#fff; border-color:#475569; }
.ec-preview-table td { min-width:90px; vertical-align:middle; }
.ec-preview-pnl-table { min-width:1200px; font-size:.76rem; }
.ec-preview-pnl-table td { white-space:pre-line; }
.ec-preview-pnl-table .pnl-gross-row td { background:#e9f8ee !important; color:#166534; font-weight:700; }
.ec-preview-pnl-table .pnl-expense-row td { background:#fff7ed !important; color:#9a3412; font-weight:650; }
.ec-preview-pnl-table .pnl-net-row td { background:var(--primary-light) !important; color:var(--primary-hover); font-weight:750; border-top:2px solid rgba(var(--primary-rgb), 0.45); }
.ec-pnl-status { display:inline-block; padding:3px 8px; border-radius:999px; font-size:.7rem; font-weight:750; white-space:nowrap; }
.ec-pnl-status.profit { background:#dcfce7; color:#166534; }
.ec-pnl-status.loss { background:#fee2e2; color:#991b1b; }
.ec-pnl-status.neutral { background:#e2e8f0; color:#475569; }
.ec-pnl-status.warning { background:#fef3c7; color:#92400e; }
.ec-preview-dataset-note { padding:8px 14px; background:var(--primary-light); color:var(--primary-hover); font-size:.78rem; border-bottom:1px solid rgba(var(--primary-rgb), 0.2); }
.ec-preview-empty { padding:22px; color:#64748b; text-align:center; font-size:.85rem; }
@media (max-width: 575.98px) {
    .ec-preview-modal { margin:.5rem; }
    .ec-preview-modal .modal-content { height: calc(100vh - 1rem); }
    .ec-preview-modal .modal-header, .ec-preview-modal .modal-body { padding:12px; }
    .ec-preview-modal .modal-footer { padding:10px 12px; }
    .ec-preview-search { max-width:none; width:100%; }
    .ec-preview-grain { display:none; }
}
</style>

<div class="container-fluid py-3">
    <!-- Main Configure Export Dataset Form -->
    <form method="POST" action="<?= \App\Core\Controller::url($basePath . '/download') ?>" id="exportCenterForm">
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="format" id="exportFormatInput" value="csv">
        <input type="hidden" name="period_mode" id="periodModeInput" value="<?= htmlspecialchars($dateRange['mode']) ?>">
        <input type="hidden" name="detail_level" id="detailLevelInput" value="<?= htmlspecialchars($detailLevel) ?>">
        <input type="hidden" name="pnl_only_costed" id="exportPnlOnlyCostedInput" value="0">

        <div id="ecValidationAlert" class="alert alert-danger d-none mb-3" role="alert"></div>

        <div class="ec-main-card">
            <div class="ec-main-header">
                <h5 class="ec-main-title">
                    <i class="bi bi-sliders2 text-primary"></i>
                    Configure Export Dataset
                </h5>
                <span class="ec-badge-primary"><?= $totalModules ?> Data Modules Available</span>
            </div>

            <!-- Step 1: Select Export Date Period -->
            <div class="ec-section">
                <div class="ec-step-header">
                    <div class="ec-step-title">
                        <span class="ec-step-num">1</span>
                        Select Export Date Period
                    </div>
                    <div class="ec-seg-group">
                        <button type="button" class="ec-seg-btn <?= $dateRange['mode'] === 'month' ? 'active' : '' ?>" data-mode="month">Month-Wise</button>
                        <button type="button" class="ec-seg-btn <?= $dateRange['mode'] === 'custom' ? 'active' : '' ?>" data-mode="custom">Custom Date Range</button>
                    </div>
                </div>

                <div class="row g-3 align-items-end">
                    <div id="monthWiseMonthCol" class="col-md-4 <?= $dateRange['mode'] === 'month' ? '' : 'd-none' ?>">
                        <label class="form-label small fw-semibold text-muted">Select Month</label>
                        <select name="month" id="ecMonth" class="form-select ec-filter-trigger">
                            <?php foreach ($months as $num => $label): ?>
                                <option value="<?= $num ?>" <?= $dateRange['month'] === $num ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="monthWiseYearCol" class="col-md-4 <?= $dateRange['mode'] === 'month' ? '' : 'd-none' ?>">
                        <label class="form-label small fw-semibold text-muted">Select Year</label>
                        <select name="year" id="ecYear" class="form-select ec-filter-trigger">
                            <?php foreach ($years as $yr): ?>
                                <option value="<?= $yr ?>" <?= $dateRange['year'] === $yr ? 'selected' : '' ?>><?= $yr ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="customFromCol" class="col-md-4 <?= $dateRange['mode'] === 'custom' ? '' : 'd-none' ?>">
                        <label class="form-label small fw-semibold text-muted">From Date</label>
                        <input type="date" name="from_date" id="ecFromDate" class="form-control ec-filter-trigger" value="<?= htmlspecialchars($dateRange['start_date']) ?>">
                    </div>
                    <div id="customToCol" class="col-md-4 <?= $dateRange['mode'] === 'custom' ? '' : 'd-none' ?>">
                        <label class="form-label small fw-semibold text-muted">To Date</label>
                        <input type="date" name="to_date" id="ecToDate" class="form-control ec-filter-trigger" value="<?= htmlspecialchars($dateRange['end_date']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Select Concern</label>
                        <?php if ($isSuperAdmin): ?>
                            <div class="dropdown" id="ecConcernDropdown">
                                <button class="form-select text-start d-flex align-items-center justify-content-between"
                                        type="button"
                                        id="ecConcernDropdownBtn"
                                        data-bs-toggle="dropdown"
                                        data-bs-auto-close="outside"
                                        aria-expanded="false">
                                    <span id="ecConcernDropdownLabel" class="text-truncate">
                                        <?= empty($selectedCids) ? 'All Concerns (Consolidated)' : count($selectedCids) . ' Concern(s) Selected' ?>
                                    </span>
                                </button>
                                <div class="dropdown-menu w-100 p-2 shadow-sm" style="max-height: 260px; overflow-y: auto;">
                                    <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom px-1">
                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" id="btnAllConcerns">Select All</button>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" id="btnClearConcerns">Clear (All)</button>
                                    </div>
                                    <?php
                                    foreach ($concerns as $c):
                                        $cid = (int) $c['id'];
                                        $isSel = in_array($cid, $selectedCids, true);
                                        $cLabel = $c['name'] . ' (' . ($c['code'] ?? ('C-' . $cid)) . ')';
                                        ?>
                                        <label class="dropdown-item rounded d-flex align-items-center gap-2 py-1.5 px-2 mb-0" style="cursor: pointer;">
                                            <input type="checkbox"
                                                   class="form-check-input m-0 ec-concern-cb ec-filter-trigger"
                                                   name="concern_ids[]"
                                                   value="<?= $cid ?>"
                                                   data-label="<?= htmlspecialchars($cLabel, ENT_QUOTES, 'UTF-8') ?>"
                                                   <?= $isSel ? 'checked' : '' ?>>
                                            <span class="small text-dark text-truncate"><?= htmlspecialchars($cLabel) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php
else:
    $firstConcern = $concerns[0] ?? null;
    $fixedCid = $firstConcern ? (int) $firstConcern['id'] : 0;
    ?>
                            <select class="form-select" disabled>
                                <option selected>
                                    <?= $firstConcern ? htmlspecialchars($firstConcern['name'] . ' (' . ($firstConcern['code'] ?? ('C-' . $fixedCid)) . ')') : 'Assigned Concern' ?>
                                </option>
                            </select>
                            <?php if ($fixedCid > 0): ?>
                                <input type="hidden" name="concern_ids[]" value="<?= $fixedCid ?>">
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted" for="ecStaffSelect">Filter by Staff (Optional)</label>
                        <select name="staff_id" id="ecStaffSelect" class="form-select ec-filter-trigger">
                            <option value="0">All Staff Members</option>
                            <?php foreach (($staffList ?? []) as $stUser): ?>
                                <option value="<?= (int)$stUser['id'] ?>" <?= (int)($selectedStaffId ?? 0) === (int)$stUser['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$stUser['name']) ?> (<?= htmlspecialchars((string)$stUser['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Data Detail Level Selector -->
                <div class="ec-box mt-3">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div>
                            <div class="fw-bold small text-dark"><i class="bi bi-layers me-1 text-primary"></i> Data Detail Level</div>
                            <div class="text-muted" style="font-size:.75rem;">
                                Choose row grain: <strong>Summary</strong> (header/pre-aggregated totals), <strong>Detailed Records</strong> (line items), or <strong>Variant-wise Quantities</strong> (SKU/size breakdown).
                            </div>
                        </div>
                        <div class="ec-seg-group" id="detailLevelGroup">
                            <button type="button" class="ec-seg-btn ec-detail-btn <?= $detailLevel === 'SUMMARY' ? 'active' : '' ?>" data-detail="SUMMARY">Summary</button>
                            <button type="button" class="ec-seg-btn ec-detail-btn <?= $detailLevel === 'DETAILED' ? 'active' : '' ?>" data-detail="DETAILED">Detailed Records</button>
                            <button type="button" class="ec-seg-btn ec-detail-btn <?= $detailLevel === 'VARIANT' ? 'active' : '' ?>" data-detail="VARIANT">Variant-wise</button>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Step 2: Choose Data Modules to Include -->
            <div class="ec-section">
                <div class="ec-step-header">
                    <div class="ec-step-title">
                        <span class="ec-step-num">2</span>
                        Choose Data Modules to Include
                    </div>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="include_unsold_stock" value="1" id="toggleIncludeUnsoldStock">
                            <label class="form-check-label small fw-semibold text-muted" for="toggleIncludeUnsoldStock" title="When ON, Profit &amp; Loss also includes unsold on-hand stock items">Include Unsold Stock (P&amp;L)</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="toggleOnlyWithData">
                            <label class="form-check-label small fw-semibold text-muted" for="toggleOnlyWithData">Only With Data</label>
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-primary" id="btnSelectConcernModules"><i class="bi bi-check2-square me-1"></i>Select Concern Modules</button>
                            <button type="button" class="btn btn-outline-secondary" id="btnSelectAllModules">Select All</button>
                            <button type="button" class="btn btn-outline-secondary" id="btnClearModules">Clear</button>
                        </div>
                    </div>
                </div>

                <div class="table-responsive mt-3 border rounded-3">
                    <table class="table table-sm table-hover align-middle mb-0" id="ecModulesTable">
                        <thead class="table-light text-uppercase small text-muted" style="font-size: 0.72rem;">
                            <tr>
                                <th class="ps-3 text-center" style="width: 48px;">Select</th>
                                <th>Module Name</th>
                                <th class="text-end pe-3" style="width: 130px;">Records</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $catName => $modules): ?>
                                <tr class="table-light ec-cat-header" data-category="<?= htmlspecialchars($catName) ?>">
                                    <td colspan="3" class="ps-3 py-1.5 fw-bold text-uppercase text-primary" style="font-size: 0.72rem; letter-spacing: 0.04em;">
                                        <i class="bi bi-caret-right-fill me-1"></i><?= htmlspecialchars($catName) ?>
                                    </td>
                                </tr>
                                <?php
                                foreach ($modules as $mod):
                                    $key = $mod['key'];
                                    $cnt = (int) ($counts[$key] ?? 0);
                                    ?>
                                <tr class="ec-mod-row selected"
                                    data-category="<?= htmlspecialchars($catName) ?>"
                                    data-key="<?= htmlspecialchars($key) ?>"
                                    data-module-code="<?= htmlspecialchars($mod['module_code']) ?>"
                                    data-count="<?= $cnt ?>">
                                    <td class="ps-3 text-center">
                                        <input type="checkbox"
                                               class="form-check-input ec-mod-cb"
                                               name="modules[]"
                                               value="<?= htmlspecialchars($key) ?>"
                                               checked>
                                    </td>
                                    <td class="fw-semibold text-dark">
                                        <i class="bi <?= htmlspecialchars($mod['icon']) ?> text-primary me-1"></i>
                                        <span><?= htmlspecialchars($mod['title']) ?></span>
                                        <?php if (!empty($mod['is_snapshot'])): ?>
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1" style="font-size:.63rem;" title="Live snapshot as of export time (not filtered by date period)">Snapshot</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-3 text-nowrap">
                                        <span class="ec-rec-pill <?= $cnt > 0 ? 'has-data' : '' ?>" id="pill-<?= htmlspecialchars($key) ?>">
                                            <?= number_format($cnt) ?> <?= $cnt === 1 ? 'record' : 'records' ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Dedicated Stocks Filter Bar (shown only when Stocks is selected) -->
                <div id="ecStockFiltersPanel" class="mt-3 p-3 bg-light border rounded-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="small fw-bold text-primary text-uppercase" style="letter-spacing: 0.04em;">
                            <i class="bi bi-funnel me-1"></i>Stocks Filter Options
                        </div>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" id="btnResetStockFilters">
                            Reset Stock Filters
                        </button>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="ecStockCategory">Category</label>
                            <select class="form-select form-select-sm" name="stock_category_id" id="ecStockCategory">
                                <option value="">All Categories</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="ecStockSubcategory">Sub Category</label>
                            <select class="form-select form-select-sm" name="stock_subcategory_id" id="ecStockSubcategory">
                                <option value="">All Sub Categories</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="ecStockSubSubcategory">Item Name</label>
                            <select class="form-select form-select-sm" name="stock_sub_sub_category_id" id="ecStockSubSubcategory">
                                <option value="">All Item Names</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="ecStockProduct">Product</label>
                            <select class="form-select form-select-sm" name="stock_variant_id" id="ecStockProduct">
                                <option value="">All Products</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Action Bar -->
            <div class="ec-footer-bar">
                <div class="small text-muted">
                    <strong id="selectedModCount"><?= $totalModules ?></strong> modules selected
                    (<strong id="selectedRecTotal">0</strong> records) &bull;
                    Detail: <strong id="activeDetailLabel"><?= htmlspecialchars($detailLevel) ?></strong> &bull;
                    Period: <strong id="activePeriodLabel"><?= htmlspecialchars($dateRange['label']) ?></strong>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button type="button" class="btn btn-outline-primary btn-sm fw-semibold px-3 py-2" id="btnOpenPreviewModal">
                        <i class="bi bi-eye me-1"></i> Preview &amp; Print
                    </button>
                    <button type="submit" class="btn btn-outline-success btn-sm fw-semibold px-3 py-2" onclick="document.getElementById('exportFormatInput').value='xls';">
                        <i class="bi bi-file-earmark-excel me-1"></i> Download Excel (.xls)
                    </button>
                    <button type="submit" class="ec-btn-primary" onclick="document.getElementById('exportFormatInput').value='csv';">
                        <i class="bi bi-download me-1"></i> Export Consolidated CSV
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- Export Preview Modal -->
<div class="modal fade" id="exportPreviewModal" tabindex="-1" aria-labelledby="exportPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable ec-preview-modal">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title ec-preview-title" id="exportPreviewModalLabel">
                        <span class="ec-preview-title-icon"><i class="bi bi-graph-up-arrow"></i></span>
                        Live Report Preview
                    </h5>
                    <div class="ec-preview-meta" id="previewScopeMeta">Loading preview...</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="previewAlertBox" class="alert alert-warning d-none"></div>
                <div id="previewStockFiltersBar" class="mb-3 p-2 bg-light border rounded-3 d-none">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small fw-bold text-primary text-uppercase" style="letter-spacing: 0.04em;">
                            <i class="bi bi-funnel me-1"></i>Stocks Filter
                        </span>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" id="btnPvResetStockFilters">
                            Reset
                        </button>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-3">
                            <select class="form-select form-select-sm" id="pvStockCategory">
                                <option value="">All Categories</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select form-select-sm" id="pvStockSubcategory">
                                <option value="">All Sub Categories</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select form-select-sm" id="pvStockSubSubcategory">
                                <option value="">All Item Names</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select form-select-sm" id="pvStockProduct">
                                <option value="">All Products</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div id="previewContentBody">
                    <div class="text-center py-5 text-muted" role="status" aria-live="polite">
                        <div class="spinner-border spinner-border-sm me-2" role="status"></div> Loading dataset preview...
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <div class="small text-muted" id="previewRowSummary" aria-live="polite"></div>
                <div class="d-flex gap-2 flex-wrap justify-content-end">
                    <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-outline-success btn-sm" id="btnPreviewCsv">
                        <i class="bi bi-filetype-csv me-1"></i> Download CSV
                    </button>
                    <button type="button" class="ec-btn-primary btn-sm" id="btnPreviewPrint">
                        <i class="bi bi-printer me-1"></i> Print / Save PDF
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const basePath = <?= json_encode(\App\Core\Controller::url($basePath)) ?>;
    let enabledCodes = <?= json_encode(array_values($enabledCodes)) ?>;
    const isSuperAdmin = <?= json_encode($isSuperAdmin) ?>;

    const periodModeInput = document.getElementById('periodModeInput');
    const detailLevelInput = document.getElementById('detailLevelInput');
    const onlyWithDataToggle = document.getElementById('toggleOnlyWithData');
    const validationAlert = document.getElementById('ecValidationAlert');
    const exportForm = document.getElementById('exportCenterForm');

    function showValidationError(msg) {
        if (!validationAlert) return;
        if (!msg) {
            validationAlert.classList.add('d-none');
            validationAlert.textContent = '';
            return;
        }
        validationAlert.textContent = msg;
        validationAlert.classList.remove('d-none');
        validationAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function validateClientForm() {
        const checkedMods = document.querySelectorAll('.ec-mod-cb:checked').length;
        if (checkedMods === 0) {
            showValidationError('Please select at least one data module to export or preview.');
            return false;
        }
        if (periodModeInput.value === 'custom') {
            const f = document.getElementById('ecFromDate').value;
            const t = document.getElementById('ecToDate').value;
            if (!f || !t) {
                showValidationError('Both From Date and To Date are required in Custom Date Range mode.');
                return false;
            }
            if (f > t) {
                showValidationError('From Date cannot be greater than To Date.');
                return false;
            }
        }
        showValidationError('');
        return true;
    }

    // Period mode switch
    document.querySelectorAll('.ec-seg-btn[data-mode]').forEach(btn => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.mode;
            periodModeInput.value = mode;
            document.querySelectorAll('.ec-seg-btn[data-mode]').forEach(b => b.classList.toggle('active', b.dataset.mode === mode));
            document.getElementById('monthWiseMonthCol')?.classList.toggle('d-none', mode !== 'month');
            document.getElementById('monthWiseYearCol')?.classList.toggle('d-none', mode !== 'month');
            document.getElementById('customFromCol')?.classList.toggle('d-none', mode !== 'custom');
            document.getElementById('customToCol')?.classList.toggle('d-none', mode !== 'custom');
            refreshCounts();
        });
    });

    // Detail level switch
    document.querySelectorAll('.ec-detail-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const lvl = btn.dataset.detail;
            detailLevelInput.value = lvl;
            document.querySelectorAll('.ec-detail-btn').forEach(b => b.classList.toggle('active', b.dataset.detail === lvl));
            const lbl = document.getElementById('activeDetailLabel');
            if (lbl) lbl.textContent = lvl;
            refreshCounts();
        });
    });

    // Module selection controls
    function syncModuleUI() {
        let count = 0;
        let totalRecs = 0;
        const onlyData = onlyWithDataToggle.checked;
        document.querySelectorAll('.ec-mod-row').forEach(card => {
            const cb = card.querySelector('.ec-mod-cb');
            const recCount = parseInt(card.dataset.count || '0', 10);
            if (onlyData && recCount === 0) {
                cb.checked = false;
                card.classList.add('dimmed');
            } else {
                card.classList.remove('dimmed');
            }
            card.classList.toggle('selected', cb.checked);
            if (cb.checked) {
                count++;
                totalRecs += recCount;
            }
        });
        document.getElementById('selectedModCount').textContent = count;
        const totalEl = document.getElementById('selectedRecTotal');
        if (totalEl) totalEl.textContent = totalRecs.toLocaleString();
    }

    document.querySelectorAll('.ec-mod-row').forEach(row => {
        row.addEventListener('click', (e) => {
            if (e.target && e.target.classList.contains('ec-mod-cb')) return;
            const cb = row.querySelector('.ec-mod-cb');
            if (cb) {
                cb.checked = !cb.checked;
                syncModuleUI();
            }
        });
    });

    document.querySelectorAll('.ec-mod-cb').forEach(cb => {
        cb.addEventListener('change', syncModuleUI);
    });

    onlyWithDataToggle.addEventListener('change', () => {
        if (onlyWithDataToggle.checked) {
            document.querySelectorAll('.ec-mod-row').forEach(card => {
                const recCount = parseInt(card.dataset.count || '0', 10);
                card.querySelector('.ec-mod-cb').checked = recCount > 0;
            });
        }
        syncModuleUI();
    });

    document.getElementById('btnSelectAllModules').addEventListener('click', () => {
        onlyWithDataToggle.checked = false;
        document.querySelectorAll('.ec-mod-cb').forEach(cb => cb.checked = true);
        syncModuleUI();
    });

    document.getElementById('btnClearModules').addEventListener('click', () => {
        onlyWithDataToggle.checked = false;
        document.querySelectorAll('.ec-mod-cb').forEach(cb => cb.checked = false);
        syncModuleUI();
    });

    document.getElementById('btnSelectConcernModules').addEventListener('click', () => {
        onlyWithDataToggle.checked = false;
        document.querySelectorAll('.ec-mod-row').forEach(card => {
            const code = card.dataset.moduleCode;
            const cb = card.querySelector('.ec-mod-cb');
            cb.checked = enabledCodes.length === 0 || enabledCodes.includes(code);
        });
        syncModuleUI();
    });

    function syncConcernDropdownLabel() {
        const labelEl = document.getElementById('ecConcernDropdownLabel');
        if (!labelEl) return;
        const checked = Array.from(document.querySelectorAll('.ec-concern-cb:checked'));
        if (checked.length === 0) {
            labelEl.textContent = 'All Concerns (Consolidated)';
        } else if (checked.length === 1) {
            labelEl.textContent = checked[0].dataset.label || '1 Concern Selected';
        } else {
            labelEl.textContent = checked.length + ' Concerns Selected';
        }
    }

    document.getElementById('btnAllConcerns')?.addEventListener('click', () => {
        document.querySelectorAll('.ec-concern-cb').forEach(cb => cb.checked = true);
        syncConcernDropdownLabel();
        refreshCounts();
    });
    document.getElementById('btnClearConcerns')?.addEventListener('click', () => {
        document.querySelectorAll('.ec-concern-cb').forEach(cb => cb.checked = false);
        syncConcernDropdownLabel();
        refreshCounts();
    });

    // Live AJAX count refresh
    function refreshCounts() {
        syncConcernDropdownLabel();
        const params = new URLSearchParams();
        params.set('period_mode', periodModeInput.value);
        params.set('detail_level', detailLevelInput.value);
        params.set('month', document.getElementById('ecMonth').value);
        params.set('year', document.getElementById('ecYear').value);
        const fromEl = document.getElementById('ecFromDate');
        const toEl = document.getElementById('ecToDate');
        if (periodModeInput.value === 'custom' && fromEl && toEl && fromEl.value && toEl.value && fromEl.value > toEl.value) {
            toEl.value = fromEl.value;
        }
        params.set('from_date', fromEl ? fromEl.value : '');
        params.set('to_date', toEl ? toEl.value : '');
        const staffEl = document.getElementById('ecStaffSelect');
        if (staffEl && staffEl.value && staffEl.value !== '0') {
            params.set('staff_id', staffEl.value);
        }

        document.querySelectorAll('.ec-concern-cb:checked').forEach(cb => {
            params.append('concern_id[]', cb.value);
        });
        const scEl = document.getElementById('ecStockCategory');
        const sscEl = document.getElementById('ecStockSubcategory');
        const ssscEl = document.getElementById('ecStockSubSubcategory');
        const spEl = document.getElementById('ecStockProduct');
        if (scEl && scEl.value) params.set('stock_category_id', scEl.value);
        if (sscEl && sscEl.value) params.set('stock_subcategory_id', sscEl.value);
        if (ssscEl && ssscEl.value) params.set('stock_sub_sub_category_id', ssscEl.value);
        if (spEl && spEl.value) params.set('stock_variant_id', spEl.value);
        const unsoldEl = document.getElementById('toggleIncludeUnsoldStock');
        if (unsoldEl && unsoldEl.checked) params.set('include_unsold_stock', '1');

        fetch(basePath + '/counts?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                if (data.error) {
                    showValidationError(data.error);
                    return;
                }
                showValidationError('');
                if (data.enabled_codes) enabledCodes = data.enabled_codes;
                if (data.stock_filter_options) {
                    stockFilterOpts = data.stock_filter_options;
                    renderStockFilterDropdowns(true);
                }
                if (data.date_range && data.date_range.label) {
                    document.getElementById('activePeriodLabel').textContent = data.date_range.label;
                }
                if (data.counts) {
                    const activeKeys = Object.keys(data.counts);
                    document.querySelectorAll('.ec-mod-row').forEach(card => {
                        const key = card.dataset.key;
                        const isVisible = activeKeys.includes(key);
                        card.style.display = isVisible ? '' : 'none';
                        if (!isVisible) {
                            card.querySelector('.ec-mod-cb').checked = false;
                        }
                    });
                    document.querySelectorAll('.ec-cat-header').forEach(catRow => {
                        const catName = catRow.dataset.category;
                        const anyVisible = Array.from(document.querySelectorAll(`.ec-mod-row[data-category="${CSS.escape(catName)}"]`)).some(r => r.style.display !== 'none');
                        catRow.style.display = anyVisible ? '' : 'none';
                    });
                    Object.entries(data.counts).forEach(([key, val]) => {
                        const card = document.querySelector(`.ec-mod-row[data-key="${key}"]`);
                        const pill = document.getElementById('pill-' + key);
                        if (card) card.dataset.count = val;
                        if (pill) {
                            pill.textContent = val.toLocaleString() + (val === 1 ? ' record' : ' records');
                            pill.classList.toggle('has-data', val > 0);
                        }
                    });
                }
                syncModuleUI();
            })
            .catch(() => {});
    }

    function escapeHtml(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatOverviewValue(value, format) {
        const number = Number(value) || 0;
        if (format === 'currency') {
            return new Intl.NumberFormat('en-IN', {
                style: 'currency',
                currency: 'INR',
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }).format(number);
        }
        if (format === 'percentage') {
            return number.toLocaleString('en-IN', { maximumFractionDigits: 2 }) + '%';
        }
        return number.toLocaleString('en-IN', { maximumFractionDigits: 2 });
    }

    function renderOverview(overview) {
        if (!overview) return '';
        const cards = overview.cards || [];
        const financialRows = overview.financial_rows || [];
        const operationRows = overview.operation_rows || [];
        const toneClasses = {
            success: 'border-success bg-success-subtle',
            danger: 'border-danger bg-danger-subtle',
            primary: 'border-primary bg-primary-subtle',
            warning: 'border-warning bg-warning-subtle'
        };
        let html = '<section aria-label="Live export summary">';

        if (cards.length) {
            html += '<div class="row g-3 mb-3">';
            cards.forEach(card => {
                const toneClass = toneClasses[card.tone] || 'border-secondary bg-light';
                html += `<div class="col-12 col-sm-6 col-xl-3"><div class="h-100 border rounded-3 p-3 ${toneClass}">`;
                html += `<div class="small text-muted fw-semibold text-uppercase mb-1">${escapeHtml(card.label)}</div>`;
                html += `<div class="fs-5 fw-bold text-dark mb-1">${escapeHtml(formatOverviewValue(card.value, card.format))}</div>`;
                html += `<div class="small text-muted">${escapeHtml(card.detail)}</div></div></div>`;
            });
            html += '</div>';
        }

        if (financialRows.length) {
            html += '<div class="border rounded-3 mb-3 overflow-hidden bg-white"><div class="bg-white border-bottom px-3 py-2 fw-semibold">Financial breakdown</div>';
            html += '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Source</th><th class="text-end">Records</th><th class="text-end">Amount</th></tr></thead><tbody>';
            financialRows.forEach(row => {
                html += `<tr><td>${escapeHtml(row.label)}</td><td class="text-end">${escapeHtml(Number(row.records || 0).toLocaleString('en-IN'))}</td><td class="text-end">${escapeHtml(formatOverviewValue(row.amount, 'currency'))}</td></tr>`;
            });
            html += '</tbody></table></div>';
            if (overview.financial_note) {
                html += `<div class="small text-muted px-3 py-2 border-top">${escapeHtml(overview.financial_note)}</div>`;
            }
            html += '</div>';
        }

        if (operationRows.length) {
            html += '<div class="border rounded-3 mb-3 overflow-hidden bg-white"><div class="bg-white border-bottom px-3 py-2 fw-semibold">Operations and stock</div>';
            html += '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Process</th><th class="text-end">Records / SKUs</th><th class="text-end">Output</th><th class="text-end">Additional</th></tr></thead><tbody>';
            operationRows.forEach(row => {
                const output = `${escapeHtml(row.output_label)}: ${escapeHtml(formatOverviewValue(row.output_qty, row.output_format))}`;
                const secondary = row.secondary_label
                    ? `${escapeHtml(row.secondary_label)}: ${escapeHtml(formatOverviewValue(row.secondary_qty, row.secondary_format))}`
                    : 'N/A';
                html += `<tr><td>${escapeHtml(row.label)}</td><td class="text-end">${escapeHtml(Number(row.records || 0).toLocaleString('en-IN'))}</td><td class="text-end">${output}</td><td class="text-end">${secondary}</td></tr>`;
            });
            html += '</tbody></table></div>';
            if (operationRows.some(row => row.label === 'Live stock snapshot') && overview.stock_note) {
                html += `<div class="small text-muted px-3 py-2 border-top">${escapeHtml(overview.stock_note)}</div>`;
            }
            html += '</div>';
        }

        return html + '</section>';
    }

    exportForm?.addEventListener('submit', (e) => {
        if (!validateClientForm()) {
            e.preventDefault();
        }
    });

    function loadPreviewData(preferredTab = 'overview') {
        const previewBody = document.getElementById('previewContentBody');
        const previewAlert = document.getElementById('previewAlertBox');
        const previewMeta = document.getElementById('previewScopeMeta');
        const previewSummary = document.getElementById('previewRowSummary');

        previewAlert.classList.add('d-none');
        previewBody.innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading dataset preview...</div>';

        const fd = new FormData(exportForm);
        fetch(basePath + '/preview', {
            method: 'POST',
            body: fd,
            headers: { 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            if (data.error) {
                previewBody.innerHTML = '';
                previewAlert.textContent = data.error;
                previewAlert.classList.remove('d-none');
                return;
            }
            if (data.meta) {
                previewMeta.textContent = `Scope: ${data.meta.scope} | Period: ${data.meta.period} | Detail: ${data.meta.detail_level}`;
            }
            previewSummary.textContent = `${data.total_rows.toLocaleString()} total record(s) across ${data.datasets.length} module(s)`;
            if (data.oversized) {
                previewAlert.innerHTML = `<strong>Oversized Export (${data.total_rows.toLocaleString()} rows):</strong> Printable reports are capped at ${data.max_rows} rows. Use <strong>Download CSV</strong> for complete detailed/variant exports.`;
                previewAlert.classList.remove('d-none');
            }

            let html = `<ul class="nav ec-preview-tabs" id="previewTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="preview-overview-tab" data-bs-toggle="tab" data-bs-target="#preview-overview-panel" type="button" role="tab" aria-controls="preview-overview-panel" aria-selected="true">
                        <i class="bi bi-bar-chart-line me-1"></i>Overview
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="preview-modules-tab" data-bs-toggle="tab" data-bs-target="#preview-modules-panel" type="button" role="tab" aria-controls="preview-modules-panel" aria-selected="false">
                        <i class="bi bi-table me-1"></i>Module data<span class="badge">${data.datasets.length}</span>
                    </button>
                </li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="preview-overview-panel" role="tabpanel" aria-labelledby="preview-overview-tab">
                    ${renderOverview(data.overview) || '<div class="ec-preview-empty bg-white border rounded-3">No summary is available for the selected modules.</div>'}
                </div>
                <div class="tab-pane fade" id="preview-modules-panel" role="tabpanel" aria-labelledby="preview-modules-tab">
                    <div class="ec-preview-tools">
                        <div class="input-group ec-preview-search">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="search" class="form-control" id="previewModuleSearch" placeholder="Find a module..." aria-label="Find a module">
                        </div>
                        ${data.datasets.some(d => d.key === 'profit_loss') ? `
                        <div class="form-check form-switch mb-0 d-flex align-items-center gap-2 px-2 py-1 rounded-3 border bg-white">
                            <input class="form-check-input m-0" type="checkbox" role="switch" id="previewPnlOnlyCostedToggle" ${(document.getElementById('exportPnlOnlyCostedInput')?.value === '1') ? 'checked' : ''}>
                            <label class="form-check-label small fw-semibold text-dark mb-0" for="previewPnlOnlyCostedToggle" style="cursor:pointer;">Only Purchase Cost Given</label>
                        </div>` : ''}
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="small text-muted" id="previewModuleCount">${data.datasets.length} module(s)</span>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="previewExpandAll"><i class="bi bi-arrows-expand me-1"></i>Expand all</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="previewCollapseAll"><i class="bi bi-arrows-collapse me-1"></i>Collapse all</button>
                        </div>
                    </div>
                    <div class="accordion ec-preview-accordion d-grid gap-2" id="previewDatasetAccordion">`;
            data.datasets.forEach((ds, index) => {
                const collapseId = `preview-dataset-collapse-${index}`;
                const titleId = `preview-dataset-title-${index}`;
                html += `<div class="accordion-item preview-dataset-item" data-search="${escapeHtml(ds.title).toLocaleLowerCase()}">`;
                html += `<h3 class="accordion-header" id="${titleId}"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}" aria-expanded="false" aria-controls="${collapseId}">`;
                html += `<span class="ec-preview-module-name">${escapeHtml(ds.title)}</span>`;
                html += `<span class="ec-preview-module-count">${Number(ds.record_count ?? ds.total_count ?? 0).toLocaleString('en-IN')} records</span>`;
                html += `<span class="ec-preview-grain">Grain: ${escapeHtml(ds.grain)}</span></button></h3>`;
                html += `<div id="${collapseId}" class="accordion-collapse collapse" aria-labelledby="${titleId}"><div class="accordion-body">`;
                if (ds.note) {
                    html += `<div class="ec-preview-dataset-note">${escapeHtml(ds.note)}</div>`;
                }
                if (ds.truncated) {
                    html += `<div class="px-3 py-2 bg-warning-subtle text-warning-emphasis small border-bottom">Showing first 100 of ${ds.total_count} rows in preview. Download CSV/Excel for all rows.</div>`;
                }
                const isProfitLoss = ds.key === 'profit_loss';
                const headers = ds.headers || [];
                const headerIndexes = Object.fromEntries(headers.map((header, i) => [header, i]));
                const tableClass = isProfitLoss ? 'ec-preview-table ec-preview-pnl-table' : 'ec-preview-table';
                html += `<div class="table-responsive"><table class="table table-sm table-hover table-striped ${tableClass}">`;
                if (ds.headers && ds.headers.length) {
                    html += `<thead class="table-dark"><tr>${ds.headers.map(h => `<th>${escapeHtml(h)}</th>`).join('')}</tr></thead>`;
                }
                html += `<tbody>`;
                if (!ds.rows || ds.rows.length === 0) {
                    const span = Math.max(1, (ds.headers || []).length);
                    html += `<tr><td colspan="${span}" class="ec-preview-empty">No records found for the selected filters.</td></tr>`;
                } else {
                    ds.rows.forEach(row => {
                        const cells = Array.isArray(row) ? row : Object.values(row);
                        const label = String(cells[0] ?? '');
                        const footer = isProfitLoss
                            ? ({
                                'TOTAL GROSS': ['pnl-gross-row', 'GEN / SOLD'],
                                'LESS: OPERATING EXPENSES': ['pnl-expense-row', 'REALIZED P/L'],
                                'FINAL NET PROFIT / LOSS': ['pnl-net-row', 'EXPECTED P/L']
                            }[label.split(' (')[0]] || null)
                            : null;
                        const statusIndex = headerIndexes['STATUS'];
                        const renderCell = (cell, cellIndex) => {
                            const value = cell ?? '';
                            if (cellIndex === statusIndex && value !== '') {
                                const status = String(value);
                                const tone = /cost not set|cost missing/i.test(status)
                                    ? 'warning'
                                    : (/loss/i.test(status) ? 'loss' : (/profit/i.test(status) ? 'profit' : 'neutral'));
                                return `<td><span class="ec-pnl-status ${tone}">${escapeHtml(status)}</span></td>`;
                            }
                            const moneyHeaders = ['PURCHASE RATE', 'SELLING PRICE', 'UNIT P/L', 'TOTAL COST', 'TOTAL SELLING', 'EXPECTED P/L', 'REALIZED P/L'];
                            if (moneyHeaders.includes(headers[cellIndex]) && value !== '' && Number.isFinite(Number(value))) {
                                return `<td>${escapeHtml(formatOverviewValue(value, 'currency'))}</td>`;
                            }
                            if (headers[cellIndex] === 'MARGIN %' && value !== '' && Number.isFinite(Number(value))) {
                                return `<td>${escapeHtml(formatOverviewValue(value, 'percentage'))}</td>`;
                            }
                            return `<td>${escapeHtml(value)}</td>`;
                        };

                        if (footer) {
                            const [rowClass, spanHeader] = footer;
                            const span = headerIndexes[spanHeader] || 1;
                            html += `<tr class="${rowClass}"><td colspan="${span}">${escapeHtml(label)}</td>`;
                            for (let cellIndex = span; cellIndex < cells.length; cellIndex++) {
                                html += renderCell(cells[cellIndex], cellIndex);
                            }
                            html += '</tr>';
                        } else {
                            html += `<tr>${cells.map((cell, cellIndex) => renderCell(cell, cellIndex)).join('')}</tr>`;
                        }
                    });
                }
                html += `</tbody></table></div></div></div></div>`;
            });
            html += '</div></div></div>';
            previewBody.innerHTML = html;

            const moduleItems = Array.from(previewBody.querySelectorAll('.preview-dataset-item'));
            const moduleSearch = previewBody.querySelector('#previewModuleSearch');
            const moduleCount = previewBody.querySelector('#previewModuleCount');
            moduleSearch?.addEventListener('input', () => {
                const query = moduleSearch.value.trim().toLocaleLowerCase();
                let visibleCount = 0;
                moduleItems.forEach(item => {
                    const visible = item.dataset.search.includes(query);
                    item.classList.toggle('d-none', !visible);
                    if (visible) visibleCount++;
                });
                moduleCount.textContent = `${visibleCount} of ${moduleItems.length} module(s)`;
            });
            previewBody.querySelector('#previewExpandAll')?.addEventListener('click', () => {
                moduleItems.filter(item => !item.classList.contains('d-none')).forEach(item => {
                    bootstrap.Collapse.getOrCreateInstance(item.querySelector('.accordion-collapse'), { toggle: false }).show();
                });
            });
            previewBody.querySelector('#previewCollapseAll')?.addEventListener('click', () => {
                moduleItems.forEach(item => {
                    bootstrap.Collapse.getOrCreateInstance(item.querySelector('.accordion-collapse'), { toggle: false }).hide();
                });
            });
            previewBody.querySelector('#previewPnlOnlyCostedToggle')?.addEventListener('change', (e) => {
                const hiddenInput = document.getElementById('exportPnlOnlyCostedInput');
                if (hiddenInput) {
                    hiddenInput.value = e.target.checked ? '1' : '0';
                }
                loadPreviewData('modules');
            });
            if (preferredTab === 'modules') {
                const modTabBtn = previewBody.querySelector('#preview-modules-tab');
                if (modTabBtn) {
                    bootstrap.Tab.getOrCreateInstance(modTabBtn).show();
                }
                moduleItems.forEach(item => {
                    bootstrap.Collapse.getOrCreateInstance(item.querySelector('.accordion-collapse'), { toggle: false }).show();
                });
            }
        })
        .catch(() => {
            previewBody.innerHTML = '<div class="alert alert-danger">Failed to load preview.</div>';
        });
    }

    document.getElementById('btnOpenPreviewModal')?.addEventListener('click', () => {
        if (!validateClientForm()) return;
        const modalEl = document.getElementById('exportPreviewModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const stocksChecked = !!document.querySelector('.ec-mod-cb[value="stocks"]:checked');
        const pvBar = document.getElementById('previewStockFiltersBar');
        if (pvBar) {
            pvBar.classList.toggle('d-none', !stocksChecked);
            if (stocksChecked) syncPreviewStockFiltersFromMain();
        }
        modal.show();
        loadPreviewData();
    });

    document.getElementById('btnPreviewPrint')?.addEventListener('click', () => {
        if (!validateClientForm()) return;
        document.getElementById('exportFormatInput').value = 'print';
        const prevTarget = exportForm.getAttribute('target');
        exportForm.setAttribute('target', '_blank');
        exportForm.submit();
        if (prevTarget) {
            exportForm.setAttribute('target', prevTarget);
        } else {
            exportForm.removeAttribute('target');
        }
    });

    document.getElementById('btnPreviewCsv')?.addEventListener('click', () => {
        if (!validateClientForm()) return;
        document.getElementById('exportFormatInput').value = 'csv';
        exportForm.removeAttribute('target');
        exportForm.submit();
    });

    let stockFilterOpts = <?= json_encode($stockFilterOptions ?? ['categories' => [], 'subcategories' => [], 'sub_subcategories' => [], 'products' => []], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const stockFilterPanel = document.getElementById('ecStockFiltersPanel');
    const stockCatSel = document.getElementById('ecStockCategory');
    const stockSubSel = document.getElementById('ecStockSubcategory');
    const stockSubSubSel = document.getElementById('ecStockSubSubcategory');
    const stockProdSel = document.getElementById('ecStockProduct');

    function syncStockFilterPanel() {
        const stocksCb = document.querySelector('.ec-mod-cb[value="stocks"]');
        if (stockFilterPanel) {
            stockFilterPanel.style.display = (stocksCb && stocksCb.checked) ? '' : 'none';
        }
    }

    function populateSelect(sel, items, defaultLabel, preserveVal) {
        if (!sel) return;
        const prev = preserveVal ? sel.value : '';
        sel.innerHTML = `<option value="">${defaultLabel}</option>`;
        items.forEach(item => {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.textContent = item.name;
            if (prev && String(item.id) === prev) opt.selected = true;
            sel.appendChild(opt);
        });
    }

    function renderStockFilterDropdowns(preserveAll = false) {
        populateSelect(stockCatSel, stockFilterOpts.categories || [], 'All Categories', preserveAll);
        const catId = parseInt(stockCatSel?.value || '0', 10);

        const subs = (stockFilterOpts.subcategories || []).filter(s => !catId || Number(s.category_id) === catId);
        populateSelect(stockSubSel, subs, 'All Sub Categories', preserveAll);
        const subId = parseInt(stockSubSel?.value || '0', 10);

        const subSubs = (stockFilterOpts.sub_subcategories || []).filter(ss => {
            if (subId && Number(ss.subcategory_id) !== subId) return false;
            if (catId && Number(ss.category_id) !== catId) return false;
            return true;
        });
        populateSelect(stockSubSubSel, subSubs, 'All Sub-Sub Categories', preserveAll);
        const subSubId = parseInt(stockSubSubSel?.value || '0', 10);

        const prods = (stockFilterOpts.products || []).filter(p => {
            if (subSubId && Number(p.sub_sub_category_id) !== subSubId) return false;
            if (subId && Number(p.subcategory_id) !== subId) return false;
            if (catId && Number(p.category_id) !== catId) return false;
            return true;
        });
        populateSelect(stockProdSel, prods, 'All Products', preserveAll);
    }

    stockCatSel?.addEventListener('change', () => {
        if (stockSubSel) stockSubSel.value = '';
        if (stockSubSubSel) stockSubSubSel.value = '';
        if (stockProdSel) stockProdSel.value = '';
        const pvCatSel = document.getElementById('pvStockCategory');
    const pvSubSel = document.getElementById('pvStockSubcategory');
    const pvSubSubSel = document.getElementById('pvStockSubSubcategory');
    const pvProdSel = document.getElementById('pvStockProduct');

    function syncPreviewStockFiltersFromMain() {
        if (!pvCatSel) return;
        pvCatSel.innerHTML = stockCatSel ? stockCatSel.innerHTML : '<option value="">All Categories</option>';
        pvCatSel.value = stockCatSel ? stockCatSel.value : '';
        pvSubSel.innerHTML = stockSubSel ? stockSubSel.innerHTML : '<option value="">All Sub Categories</option>';
        pvSubSel.value = stockSubSel ? stockSubSel.value : '';
        pvSubSubSel.innerHTML = stockSubSubSel ? stockSubSubSel.innerHTML : '<option value="">All Sub-Sub Categories</option>';
        pvSubSubSel.value = stockSubSubSel ? stockSubSubSel.value : '';
        pvProdSel.innerHTML = stockProdSel ? stockProdSel.innerHTML : '<option value="">All Products</option>';
        pvProdSel.value = stockProdSel ? stockProdSel.value : '';
    }

    function applyPreviewStockFilterToMain(changedLevel) {
        if (stockCatSel) stockCatSel.value = pvCatSel?.value || '';
        if (changedLevel === 'cat') {
            if (stockSubSel) stockSubSel.value = '';
            if (stockSubSubSel) stockSubSubSel.value = '';
            if (stockProdSel) stockProdSel.value = '';
        } else {
            if (stockSubSel) stockSubSel.value = pvSubSel?.value || '';
            if (changedLevel === 'sub') {
                if (stockSubSubSel) stockSubSubSel.value = '';
                if (stockProdSel) stockProdSel.value = '';
            } else {
                if (stockSubSubSel) stockSubSubSel.value = pvSubSubSel?.value || '';
                if (changedLevel === 'subsub') {
                    if (stockProdSel) stockProdSel.value = '';
                } else if (stockProdSel) {
                    stockProdSel.value = pvProdSel?.value || '';
                }
            }
        }
        renderStockFilterDropdowns(changedLevel !== 'cat');
        syncPreviewStockFiltersFromMain();
        refreshCounts();
        loadPreviewData();
    }

    pvCatSel?.addEventListener('change', () => applyPreviewStockFilterToMain('cat'));
    pvSubSel?.addEventListener('change', () => applyPreviewStockFilterToMain('sub'));
    pvSubSubSel?.addEventListener('change', () => applyPreviewStockFilterToMain('subsub'));
    pvProdSel?.addEventListener('change', () => applyPreviewStockFilterToMain('prod'));
    document.getElementById('btnPvResetStockFilters')?.addEventListener('click', () => {
        if (pvCatSel) pvCatSel.value = '';
        applyPreviewStockFilterToMain('cat');
    });

    renderStockFilterDropdowns(false);
        refreshCounts();
    });
    stockSubSel?.addEventListener('change', () => {
        if (stockSubSubSel) stockSubSubSel.value = '';
        if (stockProdSel) stockProdSel.value = '';
        renderStockFilterDropdowns(true);
        refreshCounts();
    });
    stockSubSubSel?.addEventListener('change', () => {
        if (stockProdSel) stockProdSel.value = '';
        renderStockFilterDropdowns(true);
        refreshCounts();
    });
    stockProdSel?.addEventListener('change', refreshCounts);
    document.getElementById('toggleIncludeUnsoldStock')?.addEventListener('change', refreshCounts);

    document.getElementById('btnResetStockFilters')?.addEventListener('click', () => {
        if (stockCatSel) stockCatSel.value = '';
        if (stockSubSel) stockSubSel.value = '';
        if (stockSubSubSel) stockSubSubSel.value = '';
        if (stockProdSel) stockProdSel.value = '';
        const pvCatSel = document.getElementById('pvStockCategory');
    const pvSubSel = document.getElementById('pvStockSubcategory');
    const pvSubSubSel = document.getElementById('pvStockSubSubcategory');
    const pvProdSel = document.getElementById('pvStockProduct');

    function syncPreviewStockFiltersFromMain() {
        if (!pvCatSel) return;
        pvCatSel.innerHTML = stockCatSel ? stockCatSel.innerHTML : '<option value="">All Categories</option>';
        pvCatSel.value = stockCatSel ? stockCatSel.value : '';
        pvSubSel.innerHTML = stockSubSel ? stockSubSel.innerHTML : '<option value="">All Sub Categories</option>';
        pvSubSel.value = stockSubSel ? stockSubSel.value : '';
        pvSubSubSel.innerHTML = stockSubSubSel ? stockSubSubSel.innerHTML : '<option value="">All Sub-Sub Categories</option>';
        pvSubSubSel.value = stockSubSubSel ? stockSubSubSel.value : '';
        pvProdSel.innerHTML = stockProdSel ? stockProdSel.innerHTML : '<option value="">All Products</option>';
        pvProdSel.value = stockProdSel ? stockProdSel.value : '';
    }

    function applyPreviewStockFilterToMain(changedLevel) {
        if (stockCatSel) stockCatSel.value = pvCatSel?.value || '';
        if (changedLevel === 'cat') {
            if (stockSubSel) stockSubSel.value = '';
            if (stockSubSubSel) stockSubSubSel.value = '';
            if (stockProdSel) stockProdSel.value = '';
        } else {
            if (stockSubSel) stockSubSel.value = pvSubSel?.value || '';
            if (changedLevel === 'sub') {
                if (stockSubSubSel) stockSubSubSel.value = '';
                if (stockProdSel) stockProdSel.value = '';
            } else {
                if (stockSubSubSel) stockSubSubSel.value = pvSubSubSel?.value || '';
                if (changedLevel === 'subsub') {
                    if (stockProdSel) stockProdSel.value = '';
                } else if (stockProdSel) {
                    stockProdSel.value = pvProdSel?.value || '';
                }
            }
        }
        renderStockFilterDropdowns(changedLevel !== 'cat');
        syncPreviewStockFiltersFromMain();
        refreshCounts();
        loadPreviewData();
    }

    pvCatSel?.addEventListener('change', () => applyPreviewStockFilterToMain('cat'));
    pvSubSel?.addEventListener('change', () => applyPreviewStockFilterToMain('sub'));
    pvSubSubSel?.addEventListener('change', () => applyPreviewStockFilterToMain('subsub'));
    pvProdSel?.addEventListener('change', () => applyPreviewStockFilterToMain('prod'));
    document.getElementById('btnPvResetStockFilters')?.addEventListener('click', () => {
        if (pvCatSel) pvCatSel.value = '';
        applyPreviewStockFilterToMain('cat');
    });

    renderStockFilterDropdowns(false);
        refreshCounts();
    });

    document.querySelectorAll('.ec-mod-cb').forEach(cb => {
        cb.addEventListener('change', syncStockFilterPanel);
    });
    ['btnSelectConcernModules', 'btnSelectAllModules', 'btnClearModules'].forEach(id => {
        document.getElementById(id)?.addEventListener('click', () => setTimeout(syncStockFilterPanel, 0));
    });

    document.querySelectorAll('.ec-filter-trigger').forEach(el => {
        el.addEventListener('change', refreshCounts);
    });

    const pvCatSel = document.getElementById('pvStockCategory');
    const pvSubSel = document.getElementById('pvStockSubcategory');
    const pvSubSubSel = document.getElementById('pvStockSubSubcategory');
    const pvProdSel = document.getElementById('pvStockProduct');

    function syncPreviewStockFiltersFromMain() {
        if (!pvCatSel) return;
        pvCatSel.innerHTML = stockCatSel ? stockCatSel.innerHTML : '<option value="">All Categories</option>';
        pvCatSel.value = stockCatSel ? stockCatSel.value : '';
        pvSubSel.innerHTML = stockSubSel ? stockSubSel.innerHTML : '<option value="">All Sub Categories</option>';
        pvSubSel.value = stockSubSel ? stockSubSel.value : '';
        pvSubSubSel.innerHTML = stockSubSubSel ? stockSubSubSel.innerHTML : '<option value="">All Sub-Sub Categories</option>';
        pvSubSubSel.value = stockSubSubSel ? stockSubSubSel.value : '';
        pvProdSel.innerHTML = stockProdSel ? stockProdSel.innerHTML : '<option value="">All Products</option>';
        pvProdSel.value = stockProdSel ? stockProdSel.value : '';
    }

    function applyPreviewStockFilterToMain(changedLevel) {
        if (stockCatSel) stockCatSel.value = pvCatSel?.value || '';
        if (changedLevel === 'cat') {
            if (stockSubSel) stockSubSel.value = '';
            if (stockSubSubSel) stockSubSubSel.value = '';
            if (stockProdSel) stockProdSel.value = '';
        } else {
            if (stockSubSel) stockSubSel.value = pvSubSel?.value || '';
            if (changedLevel === 'sub') {
                if (stockSubSubSel) stockSubSubSel.value = '';
                if (stockProdSel) stockProdSel.value = '';
            } else {
                if (stockSubSubSel) stockSubSubSel.value = pvSubSubSel?.value || '';
                if (changedLevel === 'subsub') {
                    if (stockProdSel) stockProdSel.value = '';
                } else if (stockProdSel) {
                    stockProdSel.value = pvProdSel?.value || '';
                }
            }
        }
        renderStockFilterDropdowns(changedLevel !== 'cat');
        syncPreviewStockFiltersFromMain();
        refreshCounts();
        loadPreviewData();
    }

    pvCatSel?.addEventListener('change', () => applyPreviewStockFilterToMain('cat'));
    pvSubSel?.addEventListener('change', () => applyPreviewStockFilterToMain('sub'));
    pvSubSubSel?.addEventListener('change', () => applyPreviewStockFilterToMain('subsub'));
    pvProdSel?.addEventListener('change', () => applyPreviewStockFilterToMain('prod'));
    document.getElementById('btnPvResetStockFilters')?.addEventListener('click', () => {
        if (pvCatSel) pvCatSel.value = '';
        applyPreviewStockFilterToMain('cat');
    });

    renderStockFilterDropdowns(false);
    syncStockFilterPanel();
    syncConcernDropdownLabel();
    syncModuleUI();
});
</script>
