// Helper: Build simplified tag code (first 3 letters product - first letter color - 2 letters design)
function makeTagCode(prod, color, design, fallbackId) {
    let p = (prod || 'PRD').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (p.length < 3) p = (p + 'XXX').substring(0, 3);
    const prod3 = p.substring(0, 3);

    let c = (color || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    const col1 = c.length > 0 ? c.substring(0, 1) : 'X';

    let d = (design || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (!d) {
        let cleanId = String(fallbackId || '').replace(/[^A-Z0-9]/g, '');
        d = cleanId.length >= 2 ? cleanId.substring(0, 2) : (cleanId.length === 1 ? '0' + cleanId : '01');
    } else if (d.length === 1) {
        d = '0' + d;
    } else {
        d = d.substring(0, 2);
    }
    const des2 = d;

    return `${prod3}-${col1}-${des2}`;
}

// Helper: Render crisp client-side QR Code into target box
function renderQr(containerId, text) {
    const el = document.getElementById(containerId);
    if (!el || typeof QRCode === 'undefined') return;
    el.innerHTML = '';
    if (!text) return;
    new QRCode(el, {
        text: text,
        width: 76,
        height: 76,
        colorDark: "#000000",
        colorLight: "#ffffff",
        correctLevel: QRCode.CorrectLevel.M
    });
}

// 1A. Fabric Roll Preview & Smart Filter Handlers
let cachedRollGroups = null;

function initRollSelectCache() {
    if (cachedRollGroups !== null) return;
    const sel = document.getElementById('roll_item_select');
    if (!sel) return;
    cachedRollGroups = [];
    sel.querySelectorAll('optgroup').forEach(grp => {
        const opts = [];
        grp.querySelectorAll('option').forEach(opt => {
            opts.push(opt.cloneNode(true));
        });
        cachedRollGroups.push({
            label: grp.getAttribute('label') || '',
            options: opts
        });
    });
}

function filterRollSelectOptions() {
    initRollSelectCache();
    const sel = document.getElementById('roll_item_select');
    if (!sel || !cachedRollGroups) return;

    const supFilter = (document.getElementById('roll_supplier_filter')?.value || '').trim().toLowerCase();
    const searchVal = (document.getElementById('roll_quick_search')?.value || '').trim().toLowerCase();
    const prevSelected = sel.value;

    sel.innerHTML = '<option value="">-- Choose Fabric Roll --</option>';
    let matchCount = 0;
    let firstMatchVal = '';

    cachedRollGroups.forEach(grp => {
        const matchedOpts = grp.options.filter(opt => {
            const optVendor = (opt.dataset.vendor || '').toLowerCase();
            const optSearch = (opt.dataset.search || opt.textContent || '').toLowerCase();
            if (supFilter && optVendor !== supFilter) return false;
            if (searchVal && !optSearch.includes(searchVal)) return false;
            return true;
        });

        if (matchedOpts.length > 0) {
            const optgroup = document.createElement('optgroup');
            const baseLabel = grp.label.replace(/\s*\(\d+\)$/, '');
            optgroup.setAttribute('label', `${baseLabel} (${matchedOpts.length})`);
            matchedOpts.forEach(opt => {
                const cloned = opt.cloneNode(true);
                cloned.selected = false;
                optgroup.appendChild(cloned);
                if (!firstMatchVal) firstMatchVal = cloned.value;
                matchCount++;
            });
            sel.appendChild(optgroup);
        }
    });

    const countEl = document.getElementById('roll_filter_count');
    if (countEl) countEl.textContent = matchCount + ' roll(s)';

    if (prevSelected && Array.from(sel.options).some(o => o.value === prevSelected)) {
        sel.value = prevSelected;
    } else if (matchCount === 1 && (supFilter || searchVal)) {
        sel.value = firstMatchVal;
    } else {
        sel.value = '';
    }

    updateRollPreview();
    if (sel.value) matchRollQty();
}

function resetRollFilters() {
    const supEl = document.getElementById('roll_supplier_filter');
    const searchEl = document.getElementById('roll_quick_search');
    if (supEl) supEl.value = '';
    if (searchEl) searchEl.value = '';
    filterRollSelectOptions();
}

function updateRollPreview() {
    const sel = document.getElementById('roll_item_select');
    if (!sel) return;
    const titleEl = document.getElementById('roll_preview_title');
    if (titleEl) {
        titleEl.style.display = 'none';
        titleEl.textContent = '';
    }

    const addStockBtn = document.getElementById('roll_add_stock_btn');
    const inStockBadge = document.getElementById('roll_in_stock_badge');
    const summaryCard = document.getElementById('roll_selected_summary');

    // Highlight active row in Purchase Fabric Rolls Directory
    const activeVal = sel.value ? String(sel.value) : '';
    document.querySelectorAll('#tableRollItems tr.roll-row').forEach(tr => {
        if (activeVal && tr.dataset.rollId === activeVal) {
            tr.classList.add('table-primary');
        } else {
            tr.classList.remove('table-primary');
        }
    });

    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        const isInStock = (opt.dataset && (opt.dataset.inward === 'completed' || opt.dataset.inStock === '1'));
        if (addStockBtn) {
            if (isInStock) {
                addStockBtn.classList.add('d-none');
            } else {
                addStockBtn.classList.remove('d-none');
            }
        }
        if (inStockBadge) {
            if (isInStock) {
                inStockBadge.classList.remove('d-none');
            } else {
                inStockBadge.classList.add('d-none');
            }
        }

        const fabric = opt.dataset.fabric || opt.dataset.name || opt.dataset.code || 'Fabric Material';
        const tag = opt.dataset.tag || opt.dataset.qr || makeTagCode(fabric, opt.dataset.color, opt.dataset.pattern || opt.dataset.spec, opt.value);
        const color = (opt.dataset.color || 'STANDARD').toUpperCase();
        const design = (opt.dataset.pattern || opt.dataset.spec || 'PLAIN').toUpperCase();
        const price = parseFloat(opt.dataset.price || 0);
        const ref = opt.dataset.bill ? ('PO-' + opt.dataset.bill) : 'PO-REF';
        const vendor = opt.dataset.vendor || 'Vendor Mill';
        const qtyVal = parseFloat(opt.dataset.qty || 0).toFixed(2);
        const unitVal = opt.dataset.unit || 'Rolls';
        const netWt = opt.dataset.net ? (parseFloat(opt.dataset.net).toFixed(2) + ' kg') : '';

        if (summaryCard) {
            summaryCard.classList.remove('d-none');
            const vEl = document.getElementById('roll_sum_vendor');
            if (vEl) vEl.textContent = vendor;
            const fEl = document.getElementById('roll_sum_fabric');
            if (fEl) fEl.textContent = fabric + (opt.dataset.code && opt.dataset.code !== fabric ? ` (${opt.dataset.code})` : '');
            const cdEl = document.getElementById('roll_sum_color_design');
            if (cdEl) cdEl.textContent = `${color} / ${design}`;
            const stEl = document.getElementById('roll_sum_stock');
            if (stEl) stEl.textContent = `${qtyVal} ${unitVal}${netWt ? ' • ' + netWt : ''}`;
            const bEl = document.getElementById('roll_sum_bill');
            if (bEl) bEl.textContent = opt.dataset.bill ? ('#' + opt.dataset.bill) : '-';
            const sbEl = document.getElementById('roll_sum_status_badge');
            if (sbEl) {
                sbEl.textContent = isInStock ? 'IN STOCK' : 'PENDING INWARD';
                sbEl.className = isInStock ? 'badge bg-success' : 'badge bg-warning text-dark';
            }
        }

        const refEl = document.getElementById('roll_preview_ref');
        if (refEl) refEl.textContent = ref;
        const fabEl = document.getElementById('roll_preview_fabric');
        if (fabEl) fabEl.textContent = fabric;
        const colEl = document.getElementById('roll_preview_color');
        if (colEl) colEl.textContent = color;
        const desEl = document.getElementById('roll_preview_design');
        if (desEl) desEl.textContent = design;
        const priEl = document.getElementById('roll_preview_price');
        if (priEl) priEl.textContent = '₹' + price.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const codEl = document.getElementById('roll_preview_code_tag');
        if (codEl) codEl.textContent = tag;
        const badEl = document.getElementById('roll_preview_badge');
        if (badEl) {
            badEl.textContent = isInStock ? 'IN STOCK' : 'RAW MATERIAL';
            badEl.className = isInStock ? 'badge bg-success-subtle text-success border border-success font-monospace' : 'badge bg-primary-subtle text-primary border border-primary font-monospace';
        }

        try {
            renderQr('roll_qr_box', tag);
        } catch (e) {
            console.warn('QR render error:', e);
        }
    } else {
        if (addStockBtn) addStockBtn.classList.remove('d-none');
        if (inStockBadge) inStockBadge.classList.add('d-none');
        if (summaryCard) summaryCard.classList.add('d-none');

        const refEl = document.getElementById('roll_preview_ref');
        if (refEl) refEl.textContent = 'PO-REF';
        const fabEl = document.getElementById('roll_preview_fabric');
        if (fabEl) fabEl.textContent = 'Select a fabric roll';
        const colEl = document.getElementById('roll_preview_color');
        if (colEl) colEl.textContent = '-';
        const desEl = document.getElementById('roll_preview_design');
        if (desEl) desEl.textContent = '-';
        const priEl = document.getElementById('roll_preview_price');
        if (priEl) priEl.textContent = '₹0.00';
        const codEl = document.getElementById('roll_preview_code_tag');
        if (codEl) codEl.textContent = '-';
        const badEl = document.getElementById('roll_preview_badge');
        if (badEl) {
            badEl.textContent = 'RAW MATERIAL';
            badEl.className = 'badge bg-primary-subtle text-primary border border-primary font-monospace';
        }
        try {
            renderQr('roll_qr_box', 'ROLL-TAG');
        } catch (e) {
            console.warn('QR render error:', e);
        }
    }
}

function selectRollItem(id) {
    const sel = document.getElementById('roll_item_select');
    if (!sel) return;
    if (!Array.from(sel.options).some(o => o.value === String(id))) {
        resetRollFilters();
    }
    sel.value = String(id);
    updateRollPreview();
    matchRollQty();
    sel.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function matchRollQty() {
    const sel = document.getElementById('roll_item_select');
    if (!sel) return;
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        const rawQty = parseFloat(opt.dataset.qty || opt.dataset.rq || '1');
        const qty = Math.max(1, Math.min(5000, Math.round(rawQty)));
        const qtyInput = document.getElementById('roll_qty');
        if (qtyInput) {
            qtyInput.value = qty;
        }
    }
}

function submitRollToStock() {
    const select = document.getElementById('roll_item_select');
    if (!select || !select.value) {
        alert('Please select a fabric roll first.');
        return;
    }
    const opt = select.options[select.selectedIndex];
    if (opt && opt.dataset && opt.dataset.inward === 'completed') {
        alert('This fabric roll has already been added to stock.');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.addToStockUrl : '/m/label/add_to_stock');
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="${window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.csrfTokenHtml : ''}">
        <input type="hidden" name="item_id" value="${select.value}">
        <input type="hidden" name="tab" value="rolls">
    `;
    document.body.appendChild(form);
    form.submit();
}

// 1B. Other Garments Products & Trims Preview Handler
function updateOtherPreview() {
    const sel = document.getElementById('other_item_select');
    if (!sel) return;
    const addStockBtn = document.getElementById('other_add_stock_btn');
    const inStockBadge = document.getElementById('other_in_stock_badge');

    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        const isInStock = (opt.dataset && (opt.dataset.inward === 'completed' || opt.dataset.inStock === '1'));
        if (addStockBtn) {
            if (isInStock) {
                addStockBtn.classList.add('d-none');
            } else {
                addStockBtn.classList.remove('d-none');
            }
        }
        if (inStockBadge) {
            if (isInStock) {
                inStockBadge.classList.remove('d-none');
            } else {
                inStockBadge.classList.add('d-none');
            }
        }

        const tag = opt.dataset.tag || makeTagCode(opt.dataset.name, opt.dataset.color, opt.dataset.pattern || opt.dataset.spec, opt.value);
        const ref = opt.dataset.bill ? ('BILL #' + opt.dataset.bill) : 'TRIM-REF';
        const color = (opt.dataset.color || 'STANDARD').toUpperCase();
        const design = (opt.dataset.pattern || opt.dataset.spec || 'STANDARD').toUpperCase();
        const price = parseFloat(opt.dataset.price || 0);

        document.getElementById('other_preview_ref').textContent = ref;
        document.getElementById('other_preview_title').textContent = opt.dataset.name || 'Garment Supply';
        document.getElementById('other_preview_item').textContent = opt.dataset.name || 'Trim Item';
        document.getElementById('other_preview_color').textContent = color;
        document.getElementById('other_preview_design').textContent = design;
        document.getElementById('other_preview_price').textContent = '₹' + price.toFixed(2);
        document.getElementById('other_preview_code_tag').textContent = tag;
        
        const badgeEl = document.getElementById('other_preview_badge');
        if (badgeEl) {
            badgeEl.textContent = isInStock ? 'IN STOCK' : 'PURCHASE TRIM';
            badgeEl.className = isInStock ? 'badge bg-success-subtle text-success border border-success font-monospace' : 'badge bg-info-subtle text-info border border-info font-monospace';
        }

        renderQr('other_qr_box', tag);
    } else {
        if (addStockBtn) addStockBtn.classList.remove('d-none');
        if (inStockBadge) inStockBadge.classList.add('d-none');

        document.getElementById('other_preview_ref').textContent = 'TRIM-REF';
        document.getElementById('other_preview_title').textContent = 'SEWING THREAD';
        document.getElementById('other_preview_item').textContent = 'Select a trim item';
        document.getElementById('other_preview_color').textContent = 'BRIGHT WHITE';
        document.getElementById('other_preview_design').textContent = 'STANDARD';
        document.getElementById('other_preview_price').textContent = '₹45.00';
        document.getElementById('other_preview_code_tag').textContent = 'TR-TH-WHT';
        const badgeEl = document.getElementById('other_preview_badge');
        if (badgeEl) {
            badgeEl.textContent = 'PURCHASE TRIM';
            badgeEl.className = 'badge bg-info-subtle text-info border border-info font-monospace';
        }
        renderQr('other_qr_box', 'TR-TH-WHT');
    }
}

function selectOtherItem(id) {
    const sel = document.getElementById('other_item_select');
    if (!sel) return;
    sel.value = id;
    updateOtherPreview();
    matchOtherQty();
    sel.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function matchOtherQty() {
    const sel = document.getElementById('other_item_select');
    if (!sel) return;
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        const qty = parseInt(opt.dataset.qty || 1, 10);
        document.getElementById('other_qty').value = qty > 0 ? qty : 1;
    }
}

function submitOtherToStock() {
    const select = document.getElementById('other_item_select');
    if (!select || !select.value) {
        alert('Please select an other garment product item first.');
        return;
    }
    const opt = select.options[select.selectedIndex];
    if (opt && opt.dataset && opt.dataset.inward === 'completed') {
        alert('This item has already been added to stock.');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.addToStockUrl : '/m/label/add_to_stock');
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="${window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.csrfTokenHtml : ''}">
        <input type="hidden" name="item_id" value="${select.value}">
        <input type="hidden" name="tab" value="garment_other">
    `;
    document.body.appendChild(form);
    form.submit();
}

// Backward compatibility alias for tests/legacy handlers
function updateRawPreview() {
    updateRollPreview();
    updateOtherPreview();
}
function selectRawItem(id) {
    selectRollItem(id);
    selectOtherItem(id);
}
function matchRawQty() {
    matchRollQty();
}
function submitRawToStock() {
    submitRollToStock();
}

// Tab 2: Purchase FG Preview Handler
function updateFgPreview() {
    const sel = document.getElementById('fg_item_select');
    if (!sel) return;
    const addStockBtn = document.getElementById('fg_add_stock_btn');
    const inStockBadge = document.getElementById('fg_in_stock_badge');

    const opt = sel.options[sel.selectedIndex];
    const mappingCard = document.getElementById('fg_mapping_card');
    const mappedBox = document.getElementById('fg_mapped_box');
    const unmappedBox = document.getElementById('fg_unmapped_box');

    if (opt && opt.value) {
        const isInStock = (opt.dataset && (opt.dataset.inward === 'completed' || opt.dataset.inStock === '1'));
        if (addStockBtn) {
            if (isInStock) {
                addStockBtn.classList.add('d-none');
            } else {
                addStockBtn.classList.remove('d-none');
            }
        }
        if (inStockBadge) {
            if (isInStock) {
                inStockBadge.classList.remove('d-none');
            } else {
                inStockBadge.classList.add('d-none');
            }
        }

        const tag = opt.dataset.tag || opt.dataset.qr || '';
        const ref = opt.dataset.bill ? ('BILL #' + opt.dataset.bill) : (opt.dataset.sku || 'PO-FG');
        const color = (opt.dataset.color || 'STANDARD').toUpperCase();
        const design = (opt.dataset.pattern || opt.dataset.spec || 'STANDARD').toUpperCase();
        const price = parseFloat(opt.dataset.price || opt.dataset.mrp || 0);

        document.getElementById('fg_preview_ref').textContent = ref;
        const concernPreview = document.getElementById('fg_preview_concern');
        if (concernPreview) concernPreview.textContent = opt.dataset.concern || concernPreview.dataset.defaultConcern || '';
        document.getElementById('fg_preview_title').textContent = opt.dataset.name || 'Finished Good';
        document.getElementById('fg_preview_cat').textContent = opt.dataset.cat || 'Apparel';
        document.getElementById('fg_preview_color').textContent = color;
        document.getElementById('fg_preview_design').textContent = design;
        const designRow = document.getElementById('fg_preview_design_row');
        if (designRow) designRow.classList.toggle('d-none', !opt.dataset.pattern && !opt.dataset.spec);
        const attributeContainer = document.getElementById('fg_preview_variant_attributes');
        if (attributeContainer) {
            const attributes = JSON.parse(opt.dataset.attributes || '{}');
            attributeContainer.replaceChildren();
            Object.entries(attributes).forEach(([name, value]) => {
                const row = document.createElement('div');
                row.className = 'text-truncate';
                const label = document.createElement('span');
                label.className = 'text-secondary';
                label.textContent = name + ': ';
                const detail = document.createElement('strong');
                detail.className = 'text-dark text-uppercase';
                detail.textContent = value;
                row.append(label, detail);
                attributeContainer.appendChild(row);
            });
            attributeContainer.classList.toggle('d-none', Object.keys(attributes).length === 0);
        }
        const summaryRow = document.getElementById('fg_preview_variant_summary_row');
        const summaryText = document.getElementById('fg_preview_variant_summary');
        if (summaryText) summaryText.textContent = opt.dataset.variantSummary || '';
        if (summaryRow) summaryRow.classList.toggle('d-none', !opt.dataset.variantSummary);
        document.getElementById('fg_preview_price').textContent = '₹' + price.toFixed(2);
        document.getElementById('fg_preview_code_tag').textContent = tag || 'Variant required';

        renderQr('fg_qr_box', tag);

        if (mappingCard) mappingCard.style.display = 'block';
        if (opt.dataset.mapped === '1') {
            if (mappedBox) mappedBox.style.display = 'block';
            if (unmappedBox) unmappedBox.style.display = 'none';
            const mTitle = document.getElementById('fg_mapped_title');
            if (mTitle) mTitle.textContent = 'Mapped to ' + opt.dataset.name;
            const mSku = document.getElementById('fg_mapped_sku');
            if (mSku) mSku.textContent = 'Product Code: ' + opt.dataset.sku;
        } else {
            if (mappedBox) mappedBox.style.display = 'none';
            if (unmappedBox) unmappedBox.style.display = 'block';
        }
    } else {
        if (addStockBtn) addStockBtn.classList.remove('d-none');
        if (inStockBadge) inStockBadge.classList.add('d-none');

        document.getElementById('fg_preview_ref').textContent = 'PO-FG';
        const concernPreview = document.getElementById('fg_preview_concern');
        if (concernPreview) concernPreview.textContent = concernPreview.dataset.defaultConcern || '';
        document.getElementById('fg_preview_title').textContent = 'Select Finished Good';
        document.getElementById('fg_preview_cat').textContent = 'Apparel';
        document.getElementById('fg_preview_color').textContent = 'STANDARD';
        document.getElementById('fg_preview_design').textContent = 'STANDARD';
        const designRow = document.getElementById('fg_preview_design_row');
        if (designRow) designRow.classList.remove('d-none');
        const attributeContainer = document.getElementById('fg_preview_variant_attributes');
        if (attributeContainer) {
            attributeContainer.replaceChildren();
            attributeContainer.classList.add('d-none');
        }
        const summaryRow = document.getElementById('fg_preview_variant_summary_row');
        const summaryText = document.getElementById('fg_preview_variant_summary');
        if (summaryText) summaryText.textContent = '';
        if (summaryRow) summaryRow.classList.add('d-none');
        document.getElementById('fg_preview_price').textContent = '₹0.00';
        document.getElementById('fg_preview_code_tag').textContent = 'Select variant';
        renderQr('fg_qr_box', '');
        if (mappingCard) mappingCard.style.display = 'none';
    }
}

function selectFgItem(id) {
    const sel = document.getElementById('fg_item_select');
    sel.value = id;
    if (sel.value) {
        updateFgPreview();
        matchFgQty();
        sel.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } else {
        alert('This finished good item is not yet mapped to the catalog. Please map it first in Catalog Mapping.');
    }
}

function matchFgQty() {
    const sel = document.getElementById('fg_item_select');
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        const qty = parseInt(opt.dataset.qty || 24, 10);
        document.getElementById('fg_qty').value = qty > 0 ? qty : 24;
    }
}

