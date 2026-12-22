const stockSearchInput = document.getElementById('stockSearchInput');
const stockConcernFilter = document.getElementById('stockConcernFilter');
const stockConcernOptions = document.getElementById('stockConcernOptions');
const stockCategoryFilter = document.getElementById('stockCategoryFilter');
const stockCategoryOptions = document.getElementById('stockCategoryOptions');
const stockSubcategoryFilter = document.getElementById('stockSubcategoryFilter');
const stockSubcategoryOptions = document.getElementById('stockSubcategoryOptions');
const stockSubSubcategoryFilter = document.getElementById('stockSubSubcategoryFilter');
const stockSubSubcategoryOptions = document.getElementById('stockSubSubcategoryOptions');
const stockAttributeFilter = document.getElementById('stockAttributeFilter');
const stockAttributeOptions = document.getElementById('stockAttributeOptions');
const stockHsnFilter = document.getElementById('stockHsnFilter');
const stockHsnOptions = document.getElementById('stockHsnOptions');
const stockStatusFilter = document.getElementById('stockStatusFilter');
const stockStatusOptions = document.getElementById('stockStatusOptions');
const stockFilterReset = document.getElementById('stockFilterReset');
const stockLinesCountBadge = document.getElementById('stockLinesCountBadge');

function collectStockFilterOptions(valueKey, labelKey) {
    const options = new Map();
    document.querySelectorAll('tr[data-stock-source]').forEach(row => {
        const value = (row.dataset[valueKey] || '').trim();
        const label = (row.dataset[labelKey] || '').trim();
        if (value && label && !options.has(value)) options.set(value, label);
    });

    return [...options.entries()]
        .map(([value, label]) => ({value, label}))
        .sort((left, right) => left.label.localeCompare(right.label));
}

function collectStockAttributeOptions() {
    const options = new Map();
    document.querySelectorAll('tr[data-stock-source]').forEach(row => {
        (row.dataset.attributes || '').split('||').forEach(label => {
            const trimmedLabel = label.trim();
            const value = trimmedLabel.toLowerCase();
            if (value && !options.has(value)) options.set(value, trimmedLabel);
        });
    });

    return [...options.entries()]
        .map(([value, label]) => ({value, label}))
        .sort((left, right) => left.label.localeCompare(right.label));
}

function renderStockFilterOptions(list, options, query = '', matcher = null) {
    if (!list) return;
    const normalizedQuery = query.trim().toLowerCase();
    list.replaceChildren();
    options
        .filter(option => !normalizedQuery || (matcher
            ? matcher(option.label.toLowerCase(), normalizedQuery)
            : option.label.toLowerCase().includes(normalizedQuery)))
        .forEach(option => {
            const element = document.createElement('option');
            element.value = option.label;
            list.appendChild(element);
        });
}

const stockConcernOptionValues = collectStockFilterOptions('concern', 'concernLabel');
const stockCategoryOptionValues = collectStockFilterOptions('category', 'categoryLabel');
const stockSubcategoryOptionValues = collectStockFilterOptions('subcategory', 'subcategoryLabel');
const stockSubSubcategoryOptionValues = collectStockFilterOptions('subSubcategory', 'subSubcategoryLabel');
const stockAttributeOptionValues = collectStockAttributeOptions();
const stockHsnOptionValues = collectStockFilterOptions('hsn', 'hsnLabel');
const stockStatusOptionValues = [
    {value: 'in_stock', label: 'In Stock (> 0)'},
    {value: 'low_stock', label: 'Low Stock (concern threshold)'},
    {value: 'complementary', label: 'Complementary'},
];
renderStockFilterOptions(stockConcernOptions, stockConcernOptionValues);
renderStockFilterOptions(stockCategoryOptions, stockCategoryOptionValues);
renderStockFilterOptions(stockSubcategoryOptions, stockSubcategoryOptionValues);
renderStockFilterOptions(stockSubSubcategoryOptions, stockSubSubcategoryOptionValues);
renderStockFilterOptions(stockAttributeOptions, stockAttributeOptionValues);
renderStockFilterOptions(stockHsnOptions, stockHsnOptionValues);
renderStockFilterOptions(stockStatusOptions, stockStatusOptionValues);

function matchesStockAttributeOption(label, query) {
    const [key = '', ...valueParts] = label.split(':');
    const value = valueParts.join(':').trim();
    const separatorIndex = query.indexOf(':');
    if (separatorIndex >= 0) {
        const keyQuery = query.slice(0, separatorIndex).trim();
        const valueQuery = query.slice(separatorIndex + 1).trim();
        return key.trim().startsWith(keyQuery) && (!valueQuery || value.startsWith(valueQuery));
    }
    return key.trim().startsWith(query) || value.startsWith(query);
}

function matchesStockAttribute(rowAttributes, query) {
    if (!query) return true;
    const attributes = rowAttributes.split('||').map(attribute => attribute.trim().toLowerCase()).filter(Boolean);
    const selectedOption = stockAttributeOptionValues.find(option => option.value === query);
    if (selectedOption) {
        return attributes.includes(selectedOption.value);
    }

    const separatorIndex = query.indexOf(':');
    if (separatorIndex >= 0) {
        const keyQuery = query.slice(0, separatorIndex).trim();
        const valueQuery = query.slice(separatorIndex + 1).trim();
        return attributes.some(attribute => {
            const [key = '', ...valueParts] = attribute.split(':');
            const value = valueParts.join(':').trim();
            return key.trim().startsWith(keyQuery) && (!valueQuery || value === valueQuery || value.startsWith(valueQuery));
        });
    }

    // If an exact attribute value exists in the dataset (e.g. "s" for Size: s), match exact value so "s" doesn't also match "Standard"
    const hasExactValueInCatalog = stockAttributeOptionValues.some(option => {
        const [, ...valueParts] = (option.value || '').split(':');
        return valueParts.join(':').trim() === query;
    });

    return attributes.some(attribute => {
        const [, ...valueParts] = attribute.split(':');
        const value = valueParts.join(':').trim();
        return hasExactValueInCatalog ? value === query : value.startsWith(query);
    });
}

function matchesStockFilter(value, filter) {
    return !filter || value === filter || value.includes(filter);
}

