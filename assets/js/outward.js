// Catalog variants lookup for barcode/QR scanner
const availableVariants = (window.OUTWARD_CONFIG ? window.OUTWARD_CONFIG.availableVariants : []);
const isPosInvoiceTransfer = Boolean(window.OUTWARD_CONFIG && window.OUTWARD_CONFIG.isPosInvoiceTransfer);
const initialPosInvoiceItems = (window.OUTWARD_CONFIG ? window.OUTWARD_CONFIG.initialPosInvoiceItems : []);

// Scanned items dictionary: { variant_id: { variant_id, concern_id, name, sku, size, stock, qty } }
let scannedFgMap = {};
if (isPosInvoiceTransfer) {
    initialPosInvoiceItems.forEach(function(item) {
        const id = parseInt(item.variant_id, 10);
        scannedFgMap[id] = {
            variant_id: id,
            name: item.name,
            sku: item.product_code || 'SKU-' + id,
            size: item.size || 'Free',
            stock: 0,
            qty: parseFloat(item.qty)
        };
    });
}

function excludeSourceConcernFromDestination(destinationId, sourceConcernId) {
    const destination = document.getElementById(destinationId);
    if (!destination) return;
    const sourceId = parseInt(sourceConcernId || '0', 10);
    Array.from(destination.options).forEach(function(option) {
        if (!option.value) return;
        const sameConcern = parseInt(option.getAttribute('data-concern-id') || option.value, 10) === sourceId;
        option.disabled = sameConcern;
        option.hidden = sameConcern;
    });
    if (destination.value && parseInt(destination.value, 10) === sourceId) {
        destination.value = '';
    }
}

function getSelectedBatchOption() {
    const select = document.getElementById('dispatchBatchSelect');
    return select && select.value ? select.options[select.selectedIndex] : null;
}

function filterOutwardItemsByConcern(conId) {
    excludeSourceConcernFromDestination('dispatchConcernSelect', conId);
    const select = document.getElementById('dispatchBatchSelect');
    if (!select) {
        refreshFgStockAvailability();
        return;
    }
    const conIdStr = String(conId || '');
    Array.from(select.options).forEach((opt, idx) => {
        if (idx === 0) return;
        const c = opt.getAttribute('data-concern');
        if (!conIdStr || !c || String(c) === conIdStr) {
            opt.style.display = '';
        } else {
            opt.style.display = 'none';
        }
    });

    const currentOpt = select.options[select.selectedIndex];
    if (currentOpt && currentOpt.style.display === 'none') {
        select.value = '';
        document.getElementById('production_batch_id').value = '';
    }
    refreshFgStockAvailability();
    renderScannedTable();
}

function getSelectedFgConcernId() {
    const source = document.getElementById('sourceConcernSelect');
    return source ? parseInt(source.value || '0', 10) : 0;
}