function doMapVariant() {
    const itemSel = document.getElementById('fg_item_select');
    const itemId = itemSel.value;
    const varSel = document.getElementById('fg_map_variant_select');
    const variantId = varSel.value;

    if (!itemId) {
        alert('Please select a purchase finished good item first.');
        return;
    }
    if (!variantId) {
        alert('Please choose a catalog variant to map.');
        return;
    }

    const formData = new FormData();
    formData.append('csrf_token', (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.csrfToken : ''));
    formData.append('item_id', itemId);
    formData.append('variant_id', variantId);

    fetch((window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.mapVariantUrl : '/m/label_generation/map_variant'), {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            alert(res.message);
            const opt = itemSel.options[itemSel.selectedIndex];
            opt.dataset.mapped = '1';
            opt.dataset.name = res.variant_name;
            opt.dataset.sku = res.product_code;
            opt.dataset.mrp = res.mrp;
            opt.dataset.size = res.size;
            opt.dataset.varid = String(res.variant_id);
            opt.dataset.tag = res.variant_code || res.qr || '';
            opt.dataset.qr = opt.dataset.tag;
            updateFgPreview();
        } else {
            alert('Error: ' + res.message);
        }
    })
    .catch(err => {
        alert('Failed to link variant: ' + err.message);
    });
}