function applyStockFilters() {
    const query = (stockSearchInput?.value || '').trim().toLowerCase();
    const concernVal = (stockConcernFilter?.value || '').trim().toLowerCase();
    const categoryVal = (stockCategoryFilter?.value || '').trim().toLowerCase();
    const subcategoryVal = (stockSubcategoryFilter?.value || '').trim().toLowerCase();
    const subSubcategoryVal = (stockSubSubcategoryFilter?.value || '').trim().toLowerCase();
    const attributeVal = (stockAttributeFilter?.value || '').trim().toLowerCase();
    const hsnVal = (stockHsnFilter?.value || '').trim().toLowerCase();
    const statusVal = (stockStatusFilter?.value || '').trim().toLowerCase();
    const hasFilter = Boolean(query || concernVal || categoryVal || subcategoryVal || subSubcategoryVal || attributeVal || hsnVal || statusVal);
    if (stockFilterReset) stockFilterReset.classList.toggle('d-none', !hasFilter);

    const rows = document.querySelectorAll('tr[data-stock-source]');
    let visibleCount = 0;

    rows.forEach(row => {
        const matchesSearch = !query || (row.dataset.search || '').includes(query);
        const matchesConcern = matchesStockFilter((row.dataset.concern || '').toLowerCase(), concernVal);
        const matchesCategory = matchesStockFilter((row.dataset.category || '').toLowerCase(), categoryVal);
        const matchesSubcategory = matchesStockFilter((row.dataset.subcategory || '').toLowerCase(), subcategoryVal);
        const matchesSubSubcategory = matchesStockFilter((row.dataset.subSubcategory || '').toLowerCase(), subSubcategoryVal);
        const matchesAttribute = matchesStockAttribute(row.dataset.attributes || '', attributeVal);
        const matchesHsn = matchesStockFilter((row.dataset.hsn || '').toLowerCase(), hsnVal);
        const rowQty = parseFloat(row.dataset.qty || '0') || 0;
        const rowLowStockThreshold = parseInt(row.dataset.lowStockThreshold || '5', 10);
        const isComp = row.dataset.complementary === '1';
        const matchesStatus = !statusVal
            || ('in stock (> 0)'.includes(statusVal) && rowQty > 0)
            || ('low stock (concern threshold)'.includes(statusVal) && rowQty <= rowLowStockThreshold)
            || ('complementary'.includes(statusVal) && isComp);

        const matchesFilters = matchesSearch && matchesConcern && matchesCategory && matchesSubcategory
            && matchesSubSubcategory && matchesAttribute && matchesHsn && matchesStatus;
        row.classList.toggle('d-none', !matchesFilters);
        if (matchesFilters) visibleCount++;
    });

    if (stockLinesCountBadge) {
        stockLinesCountBadge.textContent = `${visibleCount} Stock Lines`;
    }

    const emptyRow = document.getElementById('stock-source-empty-row');
    if (emptyRow) {
        emptyRow.classList.toggle('d-none', visibleCount > 0);
        emptyRow.querySelector('td').textContent = hasFilter
            ? 'No matching stock lines found.'
            : 'No stock is available.';
    }
}

if (stockSearchInput) stockSearchInput.addEventListener('input', applyStockFilters);
if (stockConcernFilter) stockConcernFilter.addEventListener('input', () => {
    renderStockFilterOptions(stockConcernOptions, stockConcernOptionValues, stockConcernFilter.value);
    applyStockFilters();
});
if (stockCategoryFilter) stockCategoryFilter.addEventListener('input', () => {
    renderStockFilterOptions(stockCategoryOptions, stockCategoryOptionValues, stockCategoryFilter.value);
    applyStockFilters();
});
if (stockSubcategoryFilter) stockSubcategoryFilter.addEventListener('input', () => {
    renderStockFilterOptions(stockSubcategoryOptions, stockSubcategoryOptionValues, stockSubcategoryFilter.value);
    applyStockFilters();
});
if (stockSubSubcategoryFilter) stockSubSubcategoryFilter.addEventListener('input', () => {
    renderStockFilterOptions(stockSubSubcategoryOptions, stockSubSubcategoryOptionValues, stockSubSubcategoryFilter.value);
    applyStockFilters();
});
if (stockAttributeFilter) stockAttributeFilter.addEventListener('input', () => {
    renderStockFilterOptions(stockAttributeOptions, stockAttributeOptionValues, stockAttributeFilter.value, matchesStockAttributeOption);
    applyStockFilters();
});
if (stockHsnFilter) stockHsnFilter.addEventListener('input', () => {
    renderStockFilterOptions(stockHsnOptions, stockHsnOptionValues, stockHsnFilter.value);
    applyStockFilters();
});
if (stockStatusFilter) stockStatusFilter.addEventListener('input', () => {
    renderStockFilterOptions(stockStatusOptions, stockStatusOptionValues, stockStatusFilter.value);
    applyStockFilters();
});
if (stockFilterReset) {
    stockFilterReset.addEventListener('click', () => {
        if (stockSearchInput) stockSearchInput.value = '';
        [stockConcernFilter, stockCategoryFilter, stockSubcategoryFilter, stockSubSubcategoryFilter, stockAttributeFilter, stockHsnFilter, stockStatusFilter]
            .filter(Boolean)
            .forEach(input => { input.value = ''; });
        renderStockFilterOptions(stockConcernOptions, stockConcernOptionValues);
        renderStockFilterOptions(stockCategoryOptions, stockCategoryOptionValues);
        renderStockFilterOptions(stockSubcategoryOptions, stockSubcategoryOptionValues);
        renderStockFilterOptions(stockSubSubcategoryOptions, stockSubSubcategoryOptionValues);
        renderStockFilterOptions(stockAttributeOptions, stockAttributeOptionValues, '', matchesStockAttributeOption);
        renderStockFilterOptions(stockHsnOptions, stockHsnOptionValues);
        renderStockFilterOptions(stockStatusOptions, stockStatusOptionValues);
        applyStockFilters();
    });
}
applyStockFilters();

function escapeStockHistory(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    }[char]));
}

function stockDetailsUrl(variantId, concernId, location) {
    return (window.STOCKS_CONFIG ? window.STOCKS_CONFIG.detailsUrl : '/m/stocks/details') + '?variant_id=' + encodeURIComponent(variantId || '')
        + '&concern_id=' + encodeURIComponent(concernId || '')
        + '&location=' + encodeURIComponent(location || '');
}

