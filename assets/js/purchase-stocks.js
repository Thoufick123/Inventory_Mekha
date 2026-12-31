function showRollQr(button) {
    const qrContainer = document.getElementById('rollQrCode');
    const modalElement = document.getElementById('rollQrModal');
    if (!qrContainer || !modalElement || !button) return;
    if (typeof QRCode === 'undefined') {
        alert('QR display is unavailable. Refresh the page and try again.');
        return;
    }

    const payload = button.dataset.qr || '';
    document.getElementById('rollQrConcern').textContent = button.dataset.labelConcern || 'GRM Inventory';
    const titleEl = document.getElementById('rollQrTitle');
    const labelTitle = (button.dataset.labelTitle || '').trim();
    if (titleEl) {
        titleEl.textContent = labelTitle;
        titleEl.style.display = labelTitle ? 'block' : 'none';
    }
    document.getElementById('rollQrBrand').textContent = button.dataset.labelBrand || button.dataset.labelConcern || 'GRM';
    const color = (button.dataset.labelColor || '').trim().toUpperCase();
    const design = (button.dataset.labelDesign || '').trim().toUpperCase();
    const attributes = [color, design && design !== 'STANDARD' ? design : '', button.dataset.labelMonthYear || '']
        .filter(Boolean)
        .join(' ');
    const attributesEl = document.getElementById('rollQrAttributes');
    attributesEl.textContent = attributes;
    attributesEl.style.display = attributes ? 'block' : 'none';
    const mrpEl = document.getElementById('rollQrMrp');
    mrpEl.textContent = '';
    mrpEl.style.visibility = 'hidden';
    const rawPrice = parseFloat(String(button.dataset.labelPrice || '0').replace(/,/g, '')) || 0;
    const formattedPrice = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(rawPrice);
    document.getElementById('rollQrPrice').textContent = `MRP: ₹${formattedPrice}`;
    document.getElementById('rollQrCodeText').textContent = button.dataset.labelCode || payload;
    qrContainer.replaceChildren();
    new QRCode(qrContainer, {
        text: payload,
        width: 56,
        height: 56,
        colorDark: '#000000',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
    bootstrap.Modal.getOrCreateInstance(modalElement).show();
}

function editConsolidatedRoll(button) {
    const modalElement = document.getElementById('editConsolidatedRollModal');
    const billSelect = document.getElementById('edit_roll_invoice_line');
    const billContext = document.getElementById('edit_roll_bill_context');
    if (!modalElement || !billSelect || !billContext || !button) return;

    document.getElementById('edit_roll_concern_id').value = button.dataset.concernId || '';
    document.getElementById('edit_roll_item_id').value = '';
    billSelect.innerHTML = '<option value="">Loading matching purchase bills...</option>';
    billContext.textContent = '';

    const params = new URLSearchParams({
        concern_id: button.dataset.concernId || '',
        color: button.dataset.sourceColor || '',
        design: button.dataset.sourceDesign || '',
        purchase_date: button.dataset.sourcePurchaseDate || '',
        spec_qty: button.dataset.sourceSpecQty || '',
        spec_weight: button.dataset.sourceSpecWeight || ''
    });
    const candidatesUrl = (window.PURCHASE_STOCKS_CONFIG ? window.PURCHASE_STOCKS_CONFIG.candidatesUrl : '/m/purchase_stocks/roll_edit_candidates');

    fetch(candidatesUrl + '?' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (!data || !data.success) {
            billSelect.innerHTML = '<option value="">No matching purchase bills</option>';
            billContext.textContent = (data && data.message) || 'Failed to load purchase bill lines.';
            bootstrap.Modal.getOrCreateInstance(modalElement).show();
            return;
        }

        const batches = Array.isArray(data.batches) ? data.batches : [];
        window.purchaseStockRollEditBatches = new Map();
        billSelect.innerHTML = '<option value="">Select a purchase bill line</option>';
        batches.forEach(batch => {
            const itemId = String(batch.id || '');
            if (!itemId) return;
            window.purchaseStockRollEditBatches.set(itemId, batch);
            const option = document.createElement('option');
            option.value = itemId;
            option.textContent = [
                batch.bill_no || `Bill #${batch.purchase_bill_id || '-'}`,
                batch.supplier_invoice_no ? `Invoice ${batch.supplier_invoice_no}` : '',
                batch.supplier_name || 'Direct Entry',
                batch.item_code || `Line #${itemId}`
            ].filter(Boolean).join(' — ');
            billSelect.appendChild(option);
        });
        billSelect.onchange = function () {
            const batch = window.purchaseStockRollEditBatches.get(this.value);
            if (!batch) return;
            document.getElementById('edit_roll_item_id').value = batch.id || '';
            document.getElementById('edit_roll_item_code').value = batch.item_code || '';
            document.getElementById('edit_roll_specification').value = batch.specification || '';
            document.getElementById('edit_roll_item_name').value = batch.item_name || '';
            document.getElementById('edit_roll_design').value = batch.pattern || '';
            document.getElementById('edit_roll_color').value = batch.color || '';
            const hsnInput = document.getElementById('edit_roll_hsn');
            const hsnCode = batch.edit_hsn_code || batch.hsn_code || button.dataset.hsn || '';
            const gstRate = batch.edit_gst_rate ?? batch.gst_rate ?? '';
            hsnInput.value = hsnCode;
            hsnInput.dataset.hsnSelectedCode = hsnCode.trim().toUpperCase();
            hsnInput.dataset.hsnGstRate = gstRate === '' ? '' : String(gstRate);
            const fmtExact = (v, dec = 2) => {
                const n = parseFloat(v);
                if (!Number.isFinite(n)) return '0';
                const factor = Math.pow(10, dec);
                return String(Math.round(n * factor) / factor);
            };
            document.getElementById('edit_roll_gst_rate').value = gstRate === '' ? '' : fmtExact(gstRate, 2);
            document.getElementById('edit_roll_qty').value = fmtExact(batch.qty || 0, 2);
            document.getElementById('edit_roll_unit').value = batch.unit || 'Rolls';
            document.getElementById('edit_roll_weight').value = fmtExact(batch.net_weight || batch.gross_weight || 0, 2);
            document.getElementById('edit_roll_rate').value = fmtExact(batch.unit_price || 0, 3);
            document.getElementById('edit_roll_total').value = fmtExact(batch.total_price || 0, 2);
            document.getElementById('edit_roll_mrp').value = fmtExact(batch.mrp || 0, 2);
            document.getElementById('edit_roll_reason').value = '';
            billContext.textContent = `Bill ${batch.bill_no || '-'} · Supplier invoice ${batch.supplier_invoice_no || '-'} · ${batch.supplier_name || 'Direct Entry'} · ${batch.bill_date || ''}`;
        };
        if (batches.length === 0) {
            billSelect.innerHTML = '<option value="">No matching purchase bills</option>';
            billContext.textContent = 'No inwarded invoice lines match this fabric stock specification.';
        }

        bindRollAutoCalc();
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    })
    .catch(() => {
        billSelect.innerHTML = '<option value="">Unable to load purchase bills</option>';
        billContext.textContent = 'Network error while loading purchase bill lines.';
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    });

}

let rollCalcBound = false;
function bindRollAutoCalc() {
    if (rollCalcBound) return;
    rollCalcBound = true;

    const qtyInput = document.getElementById('edit_roll_qty');
    const rateInput = document.getElementById('edit_roll_rate');
    const totalInput = document.getElementById('edit_roll_total');

    if (!qtyInput || !rateInput || !totalInput) return;

    function recalcTotalFromRate() {
        const qty = parseFloat(qtyInput.value) || 0;
        const rate = parseFloat(rateInput.value) || 0;
        totalInput.value = String(Math.round(qty * rate * 100) / 100);
    }

    function recalcRateFromTotal() {
        const qty = parseFloat(qtyInput.value) || 0;
        const total = parseFloat(totalInput.value) || 0;
        if (qty > 0) {
            rateInput.value = String(Math.round((total / qty) * 1000) / 1000);
        }
    }

    qtyInput.addEventListener('input', recalcTotalFromRate);
    rateInput.addEventListener('input', recalcTotalFromRate);
    totalInput.addEventListener('input', recalcRateFromTotal);
}

function editPurchaseStockItem(button) {
    const modalElement = document.getElementById('editPurchaseStockItemModal');
    if (!modalElement || !button) return;

    const type = button.dataset.stockType || '';
    document.getElementById('edit_stock_concern_id').value = button.dataset.concernId || '';
    document.getElementById('edit_stock_item_id').value = button.dataset.itemId || '';
    document.getElementById('edit_stock_section_type').value = type;
    document.getElementById('edit_stock_item_name').value = button.dataset.itemName || '';
    document.getElementById('edit_stock_item_code').value = button.dataset.itemCode || '';
    document.getElementById('edit_stock_specification').value = button.dataset.specification || '';
    document.getElementById('edit_stock_color').value = button.dataset.color || '';
    document.getElementById('edit_stock_unit').value = button.dataset.unit || 'Pieces';
    document.getElementById('edit_stock_qty').value = button.dataset.qty || '0';
    document.getElementById('edit_stock_unit_price').value = button.dataset.unitPrice || '0';
    document.getElementById('edit_stock_mrp').value = button.dataset.mrp || '0';
    document.getElementById('edit_stock_total_value').value = button.dataset.totalValue || '0';
    document.getElementById('edit_stock_reason').value = '';
    document.getElementById('edit_stock_mrp_group').classList.toggle('d-none', type !== 'finished_goods');
    document.getElementById('editPurchaseStockItemModalLabel').textContent =
        type === 'finished_goods' ? 'Edit Finished Goods Stock' : 'Edit Garment Supply / Trim';

    bindItemAutoCalc();

    bootstrap.Modal.getOrCreateInstance(modalElement).show();
}

let itemCalcBound = false;
function bindItemAutoCalc() {
    if (itemCalcBound) return;
    itemCalcBound = true;

    const qtyInput = document.getElementById('edit_stock_qty');
    const priceInput = document.getElementById('edit_stock_unit_price');
    const totalInput = document.getElementById('edit_stock_total_value');

    if (!qtyInput || !priceInput || !totalInput) return;

    function recalcTotalFromPrice() {
        const qty = parseFloat(qtyInput.value) || 0;
        const price = parseFloat(priceInput.value) || 0;
        totalInput.value = (qty * price).toFixed(2);
    }

    function recalcPriceFromTotal() {
        const qty = parseFloat(qtyInput.value) || 0;
        const total = parseFloat(totalInput.value) || 0;
        if (qty > 0) {
            priceInput.value = (total / qty).toFixed(2);
        }
    }

    qtyInput.addEventListener('input', recalcTotalFromPrice);
    priceInput.addEventListener('input', recalcTotalFromPrice);
    totalInput.addEventListener('input', recalcPriceFromTotal);
}

function switchRollView(mode) {
    const consView = document.getElementById('viewRollConsolidated');
    const detView = document.getElementById('viewRollDetailed');
    const btnCons = document.getElementById('btnRollConsolidated');
    const btnDet = document.getElementById('btnRollDetailed');

    if (!consView || !detView) return;

    if (mode === 'detailed') {
        consView.style.display = 'none';
        detView.style.display = 'block';
        if (btnCons) {
            btnCons.className = 'btn btn-outline-secondary bg-white fw-semibold';
        }
        if (btnDet) {
            btnDet.className = 'btn btn-primary fw-semibold';
        }
    } else {
        consView.style.display = 'block';
        detView.style.display = 'none';
        if (btnCons) {
            btnCons.className = 'btn btn-primary fw-semibold';
        }
        if (btnDet) {
            btnDet.className = 'btn btn-outline-secondary bg-white fw-semibold';
        }
    }
}

function viewPurchaseStock(button) {
    const modalEl = document.getElementById('viewPurchaseStockModal');
    const bodyEl = document.getElementById('viewPurchaseStockBody');
    if (!modalEl || !bodyEl || !button) return;

    const sectionType = button.dataset.sectionType || 'rolls';
    const concernId = button.dataset.concernId || '';
    const params = new URLSearchParams({ section_type: sectionType, concern_id: concernId });
    if (sectionType === 'rolls') {
        params.set('color', button.dataset.color || '');
        params.set('design', button.dataset.design || '');
        params.set('purchase_date', button.dataset.purchaseDate || '');
    } else {
        params.set('item_id', button.dataset.itemId || '');
    }

    bodyEl.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading stock details...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    fetch((window.PURCHASE_STOCKS_CONFIG ? window.PURCHASE_STOCKS_CONFIG.viewUrl : '/m/purchase_stocks/view') + '?' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(data => {
        if (!data || !data.success) {
            bodyEl.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtmlHtml((data && data.message) || 'Failed to load stock details.')}</div>`;
            return;
        }
        const item = data.item || {};
        const formatInr = val => '₹' + (parseFloat(val || 0) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const detailCard = (colClass, label, valueHtml, highlight = false) => `
            <div class="${colClass}">
                <div class="purchase-stock-detail-card${highlight ? ' is-highlight' : ''}">
                    <div class="purchase-stock-detail-label">${label}</div>
                    <div>${valueHtml}</div>
                </div>
            </div>
        `;
        const formatEditDiff = (entry) => {
            const before = entry && typeof entry.before_data === 'object' && entry.before_data ? entry.before_data : {};
            const after = entry && typeof entry.after_data === 'object' && entry.after_data ? entry.after_data : {};
            const fieldLabels = {
                item_name: 'Name',
                pattern: 'Design',
                color: 'Color',
                hsn_code: 'HSN',
                gst_rate: 'GST %',
                qty: 'Qty',
                unit: 'Unit',
                net_weight: 'Weight',
                unit_price: 'Rate',
                total_price: 'Total',
                total_value: 'Total',
                mrp: 'MRP',
            };
            const numericKeys = new Set(['gst_rate', 'qty', 'net_weight', 'unit_price', 'total_price', 'total_value', 'mrp']);
            const fmtVal = (k, v) => {
                if (v === null || v === undefined || v === '') return '-';
                if (numericKeys.has(k) && !Number.isNaN(parseFloat(v))) {
                    const n = Math.round(parseFloat(v) * 1000) / 1000;
                    return ['unit_price', 'total_price', 'total_value', 'mrp'].includes(k) ? ('₹' + n.toLocaleString('en-IN')) : String(n);
                }
                return String(v);
            };
            const keys = Array.from(new Set([...Object.keys(before), ...Object.keys(after)]));
            const diffs = [];
            keys.forEach((k) => {
                if (!fieldLabels[k]) return;
                const bVal = fmtVal(k, before[k]);
                const aVal = fmtVal(k, after[k]);
                if (bVal !== aVal) {
                    diffs.push(`<span class="badge bg-light text-dark border fw-normal me-1 mb-1" style="font-size:0.70rem;">${fieldLabels[k]}: <span class="text-danger">${escapeHtmlHtml(bVal)}</span> &rarr; <span class="text-success fw-semibold">${escapeHtmlHtml(aVal)}</span></span>`);
                }
            });
            return diffs.length ? `<div class="mt-1 d-flex flex-wrap">${diffs.join('')}</div>` : '';
        };
        const renderEditHistory = (entries, fallbackReason = '') => {
            const history = Array.isArray(entries) ? entries : [];
            if (!history.length) {
                return fallbackReason
                    ? `<span class="text-dark">${escapeHtmlHtml(fallbackReason)}</span>`
                    : '<span class="text-muted">-</span>';
            }
            return history.map(entry => `
                <div class="mb-2 pb-1 border-bottom border-light-subtle">
                    <span class="text-dark fw-semibold">${escapeHtmlHtml(entry.reason || '-')}</span>
                    ${formatEditDiff(entry)}
                    <div class="text-muted mt-1" style="font-size:0.72rem;">${escapeHtmlHtml(entry.created_at || '')} · ${escapeHtmlHtml(entry.user_name || 'System')}</div>
                </div>
            `).join('');
        };

        const formatCleanNum = (v) => {
            const n = parseFloat(v || 0);
            if (!Number.isFinite(n)) return '0';
            return String(Math.round(n * 100) / 100);
        };

        if (data.section_type === 'rolls') {
            const batches = Array.isArray(data.batches) ? data.batches : [];
            let batchRows = batches.length ? batches.map(b => `
                <tr>
                    <td class="font-monospace small">${escapeHtmlHtml(b.supplier_invoice_no || '-')}</td>
                    <td class="small">${escapeHtmlHtml(b.supplier_name || 'Direct Entry')}${b.bill_date ? `<div class="text-muted" style="font-size:0.72rem;">${escapeHtmlHtml(b.bill_date)}</div>` : ''}</td>
                    <td class="small text-end">${formatCleanNum(b.original_qty ?? b.qty)} ${escapeHtmlHtml((b.original_unit ?? b.unit) || 'Rolls')}</td>
                    <td class="small text-end">${formatCleanNum(b.original_net_weight ?? b.net_weight)} kg</td>
                    <td class="small text-end fw-semibold">${formatInr(b.original_unit_price ?? b.unit_price ?? 0)}</td>
                </tr>
            `).join('') : '<tr><td colspan="5" class="text-center text-muted small py-3">No individual batch records found.</td></tr>';

            bodyEl.innerHTML = `
                <div class="row g-3 mb-4">
                    ${detailCard('col-md-3', 'Item Name', `<span class="fw-bold text-dark fs-6">${escapeHtmlHtml(item.last_item_name || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'Design / Pattern', `<span class="fw-bold text-dark fs-6">${escapeHtmlHtml(item.design_name || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'Color / Shade', `<span class="fw-bold text-uppercase text-dark fs-6">${escapeHtmlHtml(item.color || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'HSN Code', `<span class="fw-bold font-monospace text-dark fs-6">${escapeHtmlHtml(item.hsn_code || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'Purchase Date', `<span class="fw-bold text-dark fs-6">${escapeHtmlHtml(item.purchase_date || 'No date')}</span>`, true)}
                    ${detailCard('col-md-3', 'Accumulated Stock', `<span class="fw-bold text-primary fs-6">${formatCleanNum(item.qty)} ${escapeHtmlHtml(item.unit || 'Rolls')}</span>`)}
                    ${detailCard('col-md-3', 'Total Fabric Weight', `<span class="fw-bold text-dark fs-6">${formatCleanNum(item.net_weight)} kg</span>`)}
                    ${detailCard('col-md-3', 'Unit Rate', `<span class="fw-bold text-dark fs-6">${formatInr(item.last_unit_price || 0)}</span>`)}
                    ${detailCard('col-md-3', 'Total Valuation', `<span class="fw-bold text-success fs-6">${formatInr(item.total_value || 0)}</span>`)}
                    ${detailCard('col-12', 'Edit History', renderEditHistory(item.edit_history, item.edit_reason))}
                </div>
                <div class="border rounded-3 overflow-hidden">
                    <div class="bg-light px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold small text-uppercase text-secondary" style="letter-spacing: 0.04em;">
                            <i class="bi bi-clock-history me-1 text-primary"></i> Inward Batch History
                        </span>
                        <span class="badge bg-white text-dark border">${batches.length} ${batches.length === 1 ? 'Batch' : 'Batches'}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 align-middle purchase-stock-history-table">
                            <thead class="table-light small text-uppercase text-muted" style="font-size: 0.72rem;">
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Supplier</th>
                                    <th class="text-end">Qty</th>
                                    <th class="text-end">Weight</th>
                                    <th class="text-end">Rate</th>
                                </tr>
                            </thead>
                            <tbody>${batchRows}</tbody>
                        </table>
                    </div>
                </div>
            `;
        } else {
            const batches = Array.isArray(data.batches) && data.batches.length ? data.batches : [item];
            const batchRows = batches.map(b => `
                <tr>
                    <td class="font-monospace small">${escapeHtmlHtml(b.supplier_invoice_no || b.bill_no || '-')}</td>
                    <td class="small">${escapeHtmlHtml(b.supplier_name || 'Direct Entry')}${b.bill_date ? `<div class="text-muted" style="font-size:0.72rem;">${escapeHtmlHtml(b.bill_date)}</div>` : ''}</td>
                    <td class="small text-end">${formatCleanNum(b.original_qty ?? b.qty)} ${escapeHtmlHtml((b.original_unit ?? b.unit) || 'Pieces')}</td>
                    <td class="small text-end fw-semibold">${formatInr(b.original_unit_price ?? b.unit_price ?? 0)}</td>
                </tr>
            `).join('');

            bodyEl.innerHTML = `
                <div class="row g-3 mb-4">
                    ${detailCard('col-md-6', 'Item Name', `<span class="fw-bold text-dark">${escapeHtmlHtml(item.item_name || '-')}</span>`, true)}
                    ${detailCard('col-md-6', 'Item Code / SKU', `<span class="fw-bold font-monospace text-dark">${escapeHtmlHtml(item.item_code || '-')}</span>`, true)}
                    ${detailCard('col-md-4', 'Color / Spec', `<span class="fw-semibold text-dark">${escapeHtmlHtml((item.color || '-') + ' / ' + (item.specification || '-'))}</span>`)}
                    ${detailCard('col-md-4', 'Quantity', `<span class="fw-bold text-primary">${formatCleanNum(item.qty)} ${escapeHtmlHtml(item.unit || 'Pieces')}</span>`)}
                    ${detailCard('col-md-4', 'Unit Price / MRP', `<span class="fw-bold text-dark">${formatInr(item.unit_price || 0)} / ${formatInr(item.mrp || 0)}</span>`)}
                    ${detailCard('col-md-4', 'Total Value', `<span class="fw-bold text-success">${formatInr(item.total_price || 0)}</span>`)}
                    ${detailCard('col-md-4', 'Invoice #', `<span class="fw-semibold font-monospace text-primary">${escapeHtmlHtml(item.supplier_invoice_no || '-')}</span>`)}
                    ${detailCard('col-md-4', 'Supplier', `<span class="fw-semibold text-dark">${escapeHtmlHtml(item.supplier_name || 'Direct Entry')}</span>`)}
                    ${detailCard('col-12', 'Edit History', renderEditHistory(item.edit_history, item.edit_reason))}
                </div>
                <div class="border rounded-3 overflow-hidden">
                    <div class="bg-light px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold small text-uppercase text-secondary" style="letter-spacing: 0.04em;">
                            <i class="bi bi-clock-history me-1 text-primary"></i> Inward Batch History
                        </span>
                        <span class="badge bg-white text-dark border">${batches.length} ${batches.length === 1 ? 'Batch' : 'Batches'}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 align-middle purchase-stock-history-table">
                            <thead class="table-light small text-uppercase text-muted" style="font-size: 0.72rem;">
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Supplier</th>
                                    <th class="text-end">Qty</th>
                                    <th class="text-end">Rate</th>
                                </tr>
                            </thead>
                            <tbody>${batchRows}</tbody>
                        </table>
                    </div>
                </div>
            `;
        }
    })
    .catch(() => {
        bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Network error while loading stock details.</div>';
    });
}

function escapeHtmlHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
}

function openCreatePurchaseStockModal(defaultTab) {
    const modalEl = document.getElementById('createPurchaseStockModal');
    const formEl = modalEl ? modalEl.querySelector('form') : null;
    const secSel = document.getElementById('create_stock_section_type');
    if (!modalEl || !secSel) return;
    if (formEl) formEl.reset();
    if (defaultTab && ['rolls', 'garment_other', 'finished_goods'].includes(defaultTab)) {
        secSel.value = defaultTab;
    }
    toggleCreateStockFields();
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function toggleCreateStockFields() {
    const sec = document.getElementById('create_stock_section_type')?.value || 'rolls';
    const rollFields = document.querySelectorAll('.create-roll-only');
    const mrpField = document.querySelectorAll('.create-fg-only');
    rollFields.forEach(el => el.classList.toggle('d-none', sec !== 'rolls'));
    mrpField.forEach(el => el.classList.toggle('d-none', sec !== 'finished_goods'));
}

const purchaseStockHsnList = (window.PURCHASE_STOCKS_CONFIG ? window.PURCHASE_STOCKS_CONFIG.hsnList : []);

function renderCreateStockHsnMenu(query = '') {
    const menu = document.getElementById('createStockHsnMenu');
    const hsnInput = document.getElementById('create_stock_hsn');
    const gstInput = document.getElementById('create_stock_gst');
    if (!menu || !hsnInput) return;

    const q = (query || '').trim().toLowerCase();
    const matches = (Array.isArray(purchaseStockHsnList) ? purchaseStockHsnList : []).filter(item => {
        if (!q) return true;
        const hay = [item.hsn_code, item.description, item.category, item.rate_note].join(' ').toLowerCase();
        return hay.includes(q);
    }).slice(0, 40);

    if (!matches.length) {
        menu.innerHTML = '<div class="px-3 py-2 small text-muted">No matching HSN codes</div>';
        menu.classList.add('show');
        return;
    }

    menu.innerHTML = matches.map(item => {
        const code = escapeHtmlHtml(item.hsn_code || '');
        const desc = escapeHtmlHtml(item.description || '');
        const note = escapeHtmlHtml(item.rate_note || '');
        const gst = item.gst_rate !== null && item.gst_rate !== '' ? parseFloat(item.gst_rate).toFixed(2) : '';
        return `
            <button type="button" class="dropdown-item py-2 px-3 border-bottom text-wrap create-stock-hsn-opt"
                    data-hsn="${code}" data-gst="${gst}" style="white-space: normal;">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <span class="fw-bold text-dark font-monospace">HSN ${code}</span>
                    ${gst !== '' ? `<span class="badge bg-success-subtle text-success border border-success-subtle">${gst}% GST</span>` : ''}
                </div>
                ${desc ? `<div class="small text-muted mt-0.5">${desc}</div>` : ''}
                ${note ? `<div class="small mt-0.5" style="color: #b45309;">${note}</div>` : ''}
            </button>
        `;
    }).join('');

    menu.querySelectorAll('.create-stock-hsn-opt').forEach(btn => {
        btn.addEventListener('mousedown', function (e) {
            e.preventDefault();
            hsnInput.value = this.dataset.hsn || '';
            if (gstInput) {
                gstInput.value = this.dataset.gst !== '' ? this.dataset.gst : '';
            }
            menu.classList.remove('show');
        });
    });

    menu.classList.add('show');
}

document.addEventListener('DOMContentLoaded', function () {
    const hsnInput = document.getElementById('create_stock_hsn');
    const menu = document.getElementById('createStockHsnMenu');
    const gstInput = document.getElementById('create_stock_gst');
    if (hsnInput && menu) {
        hsnInput.addEventListener('focus', () => renderCreateStockHsnMenu(hsnInput.value));
        hsnInput.addEventListener('input', () => {
            renderCreateStockHsnMenu(hsnInput.value);
            const exact = (Array.isArray(purchaseStockHsnList) ? purchaseStockHsnList : []).find(
                item => String(item.hsn_code || '').trim() === hsnInput.value.trim()
            );
            if (exact && gstInput && exact.gst_rate !== null && exact.gst_rate !== '') {
                gstInput.value = parseFloat(exact.gst_rate).toFixed(2);
            }
        });
        hsnInput.addEventListener('blur', () => {
            setTimeout(() => menu.classList.remove('show'), 150);
        });
    }
});

function recalcCreateStockTotal() {
    const qty = parseFloat(document.getElementById('create_stock_qty')?.value || 0) || 0;
    const price = parseFloat(document.getElementById('create_stock_price')?.value || 0) || 0;
    const totalEl = document.getElementById('create_stock_total');
    if (totalEl) totalEl.value = (qty || price) ? (qty * price).toFixed(2) : '';
}

function confirmDeletePurchaseStock(button) {
    const modalEl = document.getElementById('deletePurchaseStockModal');
    if (!modalEl || !button) return;
    document.getElementById('del_stock_section_type').value = button.dataset.sectionType || 'rolls';
    document.getElementById('del_stock_concern_id').value = button.dataset.concernId || '';
    document.getElementById('del_stock_item_id').value = button.dataset.itemId || '';
    document.getElementById('del_stock_source_color').value = button.dataset.sourceColor || '';
    document.getElementById('del_stock_source_design').value = button.dataset.sourceDesign || '';
    document.getElementById('del_stock_source_purchase_date').value = button.dataset.sourcePurchaseDate || '';
    document.getElementById('del_stock_source_spec_qty').value = button.dataset.sourceSpecQty || '';
    document.getElementById('del_stock_source_spec_weight').value = button.dataset.sourceSpecWeight || '';
    document.getElementById('del_stock_label').textContent = button.dataset.label || 'this stock item';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
