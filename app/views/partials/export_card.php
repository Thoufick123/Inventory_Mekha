<?php
/**
 * Reusable Enterprise Export Toolbar Card Component
 * Strictly conforms to Invento ERP Standard Export Flow (Excel, PDF, CSV & 1-Click Fast Export)
 * 
 * Expected variables in calling scope:
 * @var string $exportTitle     Card heading (e.g. "Export Stocks Inventory")
 * @var string $exportSubtitle  Card subtext description
 * @var string $exportUrl       Backend endpoint URL (e.g. \App\Core\Controller::url('/m/stocks/export'))
 * @var string|null $prefix     Unique ID prefix for form fields (default: 'exp_' . substr(md5($exportUrl), 0, 6))
 * @var string|null $defaultPeriod Default period (default: 'all')
 */

$prefix = $prefix ?? ('exp_' . substr(md5($exportUrl ?? 'def'), 0, 8));
$defaultPeriod = $defaultPeriod ?? 'all';

// Determine the target module for export authorization
$targetExportModule = $currentModule ?? null;
if (!$targetExportModule && !empty($exportUrl)) {
    if (preg_match('#/(?:m/|production/|warehouse/)?([a-z0-9_-]+)/export#i', $exportUrl, $matches)) {
        $targetExportModule = str_replace('-', '_', strtolower($matches[1]));
        if ($targetExportModule === 'stock_ledger') $targetExportModule = 'stocks';
        if ($targetExportModule === 'cash') $targetExportModule = 'cash_flow';
        if ($targetExportModule === 'cutting') $targetExportModule = 'cutting_wastage';
        if ($targetExportModule === 'stitching') $targetExportModule = 'stitching_wastage';
        if ($targetExportModule === 'qc') $targetExportModule = 'qc_stocks';
        if ($targetExportModule === 'returns') $targetExportModule = 'return_exchange';
        if ($targetExportModule === 'stock_requests') $targetExportModule = 'request';
        if ($targetExportModule === 'export_roles') $targetExportModule = 'staff';
    }
}

// Restrict Export toolbar: View-only users cannot export data. Super admins and users with add/edit can export.
if (!\App\Core\Auth::isSuperAdmin()) {
    $requiredExportAction = $targetExportModule === 'stocks' ? 'view' : 'export';
    $canExport = $targetExportModule ? \App\Core\Auth::can($targetExportModule, $requiredExportAction) : false;
    if (!$canExport) {
        return; // Suppress export card entirely for unauthorized users
    }
}
$inlineExportControls = !empty($inlineExportControls);
$renderInTopNav = true;
?>