function renderStockSourceHistory(history, target) {
    if (!target) return;
    const purchaseInvoices = Array.isArray(history?.purchase_invoices) ? history.purchase_invoices : [];
    const inwardRecords = Array.isArray(history?.inward_records) ? history.inward_records : [];
    const productionRecords = Array.isArray(history?.production_records) ? history.production_records : [];
    const stockAdjustments = Array.isArray(history?.stock_adjustments) ? history.stock_adjustments : [];
    const formatInr = value => '₹' + (Number(value) || 0).toLocaleString('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    const sections = [];

    if (purchaseInvoices.length) {
        const rows = purchaseInvoices.map(invoice => `
            <tr>
                <td class="small">
                    <span class="fw-semibold font-monospace">${escapeStockHistory(invoice.supplier_invoice_no || 'No invoice number')}</span>
                    <div class="text-muted">${escapeStockHistory(invoice.bill_no || '-')}</div>
                </td>
                <td class="small">
                    ${escapeStockHistory(invoice.supplier_name || 'Direct Entry')}
                    <div class="text-muted">${escapeStockHistory(invoice.bill_date || '-')}</div>
                </td>
                <td class="small text-nowrap">
                    <div>Pur: ${escapeStockHistory(invoice.purchase_date || invoice.bill_date || '-')}</div>
                    <div class="text-muted">Exp: ${escapeStockHistory(invoice.expiry_date || '-')}</div>
                </td>
                <td class="small text-end">${Number(invoice.qty || 0).toLocaleString('en-IN')} ${escapeStockHistory(invoice.unit || 'pcs')}
                    ${Number(invoice.net_weight || 0) > 0 ? `<div class="text-muted">${Number(invoice.net_weight).toLocaleString('en-IN')} kg</div>` : ''}
                </td>
                <td class="small text-center">${escapeStockHistory(invoice.hsn_code || '-')}
                    <div class="text-muted">${invoice.gst_rate !== null && invoice.gst_rate !== '' ? escapeStockHistory(invoice.gst_rate) + '%' : '-'}</div>
                </td>
                <td class="small text-end">${formatInr(invoice.purchase_rate ?? invoice.unit_price)}</td>
                <td class="small text-end">${formatInr(invoice.selling_price)}
                    <div class="text-muted">MRP ${formatInr(invoice.mrp)}</div>
                </td>
                <td class="small text-muted">${escapeStockHistory(invoice.edit_reason || '-')}</td>
            </tr>
        `).join('');
        sections.push(`
            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong class="small text-uppercase text-secondary">Purchase Invoices</strong>
                    <span class="badge bg-light text-dark border">${purchaseInvoices.length}</span>
                </div>
                <div class="table-responsive border rounded">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Invoice / Bill</th><th>Supplier / Date</th><th>Pur / Exp Date</th><th class="text-end">Qty / Weight</th><th class="text-center">HSN / GST</th><th class="text-end">Purchase Rate</th><th class="text-end">Selling / MRP</th><th>Edit Reason</th></tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
        `);
    }

    if (inwardRecords.length) {
        const rows = inwardRecords.map(inward => `
            <tr>
                <td class="small">
                    <span class="fw-semibold font-monospace">${escapeStockHistory(inward.inward_no || '-')}</span>
                    ${inward.grn_number ? `<div class="text-muted">GRN: ${escapeStockHistory(inward.grn_number)}</div>` : ''}
                </td>
                <td class="small">
                    <span class="text-capitalize">${escapeStockHistory(inward.inward_type || 'purchase')}</span>
                    <div class="text-muted">${escapeStockHistory(inward.source_name || 'Direct')}</div>
                </td>
                <td class="small text-nowrap">${escapeStockHistory(inward.inward_date || '-')}</td>
                <td class="small">${escapeStockHistory(inward.location || 'Main Store')}</td>
                <td class="small text-end">
                    <div>${Number(inward.accepted_qty ?? inward.qty ?? 0).toLocaleString('en-IN')} pcs</div>
                    ${Number(inward.rejected_qty || 0) > 0 ? `<div class="text-danger">Rej: ${Number(inward.rejected_qty).toLocaleString('en-IN')}</div>` : ''}
                </td>
                <td class="small text-end">${formatInr(inward.unit_cost)}</td>
                <td class="small">${escapeStockHistory(inward.status || '-')}</td>
            </tr>
        `).join('');
        sections.push(`
            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong class="small text-uppercase text-secondary">Inward Details</strong>
                    <span class="badge bg-light text-dark border">${inwardRecords.length}</span>
                </div>
                <div class="table-responsive border rounded">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Inward / GRN</th><th>Type / Source</th><th>Inward Date</th><th>Location</th><th class="text-end">Accepted Qty</th><th class="text-end">Unit Cost</th><th>Status</th></tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
        `);
    }

    if (productionRecords.length) {
        const rows = productionRecords.map(record => `
            <tr>
                <td class="small fw-semibold">${escapeStockHistory(record.source_type || 'Production')}</td>
                <td class="small font-monospace">${escapeStockHistory(record.reference_no || '-')}
                    ${record.batch_no ? `<div class="text-muted">${escapeStockHistory(record.batch_no)}</div>` : ''}
                </td>
                <td class="small text-end">${Number(record.quantity || 0).toLocaleString('en-IN')} pcs</td>
                <td class="small">${escapeStockHistory(record.status || '-')}</td>
                <td class="small">${escapeStockHistory(record.created_at || '-')}</td>
                <td class="small text-muted">${escapeStockHistory(record.details || '-')}</td>
            </tr>
        `).join('');
        sections.push(`
            <div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong class="small text-uppercase text-secondary">Production Records</strong>
                    <span class="badge bg-light text-dark border">${productionRecords.length}</span>
                </div>
                <div class="table-responsive border rounded">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Stage</th><th>Reference / Batch</th><th class="text-end">Qty</th><th>Status</th><th>Date</th><th>Details</th></tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
        `);
    }

    if (stockAdjustments.length) {
        const rows = stockAdjustments.map(record => `
            <tr>
                <td class="small">${escapeStockHistory(record.ref_module || 'Stock Edit')}</td>
                <td class="small font-monospace">#${escapeStockHistory(record.ref_id || record.id || '-')}</td>
                <td class="small">${escapeStockHistory(record.created_at || '-')}</td>
                <td class="small">${escapeStockHistory(record.user_name || 'System')}</td>
                <td class="small text-muted">${escapeStockHistory(record.note || '-')}</td>
            </tr>
        `).join('');
        sections.push(`
            <div class="mt-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong class="small text-uppercase text-secondary">Stock Edit Reasons</strong>
                    <span class="badge bg-light text-dark border">${stockAdjustments.length}</span>
                </div>
                <div class="table-responsive border rounded">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Source</th><th>Reference</th><th>Date</th><th>Operator</th><th>Reason</th></tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
        `);
    }

    target.innerHTML = sections.length
        ? sections.join('')
        : '<div class="small text-muted">No linked purchase invoices, inward records, or production records were found for this stock variant.</div>';
}

// View Details Modal Handler
document.querySelectorAll('[data-stock-view]').forEach(button => {
    button.addEventListener('click', () => {
        const d = button.dataset;
        const variantId = d.variantId || '';
        const concernId = d.concernId || '';
        const location = d.location || '';
        const source = d.source || 'other';

        // Prepopulate basic info immediately from dataset
        document.getElementById('detailSkuBadge').textContent = d.productCode || '-';
        document.getElementById('detailVariantName').textContent = d.stockName || '-';
        document.getElementById('detailLocationText').textContent = location || '-';
        document.getElementById('detailConcernText').textContent = d.concernName || ('Concern #' + concernId);
        document.getElementById('detailSourceBadge').textContent = source === 'purchase' ? 'Purchase Product' : (source === 'own' ? 'Own Product' : 'Stock Line');
        document.getElementById('detailStockQty').textContent = (d.quantity || '0') + ' ' + (d.unit || 'pcs');
        document.getElementById('detailTotalStockQty').textContent = (d.quantity || '0') + ' ' + (d.unit || 'pcs');
        document.getElementById('detailCategory').textContent = d.category || '-';
        document.getElementById('detailSubcategory').textContent = d.subcategory || '-';
        if (document.getElementById('detailSubSubcategory')) document.getElementById('detailSubSubcategory').textContent = d.subSubcategory || '-';
        document.getElementById('detailSize').textContent = d.size || 'Free';
        document.getElementById('detailColor').textContent = d.color || '-';
        document.getElementById('detailHsn').textContent = d.hsn || '-';
        const detailGstRateEl = document.getElementById('detailGstRate');
        if (detailGstRateEl) {
            detailGstRateEl.textContent = d.gstRate !== '' && Number.isFinite(Number(d.gstRate)) ? (Number(d.gstRate) + '%') : '-';
        }
        const styleCodeEl = document.getElementById('detailSpecStyleCode');
        if (styleCodeEl) styleCodeEl.textContent = d.styleCode || '-';
        document.getElementById('detailWeight').textContent = d.weight || '-';
        const detailCostEl = document.getElementById('detailCostPrice');
        if (detailCostEl) detailCostEl.textContent = '₹' + (d.costPrice || '0.00');
        document.getElementById('detailSellingPrice').textContent = '₹' + (d.price || '0.00');
        document.getElementById('detailMrp').textContent = '₹' + (d.mrp || '0.00');

        // Render QR in modal immediately from dataset
        const initialQrCode = d.qrPayload || d.wholeCode || d.productCode || '';
        document.getElementById('detailQrTagCode').textContent = initialQrCode || '-';
        const qrSkuEl = document.getElementById('detailQrSkuCode');
        if (qrSkuEl) qrSkuEl.textContent = d.productCode || '-';

        const qrContainer = document.getElementById('detailProductQrBox');
        if (qrContainer) {
            qrContainer.innerHTML = '';
            if (typeof QRCode !== 'undefined' && initialQrCode) {
                new QRCode(qrContainer, {
                    text: initialQrCode,
                    width: 90,
                    height: 90,
                    colorDark: "#000000",
                    colorLight: "#ffffff",
                    correctLevel: QRCode.CorrectLevel.M
                });
            }
        }

        // Section Cards Display Toggle
        const detailHistory = document.getElementById('detailSourceHistory');
        if (detailHistory) detailHistory.innerHTML = '<div class="small text-muted">Loading source records...</div>';
        document.getElementById('stockDetailsModalLabel').textContent = 'Product & Stock Details';
        document.getElementById('detailModalSubtitle').textContent = 'Product specifications, linked invoices, and production history';

        // Fetch live details from AJAX endpoint
        const url = stockDetailsUrl(variantId, concernId, location);
        
        fetch(url)
            .then(res => res.json())
            .then(data => {
                if (!data || !data.success) {
                    if (detailHistory) {
                        detailHistory.textContent = data?.message || 'Unable to load invoice and production records.';
                        detailHistory.className = 'card-body p-3 small text-danger';
                    }
                    return;
                }
                renderStockSourceHistory(data.source_history, detailHistory);

                // Update variant details
                if (data.variant) {
                    const v = data.variant;
                    document.getElementById('detailSkuBadge').textContent = v.product_code || '-';
                    document.getElementById('detailVariantName').textContent = v.name || '-';
                    document.getElementById('detailCategory').textContent = v.category_name || '-';
                    document.getElementById('detailSubcategory').textContent = v.subcategory_name || '-';
                    if (document.getElementById('detailSubSubcategory')) document.getElementById('detailSubSubcategory').textContent = v.sub_subcategory_name || v.sub_sub_category_name || '-';
                    document.getElementById('detailSize').textContent = v.size || 'Free';
                    document.getElementById('detailColor').textContent = v.color || '-';
                    document.getElementById('detailHsn').textContent = v.hsn || '-';
                    if (detailGstRateEl && v.gst_rate !== null && v.gst_rate !== undefined && v.gst_rate !== '' && Number.isFinite(Number(v.gst_rate))) {
                        detailGstRateEl.textContent = Number(v.gst_rate) + '%';
                    }
                    if (document.getElementById('detailSpecStyleCode')) {
                        document.getElementById('detailSpecStyleCode').textContent = v.style_code || '-';
                    }
                    if (Number.isFinite(Number(v.weight)) && Number(v.weight) > 0) {
                        document.getElementById('detailWeight').textContent = v.weight + ' ' + (v.weight_unit || 'kg');
                    }
                    const detailCostEl = document.getElementById('detailCostPrice');
                    if (detailCostEl) detailCostEl.textContent = '₹' + Number(v.cost_price).toFixed(2);
                    document.getElementById('detailSellingPrice').textContent = '₹' + Number(v.price).toFixed(2);
                    document.getElementById('detailMrp').textContent = '₹' + Number(v.mrp).toFixed(2);
                    const detailMyEl = document.getElementById('detailCreationMonthYear');
                    if (detailMyEl) {
                        const m = Number(v.creation_month || 0);
                        const y = Number(v.creation_year || 0);
                        if (m >= 1 && m <= 12 && y > 0) {
                            const mNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
                            detailMyEl.textContent = mNames[m - 1] + ' ' + y;
                        } else {
                            detailMyEl.textContent = '-';
                        }
                    }
                    const detailPurEl = document.getElementById('detailPurchaseDate');
                    if (detailPurEl) detailPurEl.textContent = v.purchase_date || '-';
                    const detailExpEl = document.getElementById('detailExpiryDate');
                    if (detailExpEl) detailExpEl.textContent = v.expiry_date || '-';
                }

                // Update QR details from backend if available
                if (data.qr) {
                    const qrVal = data.qr.tag_code || data.qr.whole_code || data.qr.product_code || '';
                    document.getElementById('detailQrTagCode').textContent = qrVal || '-';
                    const qrSkuEl2 = document.getElementById('detailQrSkuCode');
                    if (qrSkuEl2) qrSkuEl2.textContent = data.qr.product_code || '-';
                    if (qrContainer && qrVal && qrVal !== initialQrCode) {
                        qrContainer.innerHTML = '';
                        if (typeof QRCode !== 'undefined') {
                            new QRCode(qrContainer, {
                                text: qrVal,
                                width: 90,
                                height: 90,
                                colorDark: "#000000",
                                colorLight: "#ffffff",
                                correctLevel: QRCode.CorrectLevel.M
                            });
                        }
                    }
                }

                if (data.stock) {
                    document.getElementById('detailStockQty').textContent = Number(data.stock.qty) + ' pcs';
                    const detailValuationEl = document.getElementById('detailValuation');
                    if (detailValuationEl) {
                        detailValuationEl.textContent = '₹' + Number(data.stock.net_value).toFixed(2);
                    }
                }
                if (data.total_stock_qty !== undefined) {
                    document.getElementById('detailTotalStockQty').textContent = Number(data.total_stock_qty) + ' pcs';
                }
            })
            .catch(err => {
                if (detailHistory) {
                    detailHistory.textContent = err?.message || 'Unable to load invoice and production records.';
                    detailHistory.className = 'card-body p-3 small text-danger';
                }
                console.error('Unable to load stock details:', err);
            });
    });
});

// Quick QR Preview Trigger & Population
function populateQuickQr(d) {
    if (!d) return;
    const payload = d.qrPayload || d.productCode || '';
    const sku = d.productCode || '-';
    const size = d.size || 'Free';
    const parsedPrice = parseFloat(String(d.price || '0').replace(/,/g, '')) || 0;
    const parsedMrp = parseFloat(String(d.mrp || '0').replace(/,/g, '')) || 0;
    const rawPrice = parsedPrice > 0 ? parsedPrice : parsedMrp;
    const rawMrp = parsedMrp > 0 ? parsedMrp : rawPrice;
    const formatPrice = value => new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(value);
    const concern = d.concernName || 'GRM Inventory';
    if (document.getElementById('quickQrConcern')) document.getElementById('quickQrConcern').textContent = concern;
    if (document.getElementById('quickQrBrand')) document.getElementById('quickQrBrand').textContent = d.brandName || concern.split(/\s+/)[0] || 'GRM';
    if (document.getElementById('quickQrProduct')) document.getElementById('quickQrProduct').textContent = d.variantName || d.productName || 'Product';
    if (document.getElementById('quickQrDetailItemName')) document.getElementById('quickQrDetailItemName').textContent = d.itemName || d.productName || d.variantName || '-';
    if (document.getElementById('quickQrDetailCategory')) document.getElementById('quickQrDetailCategory').textContent = d.categoryName || '-';
    if (document.getElementById('quickQrDetailSubcategory')) document.getElementById('quickQrDetailSubcategory').textContent = d.subcategoryName || '-';
    if (document.getElementById('quickQrDetailAttributes')) document.getElementById('quickQrDetailAttributes').textContent = d.attributes || `${size} / ${d.color || 'STANDARD'}`;
    const color = d.color || 'STANDARD';
    const purchaseCode = String(d.purchaseCode || '').trim().toUpperCase();
    if (document.getElementById('quickQrAttributes')) {
        const baseAttrs = `${size} / ${color}`.toUpperCase();
        document.getElementById('quickQrAttributes').textContent = purchaseCode ? `${baseAttrs} ${purchaseCode}` : baseAttrs;
    }
    const hasDiscount = rawMrp > rawPrice && rawMrp > 0;
    const mrpElement = document.getElementById('quickQrMrp');
    if (mrpElement) {
        mrpElement.textContent = hasDiscount ? `MRP: ₹${formatPrice(rawMrp)}` : '';
        mrpElement.style.visibility = hasDiscount ? 'visible' : 'hidden';
    }
    const priceElement = document.getElementById('quickQrPrice');
    if (priceElement) {
        priceElement.textContent = hasDiscount ? `₹${formatPrice(rawPrice)}` : `MRP: ₹${formatPrice(rawMrp)}`;
    }
    if (document.getElementById('quickQrPayload')) document.getElementById('quickQrPayload').textContent = payload || '-';
    const variantIdInput = document.getElementById('quickQrVariantId');
    const concernIdInput = document.getElementById('quickQrConcernId');
    if (variantIdInput) variantIdInput.value = d.variantId || '';
    if (concernIdInput) concernIdInput.value = d.concernId || '';
    const printCountInput = document.getElementById('quickQrPrintCount');
    if (printCountInput) printCountInput.value = '1';
    const printButton = document.querySelector('#quickStockQrPrintForm button[type="submit"]');
    if (printButton) printButton.disabled = !(parseInt(d.variantId, 10) > 0);

    const box = document.getElementById('quickQrBox');
    if (box) {
        box.innerHTML = '';
        if (typeof QRCode !== 'undefined' && payload) {
            new QRCode(box, {
                text: payload,
                width: 56,
                height: 56,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: (QRCode.CorrectLevel && QRCode.CorrectLevel.M) ? QRCode.CorrectLevel.M : 0
            });
        }
    }
}

const quickModalEl = document.getElementById('quickStockQrModal');
if (quickModalEl) {
    quickModalEl.addEventListener('show.bs.modal', (e) => {
        if (e.relatedTarget && e.relatedTarget.dataset) {
            populateQuickQr(e.relatedTarget.dataset);
        }
    });
}

document.querySelectorAll('.stock-qr-trigger').forEach(btn => {
    btn.addEventListener('click', (e) => {
        e.stopPropagation();
        populateQuickQr(btn.dataset);
        if (quickModalEl && typeof bootstrap !== 'undefined') {
            const modal = bootstrap.Modal.getInstance(quickModalEl) || new bootstrap.Modal(quickModalEl);
            modal.show();
        }
    });
});

// Edit Details Modal Handler
const stockEditForm = document.querySelector('#stockEditModal form');
const stockEditCostPrice = document.getElementById('stockEditCostPrice');
const stockEditSellingPrice = document.getElementById('stockEditPrice');
const stockEditMrp = document.getElementById('stockEditMrp');
const stockEditPriceValidation = document.getElementById('stockEditPriceValidation');
const stockEditPurchaseInvoice = document.getElementById('stockEditPurchaseInvoice');
const stockEditPurchaseItemId = document.getElementById('stockEditPurchaseItemId');
const stockEditInvoiceGroup = document.getElementById('stockEditInvoiceGroup');
const stockEditSubmit = document.getElementById('stockEditSubmit');

function validateStockEditPrices() {
    if (!stockEditSellingPrice || !stockEditMrp) return true;

    [stockEditCostPrice, stockEditSellingPrice, stockEditMrp].forEach(input => {
        if (input) input.setCustomValidity('');
    });
    const costPrice = stockEditCostPrice && stockEditCostPrice.value !== '' ? stockEditCostPrice.valueAsNumber : 0;
    const sellingPrice = stockEditSellingPrice.valueAsNumber;
    const mrp = stockEditMrp.valueAsNumber;
    if (![costPrice, sellingPrice, mrp].every(Number.isFinite)) {
        if (stockEditPriceValidation) stockEditPriceValidation.textContent = '';
        return true;
    }

    let message = '';
    if (costPrice < 0) {
        message = 'Purchase Cost cannot be negative.';
        if (stockEditCostPrice) stockEditCostPrice.setCustomValidity(message);
    } else if (costPrice >= sellingPrice) {
        message = 'Purchase Cost must be less than Selling Price.';
        if (stockEditCostPrice) stockEditCostPrice.setCustomValidity(message);
        stockEditSellingPrice.setCustomValidity('Selling Price must be greater than Purchase Cost.');
    } else if (mrp <= 0 || sellingPrice >= mrp) {
        message = 'Selling Price must be less than MRP.';
        stockEditSellingPrice.setCustomValidity(message);
        stockEditMrp.setCustomValidity('MRP must be greater than Selling Price.');
    }
    if (stockEditPriceValidation) stockEditPriceValidation.textContent = message;
    return message === '';
}

[stockEditCostPrice, stockEditSellingPrice, stockEditMrp].forEach(input => {
    if (input) input.addEventListener('input', validateStockEditPrices);
});
if (stockEditForm) {
    stockEditForm.addEventListener('submit', event => {
        if (!validateStockEditPrices() || (stockEditPurchaseInvoice?.required && !stockEditPurchaseInvoice.value)) {
            event.preventDefault();
            stockEditForm.reportValidity();
        }
    });
}

function applyStockEditInvoice(invoice, variant) {
    if (!invoice) {
        stockEditPurchaseItemId.value = '';
        return;
    }
    stockEditPurchaseItemId.value = String(invoice.id || invoice.item_id || '');
    const hsnInput = document.getElementById('stockEditHsn');
    const gstInput = document.getElementById('stockEditGstRate');
    const weightInput = document.getElementById('stockEditWeight');
    const weightUnitInput = document.getElementById('stockEditWeightUnit');
    const quantityInput = document.getElementById('stockEditQuantity');
    const quantityLabel = document.getElementById('stockEditQuantityLabel');

    const sharedHsn = String(variant.hsn || '').trim();
    hsnInput.value = invoice.hsn_code || (sharedHsn === '-' ? '' : sharedHsn);
    hsnInput.dataset.hsnSelectedCode = hsnInput.value.trim().toUpperCase();
    hsnInput.dataset.hsnGstRate = invoice.gst_rate ?? variant.gst_rate ?? '';
    gstInput.value = invoice.gst_rate ?? variant.gst_rate ?? '';
    weightUnitInput.value = 'kg';
    const invoiceQty = Number(invoice.qty) || 0;
    const invoiceWeight = Number(invoice.net_weight) || 0;
    weightInput.value = invoiceQty > 0 && invoiceWeight > 0
        ? (invoiceWeight / invoiceQty).toFixed(3)
        : (Number(variant.weight) || 0).toFixed(3);
    quantityInput.value = invoiceQty.toFixed(0);
    quantityLabel.textContent = 'Selected Invoice Quantity (pcs) *';
    stockEditSellingPrice.value = Number(invoice.selling_price) > 0
        ? Number(invoice.selling_price).toFixed(2)
        : Number(variant.price || 0).toFixed(2);
    stockEditMrp.value = Number(invoice.mrp) > 0
        ? Number(invoice.mrp).toFixed(2)
        : Number(variant.mrp || 0).toFixed(2);
    const purInput = document.getElementById('stockEditPurchaseDate');
    const expInput = document.getElementById('stockEditExpiryDate');
    if (purInput) purInput.value = invoice.purchase_date || invoice.bill_date || variant.purchase_date || '';
    if (expInput) expInput.value = invoice.expiry_date || variant.expiry_date || '';
    validateStockEditPrices();
}

function applyStockEditVariant(variant) {
    const costPrice = Number(variant.cost_price) || 0;
    const price = Number(variant.price) || 0;
    const mrp = Number(variant.mrp) || 0;
    if (stockEditCostPrice) stockEditCostPrice.value = costPrice.toFixed(2);
    stockEditSellingPrice.value = price.toFixed(2);
    stockEditMrp.value = mrp.toFixed(2);
    const purInput = document.getElementById('stockEditPurchaseDate');
    const expInput = document.getElementById('stockEditExpiryDate');
    if (purInput) purInput.value = variant.purchase_date || '';
    if (expInput) expInput.value = variant.expiry_date || '';
    validateStockEditPrices();
}

document.querySelectorAll('[data-stock-edit]').forEach(button => {
    button.addEventListener('click', () => {
        const d = button.dataset;
        const historyEl = document.getElementById('stockEditSourceHistory');
        const baselineVariant = {
            hsn: (d.hsn || '') === '-' ? '' : (d.hsn || ''),
            gst_rate: d.gstRate || '',
            weight: d.weight || '0',
            weight_unit: d.weightUnit || 'kg',
            cost_price: d.costPrice || '0.00',
            price: d.price || '0.00',
            mrp: d.mrp || '0.00',
            qty: d.quantity || '0'
        };
        stockEditPurchaseItemId.value = '';
        const editSourceInput = document.getElementById('stockEditSource');
        if (editSourceInput) editSourceInput.value = '';
        stockEditPurchaseInvoice.required = false;
        stockEditPurchaseInvoice.innerHTML = '<option value="">No purchase invoice selected</option>';
        stockEditInvoiceGroup.classList.add('d-none');
        document.getElementById('stockEditQuantityLabel').textContent = 'Live Stock Quantity (pcs) *';
        document.getElementById('stockEditReason').value = '';
        if (stockEditSubmit) stockEditSubmit.disabled = true;
        if (historyEl) {
            historyEl.className = 'card-body p-3';
            historyEl.innerHTML = '<div class="small text-muted">Loading linked invoices and production records...</div>';
            fetch(stockDetailsUrl(d.variantId, d.concernId, d.location))
                .then(response => response.json())
                .then(data => {
                    if (!data || !data.success) {
                        throw new Error((data && data.message) || 'Unable to load source records.');
                    }
                    if (data.variant) applyStockEditVariant(data.variant);
                    renderStockSourceHistory(data.source_history, historyEl);
                    const invoices = Array.isArray(data.source_history?.purchase_invoices)
                        ? data.source_history.purchase_invoices
                        : [];
                    const productionRecords = Array.isArray(data.source_history?.production_records)
                        ? data.source_history.production_records
                        : [];
                    const editSourceInput = document.getElementById('stockEditSource');
                    if (invoices.length) {
                        stockEditInvoiceGroup.classList.remove('d-none');
                        stockEditPurchaseInvoice.required = true;
                        stockEditPurchaseInvoice.innerHTML = '<option value="">Select a purchase invoice or production stock</option>';
                        const invoiceById = new Map();
                        let totalInvoiceQty = 0;
                        invoices.forEach(invoice => {
                            const itemId = String(invoice.id || invoice.item_id || '');
                            if (!itemId) return;
                            totalInvoiceQty += Number(invoice.qty) || 0;
                            invoiceById.set(itemId, invoice);
                            const option = document.createElement('option');
                            option.value = itemId;
                            option.textContent = [
                                invoice.bill_no || `Bill #${invoice.purchase_bill_id || '-'}`,
                                invoice.supplier_invoice_no ? `Invoice ${invoice.supplier_invoice_no}` : '',
                                invoice.supplier_name || 'Direct Entry',
                                invoice.bill_date || ''
                            ].filter(Boolean).join(' — ');
                            stockEditPurchaseInvoice.appendChild(option);
                        });
                        const liveQty = Number(data.stock?.qty ?? baselineVariant.qty ?? 0) || 0;
                        const productionQty = Math.max(0, liveQty - totalInvoiceQty);
                        if (productionRecords.length > 0) {
                            const prodOption = document.createElement('option');
                            prodOption.value = '__production__';
                            const refLabel = productionRecords[0]?.reference_no || 'Quality Control';
                            prodOption.textContent = `Production / Quality Control Stock — ${refLabel} (${productionQty.toFixed(0)} pcs)`;
                            stockEditPurchaseInvoice.appendChild(prodOption);
                        }
                        stockEditPurchaseInvoice.onchange = () => {
                            if (stockEditPurchaseInvoice.value === '__production__') {
                                stockEditPurchaseItemId.value = '';
                                if (editSourceInput) editSourceInput.value = 'production';
                                const v = data.variant || baselineVariant;
                                applyStockEditVariant(v);
                                const hsnInput = document.getElementById('stockEditHsn');
                                const gstInput = document.getElementById('stockEditGstRate');
                                const weightInput = document.getElementById('stockEditWeight');
                                const weightUnitInput = document.getElementById('stockEditWeightUnit');
                                const quantityInput = document.getElementById('stockEditQuantity');
                                const quantityLabel = document.getElementById('stockEditQuantityLabel');
                                const sharedHsn = String(v.hsn || '').trim();
                                hsnInput.value = sharedHsn === '-' ? '' : sharedHsn;
                                hsnInput.dataset.hsnSelectedCode = hsnInput.value.trim().toUpperCase();
                                hsnInput.dataset.hsnGstRate = v.gst_rate ?? '';
                                gstInput.value = v.gst_rate ?? '';
                                weightUnitInput.value = v.weight_unit || 'kg';
                                weightInput.value = (Number(v.weight) || 0).toFixed(3);
                                quantityInput.value = productionQty.toFixed(0);
                                quantityLabel.textContent = 'Production Stock Quantity (pcs) *';
                                return;
                            }
                            if (editSourceInput) editSourceInput.value = stockEditPurchaseInvoice.value ? 'purchase' : '';
                            applyStockEditInvoice(invoiceById.get(stockEditPurchaseInvoice.value), data.variant || baselineVariant);
                        };
                        if (invoiceById.size === 1 && productionRecords.length === 0) {
                            stockEditPurchaseInvoice.value = invoiceById.keys().next().value;
                            if (editSourceInput) editSourceInput.value = 'purchase';
                            applyStockEditInvoice(invoiceById.get(stockEditPurchaseInvoice.value), data.variant || baselineVariant);
                        } else {
                            stockEditPurchaseItemId.value = '';
                            if (editSourceInput) editSourceInput.value = '';
                        }
                    } else {
                        stockEditPurchaseInvoice.required = false;
                        stockEditPurchaseItemId.value = '';
                        if (editSourceInput) editSourceInput.value = productionRecords.length > 0 ? 'production' : '';
                    }
                    if (stockEditSubmit) stockEditSubmit.disabled = false;
                })
                .catch(error => {
                    historyEl.textContent = error?.message || 'Unable to load linked invoices and production records.';
                    historyEl.className = 'card-body p-3 small text-danger';
                    console.error('Unable to load stock source history:', error);
                    if (stockEditSubmit) stockEditSubmit.disabled = false;
                });
        } else if (stockEditSubmit) {
            stockEditSubmit.disabled = false;
        }

        // Populate inputs
        if (document.getElementById('stockEditConcernId')) {
            document.getElementById('stockEditConcernId').value = d.concernId || '';
            document.getElementById('stockEditVariantId').value = d.variantId || '';
            document.getElementById('stockEditLocation').value = d.location || '';
            document.getElementById('stockEditName').value = d.stockName || '';
            document.getElementById('stockEditCategory').value = d.categoryName || '';
            document.getElementById('stockEditSubcategory').value = d.subcategoryName || '';
            if (document.getElementById('stockEditSubSubcategory')) document.getElementById('stockEditSubSubcategory').value = d.subSubcategory || '';

            document.getElementById('stockEditSize').value = d.size || '';
            document.getElementById('stockEditColor').value = d.color || '';
            document.getElementById('stockEditHsn').value = d.hsn || '';
            document.getElementById('stockEditGstRate').value = d.gstRate || '';
            document.getElementById('stockEditWeight').value = baselineVariant.weight;
            document.getElementById('stockEditWeightUnit').value = baselineVariant.weight_unit;
            if (stockEditCostPrice) stockEditCostPrice.value = baselineVariant.cost_price;
            document.getElementById('stockEditPrice').value = baselineVariant.price;
            document.getElementById('stockEditMrp').value = baselineVariant.mrp;
            document.getElementById('stockEditQuantity').value = baselineVariant.qty;
            validateStockEditPrices();
        }

        // Backward compatibility support for old modal ids
        if (document.getElementById('stockQuantityVariantName')) {
            document.getElementById('stockQuantityVariantName').textContent = d.stockName || '';
            document.getElementById('stockQuantityLocation').textContent = d.location || '';
            document.getElementById('stockQuantityConcernId').value = d.concernId || '';
            document.getElementById('stockQuantityVariantId').value = d.variantId || '';
            document.getElementById('stockQuantityLocationInput').value = d.location || '';
            document.getElementById('stockQuantityInput').value = d.quantity || '0';
        }
    });
});

document.querySelectorAll('[data-stock-delete-form]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirmMessage || 'Set this stock balance to zero?')) {
            event.preventDefault();
        }
    });
});