function clearFgStockFilters() {
    ['fgFilterCategory', 'fgFilterSubcategory', 'fgFilterSubSubcategory', 'fgFilterProduct', 'fgFilterAttribute', 'fgFilterPrice'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    filterFgQuickSelectOptions();
}

function populateFgFilterDatalist(listId, values) {
    const dl = document.getElementById(listId);
    if (!dl) return;
    dl.innerHTML = '';
    Array.from(new Set(values.filter(v => String(v || '').trim() !== '')))
        .sort((a, b) => String(a).localeCompare(String(b), undefined, { numeric: true }))
        .forEach(val => {
            const opt = document.createElement('option');
            opt.value = val;
            dl.appendChild(opt);
        });
}

function filterFgQuickSelectOptions() {
    const concernId = getSelectedFgConcernId();
    const rows = Array.from(document.querySelectorAll('#fgAvailableStockTbody tr.fg-stock-row'));
    if (!rows.length) return;

    const qCat = (document.getElementById('fgFilterCategory')?.value || '').trim().toLowerCase();
    const qSub = (document.getElementById('fgFilterSubcategory')?.value || '').trim().toLowerCase();
    const qSsub = (document.getElementById('fgFilterSubSubcategory')?.value || '').trim().toLowerCase();
    const qProd = (document.getElementById('fgFilterProduct')?.value || '').trim().toLowerCase();
    const qAttr = (document.getElementById('fgFilterAttribute')?.value || '').trim().toLowerCase();
    const qPrice = (document.getElementById('fgFilterPrice')?.value || '').trim().toLowerCase();

    const cats = [], subs = [], ssubs = [], prods = [], attrs = [], prices = [];
    let visibleCount = 0;

    rows.forEach(row => {
        const matchesConcern = parseInt(row.dataset.concernId || '0', 10) === concernId;
        const hasStock = parseInt(row.dataset.stock || '0', 10) > 0;
        if (!matchesConcern || !hasStock) {
            row.style.display = 'none';
            return;
        }

        const oCat = row.dataset.category || '';
        const oSub = row.dataset.subcategory || '';
        const oSsub = row.dataset.subsubcategory || '';
        const oName = row.dataset.name || '';
        const oSku = row.dataset.sku || '';
        const oAttr = row.dataset.attributes || '';
        const oSize = row.dataset.size || '';
        const oPrice = row.dataset.price || '';

        if (oCat) cats.push(oCat);
        if (oSub && (!qCat || oCat.toLowerCase().includes(qCat))) subs.push(oSub);
        if (oSsub && (!qCat || oCat.toLowerCase().includes(qCat)) && (!qSub || oSub.toLowerCase().includes(qSub))) ssubs.push(oSsub);
        if (oName) prods.push(oName);
        if (oAttr) {
            oAttr.split(',').forEach(part => {
                const t = part.trim();
                if (t) attrs.push(t);
            });
        } else if (oSize) {
            attrs.push(oSize);
        }
        if (oPrice) prices.push(oPrice);

        const matchCat = !qCat || oCat.toLowerCase().includes(qCat);
        const matchSub = !qSub || oSub.toLowerCase().includes(qSub);
        const matchSsub = !qSsub || oSsub.toLowerCase().includes(qSsub);
        const matchProd = !qProd || oName.toLowerCase().includes(qProd) || oSku.toLowerCase().includes(qProd);
        const matchAttr = !qAttr || oAttr.toLowerCase().includes(qAttr) || oSize.toLowerCase().includes(qAttr);
        const matchPrice = !qPrice || oPrice.toLowerCase().includes(qPrice);

        const isVisible = matchCat && matchSub && matchSsub && matchProd && matchAttr && matchPrice;
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleCount++;
    });

    populateFgFilterDatalist('fgFilterCategoryList', cats);
    populateFgFilterDatalist('fgFilterSubcategoryList', subs);
    populateFgFilterDatalist('fgFilterSubSubcategoryList', ssubs);
    populateFgFilterDatalist('fgFilterProductList', prods);
    populateFgFilterDatalist('fgFilterAttributeList', attrs);
    populateFgFilterDatalist('fgFilterPriceList', prices);

    const matchBadge = document.getElementById('fgAvailableMatchCount');
    if (matchBadge) {
        matchBadge.textContent = `${visibleCount} ${visibleCount === 1 ? 'item' : 'items'}`;
    }
    const emptyRow = document.getElementById('fgAvailableEmptyRow');
    if (emptyRow) {
        emptyRow.style.display = visibleCount === 0 ? '' : 'none';
    }
    syncAvailableStockCheckboxes();
}

function syncAvailableStockCheckboxes() {
    const rows = Array.from(document.querySelectorAll('#fgAvailableStockTbody tr.fg-stock-row'));
    let visibleCount = 0;
    let checkedVisibleCount = 0;
    rows.forEach(row => {
        const vid = parseInt(row.dataset.variantId || '0', 10);
        const cb = row.querySelector('.fg-stock-row-check');
        if (!cb) return;
        cb.checked = Boolean(scannedFgMap[vid]);
        if (row.style.display !== 'none') {
            visibleCount++;
            if (cb.checked) checkedVisibleCount++;
        }
    });
    const selectAllCb = document.getElementById('fgStockSelectAll');
    if (selectAllCb) {
        selectAllCb.checked = visibleCount > 0 && checkedVisibleCount === visibleCount;
        selectAllCb.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < visibleCount;
    }
}

function onFgStockCheckboxChange(cb) {
    const vId = parseInt(cb.value || '0', 10);
    if (!vId) return;
    if (cb.checked) {
        const selectedConcernId = getSelectedFgConcernId();
        const match = availableVariants.find(v =>
            parseInt(v.id, 10) === vId &&
            parseInt(v.concern_id, 10) === selectedConcernId
        );
        if (!match) {
            cb.checked = false;
            return;
        }
        if (!scannedFgMap[vId]) {
            addScannedVariant(match);
        }
    } else {
        delete scannedFgMap[vId];
        renderScannedTable();
    }
}

function toggleAllVisibleFgStocks(checked) {
    const selectedConcernId = getSelectedFgConcernId();
    document.querySelectorAll('#fgAvailableStockTbody tr.fg-stock-row').forEach(row => {
        if (row.style.display === 'none') return;
        const vId = parseInt(row.dataset.variantId || '0', 10);
        const cb = row.querySelector('.fg-stock-row-check');
        if (!vId || !cb) return;
        if (checked) {
            if (!scannedFgMap[vId]) {
                const match = availableVariants.find(v =>
                    parseInt(v.id, 10) === vId &&
                    parseInt(v.concern_id, 10) === selectedConcernId
                );
                if (match) {
                    const stock = parseInt(match.stock_qty || 0, 10);
                    if (stock > 0) {
                        scannedFgMap[vId] = {
                            variant_id: vId,
                            concern_id: parseInt(match.concern_id, 10),
                            name: match.name,
                            product_code: formatFullVariantCode(match.product_code, match.id),
                            size: match.size || 'Free',
                            stock: stock,
                            qty: 1
                        };
                    }
                }
            }
        } else {
            delete scannedFgMap[vId];
        }
    });
    renderScannedTable();
}

function openOutwardStocksModal() {
    filterFgQuickSelectOptions();
    const stocksEl = document.getElementById('modalOutwardAvailableStocks');
    if (stocksEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(stocksEl).show();
    }
}

document.getElementById('modalOutwardAvailableStocks')?.addEventListener('hidden.bs.modal', function() {
    const outwardEl = document.getElementById('modalNewOutward');
    if (outwardEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(outwardEl).show();
    }
});

function refreshFgStockAvailability() {
    filterFgQuickSelectOptions();

    let removedItems = 0;
    let adjustedItems = 0;
    if (!isPosInvoiceTransfer) {
        Object.keys(scannedFgMap).forEach(id => {
            const item = scannedFgMap[id];
            const variant = availableVariants.find(v => parseInt(v.id, 10) === item.variant_id);
            if (!variant || parseInt(variant.concern_id, 10) !== concernId || parseInt(variant.stock_qty || 0, 10) <= 0) {
                delete scannedFgMap[id];
                removedItems++;
                return;
            }

            item.stock = parseInt(variant.stock_qty, 10);
            if (item.qty > item.stock) {
                item.qty = item.stock;
                adjustedItems++;
            }
        });
    }
    renderScannedTable();
    if (removedItems || adjustedItems) {
        const changes = [];
        if (removedItems) changes.push(`${removedItems} unavailable item${removedItems === 1 ? '' : 's'} removed`);
        if (adjustedItems) changes.push(`${adjustedItems} item ${adjustedItems === 1 ? 'quantity was' : 'quantities were'} reduced to available stock`);
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i> ${changes.join('; ')} for the selected concern.</span>`;
    }
}

function processOutwardScan(scannedCode) {
    const input = document.getElementById('outwardScanInput');
    const feedback = document.getElementById('outwardScanFeedback');
    const batchSelect = document.getElementById('dispatchBatchSelect');
    if (!input || !feedback || !batchSelect) return;
    const code = String(scannedCode || input.value || '').trim();
    if (!code) {
        feedback.innerHTML = '<span class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i> Scan or enter a batch label, barcode, or Product Code.</span>';
        playScannerBeep('error');
        return;
    }

    const normalizedCode = code.toUpperCase();
    const selectedConcernId = getSelectedFgConcernId();
    const batchMatches = Array.from(batchSelect.options).slice(1).filter(function(option) {
        const sameConcern = parseInt(option.getAttribute('data-concern') || '0', 10) === selectedConcernId;
        const codeMatches = [option.getAttribute('data-batch-no'), option.getAttribute('data-qc-no')]
            .some(function(batchCode) {
                return String(batchCode || '').trim().toUpperCase() === normalizedCode;
            });
        return sameConcern && codeMatches;
    });

    if (batchMatches.length > 1) {
        feedback.innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i> This QC number matches multiple batches; scan the unique batch number.</span>';
        playScannerBeep('error');
        input.select();
        return;
    }
    if (batchMatches.length === 1) {
        const batch = batchMatches[0];
        const existing = getSelectedBatchOption();
        if (existing && existing.value !== batch.value) {
            feedback.innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i> One production batch is allowed per outward manifest. Clear the selected batch before scanning another.</span>';
            playScannerBeep('error');
            input.select();
            return;
        }
        batchSelect.value = batch.value;
        document.getElementById('production_batch_id').value = batch.value;
        feedback.innerHTML = `<span class="text-success"><i class="bi bi-check-circle me-1"></i> Production batch ${batch.getAttribute('data-batch-no')} added (${batch.getAttribute('data-available-qty')} good pcs available).</span>`;
        playScannerBeep('success');
        input.value = '';
        renderScannedTable();
        input.focus();
        return;
    }

    processFinishedGoodScan(code);
}

function openNewDispatchModal() {
    new bootstrap.Modal(document.getElementById('modalAddOutward')).show();
    if (!isPosInvoiceTransfer) {
        setTimeout(() => {
            const input = document.getElementById('outwardScanInput');
            if (input) input.focus();
        }, 150);
    }
}

// Web Audio API beep sound for realistic barcode scanner feedback
function playScannerBeep(type = 'success') {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.connect(gain);
        gain.connect(audioCtx.destination);

        if (type === 'success') {
            osc.frequency.setValueAtTime(1400, audioCtx.currentTime); // crisp high beep
            gain.gain.setValueAtTime(0.12, audioCtx.currentTime);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.09);
        } else {
            osc.frequency.setValueAtTime(350, audioCtx.currentTime); // low buzz
            gain.gain.setValueAtTime(0.15, audioCtx.currentTime);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.2);
        }
    } catch (e) {
        // AudioContext not allowed or unsupported
    }
}

function processFinishedGoodScan(code) {
    const input = document.getElementById('outwardScanInput');
    const feedback = document.getElementById('outwardScanFeedback');
    const lowerCode = String(code || '').trim().toLowerCase();
    const selectedConcernId = getSelectedFgConcernId();

    const matchesVariantCode = (v) => (
        (v.product_code && v.product_code.toLowerCase() === lowerCode) ||
        (v.qr_code && v.qr_code.toLowerCase() === lowerCode) ||
        String(v.id) === lowerCode
    );
    const matchesVariantName = (v) => (
        v.name && v.name.toLowerCase().includes(lowerCode)
    );

    const match =
        availableVariants.find(v =>
            parseInt(v.concern_id, 10) === selectedConcernId &&
            parseInt(v.stock_qty || 0, 10) > 0 &&
            matchesVariantCode(v)
        ) ||
        availableVariants.find(v =>
            parseInt(v.concern_id, 10) === selectedConcernId &&
            parseInt(v.stock_qty || 0, 10) > 0 &&
            matchesVariantName(v)
        );

    if (match) {
        if (!addScannedVariant(match)) return;
        feedback.innerHTML = `<span class="text-success fw-bold"><i class="bi bi-check-circle-fill me-1"></i> Added finished good: ${match.name} (${match.product_code}), +1 piece.</span>`;
        playScannerBeep('success');
        input.value = '';
        input.focus();
    } else {
        const otherConcernMatch = availableVariants.find(v =>
            parseInt(v.concern_id, 10) !== selectedConcernId &&
            matchesVariantCode(v)
        );
        if (otherConcernMatch) {
            feedback.innerHTML = `<span class="text-danger fw-semibold"><i class="bi bi-shield-exclamation me-1"></i> This product belongs to another concern and cannot be scanned here.</span>`;
        } else {
            feedback.innerHTML = `<span class="text-danger fw-semibold"><i class="bi bi-x-circle me-1"></i> No available QC-passed batch or finished good matched '${code}' in the selected concern.</span>`;
        }
        playScannerBeep('error');
        input.select();
    }
}

function formatFullVariantCode(rawCode, id) {
    const clean = String(rawCode || '').trim();
    if (/^\d+$/.test(clean)) {
        return 'GRMV' + clean.padStart(3, '0');
    }
    return clean || ('GRMV' + String(id).padStart(3, '0'));
}

function quickAddFromSelect(select) {
    const opt = select.options[select.selectedIndex];
    if (!opt || !opt.value) return;

    const vId = parseInt(opt.value);
    const selectedConcernId = getSelectedFgConcernId();
    const match = availableVariants.find(v =>
        parseInt(v.id, 10) === vId &&
        parseInt(v.concern_id, 10) === selectedConcernId
    );
    if (!match) {
        document.getElementById('outwardScanFeedback').innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-shield-exclamation me-1"></i> Only products from the selected concern can be added.</span>';
        playScannerBeep('error');
        select.value = '';
        return;
    }
    if (match) {
        if (!addScannedVariant(match)) {
            select.value = '';
            return;
        }
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-success"><i class="bi bi-check-circle me-1"></i> Added: ${match.name} (${formatFullVariantCode(match.product_code, match.id)}).</span>`;
        playScannerBeep('success');
    }
    select.value = '';
}

function addScannedVariant(v) {
    const id = parseInt(v.id);
    const stock = parseInt(v.stock_qty || 0, 10);
    if (parseInt(v.concern_id, 10) !== getSelectedFgConcernId() || stock <= 0) {
        document.getElementById('outwardScanFeedback').innerHTML = '<span class="text-danger"><i class="bi bi-x-circle me-1"></i> This item has no available good stock in the selected concern.</span>';
        playScannerBeep('error');
        return false;
    }
    if (scannedFgMap[id] && scannedFgMap[id].qty >= stock) {
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-danger"><i class="bi bi-x-circle me-1"></i> Cannot add more; only ${stock} pcs are available.</span>`;
        playScannerBeep('error');
        return false;
    }
    if (!scannedFgMap[id]) {
        scannedFgMap[id] = {
            variant_id: id,
            concern_id: parseInt(v.concern_id, 10),
            name: v.name,
            sku: formatFullVariantCode(v.product_code, id),
            size: v.size || 'Free',
            stock: parseInt(v.stock_qty || 0),
            qty: 1
        };
    } else {
        scannedFgMap[id].qty += 1;
    }
    renderScannedTable();
    return true;
}

function updateScannedQty(id, delta) {
    if (!scannedFgMap[id]) return;
    const item = scannedFgMap[id];
    if (delta > 0 && (item.stock <= 0 || item.qty + delta > item.stock)) {
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-danger"><i class="bi bi-x-circle me-1"></i> Quantity cannot exceed ${item.stock} available pcs.</span>`;
        playScannerBeep('error');
        return;
    }
    item.qty += delta;
    if (scannedFgMap[id].qty <= 0) {
        delete scannedFgMap[id];
    }
    renderScannedTable();
}

function setScannedQtyManual(id, input) {
    const val = parseInt(input.value) || 0;
    if (val <= 0) {
        delete scannedFgMap[id];
    } else if (val > scannedFgMap[id].stock) {
        scannedFgMap[id].qty = Math.max(1, scannedFgMap[id].stock);
        document.getElementById('outwardScanFeedback').innerHTML = `<span class="text-danger"><i class="bi bi-x-circle me-1"></i> Quantity was limited to ${scannedFgMap[id].stock} available pcs.</span>`;
        playScannerBeep('error');
    } else {
        scannedFgMap[id].qty = val;
    }
    renderScannedTable();
}

function removeScannedItem(id) {
    delete scannedFgMap[id];
    renderScannedTable();
}

function clearSelectedBatch() {
    const batchSelect = document.getElementById('dispatchBatchSelect');
    if (batchSelect) batchSelect.value = '';
    document.getElementById('production_batch_id').value = '';
    renderScannedTable();
}

function clearAllScanned() {
    scannedFgMap = {};
    clearSelectedBatch();
    renderScannedTable();
    document.getElementById('outwardScanFeedback').innerHTML = '<span class="text-muted"><i class="bi bi-info-circle me-1"></i> Scanned items cleared.</span>';
}

function renderScannedTable() {
    const tbody = document.getElementById('fgScannedTbody');
    const items = Object.values(scannedFgMap);
    const batch = getSelectedBatchOption();
    const countBadge = document.getElementById('fgItemsCount');
    const pcsBadge = document.getElementById('fgTotalPcsBadge');
    const jsonInput = document.getElementById('scanned_items_json');

    countBadge.innerText = items.length + (batch ? 1 : 0);

    let totalPcs = batch ? parseFloat(batch.getAttribute('data-available-qty') || '0') : 0;
    items.forEach(it => { totalPcs += it.qty; });
    pcsBadge.innerText = totalPcs + ' pcs';

    jsonInput.value = JSON.stringify(items);
    syncAvailableStockCheckboxes();

    if (items.length === 0 && !batch) {
        tbody.innerHTML = `
            <tr id="emptyFgRow">
                <td colspan="5" class="text-center py-4 text-muted small">
                    <i class="bi bi-upc-scan fs-3 d-block text-secondary opacity-50 mb-1"></i>
                    Scan a production batch or finished-good product to add it here.
                </td>
            </tr>
        `;
        return;
    }

    let html = '';
    if (batch) {
        const batchNo = batch.getAttribute('data-batch-no') || batch.textContent.trim();
        const qcNo = batch.getAttribute('data-qc-no') || '-';
        const batchQty = parseFloat(batch.getAttribute('data-available-qty') || '0');
        html += `
            <tr>
                <td class="ps-3 py-2">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Production batch</span>
                </td>
                <td class="font-monospace fw-semibold">${batchNo}<small class="d-block text-muted fw-normal">QC ${qcNo}</small></td>
                <td><span class="badge bg-light text-dark border">Multiple</span></td>
                <td><span class="badge bg-success-subtle text-success border border-success-subtle">Available: ${batchQty} pcs</span></td>
                <td><span class="fw-bold font-monospace">${batchQty}</span></td>
                <td class="text-end pe-3">
                    <button type="button" class="btn btn-sm btn-outline-danger p-1" onclick="clearSelectedBatch()" title="Remove batch"><i class="bi bi-trash"></i></button>
                </td>
            </tr>
        `;
    }
    items.forEach((it, idx) => {
        const isOverStock = it.stock <= 0 || it.qty > it.stock;
        const stockLabel = isPosInvoiceTransfer
            ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">POS invoice</span>'
            : `<span class="badge ${isOverStock ? 'bg-danger' : 'bg-success-subtle text-success border border-success-subtle'}">Available: ${it.stock} pcs</span>`;
        const quantityControl = isPosInvoiceTransfer
            ? `<span class="fw-bold font-monospace">${it.qty}</span>`
            : `<div class="input-group input-group-sm" style="width: 120px;">
                    <button class="btn btn-outline-secondary px-2" type="button" onclick="updateScannedQty(${it.variant_id}, -1)">-</button>
                    <input type="number" class="form-control text-center px-1 font-monospace fw-bold" value="${it.qty}" min="1" max="${it.stock}" onchange="setScannedQtyManual(${it.variant_id}, this)">
                    <button class="btn btn-outline-secondary px-2" type="button" onclick="updateScannedQty(${it.variant_id}, 1)" ${it.stock <= 0 || it.qty >= it.stock ? 'disabled' : ''}>+</button>
                </div>`;
        const removeAction = isPosInvoiceTransfer
            ? '<span class="text-muted">-</span>'
            : `<button type="button" class="btn btn-sm btn-outline-danger p-1" onclick="removeScannedItem(${it.variant_id})" title="Remove"><i class="bi bi-trash"></i></button>`;
        html += `
            <tr>
                <td class="ps-3 py-2">
                    <div class="fw-semibold text-dark">${it.name}</div>
                </td>
                <td><span class="font-monospace fw-semibold text-primary">${it.sku}</span></td>
                <td><span class="badge bg-light text-dark border">${it.size}</span></td>
                <td>${stockLabel}</td>
                <td>${quantityControl}</td>
                <td class="text-end pe-3">${removeAction}</td>
            </tr>
        `;
    });
    tbody.innerHTML = html;
}

document.addEventListener('DOMContentLoaded', function() {
    const scanInput = document.getElementById('outwardScanInput');
    const scanButton = document.getElementById('outwardScanButton');
    if (scanButton) scanButton.addEventListener('click', function() { processOutwardScan(); });
    if (scanInput) {
        scanInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                processOutwardScan();
            }
        });
    }

    const sourceConcernSelect = document.getElementById('sourceConcernSelect');
    if (sourceConcernSelect) {
        sourceConcernSelect.addEventListener('change', function() {
            filterOutwardItemsByConcern(sourceConcernSelect.value);
        });
        filterOutwardItemsByConcern(sourceConcernSelect.value);
    }

    const form = document.getElementById('formAddOutward');
    if (form) {
        renderScannedTable();
        form.addEventListener('submit', function(e) {
            const driverContactInput = document.getElementById('add_driver_contact');
            if (driverContactInput && !validateOutwardDriverContact(driverContactInput)) {
                e.preventDefault();
                driverContactInput.focus();
                return false;
            }
            const batch = getSelectedBatchOption();
            const items = Object.values(scannedFgMap);
            if (!batch && items.length === 0) {
                e.preventDefault();
                alert('Scan a production batch or add at least one finished-good product before dispatching.');
                return false;
            }
            if (isPosInvoiceTransfer && batch) {
                e.preventDefault();
                alert('POS invoice handoff cannot include a production batch.');
                return false;
            }
            if (!isPosInvoiceTransfer && items.some(item =>
                item.concern_id !== getSelectedFgConcernId() ||
                item.stock <= 0 ||
                item.qty > item.stock
            )) {
                e.preventDefault();
                alert('One or more finished-good quantities exceed the available good stock.');
                return false;
            }
        });
    }

    if (isPosInvoiceTransfer) {
        openNewDispatchModal();
    }
});