<div id="<?= $prefix ?>_portal_source" class="d-none">
    <!-- Period Select & Export Action Buttons -->
    <div class="d-flex flex-wrap align-items-center gap-2">
        <!-- Period Selector -->
        <div class="d-flex align-items-center gap-1">
            <label class="small text-muted mb-0 fw-semibold d-none d-lg-inline" style="font-size: 0.76rem;">Period:</label>
            <select id="<?= $prefix ?>_period" class="form-select form-select-sm" style="width: 145px; height: 32px; padding-top: 0.2rem; padding-bottom: 0.2rem; line-height: 1.3; border-radius: 8px; font-size: 0.8rem;" onchange="toggleExportCardDates('<?= $prefix ?>')">
                <option value="all" <?= ($defaultPeriod === 'all') ? 'selected' : '' ?>>All Time</option>
                <option value="single_day" <?= ($defaultPeriod === 'single_day') ? 'selected' : '' ?>>Single Day</option>
                <option value="this_month" <?= ($defaultPeriod === 'this_month') ? 'selected' : '' ?>>This Month</option>
                <option value="last_month" <?= ($defaultPeriod === 'last_month') ? 'selected' : '' ?>>Last Month</option>
                <option value="3_months" <?= ($defaultPeriod === '3_months') ? 'selected' : '' ?>>Particular 3 Months</option>
                <option value="6_months" <?= ($defaultPeriod === '6_months') ? 'selected' : '' ?>>Six Months</option>
                <option value="custom" <?= ($defaultPeriod === 'custom') ? 'selected' : '' ?>>Custom Date Range</option>
            </select>
        </div>

        <!-- Single Date Picker (Shown for single_day) -->
        <div id="<?= $prefix ?>_single_date_box" class="d-none align-items-center gap-1">
            <input type="date" id="<?= $prefix ?>_single_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" style="width: 125px; height: 32px; padding-top: 0.2rem; padding-bottom: 0.2rem; line-height: 1.3; border-radius: 8px; font-size: 0.78rem;">
        </div>

        <!-- Custom Range Pickers (Shown for custom) -->
        <div id="<?= $prefix ?>_custom_date_box" class="d-none align-items-center gap-1">
            <input type="date" id="<?= $prefix ?>_from_date" class="form-control form-control-sm" value="<?= date('Y-m-01') ?>" style="width: 120px; height: 32px; padding-top: 0.2rem; padding-bottom: 0.2rem; line-height: 1.3; border-radius: 8px; font-size: 0.78rem;">
            <span class="text-muted small">to</span>
            <input type="date" id="<?= $prefix ?>_to_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" style="width: 120px; height: 32px; padding-top: 0.2rem; padding-bottom: 0.2rem; line-height: 1.3; border-radius: 8px; font-size: 0.78rem;">
        </div>

        <!-- Export Dropdown Button -->
        <div class="dropdown">
            <button type="button" class="btn btn-primary btn-sm px-2.5 fw-bold d-flex align-items-center gap-1 shadow-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" style="border-radius: 8px; height: 32px; border: none; font-size: 0.8rem;">
                <i class="bi bi-download"></i> Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm py-1" style="border-radius: 10px; border: 1px solid #e2e8f0; font-size: 0.88rem; min-width: 170px;">
                <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2 fw-semibold text-success" href="javascript:void(0)" onclick="triggerCardExport('<?= $prefix ?>', 'excel', '<?= $exportUrl ?>')">
                        <i class="bi bi-file-earmark-excel fs-6"></i> Export Excel
                    </a>
                </li>
                <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2 fw-semibold text-danger" href="javascript:void(0)" onclick="triggerCardExport('<?= $prefix ?>', 'pdf', '<?= $exportUrl ?>')">
                        <i class="bi bi-file-earmark-pdf fs-6"></i> Export PDF
                    </a>
                </li>
                <li>
                    <a class="dropdown-item py-2 d-flex align-items-center gap-2 fw-semibold text-secondary" href="javascript:void(0)" onclick="triggerCardExport('<?= $prefix ?>', 'csv', '<?= $exportUrl ?>')">
                        <i class="bi bi-file-earmark-arrow-down fs-6"></i> CSV
                    </a>
                </li>
            </ul>
        </div>
    </div>
</div>
<script>
(function() {
    const src = document.getElementById('<?= $prefix ?>_portal_source');
    const host = document.getElementById('topNavExportHost');
    if (src && host) {
        host.innerHTML = '';
        while (src.firstChild) {
            host.appendChild(src.firstChild);
        }
        host.classList.remove('d-none');
        host.classList.add('d-flex');
        src.remove();
    }
})();
</script>