// ============ BULK SELECT MULTI-SELECT LOGIC ============
let selectedStockItems = [];

function updateBulkBar() {
    const bar = document.getElementById('bulkActionBar');
    const countBadge = document.getElementById('bulkSelectedCount');
    if (!bar) return;
    if (selectedStockItems.length > 0) {
        bar.classList.remove('d-none');
        countBadge.textContent = selectedStockItems.length;
    } else {
        bar.classList.add('d-none');
    }
}

const selectAllCheckbox = document.getElementById('stockSelectAll');
if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', () => {
        const checked = selectAllCheckbox.checked;
        const visibleCheckboxes = document.querySelectorAll('tr:not(.d-none) .stock-row-checkbox');
        if (!checked) {
            selectedStockItems = [];
        }
        visibleCheckboxes.forEach(cb => {
            cb.checked = checked;
            if (checked) {
                const item = { variantId: cb.dataset.variantId, concernId: cb.dataset.concernId, location: cb.dataset.location || 'Main Store', name: cb.dataset.variantName, price: cb.dataset.price, mrp: cb.dataset.mrp };
                if (!selectedStockItems.find(i => i.variantId === item.variantId && i.concernId === item.concernId && i.location === item.location)) {
                    selectedStockItems.push(item);
                }
            }
        });
        updateBulkBar();
    });
}