// Tab 3: Production Preview Handler - Way 2 (single variant)
function updateProdPreview() {
    const sel = document.getElementById('prod_item_select');
    if (!sel) return;
    const addStockBtn = document.getElementById('prod_add_stock_btn');
    const inStockBadge = document.getElementById('prod_in_stock_badge');

    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        const isInStock = (opt.dataset && (opt.dataset.inStock === '1' || opt.dataset.inward === 'completed'));
        if (addStockBtn) {
            isInStock ? addStockBtn.classList.add('d-none') : addStockBtn.classList.remove('d-none');
        }
        if (inStockBadge) {
            isInStock ? inStockBadge.classList.remove('d-none') : inStockBadge.classList.add('d-none');
        }

        const tag = opt.dataset.tag || opt.dataset.qr || '';
        const ref    = opt.dataset.program || opt.dataset.log || 'PP-REF';
        const size   = (opt.dataset.size || 'Free').toUpperCase();
        const price  = parseFloat(opt.dataset.price || opt.dataset.mrp || 0);

        if (document.getElementById('prod_preview_ref')) document.getElementById('prod_preview_ref').textContent = ref;
        if (document.getElementById('prod_preview_size_badge')) document.getElementById('prod_preview_size_badge').textContent = size;
        if (document.getElementById('prod_preview_title')) document.getElementById('prod_preview_title').textContent = opt.dataset.name || 'Production Garment';
        if (document.getElementById('prod_preview_cat')) document.getElementById('prod_preview_cat').textContent = opt.dataset.cat || 'Apparel';
        if (document.getElementById('prod_preview_color')) document.getElementById('prod_preview_color').textContent = (opt.dataset.color || 'STANDARD').toUpperCase();
        if (document.getElementById('prod_preview_size')) document.getElementById('prod_preview_size').textContent = size;
        if (document.getElementById('prod_preview_price')) document.getElementById('prod_preview_price').textContent = '₹' + price.toFixed(2);
        if (document.getElementById('prod_preview_code_tag')) document.getElementById('prod_preview_code_tag').textContent = tag || 'Variant required';

        const badgeEl = document.getElementById('prod_preview_badge');
        if (badgeEl) {
            badgeEl.textContent = isInStock ? 'IN STOCK' : 'IN-HOUSE STITCHED';
            badgeEl.className   = isInStock
                ? 'badge bg-success-subtle text-success border border-success font-monospace'
                : 'badge bg-warning-subtle text-warning border border-warning font-monospace';
        }
        renderQr('prod_qr_box', tag);
    } else {
        if (addStockBtn)   addStockBtn.classList.remove('d-none');
        if (inStockBadge)  inStockBadge.classList.add('d-none');
        if (document.getElementById('prod_preview_ref')) document.getElementById('prod_preview_ref').textContent = 'PP-REF';
        if (document.getElementById('prod_preview_size_badge')) document.getElementById('prod_preview_size_badge').textContent = 'FREE';
        if (document.getElementById('prod_preview_title')) document.getElementById('prod_preview_title').textContent = 'Select Stitched Batch';
        if (document.getElementById('prod_preview_cat')) document.getElementById('prod_preview_cat').textContent = 'Apparel';
        if (document.getElementById('prod_preview_color')) document.getElementById('prod_preview_color').textContent = 'STANDARD';
        if (document.getElementById('prod_preview_size')) document.getElementById('prod_preview_size').textContent = 'FREE';
        if (document.getElementById('prod_preview_price')) document.getElementById('prod_preview_price').textContent = '₹0.00';
        if (document.getElementById('prod_preview_code_tag')) document.getElementById('prod_preview_code_tag').textContent = 'Select variant';
        const badgeEl = document.getElementById('prod_preview_badge');
        if (badgeEl) {
            badgeEl.textContent = 'IN-HOUSE STITCHED';
            badgeEl.className   = 'badge bg-warning-subtle text-warning border border-warning font-monospace';
        }
        renderQr('prod_qr_box', '');
    }
}