function validateOutwardDriverContact(input) {
    if (!input) return true;
    const digits = String(input.value || '').replace(/\D+/g, '').slice(0, 10);
    if (input.value !== digits) {
        input.value = digits;
    }
    if (digits === '') {
        input.classList.remove('is-invalid', 'is-valid');
        input.setCustomValidity('');
        return true;
    }
    const isValid = /^[6-9]\d{9}$/.test(digits);
    input.classList.toggle('is-invalid', !isValid);
    input.classList.toggle('is-valid', isValid);
    input.setCustomValidity(isValid ? '' : 'Enter a valid 10-digit mobile number (starting with 6–9).');
    return isValid;
}

function openEditOutwardModal(o) {
    if (!o) return;
    document.getElementById('edit_outward_id').value = o.id || '';
    document.getElementById('edit_outward_no').value = o.outward_no || '';
    document.getElementById('edit_vehicle_number').value = o.display_vehicle || o.vehicle_number || '';
    document.getElementById('edit_total_boxes').value = o.cartons_count || o.total_boxes || 1;
    document.getElementById('edit_driver_name').value = o.driver_name || '';
    document.getElementById('edit_driver_contact').value = o.driver_contact || '';
    document.getElementById('edit_warehouse_name').value = o.display_warehouse_name || o.warehouse_name || '';
    if (document.getElementById('edit_transporter_name')) {
        document.getElementById('edit_transporter_name').value = o.transporter_name || '';
    }
    if (document.getElementById('edit_notes')) {
        document.getElementById('edit_notes').value = o.notes || '';
    }
    const editCon = document.getElementById('edit_destination_concern_id');
    if (editCon) {
        excludeSourceConcernFromDestination('edit_destination_concern_id', o.concern_id);
        const destinationId = Number(o.destination_concern_id || 0);
        editCon.value = destinationId === Number(o.concern_id) ? '' : String(destinationId || '');
    }
    const statusSelect = document.getElementById('edit_status');
    const rawStatus = (o.status || 'DISPATCHED').trim().toUpperCase();
    if (statusSelect) {
        let matched = false;
        Array.from(statusSelect.options).forEach(function(opt) {
            if (opt.value.toUpperCase() === rawStatus) {
                statusSelect.value = opt.value;
                matched = true;
            }
        });
        if (!matched) {
            const newOpt = document.createElement('option');
            newOpt.value = rawStatus;
            newOpt.textContent = '✔ ' + rawStatus;
            statusSelect.appendChild(newOpt);
            statusSelect.value = rawStatus;
        }
    }

    new bootstrap.Modal(document.getElementById('modalEditOutward')).show();
}