document.querySelectorAll('.stock-row-checkbox').forEach(cb => {
    cb.addEventListener('change', () => {
        const item = { variantId: cb.dataset.variantId, concernId: cb.dataset.concernId, location: cb.dataset.location || 'Main Store', name: cb.dataset.variantName, price: cb.dataset.price, mrp: cb.dataset.mrp };
        if (cb.checked) {
            if (!selectedStockItems.find(i => i.variantId === item.variantId && i.concernId === item.concernId && i.location === item.location)) {
                selectedStockItems.push(item);
            }
        } else {
            selectedStockItems = selectedStockItems.filter(i => !(i.variantId === item.variantId && i.concernId === item.concernId && i.location === item.location));
            if (selectAllCheckbox) selectAllCheckbox.checked = false;
        }
        updateBulkBar();
    });
});

const bulkClearBtn = document.getElementById('bulkClearSelection');
if (bulkClearBtn) {
    bulkClearBtn.addEventListener('click', () => {
        selectedStockItems = [];
        document.querySelectorAll('.stock-row-checkbox').forEach(cb => cb.checked = false);
        if (selectAllCheckbox) selectAllCheckbox.checked = false;
        updateBulkBar();
    });
}

// Populate bulk price modal
const bulkPriceModal = document.getElementById('bulkPriceModal');
if (bulkPriceModal) {
    bulkPriceModal.addEventListener('show.bs.modal', () => {
        const uniqueItems = [];
        const seen = new Set();
        selectedStockItems.forEach(i => { if (!seen.has(i.variantId)) { seen.add(i.variantId); uniqueItems.push(i); } });
        document.getElementById('bulkPriceCount').textContent = uniqueItems.length;
        if (uniqueItems.length > 0) {
            document.getElementById('bulkPriceConcernId').value = uniqueItems[0].concernId;
        }
        const container = document.getElementById('bulkPriceVariantInputs');
        container.innerHTML = '';
        uniqueItems.forEach(item => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = 'variant_ids[]'; inp.value = item.variantId;
            container.appendChild(inp);
        });
    });
}

// Populate bulk delete modal & guard double-submit
const bulkDeleteModal = document.getElementById('bulkDeleteModal');
if (bulkDeleteModal) {
    bulkDeleteModal.addEventListener('show.bs.modal', () => {
        const uniqueLines = [];
        const seen = new Set();
        selectedStockItems.forEach(i => {
            const key = `${i.concernId}:${i.variantId}:${i.location || 'Main Store'}`;
            if (!seen.has(key)) {
                seen.add(key);
                uniqueLines.push({
                    concern_id: Number(i.concernId),
                    variant_id: Number(i.variantId),
                    location: i.location || 'Main Store'
                });
            }
        });
        document.getElementById('bulkDeleteCount').textContent = uniqueLines.length;
        document.getElementById('bulkDeleteItemsJson').value = JSON.stringify(uniqueLines);
    });
}
const bulkDeleteForm = document.getElementById('bulkDeleteForm');
if (bulkDeleteForm) {
    bulkDeleteForm.addEventListener('submit', event => {
        if (bulkDeleteForm.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }
        bulkDeleteForm.dataset.submitting = '1';
        const btn = document.getElementById('bulkDeleteConfirmBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Deleting...';
        }
    });
}
// ============ END BULK SELECT ============