// Switch between Way 1 (batch) and Way 2 (variant)
function switchProdMode(mode) {
    const batchUi    = document.getElementById('prod_batch_ui');
    const variantUi  = document.getElementById('prod_variant_ui');
    const batchBtn   = document.getElementById('prod_mode_batch_btn');
    const variantBtn = document.getElementById('prod_mode_variant_btn');
    const hintText   = document.getElementById('prod_mode_hint_text');

    if (mode === 'batch') {
        batchUi.classList.remove('d-none');
        variantUi.classList.add('d-none');
        batchBtn.classList.replace('btn-outline-secondary', 'btn-warning');
        batchBtn.classList.add('text-dark');
        variantBtn.classList.replace('btn-warning', 'btn-outline-secondary');
        variantBtn.classList.remove('text-dark');
        if (hintText) hintText.textContent = 'Generate all variants of a batch at once (e.g. 70 labels across 7 sizes)';
    } else {
        variantUi.classList.remove('d-none');
        batchUi.classList.add('d-none');
        variantBtn.classList.replace('btn-outline-secondary', 'btn-warning');
        variantBtn.classList.add('text-dark');
        batchBtn.classList.replace('btn-warning', 'btn-outline-secondary');
        batchBtn.classList.remove('text-dark');
        if (hintText) hintText.textContent = 'Generate N labels for one specific size/color variant';
        updateProdPreview();
    }
}

