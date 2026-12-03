<style>
.roll-picker-wrap {
    position: relative;
}
.roll-picker-btn {
    width: 100%;
    min-height: 44px;
    padding: 0.5rem 0.75rem;
    background: #ffffff;
    border: 2px solid var(--border, #e2e8f0);
    border-radius: 8px;
    text-align: left;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.roll-picker-btn:hover {
    border-color: #cbd5e1;
}
.roll-picker-btn:focus,
.roll-picker-btn.is-open {
    outline: none;
    border-color: var(--primary, #4f46e5);
    box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
}
.roll-picker-btn.is-invalid {
    border-color: #dc3545;
}
.roll-picker-btn-main {
    min-width: 0;
    flex: 1 1 auto;
}
.roll-picker-menu {
    position: absolute;
    top: calc(100% + 4px);
    left: 0;
    right: 0;
    width: 100%;
    z-index: 1060;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
    overflow: hidden;
}
.roll-picker-search-bar {
    padding: 0.55rem 0.65rem;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
}
.roll-supplier-filter-select {
    min-height: 44px;
    border: 2px solid var(--border, #e2e8f0);
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 500;
    color: #1e293b;
}
.roll-supplier-filter-select:focus {
    border-color: var(--primary, #4f46e5);
    box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
}
.roll-picker-option.is-used-out {
    opacity: 0.45;
    cursor: not-allowed;
    pointer-events: none;
    background: #f8fafc;
}
.roll-picker-option.is-used-out .badge {
    background: #fee2e2 !important;
    color: #991b1b !important;
    border-color: #fca5a5 !important;
}
.roll-picker-list {
    max-height: 310px;
    overflow-y: auto;
    padding: 0.45rem;
}
.roll-picker-group-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.35rem 0.55rem;
    margin-top: 0.35rem;
    margin-bottom: 0.2rem;
    background: #f1f5f9;
    border-radius: 6px;
    font-size: 0.74rem;
    font-weight: 700;
    color: #334155;
    text-transform: uppercase;
    letter-spacing: 0.02em;
}
.roll-picker-group-header:first-child {
    margin-top: 0;
}
.roll-picker-option {
    width: 100%;
    border: 1px solid transparent;
    background: #ffffff;
    border-radius: 8px;
    padding: 0.5rem 0.65rem;
    margin-bottom: 0.25rem;
    text-align: left;
    cursor: pointer;
    display: block;
    transition: background-color 0.12s ease, border-color 0.12s ease;
}
.roll-picker-option:hover {
    background: #f8fafc;
    border-color: #cbd5e1;
}
.roll-picker-option.is-selected {
    background: #eff6ff;
    border-color: #93c5fd;
}
.roll-picker-option.is-empty {
    opacity: 0.68;
}
.roll-selected-summary {
    margin-top: 0.5rem;
    padding: 0.55rem 0.75rem;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    font-size: 0.78rem;
}
</style>
<script>
window.ProgramRollPicker = (function() {
    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function(ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function formatInr(value) {
        const num = parseFloat(value || 0) || 0;
        return '₹' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function getRollSpecTitle(roll) {
        const name = (roll.design_name || roll.pattern || roll.item_name || 'Fabric Roll').toUpperCase();
        const color = getRollColor(roll).toUpperCase();
        return `${name} • ${color}`;
    }

    function getRollColor(roll) {
        let color = roll.color;
        if (color === null || color === undefined || color === '') {
            color = roll.source_color;
        }
        if (color === null || color === undefined || color === '') {
            color = 'STANDARD';
        }
        return String(color).trim();
    }

    function getRollSpecWeight(roll) {
        const weight = roll.net_weight !== null && roll.net_weight !== undefined && roll.net_weight !== ''
            ? roll.net_weight
            : roll.gross_weight;
        return Number(weight || 0);
    }

    function getRollGroupKey(roll) {
        const specQty = Number(roll.spec_qty || roll.total_qty || roll.qty || 0);
        const specWeight = getRollSpecWeight(roll);
        return [
            roll.concern_id || '',
            getRollColor(roll).toUpperCase(),
            String(roll.pattern || roll.item_name || '').trim().toUpperCase(),
            specQty.toFixed(2),
            specWeight.toFixed(2)
        ].join('|');
    }

    function getRollGroupLabel(roll) {
        const specQty = Number(roll.spec_qty || roll.total_qty || roll.qty || 0);
        const specWeight = getRollSpecWeight(roll);
        const unit = roll.unit || 'Rolls';
        return `${getRollSpecTitle(roll)} • Spec: ${specQty.toFixed(2)} ${unit} / ${specWeight.toFixed(2)} kg`;
    }

    function getRollCode(roll) {
        return roll.tag_code || roll.item_code || `Roll #${roll.id}`;
    }

    function getSupplierLabel(roll) {
        return roll.supplier_display || roll.supplier_name || roll.supplier_company || 'Direct Supplier';
    }

    function buildGroupedRolls(rollsData) {
        const groups = [];
        const map = new Map();
        (rollsData || []).forEach(function(r) {
            const key = getRollGroupKey(r);
            if (!map.has(key)) {
                const entry = {
                    key: key,
                    title: getRollGroupLabel(r),
                    totalStock: 0,
                    totalQty: 0,
                    unit: r.unit || 'Rolls',
                    rolls: []
                };
                map.set(key, entry);
                groups.push(entry);
            }
            const group = map.get(key);
            group.rolls.push(r);
            group.totalStock += parseFloat(r.remaining_qty || 0) || 0;
            group.totalQty += parseFloat(r.total_qty || r.qty || 0) || 0;
        });
        return groups;
    }

    function buildSelectOptionsHtml(rollsData, preselectedId) {
        const preselectedRoll = (rollsData || []).find(function(r) {
            return preselectedId && String(preselectedId) === String(r.id);
        });
        const preselectedGroupKey = preselectedRoll ? getRollGroupKey(preselectedRoll) : '';
        const groups = buildGroupedRolls(rollsData || []);
        let html = '<option value="">-- Select Fabric Roll --</option>';
        groups.forEach(function(grp) {
            const eligibleRolls = grp.rolls.filter(function(r) {
                return (parseFloat(r.remaining_qty || 0) || 0) > 0 || grp.key === preselectedGroupKey;
            });
            if (eligibleRolls.length === 0) return;
            const roll = eligibleRolls[0];
            const isSel = grp.key === preselectedGroupKey ? 'selected' : '';
            const billCount = new Set(grp.rolls.map(function(r) { return r.bill_no; }).filter(Boolean)).size;
            const sourceCount = grp.rolls.length;
            const optgroupLabel = `${grp.title} (Total: ${grp.totalStock.toFixed(2)} ${grp.unit})`;
            html += `<optgroup label="${escapeHtml(optgroupLabel)}">`;
            const code = getRollCode(roll);
            const suppliers = [...new Set(grp.rolls.map(getSupplierLabel))];
            const supplier = suppliers.length > 1 ? 'Multiple suppliers' : suppliers[0];
            const rem = grp.totalStock.toFixed(2);
            html += `<option value="${escapeHtml(roll.id)}" ${isSel}
                data-id="${escapeHtml(roll.id)}"
                data-group-key="${escapeHtml(grp.key)}"
                data-code="${escapeHtml(code)}"
                data-name="${escapeHtml(roll.item_name || '')}"
                data-pattern="${escapeHtml(roll.pattern || '')}"
                data-design="${escapeHtml(roll.design_name || roll.pattern || roll.item_name || '')}"
                data-color="${escapeHtml(getRollColor(roll))}"
                data-unit="${escapeHtml(grp.unit || 'kg')}"
                data-total="${escapeHtml(grp.totalQty)}"
                data-allocated="0"
                data-remaining="${escapeHtml(grp.totalStock)}"
                data-stock="${escapeHtml(grp.totalStock)}"
                data-accumulated="${escapeHtml(grp.totalStock)}"
                data-weight="${escapeHtml(roll.weight || 0)}"
                data-price="${escapeHtml(roll.unit_price || 0)}"
                data-supplier="${escapeHtml(supplier)}"
                data-bill="${escapeHtml(billCount > 1 ? `${billCount} bills` : (roll.bill_no || ''))}"
                data-catalog-id="${escapeHtml(roll.catalog_id || '')}"
                data-catalog-code="${escapeHtml(roll.catalog_style_code || '')}"
                data-catalog-name="${escapeHtml(roll.catalog_name || '')}"
                data-category-id="${escapeHtml(roll.category_id || '')}"
                data-subcategory-id="${escapeHtml(roll.subcategory_id || '')}"
                data-subsubcategory-id="${escapeHtml(roll.sub_sub_category_id || '')}"
                data-hierarchy="${escapeHtml(roll.hierarchy_path || '')}">${escapeHtml(grp.title)} • ${escapeHtml(code)} • ${sourceCount} invoice line(s) • Stock: ${rem} ${escapeHtml(grp.unit || 'kg')}</option>`;
            html += '</optgroup>';
        });
        return html;
    }

    function getUsedRollIds(currentCard, rollsData) {
        const usedIds = new Set();
        document.querySelectorAll('.roll-card').forEach(function(c) {
            if (c === currentCard) return;
            const s = c.querySelector('.select-roll-item');
            const roll = s && s.value
                ? (rollsData || []).find(function(r) { return String(r.id) === String(s.value); })
                : null;
            if (roll) usedIds.add(getRollGroupKey(roll));
        });
        return usedIds;
    }

    function buildSupplierOptions(rollsData) {
        const seen = new Set();
        const options = [{ value: '', label: 'All Suppliers' }];
        (rollsData || []).forEach(function(r) {
            const sup = getSupplierLabel(r);
            if (!seen.has(sup)) {
                seen.add(sup);
                options.push({ value: sup, label: sup });
            }
        });
        return options;
    }

    function renderMenuItems(card, rollsData, getEffectiveStock, queryText, supplierFilter) {
        const listEl = card.querySelector('.roll-picker-list');
        const sel = card.querySelector('.select-roll-item');
        if (!listEl || !sel) return;

        const selectedId = String(sel.value || '');
        const needle = String(queryText || '').trim().toLowerCase();
        const supFilter = String(supplierFilter || '').trim();
        const usedIds = getUsedRollIds(card, rollsData);
        const groups = buildGroupedRolls(rollsData);

        let html = '';
        let matchCount = 0;

        groups.forEach(function(grp) {
            const representative = grp.rolls[0];
            const selectedRoll = (rollsData || []).find(function(r) {
                return selectedId !== '' && String(r.id) === selectedId;
            });
            const isSelected = selectedRoll && getRollGroupKey(selectedRoll) === grp.key;
            const info = getEffectiveStock(representative.id);
            const rem = parseFloat(info.remainingForCard || 0) || 0;
            if (rem <= 0 && !isSelected) return;
            if (supFilter && !grp.rolls.some(function(r) { return getSupplierLabel(r) === supFilter; })) return;

            const searchMatches = !needle || grp.rolls.some(function(r) {
                const haystack = [
                    r.design_name, r.pattern, r.item_name, getRollColor(r),
                    r.tag_code, r.item_code, r.bill_no,
                    getSupplierLabel(r), grp.title
                ].join(' ').toLowerCase();
                return haystack.includes(needle);
            });
            if (!searchMatches) return;

            html += `
                <div class="roll-picker-group-header">
                    <span class="text-truncate">${escapeHtml(grp.title)}</span>
                    <span class="badge bg-white text-dark border fw-semibold">${rem.toFixed(2)} ${escapeHtml(info.unit || grp.unit)} avail</span>
                </div>
            `;

            matchCount++;
            const unit = info.unit || grp.unit || 'kg';
            const suppliers = [...new Set(grp.rolls.map(getSupplierLabel))];
            const supplier = suppliers.length > 1 ? 'Multiple suppliers' : suppliers[0];
            const billCount = new Set(grp.rolls.map(function(r) { return r.bill_no; }).filter(Boolean)).size;
            const code = getRollCode(representative);
            const isUsedOut = usedIds.has(grp.key) && rem <= 0;
            const stockPill = rem > 0
                ? `<span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold">${rem.toFixed(2)} ${escapeHtml(unit)} avail</span>`
                : `<span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-semibold">0.00 ${escapeHtml(unit)}</span>`;
            const secondaryParts = [
                `${grp.rolls.length} invoice line(s)`,
                `${billCount || grp.rolls.length} purchase bill(s)`,
                suppliers.length > 1 ? `${suppliers.length} suppliers` : supplier
            ];
            if (info.allocatedInOthers > 0) {
                secondaryParts.push(`${info.allocatedInOthers.toFixed(2)} ${escapeHtml(unit)} used in other roll`);
            }
            if (isUsedOut) secondaryParts.push('Already used in this program');

            html += `
                <button type="button"
                        class="roll-picker-option${isSelected ? ' is-selected' : ''}${rem <= 0 && !isSelected ? ' is-empty' : ''}${isUsedOut ? ' is-used-out' : ''}"
                        data-roll-id="${escapeHtml(representative.id)}"
                        ${isUsedOut ? 'disabled title="This fabric specification has no stock remaining for another roll slot."' : ''}>
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-1 flex-wrap" style="min-width: 0;">
                            <i class="bi ${isSelected ? 'bi-check-circle-fill text-primary' : 'bi-person-badge text-primary'} flex-shrink-0"></i>
                            <span class="fw-bold text-dark small">${escapeHtml(supplier)}</span>
                            <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.68rem;">${escapeHtml(code)}</span>
                            <span class="badge bg-light text-muted border" style="font-size: 0.66rem;">Combined stock</span>
                        </div>
                        <div class="flex-shrink-0">${stockPill}</div>
                    </div>
                    <div class="text-muted mt-1 text-truncate" style="font-size: 0.74rem;">
                        ${secondaryParts.join(' &bull; ')}
                    </div>
                </button>
            `;
        });

        if (matchCount === 0) {
            html = `<div class="text-center text-muted small py-3">${rollsData && rollsData.length ? 'No matching fabric rolls or suppliers found.' : 'No fabric rolls available in purchase stock.'}</div>`;
        }

        listEl.innerHTML = html;
    }

    function syncCardDisplay(card, rollsData, getEffectiveStock) {
        const sel = card.querySelector('.select-roll-item');
        const btn = card.querySelector('.roll-picker-btn');
        const btnMain = card.querySelector('.roll-picker-btn-main');
        const summaryEl = card.querySelector('.roll-selected-summary');
        if (!sel || !btn || !btnMain || !summaryEl) return;

        const selectedId = String(sel.value || '');
        const roll = (rollsData || []).find(function(r) {
            return String(r.id) === selectedId;
        });

        if (!roll) {
            btnMain.innerHTML = `<span class="text-muted small"><i class="bi bi-layers me-2 text-primary"></i>Choose fabric roll &amp; supplier...</span>`;
            summaryEl.innerHTML = '';
            summaryEl.classList.add('d-none');
            return;
        }

        btn.classList.remove('is-invalid');
        const groupKey = getRollGroupKey(roll);
        const group = buildGroupedRolls(rollsData).find(function(candidate) {
            return candidate.key === groupKey;
        });
        const info = getEffectiveStock(roll.id);
        const rem = parseFloat(info.remainingForCard || 0) || 0;
        const unit = info.unit || roll.unit || 'kg';
        const suppliers = [...new Set((group ? group.rolls : [roll]).map(getSupplierLabel))];
        const supplier = suppliers.length > 1 ? 'Multiple suppliers' : suppliers[0];
        const code = getRollCode(roll);
        const specTitle = getRollGroupLabel(roll);
        const groupRolls = group ? group.rolls : [roll];
        const rateQty = groupRolls.reduce(function(sum, item) {
            return sum + (parseFloat(item.remaining_qty || 0) || 0);
        }, 0);
        const rateTotal = groupRolls.reduce(function(sum, item) {
            return sum + ((parseFloat(item.remaining_qty || 0) || 0) * (parseFloat(item.unit_price || 0) || 0));
        }, 0);
        const rate = rateQty > 0 ? rateTotal / rateQty : (parseFloat(roll.unit_price || 0) || 0);
        const billCount = new Set(groupRolls.map(function(item) { return item.bill_no; }).filter(Boolean)).size;

        btnMain.innerHTML = `
            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <div class="d-flex align-items-center gap-2" style="min-width: 0;">
                    <span class="fw-bold text-dark text-truncate">${escapeHtml(specTitle)}</span>
                    <span class="badge bg-light text-secondary border font-monospace flex-shrink-0" style="font-size: 0.7rem;">${escapeHtml(code)}</span>
                </div>
                <span class="small fw-semibold text-primary flex-shrink-0">
                    <i class="bi bi-building me-1"></i>${escapeHtml(supplier)}
                </span>
            </div>
        `;

        summaryEl.innerHTML = `
            <div class="row g-2 align-items-center">
                <div class="col-sm-4">
                    <div class="text-muted" style="font-size: 0.69rem;">Selected Fabric Roll</div>
                    <div class="fw-bold text-dark text-truncate" title="${escapeHtml(specTitle)}">${escapeHtml(specTitle)}</div>
                </div>
                <div class="col-sm-4">
                    <div class="text-muted" style="font-size: 0.69rem;">Supplier &amp; Purchase Bill</div>
                    <div class="fw-semibold text-primary text-truncate" title="${escapeHtml(supplier)}">
                        ${escapeHtml(supplier)} <span class="text-muted font-monospace">&bull; ${billCount || groupRolls.length} bill(s)</span>
                    </div>
                </div>
                <div class="col-sm-4 text-sm-end">
                    <div class="text-muted" style="font-size: 0.69rem;">Available &amp; Rate</div>
                    <div class="fw-semibold">
                        <span class="${rem > 0 ? 'text-success' : 'text-danger'}">${rem.toFixed(2)} ${escapeHtml(unit)}</span>
                        ${rate > 0 ? `<span class="text-muted"> &bull; ${formatInr(rate)}</span>` : ''}
                    </div>
                </div>
            </div>
        `;
        summaryEl.classList.remove('d-none');
    }

    function closeAllMenus(exceptMenu = null) {
        document.querySelectorAll('.roll-picker-menu').forEach(function(menu) {
            if (exceptMenu && menu === exceptMenu) return;
            menu.classList.add('d-none');
            const btn = menu.closest('.roll-picker-wrap')?.querySelector('.roll-picker-btn');
            if (btn) {
                btn.classList.remove('is-open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    let docListenerBound = false;
    function ensureDocumentCloseListener() {
        if (docListenerBound) return;
        docListenerBound = true;
        document.addEventListener('click', function(event) {
            if (!event.target.closest('.roll-picker-wrap')) {
                closeAllMenus();
            }
        });
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeAllMenus();
            }
        });
    }

    function attach(card, rollsData, getEffectiveStock) {
        ensureDocumentCloseListener();
        const wrap = card.querySelector('.roll-picker-wrap');
        const btn = card.querySelector('.roll-picker-btn');
        const menu = card.querySelector('.roll-picker-menu');
        const searchInput = card.querySelector('.roll-picker-search');
        const supplierSel = card.querySelector('.roll-supplier-filter-select');
        const listEl = card.querySelector('.roll-picker-list');
        const sel = card.querySelector('.select-roll-item');
        if (!wrap || !btn || !menu || !listEl || !sel) return;

        // Populate supplier filter options
        if (supplierSel) {
            const opts = buildSupplierOptions(rollsData);
            supplierSel.innerHTML = opts.map(function(o) {
                return `<option value="${escapeHtml(o.value)}">${escapeHtml(o.label)}</option>`;
            }).join('');
        }

        const getSupFilter = () => supplierSel ? supplierSel.value : '';

        syncCardDisplay(card, rollsData, getEffectiveStock);

        btn.addEventListener('click', function() {
            const isHidden = menu.classList.contains('d-none');
            closeAllMenus(isHidden ? menu : null);
            if (isHidden) {
                renderMenuItems(card, rollsData, getEffectiveStock, searchInput ? searchInput.value : '', getSupFilter());
                menu.classList.remove('d-none');
                btn.classList.add('is-open');
                btn.setAttribute('aria-expanded', 'true');
                if (searchInput) {
                    searchInput.focus();
                }
            } else {
                menu.classList.add('d-none');
                btn.classList.remove('is-open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                renderMenuItems(card, rollsData, getEffectiveStock, this.value, getSupFilter());
            });
            searchInput.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeAllMenus();
                    btn.focus();
                }
            });
        }

        if (supplierSel) {
            supplierSel.addEventListener('change', function() {
                const chosenSupplier = this.value;
                if (chosenSupplier && sel.value) {
                    const currentRoll = (rollsData || []).find(function(r) {
                        return String(r.id) === String(sel.value);
                    });
                    if (currentRoll && getSupplierLabel(currentRoll) !== chosenSupplier) {
                        sel.value = '';
                        sel.dispatchEvent(new Event('change'));
                    }
                }
                renderMenuItems(card, rollsData, getEffectiveStock, searchInput ? searchInput.value : '', chosenSupplier);
            });
        }

        listEl.addEventListener('click', function(event) {
            const optionBtn = event.target.closest('.roll-picker-option');
            if (!optionBtn || optionBtn.disabled) return;
            const rollId = optionBtn.getAttribute('data-roll-id') || '';
            sel.value = rollId;
            closeAllMenus();
            sel.dispatchEvent(new Event('change'));
        });
    }

    function refreshCard(card, rollsData, getEffectiveStock) {
        syncCardDisplay(card, rollsData, getEffectiveStock);
        const menu = card.querySelector('.roll-picker-menu');
        if (menu && !menu.classList.contains('d-none')) {
            const searchInput = card.querySelector('.roll-picker-search');
            const supplierSel = card.querySelector('.roll-supplier-filter-select');
            renderMenuItems(card, rollsData, getEffectiveStock, searchInput ? searchInput.value : '', supplierSel ? supplierSel.value : '');
        }
    }

    return {
        buildSelectOptionsHtml: buildSelectOptionsHtml,
        buildSupplierOptions: buildSupplierOptions,
        getGroupKey: getRollGroupKey,
        attach: attach,
        refreshCard: refreshCard,
        syncCardDisplay: syncCardDisplay,
        closeAllMenus: closeAllMenus
    };
})();
</script>