function printOutwardA4(id, concernId) {
    const concernScope = concernId ? '?concern_id=' + encodeURIComponent(concernId) : '';
    fetch((window.OUTWARD_CONFIG ? window.OUTWARD_CONFIG.traceabilityUrl : '/m/outward/traceability/') + id + concernScope)
        .then(res => res.json())
        .then(data => {
            if (!data.success) {
                alert(data.error || 'Failed to load outward details for printing.');
                return;
            }
            const isAssetTransfer = data.is_asset_transfer === true || data.is_asset_transfer === 1;
            const assetItems = Array.isArray(data.asset_items) ? data.asset_items : [];
            const items = isAssetTransfer
                ? assetItems
                : (Array.isArray(data.items) ? data.items : []);
            let totalQty = 0;
            let totalAmt = 0;
            let rowsHtml = '';
            let tableHeadersHtml = '';
            let tableFooterHtml = '';
            if (isAssetTransfer) {
                const escapePrintHtml = function(value) {
                    return String(value == null ? '' : value).replace(/[&<>"']/g, function(char) {
                        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char];
                    });
                };
                rowsHtml = assetItems.map((item, index) => {
                    const qty = Math.max(1, parseInt(item.qty || 1, 10));
                    totalQty += qty;
                    return `<tr>
                        <td style="text-align:center;">${index + 1}</td>
                        <td style="font-family:monospace;">${escapePrintHtml(item.unit_code || item.asset_code || '-')}</td>
                        <td style="font-family:monospace;">${escapePrintHtml(item.asset_code || '-')}</td>
                        <td><strong>${escapePrintHtml(item.asset_name || '-')}</strong></td>
                        <td>${escapePrintHtml(item.category || 'General')}</td>
                        <td>${escapePrintHtml(item.location || '-')}</td>
                        <td style="text-align:right;font-weight:700;">${qty}</td>
                    </tr>`;
                }).join('');
                tableHeadersHtml = '<tr><th>#</th><th>Unit Label Code</th><th>Asset Code</th><th>Asset Name</th><th>Category</th><th>Location</th><th style="text-align:right;">Qty</th></tr>';
                tableFooterHtml = `<tr><th colspan="6" style="text-align:right;">TOTAL ASSETS</th><th style="text-align:right;">${totalQty}</th></tr>`;
            } else {
                rowsHtml = items.map((it, idx) => {
                    const qty = parseInt(it.qty || 0, 10);
                    const price = parseFloat(it.price || it.unit_price || 0);
                    const lineTotal = qty * price;
                    totalQty += qty;
                    totalAmt += lineTotal;
                    const rawCode = String(it.product_code || '').trim();
                    const variantCode = /^\d+$/.test(rawCode)
                        ? 'GRMV' + rawCode.padStart(3, '0')
                        : (rawCode || (it.variant_id ? 'GRMV' + String(it.variant_id).padStart(3, '0') : '-'));
                    const hierarchy = it.hierarchy_path || [it.category_name, it.subcategory_name].filter(Boolean).join(' › ');
                    const weightText = parseFloat(it.weight || 0) > 0 ? `<div style="font-size:10px;color:#666;">Wt: ${parseFloat(it.weight)} ${it.weight_unit || 'kg'}</div>` : '';
                    return `<tr>
                        <td style="text-align:center;">${idx + 1}</td>
                        <td><strong>${it.variant_name || '-'}</strong>${hierarchy ? `<div style="font-size:11px;color:#555;">${hierarchy}</div>` : ''}${it.style_code ? `<div style="font-size:10px;color:#666;">Style: ${it.style_code}</div>` : ''}</td>
                        <td style="font-family:monospace;">${variantCode}</td>
                        <td>${it.size || '-'}${it.color ? ' / ' + it.color : ''}${weightText}</td>
                        <td>${it.hsn_code || '-'}${it.gst_rate ? ` (${parseFloat(it.gst_rate)}%)` : ''}</td>
                        <td style="text-align:right;">₹${price.toFixed(2)}</td>
                        <td style="text-align:right;font-weight:700;">${qty} pcs</td>
                        <td style="text-align:right;font-weight:700;">₹${lineTotal.toFixed(2)}</td>
                    </tr>`;
                }).join('');
                tableHeadersHtml = '<tr><th>#</th><th>Product &amp; Catalog</th><th>Variant ID</th><th>Size / Color</th><th>HSN / GST</th><th style="text-align:right;">Price</th><th style="text-align:right;">Qty</th><th style="text-align:right;">Amount</th></tr>';
                tableFooterHtml = `<tr><th colspan="6" style="text-align:right;">TOTAL</th><th style="text-align:right;">${totalQty} pcs</th><th style="text-align:right;">₹${totalAmt.toFixed(2)}</th></tr>`;
            }

            const w = window.open('', '_blank', 'width=900,height=700');
            if (!w) { alert('Please allow pop-ups to print A4 outward sheet.'); return; }
            w.document.write(`<!DOCTYPE html><html><head><title>Outward Dispatch ${data.outward_no || ''}</title>
                <style>
                    @page { size: A4; margin: 12mm; }
                    body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 0; }
                    .hdr { display: flex; justify-content: space-between; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 12px; }
                    .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px; font-size: 12px; }
                    .box { border: 1px solid #ccc; padding: 8px 10px; border-radius: 4px; line-height: 1.5; }
                    table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
                    th, td { border: 1px solid #ccc; padding: 6px 8px; vertical-align: top; }
                    th { background: #f3f4f6; text-align: left; font-size: 11px; text-transform: uppercase; }
                    .signs { display: flex; justify-content: space-between; margin-top: 40px; font-size: 11px; }
                    .sign-line { border-top: 1px solid #333; width: 180px; text-align: center; padding-top: 4px; }
                </style></head><body>
                <div class="hdr">
                    <div>
                        <h2 style="margin:0;">OUTWARD DISPATCH CHALLAN</h2>
                        <div style="font-weight:600;">${data.source_concern || '-'}</div>
                        <div style="font-size:11px;color:#555;">Unit: ${data.production_unit || '-'} &bull; Batch: ${data.batch_no || '-'}</div>
                    </div>
                    <div style="text-align:right;line-height:1.5;">
                        <strong>Outward No:</strong> ${data.outward_no || '-'}<br>
                        <strong>Date:</strong> ${data.dispatched_at || '-'}<br>
                        <strong>Status:</strong> ${(data.status || 'DISPATCHED').toUpperCase()}
                    </div>
                </div>
                <div class="meta">
                    <div class="box">
                        <strong>Dispatched From:</strong><br>
                        ${data.source_concern || '-'}<br>
                        <span style="color:#555;">Dispatched By: ${data.dispatched_by || '-'}</span>
                    </div>
                    <div class="box">
                        <strong>Destination &amp; Transport:</strong><br>
                        <strong>${data.destination || '-'}</strong><br>
                        Vehicle: ${data.vehicle_number || '-'} &bull; Driver: ${data.driver_name || '-'} (${data.driver_contact || '-'})
                    </div>
                </div>
                <table>
                    <thead>${tableHeadersHtml}</thead>
                    <tbody>${rowsHtml || `<tr><td colspan="${isAssetTransfer ? 7 : 8}" style="text-align:center;">${isAssetTransfer ? 'No assets' : 'No items'}</td></tr>`}</tbody>
                    <tfoot>${tableFooterHtml}</tfoot>
                </table>
                <div class="signs">
                    <div class="sign-line">Prepared By</div>
                    <div class="sign-line">Dispatched / Driver</div>
                    <div class="sign-line">Received By</div>
                </div>
                <script>window.onload = function() { window.print(); };<\/script>
            </body></html>`);
            w.document.close();
        })
        .catch(() => alert('Failed to load outward details for printing.'));
}