function toggleLabeledBatchesVisibility() {
    const isHide = document.getElementById('toggleHideLabeledBatches')?.checked ?? true;
    const labeledOpts = document.querySelectorAll('.batch-opt-labeled');
    labeledOpts.forEach(opt => {
        opt.style.display = isHide ? 'none' : '';
    });
    // If the currently selected option was hidden, reset select
    const sel = document.getElementById('prod_batch_select');
    if (sel && sel.selectedIndex > 0) {
        const curOpt = sel.options[sel.selectedIndex];
        if (isHide && curOpt.classList.contains('batch-opt-labeled')) {
            sel.value = '';
            onBatchSelect();
        }
    }
}

// Called when user selects a batch in Way 1 dropdown
function onBatchSelect() {
    const sel = document.getElementById('prod_batch_select');
    if (!sel) return;
    const opt = sel.options[sel.selectedIndex];

    const printBtn    = document.getElementById('prod_batch_print_btn');
    const qcBtn       = document.getElementById('prod_batch_qc_btn');
    const inStockBtn  = document.getElementById('prod_batch_in_stock_btn');
    const hiddenBatch = document.getElementById('hidden_batch_id');
    const hiddenStock = document.getElementById('hidden_batch_stock_id');
    const summary     = document.getElementById('prod_batch_summary');
    const summaryText = document.getElementById('prod_batch_summary_text');
    const tableWrap   = document.getElementById('prod_batch_table_wrap');
    const tbody       = document.getElementById('prod_batch_variant_tbody');
    const noteEl      = document.getElementById('prod_batch_stock_note');

    if (!opt || !opt.value) {
        if (printBtn)   printBtn.disabled = true;
        if (qcBtn)      { qcBtn.classList.add('disabled'); qcBtn.classList.remove('d-none'); qcBtn.href = '#'; }
        if (inStockBtn) inStockBtn.classList.add('d-none');
        if (summary)    summary.classList.add('d-none');
        if (tableWrap)  tableWrap.classList.add('d-none');
        if (noteEl)     noteEl.textContent = '';
        return;
    }

    const batchId          = opt.value;
    const totalPcs         = opt.dataset.totalPcs || 0;
    const variantCount     = opt.dataset.variantCount || 0;
    const pendingCount     = parseInt(opt.dataset.pendingCount || 0, 10);
    const isAllInStock     = opt.dataset.isAllInStock === '1';
    const isLabelsGenerated = opt.dataset.labelsGenerated === '1';
    const printedAt        = opt.dataset.labelsPrintedAt || '';
    const batchNo          = opt.dataset.batchNo || opt.dataset.logNo || batchId;
    const program          = opt.dataset.program || '';
    const catalog          = opt.dataset.catalog || '';

    // Update hidden inputs
    if (hiddenBatch) hiddenBatch.value = batchId;
    if (hiddenStock) hiddenStock.value = 'batch_' + batchId;

    // Allow generating or re-opening labels anytime when user has Add permission
    const canAddLabels = Boolean(window.LABEL_GENERATION_CONFIG && window.LABEL_GENERATION_CONFIG.canAddLabels);
    if (!canAddLabels) {
        if (printBtn) {
            printBtn.disabled = true;
            printBtn.title = 'Label generation restricted (requires Create / Add permission)';
        }
    } else {
        if (printBtn) {
            printBtn.disabled = false;
            if (isLabelsGenerated) {
                printBtn.innerHTML = '<i class="bi bi-printer-fill me-1"></i> Re-Open / Print Labels';
                printBtn.title = 'Re-open and print labels for this batch';
            } else {
                printBtn.innerHTML = '<i class="bi bi-printer-fill me-1"></i> Generate All Labels';
                printBtn.title = 'Generate all variant labels for this batch';
            }
        }
    }

    // Toggle QC vs In Stock View button
    if (isAllInStock) {
        if (qcBtn)      qcBtn.classList.add('d-none');
        if (inStockBtn) inStockBtn.classList.remove('d-none');
    } else {
        if (qcBtn) {
            qcBtn.classList.remove('d-none');
            qcBtn.classList.remove('disabled');
            qcBtn.href = (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.qcCreateUrl : '/production/qc/create') + '?stitching_batch_id=' + encodeURIComponent(batchId);
            qcBtn.title = 'Inspect batch #' + batchNo + ' in Quality Control (QC)';
        }
        if (inStockBtn) inStockBtn.classList.add('d-none');
    }

    if (noteEl) {
        if (isLabelsGenerated) {
            noteEl.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i> Labels generated' + (printedAt ? ' on ' + printedAt : '') + '. You can re-open/reprint anytime or proceed to Quality Control (QC).</span>';
        } else {
            noteEl.textContent = isAllInStock
                ? '✓ All variants of this batch are already in stock.'
                : pendingCount + ' variant(s) pending inward out of ' + variantCount + ' total.';
        }
    }

    // Summary banner
    if (summary && summaryText) {
        if (isLabelsGenerated) {
            summary.className = 'alert alert-success py-2 px-3 mb-3 small d-flex align-items-center gap-2';
            summaryText.innerHTML = '<i class="bi bi-check-circle-fill text-success fs-5"></i> <div><strong>Batch #' + batchNo + '</strong> • ' + totalPcs + ' labels across ' + variantCount + ' variants' + (printedAt ? ' (Last printed: ' + printedAt + ')' : '') + '. Click <strong>Re-Open / Print Labels</strong> or <strong>Move to Quality Control (QC)</strong>.</div>';
        } else {
            summary.className = 'alert alert-warning py-2 px-3 mb-3 small';
            summaryText.textContent =
                'Batch #' + batchNo + ' • ' + program +
                ' • Will generate ' + totalPcs + ' labels across ' + variantCount + ' variants' +
                (catalog ? ' (' + catalog + ')' : '');
        }
        summary.classList.remove('d-none');
    }

    // Build variant preview table
    if (tableWrap && tbody) {
        tableWrap.classList.remove('d-none');
        tbody.innerHTML = '';
        let items = [];
        try { items = JSON.parse(opt.dataset.items || '[]'); } catch(e) {}
        items.forEach(function(item, idx) {
            const inStock = item.is_in_stock == 1 || item.is_in_stock === true;
            const size    = item.variant_size || item.size || 'Free';
            const color   = item.variant_color || item.color || '—';
            const sku     = item.product_code || '—';
            const pcs     = item.stitched_pieces || item.stitching_qty || 0;
            const statusHtml = inStock
                ? '<span class="badge bg-success-subtle text-success border border-success" style="font-size:0.68rem;"><i class="bi bi-check-circle-fill"></i> In Stock</span>'
                : (isLabelsGenerated 
                    ? '<span class="badge bg-info-subtle text-info border border-info" style="font-size:0.68rem;"><i class="bi bi-tag-fill"></i> Labeled</span>'
                    : '<span class="badge bg-warning-subtle text-warning border border-warning" style="font-size:0.68rem;"><i class="bi bi-clock-history"></i> Pending</span>');
            const itemId  = item.id || item.stitching_item_id || 0;
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td class="text-muted small">' + (idx+1) + '</td>' +
                '<td><span class="badge bg-secondary">' + size + '</span></td>' +
                '<td class="small">' + color + '</td>' +
                '<td class="small font-monospace">' + sku + '</td>' +
                '<td class="text-center"><span class="badge bg-success font-monospace">' + pcs + ' pcs</span></td>' +
                '<td class="text-center">' + statusHtml + '</td>' +
                '<td class="text-end pe-2 text-nowrap">' +
                    '<button type="button" class="btn btn-sm btn-outline-primary py-0 px-1.5 me-1 fw-semibold" style="font-size:0.72rem;" onclick="printSingleProductionVariant(' + itemId + ', 1)" title="Print 1 label for this variant"><i class="bi bi-printer me-1"></i>1</button>' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1.5" style="font-size:0.72rem;" onclick="selectProdItemAndSwitchMode(' + itemId + ')" title="Choose custom label copies (Way 2)"><i class="bi bi-sliders"></i></button>' +
                '</td>';
            tbody.appendChild(tr);
        });
    }
}