<script>
if (typeof window.collectExportPageFilters === 'undefined') {
    window.collectExportPageFilters = function(endpoint) {
        const urlObj = new URL(endpoint, window.location.origin);
        const reserved = new Set(['format', 'period', 'single_date', 'from_date', 'to_date', 'return_url', 'columns', 'columns[]']);

        // 1. Preserve current page URL query parameters (e.g. ?search=...&status=...&tab=...)
        const pageParams = new URLSearchParams(window.location.search);
        pageParams.forEach(function(val, key) {
            if (!reserved.has(key) && val !== '' && !urlObj.searchParams.has(key)) {
                urlObj.searchParams.set(key, val);
            }
        });

        // 2. Collect active filter form controls on the current page (outside modals & topNavExportHost)
        const host = document.getElementById('topNavExportHost');
        const filterNames = new Set([
            'search', 'q', 'status', 'type', 'concern', 'category', 'category_id',
            'subcategory', 'subcategory_id', 'sub_subcategory', 'attribute', 'stock_status',
            'supplier_id', 'customer_id', 'location', 'batch_id', 'program_id',
            'concern_id', 'payment_status', 'payment_mode', 'payment', 'gst', 'inward_status',
            'channel', 'tab', 'from', 'to', 'date_from', 'date_to',
            'card_period', 'card_from', 'card_to', 'stream', 'direction',
            'unit_id', 'warehouse_id', 'shift_id'
        ]);
        const controls = document.querySelectorAll('main input, main select, .content-wrapper input, .content-wrapper select');
        controls.forEach(function(el) {
            if (!el || el.disabled) return;
            if (host && host.contains(el)) return;
            if (el.closest('.modal')) return;
            if (el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return;
            if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;

            const name = (el.name || '').trim();
            const val = (el.value || '').trim();
            const parentForm = el.closest('form');
            const isGetForm = parentForm && (parentForm.getAttribute('method') || 'GET').toUpperCase() === 'GET';
            if (name && (isGetForm || filterNames.has(name))) {
                if (val !== '') {
                    urlObj.searchParams.set(name, val);
                } else {
                    urlObj.searchParams.delete(name);
                }
            } else if (!name && val !== '' && !urlObj.searchParams.has('search')) {
                const idLower = (el.id || '').toLowerCase();
                if (el.type === 'search' || idLower.indexOf('search') !== -1) {
                    urlObj.searchParams.set('search', val);
                }
            }
        });

        // Remove empty concern_id=0 so Super Admin ALL CONCERNS or session concern works cleanly
        if (urlObj.searchParams.get('concern_id') === '0' || urlObj.searchParams.get('concern_id') === '') {
            urlObj.searchParams.delete('concern_id');
        }

        return urlObj;
    };
}

if (typeof window.triggerCardExport === 'undefined') {
    window.openExportPreview = function(format, downloadUrl) {
        let modalEl = document.getElementById('globalExportPreviewModal');
        if (!modalEl) {
            const wrapper = document.createElement('div');
            wrapper.innerHTML = `
                <div class="modal fade" id="globalExportPreviewModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
                            <div class="modal-header border-bottom px-4 py-3 bg-light">
                                <div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span id="exportPreviewFormatBadge" class="badge bg-success text-uppercase">PREVIEW</span>
                                        <h5 class="modal-title fw-bold mb-0 text-dark" id="exportPreviewTitle">Export Preview</h5>
                                    </div>
                                    <div class="small text-muted mt-1" id="exportPreviewMeta">Loading preview...</div>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-3" id="exportPreviewBody" style="max-height: 68vh; overflow: auto;">
                                <div class="text-center py-5 text-muted">
                                    <div class="spinner-border text-primary mb-2" role="status"></div>
                                    <div>Preparing export preview...</div>
                                </div>
                            </div>
                            <div class="modal-footer border-top px-4 py-2 bg-light d-flex justify-content-between align-items-center">
                                <span class="small text-muted" id="exportPreviewCount"></span>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Close</button>
                                    <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="exportPreviewDownloadBtn" disabled>
                                        <i class="bi bi-download me-1"></i> Download
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(wrapper.firstElementChild);
            modalEl = document.getElementById('globalExportPreviewModal');
        }

        const badgeEl = document.getElementById('exportPreviewFormatBadge');
        const titleEl = document.getElementById('exportPreviewTitle');
        const metaEl = document.getElementById('exportPreviewMeta');
        const bodyEl = document.getElementById('exportPreviewBody');
        const countEl = document.getElementById('exportPreviewCount');
        const dlBtn = document.getElementById('exportPreviewDownloadBtn');

        const fmtUpper = (format || 'excel').toUpperCase();
        badgeEl.textContent = fmtUpper + ' PREVIEW';
        badgeEl.className = 'badge text-uppercase ' + (format === 'pdf' ? 'bg-danger' : (format === 'csv' ? 'bg-secondary' : 'bg-success'));
        titleEl.textContent = 'Export Preview';
        metaEl.textContent = 'Loading data...';
        countEl.textContent = '';
        dlBtn.disabled = true;
        dlBtn.className = 'btn btn-sm px-3 fw-semibold ' + (format === 'pdf' ? 'btn-danger' : (format === 'csv' ? 'btn-secondary' : 'btn-primary'));
        dlBtn.innerHTML = '<i class="bi bi-download me-1"></i> Download ' + fmtUpper;
        bodyEl.innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border text-primary mb-2" role="status"></div><div>Preparing ' + fmtUpper + ' preview...</div></div>';

        const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
        modalInstance.show();

        const previewUrlObj = new URL(downloadUrl, window.location.origin);
        previewUrlObj.searchParams.set('preview', '1');

        const escHtml = function(val) {
            return String(val ?? '').replace(/[&<>"']/g, function(ch) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
            });
        };

        fetch(previewUrlObj.toString(), { credentials: 'same-origin' })
            .then(function(res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function(data) {
                if (!data || !data.success) throw new Error((data && data.message) || 'Could not generate preview.');
                titleEl.textContent = data.title || 'Export Preview';
                const metaParts = [];
                if (data.metadata && typeof data.metadata === 'object') {
                    Object.keys(data.metadata).forEach(function(k) {
                        metaParts.push('<span class="me-3"><strong>' + escHtml(k) + ':</strong> ' + escHtml(data.metadata[k]) + '</span>');
                    });
                }
                metaEl.innerHTML = metaParts.length ? metaParts.join('') : 'Ready to download';
                const rows = Array.isArray(data.rows) ? data.rows : [];
                const headers = Array.isArray(data.headers) ? data.headers : [];
                const totals = Array.isArray(data.totals) ? data.totals : [];
                const selectedColumnIndexes = new Set(headers.map(function(_, index) { return index; }));

                const headerStyle = format === 'pdf'
                    ? 'background:#1e293b;color:#fff;'
                    : (format === 'excel'
                        ? 'background:' + (getComputedStyle(document.documentElement).getPropertyValue('--primary').trim() || '#2563eb') + ';color:#fff;'
                        : 'background:#f1f5f9;color:#0f172a;');
                const tableClass = format === 'csv'
                    ? 'table table-sm table-bordered font-monospace small mb-0'
                    : 'table table-sm table-bordered table-striped small mb-0';

                const catIdx = headers.findIndex(h => /^category$/i.test(String(h).trim()));
                const subIdx = headers.findIndex(h => /^sub\s*category$/i.test(String(h).trim()));
                const prodIdx = headers.findIndex(h => /^variant\s*name$/i.test(String(h).trim()));
                const hasStockFilters = (catIdx !== -1 && prodIdx !== -1);
                let filterCat = '';
                let filterSub = '';
                let filterProd = '';

                const renderSelectedPreview = function() {
                    const filteredRows = hasStockFilters ? rows.filter(function(row) {
                        if (filterCat && String(row[catIdx] ?? '') !== filterCat) return false;
                        if (filterSub && subIdx !== -1 && String(row[subIdx] ?? '') !== filterSub) return false;
                        if (filterProd && String(row[prodIdx] ?? '') !== filterProd) return false;
                        return true;
                    }) : rows;

                    const selectedIndexes = Array.from(selectedColumnIndexes).sort(function(a, b) { return a - b; });
                    countEl.textContent = filteredRows.length + ' record(s) matched - ' + selectedIndexes.length + ' of ' + headers.length + ' columns selected';

                    let html = '';
                    if (hasStockFilters) {
                        const cats = Array.from(new Set(rows.map(r => String(r[catIdx] ?? '').trim()).filter(Boolean))).sort();
                        const subs = subIdx !== -1 ? Array.from(new Set(rows.filter(r => !filterCat || String(r[catIdx] ?? '') === filterCat).map(r => String(r[subIdx] ?? '').trim()).filter(Boolean))).sort() : [];
                        const prods = Array.from(new Set(rows.filter(r => (!filterCat || String(r[catIdx] ?? '') === filterCat) && (!filterSub || subIdx === -1 || String(r[subIdx] ?? '') === filterSub)).map(r => String(r[prodIdx] ?? '').trim()).filter(Boolean))).sort();

                        html += '<div class="border rounded-3 p-3 mb-3 bg-light">';
                        html += '<div class="d-flex justify-content-between align-items-center mb-2">';
                        html += '<span class="fw-semibold small text-primary text-uppercase"><i class="bi bi-funnel me-1"></i>Filter Stocks</span>';
                        html += '<button type="button" class="btn btn-link btn-sm p-0 text-muted text-decoration-none" id="exportCardResetFilters">Reset Filters</button></div>';
                        html += '<div class="row g-2">';
                        html += '<div class="col-md-4"><select class="form-select form-select-sm" id="exportCardFilterCat"><option value="">All Categories</option>' + cats.map(c => '<option value="' + escHtml(c) + '"' + (c === filterCat ? ' selected' : '') + '>' + escHtml(c) + '</option>').join('') + '</select></div>';
                        if (subIdx !== -1) {
                            html += '<div class="col-md-4"><select class="form-select form-select-sm" id="exportCardFilterSub"><option value="">All Sub Categories</option>' + subs.map(s => '<option value="' + escHtml(s) + '"' + (s === filterSub ? ' selected' : '') + '>' + escHtml(s) + '</option>').join('') + '</select></div>';
                        }
                        html += '<div class="col-md-4"><select class="form-select form-select-sm" id="exportCardFilterProd"><option value="">All Products</option>' + prods.map(p => '<option value="' + escHtml(p) + '"' + (p === filterProd ? ' selected' : '') + '>' + escHtml(p) + '</option>').join('') + '</select></div>';
                        html += '</div></div>';
                    }

                    html += '<div class="border rounded-3 p-3 mb-3"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">';
                    html += '<span class="fw-semibold small text-dark">Choose export columns</span>';
                    html += '<div class="d-flex gap-2"><button type="button" class="btn btn-link btn-sm p-0" id="exportSelectAllColumns">Select all</button>';
                    html += '<button type="button" class="btn btn-link btn-sm p-0 text-secondary" id="exportClearAllColumns">Clear all</button></div></div>';
                    html += '<div class="d-flex flex-wrap gap-2">';
                    headers.forEach(function(header, index) {
                        const checked = selectedColumnIndexes.has(index) ? ' checked' : '';
                        html += '<label class="form-check form-check-inline border rounded-2 px-2 py-1 mb-0">';
                        html += '<input class="form-check-input me-1" type="checkbox" data-export-column-index="' + index + '"' + checked + '>';
                        html += '<span class="form-check-label small">' + escHtml(header) + '</span></label>';
                    });
                    html += '</div></div>';
                    if (selectedIndexes.length === 0) {
                        html += '<div class="alert alert-info mb-0">Select at least one column to preview and download this export.</div>';
                    } else {
                        html += '<div class="table-responsive"><table class="' + tableClass + '"><thead><tr>';
                        selectedIndexes.forEach(function(index) {
                            html += '<th style="' + headerStyle + 'white-space:nowrap;">' + escHtml(headers[index]) + '</th>';
                        });
                        html += '</tr></thead><tbody>';
                        if (filteredRows.length === 0) {
                            html += '<tr><td colspan="' + Math.max(1, selectedIndexes.length) + '" class="text-center text-muted py-4">No records found for the selected concern/filters.</td></tr>';
                        } else {
                            filteredRows.forEach(function(row) {
                                html += '<tr>';
                                selectedIndexes.forEach(function(index) {
                                    html += '<td>' + escHtml(row[index] ?? '') + '</td>';
                                });
                                html += '</tr>';
                            });
                        }
                        html += '</tbody>';
                        if (totals.length > 0) {
                            html += '<tfoot><tr class="table-secondary fw-bold">';
                            selectedIndexes.forEach(function(index) {
                                html += '<td>' + escHtml(totals[index] ?? '') + '</td>';
                            });
                            html += '</tr></tfoot>';
                        }
                        html += '</table></div>';
                    }
                    bodyEl.innerHTML = html;
                    dlBtn.disabled = selectedIndexes.length === 0;

                    bodyEl.querySelectorAll('[data-export-column-index]').forEach(function(checkbox) {
                        checkbox.addEventListener('change', function() {
                            const index = Number(this.getAttribute('data-export-column-index'));
                            if (this.checked) {
                                selectedColumnIndexes.add(index);
                            } else {
                                selectedColumnIndexes.delete(index);
                            }
                            renderSelectedPreview();
                        });
                    });
                    const selectAllButton = document.getElementById('exportSelectAllColumns');
                    if (selectAllButton) {
                        selectAllButton.addEventListener('click', function() {
                            headers.forEach(function(_, index) { selectedColumnIndexes.add(index); });
                            renderSelectedPreview();
                        });
                    }
                    const clearAllButton = document.getElementById('exportClearAllColumns');
                    if (clearAllButton) {
                        clearAllButton.addEventListener('click', function() {
                            selectedColumnIndexes.clear();
                            renderSelectedPreview();
                        });
                    }
                    if (hasStockFilters) {
                        const catEl = document.getElementById('exportCardFilterCat');
                        const subEl = document.getElementById('exportCardFilterSub');
                        const prodEl = document.getElementById('exportCardFilterProd');
                        const resetEl = document.getElementById('exportCardResetFilters');
                        if (catEl) catEl.addEventListener('change', function() { filterCat = this.value; filterSub = ''; filterProd = ''; renderSelectedPreview(); });
                        if (subEl) subEl.addEventListener('change', function() { filterSub = this.value; filterProd = ''; renderSelectedPreview(); });
                        if (prodEl) prodEl.addEventListener('change', function() { filterProd = this.value; renderSelectedPreview(); });
                        if (resetEl) resetEl.addEventListener('click', function() { filterCat = ''; filterSub = ''; filterProd = ''; renderSelectedPreview(); });
                    }
                };
                renderSelectedPreview();

                dlBtn.onclick = function() {
                    const selectedIndexes = Array.from(selectedColumnIndexes).sort(function(a, b) { return a - b; });
                    if (selectedIndexes.length === 0) return;
                    const selectedUrl = new URL(downloadUrl, window.location.origin);
                    selectedUrl.searchParams.delete('columns');
                    selectedUrl.searchParams.delete('columns[]');
                    selectedIndexes.forEach(function(index) {
                        selectedUrl.searchParams.append('columns[]', String(index));
                    });
                    if (hasStockFilters) {
                        if (filterCat) selectedUrl.searchParams.set('filter_category', filterCat);
                        if (filterSub) selectedUrl.searchParams.set('filter_subcategory', filterSub);
                        if (filterProd) selectedUrl.searchParams.set('filter_product', filterProd);
                    }
                    modalInstance.hide();
                    if (format === 'pdf') {
                        window.open(selectedUrl.toString(), '_blank');
                    } else {
                        window.location.href = selectedUrl.toString();
                    }
                };
            })
            .catch(function(err) {
                metaEl.textContent = 'Preview unavailable';
                bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Failed to load export preview: ' + escHtml(err.message) + '</div>';
            });
    };

    window.askExportScopeAndPreview = function(format, filteredUrl, allUrl) {
        let scopeModalEl = document.getElementById('globalExportScopeModal');
        if (!scopeModalEl) {
            const wrapper = document.createElement('div');
            wrapper.innerHTML = `
                <div class="modal fade" id="globalExportScopeModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
                        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
                            <div class="modal-header border-bottom px-4 py-3 bg-light">
                                <h6 class="modal-title fw-bold mb-0 text-dark">
                                    <i class="bi bi-funnel text-primary me-1"></i> Export Data Scope
                                </h6>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-4">
                                <p class="small text-muted mb-3">Choose whether to export records matching your <strong>current filters</strong> or <strong>all records</strong>:</p>
                                <div class="d-grid gap-2">
                                    <button type="button" id="btnExportScopeFiltered" class="btn btn-outline-primary text-start p-3 rounded-3 d-flex align-items-center justify-content-between">
                                        <div>
                                            <div class="fw-bold"><i class="bi bi-funnel-fill me-1"></i> Current Filter</div>
                                            <div class="small text-muted">Export only the currently filtered &amp; period records</div>
                                        </div>
                                        <i class="bi bi-chevron-right"></i>
                                    </button>
                                    <button type="button" id="btnExportScopeAll" class="btn btn-outline-success text-start p-3 rounded-3 d-flex align-items-center justify-content-between">
                                        <div>
                                            <div class="fw-bold"><i class="bi bi-database-fill me-1"></i> All Records</div>
                                            <div class="small text-muted">Export all data without active page or date filters</div>
                                        </div>
                                        <i class="bi bi-chevron-right"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(wrapper.firstElementChild);
            scopeModalEl = document.getElementById('globalExportScopeModal');
        }

        const filteredBtn = document.getElementById('btnExportScopeFiltered');
        const allBtn = document.getElementById('btnExportScopeAll');
        const modalInstance = bootstrap.Modal.getOrCreateInstance(scopeModalEl);

        filteredBtn.onclick = function() {
            modalInstance.hide();
            window.openExportPreview(format, filteredUrl);
        };
        allBtn.onclick = function() {
            modalInstance.hide();
            window.openExportPreview(format, allUrl);
        };

        modalInstance.show();
    };

    window.triggerCardExport = function(prefix, format, endpoint) {
        const periodElem = document.getElementById(prefix + '_period');
        const period = periodElem ? periodElem.value : 'all';
        const singleDateElem = document.getElementById(prefix + '_single_date');
        const singleDate = singleDateElem ? singleDateElem.value : '';
        const fromDateElem = document.getElementById(prefix + '_from_date');
        const fromDate = fromDateElem ? fromDateElem.value : '';
        const toDateElem = document.getElementById(prefix + '_to_date');
        const toDate = toDateElem ? toDateElem.value : '';

        const filteredObj = window.collectExportPageFilters(endpoint);
        const pageFrom = filteredObj.searchParams.get('from') || filteredObj.searchParams.get('date_from') || filteredObj.searchParams.get('card_from') || '';
        const pageTo = filteredObj.searchParams.get('to') || filteredObj.searchParams.get('date_to') || filteredObj.searchParams.get('card_to') || '';
        if (period === 'all' && (pageFrom !== '' || pageTo !== '')) {
            filteredObj.searchParams.set('period', 'custom');
            filteredObj.searchParams.set('from_date', pageFrom);
            filteredObj.searchParams.set('to_date', pageTo);
        } else {
            filteredObj.searchParams.set('period', period);
            filteredObj.searchParams.set('single_date', singleDate);
            filteredObj.searchParams.set('from_date', fromDate);
            filteredObj.searchParams.set('to_date', toDate);
        }
        filteredObj.searchParams.set('format', format);
        filteredObj.searchParams.set('return_url', window.location.href);

        const allObj = new URL(endpoint, window.location.origin);
        allObj.searchParams.set('format', format);
        allObj.searchParams.set('period', 'all');
        allObj.searchParams.set('return_url', window.location.href);

        window.askExportScopeAndPreview(format, filteredObj.toString(), allObj.toString());
    };

    window.quickCardExport = function(prefix, format, period, endpoint) {
        const today = new Date().toISOString().split('T')[0];
        const filteredObj = window.collectExportPageFilters(endpoint);
        filteredObj.searchParams.set('format', format);
        filteredObj.searchParams.set('period', period);
        filteredObj.searchParams.set('single_date', today);
        filteredObj.searchParams.set('return_url', window.location.href);

        const allObj = new URL(endpoint, window.location.origin);
        allObj.searchParams.set('format', format);
        allObj.searchParams.set('period', 'all');
        allObj.searchParams.set('return_url', window.location.href);

        window.askExportScopeAndPreview(format, filteredObj.toString(), allObj.toString());
    };

    window.toggleExportCardDates = function(prefix) {
        const sel = document.getElementById(prefix + '_period');
        if (!sel) return;
        const v = sel.value;
        const singleBox = document.getElementById(prefix + '_single_date_box');
        const customBox = document.getElementById(prefix + '_custom_date_box');

        if (singleBox) {
            if (v === 'single_day') {
                singleBox.classList.remove('d-none');
                singleBox.classList.add('d-flex');
            } else {
                singleBox.classList.remove('d-flex');
                singleBox.classList.add('d-none');
            }
        }

        if (customBox) {
            if (v === 'custom') {
                customBox.classList.remove('d-none');
                customBox.classList.add('d-flex');
            } else {
                customBox.classList.remove('d-flex');
                customBox.classList.add('d-none');
            }
        }
    };
}

// Automatically initialize date boxes for this prefix on render
(function() {
    toggleExportCardDates('<?= $prefix ?>');
})();
</script>