function openTraceabilityModal(outwardNo, id, concernId) {
    document.getElementById('traceBody').innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-primary" role="status"></div>
            <div class="small text-muted mt-2">Loading traceability timeline for ${outwardNo}...</div>
        </div>
    `;
    new bootstrap.Modal(document.getElementById('modalTraceability')).show();

    const concernScope = concernId ? '?concern_id=' + encodeURIComponent(concernId) : '';
    fetch((window.OUTWARD_CONFIG ? window.OUTWARD_CONFIG.traceabilityUrl : '/m/outward/traceability/') + id + concernScope)
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (!data.success) {
                document.getElementById('traceBody').innerHTML = '<div class="alert alert-danger">' + (data.error || 'Failed to load') + '</div>';
                return;
            }

            let itemsHtml = '';
            if (data.items && data.items.length > 0) {
                itemsHtml = `
                    <div class="mt-2">
                        <div class="fw-bold text-dark text-uppercase small mb-1" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                            <i class="bi bi-box-seam text-primary me-1"></i>Itemized Product Details (${data.items.length})
                        </div>
                        <div class="table-responsive border rounded-3 bg-white">
                            <table class="table table-sm table-bordered table-hover align-middle mb-0 trace-compact-table trace-items-table">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width: 32px;">#</th>
                                        <th>Product Details</th>
                                        <th>Variant ID</th>
                                        <th class="text-center">Size</th>
                                        <th class="text-center">Color</th>
                                        <th>Specs / Weight</th>
                                        <th class="text-center">HSN</th>
                                        <th class="text-center">GST</th>
                                        <th class="text-end">Price</th>
                                        <th class="text-end">MRP</th>
                                        <th class="text-end">Cost</th>
                                        <th class="text-end">Dispatched Qty</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${data.items.map((it, idx) => {
                                        const hierarchy = it.hierarchy_path || [it.category_name, it.subcategory_name].filter(Boolean).join(' › ');
                                        const extraAttrs = Object.entries(it.custom_attributes || {}).map(([k, v]) => `<span class="badge bg-light text-dark border me-1">${k}: ${v}</span>`).join('');
                                        const weightInfo = parseFloat(it.weight || 0) > 0 ? `${parseFloat(it.weight)} ${it.weight_unit || 'kg'}` : '';
                                        const specsText = [extraAttrs, weightInfo ? `<span class="text-muted">Wt: ${weightInfo}</span>` : ''].filter(Boolean).join(' ');
                                        const hsnInfo = it.hsn_code ? `<span class="font-monospace fw-semibold">${it.hsn_code}</span>` : '<span class="text-muted">—</span>';
                                        const gstInfo = (it.gst_rate !== null && it.gst_rate !== undefined && it.gst_rate !== '') ? `${parseFloat(it.gst_rate)}%` : '—';
                                        const priceVal = parseFloat(it.price || it.unit_price || 0);
                                        const mrpVal = parseFloat(it.mrp || 0);
                                        const costVal = parseFloat(it.cost_price || 0);
                                        const rawCode = String(it.product_code || '').trim();
                                        const variantCode = /^\d+$/.test(rawCode)
                                            ? 'GRMV' + rawCode.padStart(3, '0')
                                            : (rawCode || (it.variant_id ? 'GRMV' + String(it.variant_id).padStart(3, '0') : '-'));
                                        return `
                                        <tr>
                                            <td class="text-center text-muted font-monospace">${idx + 1}</td>
                                            <td>
                                                <span class="fw-bold text-dark">${it.variant_name || '-'}</span>
                                                ${hierarchy ? `<span class="text-muted ms-1" style="font-size:0.71rem;">(${hierarchy})</span>` : ''}
                                                ${it.style_code ? `<span class="font-monospace text-secondary ms-1" style="font-size:0.70rem;">[${it.style_code}]</span>` : ''}
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border font-monospace">${variantCode}</span>
                                            </td>
                                            <td class="text-center">
                                                ${it.size ? `<span class="badge bg-primary-subtle text-primary border border-primary-subtle">${it.size}</span>` : '<span class="text-muted">—</span>'}
                                            </td>
                                            <td class="text-center">
                                                ${it.color ? `<span class="badge bg-secondary-subtle text-dark border">${it.color}</span>` : '<span class="text-muted">—</span>'}
                                            </td>
                                            <td>${specsText || '<span class="text-muted">—</span>'}</td>
                                            <td class="text-center">${hsnInfo}</td>
                                            <td class="text-center text-muted">${gstInfo}</td>
                                            <td class="text-end fw-semibold text-dark">₹${priceVal.toFixed(2)}</td>
                                            <td class="text-end text-muted">${mrpVal > 0 ? '₹' + mrpVal.toFixed(2) : '—'}</td>
                                            <td class="text-end text-muted">${costVal > 0 ? '₹' + costVal.toFixed(2) : '—'}</td>
                                            <td class="text-end fw-bold text-success">${parseInt(it.qty)} pcs</td>
                                        </tr>`;
                                    }).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>
                `;
            } else if (data.is_asset_transfer && Array.isArray(data.asset_items) && data.asset_items.length > 0) {
                itemsHtml = `
                    <div class="mt-2">
                        <div class="fw-bold text-dark text-uppercase small mb-1" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                            <i class="bi bi-qr-code me-1 text-primary"></i>Dispatched Asset Units (${data.asset_items.length})
                        </div>
                        <div class="table-responsive border rounded-3 bg-white">
                            <table class="table table-sm table-bordered table-hover align-middle mb-0 trace-compact-table trace-items-table">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width: 32px;">#</th>
                                        <th>Unit Label Code</th>
                                        <th>Asset Name</th>
                                        <th>Category</th>
                                        <th>Location</th>
                                        <th class="text-end">Qty</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${data.asset_items.map(function(ai, idx) {
                                        return `
                                        <tr>
                                            <td class="text-center text-muted font-monospace">${idx + 1}</td>
                                            <td><span class="badge bg-dark font-monospace">${ai.unit_code || ai.asset_code || '-'}</span></td>
                                            <td class="fw-bold text-dark">${ai.asset_name || '-'}</td>
                                            <td>${ai.category || 'General'}</td>
                                            <td>${ai.location || '-'}</td>
                                            <td class="text-end fw-bold text-success">1</td>
                                        </tr>`;
                                    }).join('')}
                                </tbody>
                            </table>
                        </div>
                    </div>
                `;
            }

            var qtySummaryCellHtml = data.is_asset_transfer
                ? `<span class="trace-meta-label">Asset &amp; Total Quantity</span>
                   <span class="fw-bold text-dark">${data.product_name || '-'}</span>
                   <span class="fw-bold text-success ms-1">(${data.pieces_count || 0} asset(s))</span>`
                : `<span class="trace-meta-label">Product &amp; Total Quantity</span>
                   <span class="fw-bold text-dark">${data.product_name} (${data.size})</span>
                   <span class="fw-bold text-success ms-1">${data.pieces_count} pcs</span> <span class="text-muted">(${data.cartons_count} box)</span>`;

            var html = `
                <style>
                    .trace-compact-table {
                        font-size: 0.78rem;
                        font-variant-numeric: tabular-nums;
                    }
                    .trace-compact-table > :not(caption) > * > * {
                        padding: 0.24rem 0.45rem;
                        vertical-align: middle;
                        line-height: 1.25;
                    }
                    .trace-compact-table thead th {
                        font-size: 0.67rem;
                        letter-spacing: 0.03em;
                        text-transform: uppercase;
                        color: #64748b;
                        white-space: nowrap;
                        padding-top: 0.34rem;
                        padding-bottom: 0.34rem;
                    }
                    .trace-compact-table .badge {
                        font-size: 0.67rem;
                        padding: 0.22em 0.45em;
                    }
                    .trace-meta-label {
                        font-size: 0.65rem;
                        text-transform: uppercase;
                        letter-spacing: 0.03em;
                        color: #64748b;
                        font-weight: 600;
                        display: block;
                        margin-bottom: 1px;
                    }
                    .trace-items-table th,
                    .trace-items-table td:not([colspan]) {
                        white-space: nowrap;
                    }
                </style>
                <div class="table-responsive border rounded-3 mb-2 bg-white">
                    <table class="table table-sm table-bordered mb-0 trace-compact-table">
                        <tbody>
                            <tr>
                                <td>
                                    <span class="trace-meta-label">Outward Gate Pass</span>
                                    <span class="fw-bold font-monospace text-primary">${data.outward_no}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Dispatch Type / Batch</span>
                                    <span class="fw-semibold text-dark font-monospace">${data.batch_no}</span>
                                </td>
                                <td>
                                    ${qtySummaryCellHtml}
                                </td>
                                <td rowspan="3" class="text-center align-middle bg-light" style="width: 120px;">
                                    <div id="outwardMasterQrBox" class="bg-white p-1 rounded border d-inline-block mb-1"></div>
                                    <div class="font-monospace fw-bold text-dark" style="font-size: 0.68rem;">${data.outward_no}</div>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 mt-1" style="font-size: 0.68rem;" onclick="printOutwardMasterQr('${String(data.outward_no).replace(/'/g, "\\'")}', '${String(data.destination || '').replace(/'/g, "\\'")}', '${data.pieces_count || 0}')">
                                        <i class="bi bi-printer me-1"></i>Print QR
                                    </button>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <span class="trace-meta-label">Origin Facility / Unit</span>
                                    <span class="fw-semibold text-dark">${data.source_concern || '-'}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Destination Target</span>
                                    <span class="fw-semibold text-dark">${data.destination}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Carrier / Vehicle</span>
                                    <span class="badge bg-dark font-monospace">${data.vehicle_number}</span>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <span class="trace-meta-label">Driver Details</span>
                                    <span class="fw-semibold text-dark">${data.driver_name} (${data.driver_contact})</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Dispatched At</span>
                                    <span class="fw-semibold text-dark">${data.dispatched_at}</span>
                                </td>
                                <td>
                                    <span class="trace-meta-label">Status</span>
                                    <span class="badge bg-success">${data.status}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                ${itemsHtml}
            `;
            document.getElementById('traceBody').innerHTML = html;
            const qrBox = document.getElementById('outwardMasterQrBox');
            if (qrBox && data.outward_no) {
                qrBox.innerHTML = '';
                if (window.GlobalQrPrinter) {
                    window.GlobalQrPrinter.generateQr(qrBox, String(data.outward_no), { display_px: 72 });
                } else if (typeof QRCode !== 'undefined') {
                    new QRCode(qrBox, {
                        text: String(data.outward_no),
                        width: 72,
                        height: 72,
                        correctLevel: QRCode.CorrectLevel ? QRCode.CorrectLevel.H : 2
                    });
                }
            }
        })
        .catch(function(err) {
            document.getElementById('traceBody').innerHTML = '<div class="alert alert-danger">Error: ' + err.message + '</div>';
        });
}

function printOutwardMasterQr(outwardNo, destination, piecesCount) {
    const qrSource = document.querySelector('#outwardMasterQrBox img, #outwardMasterQrBox canvas');
    const qrDataUrl = qrSource
        ? (qrSource.tagName === 'IMG' ? qrSource.src : qrSource.toDataURL('image/png'))
        : '';
    const win = window.open('', '_blank', 'width=420,height=480');
    if (!win) return;
    win.document.write(`<!doctype html><html><head><title>Outward QR - ${outwardNo}</title>
        <style>body{font-family:Arial,sans-serif;text-align:center;padding:24px;} .box{border:1px solid #cbd5e1;border-radius:10px;padding:18px;display:inline-block;} .code{font-family:monospace;font-size:18px;font-weight:bold;margin-top:10px;} .meta{font-size:12px;color:#475569;margin-top:6px;}</style>
        </head><body><div class="box">
        ${qrDataUrl ? `<img src="${qrDataUrl}" style="width:180px;height:180px;" alt="Outward QR">` : ''}
        <div class="code">${outwardNo}</div>
        <div class="meta">Destination: ${destination || '-'} &bull; ${piecesCount} pcs</div>
        </div><script>window.onload=function(){window.print();};<\/script></body></html>`);
    win.document.close();
}