function printSingleProductionVariant(itemId, qty = 1) {
    if (!itemId) return;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.generateUrl : '/m/label_generation/generate');
    form.target = '_blank';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="${window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.csrfTokenHtml : ''}">
        <input type="hidden" name="label_type" value="production">
        <input type="hidden" name="item_id" value="${parseInt(itemId, 10)}">
        <input type="hidden" name="qty" value="${Math.max(1, parseInt(qty, 10) || 1)}">
    `;
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

// Way 1 form validation
function validateBatchSelect() {
    const sel = document.getElementById('prod_batch_select');
    if (!sel || !sel.value) {
        alert('Please choose a stitched production batch first.');
        return false;
    }
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.dataset.labelsGenerated === '1') {
        alert('Validation Alert: Labels have already been generated for this stitched production batch. Duplicate label generation is restricted. Please proceed to Move to Quality Control (QC).');
        return false;
    }
    return true;
}

// Way 1 stock form validation
function validateBatchStockSelect() {
    const sel = document.getElementById('prod_batch_select');
    if (!sel || !sel.value) {
        alert('Please choose a stitched production batch first.');
        return false;
    }
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.dataset.isAllInStock === '1') {
        alert('All variants of this batch are already in stock.');
        return false;
    }
    return true;
}

// Way 2: select a specific item and switch to variant mode
function selectProdItemAndSwitchMode(id) {
    switchProdMode('variant');
    const sel = document.getElementById('prod_item_select');
    if (!sel) return;
    sel.value = id;
    updateProdPreview();
    matchProdQty();
    sel.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

// Way 2: existing helpers
function selectProdItem(id) {
    switchProdMode('variant');
    const sel = document.getElementById('prod_item_select');
    if (!sel) return;
    sel.value = id;
    updateProdPreview();
    matchProdQty();
    sel.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function matchProdQty() {
    const sel = document.getElementById('prod_item_select');
    if (!sel) return;
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        const pcs = parseInt(opt.dataset.pcs || 24, 10);
        const qtyEl = document.getElementById('prod_qty');
        if (qtyEl) qtyEl.value = pcs > 0 ? pcs : 24;
    }
}

function submitProdToStock() {
    const select = document.getElementById('prod_item_select');
    if (!select || !select.value) {
        alert('Please choose a stitched production batch / item first.');
        return;
    }
    const opt = select.options[select.selectedIndex];
    if (opt && opt.dataset && (opt.dataset.inStock === '1' || opt.dataset.inward === 'completed')) {
        alert('This stitched production item has already been added to stock.');
        return;
    }
    const val     = select.value;
    const isProd  = val.startsWith('prod_');
    const cleanId = isProd ? val.replace('prod_', '') : val;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.addToStockUrl : '/m/label/add_to_stock');
    form.innerHTML =
        '<input type="hidden" name="csrf_token" value="' + (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.csrfTokenHtml : '') + '">' +
        '<input type="hidden" name="item_id" value="' + cleanId + '">' +
        '<input type="hidden" name="tab" value="production">';
    document.body.appendChild(form);
    form.submit();
}

// Toggle expand/collapse of variant detail rows in the right table
function toggleBatchRows(rowClass) {
    const rows = document.querySelectorAll('.' + rowClass);
    const icon = document.getElementById('icon_' + rowClass);
    let isHidden = false;
    rows.forEach(function(r) {
        if (r.classList.contains('d-none')) isHidden = true;
    });
    rows.forEach(function(r) {
        isHidden ? r.classList.remove('d-none') : r.classList.add('d-none');
    });
    if (icon) {
        icon.className = isHidden ? 'bi bi-chevron-up' : 'bi bi-chevron-down';
    }
}


function adjustCopies(inputId, delta) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const min = parseInt(input.min || '1', 10);
    const max = parseInt(input.max || '500', 10);
    const val = (input.value || '').trim();
    if (val === '') {
        input.value = String(delta > 0 ? min : min);
        return;
    }
    const current = parseInt(val, 10);
    input.value = String(Math.min(max, Math.max(min, current + delta)));
}

function submitFgToStock() {
    const select = document.getElementById('fg_item_select');
    if (!select || !select.value) {
        alert('Please select a finished goods item first.');
        return;
    }
    const opt = select.options[select.selectedIndex];
    if (opt && opt.dataset && (opt.dataset.inward === 'completed' || opt.dataset.inStock === '1')) {
        alert('This finished goods item has already been added to stock.');
        return;
    }
    const val = select.value;
    const isProd = val.startsWith('prod_');
    const cleanId = isProd ? val.replace('prod_', '') : val;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = (window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.addToStockUrl : '/m/label/add_to_stock');
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="${window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.csrfTokenHtml : ''}">
        <input type="hidden" name="item_id" value="${cleanId}">
        <input type="hidden" name="tab" value="${isProd ? 'production' : 'finished_goods'}">
    `;
    document.body.appendChild(form);
    form.submit();
}

// Client-side search filters for tables
function setupTableSearch(inputId, rowClass) {
    const input = document.getElementById(inputId);
    if (!input) return;
    input.addEventListener('input', function() {
        const q = (this.value || '').trim().toLowerCase();
        document.querySelectorAll('.' + rowClass).forEach(function(row) {
            const text = row.dataset.search || '';
            row.style.display = (!q || text.includes(q)) ? '' : 'none';
        });
    });
}

document.addEventListener('DOMContentLoaded', function() {
    setupTableSearch('search_rolls_table', 'roll-row');
    setupTableSearch('search_other_table', 'other-row');
    setupTableSearch('search_raw_table', 'raw-row');
    setupTableSearch('search_fg_table', 'fg-row');
    setupTableSearch('search_prod_table', 'prod-row');


    // Auto-select and attach listeners for fabric roll select
    const rollSel = document.getElementById('roll_item_select');
    if (rollSel) {
        rollSel.addEventListener('change', function() {
            updateRollPreview();
            matchRollQty();
        });
        const urlParams = new URLSearchParams(window.location.search);
        const urlItemId = urlParams.get('item_id');
        if (urlItemId) {
            rollSel.value = urlItemId;
        } else if (!rollSel.value && rollSel.options.length === 2 && rollSel.options[1].value) {
            rollSel.selectedIndex = 1;
        }
    }

    // Initialize previews
    updateRollPreview();
    if (rollSel && rollSel.value) {
        matchRollQty();
    }
    updateOtherPreview();
    updateFgPreview();
    updateProdPreview();

});

function escapeLabelHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
}

function viewLabelJob(jobId) {
    const modalEl = document.getElementById('viewLabelJobModal');
    const bodyEl = document.getElementById('viewLabelJobBody');
    if (!modalEl || !bodyEl) return;

    bodyEl.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading label job details...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    fetch((window.LABEL_GENERATION_CONFIG ? window.LABEL_GENERATION_CONFIG.jobViewUrl : '/m/label_generation/job/view') + '?id=' + encodeURIComponent(jobId), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(data => {
        if (!data || !data.success) {
            bodyEl.innerHTML = `<div class="alert alert-danger mb-0">${escapeLabelHtml((data && data.message) || 'Failed to load job.')}</div>`;
            return;
        }
        const job = data.job || {};
        const variants = Array.isArray(data.variants) ? data.variants : [];
        let varTable = '';
        if (variants.length > 0) {
            varTable = `
                <h6 class="fw-bold small text-uppercase text-muted mt-3 mb-2">Variant Breakdown (${variants.length})</h6>
                <div class="table-responsive border rounded">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light small"><tr><th>Variant</th><th>Size</th><th>Base ₹</th><th>Disc ₹</th><th>QR Code</th><th class="text-end">Qty</th></tr></thead>
                        <tbody>
                            ${variants.map(v => `
                                <tr>
                                    <td class="small fw-semibold">${escapeLabelHtml(v.variant_name || '-')}</td>
                                    <td class="small">${escapeLabelHtml(v.size || '-')}</td>
                                    <td class="small">₹${parseFloat(v.base_price || 0).toFixed(2)}</td>
                                    <td class="small text-success fw-semibold">₹${parseFloat(v.discount_price || 0).toFixed(2)}</td>
                                    <td class="small font-monospace text-primary">${escapeLabelHtml(v.qr_code || '-')}</td>
                                    <td class="small text-end fw-bold">${parseInt(v.stitching_qty || 0, 10)}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }
        bodyEl.innerHTML = `
            <div class="row g-3">
                <div class="col-md-4"><div class="p-2.5 rounded border bg-light"><div class="small text-muted">Batch / Item Code</div><div class="fw-bold font-monospace">${escapeLabelHtml(job.item_code || '-')}</div></div></div>
                <div class="col-md-4"><div class="p-2.5 rounded border bg-light"><div class="small text-muted">Total Copies</div><div class="fw-bold text-primary">${parseInt(job.qty || 0, 10)} Prints</div></div></div>
                <div class="col-md-4"><div class="p-2.5 rounded border"><div class="small text-muted">QR Reference</div><div class="font-monospace text-primary">${escapeLabelHtml(job.qr_payload || '-')}</div></div></div>
            </div>
            ${varTable}
        `;
    })
    .catch(() => {
        bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Network error while loading label job.</div>';
    });
}

function openEditLabelJobModal(button) {
    const modalEl = document.getElementById('editLabelJobModal');
    if (!modalEl || !button) return;
    document.getElementById('edit_job_id').value = button.dataset.jobId || '';
    document.getElementById('edit_job_title').value = button.dataset.title || '';
    document.getElementById('edit_job_code').value = button.dataset.code || '';
    document.getElementById('edit_job_qty').value = button.dataset.qty || '1';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function openDeleteLabelJobModal(button) {
    const modalEl = document.getElementById('deleteLabelJobModal');
    if (!modalEl || !button) return;
    document.getElementById('delete_job_id').value = button.dataset.jobId || '';
    document.getElementById('delete_job_label').textContent = '#' + (button.dataset.jobId || '') + ' (' + (button.dataset.title || '') + ')';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
