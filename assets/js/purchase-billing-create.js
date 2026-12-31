const isEditMode = Boolean(window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.isEditMode);
const hasPrefillData = Boolean(window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.hasPrefillData);
const existingRolls = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.existingRolls : []);
const existingOther = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.existingOther : []);
const existingFinished = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.existingFinished : []);
let savedRollSpecsRegistry = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.savedRollSpecsRegistry : []);
const savedColorsRegistry = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.savedColorsRegistry : []);
const savedDesignsRegistry = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.savedDesignsRegistry : []);
const isProductAddingForm = Boolean(window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.isProductAddingForm);
const productAddingCategories = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.productAddingCategories : []);
const productAddingSubcategories = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.productAddingSubcategories : []);
const productAddingSubSubcategories = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.productAddingSubSubcategories : []);
const productAddingAttributes = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.productAddingAttributes : []);
const variantAttributesByHierarchy = (window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.variantAttributesByHierarchy)
    ? window.PURCHASE_BILLING_CONFIG.variantAttributesByHierarchy
    : { bySubSubcategory: {}, byCategory: {} };
const quickCategorySaveUrl = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.quickCategorySaveUrl : '');
const quickAttributeSaveUrl = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.quickAttributeSaveUrl : '');
const invoiceCheckUrl = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.invoiceCheckUrl : '');
const rollPhotoLookupUrl = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.rollPhotoLookupUrl : '');
const rollPhotoLookupTimers = {};

let rollCounter = 0;
let otherCounter = 0;
let finishedCounter = 0;
let currentHsnTarget = { type: 'rolls', id: 1 };
let createdHsnList = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.createdHsnList : []);
window.hsnSearchData = createdHsnList;

function escapeHtml(text) {
    if (!text) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function generateRollCode(num, name = '') {
    const clean = (name || '').trim().toUpperCase().replace(/\s+/g, '-');
    if (clean) {
        return 'ROLL-' + clean;
    }
    return 'ROLL-' + (num < 10 ? '0' + num : num);
}

function updateRollHeaderCode(id) {
    const card = document.getElementById('rollCard_' + id);
    if (!card) return;
    const input = card.querySelector('.roll-input-code');
    const badge = card.querySelector('.roll-code-badge');
    if (badge) {
        badge.textContent = generateRollCode(id, input ? input.value : '');
    }
}

function getHsnInputAttributes(selectedVal = '') {
    const row = findHsnMasterRow(selectedVal);
    return `data-hsn-gst-rate="${escapeHtml(row?.gst_rate ?? '')}" data-hsn-rate-note="${escapeHtml(row?.rate_note || '')}"`;
}

function findHsnMasterRow(code) {
    if (!code) return null;
    const clean = String(code).trim().toUpperCase();
    return Array.isArray(createdHsnList)
        ? (createdHsnList.find(item => item.hsn_code.toUpperCase() === clean && (item.code_type || 'HSN') === 'HSN') || null)
        : null;
}

function setHsnInputMetadata(input, code) {
    const row = findHsnMasterRow(code);
    input.dataset.hsnGstRate = (row?.gst_rate !== null && row?.gst_rate !== undefined && row?.gst_rate !== '') ? row.gst_rate : '';
    input.dataset.hsnRateNote = row?.rate_note || '';
}

function resolveHsnInputMetadata(input) {
    if (input) {
        setHsnInputMetadata(input, input.value);
    }
}

function setHsnInputValue(input, row) {
    input.value = row.hsn_code || '';
    input.dataset.hsnGstRate = row.gst_rate ?? '';
    input.dataset.hsnRateNote = row.rate_note || '';
    const gstTargetSel = input.dataset.hsnGstTarget;
    if (gstTargetSel) {
        const gstTarget = document.querySelector(gstTargetSel);
        if (gstTarget) {
            gstTarget.value = (row.gst_rate !== null && row.gst_rate !== undefined && row.gst_rate !== '') ? row.gst_rate : '';
        }
    }
}

let unitOptions = [
    'Pieces',
    'Kilograms',
    'Metres',
    'Litres',
    'Boxes',
    'Packs',
    'Pairs',
    'Sets',
    'Bundles',
    'Other'
];
let currentUnitTarget = 0;

function getUnitOptionsHtml(selectedVal = 'Pieces') {
    let html = '';
    unitOptions.forEach(function(u) {
        const isSel = (u.toLowerCase() === (selectedVal || '').toLowerCase()) ? 'selected' : '';
        html += `<option value="${escapeHtml(u)}" ${isSel}>${escapeHtml(u)}</option>`;
    });
    html += `<option value="__add_new__" class="fw-bold text-primary">+ Add New Unit...</option>`;
    return html;
}

function promptAddUnit(targetId) {
    currentUnitTarget = targetId;
    document.getElementById('newUnitName').value = '';
    const modal = new bootstrap.Modal(document.getElementById('modalQuickUnit'));
    modal.show();
}

function onUnitChange(select, targetId) {
    if (select.value === '__add_new__') {
        promptAddUnit(targetId);
        select.value = unitOptions[0];
    } else {
        syncOtherTable();
    }
}

function saveAndSelectUnit() {
    const raw = document.getElementById('newUnitName').value.trim();
    if (!raw) {
        alert('Please enter a unit name.');
        return;
    }
    const unitName = raw.charAt(0).toUpperCase() + raw.slice(1);
    if (!unitOptions.includes(unitName)) {
        unitOptions.push(unitName);
    }

    document.querySelectorAll('.other-input-unit').forEach(function(select) {
        const currentVal = select.value;
        select.innerHTML = getUnitOptionsHtml(currentVal);
    });

    if (currentUnitTarget) {
        const targetSelect = document.querySelector(`#otherCard_${currentUnitTarget} .other-input-unit`);
        if (targetSelect) {
            targetSelect.value = unitName;
        }
        syncOtherTable();
    }

    const modalEl = document.getElementById('modalQuickUnit');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();
}

function promptAddHsn(targetId, targetType = 'rolls') {
    currentHsnTarget = { type: targetType, id: targetId };
    clearInlineHsnError();
    document.getElementById('newHsnCode').value = '';
    document.getElementById('newHsnDesc').value = '';
    document.getElementById('newHsnGstRate').value = '';
    const catEl = document.getElementById('newHsnCategory');
    if (catEl) catEl.value = '';
    const modal = new bootstrap.Modal(document.getElementById('modalQuickHsn'));
    modal.show();
}

function promptAddQuickFillHsn(fgId) {
    currentHsnTarget = { type: 'quick_fill', id: fgId };
    clearInlineHsnError();
    document.getElementById('newHsnCode').value = '';
    document.getElementById('newHsnDesc').value = '';
    document.getElementById('newHsnGstRate').value = '';
    const catEl = document.getElementById('newHsnCategory');
    if (catEl) catEl.value = '';
    new bootstrap.Modal(document.getElementById('modalQuickHsn')).show();
}

function showInlineHsnError(message) {
    const error = document.getElementById('quickHsnInlineError');
    if (!error) return;
    error.textContent = message;
    error.classList.remove('d-none');
}

function clearInlineHsnError() {
    const error = document.getElementById('quickHsnInlineError');
    if (!error) return;
    error.textContent = '';
    error.classList.add('d-none');
}

function showDuplicateHsnAlert(message) {
    const dupMsg = message || 'This HSN code already exists in HSN Master.';
    showInlineHsnError(dupMsg);
    const codeInput = document.getElementById('newHsnCode');
    if (codeInput) codeInput.focus();

    const alertEl = document.getElementById('modalHsnDuplicateAlert');
    const textEl = document.getElementById('hsnDuplicateAlertText');
    if (textEl) textEl.textContent = dupMsg;
    if (alertEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(alertEl).show();
    } else if (window.Swal) {
        Swal.fire({
            icon: 'warning',
            title: 'HSN Code Already Exists',
            text: dupMsg,
            confirmButtonColor: '#d97706'
        });
    }
}

function saveAndSelectHsn() {
    const code = document.getElementById('newHsnCode').value.trim().toUpperCase();
    const desc = document.getElementById('newHsnDesc').value.trim();
    const rateInput = document.getElementById('newHsnGstRate').value.trim();
    const rate = rateInput !== '' ? parseFloat(rateInput) : null;
    const category = document.getElementById('newHsnCategory')?.value.trim() || '';

    if (!/^[0-9]{4}$|^[0-9]{6}$|^[0-9]{8}$/.test(code)) {
        showInlineHsnError('Enter a valid numeric HSN code with 4, 6, or 8 digits.');
        document.getElementById('newHsnCode').focus();
        return;
    }
    if (rateInput === '') {
        showInlineHsnError('GST percentage is required and must be between 0.00 and 100.00.');
        document.getElementById('newHsnGstRate').focus();
        return;
    }
    if (!Number.isFinite(rate) || rate < 0 || rate > 100) {
        showInlineHsnError('GST percentage must be between 0.00 and 100.00.');
        document.getElementById('newHsnGstRate').focus();
        return;
    }

    const existing = createdHsnList.find(item => item.hsn_code === code && item.code_type === 'HSN');
    if (existing) {
        showDuplicateHsnAlert(`HSN code '${code}' already exists in HSN Master.`);
        return;
    }

    const formData = new FormData();
    const csrfVal = document.querySelector('input[name="csrf_token"]')?.value || '';
    if (csrfVal) formData.append('csrf_token', csrfVal);
    formData.append('hsn_code', code);
    formData.append('code_type', 'HSN');
    formData.append('description', desc);
    formData.append('category', category);
    formData.append('gst_rate', rate === null ? '' : rate);
    formData.append('rate_note', '');
    if (isProductAddingForm) {
        formData.append('concern_id', String(getProductAddingConcernId() || ''));
    }

    fetch((window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.hsnSaveUrl : ''), {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(r => {
        if (!r.ok) throw new Error('Unable to save HSN code.');
        return r.json();
    })
    .then(data => {
        if (data.duplicate) {
            showDuplicateHsnAlert(data.message || `HSN code '${code}' already exists in HSN Master.`);
            return;
        }
        if (!data.success) throw new Error(data.message || 'Unable to save HSN code.');
        applyCreatedHsn(data);
    })
    .catch(err => {
        showInlineHsnError(err.message || 'Unable to save HSN code. Please try again.');
    });
}

function applyCreatedHsn(hsn) {
    const { hsn_code: code, gst_rate: rate, rate_note: rateNote = '', code_type: type = 'HSN' } = hsn;
    const exists = createdHsnList.some(item => item.hsn_code === code && item.code_type === type);
    if (!exists) {
        createdHsnList.push(hsn);
    } else {
        createdHsnList = createdHsnList.map(item => item.hsn_code === code && item.code_type === type ? hsn : item);
    }

    const selectedHsn = { hsn_code: code, gst_rate: rate, rate_note: rateNote };

    if (currentHsnTarget.type === 'rolls') {
        const activeInput = document.querySelector(`#rollCard_${currentHsnTarget.id} .roll-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onRollHsnChange(currentHsnTarget.id);
        syncRollsTable();
    } else if (currentHsnTarget.type === 'other') {
        const activeInput = document.querySelector(`#otherCard_${currentHsnTarget.id} .other-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onOtherHsnChange(currentHsnTarget.id);
        syncOtherTable();
    } else if (currentHsnTarget.type === 'finished') {
        const activeInput = document.querySelector(`#finishedCard_${currentHsnTarget.id} .fg-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onFinishedHsnChange(currentHsnTarget.id);
        syncFinishedTable();
    } else if (currentHsnTarget.type === 'quick_fill') {
        const activeInput = document.getElementById(`fgQuickHsn_${currentHsnTarget.id}`);
        if (activeInput) {
            setHsnInputValue(activeInput, selectedHsn);
            activeInput.dispatchEvent(new Event('input', { bubbles: true }));
            activeInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const gstInput = document.getElementById(`fgQuickGst_${currentHsnTarget.id}`);
        if (gstInput) {
            gstInput.value = rate !== undefined && rate !== null && rate !== '' ? rate : '';
        }
    } else if (currentHsnTarget.type === 'simple') {
        const activeInput = document.querySelector(`#simpleCard_${currentHsnTarget.id} .simple-input-hsn`);
        if (activeInput) setHsnInputValue(activeInput, selectedHsn);
        onSimpleHsnChange(currentHsnTarget.id);
        syncSimplePurchaseTable();
    }

    const modalEl = document.getElementById('modalQuickHsn');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();
}

function renderRollPhotoPreviewChip(rollId, photoUrl, photoName = 'Roll Photo') {
    const previewContainer = document.getElementById(`photoPreview_${rollId}`);
    const triggerEl = document.getElementById(`rollPhotoTrigger_${rollId}`);
    if (!previewContainer) return;

    const safeUrl = escapeHtml(photoUrl);
    const safeName = escapeHtml(photoName || 'Roll Photo');
    previewContainer.innerHTML = `
        <div class="roll-photo-preview-chip" title="${safeName}">
            <a href="${safeUrl}" target="_blank" rel="noopener" class="roll-photo-thumb-link" title="View full image: ${safeName}" onclick="return openRollPhotoModal(event, ${rollId})">
                <img src="${safeUrl}" alt="${safeName}">
            </a>
            <label for="rollPhotoInput_${rollId}" class="roll-photo-action-btn roll-photo-change-btn" title="Change photo (${safeName})">
                <i class="bi bi-pencil"></i>
            </label>
            <button type="button" class="roll-photo-action-btn roll-photo-clear-btn" onclick="clearRollPhoto(${rollId})" title="Remove photo">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    `;
    previewContainer.classList.remove('d-none');
    if (triggerEl) triggerEl.classList.add('d-none');
}

function resetRollPhotoPreview(rollId) {
    const previewContainer = document.getElementById(`photoPreview_${rollId}`);
    const triggerEl = document.getElementById(`rollPhotoTrigger_${rollId}`);
    if (previewContainer) {
        previewContainer.innerHTML = '';
        previewContainer.classList.add('d-none');
    }
    if (triggerEl) triggerEl.classList.remove('d-none');
}

function openRollPhotoModal(event, rollId) {
    const card = document.getElementById(`rollCard_${rollId}`);
    const photoUrl = card?.dataset?.photoUrl || '';
    const photoName = card?.dataset?.photoName || 'Roll Photo';
    const modalEl = document.getElementById('modalRollPhotoPreview');
    const modalImg = document.getElementById('modalRollPhotoPreviewImg');
    const modalTitle = document.getElementById('modalRollPhotoPreviewTitle');
    if (photoUrl && modalEl && modalImg && window.bootstrap?.Modal) {
        if (event) event.preventDefault();
        modalImg.src = photoUrl;
        if (modalTitle) modalTitle.textContent = photoName;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        return false;
    }
    return true;
}

function setRollPhotoInlineError(rollId, message) {
    const trigger = document.getElementById(`rollPhotoTrigger_${rollId}`);
    const errorEl = document.getElementById(`rollPhotoError_${rollId}`);
    if (message) {
        if (trigger) trigger.classList.add('border-danger', 'text-danger');
        if (errorEl) {
            errorEl.textContent = message;
            errorEl.classList.remove('d-none');
        }
    } else {
        if (trigger) trigger.classList.remove('border-danger', 'text-danger');
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
        }
    }
}

function previewRollPhoto(input, rollId) {
    const card = document.getElementById(`rollCard_${rollId}`);
    if (!card) return;

    const file = input.files && input.files[0];

    if (file) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
        const allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowedExts.includes(ext) || (file.type && !allowedMimes.includes(file.type.toLowerCase()))) {
            input.value = '';
            delete card.dataset.photoUrl;
            delete card.dataset.photoName;
            resetRollPhotoPreview(rollId);
            setRollPhotoInlineError(rollId, 'Only JPG, PNG, or WEBP images allowed.');
            syncRollsTable();
            return;
        }
        if (file.size <= 0 || file.size > 5 * 1024 * 1024) {
            input.value = '';
            delete card.dataset.photoUrl;
            delete card.dataset.photoName;
            resetRollPhotoPreview(rollId);
            setRollPhotoInlineError(rollId, 'Image must be 5 MB or less.');
            syncRollsTable();
            return;
        }
        setRollPhotoInlineError(rollId, '');
        const reader = new FileReader();
        reader.onload = function(e) {
            const dataUrl = e.target.result;
            card.dataset.manualPhoto = '1';
            delete card.dataset.autoPhotoFetched;
            card.dataset.photoUrl = dataUrl;
            card.dataset.photoName = file.name;
            renderRollPhotoPreviewChip(rollId, dataUrl, file.name);
            syncRollsTable();
        };
        reader.readAsDataURL(file);
    } else {
        setRollPhotoInlineError(rollId, '');
        delete card.dataset.photoUrl;
        delete card.dataset.photoName;
        resetRollPhotoPreview(rollId);
        syncRollsTable();
    }
}

function clearRollPhoto(rollId) {
    const card = document.getElementById(`rollCard_${rollId}`);
    if (!card) return;
    card.dataset.manualPhoto = '1';
    delete card.dataset.autoPhotoFetched;
    const fileInput = card.querySelector('.roll-input-photo');
    if (fileInput) fileInput.value = '';
    const existingPhotoInput = card.querySelector('input[name$="[existing_photo]"]');
    if (existingPhotoInput) existingPhotoInput.value = '';
    delete card.dataset.photoUrl;
    delete card.dataset.photoName;
    resetRollPhotoPreview(rollId);
    syncRollsTable();
}

function switchSectionAction(section) {
    // Header quick action button removed per user request
}

function onRollGstTypeChange(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;

    const gstSelect = card.querySelector('.roll-input-gst');
    const gstType = gstSelect?.value || 'Exempted';
    const dynamicContainer = document.getElementById('gstDynamic_' + rollId);
    const sgstCol = document.getElementById('sgstCol_' + rollId);
    const cgstCol = document.getElementById('cgstCol_' + rollId);
    const igstCol = document.getElementById('igstCol_' + rollId);

    const hsnInput = card.querySelector('.roll-input-hsn');
    const hsnGst = parseFloat(hsnInput?.dataset?.hsnGstRate) || 0;

    const exemptBadge = document.getElementById('rollExemptBadge_' + rollId);
    if (gstType === 'Exempted') {
        // When Exempted: dynamic fields do NOT come
        if (dynamicContainer) dynamicContainer.classList.add('d-none');
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        // Show fields based on Image 2
        if (dynamicContainer) dynamicContainer.classList.remove('d-none');
        if (exemptBadge) exemptBadge.classList.add('d-none');

        const taxType = card.querySelector('.roll-input-tax-type')?.value || 'Percentage';
        const isPct = (taxType === 'Percentage');

        if (gstType === 'Both (CGST and SGST)') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.roll-input-sgst');
            const cgstInput = card.querySelector('.roll-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'CGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const cgstInput = card.querySelector('.roll-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(cgstInput.value) === 0 || !cgstInput.value)) {
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'SGST') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.roll-input-sgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'IGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.remove('d-none');

            const igstInput = card.querySelector('.roll-input-igst');
            if (isPct && hsnGst > 0 && (parseFloat(igstInput.value) === 0 || !igstInput.value)) {
                igstInput.value = hsnGst.toFixed(2);
            }
        }
    }

    syncRollsTable();
}

function onRollTaxInputTypeChange(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const taxType = card.querySelector('.roll-input-tax-type')?.value || 'Percentage';
    const isPct = (taxType === 'Percentage');

    const sgstLabel = card.querySelector('.roll-sgst-label');
    const cgstLabel = card.querySelector('.roll-cgst-label');
    const igstLabel = card.querySelector('.roll-igst-label');

    if (sgstLabel) sgstLabel.textContent = isPct ? 'SGST (%)' : 'SGST (₹)';
    if (cgstLabel) cgstLabel.textContent = isPct ? 'CGST (%)' : 'CGST (₹)';
    if (igstLabel) igstLabel.textContent = isPct ? 'IGST (%)' : 'IGST (₹)';

    syncRollsTable();
}

function onRollHsnChange(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const hsnInput = card.querySelector('.roll-input-hsn');
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    applyHsnRateToGstInputs(card, 'roll');
    onRollGstTypeChange(rollId);
}

function updateHsnRateNote(input) {
    if (!input) return;
    const note = input.parentElement.querySelector('.hsn-rate-note');
    if (note) {
        note.textContent = input.dataset.hsnRateNote || (input.value ? 'Verify the applicable GST rate for this classification.' : '');
    }
}

function applyHsnRateToGstInputs(card, prefix) {
    const taxType = card.querySelector(`.${prefix}-input-tax-type`)?.value || 'Percentage';
    if (taxType !== 'Percentage') return;

    const hsnInput = card.querySelector(`.${prefix}-input-hsn`);
    const rateText = hsnInput?.dataset?.hsnGstRate ?? '';
    const gstRate = rateText === '' ? null : Number(rateText);
    const sgstInput = card.querySelector(`.${prefix}-input-sgst`);
    const cgstInput = card.querySelector(`.${prefix}-input-cgst`);
    const igstInput = card.querySelector(`.${prefix}-input-igst`);

    [sgstInput, cgstInput, igstInput].forEach(input => {
        if (input) input.value = '';
    });

    if (gstRate === null || !Number.isFinite(gstRate) || gstRate < 0 || gstRate > 100) return;

    const gstSelect = card.querySelector(`.${prefix}-input-gst`);
    const globalGstType = document.getElementById('globalGstType')?.value || 'Exempted';
    let gstType = gstSelect?.value || 'Exempted';

    if (globalGstType === 'Exempted' || gstType === 'Exempted') {
        if (gstSelect) gstSelect.value = 'Exempted';
        return;
    }

    const halfRate = (gstRate / 2).toFixed(2);
    if (gstType === 'Both (CGST and SGST)') {
        if (sgstInput) sgstInput.value = halfRate;
        if (cgstInput) cgstInput.value = halfRate;
    } else if (gstType === 'CGST') {
        if (cgstInput) cgstInput.value = halfRate;
    } else if (gstType === 'SGST') {
        if (sgstInput) sgstInput.value = halfRate;
    } else if (gstType === 'IGST' && igstInput) {
        igstInput.value = gstRate.toFixed(2);
    }
}

function onRollHsnInput(rollId) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const hsnInput = card.querySelector('.roll-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'roll');
        onRollGstTypeChange(rollId);
    }
}

function onOtherGstTypeChange(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;

    const gstSelect = card.querySelector('.other-input-gst');
    const gstType = gstSelect?.value || 'Exempted';
    const dynamicContainer = document.getElementById('otherGstDynamic_' + otherId);
    const sgstCol = document.getElementById('otherSgstCol_' + otherId);
    const cgstCol = document.getElementById('otherCgstCol_' + otherId);
    const igstCol = document.getElementById('otherIgstCol_' + otherId);

    const hsnInput = card.querySelector('.other-input-hsn');
    const hsnGst = parseFloat(hsnInput?.dataset?.hsnGstRate) || 0;

    const exemptBadge = document.getElementById('otherExemptBadge_' + otherId);
    if (gstType === 'Exempted') {
        if (dynamicContainer) dynamicContainer.classList.add('d-none');
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        if (dynamicContainer) dynamicContainer.classList.remove('d-none');
        if (exemptBadge) exemptBadge.classList.add('d-none');

        const taxType = card.querySelector('.other-input-tax-type')?.value || 'Percentage';
        const isPct = (taxType === 'Percentage');

        if (gstType === 'Both (CGST and SGST)') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.other-input-sgst');
            const cgstInput = card.querySelector('.other-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'CGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const cgstInput = card.querySelector('.other-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(cgstInput.value) === 0 || !cgstInput.value)) {
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'SGST') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.other-input-sgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'IGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.remove('d-none');

            const igstInput = card.querySelector('.other-input-igst');
            if (isPct && hsnGst > 0 && (parseFloat(igstInput.value) === 0 || !igstInput.value)) {
                igstInput.value = hsnGst.toFixed(2);
            }
        }
    }
    syncOtherTable();
}

function onOtherTaxInputTypeChange(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;
    const taxType = card.querySelector('.other-input-tax-type')?.value || 'Percentage';
    const isPct = (taxType === 'Percentage');

    const sgstLabel = card.querySelector('.other-sgst-label');
    const cgstLabel = card.querySelector('.other-cgst-label');
    const igstLabel = card.querySelector('.other-igst-label');

    if (sgstLabel) sgstLabel.textContent = isPct ? 'SGST (%)' : 'SGST (₹)';
    if (cgstLabel) cgstLabel.textContent = isPct ? 'CGST (%)' : 'CGST (₹)';
    if (igstLabel) igstLabel.textContent = isPct ? 'IGST (%)' : 'IGST (₹)';

    syncOtherTable();
}

function onOtherHsnChange(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;
    const hsnInput = card.querySelector('.other-input-hsn');
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    applyHsnRateToGstInputs(card, 'other');
    onOtherGstTypeChange(otherId);
}

function onOtherHsnInput(otherId) {
    const card = document.getElementById('otherCard_' + otherId);
    if (!card) return;
    const hsnInput = card.querySelector('.other-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'other');
        onOtherGstTypeChange(otherId);
    }
}

function onFinishedGstTypeChange(fgId) {
    if (isProductAddingForm) {
        syncFinishedTable();
        return;
    }
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;

    const gstSelect = card.querySelector('.fg-input-gst');
    const gstType = gstSelect?.value || 'Exempted';
    const dynamicContainer = document.getElementById('fgGstDynamic_' + fgId);
    const sgstCol = document.getElementById('fgSgstCol_' + fgId);
    const cgstCol = document.getElementById('fgCgstCol_' + fgId);
    const igstCol = document.getElementById('fgIgstCol_' + fgId);

    const hsnInput = card.querySelector('.fg-input-hsn');
    const hsnGst = parseFloat(hsnInput?.dataset?.hsnGstRate) || 0;

    const exemptBadge = document.getElementById('fgExemptBadge_' + fgId);
    if (gstType === 'Exempted') {
        if (dynamicContainer) dynamicContainer.classList.add('d-none');
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        if (dynamicContainer) dynamicContainer.classList.remove('d-none');
        if (exemptBadge) exemptBadge.classList.add('d-none');

        const taxType = card.querySelector('.fg-input-tax-type')?.value || 'Percentage';
        const isPct = (taxType === 'Percentage');

        if (gstType === 'Both (CGST and SGST)') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.fg-input-sgst');
            const cgstInput = card.querySelector('.fg-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'CGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.remove('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const cgstInput = card.querySelector('.fg-input-cgst');
            if (isPct && hsnGst > 0 && (parseFloat(cgstInput.value) === 0 || !cgstInput.value)) {
                cgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'SGST') {
            if (sgstCol) sgstCol.classList.remove('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.add('d-none');

            const sgstInput = card.querySelector('.fg-input-sgst');
            if (isPct && hsnGst > 0 && (parseFloat(sgstInput.value) === 0 || !sgstInput.value)) {
                sgstInput.value = (hsnGst / 2).toFixed(2);
            }
        } else if (gstType === 'IGST') {
            if (sgstCol) sgstCol.classList.add('d-none');
            if (cgstCol) cgstCol.classList.add('d-none');
            if (igstCol) igstCol.classList.remove('d-none');

            const igstInput = card.querySelector('.fg-input-igst');
            if (isPct && hsnGst > 0 && (parseFloat(igstInput.value) === 0 || !igstInput.value)) {
                igstInput.value = hsnGst.toFixed(2);
            }
        }
    }
    syncFinishedTable();
}

function onFinishedTaxInputTypeChange(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    const taxType = card.querySelector('.fg-input-tax-type')?.value || 'Percentage';
    const isPct = (taxType === 'Percentage');

    const sgstLabel = card.querySelector('.fg-sgst-label');
    const cgstLabel = card.querySelector('.fg-cgst-label');
    const igstLabel = card.querySelector('.fg-igst-label');

    if (sgstLabel) sgstLabel.textContent = isPct ? 'SGST (%)' : 'SGST (₹)';
    if (cgstLabel) cgstLabel.textContent = isPct ? 'CGST (%)' : 'CGST (₹)';
    if (igstLabel) igstLabel.textContent = isPct ? 'IGST (%)' : 'IGST (₹)';

    syncFinishedTable();
}

function onFinishedHsnChange(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    const hsnInput = card.querySelector('.fg-input-hsn');
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const catalogGstRate = card.querySelector('.fg-input-catalog-gst-rate');
    const hsnRate = parseFloat(hsnInput?.dataset.hsnGstRate || '');
    if (catalogGstRate && Number.isFinite(hsnRate)) {
        catalogGstRate.value = hsnRate.toFixed(2);
    }
    applyHsnRateToGstInputs(card, 'fg');
    onFinishedGstTypeChange(fgId);
}

function onFinishedHsnInput(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    const hsnInput = card.querySelector('.fg-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'fg');
        onFinishedGstTypeChange(fgId);
    }
}

function getProductAddingConcernId() {
    const concernSelect = document.getElementById('billConcernId');
    return parseInt(concernSelect?.value || (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.selectedCid : 0), 10) || 0;
}

function getProductAddingScopedRows(rows) {
    if (!Array.isArray(rows)) return [];
    const concernId = getProductAddingConcernId();
    if (!concernId) return rows;
    return [...rows].sort((a, b) => {
        const aMatchesConcern = Number(a.concern_id) === concernId;
        const bMatchesConcern = Number(b.concern_id) === concernId;
        return Number(bMatchesConcern) - Number(aMatchesConcern);
    });
}

function getProductAddingScopedAttributeRows() {
    return Array.isArray(productAddingAttributes) ? productAddingAttributes : [];
}

function getProductAddingAttributeValues(type, categoryId = '', subcategoryId = '', subSubcategoryId = '') {
    const pushUnique = (target, seen, raw) => {
        const val = String(raw || '').trim();
        if (!val) return;
        const key = val.toLowerCase();
        if (!seen.has(key)) {
            seen.add(key);
            target.push(val);
        }
    };

    const subSubKey = String(subSubcategoryId || '').trim();
    const catKey = String(categoryId || '').trim();
    const subKey = String(subcategoryId || '').trim();

    // Priority 1: Item Name (sub_sub_category_id) specific values
    if (subSubKey) {
        const itemVals = [];
        const itemSeen = new Set();
        if (variantAttributesByHierarchy?.bySubSubcategory?.[subSubKey]?.[type]) {
            variantAttributesByHierarchy.bySubSubcategory[subSubKey][type].forEach(v => pushUnique(itemVals, itemSeen, v));
        }
        getProductAddingScopedAttributeRows().forEach(attribute => {
            if (String(attribute.attribute_type || '').toLowerCase() !== type) return;
            if (String(attribute.sub_sub_category_id || '') !== subSubKey) return;
            String(attribute.attribute_value || '').split(/[,;|]+/).forEach(v => pushUnique(itemVals, itemSeen, v));
        });
        if (itemVals.length > 0) {
            return itemVals;
        }
    }

    // Priority 2: Category / Subcategory specific values
    if (catKey) {
        const catVals = [];
        const catSeen = new Set();
        if (variantAttributesByHierarchy?.byCategory?.[catKey]?.[type]) {
            variantAttributesByHierarchy.byCategory[catKey][type].forEach(v => pushUnique(catVals, catSeen, v));
        }
        getProductAddingScopedAttributeRows().forEach(attribute => {
            if (String(attribute.attribute_type || '').toLowerCase() !== type) return;
            const attrCat = String(attribute.category_id || '');
            const attrSub = String(attribute.subcategory_id || '');
            if (attrCat !== catKey) return;
            if (subKey && attrSub && attrSub !== subKey) return;
            String(attribute.attribute_value || '').split(/[,;|]+/).forEach(v => pushUnique(catVals, catSeen, v));
        });
        if (catVals.length > 0) {
            return catVals;
        }
    }

    // Priority 3: Global fallback only when neither Item Name nor Category has specific values
    const globalVals = [];
    const globalSeen = new Set();
    getProductAddingScopedAttributeRows().forEach(attribute => {
        if (String(attribute.attribute_type || '').toLowerCase() !== type) return;
        if (attribute.category_id || attribute.subcategory_id || attribute.sub_sub_category_id) return;
        String(attribute.attribute_value || '').split(/[,;|]+/).forEach(v => pushUnique(globalVals, globalSeen, v));
    });
    return globalVals;
}

function buildProductAddingSubcategoryOptions(categoryId) {
    let html = '<option value="">-- Optional --</option>';
    const catIdStr = String(categoryId || '').trim();
    if (!catIdStr) return html;
    getProductAddingScopedRows(productAddingSubcategories)
        .filter(sub => String(sub.category_id) === catIdStr)
        .forEach(sub => {
            html += `<option value="${escapeHtml(sub.id)}">${escapeHtml(sub.name)}</option>`;
        });
    return html;
}

function buildProductAddingSubSubcategoryOptions(subcategoryId) {
    let html = '<option value="">-- Optional --</option>';
    const subIdStr = String(subcategoryId || '').trim();
    if (!subIdStr) return html;
    getProductAddingScopedRows(productAddingSubSubcategories)
        .filter(ss => String(ss.subcategory_id) === subIdStr)
        .forEach(ss => {
            html += `<option value="${escapeHtml(ss.id)}">${escapeHtml(ss.name)}</option>`;
        });
    return html;
}

function buildProductAddingCategoryOptions() {
    let html = '<option value="">-- Select category --</option>';
    const activeConcernId = getProductAddingConcernId();
    const seenNames = new Set();
    getProductAddingScopedRows(productAddingCategories).forEach(category => {
        if (!activeConcernId) {
            const key = String(category.name || '').trim().toLowerCase();
            if (seenNames.has(key)) return;
            seenNames.add(key);
        }
        html += `<option value="${escapeHtml(category.id)}" data-concern-id="${escapeHtml(category.concern_id || '')}">${escapeHtml(category.name)}</option>`;
    });
    return html;
}

function buildProductAddingAttributeSelect(type, id, label) {
    const values = getProductAddingAttributeValues(type);
    if (values.length === 0) {
        return `<div class="col-md-3">
            <label class="form-label small fw-semibold">${escapeHtml(label)} <span class="text-danger">*</span></label>
            <input type="text" name="finished_goods[${id}][${type}]" class="form-control form-control-sm fg-input-product-attribute" data-attribute-type="${escapeHtml(type)}" required>
        </div>`;
    }
    let options = `<option value="">-- Select ${escapeHtml(label.toLowerCase())} --</option>`;
    values.forEach(value => {
        options += `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`;
    });
    return `<div class="col-md-3">
        <label class="form-label small fw-semibold">${escapeHtml(label)} <span class="text-danger">*</span></label>
        <select name="finished_goods[${id}][${type}]" class="form-select form-select-sm fg-input-product-attribute" data-attribute-type="${escapeHtml(type)}" required>${options}</select>
    </div>`;
}

function getProductAddingMatrixAttributeTypes(categoryId = '', subcategoryId = '', subSubcategoryId = '') {
    const reservedTypes = [
        'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
        'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'hsn_code', 'variant', 'style_code',
        'category_id', 'subcategory_id', 'sub_sub_category_id', 'catalog_gst_rate', 'tax_mode', 'gst',
        'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst', 'mrp', 'selling_price',
        'weight', 'allocated_qty', 'custom_attributes', 'catalog_style_name', 'variant_name', 'brand_name'
    ];
    const types = ['color', 'size'];
    const addType = (rawType) => {
        const type = String(rawType || '').toLowerCase().trim();
        if (type && !reservedTypes.includes(type) && !types.includes(type)) {
            types.push(type);
        }
    };

    const catKey = String(categoryId || '').trim();
    const subKey = String(subcategoryId || '').trim();
    const subSubKey = String(subSubcategoryId || '').trim();
    if (!catKey && !subKey && !subSubKey) {
        return types;
    }

    getProductAddingScopedAttributeRows().forEach(attribute => {
        const attrCat = String(attribute.category_id || '');
        const attrSub = String(attribute.subcategory_id || '');
        const attrSubSub = String(attribute.sub_sub_category_id || '');
        if (!attrCat && !attrSub && !attrSubSub) return;
        if (catKey && attrCat && attrCat !== catKey) return;
        if (subKey && attrSub && attrSub !== subKey) return;
        if (subSubKey && attrSubSub && attrSubSub !== subSubKey) return;
        addType(attribute.attribute_type);
    });

    if (subSubKey && variantAttributesByHierarchy?.bySubSubcategory?.[subSubKey]) {
        Object.keys(variantAttributesByHierarchy.bySubSubcategory[subSubKey]).forEach(addType);
    } else if (catKey && variantAttributesByHierarchy?.byCategory?.[catKey]) {
        Object.keys(variantAttributesByHierarchy.byCategory[catKey]).forEach(addType);
    }

    return types;
}

function getProductAddingOtherAttributeTypes() {
    const reservedTypes = [
        'size', 'color', 'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
        'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'hsn_code', 'variant', 'style_code',
        'category_id', 'subcategory_id', 'sub_sub_category_id', 'catalog_gst_rate', 'tax_mode', 'gst',
        'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst', 'mrp', 'selling_price',
        'weight', 'allocated_qty', 'custom_attributes', 'catalog_style_name', 'variant_name', 'brand_name'
    ];
    return [...new Set(getProductAddingScopedAttributeRows()
        .map(attribute => String(attribute.attribute_type || '').toLowerCase().trim())
        .filter(type => type && type !== 'size' && type !== 'color' && !reservedTypes.includes(type)))];
}

function buildProductAddingVariantAttributeCell(type, cardId, rowIndex) {
    const row = document.getElementById(`fgVariantRow_${cardId}_${rowIndex}`);
    const categoryId = resolveProductAddingCategoryId(row?.querySelector('.fg-variant-category')?.value || '');
    const subcategoryId = resolveProductAddingSubcategoryId(categoryId, row?.querySelector('.fg-variant-subcategory')?.value || '');
    const subSubcategoryId = resolveProductAddingSubSubcategoryId(subcategoryId, row?.querySelector('.fg-variant-sub-subcategory')?.value || '');
    const values = getProductAddingAttributeValues(type, categoryId, subcategoryId, subSubcategoryId);
    const name = `finished_goods[${cardId}][variants][${rowIndex}][${type}]`;
    const required = false;
    const label = type.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());

    if (type === 'size') {
        const datalistId = `fgSizeDatalist_${cardId}_${rowIndex}`;
        const optionsHtml = values.map(value => `<option value="${escapeHtml(value)}"></option>`).join('');
        return `<td data-label="${escapeHtml(label)}" data-attribute-cell="${escapeHtml(type)}">
            <input type="text" name="${escapeHtml(name)}" class="form-control form-control-sm fg-variant-attribute" data-attribute-type="size" list="${datalistId}" placeholder="Type or select size..." autocomplete="off" aria-label="${escapeHtml(label)}" oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex})" onchange="updateProductAddingVariantRow(${cardId}, ${rowIndex})">
            <datalist id="${datalistId}">${optionsHtml}</datalist>
        </td>`;
    }

    if (values.length === 0) {
        return `<td data-label="${escapeHtml(label)}" data-attribute-cell="${escapeHtml(type)}"><div class="fg-variant-attribute-control">
            <input type="text" name="${escapeHtml(name)}" class="form-control form-control-sm fg-variant-attribute" data-attribute-type="${escapeHtml(type)}" aria-label="${escapeHtml(label)}" ${required ? 'required' : ''} oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex})">
            <button type="button" class="btn btn-outline-primary btn-sm" data-attribute-type="${escapeHtml(type)}" title="Save this ${escapeHtml(label.toLowerCase())} as an option" aria-label="Save ${escapeHtml(label.toLowerCase())} as an option" onclick="saveProductAddingAttributeValue(this.dataset.attributeType, this.parentElement.querySelector('[data-attribute-type]')?.value, ${cardId}, ${rowIndex})"><i class="bi bi-plus-lg"></i></button>
        </div></td>`;
    }
    let options = `<option value="">-- ${escapeHtml(label)} --</option>`;
    values.forEach(value => {
        options += `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`;
    });
    if (!['color', 'size'].includes(type)) {
        options += '<option value="__add_new_attribute_value__">+ Add New Value...</option>';
    }
    return `<td data-label="${escapeHtml(label)}" data-attribute-cell="${escapeHtml(type)}"><select name="${escapeHtml(name)}" class="form-select form-select-sm fg-variant-attribute" data-attribute-type="${escapeHtml(type)}" aria-label="${escapeHtml(label)}" ${required ? 'required' : ''} onchange="handleProductAddingAttributeChange(this, ${cardId}, ${rowIndex})">${options}</select></td>`;
}

function syncProductAddingCardAttributeColumns(cardId, extraTypes = []) {
    if (!isProductAddingForm) return;
    const card = document.getElementById('finishedCard_' + cardId);
    if (!card) return;
    const headerRow = card.querySelector('.fg-variant-matrix thead tr');
    if (!headerRow) return;

    const reservedAttrTypes = new Set([
        'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
        'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'hsn_code', 'variant', 'style_code',
        'category_id', 'subcategory_id', 'sub_sub_category_id', 'catalog_gst_rate', 'tax_mode', 'gst',
        'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst', 'mrp', 'selling_price',
        'weight', 'allocated_qty', 'custom_attributes', 'catalog_style_name', 'variant_name', 'brand_name'
    ]);
    const desiredTypes = ['color', 'size'];
    const addType = (t) => {
        const norm = String(t || '').toLowerCase().trim();
        if (norm && !reservedAttrTypes.has(norm) && !desiredTypes.includes(norm)) desiredTypes.push(norm);
    };
    extraTypes.forEach(addType);

    const rows = [...card.querySelectorAll('.fg-variant-row')];
    rows.forEach(row => {
        const categoryId = resolveProductAddingCategoryId(row.querySelector('.fg-variant-category')?.value || '');
        const subcategoryId = resolveProductAddingSubcategoryId(categoryId, row.querySelector('.fg-variant-subcategory')?.value || '');
        const subSubcategoryId = resolveProductAddingSubSubcategoryId(subcategoryId, row.querySelector('.fg-variant-sub-subcategory')?.value || '');
        getProductAddingMatrixAttributeTypes(categoryId, subcategoryId, subSubcategoryId).forEach(addType);
        row.querySelectorAll('.fg-variant-attribute').forEach(ctrl => {
            if (String(ctrl.value || '').trim() !== '') {
                addType(ctrl.dataset.attributeType);
            }
        });
    });

    headerRow.querySelectorAll('th[data-attribute-type]').forEach(th => th.remove());
    const anchorHeader = [...headerRow.children].find(cell => {
        const txt = cell.textContent.trim().toUpperCase();
        return txt.startsWith('WEIGHT') || txt.startsWith('QTY');
    });
    desiredTypes.forEach(type => {
        const th = document.createElement('th');
        th.dataset.attributeType = type;
        th.textContent = type.replace(/_/g, ' ').toUpperCase();
        if (anchorHeader) headerRow.insertBefore(th, anchorHeader);
        else headerRow.appendChild(th);
    });

    rows.forEach(row => {
        const rowIndex = parseInt(row.dataset.rowIndex, 10);
        const existingValues = {};
        row.querySelectorAll('.fg-variant-attribute').forEach(ctrl => {
            const t = String(ctrl.dataset.attributeType || '').toLowerCase().trim();
            if (t) existingValues[t] = ctrl.value || '';
        });

        row.querySelectorAll('td[data-attribute-cell]').forEach(td => td.remove());
        const anchorCell = row.querySelector('.fg-variant-weight')?.closest('td')
            || row.querySelector('.fg-variant-qty')?.closest('td');

        desiredTypes.forEach(type => {
            const tpl = document.createElement('template');
            tpl.innerHTML = buildProductAddingVariantAttributeCell(type, cardId, rowIndex).trim();
            const td = tpl.content.firstElementChild;
            if (!td) return;
            const newCtrl = td.querySelector('.fg-variant-attribute');
            const prevVal = existingValues[type] || '';
            if (newCtrl && prevVal !== '') {
                if (newCtrl.tagName === 'SELECT' && ![...newCtrl.options].some(o => o.value === prevVal)) {
                    const addNewOpt = [...newCtrl.options].find(o => o.value === '__add_new_attribute_value__');
                    newCtrl.add(new Option(prevVal, prevVal), addNewOpt ? addNewOpt.index : undefined);
                }
                newCtrl.value = prevVal;
                if (newCtrl.tagName === 'SELECT') newCtrl.dataset.previousValue = prevVal;
            }
            if (anchorCell) row.insertBefore(td, anchorCell);
            else row.appendChild(td);
        });
    });
    if (typeof refreshProductAddingAttributeSelectors === 'function') {
        refreshProductAddingAttributeSelectors();
    }
}

let addAttrTargetCardId = null;

function promptAddProductAddingAttribute(fgId) {
    addAttrTargetCardId = fgId;
    const nameInput = document.getElementById('addAttrModalName');
    const valuesInput = document.getElementById('addAttrModalValues');
    const errorEl = document.getElementById('addAttrModalError');
    if (nameInput) nameInput.value = '';
    if (valuesInput) valuesInput.value = '';
    if (errorEl) {
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
    }
    const modalEl = document.getElementById('addProductAttributeModal');
    if (modalEl && window.bootstrap?.Modal) {
        const instance = bootstrap.Modal.getOrCreateInstance(modalEl);
        instance.show();
        setTimeout(() => nameInput?.focus(), 180);
    }
}

async function submitAddProductAttributeModal() {
    const fgId = addAttrTargetCardId;
    const nameInput = document.getElementById('addAttrModalName');
    const valuesInput = document.getElementById('addAttrModalValues');
    const errorEl = document.getElementById('addAttrModalError');
    const showErr = (msg) => {
        if (!errorEl) return;
        errorEl.textContent = msg;
        errorEl.classList.remove('d-none');
    };
    if (errorEl) errorEl.classList.add('d-none');

    const trimmedLabel = (nameInput?.value || '').trim();
    if (!trimmedLabel) {
        showErr('Enter an attribute name.');
        nameInput?.focus();
        return;
    }

    let type = trimmedLabel.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    if (/^[0-9]/.test(type)) type = `attribute_${type}`;
    if (!type || type.length > 50) {
        showErr('Use an attribute name that is at most 50 characters.');
        nameInput?.focus();
        return;
    }
    const reservedTypes = [
        'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
        'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'hsn_code', 'variant', 'style_code',
        'category_id', 'subcategory_id', 'sub_sub_category_id', 'catalog_gst_rate', 'tax_mode', 'gst',
        'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst', 'mrp', 'selling_price',
        'weight', 'allocated_qty', 'custom_attributes', 'catalog_style_name', 'variant_name', 'brand_name'
    ];
    if (reservedTypes.includes(type)) {
        showErr('That name is reserved for a built-in product field. Use the existing field instead.');
        nameInput?.focus();
        return;
    }
    if (type !== 'size' && type !== 'color' && getProductAddingOtherAttributeTypes().includes(type)) {
        showErr('That attribute already exists. Use + Add Value instead.');
        nameInput?.focus();
        return;
    }

    const values = [...new Set((valuesInput?.value || '').split(/[,;|]+/).map(v => v.trim()).filter(Boolean))];
    if (!values.length) {
        showErr(`Enter at least one initial value for ${trimmedLabel}.`);
        valuesInput?.focus();
        return;
    }

    const btn = document.getElementById('btnCreateProductAttribute');
    const prevHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Adding...';
    }

    const firstRow = document.querySelector(`#finishedCard_${fgId} .fg-variant-row`);
    const firstRowIndex = firstRow ? parseInt(firstRow.dataset.rowIndex, 10) : null;
    try {
        for (const val of values) {
            await saveProductAddingAttributeValue(type, val, fgId, firstRowIndex, trimmedLabel);
        }
        const modalEl = document.getElementById('addProductAttributeModal');
        if (modalEl && window.bootstrap?.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = prevHtml;
        }
    }
}

function handleProductAddingAttributeChange(select, fgId, rowIndex) {
    if (select.value === '__add_new_attribute_value__') {
        const previousValue = select.dataset.previousValue || '';
        select.value = previousValue;
        const value = window.prompt(`New ${select.dataset.attributeType.replace(/_/g, ' ')} value:`);
        if (value === null) return;
        saveProductAddingAttributeValue(select.dataset.attributeType, value, fgId, rowIndex);
        return;
    }
    select.dataset.previousValue = select.value;
    updateProductAddingVariantRow(fgId, rowIndex);
}

function ensureProductAddingAttributeColumn(type, preferredCardId, preferredRowIndex, preferredValue) {
    document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(card => {
        const header = card.querySelector('.fg-variant-matrix thead tr');
        if (!header) return;
        const hasHeader = [...header.querySelectorAll('th[data-attribute-type]')]
            .some(cell => cell.dataset.attributeType === type);
        if (!hasHeader) {
            const th = document.createElement('th');
            th.dataset.attributeType = type;
            th.textContent = type.replace(/_/g, ' ').toUpperCase();
            const quantityHeader = [...header.children].find(cell => cell.textContent.trim().startsWith('QTY'));
            if (quantityHeader) header.insertBefore(th, quantityHeader);
        }

        card.querySelectorAll('.fg-variant-row').forEach(row => {
            const rowTypeControl = [...row.querySelectorAll('.fg-variant-attribute')]
                .find(control => control.dataset.attributeType === type);
            if (rowTypeControl) return;
            const rowIndex = parseInt(row.dataset.rowIndex, 10);
            const cellTemplate = document.createElement('template');
            cellTemplate.innerHTML = buildProductAddingVariantAttributeCell(type, parseInt(card.id.replace('finishedCard_', ''), 10), rowIndex).trim();
            const quantityCell = row.querySelector('.fg-variant-qty')?.closest('td');
            if (quantityCell && cellTemplate.content.firstElementChild) {
                row.insertBefore(cellTemplate.content.firstElementChild, quantityCell);
            }
        });
    });

    const targetRow = document.getElementById(`fgVariantRow_${preferredCardId}_${preferredRowIndex}`);
    const targetControl = targetRow && [...targetRow.querySelectorAll('.fg-variant-attribute')]
        .find(control => control.dataset.attributeType === type);
    if (targetControl && preferredValue) {
        targetControl.value = preferredValue;
        if (targetControl.tagName === 'SELECT') targetControl.dataset.previousValue = preferredValue;
    }
}

async function saveProductAddingAttributeValue(type, rawValue, fgId, rowIndex, attributeName = '') {
    const value = String(rawValue || '').trim();
    if (!value) {
        alert('Enter an attribute value before saving.');
        return;
    }
    if (value.length > 100) {
        alert('Attribute values must be 100 characters or fewer.');
        return;
    }

    const formData = new FormData();
    formData.append('csrf_token', document.querySelector('#formPurchaseBill input[name="csrf_token"]')?.value || '');
    formData.append('concern_id', String(getProductAddingConcernId()));
    formData.append('attribute_type', type);
    formData.append('attribute_name', attributeName || type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase()));
    formData.append('attribute_value', value);
    const targetRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (targetRow) {
        const categoryId = resolveProductAddingCategoryId(targetRow.querySelector('.fg-variant-category')?.value || '');
        const subcategoryId = resolveProductAddingSubcategoryId(categoryId, targetRow.querySelector('.fg-variant-subcategory')?.value || '');
        const subSubcategoryId = resolveProductAddingSubSubcategoryId(subcategoryId, targetRow.querySelector('.fg-variant-sub-subcategory')?.value || '');
        if (categoryId) formData.append('category_id', categoryId);
        if (subcategoryId) formData.append('subcategory_id', subcategoryId);
        if (subSubcategoryId) formData.append('sub_sub_category_id', subSubcategoryId);
    }

    try {
        const response = await fetch(quickAttributeSaveUrl, {
            method: 'POST',
            body: formData,
            headers: { Accept: 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || !result.success || !result.attribute_value) {
            throw new Error(result.message || 'Unable to save this attribute value.');
        }

        if (!productAddingAttributes.some(attribute =>
            String(attribute.attribute_type || '').toLowerCase() === type &&
            String(attribute.attribute_value || '').trim().toLowerCase() === String(result.attribute_value).trim().toLowerCase() &&
            (parseInt(attribute.concern_id, 10) || 0) === (parseInt(result.concern_id, 10) || 0)
        )) {
            productAddingAttributes.push({
                concern_id: result.concern_id,
                category_id: result.category_id,
                subcategory_id: result.subcategory_id,
                sub_sub_category_id: result.sub_sub_category_id,
                attribute_type: result.attribute_type,
                attribute_name: result.attribute_name,
                attribute_value: result.attribute_value
            });
        }

        if (typeof refreshProductAddingAttributeSelectors === 'function') {
        refreshProductAddingAttributeSelectors();
    }
        ensureProductAddingAttributeColumn(type, fgId, rowIndex, result.attribute_value);
        document.querySelectorAll('#finishedGoodsContainer .fg-variant-row').forEach(row => {
            const rowCardId = parseInt(row.closest('.finished-card')?.id.replace('finishedCard_', ''), 10);
            const rowIndexValue = parseInt(row.dataset.rowIndex, 10);
            const control = [...row.querySelectorAll('.fg-variant-attribute')]
                .find(input => input.dataset.attributeType === type);
            if (!control) return;
            const oldValue = control.value;
            if (control.tagName === 'INPUT') {
                const cellTemplate = document.createElement('template');
                cellTemplate.innerHTML = buildProductAddingVariantAttributeCell(type, rowCardId, rowIndexValue).trim();
                const replacement = cellTemplate.content.firstElementChild;
                const newControl = replacement?.querySelector('.fg-variant-attribute');
                if (!replacement || !newControl) return;
                if (newControl.tagName === 'SELECT' && oldValue && ![...newControl.options].some(option => option.value === oldValue)) return;
                newControl.value = rowCardId === parseInt(fgId, 10) && rowIndexValue === parseInt(rowIndex, 10)
                    ? result.attribute_value
                    : oldValue;
                if (newControl.tagName === 'SELECT') newControl.dataset.previousValue = newControl.value;
                control.closest('td').replaceWith(replacement);
            } else {
                if (![...control.options].some(option => option.value === result.attribute_value)) {
                    const addNewOption = [...control.options].find(option => option.value === '__add_new_attribute_value__');
                    control.add(new Option(result.attribute_value, result.attribute_value), addNewOption ? addNewOption.index : undefined);
                }
                if (rowCardId === parseInt(fgId, 10) && rowIndexValue === parseInt(rowIndex, 10)) {
                    control.value = result.attribute_value;
                }
                control.dataset.previousValue = control.value;
            }
            updateProductAddingVariantRow(rowCardId, rowIndexValue);
        });
        syncFinishedTable();
    } catch (error) {
        alert(error.message || 'Unable to save this attribute value.');
    }
}

function ensureProductAddingHierarchyDatalists() {
    const ids = ['fgCategoryDatalist', 'fgSubcategoryDatalist', 'fgSubSubcategoryDatalist', 'fgBrandDatalist'];
    ids.forEach(id => {
        if (!document.getElementById(id)) {
            const dl = document.createElement('datalist');
            dl.id = id;
            document.body.appendChild(dl);
        }
    });
    const brandDl = document.getElementById('fgBrandDatalist');
    if (brandDl && !brandDl.dataset.seeded) {
        brandDl.dataset.seeded = '1';
        const initialBrands = (window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.initialBrands : []);
        brandDl.innerHTML = initialBrands.map(name => `<option value="${escapeHtml(name)}">`).join('');
    }
}

function resolveProductAddingCategoryId(value) {
    const v = String(value || '').trim();
    if (!v) return '';
    const rows = getProductAddingScopedRows(productAddingCategories);
    const byId = rows.find(item => String(item.id) === v);
    if (byId) return String(byId.id);
    const lower = v.toLowerCase();
    const byName = rows.find(item => String(item.name || '').trim().toLowerCase() === lower);
    return byName ? String(byName.id) : '';
}

function resolveProductAddingSubcategoryId(categoryId, value) {
    const v = String(value || '').trim();
    if (!v) return '';
    const rows = getProductAddingScopedRows(productAddingSubcategories);
    const catIdStr = String(categoryId || '').trim();
    const filtered = catIdStr ? rows.filter(item => String(item.category_id) === catIdStr) : rows;
    const byId = filtered.find(item => String(item.id) === v);
    if (byId) return String(byId.id);
    const lower = v.toLowerCase();
    const byName = filtered.find(item => String(item.name || '').trim().toLowerCase() === lower);
    return byName ? String(byName.id) : '';
}

function resolveProductAddingSubSubcategoryId(subcategoryId, value) {
    const v = String(value || '').trim();
    if (!v) return '';
    const rows = getProductAddingScopedRows(productAddingSubSubcategories);
    const subIdStr = String(subcategoryId || '').trim();
    const filtered = subIdStr ? rows.filter(item => String(item.subcategory_id) === subIdStr) : rows;
    const byId = filtered.find(item => String(item.id) === v);
    if (byId) return String(byId.id);
    const lower = v.toLowerCase();
    const byName = filtered.find(item => String(item.name || '').trim().toLowerCase() === lower);
    return byName ? String(byName.id) : '';
}

function refreshProductAddingHierarchyDatalists(categoryName = '', subcategoryName = '') {
    ensureProductAddingHierarchyDatalists();
    const catDl = document.getElementById('fgCategoryDatalist');
    const subDl = document.getElementById('fgSubcategoryDatalist');
    const subSubDl = document.getElementById('fgSubSubcategoryDatalist');
    const cats = getProductAddingScopedRows(productAddingCategories);
    if (catDl) {
        const seen = new Set();
        catDl.innerHTML = cats.filter(category => {
            const key = String(category.name || '').trim().toLowerCase();
            if (!key || seen.has(key)) return false;
            seen.add(key);
            return true;
        }).map(c => `<option value="${escapeHtml(c.name)}"></option>`).join('');
    }
    const catNameLower = String(categoryName || '').trim().toLowerCase();
    const matchingCatIds = catNameLower
        ? new Set(cats.filter(c => String(c.id) === String(categoryName).trim() || String(c.name || '').trim().toLowerCase() === catNameLower).map(c => String(c.id)))
        : null;
    const subs = getProductAddingScopedRows(productAddingSubcategories)
        .filter(s => !matchingCatIds || matchingCatIds.has(String(s.category_id)));
    if (subDl) {
        const seen = new Set();
        subDl.innerHTML = subs.filter(s => {
            const key = String(s.name || '').trim().toLowerCase();
            if (!key || seen.has(key)) return false;
            seen.add(key);
            return true;
        }).map(s => `<option value="${escapeHtml(s.name)}"></option>`).join('');
    }
    const subNameLower = String(subcategoryName || '').trim().toLowerCase();
    const matchingSubIds = subNameLower
        ? new Set(subs.filter(s => String(s.id) === String(subcategoryName).trim() || String(s.name || '').trim().toLowerCase() === subNameLower).map(s => String(s.id)))
        : null;
    const subSubs = getProductAddingScopedRows(productAddingSubSubcategories)
        .filter(ss => !matchingSubIds || matchingSubIds.has(String(ss.subcategory_id)));
    if (subSubDl) {
        const seen = new Set();
        subSubDl.innerHTML = subSubs.filter(ss => {
            const key = String(ss.name || '').trim().toLowerCase();
            if (!key || seen.has(key)) return false;
            seen.add(key);
            return true;
        }).map(ss => `<option value="${escapeHtml(ss.name)}"></option>`).join('');
    }
}

function buildProductAddingVariantRow(cardId, rowIndex, options = {}) {
    if (!options.skipDatalistRefresh) {
        refreshProductAddingHierarchyDatalists();
    }
    const dynamicAttributeCells = getProductAddingMatrixAttributeTypes()
        .map(type => buildProductAddingVariantAttributeCell(type, cardId, rowIndex))
        .join('');
    const prefix = `finished_goods[${cardId}][variants][${rowIndex}]`;
    const globalTax = getGlobalTaxSettings();
    return `
        <tr id="fgVariantRow_${cardId}_${rowIndex}" class="fg-variant-row">
            <td data-label="Category">
                <input type="hidden" name="${prefix}[bill_item_id]" class="fg-variant-bill-item-id">
                <input type="hidden" name="${prefix}[tax_mode]" class="fg-variant-tax-mode" value="${escapeHtml(globalTax.taxMode)}">
                <input type="hidden" name="${prefix}[gst_type]" class="fg-variant-gst-type" value="${escapeHtml(globalTax.gstType)}">
                <input type="hidden" name="${prefix}[gst_rate]" class="fg-variant-gst-rate-saved">
                <input type="hidden" name="${prefix}[variant_name]" class="fg-variant-name">
                <input type="text" name="${prefix}[category_name]" class="form-control form-control-sm fg-variant-category" required placeholder="Type category..." autocomplete="off" onfocus="refreshProductAddingHierarchyDatalists(this.value, '')" oninput="onFinishedVariantCategoryChange(${cardId}, ${rowIndex}, false)" onchange="onFinishedVariantCategoryChange(${cardId}, ${rowIndex}, true)">
            </td>
            <td data-label="Subcategory"><input type="text" name="${prefix}[subcategory_name]" class="form-control form-control-sm fg-variant-subcategory" placeholder="Type subcategory..." autocomplete="off" onfocus="onFinishedVariantSubcategoryFocus(${cardId}, ${rowIndex})" oninput="onFinishedVariantSubcategoryChange(${cardId}, ${rowIndex}, false)" onchange="onFinishedVariantSubcategoryChange(${cardId}, ${rowIndex}, true)"></td>
            <td data-label="Item Name"><input type="text" name="${prefix}[sub_subcategory_name]" class="form-control form-control-sm fg-variant-sub-subcategory" required placeholder="Type Item Name..." autocomplete="off" onfocus="onFinishedVariantSubSubcategoryFocus(${cardId}, ${rowIndex})" oninput="onFinishedVariantSubSubcategoryChange(${cardId}, ${rowIndex}, false)" onchange="onFinishedVariantSubSubcategoryChange(${cardId}, ${rowIndex}, true)"></td>
            <td data-label="Brand Name"><input type="text" name="${prefix}[brand_name]" class="form-control form-control-sm fg-variant-brand-name" list="fgBrandDatalist" maxlength="100" placeholder="Optional..." autocomplete="off"></td>
            ${dynamicAttributeCells}
            <td data-label="Weight (kg)"><input type="number" step="0.001" min="0" name="${prefix}[weight]" class="form-control form-control-sm text-center fg-variant-weight" placeholder="0.000"></td>
            <td data-label="Quantity">
                <input type="number" step="1" min="1" name="${prefix}[quantity]" class="form-control form-control-sm text-center fg-variant-qty" required oninput="syncFinishedTable()">
            </td>
            <td data-label="HSN Code">
                <input type="text" name="${prefix}[hsn]" class="form-control form-control-sm font-monospace fg-variant-hsn" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} placeholder="Optional..." autocomplete="off" oninput="onFinishedVariantHsnChange(${cardId}, ${rowIndex})" onchange="onFinishedVariantHsnChange(${cardId}, ${rowIndex})">
            </td>
            <td data-label="GST %"><div class="input-group input-group-sm">
                <input type="number" step="0.01" min="0" max="100" name="${prefix}[catalog_gst_rate]" class="form-control fg-variant-gst-rate" value="" placeholder="—" readonly aria-label="GST rate from HSN code">
                <span class="input-group-text">%</span>
            </div></td>
            <td data-label="Purchase Cost (₹)"><input type="number" step="0.01" min="0" name="${prefix}[purchase_cost]" class="form-control form-control-sm fg-variant-purchase-cost" placeholder="0.00" oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex}); syncFinishedTable()" onblur="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)" onchange="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)"><div class="invalid-feedback small"></div></td>
            <td data-label="MRP (₹)"><input type="number" step="0.01" min="0.01" name="${prefix}[mrp]" class="form-control form-control-sm fg-variant-mrp" required oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex})" onblur="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)" onchange="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)"><div class="invalid-feedback small"></div></td>
            <td data-label="Selling price (₹)"><input type="number" step="0.01" min="0.01" name="${prefix}[selling_price]" class="form-control form-control-sm fg-variant-selling" required oninput="updateProductAddingVariantRow(${cardId}, ${rowIndex}); syncFinishedTable()" onblur="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)" onchange="updateProductAddingVariantRow(${cardId}, ${rowIndex}, true)"><div class="invalid-feedback small"></div></td>
            <td data-label="Purchase Date"><input type="date" name="${prefix}[purchase_date]" class="form-control form-control-sm fg-variant-purchase-date" title="Optional Purchase Date"></td>
            <td data-label="Expiry Date"><input type="date" name="${prefix}[expiry_date]" class="form-control form-control-sm fg-variant-expiry-date" title="Optional Expiry Date"></td>
            <td data-label="Actions" class="text-center"><button type="button" class="btn btn-outline-danger btn-sm" aria-label="Remove variant" onclick="removeFinishedVariantRow(${cardId}, ${rowIndex})"><i class="bi bi-trash3"></i></button></td>
        </tr>`;
}

let quickAddAttrTargetCardId = null;

function openQuickAddAttributeValueModal(cardId) {
    quickAddAttrTargetCardId = cardId;
    const container = document.getElementById(`fgVariantAttributeSelections_${cardId}`);
    const firstRow = document.getElementById(`fgVariantRow_${cardId}_1`);
    const categoryId = firstRow?.querySelector('.fg-variant-category')?.value || '';
    const subcategoryId = firstRow?.querySelector('.fg-variant-subcategory')?.value || '';
    const subSubcategoryId = firstRow?.querySelector('.fg-variant-sub-subcategory')?.value || '';
    const types = getProductAddingMatrixAttributeTypes();
    const rowsEl = document.getElementById('quickAddAttrRowsContainer');
    const subtitleEl = document.getElementById('quickAddAttrModalSubtitle');
    if (!rowsEl) return;

    let totalSelectedInCard = 0;
    const attrMeta = types.map(type => {
        const label = type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase());
        const control = container?.querySelector(`[data-variant-attribute-selector="${type}"]`);
        let selectedCount = 0;
        if (control) {
            selectedCount = control.matches('.fg-attribute-picker')
                ? control.querySelectorAll('[data-variant-attribute-option]:checked').length
                : control.value.split(/[,;|]+/).map(v => v.trim()).filter(Boolean).length;
        }
        if (selectedCount > 0) totalSelectedInCard++;
        const existingValues = getProductAddingAttributeValues(type, categoryId, subcategoryId, subSubcategoryId);
        return { type, label, selectedCount, existingCount: existingValues.length };
    });

    if (subtitleEl) {
        subtitleEl.textContent = `Garment #${cardId} • ${types.length} attribute${types.length === 1 ? '' : 's'} available, ${totalSelectedInCard} currently selected`;
    }

    rowsEl.innerHTML = attrMeta.map((item, idx) => {
        const isChecked = totalSelectedInCard > 0 ? item.selectedCount > 0 : idx === 0;
        return `<div class="border rounded-3 p-3 bg-white shadow-sm" data-quick-attr-row="${escapeHtml(item.type)}">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <label class="form-check d-flex align-items-center gap-2 mb-0" style="cursor:pointer;">
                    <input class="form-check-input mt-0" type="checkbox" data-quick-attr-check="${escapeHtml(item.type)}" ${isChecked ? 'checked' : ''} onchange="updateQuickAddAttributeModalSummary()">
                    <span class="fw-semibold text-dark">${escapeHtml(item.label)}</span>
                </label>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge ${item.selectedCount > 0 ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border'}">
                        ${item.selectedCount} selected
                    </span>
                    <span class="badge bg-light text-muted border">${item.existingCount} saved</span>
                </div>
            </div>
            <input type="text" class="form-control form-control-sm" data-quick-attr-input="${escapeHtml(item.type)}"
                placeholder="Enter ${escapeHtml(item.label.toLowerCase())} value(s), comma-separated (e.g. Value 1, Value 2)"
                oninput="if(this.value.trim()){ const cb=this.closest('[data-quick-attr-row]')?.querySelector('[data-quick-attr-check]'); if(cb && !cb.checked){ cb.checked=true; updateQuickAddAttributeModalSummary(); } }">
        </div>`;
    }).join('');

    updateQuickAddAttributeModalSummary();
    const modalEl = document.getElementById('quickAddAttributeValueModal');
    if (modalEl && window.bootstrap?.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function updateQuickAddAttributeModalSummary() {
    const checks = [...document.querySelectorAll('#quickAddAttrRowsContainer [data-quick-attr-check]')];
    const selectedCount = checks.filter(cb => cb.checked).length;
    const totalCount = checks.length;
    const badge = document.getElementById('quickAddAttrSummaryBadge');
    const footer = document.getElementById('quickAddAttrFooterStatus');
    if (badge) badge.textContent = `${selectedCount} / ${totalCount} attributes selected`;
    if (footer) footer.textContent = `${selectedCount} attribute${selectedCount === 1 ? '' : 's'} selected`;
}

async function submitQuickAddAttributeValues() {
    const cardId = quickAddAttrTargetCardId;
    if (!cardId) return;
    const rows = [...document.querySelectorAll('#quickAddAttrRowsContainer [data-quick-attr-row]')];
    const tasks = [];
    rows.forEach(row => {
        const type = row.dataset.quickAttrRow;
        const checked = row.querySelector('[data-quick-attr-check]')?.checked;
        const raw = row.querySelector('[data-quick-attr-input]')?.value || '';
        if (!checked || !raw.trim()) return;
        const label = type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase());
        const values = [...new Set(raw.split(/[,;|]+/).map(v => v.trim()).filter(Boolean))];
        values.forEach(val => tasks.push({ type, label, val }));
    });

    if (!tasks.length) {
        alert('Select at least one attribute and enter one or more values.');
        return;
    }

    const btn = document.getElementById('btnSaveQuickAttributeValues');
    const prevHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';
    }

    const firstRow = document.querySelector(`#finishedCard_${cardId} .fg-variant-row`);
    const firstRowIndex = firstRow ? parseInt(firstRow.dataset.rowIndex, 10) : null;
    const autoSelect = document.getElementById('quickAddAttrAutoSelect')?.checked !== false;

    try {
        for (const task of tasks) {
            await saveProductAddingAttributeValue(task.type, task.val, cardId, firstRowIndex, task.label);
        }
        if (autoSelect) {
            const selectorContainer = document.getElementById(`fgVariantAttributeSelections_${cardId}`);
            if (selectorContainer) {
                tasks.forEach(task => {
                    const control = selectorContainer.querySelector(`[data-variant-attribute-selector="${task.type}"]`);
                    if (!control) return;
                    if (control.matches('.fg-attribute-picker')) {
                        control.querySelectorAll('[data-variant-attribute-option]').forEach(opt => {
                            if (opt.value.trim().toLowerCase() === task.val.trim().toLowerCase() && !opt.checked) {
                                opt.checked = true;
                                updateProductAddingAttributeSelectionCount(opt);
                            }
                        });
                    }
                });
            }
        }
        const modalEl = document.getElementById('quickAddAttributeValueModal');
        if (modalEl && window.bootstrap?.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = prevHtml;
        }
    }
}

function buildProductAddingAttributeSelectionControls(cardId) {
    const firstRow = document.querySelector(`#finishedCard_${cardId} .fg-variant-row`);
    const categoryId = resolveProductAddingCategoryId(firstRow?.querySelector('.fg-variant-category')?.value || '');
    const subcategoryId = resolveProductAddingSubcategoryId(categoryId, firstRow?.querySelector('.fg-variant-subcategory')?.value || '');
    const subSubcategoryId = resolveProductAddingSubSubcategoryId(subcategoryId, firstRow?.querySelector('.fg-variant-sub-subcategory')?.value || '');
    const types = getProductAddingMatrixAttributeTypes(categoryId, subcategoryId, subSubcategoryId);
    const typeMeta = types.map(type => ({
        type,
        label: type.replace(/_/g, ' ').replace(/\b\w/g, character => character.toUpperCase()),
        values: getProductAddingAttributeValues(type, categoryId, subcategoryId, subSubcategoryId)
    }));

    return `<div class="table-responsive border rounded-3 mb-3" id="fgVariantAttributeSelections_${cardId}">
        <table class="table table-sm table-bordered mb-0 fg-attribute-matrix-table">
            <thead>
                <tr>
                    ${typeMeta.map(item => `
                        <th>
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span>${escapeHtml(item.label)}</span>
                                ${item.values.length ? `
                                    <div class="d-inline-flex align-items-center gap-2">
                                        <span class="badge bg-light text-secondary border fw-semibold" style="font-size: 0.66rem;" data-header-selection-count="${escapeHtml(item.type)}">0/${item.values.length}</span>
                                        <label class="d-inline-flex align-items-center gap-1 mb-0 text-muted fw-semibold" style="cursor: pointer; font-size: 0.66rem;" title="Select / Clear all ${escapeHtml(item.label)}">
                                            <input type="checkbox" class="form-check-input m-0" style="width: 13px; height: 13px;" data-header-select-all="${escapeHtml(item.type)}" onchange="toggleAllProductAddingAttributeColumn(this, '${escapeHtml(item.type)}')">
                                            All
                                        </label>
                                    </div>
                                ` : ''}
                            </div>
                        </th>
                    `).join('')}
                    <th class="text-center" style="width: 185px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    ${typeMeta.map(item => {
                        if (!item.values.length) {
                            return `<td>
                                <input type="text" class="form-control form-control-sm" data-variant-attribute-selector="${escapeHtml(item.type)}" placeholder="Comma-separated values">
                            </td>`;
                        }
                        return `<td>
                            <div class="fg-attribute-picker" data-variant-attribute-selector="${escapeHtml(item.type)}">
                                <div class="fg-attribute-option-list">
                                    ${item.values.map(value => `<label class="fg-attribute-option">
                                        <input type="checkbox" class="form-check-input" data-variant-attribute-option value="${escapeHtml(value)}" onchange="updateProductAddingAttributeSelectionCount(this)">
                                        <span>${escapeHtml(value)}</span>
                                    </label>`).join('')}
                                </div>
                                <span class="d-none" data-selection-count>0</span>
                            </div>
                        </td>`;
                    }).join('')}
                    <td class="align-middle text-center">
                        <div class="d-grid gap-1">
                            <button type="button" class="btn btn-sm btn-primary text-nowrap" onclick="generateProductAddingVariantRows(${cardId})">
                                <i class="bi bi-grid me-1"></i>Generate combinations
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="openQuickAddAttributeValueModal(${cardId})">
                                <i class="bi bi-plus-circle me-1"></i>Add Value
                            </button>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>`;
}

function updateProductAddingAttributeSelectionCount(input) {
    const picker = input.closest('.fg-attribute-picker');
    if (!picker) return;
    const allOptions = Array.from(picker.querySelectorAll('[data-variant-attribute-option]'));
    const selected = allOptions.filter(opt => opt.checked).length;
    const count = picker.querySelector('[data-selection-count]');
    if (count) count.textContent = String(selected);
    input.closest('.fg-attribute-option')?.classList.toggle('is-selected', input.checked);

    const type = picker.dataset.variantAttributeSelector;
    const container = picker.closest('[id^="fgVariantAttributeSelections_"]');
    if (container && type) {
        const headerBadge = container.querySelector(`[data-header-selection-count="${type}"]`);
        if (headerBadge) headerBadge.textContent = `${selected}/${allOptions.length}`;
        const headerAllCb = container.querySelector(`[data-header-select-all="${type}"]`);
        if (headerAllCb) {
            headerAllCb.checked = allOptions.length > 0 && selected === allOptions.length;
            headerAllCb.indeterminate = selected > 0 && selected < allOptions.length;
        }
    }
}

function toggleAllProductAddingAttributeColumn(checkbox, type) {
    const container = checkbox.closest('[id^="fgVariantAttributeSelections_"]');
    const picker = container?.querySelector(`.fg-attribute-picker[data-variant-attribute-selector="${type}"]`);
    if (!picker) return;
    const options = Array.from(picker.querySelectorAll('[data-variant-attribute-option]'));
    options.forEach(opt => {
        opt.checked = checkbox.checked;
        opt.closest('.fg-attribute-option')?.classList.toggle('is-selected', opt.checked);
    });
    if (options.length) {
        updateProductAddingAttributeSelectionCount(options[0]);
    }
}

function refreshProductAddingAttributeSelectors() {
    document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(card => {
        const container = card.querySelector('[id^="fgVariantAttributeSelections_"]');
        if (!container) return;
        const selectedValues = new Map();
        container.querySelectorAll('[data-variant-attribute-selector]').forEach(control => {
            const type = control.dataset.variantAttributeSelector;
            const values = control.matches('.fg-attribute-picker')
                ? [...control.querySelectorAll('[data-variant-attribute-option]:checked')].map(option => option.value)
                : control.value.split(/[,;|]+/).map(value => value.trim()).filter(Boolean);
            selectedValues.set(type, values);
        });
        const replacementTemplate = document.createElement('template');
        replacementTemplate.innerHTML = buildProductAddingAttributeSelectionControls(
            parseInt(card.id.replace('finishedCard_', ''), 10)
        ).trim();
        const replacement = replacementTemplate.content.firstElementChild;
        if (!replacement) return;
        container.replaceWith(replacement);
        replacement.querySelectorAll('[data-variant-attribute-selector]').forEach(control => {
            const values = selectedValues.get(control.dataset.variantAttributeSelector) || [];
            if (control.matches('.fg-attribute-picker')) {
                control.querySelectorAll('[data-variant-attribute-option]').forEach(option => {
                    option.checked = values.includes(option.value);
                    option.closest('.fg-attribute-option')?.classList.toggle('is-selected', option.checked);
                });
                const count = control.querySelector('[data-selection-count]');
                if (count) count.textContent = String(values.length);
            } else {
                control.value = values.join(', ');
            }
        });
    });
}

function buildProductAddingFields(id) {
    if (!isProductAddingForm) return '';
    return `
        <div class="card border shadow-none rounded-3">
            <div class="card-body pb-2">
                ${buildProductAddingAttributeSelectionControls(id)}
            </div>
            <div class="fg-quick-fill-panel px-3 py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-bold small text-dark"><i class="bi bi-lightning-charge-fill text-primary me-1"></i>Quick Fill (All Columns)</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-primary" onclick="applyProductAddingQuickFill(${id})">
                        <i class="bi bi-check2-all me-1"></i>Apply to All Rows
                    </button>
                </div>
                <div class="fg-quick-fill-grid mt-2">
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickCategory_${id}">Category</label>
                        <input id="fgQuickCategory_${id}" type="text" class="form-control form-control-sm" data-quick-fill-hierarchy="category" placeholder="Type category..." autocomplete="off" onfocus="refreshProductAddingHierarchyDatalists(this.value, '')" oninput="updateProductAddingQuickFillHierarchy(${id}, 'category')" onchange="validateProductAddingHierarchyField(this, 'category', '', '', true)">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickSubcategory_${id}">Subcategory</label>
                        <input id="fgQuickSubcategory_${id}" type="text" class="form-control form-control-sm" data-quick-fill-hierarchy="subcategory" placeholder="Type subcategory..." autocomplete="off" onfocus="updateProductAddingQuickFillHierarchy(${id}, 'category')" oninput="updateProductAddingQuickFillHierarchy(${id}, 'subcategory')" onchange="validateProductAddingHierarchyField(this, 'subcategory', document.getElementById('fgQuickCategory_${id}')?.value || '', '', true)">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickSubSubcategory_${id}">Item Name *</label>
                        <input id="fgQuickSubSubcategory_${id}" type="text" class="form-control form-control-sm" data-quick-fill-hierarchy="sub-subcategory" placeholder="Type Item Name..." autocomplete="off" onfocus="updateProductAddingQuickFillHierarchy(${id}, 'subcategory')" oninput="updateProductAddingQuickFillHierarchy(${id}, 'sub-subcategory'); validateProductAddingHierarchyField(this, 'sub-subcategory', document.getElementById('fgQuickCategory_${id}')?.value || '', document.getElementById('fgQuickSubcategory_${id}')?.value || '', false)" onchange="updateProductAddingQuickFillHierarchy(${id}, 'sub-subcategory'); validateProductAddingHierarchyField(this, 'sub-subcategory', document.getElementById('fgQuickCategory_${id}')?.value || '', document.getElementById('fgQuickSubcategory_${id}')?.value || '', true)">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickBrand_${id}">Brand Name</label>
                        <input id="fgQuickBrand_${id}" type="text" class="form-control form-control-sm" data-quick-fill-field="brand_name" list="fgBrandDatalist" maxlength="100" placeholder="Brand (Optional)..." autocomplete="off">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickQty_${id}">Qty</label>
                        <input id="fgQuickQty_${id}" type="number" min="1" step="1" class="form-control form-control-sm" data-quick-fill-field="quantity" placeholder="Qty...">
                        <div class="form-check mt-1 d-none">
                            <input class="form-check-input" type="checkbox" id="fgQuickBalance_${id}" data-quick-fill-auto-balance>
                            <label class="form-check-label small" for="fgQuickBalance_${id}">Auto-Balance total</label>
                        </div>
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickWeight_${id}">Weight (kg)</label>
                        <input id="fgQuickWeight_${id}" type="number" min="0" step="0.001" class="form-control form-control-sm" data-quick-fill-field="weight" placeholder="Weight...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickHsn_${id}">HSN Code</label>
                        <input id="fgQuickHsn_${id}" type="text" class="form-control form-control-sm font-monospace" data-quick-fill-field="hsn" data-hsn-autocomplete data-hsn-type="HSN" data-hsn-gst-target="#fgQuickGst_${id}" ${getHsnInputAttributes()} autocomplete="off" placeholder="HSN (Optional)...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickGst_${id}">GST %</label>
                        <input id="fgQuickGst_${id}" type="number" min="0" max="100" step="0.01" class="form-control form-control-sm" data-quick-fill-gst-preview readonly aria-label="GST rate from selected HSN" placeholder="Auto">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickPurchaseCost_${id}">Purchase Cost (₹)</label>
                        <input id="fgQuickPurchaseCost_${id}" type="number" min="0" step="0.01" class="form-control form-control-sm" data-quick-fill-field="purchase_cost" placeholder="Cost...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickMrp_${id}">MRP (₹)</label>
                        <input id="fgQuickMrp_${id}" type="number" min="0.01" step="0.01" class="form-control form-control-sm" data-quick-fill-field="mrp" placeholder="MRP...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickSelling_${id}">Selling (₹)</label>
                        <input id="fgQuickSelling_${id}" type="number" min="0.01" step="0.01" class="form-control form-control-sm" data-quick-fill-field="selling" placeholder="Selling...">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickPurchaseDate_${id}">Purchase Date</label>
                        <input id="fgQuickPurchaseDate_${id}" type="date" class="form-control form-control-sm" data-quick-fill-field="purchase_date">
                    </div>
                    <div>
                        <label class="fg-quick-fill-label" for="fgQuickExpiryDate_${id}">Expiry Date</label>
                        <input id="fgQuickExpiryDate_${id}" type="date" class="form-control form-control-sm" data-quick-fill-field="expiry_date">
                    </div>
                </div>
                <div class="alert alert-danger py-2 px-3 small mt-2 mb-0 d-none fg-quick-fill-error" id="fgQuickFillError_${id}" role="alert"></div>
            </div>
            <div class="d-flex justify-content-end align-items-center px-3 py-2 bg-white border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" onclick="addFinishedVariantRow(${id})"><i class="bi bi-plus-circle me-1"></i>Add Row</button>
            </div>
            <div class="fg-variant-matrix-scroll">
                <table class="table table-sm table-bordered table-hover align-middle mb-0 fg-variant-matrix">
                    <thead class="table-light">
                        <tr>
                            <th>CATEGORY *</th>
                            <th>SUBCATEGORY</th>
                            <th>ITEM NAME *</th>
                            <th>BRAND NAME</th>
                            ${getProductAddingMatrixAttributeTypes().map(type => `<th data-attribute-type="${escapeHtml(type)}">${escapeHtml(type.toUpperCase())}</th>`).join('')}
                            <th>WEIGHT (kg)</th>
                            <th>QTY *</th>
                            <th>HSN CODE</th>
                            <th>GST %</th>
                            <th>PURCHASE COST (₹)</th>
                            <th>MRP (₹) *</th>
                            <th>SELLING PRICE (₹) *</th>
                            <th>PURCHASE DATE</th>
                            <th>EXPIRY DATE</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody id="fgVariantTableBody_${id}"></tbody>
                </table>
            </div>
            <div class="card-footer bg-light py-2 px-3 d-flex justify-content-between small">
                <span class="text-muted">Selected category hierarchy is shared by all variants in this style.</span>
                <strong class="text-primary" id="fgVariantTotals_${id}">0 variants · 0 pcs</strong>
            </div>
        </div>`;
}

function initializeProductAddingFinishedRow(fgId, options = {}) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card || !isProductAddingForm) return;
    const newFields = card.querySelector('.fg-new-catalog-fields');
    const productInput = card.querySelector('.fg-input-product');
    if (newFields) {
        newFields.hidden = false;
        newFields.querySelectorAll('input, select').forEach(input => { input.disabled = false; });
    }
    ['.fg-input-qty', '.fg-input-cost', '.fg-input-mrp', '.fg-input-selling', '.fg-input-hsn'].forEach(selector => {
        const input = card.querySelector(selector);
        if (!input) return;
        input.disabled = true;
        input.required = false;
        const fieldContainer = input.closest('.col-md-3, .col-md-4, .col-md-6');
        if (fieldContainer) fieldContainer.hidden = true;
    });
    if (productInput) productInput.readOnly = false;
    if (!options.skipInitialVariantRow && newFields && !newFields.querySelector('.fg-variant-row')) {
        addFinishedVariantRow(fgId, {}, options);
    }
    if (!options.skipSync) {
        syncFinishedTable();
    }
}

function refreshProductAddingConcernOptions() {
    if (!isProductAddingForm) return;
    document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(card => {
        const fgId = parseInt(card.id.replace('finishedCard_', ''), 10);
        const quickCategory = document.getElementById(`fgQuickCategory_${fgId}`);
        const quickSubcategory = document.getElementById(`fgQuickSubcategory_${fgId}`);
        if (quickCategory) {
            refreshProductAddingHierarchyDatalists(quickCategory.value || '', quickSubcategory?.value || '');
        }
    });
}

document.getElementById('billConcernId')?.addEventListener('change', refreshProductAddingConcernOptions);

function addFinishedVariantRow(fgId, presetAttributes = {}, options = {}) {
    const card = document.getElementById('finishedCard_' + fgId);
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    if (!card || !tbody) return;
    const rowIndex = parseInt(card.dataset.nextVariantRow || '0', 10);
    card.dataset.nextVariantRow = String(rowIndex + 1);
    tbody.insertAdjacentHTML('beforeend', buildProductAddingVariantRow(fgId, rowIndex, options));
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    row.dataset.rowIndex = String(rowIndex);
    Object.entries(presetAttributes).forEach(([type, value]) => {
        const control = [...row.querySelectorAll('.fg-variant-attribute')]
            .find(input => input.dataset.attributeType === type);
        if (control) {
            control.value = value;
            if (control.tagName === 'SELECT') control.dataset.previousValue = value;
        }
    });
    updateProductAddingVariantRow(fgId, rowIndex);
    if (!options.skipSync) {
        syncFinishedTable();
    }
    return rowIndex;
}

function showInlineProductAddingMessage(fgId, message) {
    const card = document.getElementById('finishedCard_' + fgId);
    if (!card) return;
    let box = card.querySelector('.fg-variant-inline-message');
    if (!box) {
        box = document.createElement('div');
        box.className = 'alert alert-danger d-none py-2 px-3 mb-2 small fg-variant-inline-message';
        box.setAttribute('role', 'alert');
        box.setAttribute('aria-live', 'polite');
        card.querySelector('.card-body')?.prepend(box);
    }
    box.textContent = message;
    box.classList.remove('d-none');
}

function clearInlineProductAddingMessage(fgId) {
    document.getElementById('finishedCard_' + fgId)?.querySelector('.fg-variant-inline-message')?.classList.add('d-none');
}

function generateProductAddingVariantRows(fgId) {
    const card = document.getElementById('finishedCard_' + fgId);
    const selectorContainer = document.getElementById(`fgVariantAttributeSelections_${fgId}`);
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    if (!card || !selectorContainer || !tbody) return;

    const dimensions = [...selectorContainer.querySelectorAll('[data-variant-attribute-selector]')]
        .map(control => {
            const type = control.dataset.variantAttributeSelector;
            const values = control.matches('.fg-attribute-picker')
                ? [...control.querySelectorAll('[data-variant-attribute-option]:checked')].map(option => option.value.trim()).filter(Boolean)
                : control.value.split(/[,;|]+/).map(value => value.trim()).filter(Boolean);
            return { type, values: [...new Set(values)] };
        })
        .filter(dimension => dimension.values.length);
    if (!dimensions.length) {
        showInlineProductAddingMessage(fgId, 'Select at least one attribute value from the selected catalog hierarchy.');
        return;
    }

    let combinations = [{}];
    for (const dimension of dimensions) {
        if (combinations.length * dimension.values.length > 100) {
            showInlineProductAddingMessage(fgId, 'This selection creates more than 100 variants. Reduce the selected values and try again.');
            return;
        }
        combinations = combinations.flatMap(combination =>
            dimension.values.map(value => ({ ...combination, [dimension.type]: value }))
        );
    }
    const rows = [...tbody.querySelectorAll('.fg-variant-row')];
    const starterRows = rows.filter(row => {
        const nameInput = row.querySelector('.fg-variant-name');
        const weight = parseFloat(row.querySelector('.fg-variant-weight')?.value) || 0;
        const hasAttributeValue = [...row.querySelectorAll('.fg-variant-attribute')]
            .some(control => control.value.trim() !== '');
        const hasVariantData = Boolean(
            row.querySelector('.fg-variant-category')?.value
            || row.querySelector('.fg-variant-subcategory')?.value
            || row.querySelector('.fg-variant-sub-subcategory')?.value
            || row.querySelector('.fg-variant-qty')?.value
            || row.querySelector('.fg-variant-hsn')?.value
            || row.querySelector('.fg-variant-cost')?.value
            || row.querySelector('.fg-variant-mrp')?.value
            || row.querySelector('.fg-variant-selling')?.value
            || weight > 0
            || hasAttributeValue
        );
        return nameInput?.dataset.userEdited !== '1' && !hasVariantData;
    });
    const starterRowSet = new Set(starterRows);
    const activeRows = rows.filter(row => !starterRowSet.has(row));
    if (activeRows.length + combinations.length > 100) {
        alert('A style can contain up to 100 variant rows.');
        return;
    }

    starterRows.forEach(row => row.remove());
    refreshProductAddingHierarchyDatalists();
    const startRowIndex = parseInt(card.dataset.nextVariantRow || '0', 10);
    card.dataset.nextVariantRow = String(startRowIndex + combinations.length);
    const rowsHtml = [];
    for (let i = 0; i < combinations.length; i++) {
        rowsHtml.push(buildProductAddingVariantRow(fgId, startRowIndex + i, { skipDatalistRefresh: true }));
    }
    tbody.insertAdjacentHTML('beforeend', rowsHtml.join(''));
    for (let i = 0; i < combinations.length; i++) {
        const rowIndex = startRowIndex + i;
        const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
        if (!row) continue;
        row.dataset.rowIndex = String(rowIndex);
        row.dataset.quickFillTarget = 'new';
        const attributes = combinations[i];
        Object.entries(attributes).forEach(([type, value]) => {
            const control = [...row.querySelectorAll('.fg-variant-attribute')]
                .find(input => input.dataset.attributeType === type);
            if (control) {
                control.value = value;
                if (control.tagName === 'SELECT') control.dataset.previousValue = value;
            }
        });
        updateProductAddingVariantRow(fgId, rowIndex);
    }
    syncFinishedTable();
}

function showProductAddingCatalogRequiredPopup(tierLabel, typedValue) {
    const msgEl = document.getElementById('fgCatalogHierarchyRequiredMessage');
    const modalEl = document.getElementById('fgCatalogHierarchyRequiredModal');
    const text = `${tierLabel} "${typedValue}" does not exist in Catalog Management. Move to Catalog Management and create it first before using it in Product Adding.`;
    if (msgEl) msgEl.textContent = text;
    if (modalEl && window.bootstrap?.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    } else {
        alert(text);
    }
}

function validateProductAddingHierarchyField(inputEl, tier, parentCatVal = '', parentSubVal = '', showPopup = false) {
    if (!inputEl) return { valid: true, id: '' };
    const raw = String(inputEl.value || '').trim();
    if (raw === '') {
        inputEl.setCustomValidity('');
        inputEl.classList.remove('is-invalid');
        return { valid: true, id: '' };
    }
    let matchedId = '';
    let matchedRow = null;
    if (tier === 'category') {
        matchedId = resolveProductAddingCategoryId(raw);
        if (matchedId) {
            matchedRow = getProductAddingScopedRows(productAddingCategories).find(c => String(c.id) === matchedId) || null;
        }
    } else if (tier === 'subcategory') {
        const catLower = String(parentCatVal || '').trim().toLowerCase();
        const catIds = catLower
            ? getProductAddingScopedRows(productAddingCategories)
                .filter(c => String(c.id) === String(parentCatVal).trim() || String(c.name || '').trim().toLowerCase() === catLower)
                .map(c => String(c.id))
            : [''];
        for (const cidVal of catIds) {
            matchedId = resolveProductAddingSubcategoryId(cidVal, raw);
            if (matchedId) break;
        }
        if (matchedId) {
            matchedRow = getProductAddingScopedRows(productAddingSubcategories).find(s => String(s.id) === matchedId) || null;
        }
    } else {
        const catLower = String(parentCatVal || '').trim().toLowerCase();
        const subLower = String(parentSubVal || '').trim().toLowerCase();
        const catIds = catLower
            ? new Set(getProductAddingScopedRows(productAddingCategories)
                .filter(c => String(c.id) === String(parentCatVal).trim() || String(c.name || '').trim().toLowerCase() === catLower)
                .map(c => String(c.id)))
            : null;
        const subIds = subLower
            ? getProductAddingScopedRows(productAddingSubcategories)
                .filter(s => (!catIds || catIds.has(String(s.category_id))) && (String(s.id) === String(parentSubVal).trim() || String(s.name || '').trim().toLowerCase() === subLower))
                .map(s => String(s.id))
            : ((!catLower && !subLower) ? [''] : []);
        for (const sidVal of subIds) {
            matchedId = resolveProductAddingSubSubcategoryId(sidVal, raw);
            if (matchedId) break;
        }
        if (matchedId) {
            matchedRow = getProductAddingScopedRows(productAddingSubSubcategories).find(ss => String(ss.id) === matchedId) || null;
        }
    }
    if (matchedId && matchedRow) {
        inputEl.value = matchedRow.name || raw;
        inputEl.setCustomValidity('');
        inputEl.classList.remove('is-invalid');
        return { valid: true, id: matchedId };
    }
    const tierLabel = tier === 'category' ? 'Category' : (tier === 'subcategory' ? 'Subcategory' : 'Item Name');
    inputEl.setCustomValidity(`${tierLabel} "${raw}" must be created in Catalog Management first.`);
    inputEl.classList.add('is-invalid');
    if (showPopup) {
        showProductAddingCatalogRequiredPopup(tierLabel, raw);
    }
    return { valid: false, id: '' };
}

function validateAllProductAddingHierarchyRows(showPopup = true) {
    const rows = [...document.querySelectorAll('#finishedGoodsContainer .fg-variant-row')]
        .filter(row => row.dataset.isStocked !== '1');
    for (const row of rows) {
        const catInput = row.querySelector('.fg-variant-category');
        const subInput = row.querySelector('.fg-variant-subcategory');
        const subSubInput = row.querySelector('.fg-variant-sub-subcategory');
        const catCheck = validateProductAddingHierarchyField(catInput, 'category', '', '', showPopup);
        if (!catCheck.valid) {
            catInput?.focus();
            return false;
        }
        const subCheck = validateProductAddingHierarchyField(subInput, 'subcategory', catInput?.value || '', '', showPopup);
        if (!subCheck.valid) {
            subInput?.focus();
            return false;
        }
        if (!subSubInput || !subSubInput.value.trim()) {
            subSubInput?.setCustomValidity('Item Name is required.');
            subSubInput?.classList.add('is-invalid');
            subSubInput?.reportValidity();
            subSubInput?.focus();
            return false;
        }
        const subSubCheck = validateProductAddingHierarchyField(subSubInput, 'sub-subcategory', catInput?.value || '', subInput?.value || '', showPopup);
        if (!subSubCheck.valid) {
            subSubInput?.focus();
            return false;
        }
    }
    return true;
}

function updateProductAddingQuickFillHierarchy(fgId, changedTier) {
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    if (!panel) return;
    const category = panel.querySelector('[data-quick-fill-hierarchy="category"]');
    const subcategory = panel.querySelector('[data-quick-fill-hierarchy="subcategory"]');
    if (!category || !subcategory) return;
    refreshProductAddingHierarchyDatalists(category.value || '', subcategory.value || '');

    const item = panel.querySelector('[data-quick-fill-hierarchy="sub-subcategory"]');
    applyHierarchyHsn(document.getElementById(`fgQuickHsn_${fgId}`), category.value, subcategory.value, item?.value);
}

function applyHierarchyHsn(input, categoryName, subcategoryName, itemName) {
    if (!input) return;
    const categoryId = resolveProductAddingCategoryId(categoryName);
    const subId = (categoryId && resolveProductAddingSubcategoryId(categoryId, subcategoryName))
        || resolveProductAddingSubcategoryId('', subcategoryName);
    const itemId = (subId && resolveProductAddingSubSubcategoryId(subId, itemName))
        || resolveProductAddingSubSubcategoryId('', itemName);
    const category = productAddingCategories.find(row => String(row.id) === categoryId);
    const sub = productAddingSubcategories.find(row => String(row.id) === subId);
    const item = productAddingSubSubcategories.find(row => String(row.id) === itemId);
    const source = [item, sub, category].find(row => String(row?.default_hsn ?? '').trim());
    const code = String(source?.default_hsn ?? '').trim();
    if (!code && !input.dataset.hierarchyHsn) return;
    setHsnInputValue(input, (code && findHsnMasterRow(code)) || {
        hsn_code: code,
        gst_rate: source?.default_gst_rate ?? (source === category ? category.default_gst_rate : '')
    });
    input.dataset.hierarchyHsn = code;
}

function applyVariantHierarchyHsn(row, fgId, rowIndex) {
    applyHierarchyHsn(row.querySelector('.fg-variant-hsn'),
        row.querySelector('.fg-variant-category')?.value,
        row.querySelector('.fg-variant-subcategory')?.value,
        row.querySelector('.fg-variant-sub-subcategory')?.value);
    onFinishedVariantHsnChange(fgId, rowIndex);
}

function setQuickFillInlineError(fgId, message, fieldSelectors = []) {
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    const errorEl = document.getElementById(`fgQuickFillError_${fgId}`);
    if (panel) {
        panel.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    }
    if (!errorEl) return;

    if (!message) {
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
        return;
    }

    errorEl.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i>${escapeHtml(message)}`;
    errorEl.classList.remove('d-none');
    if (panel && fieldSelectors.length > 0) {
        let firstEl = null;
        fieldSelectors.forEach(sel => {
            const el = panel.querySelector(sel);
            if (el) {
                el.classList.add('is-invalid');
                if (!firstEl) firstEl = el;
            }
        });
        if (firstEl) {
            firstEl.focus();
        }
    }
}

function applyProductAddingQuickFill(fgId) {
    setQuickFillInlineError(fgId, '');
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    const allRows = [...(tbody?.querySelectorAll('.fg-variant-row') || [])].filter(row => row.dataset.isStocked !== '1');
    const newlyCreatedRows = allRows.filter(row => row.dataset.quickFillTarget === 'new');
    const rows = newlyCreatedRows.length > 0 ? newlyCreatedRows : allRows;
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    if (!rows.length || !panel) {
        setQuickFillInlineError(fgId, 'No unstocked variant rows available to apply Quick Fill.');
        return;
    }
    if (!panel.dataset.inlineClearBound) {
        panel.dataset.inlineClearBound = '1';
        panel.addEventListener('input', () => setQuickFillInlineError(fgId, ''));
    }
    const field = name => panel.querySelector(`[data-quick-fill-field="${name}"]`)?.value.trim() || '';
    const quickProductName = field('product_name');
    const brandNameValue = field('brand_name');
    const quantityValue = field('quantity');
    const weightValue = field('weight');
    const hsnValue = field('hsn');
    const purchaseCostValue = field('purchase_cost');
    const mrpValue = field('mrp');
    const sellingValue = field('selling');
    const purchaseDateValue = field('purchase_date');
    const expiryDateValue = field('expiry_date');
    let quantities = [];
    if (quantityValue) {
        const quantity = parseInt(quantityValue, 10);
        const autoBalance = panel.querySelector('[data-quick-fill-auto-balance]')?.checked;
        if (!Number.isInteger(quantity) || quantity < 1) {
            setQuickFillInlineError(fgId, 'Enter a whole-number quantity greater than zero.', ['[data-quick-fill-field="quantity"]']);
            return;
        }
        if (autoBalance) {
            if (quantity < rows.length) {
                setQuickFillInlineError(fgId, `Auto-Balance needs a total quantity of at least ${rows.length} for these variant rows.`, ['[data-quick-fill-field="quantity"]']);
                return;
            }
            const baseQuantity = Math.floor(quantity / rows.length);
            const remainder = quantity % rows.length;
            quantities = rows.map((row, index) => baseQuantity + (index < remainder ? 1 : 0));
        } else {
            quantities = rows.map(() => quantity);
        }
    }

    if (weightValue !== '' && (!Number.isFinite(Number(weightValue)) || Number(weightValue) < 0)) {
        setQuickFillInlineError(fgId, 'Enter a valid non-negative weight.', ['[data-quick-fill-field="weight"]']);
        return;
    }
    if (purchaseCostValue !== '' && (!Number.isFinite(Number(purchaseCostValue)) || Number(purchaseCostValue) < 0)) {
        setQuickFillInlineError(fgId, 'Enter a valid non-negative purchase cost.', ['[data-quick-fill-field="purchase_cost"]']);
        return;
    }
    const hasPricingInput = sellingValue !== '' || mrpValue !== '' || purchaseCostValue !== '';
    if (hasPricingInput) {
        const invalidPricing = rows.some(row => {
            const purchaseCost = Number(purchaseCostValue !== '' ? purchaseCostValue : (row.querySelector('.fg-variant-purchase-cost')?.value || 0));
            const selling = Number(sellingValue || row.querySelector('.fg-variant-selling')?.value || 0);
            const mrp = Number(mrpValue || row.querySelector('.fg-variant-mrp')?.value || 0);
            return !Number.isFinite(purchaseCost) || !Number.isFinite(selling) || !Number.isFinite(mrp)
                || purchaseCost < 0 || selling <= 0 || mrp < selling
                || (purchaseCost > 0 && (purchaseCost > selling || purchaseCost > mrp));
        });
        if (invalidPricing) {
            setQuickFillInlineError(fgId, 'Every variant must satisfy Purchase Cost <= Selling Price <= MRP.', [
                '[data-quick-fill-field="purchase_cost"]',
                '[data-quick-fill-field="selling"]',
                '[data-quick-fill-field="mrp"]'
            ]);
            return;
        }
    }

    const quickCatEl = panel.querySelector('[data-quick-fill-hierarchy="category"]');
    const quickSubEl = panel.querySelector('[data-quick-fill-hierarchy="subcategory"]');
    const quickSubSubEl = panel.querySelector('[data-quick-fill-hierarchy="sub-subcategory"]');
    const categoryVal = quickCatEl?.value.trim() || '';
    const subcategoryVal = quickSubEl?.value.trim() || '';
    const subSubcategoryVal = quickSubSubEl?.value.trim() || '';
    if (subSubcategoryVal && !subcategoryVal) {
        setQuickFillInlineError(fgId, 'Enter a subcategory before entering an Item Name.', ['[data-quick-fill-hierarchy="subcategory"]']);
        return;
    }
    if (!validateProductAddingHierarchyField(quickCatEl, 'category', '', '', true).valid) return;
    if (!validateProductAddingHierarchyField(quickSubEl, 'subcategory', categoryVal, '', true).valid) return;
    if (!validateProductAddingHierarchyField(quickSubSubEl, 'sub-subcategory', categoryVal, subcategoryVal, true).valid) return;

    rows.forEach((row, index) => {
        if (quickProductName !== '') {
            const nameInput = row.querySelector('.fg-variant-name');
            if (nameInput) {
                nameInput.value = quickProductName.slice(0, 150);
                nameInput.dataset.userEdited = '1';
            }
        }
        if (categoryVal !== '') {
            const catInput = row.querySelector('.fg-variant-category');
            if (catInput) {
                catInput.value = categoryVal;
                onFinishedVariantCategoryChange(fgId, parseInt(row.dataset.rowIndex, 10), false);
            }
        }
        if (subcategoryVal !== '' || categoryVal !== '') {
            const subInput = row.querySelector('.fg-variant-subcategory');
            if (subInput) {
                subInput.value = subcategoryVal;
                onFinishedVariantSubcategoryChange(fgId, parseInt(row.dataset.rowIndex, 10), false);
            }
        }
        if (subSubcategoryVal !== '' || subcategoryVal !== '' || categoryVal !== '') {
            const subSubInput = row.querySelector('.fg-variant-sub-subcategory');
            if (subSubInput) {
                subSubInput.value = subSubcategoryVal;
                onFinishedVariantSubSubcategoryChange(fgId, parseInt(row.dataset.rowIndex, 10), false);
            }
            const nameHidden = row.querySelector('.fg-variant-name');
            if (nameHidden && subSubcategoryVal !== '') {
                nameHidden.value = subSubcategoryVal.slice(0, 150);
                nameHidden.dataset.userEdited = '1';
            }
        }
        if (brandNameValue !== '') {
            const brandInput = row.querySelector('.fg-variant-brand-name');
            if (brandInput) brandInput.value = brandNameValue.slice(0, 100);
        }
        if (quantities.length) {
            row.querySelector('.fg-variant-qty').value = String(quantities[index]);
        }
        if (weightValue !== '') row.querySelector('.fg-variant-weight').value = weightValue;
        if (hsnValue !== '') {
            const hsn = row.querySelector('.fg-variant-hsn');
            hsn.value = hsnValue;
            resolveHsnInputMetadata(hsn);
            onFinishedVariantHsnChange(fgId, parseInt(row.dataset.rowIndex, 10));
        }
        if (purchaseCostValue !== '') {
            const pcInput = row.querySelector('.fg-variant-purchase-cost');
            if (pcInput) pcInput.value = purchaseCostValue;
        }
        if (mrpValue !== '') row.querySelector('.fg-variant-mrp').value = mrpValue;
        if (sellingValue !== '') row.querySelector('.fg-variant-selling').value = sellingValue;
        if (purchaseDateValue !== '') {
            const purchaseDateInput = row.querySelector('.fg-variant-purchase-date');
            if (purchaseDateInput) purchaseDateInput.value = purchaseDateValue;
        }
        if (expiryDateValue !== '') {
            const expiryDateInput = row.querySelector('.fg-variant-expiry-date');
            if (expiryDateInput) expiryDateInput.value = expiryDateValue;
        }
        delete row.dataset.quickFillTarget;
        updateProductAddingVariantRow(fgId, parseInt(row.dataset.rowIndex, 10));
    });
    syncFinishedTable();
}

function removeFinishedVariantRow(fgId, rowIndex) {
    const tbody = document.getElementById('fgVariantTableBody_' + fgId);
    if (!tbody) return;
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (row?.dataset.isStocked === '1') {
        return;
    }
    if (tbody.querySelectorAll('.fg-variant-row').length <= 1) {
        alert('A new finished-goods style needs at least one variant row.');
        return;
    }
    row?.remove();
    syncFinishedTable();
}

function updateProductAddingVariantRow(fgId, rowIndex, showFeedback = false) {
    const card = document.getElementById('finishedCard_' + fgId);
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!card || !row) return;
    const variantName = row.querySelector('.fg-variant-name');
    const subSubName = row.querySelector('.fg-variant-sub-subcategory')?.value.trim() || '';
    const productName = subSubName || (card.querySelector('.fg-input-product')?.value.trim() || '');
    if (variantName && !variantName.dataset.userEdited) {
        variantName.value = productName.slice(0, 150);
    }
    const purchaseCostInput = row.querySelector('.fg-variant-purchase-cost');
    const sellingInput = row.querySelector('.fg-variant-selling');
    const mrpInput = row.querySelector('.fg-variant-mrp');
    const purchaseCost = parseFloat(purchaseCostInput?.value) || 0;
    const selling = parseFloat(sellingInput?.value) || 0;
    const mrp = parseFloat(mrpInput?.value) || 0;

    const costMsg = purchaseCost < 0
        ? 'Purchase cost cannot be negative.'
        : (purchaseCost > 0 && ((selling > 0 && purchaseCost > selling) || (mrp > 0 && purchaseCost > mrp))
            ? 'Purchase Cost must be <= Selling Price and <= MRP.'
            : '');
    const sellingMsg = (mrp > 0 && selling > 0 && selling > mrp)
        ? 'Selling Price must be <= MRP.'
        : (purchaseCost > 0 && selling > 0 && purchaseCost > selling
            ? 'Selling Price must be >= Purchase Cost.'
            : '');
    const mrpMsg = (selling > 0 && mrp > 0 && mrp < selling)
        ? 'MRP must be >= Selling Price.'
        : (purchaseCost > 0 && mrp > 0 && mrp < purchaseCost
            ? 'MRP must be >= Purchase Cost.'
            : '');

    purchaseCostInput?.setCustomValidity(costMsg);
    sellingInput?.setCustomValidity(sellingMsg);
    mrpInput?.setCustomValidity(mrpMsg);

    const syncInvalidUi = (inputEl, msg) => {
        if (!inputEl) return;
        const fb = inputEl.parentElement?.querySelector('.invalid-feedback');
        if (msg !== '' && (showFeedback || inputEl.classList.contains('is-invalid'))) {
            inputEl.classList.add('is-invalid');
            if (fb) fb.textContent = msg;
        } else if (msg === '') {
            inputEl.classList.remove('is-invalid');
            if (fb) fb.textContent = '';
        }
    };
    syncInvalidUi(purchaseCostInput, costMsg);
    syncInvalidUi(sellingInput, sellingMsg);
    syncInvalidUi(mrpInput, mrpMsg);
    const profit = row.querySelector('.fg-variant-profit');
    if (profit) {
        const value = selling;
        profit.textContent = `₹${value.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        profit.classList.toggle('text-success', value > 0);
        profit.classList.toggle('text-danger', value < 0);
    }
    const hierarchyKey = row.querySelector('.fg-variant-hierarchy-key');
    if (hierarchyKey) {
        const readLabel = sel => {
            if (!sel || !sel.value) return '';
            if (sel.tagName === 'SELECT') return (sel.selectedOptions?.[0]?.text || '').trim();
            return sel.value.trim();
        };
        const catName = readLabel(row.querySelector('.fg-variant-category'));
        const subName = readLabel(row.querySelector('.fg-variant-subcategory'));
        const subSubName = readLabel(row.querySelector('.fg-variant-sub-subcategory'));
        const initials = [catName, subName, subSubName]
            .filter(Boolean)
            .map(name => String(name).replace(/[^a-z0-9]/gi, '').slice(0, 2).toUpperCase())
            .join('-');
        hierarchyKey.textContent = initials || '—';
        hierarchyKey.title = [catName, subName, subSubName].filter(Boolean).join(' > ');
    }
}

function fillFinishedVariantSubcategories(row, categoryId, selectedSubcategoryId = '') {
    // Typable inputs use dynamic datalist suggestions filtered by parent category
}

function fillFinishedVariantSubSubcategories(row, subcategoryId, selectedSubSubcategoryId = '') {
    // Typable inputs use dynamic datalist suggestions filtered by parent subcategory
}

function onFinishedVariantCategoryChange(fgId, rowIndex, showPopup = false) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    const catInput = sourceRow.querySelector('.fg-variant-category');
    const subInput = sourceRow.querySelector('.fg-variant-subcategory');
    const catVal = catInput?.value || '';
    const subVal = subInput?.value || '';
    refreshProductAddingHierarchyDatalists(catVal, subVal);
    validateProductAddingHierarchyField(catInput, 'category', '', '', showPopup);
    syncProductAddingCardAttributeColumns(fgId);
    applyVariantHierarchyHsn(sourceRow, fgId, rowIndex);
    updateProductAddingVariantRow(fgId, rowIndex);
}

function onFinishedVariantSubcategoryFocus(fgId, rowIndex) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    refreshProductAddingHierarchyDatalists(
        sourceRow.querySelector('.fg-variant-category')?.value || '',
        sourceRow.querySelector('.fg-variant-subcategory')?.value || ''
    );
}

function onFinishedVariantSubSubcategoryFocus(fgId, rowIndex) {
    onFinishedVariantSubcategoryFocus(fgId, rowIndex);
}

function onFinishedVariantSubcategoryChange(fgId, rowIndex, showPopup = false) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    const catVal = sourceRow.querySelector('.fg-variant-category')?.value || '';
    const subInput = sourceRow.querySelector('.fg-variant-subcategory');
    const subVal = subInput?.value || '';
    refreshProductAddingHierarchyDatalists(catVal, subVal);
    validateProductAddingHierarchyField(subInput, 'subcategory', catVal, '', showPopup);
    syncProductAddingCardAttributeColumns(fgId);
    applyVariantHierarchyHsn(sourceRow, fgId, rowIndex);
    updateProductAddingVariantRow(fgId, rowIndex);
}

function onFinishedVariantSubSubcategoryChange(fgId, rowIndex, showPopup = false) {
    const sourceRow = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!sourceRow) return;
    const catVal = sourceRow.querySelector('.fg-variant-category')?.value || '';
    const subVal = sourceRow.querySelector('.fg-variant-subcategory')?.value || '';
    const subSubInput = sourceRow.querySelector('.fg-variant-sub-subcategory');
    validateProductAddingHierarchyField(subSubInput, 'sub-subcategory', catVal, subVal, showPopup);
    const nameHidden = sourceRow.querySelector('.fg-variant-name');
    if (nameHidden) {
        nameHidden.value = (subSubInput?.value || '').trim().slice(0, 150);
        if (nameHidden.value !== '') {
            nameHidden.dataset.userEdited = '1';
        } else {
            delete nameHidden.dataset.userEdited;
        }
    }
    syncProductAddingCardAttributeColumns(fgId);
    applyVariantHierarchyHsn(sourceRow, fgId, rowIndex);
    updateProductAddingVariantRow(fgId, rowIndex);
}

let fgHierarchyModalTargetFgId = null;

function populateFgTier3SubcatSelect(catId, selectedSubcatId = '') {
    const subSelect = document.getElementById('fgModalTier3SubcatSelect');
    if (!subSelect) return;
    subSelect.innerHTML = '<option value="">-- Select Subcategory --</option>';
    if (!catId) {
        subSelect.innerHTML = '<option value="">-- Select Category First --</option>';
        return;
    }
    const items = getProductAddingScopedRows(productAddingSubcategories)
        .filter(item => String(item.category_id) === String(catId));
    if (items.length === 0) {
        subSelect.innerHTML = '<option value="">-- No Subcategories Available --</option>';
    } else {
        items.forEach(item => subSelect.add(new Option(item.name, item.id)));
        subSelect.value = selectedSubcatId ? String(selectedSubcatId) : '';
    }
}

function quickAddFinishedHierarchy(tier, fgId) {
    const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
    if (!panel) return;
    const quickCategory = panel.querySelector('[data-quick-fill-hierarchy="category"]');
    const quickSubcategory = panel.querySelector('[data-quick-fill-hierarchy="subcategory"]');
    const categoryId = quickCategory?.value || '';
    const subcategoryId = quickSubcategory?.value || '';

    if (tier !== 'category' && !categoryId) {
        alert('Select a category first.');
        return;
    }
    if (tier === 'subsubcategory' && !subcategoryId) {
        alert('Select a subcategory first.');
        return;
    }

    fgHierarchyModalTargetFgId = fgId;
    const modalMap = {
        category: 'modalFgAddCategory',
        subcategory: 'modalFgAddSubcategory',
        subsubcategory: 'modalFgAddSubSubcategory'
    };
    const modalEl = document.getElementById(modalMap[tier]);
    if (!modalEl) return;

    const form = modalEl.querySelector('form');
    if (form) {
        form.reset();
        const feedback = form.querySelector('.hierarchy-form-feedback');
        if (feedback) {
            feedback.classList.add('d-none');
            feedback.textContent = '';
        }
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = false;
    }

    const categories = getProductAddingScopedRows(productAddingCategories);
    if (tier === 'subcategory') {
        const parentCat = document.getElementById('fgModalSubcatParentCat');
        if (parentCat) {
            parentCat.innerHTML = '<option value="">-- Select Parent Category --</option>';
            categories.forEach(c => {
                parentCat.add(new Option(`${c.name} (${c.code || 'CAT'})`, c.id));
            });
            parentCat.value = String(categoryId);
        }
    } else if (tier === 'subsubcategory') {
        const parentCat = document.getElementById('fgModalTier3CatSelect');
        if (parentCat) {
            parentCat.innerHTML = '<option value="">-- Select Parent Category --</option>';
            categories.forEach(c => {
                parentCat.add(new Option(c.name, c.id));
            });
            parentCat.value = String(categoryId);
        }
        populateFgTier3SubcatSelect(categoryId, subcategoryId);
    }

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.fg-hierarchy-modal-form').forEach(function(form) {
        const feedback = form.querySelector('.hierarchy-form-feedback');
        const submitButton = form.querySelector('button[type="submit"]');
        const tier = form.dataset.tier;

        const showModalFeedback = function(message, isSuccess = false) {
            if (!feedback) return;
            feedback.classList.remove('d-none', 'alert-danger', 'alert-success');
            feedback.classList.add(isSuccess ? 'alert-success' : 'alert-danger');
            feedback.textContent = message;
        };

        form.querySelectorAll('input, select, textarea').forEach(function(field) {
            field.addEventListener('input', function() {
                feedback?.classList.add('d-none');
            });
            field.addEventListener('change', function() {
                feedback?.classList.add('d-none');
            });
        });

        form.addEventListener('submit', async function(event) {
            event.preventDefault();
            if (!submitButton || submitButton.disabled) return;
            const fgId = fgHierarchyModalTargetFgId;
            if (fgId === null) return;

            const name = (form.querySelector('[name="name"]')?.value || '').trim();
            const code = (form.querySelector('[name="code"]')?.value || '').trim().toUpperCase();
            if (!name) {
                showModalFeedback('Name is required.');
                return;
            }
            if (code.length > 10) {
                showModalFeedback('Short code must be 10 characters or fewer.');
                return;
            }

            const formData = new FormData();
            formData.append('csrf_token', document.querySelector('#formPurchaseBill input[name="csrf_token"]')?.value || '');
            formData.append('concern_id', String(getProductAddingConcernId()));
            formData.append('tier', tier);
            formData.append('name', name);
            if (code) formData.append('code', code);

            let selectedCategoryId = '';
            let selectedSubcategoryId = '';

            if (tier === 'category') {
                const defaultHsn = (form.querySelector('[name="default_hsn"]')?.value || '').trim();
                const defaultGst = (form.querySelector('[name="default_gst_rate"]')?.value || '').trim();
                if (defaultHsn !== '' && !/^\d{4}(?:\d{2}){0,2}$/.test(defaultHsn)) {
                    showModalFeedback('Enter a valid 4-, 6-, or 8-digit HSN code, or leave Default HSN blank.');
                    return;
                }
                if (defaultGst !== '' && (!Number.isFinite(Number(defaultGst)) || Number(defaultGst) < 0 || Number(defaultGst) > 100)) {
                    showModalFeedback('GST rate must be between 0.00 and 100.00.');
                    return;
                }
                if (defaultHsn !== '') formData.append('default_hsn', defaultHsn);
                if (defaultGst !== '') formData.append('default_gst_rate', defaultGst);
            } else if (tier === 'subcategory') {
                selectedCategoryId = form.querySelector('[name="category_id"]')?.value || '';
                if (!selectedCategoryId) {
                    showModalFeedback('Parent Main Category is required.');
                    return;
                }
                formData.append('category_id', selectedCategoryId);
            } else {
                selectedCategoryId = form.querySelector('[name="category_id"]')?.value || '';
                selectedSubcategoryId = form.querySelector('[name="subcategory_id"]')?.value || '';
                if (!selectedCategoryId) {
                    showModalFeedback('Parent Main Category is required.');
                    return;
                }
                if (!selectedSubcategoryId) {
                    showModalFeedback('Parent Subcategory is required for Tier-3 category.');
                    return;
                }
                formData.append('category_id', selectedCategoryId);
                formData.append('subcategory_id', selectedSubcategoryId);
            }

            feedback?.classList.add('d-none');
            submitButton.disabled = true;

            try {
                const response = await fetch(quickCategorySaveUrl, {
                    method: 'POST',
                    body: formData,
                    headers: { Accept: 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to save this catalog entry.');
                }

                const panel = document.querySelector(`#finishedCard_${fgId} .fg-quick-fill-panel`);
                const quickCategory = panel?.querySelector('[data-quick-fill-hierarchy="category"]');
                const quickSubcategory = panel?.querySelector('[data-quick-fill-hierarchy="subcategory"]');
                const quickSubSubcategory = panel?.querySelector('[data-quick-fill-hierarchy="sub-subcategory"]');
                const card = document.getElementById('finishedCard_' + fgId);
                const rows = [...(card?.querySelectorAll('.fg-variant-row') || [])];

                if (tier === 'category') {
                    productAddingCategories.push({
                        id: result.id,
                        concern_id: result.concern_id,
                        name: result.name,
                        code: result.code || '',
                        default_hsn: result.default_hsn ?? null,
                        default_gst_rate: result.default_gst_rate ?? null
                    });
                    if (quickCategory) {
                        quickCategory.innerHTML = buildProductAddingCategoryOptions();
                        quickCategory.value = String(result.id);
                        updateProductAddingQuickFillHierarchy(fgId, 'category');
                    }
                    const quickHsn = document.getElementById(`fgQuickHsn_${fgId}`);
                    const quickGst = document.getElementById(`fgQuickGst_${fgId}`);
                    if (result.default_hsn && quickHsn && !quickHsn.value.trim()) {
                        const matchedHsn = findHsnMasterRow(result.default_hsn);
                        if (matchedHsn) {
                            setHsnInputValue(quickHsn, matchedHsn);
                        } else {
                            quickHsn.value = result.default_hsn;
                            quickHsn.dataset.hsnGstRate = result.default_gst_rate ?? '';
                        }
                        if (quickGst && result.default_gst_rate !== null && result.default_gst_rate !== undefined && result.default_gst_rate !== '') {
                            quickGst.value = result.default_gst_rate;
                        }
                    }
                    rows.forEach(variantRow => {
                        const select = variantRow.querySelector('.fg-variant-category');
                        if (!select) return;
                        const prev = select.value;
                        select.innerHTML = buildProductAddingCategoryOptions();
                        select.value = prev;
                    });
                } else if (tier === 'subcategory') {
                    productAddingSubcategories.push({
                        id: result.id,
                        concern_id: result.concern_id,
                        category_id: result.category_id,
                        name: result.name,
                        code: result.code || ''
                    });
                    if (quickCategory && String(quickCategory.value) !== String(selectedCategoryId)) {
                        quickCategory.value = String(selectedCategoryId);
                    }
                    updateProductAddingQuickFillHierarchy(fgId, 'category');
                    if (quickSubcategory) {
                        quickSubcategory.value = String(result.id);
                        updateProductAddingQuickFillHierarchy(fgId, 'subcategory');
                    }
                    rows.forEach(variantRow => {
                        const rowCatId = variantRow.querySelector('.fg-variant-category')?.value || '';
                        if (rowCatId === String(selectedCategoryId)) {
                            const prevSub = variantRow.querySelector('.fg-variant-subcategory')?.value || '';
                            fillFinishedVariantSubcategories(variantRow, rowCatId, prevSub);
                        }
                    });
                } else {
                    productAddingSubSubcategories.push({
                        id: result.id,
                        concern_id: result.concern_id,
                        subcategory_id: result.parent_id,
                        name: result.name,
                        code: result.code || ''
                    });
                    if (quickCategory && String(quickCategory.value) !== String(selectedCategoryId)) {
                        quickCategory.value = String(selectedCategoryId);
                        updateProductAddingQuickFillHierarchy(fgId, 'category');
                    }
                    if (quickSubcategory && String(quickSubcategory.value) !== String(selectedSubcategoryId)) {
                        quickSubcategory.value = String(selectedSubcategoryId);
                    }
                    updateProductAddingQuickFillHierarchy(fgId, 'subcategory');
                    if (quickSubSubcategory) {
                        quickSubSubcategory.value = String(result.id);
                    }
                    rows.forEach(variantRow => {
                        const rowSubId = variantRow.querySelector('.fg-variant-subcategory')?.value || '';
                        if (rowSubId === String(selectedSubcategoryId)) {
                            const prevSubSub = variantRow.querySelector('.fg-variant-sub-subcategory')?.value || '';
                            fillFinishedVariantSubSubcategories(variantRow, rowSubId, prevSubSub);
                        }
                    });
                }

                const modalEl = form.closest('.modal');
                if (modalEl) {
                    bootstrap.Modal.getInstance(modalEl)?.hide();
                }
            } catch (error) {
                showModalFeedback(error instanceof Error ? error.message : 'Unable to save this catalog entry.');
            } finally {
                submitButton.disabled = false;
            }
        });
    });
});

function onFinishedVariantHsnChange(fgId, rowIndex) {
    const row = document.getElementById(`fgVariantRow_${fgId}_${rowIndex}`);
    if (!row) return;
    const hsnInput = row.querySelector('.fg-variant-hsn');
    const gstRateInput = row.querySelector('.fg-variant-gst-rate');
    const rate = hsnInput?.dataset.hsnGstRate;
    if (gstRateInput) gstRateInput.value = rate !== undefined && rate !== '' ? rate : '';
    syncFinishedTable();
}

// ==========================================
// 1. ROLLS LOGIC (IMAGE 1, 2 & 3)
// ==========================================
let targetRollRowIndex = 1;

function getSavedRollSpecsOptionsHtml(selectedVal = '') {
    let html = '<option value="">-- Choose from Saved Color & Design Registry --</option>';
    if (Array.isArray(savedRollSpecsRegistry) && savedRollSpecsRegistry.length > 0) {
        html += '<optgroup label="Saved Specifications">';
        savedRollSpecsRegistry.forEach(spec => {
            const qtyVal = parseFloat(spec.qty) || 0;
            const wtVal = parseFloat(spec.net_weight) || 0;
            const priceVal = parseFloat(spec.last_unit_price) || 0;
            const val = `${spec.design_name}|${spec.color}`;
            const isSel = (selectedVal && selectedVal.toUpperCase() === val.toUpperCase()) ? 'selected' : '';
            html += `<option value="${escapeHtml(val)}" 
                             data-color="${escapeHtml(spec.color)}" 
                             data-pattern="${escapeHtml(spec.design_name)}" 
                             data-qty="${qtyVal}" 
                             data-weight="${wtVal}" 
                             data-price="${priceVal}" 
                             data-hsn="${escapeHtml(spec.hsn_code || '')}" 
                             data-supplier="${escapeHtml(spec.last_supplier_name || '')}" 
                             data-bill="${escapeHtml(spec.last_bill_no || '')}" 
                             data-bills="${parseInt(spec.bills_count || 1)}" 
                             ${isSel}>
                        ${escapeHtml(spec.design_name)} &bull; ${escapeHtml(spec.color)} (Available: ${qtyVal} Rolls)
                     </option>`;
        });
        html += '</optgroup>';
    }
    return html;
}

function onRollColorOrPatternChange(idx) {
    scheduleRollPhotoAutoFetch(idx);
    const card = document.getElementById('rollCard_' + idx);
    if (!card) return;
    const colorInp = card.querySelector('.roll-input-color');
    const patInp = card.querySelector('.roll-input-pattern');
    const qtyInp = card.querySelector('.roll-input-rq');
    const noticeDiv = document.getElementById('rollStockNotice_' + idx);
    if (!colorInp || !patInp || !noticeDiv) return;

    const colorVal = colorInp.value.trim().toUpperCase();
    const patVal = patInp.value.trim().toUpperCase();
    const qtyVal = parseFloat(qtyInp ? qtyInp.value : 0) || 1;
    const wtInp = card.querySelector('.roll-input-weight');
    const wtVal = parseFloat(wtInp ? wtInp.value : 0) || 0;

    if (colorVal && patVal && qtyVal > 0 && wtVal > 0 && Array.isArray(savedRollSpecsRegistry) && savedRollSpecsRegistry.length > 0) {
        const match = savedRollSpecsRegistry.find(s => 
            s.color.toUpperCase() === colorVal
            && s.design_name.toUpperCase() === patVal
            && Math.abs((parseFloat(s.spec_qty) || 0) - qtyVal) < 0.01
            && Math.abs((parseFloat(s.spec_weight) || 0) - wtVal) < 0.01
        );
        if (match) {
            const prevQty = parseFloat(match.qty) || 0;
            const prevWt = parseFloat(match.net_weight) || 0;
            const newTot = prevQty + qtyVal;
            noticeDiv.style.display = 'block';
            noticeDiv.className = 'roll-stock-notice mb-3 p-2.5 rounded bg-info-subtle text-info-emphasis border border-info-subtle';
            noticeDiv.innerHTML = `
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <i class="bi bi-clock-history text-info me-1"></i>
                        <strong>Registered Specification Found:</strong> Previous Count: <strong>${prevQty} Rolls</strong> (${prevWt.toFixed(2)} kg).
                    </div>
                    <div>
                        <span class="badge bg-success text-white px-2 py-1">New Accumulated Stock: ${newTot} Rolls</span>
                    </div>
                </div>
                <div class="text-muted small mt-1" style="font-size: 0.72rem;">
                    Entering this bill will add <strong>${qtyVal} roll(s)</strong> to the previous count. Duplicate register entries will be removed.
                </div>
            `;
            return;
        }
    }
    noticeDiv.style.display = 'none';
    noticeDiv.innerHTML = '';
}

function applyAutoFetchedRollPhoto(rollId, photoPath, photoUrl, photoName) {
    const card = document.getElementById('rollCard_' + rollId);
    if (!card) return;
    const existingInput = card.querySelector('input[name$="[existing_photo]"]');
    if (existingInput) existingInput.value = photoPath || '';
    card.dataset.photoUrl = photoUrl || '';
    card.dataset.photoName = photoName || 'Previous Roll Photo';
    card.dataset.autoPhotoFetched = '1';
    renderRollPhotoPreviewChip(rollId, photoUrl, photoName || 'Previous Roll Photo');
    syncRollsTable();
}

function scheduleRollPhotoAutoFetch(idx) {
    if (rollPhotoLookupTimers[idx]) {
        clearTimeout(rollPhotoLookupTimers[idx]);
    }
    rollPhotoLookupTimers[idx] = setTimeout(() => {
        const card = document.getElementById('rollCard_' + idx);
        if (!card || card.dataset.manualPhoto === '1') return;

        const fileInput = card.querySelector('.roll-input-photo');
        if (fileInput && fileInput.files && fileInput.files.length > 0) return;

        const existingInput = card.querySelector('input[name$="[existing_photo]"]');
        const hasSavedPhoto = existingInput && existingInput.value.trim() !== '' && card.dataset.autoPhotoFetched !== '1';
        if (hasSavedPhoto) return;

        const color = (card.querySelector('.roll-input-color')?.value || '').trim().toUpperCase();
        const pattern = (card.querySelector('.roll-input-pattern')?.value || '').trim().toUpperCase();
        const qty = parseFloat(card.querySelector('.roll-input-rq')?.value || '0') || 0;
        const weight = parseFloat(card.querySelector('.roll-input-weight')?.value || '0') || 0;

        if (!color || !pattern || qty <= 0 || weight <= 0) return;

        // 1. Check previous rows in the same form first
        const allCards = Array.from(document.querySelectorAll('#rollsContainer .roll-card'));
        for (const other of allCards) {
            if (other === card) continue;
            const oColor = (other.querySelector('.roll-input-color')?.value || '').trim().toUpperCase();
            const oPattern = (other.querySelector('.roll-input-pattern')?.value || '').trim().toUpperCase();
            const oQty = parseFloat(other.querySelector('.roll-input-rq')?.value || '0') || 0;
            const oWeight = parseFloat(other.querySelector('.roll-input-weight')?.value || '0') || 0;
            if (oColor === color && oPattern === pattern && Math.abs(oQty - qty) < 0.01 && Math.abs(oWeight - weight) < 0.01) {
                const oExisting = other.querySelector('input[name$="[existing_photo]"]')?.value?.trim() || '';
                const oUrl = other.dataset.photoUrl || '';
                if (oExisting || oUrl) {
                    applyAutoFetchedRollPhoto(idx, oExisting, oUrl || oExisting, other.dataset.photoName || 'Previous Roll Photo');
                    return;
                }
            }
        }

        // 2. Dynamically fetch from previous saved roll purchases (photo only; never price/HSN)
        if (!rollPhotoLookupUrl) return;
        const concernSelect = document.querySelector('select[name="concern_id"], input[name="concern_id"]');
        const cid = concernSelect ? (concernSelect.value || '') : '';
        const params = new URLSearchParams({
            color,
            pattern,
            qty: String(qty),
            weight: String(weight),
        });
        if (cid) params.set('concern_id', cid);

        fetch(rollPhotoLookupUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                const currentCard = document.getElementById('rollCard_' + idx);
                if (!currentCard || currentCard.dataset.manualPhoto === '1') return;
                if (data && data.found && data.photo_path) {
                    applyAutoFetchedRollPhoto(idx, data.photo_path, data.photo_url || data.photo_path, data.photo_name || 'Previous Roll Photo');
                }
            })
            .catch(() => {});
    }, 200);
}

function applySavedRollSpec(selectEl, idx) {
    if (!selectEl) return;
    const val = selectEl.value;

    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt || !opt.value) return;
    const card = document.getElementById('rollCard_' + idx);
    if (!card) return;

    const color = opt.getAttribute('data-color') || '';
    const pattern = opt.getAttribute('data-pattern') || '';
    const price = parseFloat(opt.getAttribute('data-price') || 0);
    const hsn = opt.getAttribute('data-hsn') || '';

    const colorInp = card.querySelector('.roll-input-color');
    const patInp = card.querySelector('.roll-input-pattern');
    const priceInp = card.querySelector('.roll-input-price');
    const hsnSel = card.querySelector('.roll-input-hsn');

    if (colorInp) colorInp.value = color;
    if (patInp) patInp.value = pattern;
    if (priceInp && price > 0 && (!priceInp.value || parseFloat(priceInp.value) === 0)) {
        priceInp.value = price.toFixed(2);
    }
    if (hsnSel && hsn) {
        hsnSel.value = hsn;
        setHsnInputMetadata(hsnSel, hsn);
        onRollHsnChange(idx);
    }

    onRollColorOrPatternChange(idx);
    syncRollsTable();
}

function viewCurrentRollSpec(idx) {
    targetRollRowIndex = idx || 1;
    const card = document.getElementById('rollCard_' + idx);
    const selectEl = document.getElementById('rollQuickSelect_' + idx);

    let selectedPattern = '';
    let selectedColor = '';

    if (selectEl && selectEl.value) {
        const parts = selectEl.value.split('|');
        selectedPattern = parts[0] || '';
        selectedColor = parts[1] || '';
    } else if (card) {
        const colorInp = card.querySelector('.roll-input-color');
        const patInp = card.querySelector('.roll-input-pattern');
        selectedColor = colorInp ? colorInp.value.trim().toUpperCase() : '';
        selectedPattern = patInp ? patInp.value.trim().toUpperCase() : '';
    }

    let foundSpec = null;
    if (selectedPattern && selectedColor && Array.isArray(savedRollSpecsRegistry)) {
        foundSpec = savedRollSpecsRegistry.find(s => 
            s.design_name.toUpperCase() === selectedPattern.toUpperCase() && 
            s.color.toUpperCase() === selectedColor.toUpperCase()
        );
    }

    openViewRollSpecsModal(idx, foundSpec);
}

function openCreateDesignModal(idx) {
    targetRollRowIndex = idx || 1;
    document.getElementById('newDesignTargetRow').value = targetRollRowIndex;

    document.getElementById('newDesignPattern').value = '';
    document.getElementById('newDesignColor').value = '';
    document.getElementById('newDesignPrice').value = '';
    document.getElementById('newDesignHsn').value = '';

    const card = document.getElementById('rollCard_' + targetRollRowIndex);
    if (card) {
        const colorInp = card.querySelector('.roll-input-color');
        const patInp = card.querySelector('.roll-input-pattern');
        const priceInp = card.querySelector('.roll-input-price');
        const hsnSel = card.querySelector('.roll-input-hsn');
        if (colorInp && colorInp.value) document.getElementById('newDesignColor').value = colorInp.value.trim().toUpperCase();
        if (patInp && patInp.value) document.getElementById('newDesignPattern').value = patInp.value.trim().toUpperCase();
        if (priceInp && priceInp.value) document.getElementById('newDesignPrice').value = priceInp.value;
        if (hsnSel && hsnSel.value) document.getElementById('newDesignHsn').value = hsnSel.value;
    }

    const viewModalEl = document.getElementById('modalViewRollSpecs');
    const viewModal = bootstrap.Modal.getInstance(viewModalEl);
    if (viewModal) viewModal.hide();

    const modal = new bootstrap.Modal(document.getElementById('modalCreateRollDesign'));
    modal.show();
}

function saveAndApplyRollDesign() {
    const rowIdx = parseInt(document.getElementById('newDesignTargetRow').value) || 1;
    const pattern = document.getElementById('newDesignPattern').value.trim().toUpperCase();
    const color = document.getElementById('newDesignColor').value.trim().toUpperCase();
    const price = parseFloat(document.getElementById('newDesignPrice').value) || 0.0;
    const hsn = document.getElementById('newDesignHsn').value.trim().toUpperCase();
    const weight = 0.0;
    const supplier = '';

    if (!pattern || !color) {
        alert('Please provide both Design Name / Pattern and Color / Shade.');
        return;
    }

    const btn = document.getElementById('btnSubmitRollDesign');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    const formData = new FormData();
    formData.append('design_name', pattern);
    formData.append('color', color);
    formData.append('unit_price', price);
    formData.append('hsn_code', hsn);
    formData.append('net_weight', weight);
    formData.append('supplier_name', supplier);
    if (window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.selectedCid) {
        formData.append('concern_id', String(window.PURCHASE_BILLING_CONFIG.selectedCid));
    }

    fetch((window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.rollSpecSaveUrl : ''), {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> Save & Apply to Roll';

        if (res.success) {
            const spec = res.spec || {
                design_name: pattern,
                color: color,
                last_unit_price: price,
                hsn_code: hsn,
                net_weight: weight,
                qty: 0,
                unit: 'Rolls',
                bills_count: 0,
                last_bill_no: '',
                last_supplier_name: supplier
            };

            const existingIdx = savedRollSpecsRegistry.findIndex(s => 
                s.design_name.toUpperCase() === pattern && s.color.toUpperCase() === color
            );
            if (existingIdx >= 0) {
                savedRollSpecsRegistry[existingIdx] = spec;
            } else {
                savedRollSpecsRegistry.push(spec);
                savedRollSpecsRegistry.sort((a,b) => a.design_name.localeCompare(b.design_name));
            }

            updateAllRollQuickSelects(`${pattern}|${color}`, rowIdx);

            const card = document.getElementById('rollCard_' + rowIdx);
            if (card) {
                const colorInp = card.querySelector('.roll-input-color');
                const patInp = card.querySelector('.roll-input-pattern');
                const priceInp = card.querySelector('.roll-input-price');
                const hsnSel = card.querySelector('.roll-input-hsn');
                const wtInp = card.querySelector('.roll-input-weight');

                if (colorInp) colorInp.value = color;
                if (patInp) patInp.value = pattern;
                if (priceInp && price > 0) priceInp.value = price.toFixed(2);
                if (wtInp && weight > 0 && (!wtInp.value || parseFloat(wtInp.value) === 0)) wtInp.value = weight.toFixed(2);
                if (hsnSel && hsn) {
                    hsnSel.value = hsn;
                    setHsnInputMetadata(hsnSel, hsn);
                    onRollHsnChange(rowIdx);
                }

                onRollColorOrPatternChange(rowIdx);
                syncRollsTable();
            }

            updateRollDatalists(pattern, color);

            const modalEl = document.getElementById('modalCreateRollDesign');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();

            showToastNotice(`Design registered successfully: ${pattern} • ${color}`);
        } else {
            alert('Failed to register design: ' + (res.message || 'Unknown error'));
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> Save & Apply to Roll';
        console.error('Error saving roll spec:', err);
        alert('Server connection error. Please try again.');
    });
}

function updateAllRollQuickSelects(selectedVal = '', targetRowIdx = 1) {
    document.querySelectorAll('.roll-quick-select').forEach(sel => {
        const rowIdMatch = sel.id ? sel.id.match(/rollQuickSelect_(\d+)/) : null;
        const rowId = rowIdMatch ? parseInt(rowIdMatch[1]) : null;
        const currentVal = (rowId === targetRowIdx) ? selectedVal : sel.value;
        sel.innerHTML = getSavedRollSpecsOptionsHtml(currentVal);
    });
}

function updateRollDatalists(pattern, color) {
    const patList = document.getElementById('rollPatternList');
    if (patList) {
        let exists = false;
        for (let opt of patList.options) {
            if (opt.value.toUpperCase() === pattern.toUpperCase()) { exists = true; break; }
        }
        if (!exists) {
            const opt = document.createElement('option');
            opt.value = pattern;
            patList.appendChild(opt);
        }
    }

    const colList = document.getElementById('rollColorList');
    if (colList) {
        let exists = false;
        for (let opt of colList.options) {
            if (opt.value.toUpperCase() === color.toUpperCase()) { exists = true; break; }
        }
        if (!exists) {
            const opt = document.createElement('option');
            opt.value = color;
            colList.appendChild(opt);
        }
    }
}

function openViewRollSpecsModal(idx, foundSpec = null) {
    targetRollRowIndex = idx || 1;
    const detailCard = document.getElementById('viewSpecDetailCard');
    
    if (foundSpec) {
        detailCard.style.display = 'block';
        document.getElementById('vSpecPatternBadge').textContent = foundSpec.design_name || '-';
        document.getElementById('vSpecColorBadge').textContent = foundSpec.color || '-';
        document.getElementById('vSpecQty').textContent = (parseFloat(foundSpec.qty) || 0) + ' ' + (foundSpec.unit || 'Rolls');
        document.getElementById('vSpecWeight').textContent = (parseFloat(foundSpec.net_weight) || 0).toFixed(2) + ' kg';
        document.getElementById('vSpecPrice').textContent = '₹' + (parseFloat(foundSpec.last_unit_price) || 0).toFixed(2);
        document.getElementById('vSpecHsn').textContent = foundSpec.hsn_code || 'N/A';
        document.getElementById('vSpecBillsCount').textContent = foundSpec.bills_count || '0';
        document.getElementById('vSpecLastBill').textContent = foundSpec.last_bill_no || 'N/A';
        document.getElementById('vSpecSupplier').textContent = foundSpec.last_supplier_name || 'N/A';
    } else {
        detailCard.style.display = 'none';
    }

    const searchInput = document.getElementById('vSpecSearchInput');
    if (searchInput) searchInput.value = '';
    renderRegistrySpecsTable('');

    const modal = new bootstrap.Modal(document.getElementById('modalViewRollSpecs'));
    modal.show();
}

function renderRegistrySpecsTable(filter = '') {
    const tbody = document.getElementById('tbodyRegistrySpecs');
    const countSpan = document.getElementById('vSpecTotalCount');
    if (!tbody) return;

    if (!Array.isArray(savedRollSpecsRegistry) || savedRollSpecsRegistry.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-3">No saved color & design specifications registered yet. Click "+ Register New Design" to add one!</td></tr>`;
        if (countSpan) countSpan.textContent = '0';
        return;
    }

    const q = filter.trim().toUpperCase();
    const filtered = savedRollSpecsRegistry.filter(s => {
        if (!q) return true;
        return (s.design_name && s.design_name.toUpperCase().includes(q)) ||
               (s.color && s.color.toUpperCase().includes(q)) ||
               (s.hsn_code && s.hsn_code.toUpperCase().includes(q)) ||
               (s.last_supplier_name && s.last_supplier_name.toUpperCase().includes(q));
    });

    if (countSpan) countSpan.textContent = filtered.length;

    if (filtered.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-3">No matching specifications found for "${escapeHtml(filter)}".</td></tr>`;
        return;
    }

    let rowsHtml = '';
    filtered.forEach(s => {
        const qty = parseFloat(s.qty) || 0;
        const wt = parseFloat(s.net_weight) || 0;
        const price = parseFloat(s.last_unit_price) || 0;
        const safeDesign = escapeHtml(s.design_name);
        const safeColor = escapeHtml(s.color);

        rowsHtml += `
            <tr>
                <td class="fw-bold text-dark font-monospace">${safeDesign}</td>
                <td><span class="badge bg-secondary-subtle text-secondary border font-monospace">${safeColor}</span></td>
                <td class="text-end fw-semibold text-primary">${qty} ${escapeHtml(s.unit || 'Rolls')}</td>
                <td class="text-end text-muted">${wt.toFixed(2)}</td>
                <td class="text-end fw-semibold text-success">₹${price.toFixed(2)}</td>
                <td class="text-muted">${escapeHtml(s.hsn_code || '-')}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-primary btn-sm py-0 px-2 fw-semibold" onclick="selectSpecFromRegistry('${safeDesign}', '${safeColor}')">
                        <i class="bi bi-arrow-down-left me-1"></i> Apply
                    </button>
                </td>
            </tr>
        `;
    });
    tbody.innerHTML = rowsHtml;
}

function filterRegistrySpecsTable(val) {
    renderRegistrySpecsTable(val);
}

function selectSpecFromRegistry(pattern, color) {
    const val = `${pattern}|${color}`;
    const sel = document.getElementById('rollQuickSelect_' + targetRollRowIndex);
    if (sel) {
        sel.value = val;
        applySavedRollSpec(sel, targetRollRowIndex);
    } else {
        const spec = savedRollSpecsRegistry.find(s => 
            s.design_name.toUpperCase() === pattern.toUpperCase() && 
            s.color.toUpperCase() === color.toUpperCase()
        );
        if (spec) {
            const card = document.getElementById('rollCard_' + targetRollRowIndex);
            if (card) {
                const colorInp = card.querySelector('.roll-input-color');
                const patInp = card.querySelector('.roll-input-pattern');
                const priceInp = card.querySelector('.roll-input-price');
                const hsnSel = card.querySelector('.roll-input-hsn');

                if (colorInp) colorInp.value = spec.color;
                if (patInp) patInp.value = spec.design_name;
                if (priceInp && parseFloat(spec.last_unit_price) > 0) priceInp.value = parseFloat(spec.last_unit_price);
                if (hsnSel && spec.hsn_code) {
                    hsnSel.value = spec.hsn_code;
                    setHsnInputMetadata(hsnSel, spec.hsn_code);
                    onRollHsnChange(targetRollRowIndex);
                }
                onRollColorOrPatternChange(targetRollRowIndex);
                syncRollsTable();
            }
        }
    }

    const modalEl = document.getElementById('modalViewRollSpecs');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();

    showToastNotice(`Applied: ${pattern} • ${color}`);
}

function showToastNotice(msg) {
    let toast = document.getElementById('rollSpecQuickToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'rollSpecQuickToast';
        toast.className = 'position-fixed bottom-0 end-0 p-3';
        toast.style.zIndex = '9999';
        document.body.appendChild(toast);
    }
    toast.innerHTML = `
        <div class="toast align-items-center text-bg-dark border-0 show shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center gap-2">
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <span>${escapeHtml(msg)}</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    `;
    setTimeout(() => {
        if (toast) toast.innerHTML = '';
    }, 3500);
}

function getGlobalTaxSettings() {
    return {
        taxMode: document.getElementById('globalTaxMode')?.value || 'Include GST',
        gstType: document.getElementById('globalGstType')?.value || 'Exempted',
        taxInputType: document.getElementById('globalTaxInputType')?.value || 'Percentage',
    };
}

function syncGlobalTaxControlsToAllRows() {
    const { taxMode, gstType, taxInputType } = getGlobalTaxSettings();
    const wrap = document.getElementById('globalTaxInputTypeWrap');
    if (wrap) wrap.style.display = gstType === 'Exempted' ? 'none' : '';

    const syncRowTaxGroup = (card, prefix) => {
        const taxModeEl = card.querySelector(`.${prefix}-input-tax-mode`);
        const gstEl = card.querySelector(`.${prefix}-input-gst`);
        const taxTypeEl = card.querySelector(`.${prefix}-input-tax-type`);
        if (taxModeEl) taxModeEl.value = taxMode;
        if (taxTypeEl) taxTypeEl.value = taxInputType;

        const hsnEl = card.querySelector(`.${prefix}-input-hsn`);
        const hsnRate = parseFloat(hsnEl?.dataset?.hsnGstRate ?? '');
        const hasHsnRate = Number.isFinite(hsnRate) && hsnRate > 0;
        const currentRowGstType = gstEl?.value || 'Exempted';

        if (gstEl) {
            gstEl.value = gstType;
        }
        if (gstType === 'Exempted') {
            [`.${prefix}-input-sgst`, `.${prefix}-input-cgst`, `.${prefix}-input-igst`].forEach(sel => {
                const inp = card.querySelector(sel);
                if (inp) inp.value = '';
            });
        } else if (taxInputType === 'Percentage' && hasHsnRate) {
            applyHsnRateToGstInputs(card, prefix);
        }
    };

    document.querySelectorAll('.roll-card').forEach(card => {
        const id = card.id.replace('rollCard_', '');
        syncRowTaxGroup(card, 'roll');
        onRollGstTypeChange(id);
    });
    document.querySelectorAll('.other-card').forEach(card => {
        const id = card.id.replace('otherCard_', '');
        syncRowTaxGroup(card, 'other');
        onOtherGstTypeChange(id);
    });
    document.querySelectorAll('.finished-card').forEach(card => {
        const id = card.id.replace('finishedCard_', '');
        syncRowTaxGroup(card, 'fg');
        card.querySelectorAll('.fg-variant-row').forEach(row => {
            const vTaxMode = row.querySelector('.fg-variant-tax-mode');
            const vGstType = row.querySelector('.fg-variant-gst-type');
            if (vTaxMode) vTaxMode.value = taxMode;
            if (vGstType) vGstType.value = gstType;
        });
        if (typeof onFinishedGstTypeChange === 'function') onFinishedGstTypeChange(id);
    });
    document.querySelectorAll('.simple-purchase-card').forEach(card => {
        const id = card.id.replace('simpleCard_', '');
        syncRowTaxGroup(card, 'simple');
        onSimpleGstTypeChange(id);
    });
}

function addRollRow() {
    rollCounter++;
    document.getElementById('itemsValidationError')?.classList.add('d-none');
    const rollCode = generateRollCode(rollCounter);
    const container = document.getElementById('rollsContainer');
    document.getElementById('noRollsPlaceholder')?.classList.add('d-none');
    const globalTax = getGlobalTaxSettings();
    const tr = document.createElement('tr');
    tr.className = 'roll-card';
    tr.id = 'rollCard_' + rollCounter;

    tr.innerHTML = `
        <td class="text-center px-1">
            <div class="fw-bold text-dark font-monospace small">${rollCounter}</div>
            <span class="badge bg-dark font-monospace roll-code-badge d-none" id="rollCodeBadge_${rollCounter}">${rollCode}</span>
            <input type="hidden" name="rolls[${rollCounter}][existing_photo]" value="">
        </td>
        <td class="px-1">
            <input type="text" name="rolls[${rollCounter}][roll_code]" class="form-control form-control-sm px-1 font-monospace text-uppercase roll-input-code" placeholder="Fabric name" value="" required oninput="updateRollHeaderCode(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="text" name="rolls[${rollCounter}][color]" list="rollColorList" class="form-control form-control-sm px-1 text-uppercase roll-input-color" placeholder="Color" value="" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
            <div class="roll-stock-notice small mt-1" id="rollStockNotice_${rollCounter}" style="display: none;"></div>
        </td>
        <td class="px-1">
            <input type="text" name="rolls[${rollCounter}][pattern]" list="rollPatternList" class="form-control form-control-sm px-1 text-uppercase roll-input-pattern" placeholder="Pattern" value="" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="number" min="1" step="1" name="rolls[${rollCounter}][rq]" class="form-control form-control-sm px-1 text-end roll-input-rq" placeholder="1" value="1" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="number" step="0.01" min="0.01" name="rolls[${rollCounter}][weight]" class="form-control form-control-sm px-1 text-end roll-input-weight" placeholder="0.00" value="" required oninput="onRollColorOrPatternChange(${rollCounter}); syncRollsTable()">
        </td>
        <td class="px-1">
            <input type="number" step="any" min="${(window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.isExchangeBill) ? '0' : '0.01'}" name="rolls[${rollCounter}][price]" class="form-control form-control-sm px-1 text-end roll-input-price" placeholder="0.00" value="" required oninput="syncRollsTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <input type="text" name="rolls[${rollCounter}][hsn]" class="form-control form-control-sm px-1 font-monospace roll-input-hsn" placeholder="HSN" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} autocomplete="off" oninput="onRollHsnInput(${rollCounter})" onchange="onRollHsnChange(${rollCounter})">
                ${isProductAddingForm ? '' : `<button type="button" class="btn btn-outline-primary px-1" title="Add HSN" onclick="promptAddHsn(${rollCounter})">+</button>`}
            </div>
            <small class="hsn-rate-note text-muted d-block"></small>
        </td>
        <td class="px-1">
            <input type="hidden" name="rolls[${rollCounter}][tax_mode]" class="roll-input-tax-mode" value="${escapeHtml(globalTax.taxMode)}">
            <input type="hidden" name="rolls[${rollCounter}][gst]" class="roll-input-gst" value="${escapeHtml(globalTax.gstType)}">
            <input type="hidden" name="rolls[${rollCounter}][tax_input_type]" class="roll-input-tax-type" value="${escapeHtml(globalTax.taxInputType)}">
            <span class="badge bg-light text-dark border ${globalTax.gstType === 'Exempted' ? '' : 'd-none'}" id="rollExemptBadge_${rollCounter}">Exempted</span>
            <div class="${globalTax.gstType === 'Exempted' ? 'd-none' : ''} roll-gst-dynamic-container" id="gstDynamic_${rollCounter}">
                <div class="d-flex gap-1">
                    <div class="flex-fill roll-sgst-col" id="sgstCol_${rollCounter}">
                        <input type="number" step="0.01" min="0" name="rolls[${rollCounter}][sgst]" class="form-control form-control-sm px-1 roll-input-sgst" value="0" placeholder="SGST" title="SGST" oninput="syncRollsTable()">
                    </div>
                    <div class="flex-fill roll-cgst-col" id="cgstCol_${rollCounter}">
                        <input type="number" step="0.01" min="0" name="rolls[${rollCounter}][cgst]" class="form-control form-control-sm px-1 roll-input-cgst" value="0" placeholder="CGST" title="CGST" oninput="syncRollsTable()">
                    </div>
                    <div class="flex-fill roll-igst-col d-none" id="igstCol_${rollCounter}">
                        <input type="number" step="0.01" min="0" name="rolls[${rollCounter}][igst]" class="form-control form-control-sm px-1 roll-input-igst" value="0" placeholder="IGST" title="IGST" oninput="syncRollsTable()">
                    </div>
                </div>
            </div>
        </td>
        ${isProductAddingForm ? `
        <td class="px-1">
            <input type="date" name="rolls[${rollCounter}][purchase_date]" class="form-control form-control-sm px-1 roll-input-purchase-date" title="Optional Purchase Date">
        </td>
        <td class="px-1">
            <input type="date" name="rolls[${rollCounter}][expiry_date]" class="form-control form-control-sm px-1 roll-input-expiry-date" title="Optional Expiry Date">
        </td>` : ''}
        <td class="px-1 roll-photo-td">
            <input type="hidden" name="rolls[${rollCounter}][existing_photo]" value="">
            <input type="file" name="rolls[${rollCounter}][photo]" id="rollPhotoInput_${rollCounter}" class="visually-hidden roll-input-photo" accept=".jpg,.jpeg,.png,.webp,.avif" onchange="previewRollPhoto(this, ${rollCounter})">
            <label for="rollPhotoInput_${rollCounter}" id="rollPhotoTrigger_${rollCounter}" class="roll-photo-upload-btn" title="Upload roll photo">
                <i class="bi bi-cloud-arrow-up"></i>
                <span>Upload</span>
            </label>
            <div class="roll-photo-preview-inline d-none" id="photoPreview_${rollCounter}"></div>
            <div class="text-danger small mt-1 d-none roll-photo-error" id="rollPhotoError_${rollCounter}" style="font-size:0.68rem;line-height:1.2;"></div>
        </td>
        <td class="text-center px-1">
            <button type="button" class="btn btn-outline-danger btn-sm roll-delete-btn" title="Delete Roll" onclick="removeRollRow(${rollCounter})">
                <i class="bi bi-trash3"></i>
            </button>
        </td>
    `;
    container.appendChild(tr);
    onRollGstTypeChange(rollCounter);
}

function removeRollRow(id) {
    const card = document.getElementById('rollCard_' + id);
    if (card) {
        card.remove();
        syncRollsTable();
    }
}

function calculateItemTax(card, prefix, qty, price, hsnRateOverride, variantRow = null) {
    const globalTaxMode = document.getElementById('globalTaxMode')?.value || 'Include GST';
    const globalGstType = document.getElementById('globalGstType')?.value || 'Exempted';
    const taxMode = variantRow?.querySelector('.fg-variant-tax-mode')?.value
        || card.querySelector(`.${prefix}-input-tax-mode`)?.value
        || globalTaxMode;
    const taxType = card.querySelector(`.${prefix}-input-tax-type`)?.value
        || document.getElementById('globalTaxInputType')?.value
        || 'Percentage';

    let sgstVal = parseFloat(card.querySelector(`.${prefix}-input-sgst`)?.value) || 0;
    let cgstVal = parseFloat(card.querySelector(`.${prefix}-input-cgst`)?.value) || 0;
    let igstVal = parseFloat(card.querySelector(`.${prefix}-input-igst`)?.value) || 0;
    const hsnRateText = hsnRateOverride === undefined ? '' : hsnRateOverride;
    const hsnRate = hsnRateText !== '' ? parseFloat(hsnRateText) : null;
    const rowGstType = variantRow?.querySelector('.fg-variant-gst-type')?.value
        || card.querySelector(`.${prefix}-input-gst`)?.value
        || (isProductAddingForm && prefix === 'fg' ? globalGstType : 'Exempted');
    const isExempted = globalGstType === 'Exempted' || rowGstType === 'Exempted';
    const usesVariantGstRate = !isExempted &&
        prefix === 'fg' &&
        isProductAddingForm &&
        hsnRate !== null &&
        Number.isFinite(hsnRate) &&
        hsnRate > 0;
    const isPct = usesVariantGstRate || taxType === 'Percentage';
    const gstType = isExempted
        ? 'Exempted'
        : (usesVariantGstRate ? 'Both (CGST and SGST)' : rowGstType);
    if (prefix === 'fg' && isPct && hsnRate !== null && Number.isFinite(hsnRate)) {
        if (gstType === 'Both (CGST and SGST)') {
            sgstVal = hsnRate / 2;
            cgstVal = hsnRate / 2;
        } else if (gstType === 'CGST') {
            cgstVal = hsnRate / 2;
        } else if (gstType === 'SGST') {
            sgstVal = hsnRate / 2;
        } else if (gstType === 'IGST') {
            igstVal = hsnRate;
        }
    }

    let base = 0;
    let tax = 0;
    let total = 0;
    let badge = '';
    let taxHtml = '';

    const gross = prefix === 'simple' ? price : qty * price;

    if (gstType === 'Exempted') {
        base = gross;
        tax = 0;
        total = gross;
        badge = '<span class="badge bg-light text-dark border">EXEMPTED</span>';
        taxHtml = '<div class="fw-semibold">₹0.00</div>';
        return { base, tax, total, badge, taxHtml, taxMode };
    }

    if (taxMode === 'Include GST') {
        // Tax Inclusive: Gross is the final total value
        total = gross;
        if (!isPct) {
            if (gstType === 'Both (CGST and SGST)') {
                tax = sgstVal + cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (CGST & SGST)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })} + SGST: ₹${sgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                tax = cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                tax = sgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                tax = igstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
            tax = Math.min(tax, gross);
            base = Math.max(0, gross - tax);
        } else {
            let rate = 0;
            if (gstType === 'Both (CGST and SGST)') {
                rate = sgstVal + cgstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                const cgstAmt = rate > 0 ? (tax * (cgstVal / rate)) : 0;
                const sgstAmt = rate > 0 ? (tax * (sgstVal / rate)) : 0;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (${sgstVal}%+${cgstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} + SGST: ₹${sgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                rate = cgstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST (${cgstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                rate = sgstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST (${sgstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                rate = igstVal;
                base = rate > 0 ? (gross / (1 + (rate / 100))) : gross;
                tax = gross - base;
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST (${igstVal}%)</span> <span class="badge bg-info-subtle text-info border">INCL</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
        }
    } else {
        // Exclude GST: Gross is the Base (Tax is added on top)
        base = gross;
        if (!isPct) {
            if (gstType === 'Both (CGST and SGST)') {
                tax = sgstVal + cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (CGST & SGST)</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })} + SGST: ₹${sgstVal.toLocaleString('en-IN', { minimumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                tax = cgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                tax = sgstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                tax = igstVal;
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
        } else {
            if (gstType === 'Both (CGST and SGST)') {
                const cgstAmt = base * (cgstVal / 100);
                const sgstAmt = base * (sgstVal / 100);
                tax = cgstAmt + sgstAmt;
                badge = `<span class="badge bg-primary-subtle text-primary border">Both (SGST: ${sgstVal}%, CGST: ${cgstVal}%)</span>`;
                taxHtml = `
                    <div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                    <small class="text-muted d-block" style="font-size: 0.72rem; white-space: nowrap;">CGST: ₹${cgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} + SGST: ₹${sgstAmt.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</small>
                `;
            } else if (gstType === 'CGST') {
                tax = base * (cgstVal / 100);
                badge = `<span class="badge bg-primary-subtle text-primary border">CGST (${cgstVal}%)</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else if (gstType === 'SGST') {
                tax = base * (sgstVal / 100);
                badge = `<span class="badge bg-primary-subtle text-primary border">SGST (${sgstVal}%)</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            } else {
                tax = base * (igstVal / 100);
                badge = `<span class="badge bg-primary-subtle text-primary border">IGST (${igstVal}%)</span>`;
                taxHtml = `<div class="fw-bold text-dark">₹${tax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>`;
            }
        }
        total = base + tax;
    }

    return { base, tax, total, badge, taxHtml, taxMode };
}

function calculateRollTax(card, rq, price) {
    return calculateItemTax(card, 'roll', rq, price);
}

function syncRollsTable() {
    const tbody = document.getElementById('rollsInventoryTableBody');
    tbody.innerHTML = '';

    const cards = document.querySelectorAll('#rollsContainer .roll-card');
    let totalRolls = cards.length;
    let totalRq = 0;
    let totalWeight = 0;
    let totalTaxable = 0;
    let totalTax = 0;
    let colors = new Set();

    document.getElementById('rollBadgeCount').textContent = totalRolls;
    document.getElementById('rollCountHeader').textContent = totalRolls;
    document.getElementById('overviewRollsCount').textContent = totalRolls;

    if (totalRolls === 0) {
        document.getElementById('noRollsPlaceholder')?.classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="13" class="text-center py-3 text-muted">Add fabric rolls to see inventory details.</td></tr>';
        document.getElementById('overviewRollsWeight').textContent = '0.00';
        document.getElementById('overviewRollsVal').textContent = '₹0.00';
        document.getElementById('metricRolls').textContent = '0 Rolls';
        document.getElementById('metricRq').textContent = '0';
        document.getElementById('metricColorsDesigns').textContent = '0 Colors';
        document.getElementById('metricWeight').textContent = '0.00 kg';
        document.getElementById('metricTotalInclTax').textContent = '₹0.00';
        recalcOverallSummary();
        return;
    }

    document.getElementById('noRollsPlaceholder')?.classList.add('d-none');

    cards.forEach(function(card, idx) {
        const id = card.id.replace('rollCard_', '');
        const rawCode = card.querySelector('.roll-input-code')?.value?.trim() || '';
        const code = rawCode || ('ROLL #' + (idx + 1));
        const rollBadgeCode = generateRollCode(parseInt(id) || (idx + 1), rawCode);
        const headerBadge = card.querySelector('.roll-code-badge');
        if (headerBadge) headerBadge.textContent = rollBadgeCode;

        const color = card.querySelector('.roll-input-color')?.value || '-';
        const pattern = card.querySelector('.roll-input-pattern')?.value || '-';
        const rq = parseInt(card.querySelector('.roll-input-rq')?.value) || 1;
        const weight = parseFloat(card.querySelector('.roll-input-weight')?.value) || 0;
        const price = parseFloat(card.querySelector('.roll-input-price')?.value) || 0;
        const hsnSelect = card.querySelector('.roll-input-hsn');
        const hsn = hsnSelect?.value || '-';

        // Qty == RQ!
        const qty = rq;
        const taxInfo = calculateRollTax(card, rq, price);
        const baseVal = taxInfo.base;
        const taxVal = taxInfo.tax;
        const totalVal = taxInfo.total;
        const gstBadge = taxInfo.badge;

        totalRq += rq;
        totalWeight += weight;
        totalTaxable += baseVal;
        totalTax += taxVal;
        if (color !== '-') colors.add(color.toUpperCase());

        const photoUrl = card.dataset.photoUrl;
        const photoHtml = photoUrl
            ? `<a href="${photoUrl}" target="_blank" title="View Full Roll Photo"><img src="${photoUrl}" class="rounded border shadow-sm" style="width: 36px; height: 36px; object-fit: cover; cursor: pointer;" alt="Roll Photo"></a>`
            : `<i class="bi bi-camera text-muted fs-6" title="No photo uploaded"></i>`;

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${idx + 1}</td>
            <td>${photoHtml}</td>
            <td class="fw-bold font-monospace text-dark">${escapeHtml(code)} <small class="text-muted d-block">${escapeHtml(rollBadgeCode)}</small></td>
            <td class="font-monospace">${hsn}</td>
            <td>${color}</td>
            <td>${pattern}</td>
            <td class="fw-semibold text-primary">${weight.toFixed(2)} kg</td>
            <td>₹${price.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td class="fw-semibold">${qty}</td>
            <td class="fw-semibold">₹${baseVal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td>${gstBadge}</td>
            <td>${taxInfo.taxHtml}</td>
            <td class="table-success fw-bold text-success">₹${totalVal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
        `;
        tbody.appendChild(tr);
    });

    // Update Counts & Badges
    document.getElementById('rollBadgeCount').textContent = totalRolls;
    document.getElementById('rollCountHeader').textContent = totalRolls;
    document.getElementById('overviewRollsCount').textContent = totalRolls;
    document.getElementById('overviewRollsWeight').textContent = totalWeight.toFixed(2);
    document.getElementById('overviewRollsVal').textContent = '₹' + (totalTaxable + totalTax).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // Update Batch Metrics Summary (rollqty and total qty match)
    document.getElementById('metricRolls').textContent = totalRolls + (totalRolls === 1 ? ' Roll' : ' Rolls');
    document.getElementById('metricRq').textContent = totalRq;
    document.getElementById('metricColorsDesigns').textContent = `${colors.size} Colors`;
    document.getElementById('metricWeight').textContent = totalWeight.toFixed(2) + ' kg';
    document.getElementById('metricTotalInclTax').textContent = '₹' + (totalTaxable + totalTax).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    recalcOverallSummary();
}

// ==========================================
// 2. OTHER GARMENT SUPPLIES (IMAGE 2)
// ==========================================
function addOtherRow() {
    otherCounter++;
    document.getElementById('itemsValidationError')?.classList.add('d-none');
    const container = document.getElementById('garmentOtherContainer');
    document.getElementById('noSuppliesPlaceholder').classList.add('d-none');
    const globalTax = getGlobalTaxSettings();

    const tr = document.createElement('tr');
    tr.className = 'other-card';
    tr.id = 'otherCard_' + otherCounter;
    tr.innerHTML = `
        <td class="text-center px-1 fw-bold text-dark font-monospace small">${otherCounter}</td>
        <td class="px-1">
            <input type="hidden" name="garment_other[${otherCounter}][product_no]" class="other-input-code" value="">
            <input type="text" name="garment_other[${otherCounter}][item_name]" class="form-control form-control-sm px-1 other-input-name" placeholder="Item name" value="" required oninput="syncOtherTable()">
        </td>
        <td class="px-1">
            <input type="number" step="1" min="1" name="garment_other[${otherCounter}][quantity]" class="form-control form-control-sm px-1 text-end other-input-qty" placeholder="0" value="" required oninput="syncOtherTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <select name="garment_other[${otherCounter}][unit]" class="form-select form-select-sm px-1 other-input-unit" onchange="onUnitChange(this, ${otherCounter}); syncOtherTable()">
                    ${getUnitOptionsHtml('Pieces')}
                </select>
                <button type="button" class="btn btn-outline-primary px-1" title="Add Unit" onclick="promptAddUnit(${otherCounter})">+</button>
            </div>
        </td>
        <td class="px-1">
            <input type="number" step="any" min="${(window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.isExchangeBill) ? '0' : '0.01'}" name="garment_other[${otherCounter}][unit_price]" class="form-control form-control-sm px-1 text-end other-input-price" placeholder="0.00" value="" required oninput="syncOtherTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <input type="text" name="garment_other[${otherCounter}][hsn]" class="form-control form-control-sm px-1 font-monospace other-input-hsn" placeholder="HSN" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} autocomplete="off" oninput="onOtherHsnInput(${otherCounter})" onchange="onOtherHsnChange(${otherCounter})">
                ${isProductAddingForm ? '' : `<button type="button" class="btn btn-outline-primary px-1" title="Add HSN" onclick="promptAddHsn(${otherCounter}, 'other')">+</button>`}
            </div>
            <small class="hsn-rate-note text-muted d-block"></small>
        </td>
        <td class="px-1">
            <input type="hidden" name="garment_other[${otherCounter}][tax_mode]" class="other-input-tax-mode" value="${escapeHtml(globalTax.taxMode)}">
            <input type="hidden" name="garment_other[${otherCounter}][gst]" class="other-input-gst" value="${escapeHtml(globalTax.gstType)}">
            <input type="hidden" name="garment_other[${otherCounter}][tax_input_type]" class="other-input-tax-type" value="${escapeHtml(globalTax.taxInputType)}">
            <span class="badge bg-light text-dark border ${globalTax.gstType === 'Exempted' ? '' : 'd-none'}" id="otherExemptBadge_${otherCounter}">Exempted</span>
            <div class="${globalTax.gstType === 'Exempted' ? 'd-none' : ''} other-gst-dynamic-container" id="otherGstDynamic_${otherCounter}">
                <div class="d-flex gap-1">
                    <div class="flex-fill other-sgst-col" id="otherSgstCol_${otherCounter}">
                        <input type="number" step="0.01" min="0" name="garment_other[${otherCounter}][sgst]" class="form-control form-control-sm px-1 other-input-sgst" value="" placeholder="SGST" title="SGST" oninput="syncOtherTable()">
                    </div>
                    <div class="flex-fill other-cgst-col" id="otherCgstCol_${otherCounter}">
                        <input type="number" step="0.01" min="0" name="garment_other[${otherCounter}][cgst]" class="form-control form-control-sm px-1 other-input-cgst" value="" placeholder="CGST" title="CGST" oninput="syncOtherTable()">
                    </div>
                    <div class="flex-fill d-none other-igst-col" id="otherIgstCol_${otherCounter}">
                        <input type="number" step="0.01" min="0" name="garment_other[${otherCounter}][igst]" class="form-control form-control-sm px-1 other-input-igst" value="" placeholder="IGST" title="IGST" oninput="syncOtherTable()">
                    </div>
                </div>
            </div>
        </td>
        ${isProductAddingForm ? `
        <td class="px-1">
            <input type="date" name="garment_other[${otherCounter}][purchase_date]" class="form-control form-control-sm px-1 other-input-purchase-date" title="Optional Purchase Date">
        </td>
        <td class="px-1">
            <input type="date" name="garment_other[${otherCounter}][expiry_date]" class="form-control form-control-sm px-1 other-input-expiry-date" title="Optional Expiry Date">
        </td>` : ''}
        <td class="text-center px-1">
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" title="Delete Supply" onclick="removeOtherRow(${otherCounter})">
                <i class="bi bi-trash3"></i>
            </button>
        </td>
    `;
    container.appendChild(tr);
    onOtherGstTypeChange(otherCounter);
}

function removeOtherRow(id) {
    const card = document.getElementById('otherCard_' + id);
    if (card) {
        card.remove();
        syncOtherTable();
    }
}

function syncOtherTable() {
    const tbody = document.getElementById('otherSuppliesTableBody');
    tbody.innerHTML = '';

    const cards = document.querySelectorAll('#garmentOtherContainer .other-card');
    document.getElementById('otherBadgeCount').textContent = cards.length;
    document.getElementById('otherItemsCountBadge').textContent = cards.length + ' Items';
    document.getElementById('overviewOtherCount').textContent = cards.length;

    if (cards.length === 0) {
        document.getElementById('noSuppliesPlaceholder').classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="10" class="text-center py-3 text-muted">Add garment supplies to see their purchase details.</td></tr>';
        document.getElementById('overviewOtherVal').textContent = '₹0.00';
        const metricOtherItems = document.getElementById('metricOtherItems');
        const metricOtherQty = document.getElementById('metricOtherQty');
        const metricOtherSubtotal = document.getElementById('metricOtherSubtotal');
        const metricOtherTax = document.getElementById('metricOtherTax');
        const metricOtherTotalInclTax = document.getElementById('metricOtherTotalInclTax');
        if (metricOtherItems) metricOtherItems.textContent = '0 Items';
        if (metricOtherQty) metricOtherQty.textContent = '0';
        if (metricOtherSubtotal) metricOtherSubtotal.textContent = '₹0.00';
        if (metricOtherTax) metricOtherTax.textContent = '₹0.00';
        if (metricOtherTotalInclTax) metricOtherTotalInclTax.textContent = '₹0.00';
        recalcOverallSummary();
        return;
    }

    document.getElementById('noSuppliesPlaceholder').classList.add('d-none');
    let totalOtherQty = 0;
    let totalOtherBase = 0;
    let totalOtherTax = 0;

    cards.forEach(function(card, idx) {
        const name = card.querySelector('.other-input-name')?.value || '-';
        const hsn = card.querySelector('.other-input-hsn')?.value || '-';
        const qty = parseFloat(card.querySelector('.other-input-qty')?.value) || 0;
        const unit = card.querySelector('.other-input-unit')?.value || 'Pieces';
        const price = parseFloat(card.querySelector('.other-input-price')?.value) || 0;

        const taxInfo = calculateItemTax(card, 'other', qty, price);
        totalOtherQty += qty;
        totalOtherBase += taxInfo.base;
        totalOtherTax += taxInfo.tax;

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${idx + 1}</td>
            <td class="fw-semibold text-dark text-start">${name}</td>
            <td class="font-monospace">${hsn}</td>
            <td class="fw-semibold">${qty.toFixed(2)}</td>
            <td><span class="badge bg-light text-dark border">${unit}</span></td>
            <td>₹${price.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td class="fw-semibold">₹${taxInfo.base.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            <td>${taxInfo.badge}</td>
            <td>${taxInfo.taxHtml}</td>
            <td class="table-success fw-bold text-success">₹${taxInfo.total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
        `;
        tbody.appendChild(tr);
    });

    const otherGrandTotal = totalOtherBase + totalOtherTax;
    const fmtInr = v => '₹' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('overviewOtherVal').textContent = fmtInr(otherGrandTotal);
    const metricOtherItems = document.getElementById('metricOtherItems');
    const metricOtherQty = document.getElementById('metricOtherQty');
    const metricOtherSubtotal = document.getElementById('metricOtherSubtotal');
    const metricOtherTax = document.getElementById('metricOtherTax');
    const metricOtherTotalInclTax = document.getElementById('metricOtherTotalInclTax');
    if (metricOtherItems) metricOtherItems.textContent = cards.length + (cards.length === 1 ? ' Item' : ' Items');
    if (metricOtherQty) metricOtherQty.textContent = Number.isInteger(totalOtherQty) ? String(totalOtherQty) : totalOtherQty.toFixed(2);
    if (metricOtherSubtotal) metricOtherSubtotal.textContent = fmtInr(totalOtherBase);
    if (metricOtherTax) metricOtherTax.textContent = fmtInr(totalOtherTax);
    if (metricOtherTotalInclTax) metricOtherTotalInclTax.textContent = fmtInr(otherGrandTotal);
    recalcOverallSummary();
}

// ==========================================
// 3. FINISHED GOODS LOGIC (IMAGE 3)
// ==========================================
function addFinishedRow(options = {}) {
    finishedCounter++;
    document.getElementById('itemsValidationError')?.classList.add('d-none');
    const container = document.getElementById('finishedGoodsContainer');
    document.getElementById('noFinishedPlaceholder').classList.add('d-none');

    const div = document.createElement('div');
    div.className = 'finished-card card border mb-3 shadow-sm rounded-3';
    div.id = 'finishedCard_' + finishedCounter;
    const catalogFields = buildProductAddingFields(finishedCounter);
    div.innerHTML = `
        <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-tag text-purple" style="color:#8b5cf6;"></i>
                <span class="fw-bold text-dark font-monospace">GARMENT #${finishedCounter}</span>
                <span class="badge bg-purple-subtle text-purple font-monospace px-2 py-1" style="background:#ede9fe; color:#6d28d9;">FG-0${finishedCounter}</span>
            </div>
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="removeFinishedRow(${finishedCounter})">
                <i class="bi bi-trash3 me-1"></i> Delete
            </button>
        </div>
        <div class="card-body p-3">
            ${isProductAddingForm
                ? `<input type="hidden" name="finished_goods[${finishedCounter}][product]" class="fg-input-product" value="">`
                : `<!-- Row 1: Product, Qty, Unit Price of Supplier Cost -->
            <div class="row g-2 mb-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">Product / Style Name <span class="text-danger">*</span></label>
                    <input type="text" name="finished_goods[${finishedCounter}][product]" class="form-control form-control-sm text-uppercase fg-input-product" placeholder="e.g. RED SHIRT" value="" required oninput="document.querySelectorAll('#finishedCard_${finishedCounter} .fg-variant-row').forEach(row => updateProductAddingVariantRow(${finishedCounter}, parseInt(row.dataset.rowIndex, 10))); syncFinishedTable()">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Qty (Pcs) <span class="text-danger">*</span></label>
                    <input type="number" step="1" min="1" name="finished_goods[${finishedCounter}][quantity]" class="form-control form-control-sm fg-input-qty" placeholder="0" value="" required oninput="syncFinishedTable()">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Unit Price of Supplier Cost (₹) <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text small bg-light text-muted">₹</span>
                        <input type="number" step="0.01" min="0.01" name="finished_goods[${finishedCounter}][supplier_cost]" class="form-control form-control-sm fg-input-cost" placeholder="0.00" value="" required oninput="syncFinishedTable()">
                    </div>
                </div>
            </div>`
            }
            ${catalogFields ? `<div class="fg-new-catalog-fields border rounded-3 bg-light p-3 mb-3" hidden>${catalogFields}</div>` : ''}

            <!-- Row 2: HSN, Tax Mode, GST & Dynamic Fields -->
            <div class="row g-2 align-items-end ${isProductAddingForm ? 'd-none' : ''}">
                <div class="col-md-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">HSN Code</label>
                        <a href="javascript:void(0)" class="text-decoration-none small text-primary fw-semibold" onclick="promptAddHsn(${finishedCounter}, 'finished')">+ Add HSN</a>
                    </div>
                    <input type="text" name="finished_goods[${finishedCounter}][hsn]" class="form-control form-control-sm font-monospace fg-input-hsn" data-hsn-autocomplete data-hsn-type="HSN" ${getHsnInputAttributes()} ${isProductAddingForm ? 'required' : ''} autocomplete="off" oninput="onFinishedHsnInput(${finishedCounter})" onchange="onFinishedHsnChange(${finishedCounter})">
                    <small class="hsn-rate-note text-muted d-block mt-1"></small>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Tax Mode</label>
                    <select name="finished_goods[${finishedCounter}][tax_mode]" class="form-select form-select-sm fg-input-tax-mode" onchange="syncFinishedTable()">
                        <option value="Exclude GST">Exclude GST</option>
                        <option value="Include GST" selected>Include GST</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">GST</label>
                    <select name="finished_goods[${finishedCounter}][gst]" class="form-select form-select-sm fg-input-gst" onchange="onFinishedGstTypeChange(${finishedCounter})">
                        <option value="Exempted" selected>Exempted</option>
                        <option value="Both (CGST and SGST)">Both (CGST and SGST)</option>
                        <option value="SGST">SGST</option>
                        <option value="CGST">CGST</option>
                        <option value="IGST">IGST</option>
                    </select>
                </div>
                <div class="col-md-5 d-none fg-gst-dynamic-container" id="fgGstDynamic_${finishedCounter}">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Tax Input Type</label>
                            <select name="finished_goods[${finishedCounter}][tax_input_type]" class="form-select form-select-sm fg-input-tax-type" onchange="onFinishedTaxInputTypeChange(${finishedCounter})">
                                <option value="Percentage" selected>Percentage (%)</option>
                                <option value="Amount">Amount (₹)</option>
                            </select>
                        </div>
                        <div class="col-md-4 fg-sgst-col" id="fgSgstCol_${finishedCounter}">
                            <label class="form-label small fw-semibold mb-1 fg-sgst-label">SGST (%)</label>
                            <input type="number" step="0.01" min="0" name="finished_goods[${finishedCounter}][sgst]" class="form-control form-control-sm fg-input-sgst" value="" placeholder="0" oninput="syncFinishedTable()">
                        </div>
                        <div class="col-md-4 fg-cgst-col" id="fgCgstCol_${finishedCounter}">
                            <label class="form-label small fw-semibold mb-1 fg-cgst-label">CGST (%)</label>
                            <input type="number" step="0.01" min="0" name="finished_goods[${finishedCounter}][cgst]" class="form-control form-control-sm fg-input-cgst" value="" placeholder="0" oninput="syncFinishedTable()">
                        </div>
                        <div class="col-md-4 d-none fg-igst-col" id="fgIgstCol_${finishedCounter}">
                            <label class="form-label small fw-semibold mb-1 fg-igst-label">IGST (%)</label>
                            <input type="number" step="0.01" min="0" name="finished_goods[${finishedCounter}][igst]" class="form-control form-control-sm fg-input-igst" value="" placeholder="0" oninput="syncFinishedTable()">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    container.appendChild(div);
    if (isProductAddingForm) {
        initializeProductAddingFinishedRow(finishedCounter, options);
    }
    if (!options.skipSync) {
        syncFinishedTable();
    }
}

function removeFinishedRow(id) {
    const card = document.getElementById('finishedCard_' + id);
    if (card) {
        card.remove();
        syncFinishedTable();
    }
}

function syncFinishedTable() {
    const tbody = document.getElementById('finishedGoodsTableBody');
    tbody.innerHTML = '';

    const cards = document.querySelectorAll('#finishedGoodsContainer .finished-card');
    let lineCount = 0;
    cards.forEach(card => {
        if (isProductAddingForm) {
            const rows = [...card.querySelectorAll('.fg-variant-row')];
            const firstVariantName = rows[0]?.querySelector('.fg-variant-name')?.value?.trim() || '';
            const productHidden = card.querySelector('.fg-input-product');
            if (productHidden) {
                productHidden.value = firstVariantName;
            }
            const totalQuantity = rows.reduce((sum, row) => sum + (parseInt(row.querySelector('.fg-variant-qty')?.value, 10) || 0), 0);
            lineCount += rows.length;
            const totals = card.querySelector('[id^="fgVariantTotals_"]');
            if (totals) totals.textContent = `${rows.length} variants · ${totalQuantity} pcs`;
        } else {
            lineCount++;
        }
    });
    document.getElementById('finishedBadgeCount').textContent = lineCount;
    document.getElementById('finishedItemsCountBadge').textContent = lineCount + ' Items';
    document.getElementById('overviewFinishedCount').textContent = lineCount;

    if (cards.length === 0) {
        document.getElementById('noFinishedPlaceholder').classList.remove('d-none');
        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-3 text-muted">Add finished goods to see inventory details.</td></tr>';
        document.getElementById('overviewFinishedVal').textContent = '₹0.00';
        const metricFgStyles = document.getElementById('metricFgStyles');
        const metricFgQty = document.getElementById('metricFgQty');
        const metricFgWeight = document.getElementById('metricFgWeight');
        const metricFgSubtotal = document.getElementById('metricFgSubtotal');
        const metricFgTax = document.getElementById('metricFgTax');
        const metricFgTotalInclTax = document.getElementById('metricFgTotalInclTax');
        if (metricFgStyles) metricFgStyles.textContent = '0 Styles';
        if (metricFgQty) metricFgQty.textContent = '0 pcs';
        if (metricFgWeight) metricFgWeight.textContent = '0.00 kg';
        if (metricFgSubtotal) metricFgSubtotal.textContent = '₹0.00';
        if (metricFgTax) metricFgTax.textContent = '₹0.00';
        if (metricFgTotalInclTax) metricFgTotalInclTax.textContent = '₹0.00';
        recalcOverallSummary();
        return;
    }

    document.getElementById('noFinishedPlaceholder').classList.add('d-none');
    let totalFinishedQty = 0;
    let totalFinishedWeight = 0;
    let totalFinishedBase = 0;
    let totalFinishedTax = 0;

    let summaryIndex = 0;
    cards.forEach(function(card) {
        const lines = isProductAddingForm
            ? [...card.querySelectorAll('.fg-variant-row')].map(row => ({
                product: row.querySelector('.fg-variant-name')?.value || '-',
                hsn: row.querySelector('.fg-variant-hsn')?.value || '-',
                qty: parseInt(row.querySelector('.fg-variant-qty')?.value, 10) || 0,
                weight: parseFloat(row.querySelector('.fg-variant-weight')?.value) || 0,
                cost: parseFloat(row.querySelector('.fg-variant-selling')?.value) || 0,
                gstRateField: row.querySelector('.fg-variant-gst-rate'),
                rowEl: row
            }))
            : [{
                product: card.querySelector('.fg-input-product')?.value || '-',
                hsn: card.querySelector('.fg-input-hsn')?.value || '-',
                qty: parseInt(card.querySelector('.fg-input-qty')?.value, 10) || 0,
                weight: 0,
                cost: parseFloat(card.querySelector('.fg-input-cost')?.value) || 0,
                gstRateField: null,
                rowEl: null
            }];

        lines.forEach(line => {
            const taxInfo = calculateItemTax(
                card,
                'fg',
                line.qty,
                line.cost,
                line.gstRateField ? line.gstRateField.value : undefined,
                line.rowEl
            );
            totalFinishedQty += line.qty;
            totalFinishedWeight += (line.qty * (line.weight || 0));
            totalFinishedBase += taxInfo.base;
            totalFinishedTax += taxInfo.tax;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>${++summaryIndex}</td>
                <td class="fw-bold text-dark text-start">${escapeHtml(line.product)}</td>
                <td class="font-monospace">${escapeHtml(line.hsn)}</td>
                <td class="fw-bold">${line.qty}</td>
                <td>₹${line.cost.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                <td>${taxInfo.badge}</td>
                <td>${taxInfo.taxHtml}</td>
                <td class="table-success fw-bold text-success">₹${taxInfo.total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
            `;
            tbody.appendChild(tr);
        });
    });

    const fgGrandTotal = totalFinishedBase + totalFinishedTax;
    const fmtInr = v => '₹' + v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('overviewFinishedVal').textContent = fmtInr(fgGrandTotal);
    const metricFgStyles = document.getElementById('metricFgStyles');
    const metricFgQty = document.getElementById('metricFgQty');
    const metricFgWeight = document.getElementById('metricFgWeight');
    const metricFgSubtotal = document.getElementById('metricFgSubtotal');
    const metricFgTax = document.getElementById('metricFgTax');
    const metricFgTotalInclTax = document.getElementById('metricFgTotalInclTax');
    if (metricFgStyles) {
        const styleLbl = cards.length + (cards.length === 1 ? ' Style' : ' Styles');
        const varLbl = lineCount + (lineCount === 1 ? ' Variant' : ' Variants');
        metricFgStyles.textContent = isProductAddingForm ? `${styleLbl} · ${varLbl}` : styleLbl;
    }
    if (metricFgQty) metricFgQty.textContent = `${totalFinishedQty} pcs`;
    if (metricFgWeight) metricFgWeight.textContent = `${totalFinishedWeight.toFixed(2)} kg`;
    if (metricFgSubtotal) metricFgSubtotal.textContent = fmtInr(totalFinishedBase);
    if (metricFgTax) metricFgTax.textContent = fmtInr(totalFinishedTax);
    if (metricFgTotalInclTax) metricFgTotalInclTax.textContent = fmtInr(fgGrandTotal);
    recalcOverallSummary();
}

// ==========================================
// 4. OVERALL TOTAL RECALCULATION (IMAGE 2 BOTTOM)
// ==========================================
function recalcOverallSummary() {
    let grandBase = 0;
    let grandTax = 0;

    if (!isProductAddingForm) {
        document.querySelectorAll('#simplePurchaseItemsContainer .simple-purchase-card').forEach(function(card) {
            const qty = parseFloat(card.querySelector('.simple-input-qty')?.value) || 0;
            const price = parseFloat(card.querySelector('.simple-input-price')?.value) || 0;
            const taxInfo = calculateItemTax(card, 'simple', qty, price);
            grandBase += taxInfo.base;
            grandTax += taxInfo.tax;
        });
    } else {
        // Rolls (qty == rq)
        document.querySelectorAll('#rollsContainer .roll-card').forEach(function(card) {
            const rq = parseInt(card.querySelector('.roll-input-rq')?.value) || 1;
            const price = parseFloat(card.querySelector('.roll-input-price')?.value) || 0;
            const taxInfo = calculateRollTax(card, rq, price);

            grandBase += taxInfo.base;
            grandTax += taxInfo.tax;
        });

        // Other Garment Supplies
        document.querySelectorAll('#garmentOtherContainer .other-card').forEach(function(card) {
            const qty = parseFloat(card.querySelector('.other-input-qty')?.value) || 0;
            const price = parseFloat(card.querySelector('.other-input-price')?.value) || 0;
            const taxInfo = calculateItemTax(card, 'other', qty, price);

            grandBase += taxInfo.base;
            grandTax += taxInfo.tax;
        });

        // Finished Goods
        document.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(function(card) {
            card.querySelectorAll('.fg-variant-row').forEach(row => {
                const qty = parseInt(row.querySelector('.fg-variant-qty')?.value, 10) || 0;
                const cost = parseFloat(row.querySelector('.fg-variant-selling')?.value) || 0;
                const rate = row.querySelector('.fg-variant-gst-rate')?.value ?? '';
                const taxInfo = calculateItemTax(card, 'fg', qty, cost, rate, row);
                grandBase += taxInfo.base;
                grandTax += taxInfo.tax;
            });
        });
    }

    const grandTotal = grandBase + grandTax;

    document.getElementById('summarySubtotal').textContent = '₹' + grandBase.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('summaryTaxes').textContent = '₹' + grandTax.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('summaryTotalPrice').textContent = '₹' + grandTotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// ==========================================
// 4B. SIMPLIFIED PURCHASE BILLING (SINGLE TABLE)
// ==========================================
let simpleItemCounter = 0;

function addSimplePurchaseRow(initialData = null) {
    const container = document.getElementById('simplePurchaseItemsContainer');
    const placeholder = document.getElementById('noSimpleItemsPlaceholder');
    if (!container) return;
    if (placeholder) placeholder.style.display = 'none';

    simpleItemCounter++;
    const id = simpleItemCounter;
    const productType = initialData?.product_type || 'rolls';
    const itemName = initialData?.name || '';
    const qty = initialData?.qty !== undefined && initialData?.qty !== null ? initialData.qty : 1;
    const hasInitialPrice = initialData?.price !== undefined && initialData?.price !== null && Number(initialData.price) > 0;
    const price = hasInitialPrice ? initialData.price : '';
    const hsn = initialData?.hsn || '';
    const globalTax = getGlobalTaxSettings();
    const taxMode = initialData?.tax_mode || globalTax.taxMode;
    const gstType = initialData?.gst_type || globalTax.gstType;
    const taxInputType = initialData?.tax_input_type || globalTax.taxInputType;
    const sgst = parseFloat(initialData?.sgst) || 0;
    const cgst = parseFloat(initialData?.cgst) || 0;
    const igst = parseFloat(initialData?.igst) || 0;

    const tr = document.createElement('tr');
    tr.className = 'simple-purchase-card';
    tr.id = 'simpleCard_' + id;
    tr.innerHTML = `
        <td class="text-center text-muted fw-semibold px-1 simple-row-index">${id}</td>
        <td class="px-1">
            <select class="form-select form-select-sm px-1 simple-input-type" name="purchase_items[${id}][product_type]" required onchange="syncSimplePurchaseTable()">
                <option value="rolls" ${productType === 'rolls' ? 'selected' : ''}>Fabric</option>
                <option value="garment_other" ${productType === 'garment_other' ? 'selected' : ''}>Other Garments Supply</option>
                <option value="finished_goods" ${productType === 'finished_goods' ? 'selected' : ''}>Finished Goods</option>
            </select>
        </td>
        <td class="px-1">
            <input type="text" class="form-control form-control-sm px-2 simple-input-name" name="purchase_items[${id}][name]" value="${escapeHtml(itemName)}" placeholder="Item name" required oninput="syncSimplePurchaseTable()">
        </td>
        <td class="px-1">
            <div class="input-group input-group-sm">
                <input type="text" class="form-control form-control-sm px-1 font-monospace simple-input-hsn" name="purchase_items[${id}][hsn]" data-hsn-autocomplete data-hsn-type="HSN" autocomplete="off" value="${escapeHtml(hsn)}" placeholder="HSN" ${getHsnInputAttributes(hsn)} oninput="onSimpleHsnInput(${id})" onchange="onSimpleHsnChange(${id})">
                <button type="button" class="btn btn-outline-primary px-1" title="Add New HSN" onclick="promptAddHsn(${id}, 'simple')">+</button>
            </div>
        </td>
        <td class="px-1">
            <input type="number" step="1" min="1" class="form-control form-control-sm px-1 text-end simple-input-qty" name="purchase_items[${id}][qty]" value="${qty}" required oninput="syncSimplePurchaseTable()">
        </td>
        <td class="px-1">
            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm px-1 text-end simple-input-price" name="purchase_items[${id}][price]" value="${price}" placeholder="0.00" required oninput="syncSimplePurchaseTable()">
        </td>
        <td class="px-1">
            <span class="simple-row-gst-rate text-center d-block" aria-label="GST rate">0.00%</span>
            <div class="d-none">
            <input type="hidden" class="simple-input-tax-mode" name="purchase_items[${id}][tax_mode]" value="${escapeHtml(taxMode)}">
            <input type="hidden" class="simple-input-gst" name="purchase_items[${id}][gst]" value="${escapeHtml(gstType)}">
            <input type="hidden" class="simple-input-tax-type" name="purchase_items[${id}][tax_input_type]" value="${escapeHtml(taxInputType)}">
            <span class="badge bg-light text-dark border ${gstType === 'Exempted' ? '' : 'd-none'}" id="simpleExemptBadge_${id}">Exempted</span>
            <div class="d-flex gap-1" id="simpleGstDynamic_${id}" style="display: none;">
                <div class="flex-fill" id="simpleSgstCol_${id}" style="display: none;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm px-1 simple-input-sgst" name="purchase_items[${id}][sgst]" value="${sgst}" placeholder="SGST" title="SGST" oninput="syncSimplePurchaseTable()">
                </div>
                <div class="flex-fill" id="simpleCgstCol_${id}" style="display: none;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm px-1 simple-input-cgst" name="purchase_items[${id}][cgst]" value="${cgst}" placeholder="CGST" title="CGST" oninput="syncSimplePurchaseTable()">
                </div>
                <div class="flex-fill" id="simpleIgstCol_${id}" style="display: none;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm px-1 simple-input-igst" name="purchase_items[${id}][igst]" value="${igst}" placeholder="IGST" title="IGST" oninput="syncSimplePurchaseTable()">
                </div>
            </div>
            </div>
        </td>
        <td class="text-end fw-bold text-success bg-success bg-opacity-10 simple-row-total">₹0.00</td>
        <td class="text-center">
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Row" onclick="removeSimplePurchaseRow(${id})">
                <i class="bi bi-trash3"></i>
            </button>
        </td>
    `;
    container.appendChild(tr);
    onSimpleTaxInputTypeChange(id);
    onSimpleGstTypeChange(id);
}

function removeSimplePurchaseRow(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (card) card.remove();
    const container = document.getElementById('simplePurchaseItemsContainer');
    const placeholder = document.getElementById('noSimpleItemsPlaceholder');
    if (container && placeholder && container.querySelectorAll('.simple-purchase-card').length === 0) {
        placeholder.style.display = 'block';
    }
    syncSimplePurchaseTable();
}

function onSimpleTaxInputTypeChange(id) {
    syncSimplePurchaseTable();
}

function onSimpleGstTypeChange(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (!card) return;
    const gstType = card.querySelector('.simple-input-gst')?.value || 'Exempted';
    const typeCol = document.getElementById('simpleTaxInputTypeCol_' + id);
    const dynRow = document.getElementById('simpleGstDynamic_' + id);
    const sgstCol = document.getElementById('simpleSgstCol_' + id);
    const cgstCol = document.getElementById('simpleCgstCol_' + id);
    const igstCol = document.getElementById('simpleIgstCol_' + id);

    const exemptBadge = document.getElementById('simpleExemptBadge_' + id);
    if (gstType === 'Exempted') {
        if (typeCol) typeCol.style.display = 'none';
        if (dynRow) dynRow.style.display = 'none';
        if (exemptBadge) exemptBadge.classList.remove('d-none');
    } else {
        if (typeCol) typeCol.style.display = 'block';
        if (dynRow) dynRow.style.display = 'flex';
        if (exemptBadge) exemptBadge.classList.add('d-none');
        if (sgstCol) sgstCol.style.display = (gstType === 'Both (CGST and SGST)' || gstType === 'SGST') ? 'block' : 'none';
        if (cgstCol) cgstCol.style.display = (gstType === 'Both (CGST and SGST)' || gstType === 'CGST') ? 'block' : 'none';
        if (igstCol) igstCol.style.display = (gstType === 'IGST') ? 'block' : 'none';
    }
    syncSimplePurchaseTable();
}

function onSimpleHsnChange(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (!card) return;
    const hsnInput = card.querySelector('.simple-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    applyHsnRateToGstInputs(card, 'simple');
    onSimpleGstTypeChange(id);
}

function onSimpleHsnInput(id) {
    const card = document.getElementById('simpleCard_' + id);
    if (!card) return;
    const hsnInput = card.querySelector('.simple-input-hsn');
    if (!hsnInput) return;
    resolveHsnInputMetadata(hsnInput);
    updateHsnRateNote(hsnInput);
    const rateText = hsnInput.dataset.hsnGstRate;
    if (rateText !== '' && rateText !== undefined && rateText !== null) {
        applyHsnRateToGstInputs(card, 'simple');
        onSimpleGstTypeChange(id);
    }
}

function syncSimplePurchaseTable() {
    const countBadge = document.getElementById('simpleItemsCountBadge');
    const rows = document.querySelectorAll('#simplePurchaseItemsContainer .simple-purchase-card');

    if (countBadge) {
        countBadge.textContent = rows.length + (rows.length === 1 ? ' Item' : ' Items');
    }

    rows.forEach((row, idx) => {
        const idxCell = row.querySelector('.simple-row-index');
        if (idxCell) idxCell.textContent = String(idx + 1);

        const qty = parseFloat(row.querySelector('.simple-input-qty')?.value) || 0;
        const price = parseFloat(row.querySelector('.simple-input-price')?.value) || 0;
        const taxInfo = calculateItemTax(row, 'simple', qty, price);
        const gstType = row.querySelector('.simple-input-gst')?.value || 'Exempted';
        const taxInputType = row.querySelector('.simple-input-tax-type')?.value || 'Percentage';
        const gstRateCell = row.querySelector('.simple-row-gst-rate');
        if (gstRateCell) {
            if (gstType === 'Exempted') {
                gstRateCell.textContent = '0.00%';
            } else if (taxInputType !== 'Percentage') {
                gstRateCell.textContent = '—';
            } else {
                const gstRate = ['sgst', 'cgst', 'igst'].reduce((rate, component) => {
                    return rate + (parseFloat(row.querySelector(`.simple-input-${component}`)?.value) || 0);
                }, 0);
                gstRateCell.textContent = gstRate.toFixed(2) + '%';
            }
        }

        const totalCell = row.querySelector('.simple-row-total');
        if (totalCell) totalCell.textContent = '₹' + taxInfo.total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });

    recalcOverallSummary();
}

// ==========================================
// 5. LOAD EXISTING ITEMS ON EDIT
// ==========================================
function getSavedSimpleTaxComponents(item) {
    let sgst = parseFloat(item.sgst) || 0;
    let cgst = parseFloat(item.cgst) || 0;
    let igst = parseFloat(item.igst) || 0;

    if (sgst + cgst + igst > 0) {
        return { sgst, cgst, igst };
    }

    let gstRate = parseFloat(item.gst_rate) || 0;
    if (gstRate <= 0) {
        const base = parseFloat(item.total_price) || 0;
        const tax = parseFloat(item.tax_amount) || 0;
        if (base > 0 && tax > 0) {
            gstRate = Math.round((tax / base) * 10000) / 100;
        }
    }
    gstRate = Math.round(gstRate * 100) / 100;

    switch (item.gst_type) {
        case 'Both (CGST and SGST)':
            sgst = Math.round((gstRate / 2) * 100) / 100;
            cgst = Math.round((gstRate - sgst) * 100) / 100;
            break;
        case 'SGST':
            sgst = gstRate;
            break;
        case 'CGST':
            cgst = gstRate;
            break;
        case 'IGST':
            igst = gstRate;
            break;
    }

    return { sgst, cgst, igst };
}

function getSavedSimpleLinePrice(item) {
    const base = parseFloat(item.total_price) || 0;
    const tax = parseFloat(item.tax_amount) || 0;
    if (base > 0) {
        return item.tax_mode === 'Include GST' ? base + tax : base;
    }

    return (parseFloat(item.qty) || 0) * (parseFloat(item.unit_price) || 0);
}

function loadInitialData() {
    if (!hasPrefillData) return;

    if (!isProductAddingForm) {
        const combined = [];
        if (Array.isArray(existingRolls)) {
            existingRolls.forEach(r => {
                const taxComponents = getSavedSimpleTaxComponents(r);
                combined.push({
                    product_type: 'rolls',
                    name: r.fabric_name || r.item_name || '',
                    qty: parseFloat(r.qty) || 1,
                    price: getSavedSimpleLinePrice(r),
                    hsn: r.hsn_code || '',
                    tax_mode: r.tax_mode || 'Include GST',
                    gst_type: r.gst_type || 'Exempted',
                    tax_input_type: 'Percentage',
                    ...taxComponents
                });
            });
        }
        if (Array.isArray(existingOther)) {
            existingOther.forEach(g => {
                const taxComponents = getSavedSimpleTaxComponents(g);
                combined.push({
                    product_type: 'garment_other',
                    name: g.item_name || '',
                    qty: parseFloat(g.qty) || 1,
                    price: getSavedSimpleLinePrice(g),
                    hsn: g.hsn_code || '',
                    tax_mode: g.tax_mode || 'Include GST',
                    gst_type: g.gst_type || 'Exempted',
                    tax_input_type: 'Percentage',
                    ...taxComponents
                });
            });
        }
        if (Array.isArray(existingFinished)) {
            existingFinished.forEach(f => {
                const taxComponents = getSavedSimpleTaxComponents(f);
                combined.push({
                    product_type: 'finished_goods',
                    name: f.item_name || '',
                    qty: parseFloat(f.qty) || 1,
                    price: getSavedSimpleLinePrice(f),
                    hsn: f.hsn_code || '',
                    tax_mode: f.tax_mode || 'Include GST',
                    gst_type: f.gst_type || 'Exempted',
                    tax_input_type: 'Percentage',
                    ...taxComponents
                });
            });
        }
        if (combined.length > 0) {
            combined.forEach(item => addSimplePurchaseRow(item));
        } else {
            addSimplePurchaseRow();
        }
        return;
    }

    if (Array.isArray(existingRolls) && existingRolls.length > 0) {
        const container = document.getElementById('rollsContainer');
        container.innerHTML = '';
        rollCounter = 0;

        existingRolls.forEach(function(r) {
            addRollRow();
            const row = document.getElementById('rollCard_' + rollCounter);
            if (!row) return;
            const existingPhoto = r.photo_path || '';
            const existingPhotoInput = row.querySelector('input[name$="[existing_photo]"]');
            if (existingPhotoInput) existingPhotoInput.value = existingPhoto;
            if (existingPhoto) {
                const photoUrl = r.photo_url
                    ? r.photo_url
                    : ((existingPhoto.startsWith('http://') || existingPhoto.startsWith('https://'))
                        ? existingPhoto
                        : ((window.PURCHASE_BILLING_CONFIG ? window.PURCHASE_BILLING_CONFIG.baseUrl : '/') + existingPhoto.replace(/^\/+/, '')));
                const existingPhotoName = existingPhoto.split('/').pop() || 'Roll Photo';
                row.dataset.photoUrl = photoUrl;
                row.dataset.photoName = existingPhotoName;
                renderRollPhotoPreviewChip(rollCounter, photoUrl, existingPhotoName);
            }
            if (row.querySelector('.roll-input-code')) row.querySelector('.roll-input-code').value = r.item_code || r.item_name || '';
            if (row.querySelector('.roll-input-color')) row.querySelector('.roll-input-color').value = r.color || '';
            if (row.querySelector('.roll-input-pattern')) row.querySelector('.roll-input-pattern').value = r.pattern || '';
            if (row.querySelector('.roll-input-rq')) row.querySelector('.roll-input-rq').value = parseInt(r.rq_qty || r.qty) || 1;
            if (row.querySelector('.roll-input-weight')) row.querySelector('.roll-input-weight').value = parseFloat(r.net_weight) || '';
            if (row.querySelector('.roll-input-price')) row.querySelector('.roll-input-price').value = parseFloat(r.unit_price) || '';
            const hsnInput = row.querySelector('.roll-input-hsn');
            if (hsnInput) {
                hsnInput.value = r.hsn_code || '';
                setHsnInputMetadata(hsnInput, hsnInput.value);
            }
            if (row.querySelector('.roll-input-tax-mode')) row.querySelector('.roll-input-tax-mode').value = r.tax_mode || 'Include GST';
            const gstType = r.gst_type || 'Exempted';
            const gstRate = parseFloat(r.gst_rate) || 0;
            const halfRate = (gstRate / 2).toFixed(2);
            if (row.querySelector('.roll-input-gst')) row.querySelector('.roll-input-gst').value = gstType;
            if (row.querySelector('.roll-input-sgst')) row.querySelector('.roll-input-sgst').value = gstType === 'Both (CGST and SGST)' ? halfRate : (gstType === 'SGST' ? gstRate : 0);
            if (row.querySelector('.roll-input-cgst')) row.querySelector('.roll-input-cgst').value = gstType === 'Both (CGST and SGST)' ? halfRate : (gstType === 'CGST' ? gstRate : 0);
            if (row.querySelector('.roll-input-igst')) row.querySelector('.roll-input-igst').value = gstType === 'IGST' ? gstRate : 0;
            if (row.querySelector('.roll-input-purchase-date')) row.querySelector('.roll-input-purchase-date').value = r.purchase_date ? String(r.purchase_date).slice(0, 10) : '';
            if (row.querySelector('.roll-input-expiry-date')) row.querySelector('.roll-input-expiry-date').value = r.expiry_date ? String(r.expiry_date).slice(0, 10) : '';
            onRollHsnChange(rollCounter);
        });
    }

    if (Array.isArray(existingOther) && existingOther.length > 0) {
        existingOther.forEach(function(g) {
            addOtherRow();
            const card = document.getElementById('otherCard_' + otherCounter);
            if (card) {
                if (card.querySelector('.other-input-code')) card.querySelector('.other-input-code').value = g.item_code || '';
                if (card.querySelector('.other-input-name')) card.querySelector('.other-input-name').value = g.item_name || '';
                const hsnInput = card.querySelector('.other-input-hsn');
                if (hsnInput) {
                    hsnInput.value = g.hsn_code || '';
                    setHsnInputMetadata(hsnInput, hsnInput.value);
                }
                if (card.querySelector('.other-input-qty')) card.querySelector('.other-input-qty').value = parseFloat(g.qty) || 1;
                if (card.querySelector('.other-input-unit')) card.querySelector('.other-input-unit').value = g.unit || 'Pieces';
                if (card.querySelector('.other-input-price')) card.querySelector('.other-input-price').value = parseFloat(g.unit_price) || 0;
                if (card.querySelector('.other-input-tax-mode')) card.querySelector('.other-input-tax-mode').value = g.tax_mode || 'Include GST';
                if (card.querySelector('.other-input-gst')) card.querySelector('.other-input-gst').value = g.gst_type || 'Exempted';
                if (card.querySelector('.other-input-tax-type')) card.querySelector('.other-input-tax-type').value = g.tax_input_type || 'Percentage';
                if (card.querySelector('.other-input-sgst')) card.querySelector('.other-input-sgst').value = parseFloat(g.sgst) || 0;
                if (card.querySelector('.other-input-cgst')) card.querySelector('.other-input-cgst').value = parseFloat(g.cgst) || 0;
                if (card.querySelector('.other-input-igst')) card.querySelector('.other-input-igst').value = parseFloat(g.igst) || 0;
                if (card.querySelector('.other-input-purchase-date')) card.querySelector('.other-input-purchase-date').value = g.purchase_date ? String(g.purchase_date).slice(0, 10) : '';
                if (card.querySelector('.other-input-expiry-date')) card.querySelector('.other-input-expiry-date').value = g.expiry_date ? String(g.expiry_date).slice(0, 10) : '';
                onOtherHsnChange(otherCounter);
            }
        });
    }

    if (Array.isArray(existingFinished) && existingFinished.length > 0) {
        if (isProductAddingForm) {
            refreshProductAddingHierarchyDatalists();
            const catNameById = new Map(productAddingCategories.map(c => [String(c.id), c.name || '']));
            const subNameById = new Map(productAddingSubcategories.map(s => [String(s.id), s.name || '']));
            const subSubNameById = new Map(productAddingSubSubcategories.map(ss => [String(ss.id), ss.name || '']));

            const groups = new Map();
            existingFinished.forEach(function(item) {
                const styleLabel = String(item.catalog_name || item.catalog_style_name || item.item_name || '').trim().toLowerCase();
                const styleCode = String(item.catalog_style_code || '').trim().toLowerCase();
                const catalogId = parseInt(item.resolved_catalog_id || item.catalog_id || 0, 10) || 0;
                const key = styleLabel
                    ? `name:${styleLabel}`
                    : (styleCode ? `style:${styleCode}` : (catalogId > 0 ? `catalog:${catalogId}` : `item:${item.id}`));
                if (!groups.has(key)) groups.set(key, []);
                groups.get(key).push(item);
            });

            groups.forEach(function(items) {
                addFinishedRow({ skipInitialVariantRow: true, skipSync: true });
                const cardId = finishedCounter;
                const card = document.getElementById('finishedCard_' + cardId);
                if (!card) return;

                const styleName = items[0].catalog_name || items[0].catalog_style_name || items[0].item_name || '';
                const productInput = card.querySelector('.fg-input-product');
                if (productInput) productInput.value = styleName;

                const tbody = card.querySelector(`#fgVariantTableBody_${cardId}`);
                if (!tbody) return;
                tbody.innerHTML = '';

                const parsedItems = items.map(function(item, idx) {
                    let attributes = {};
                    const rawAttributes = item.variant_attributes;
                    if (typeof rawAttributes === 'string' && rawAttributes !== '') {
                        try {
                            attributes = JSON.parse(rawAttributes) || {};
                        } catch (error) {
                            attributes = {};
                        }
                    } else if (rawAttributes && typeof rawAttributes === 'object') {
                        attributes = rawAttributes;
                    }
                    const normalizedAttributes = {};
                    Object.entries(attributes).forEach(([type, value]) => {
                        normalizedAttributes[String(type).toLowerCase()] = Array.isArray(value)
                            ? value.join(', ')
                            : String(value ?? '');
                    });
                    if (!normalizedAttributes.size) normalizedAttributes.size = item.variant_size || item.specification || '';
                    if (!normalizedAttributes.color) normalizedAttributes.color = item.color || '';
                    return { item, rowIndex: idx, normalizedAttributes };
                });

                const cardAttrTypes = new Set();
                parsedItems.forEach(entry => {
                    Object.keys(entry.normalizedAttributes).forEach(t => cardAttrTypes.add(t));
                });

                card.dataset.nextVariantRow = String(parsedItems.length);
                const rowsHtml = parsedItems.map(entry =>
                    buildProductAddingVariantRow(cardId, entry.rowIndex, { skipDatalistRefresh: true })
                );
                tbody.insertAdjacentHTML('beforeend', rowsHtml.join(''));

                parsedItems.forEach(function({ item, rowIndex }) {
                    const row = document.getElementById(`fgVariantRow_${cardId}_${rowIndex}`);
                    if (!row) return;
                    row.dataset.rowIndex = String(rowIndex);

                    const variantName = row.querySelector('.fg-variant-name');
                    if (variantName) {
                        variantName.value = item.variant_name || item.item_name || styleName;
                        variantName.dataset.userEdited = '1';
                    }

                    const categoryName = item.catalog_category_name || (catNameById.get(String(item.resolved_category_id || '')) || '');
                    const subcategoryName = item.catalog_subcategory_name || (subNameById.get(String(item.resolved_subcategory_id || '')) || '');
                    const subSubcategoryName = item.catalog_sub_subcategory_name || (subSubNameById.get(String(item.resolved_sub_subcategory_id || '')) || '');
                    const catInput = row.querySelector('.fg-variant-category');
                    if (catInput) catInput.value = categoryName;
                    const subInput = row.querySelector('.fg-variant-subcategory');
                    if (subInput) subInput.value = subcategoryName;
                    const subSubInput = row.querySelector('.fg-variant-sub-subcategory');
                    if (subSubInput) subSubInput.value = subSubcategoryName;
                });

                syncProductAddingCardAttributeColumns(cardId, Array.from(cardAttrTypes));

                let cardHasStocked = false;
                parsedItems.forEach(function({ item, rowIndex, normalizedAttributes }) {
                    const row = document.getElementById(`fgVariantRow_${cardId}_${rowIndex}`);
                    if (!row) return;

                    row.querySelectorAll('.fg-variant-attribute').forEach(control => {
                        const type = String(control.dataset.attributeType || '').toLowerCase();
                        const value = normalizedAttributes[type] || '';
                        if (!value) return;
                        if (control.tagName === 'SELECT' && ![...control.options].some(option => option.value === value)) {
                            control.add(new Option(value, value));
                        }
                        control.value = value;
                        if (control.tagName === 'SELECT') control.dataset.previousValue = value;
                    });

                    const setValue = (selector, value) => {
                        const input = row.querySelector(selector);
                        if (input) input.value = value ?? '';
                    };
                    setValue('.fg-variant-weight', item.net_weight || item.variant_weight || '');
                    setValue('.fg-variant-brand-name', item.brand_name || '');
                    setValue('.fg-variant-qty', item.qty);
                    setValue('.fg-variant-hsn', item.hsn_code || '');
                    const hsnInput = row.querySelector('.fg-variant-hsn');
                    if (hsnInput) setHsnInputMetadata(hsnInput, hsnInput.value);
                    setValue('.fg-variant-gst-rate', item.gst_rate || '');
                    const savedPurchaseCost = (item.purchase_cost !== undefined && item.purchase_cost !== null && item.purchase_cost !== '')
                        ? item.purchase_cost
                        : (item.variant_cost_price ?? item.cost_price ?? '');
                    setValue('.fg-variant-purchase-cost', savedPurchaseCost);
                    setValue('.fg-variant-mrp', item.mrp || item.variant_mrp || '');
                    setValue('.fg-variant-selling', item.selling_price || item.variant_selling_price || item.unit_price || '');
                    setValue('.fg-variant-purchase-date', item.purchase_date ? String(item.purchase_date).slice(0, 10) : (item.variant_creation_date ? String(item.variant_creation_date).slice(0, 10) : ''));
                    setValue('.fg-variant-expiry-date', item.expiry_date ? String(item.expiry_date).slice(0, 10) : (item.variant_expiry_date ? String(item.variant_expiry_date).slice(0, 10) : ''));
                    setValue('.fg-variant-bill-item-id', item.id);
                    setValue('.fg-variant-tax-mode', item.tax_mode || 'Include GST');
                    setValue('.fg-variant-gst-type', item.gst_type || 'Exempted');
                    setValue('.fg-variant-gst-rate-saved', item.gst_rate || '');
                    updateProductAddingVariantRow(cardId, rowIndex);

                    if (isEditMode && String(item.inward_status || '').toLowerCase() !== 'completed' && Number(item.variant_id || 0) > 0) {
                        initVariantIdentityTracking(row, item);
                    }

                    if (String(item.inward_status || '').toLowerCase() === 'completed') {
                        cardHasStocked = true;
                        row.dataset.isStocked = '1';
                        row.classList.add('table-light', 'opacity-75');
                        row.querySelectorAll('input').forEach(inp => {
                            if (inp.type !== 'hidden') {
                                inp.readOnly = true;
                                inp.tabIndex = -1;
                                inp.classList.add('bg-light');
                            }
                        });
                        row.querySelectorAll('select').forEach(sel => {
                            sel.style.pointerEvents = 'none';
                            sel.style.backgroundColor = '#e9ecef';
                            sel.tabIndex = -1;
                            sel.setAttribute('aria-disabled', 'true');
                        });
                        row.querySelectorAll('button').forEach(btn => {
                            btn.disabled = true;
                            btn.title = 'Stocked item cannot be modified or removed';
                        });
                        const actionCell = row.lastElementChild;
                        if (actionCell) {
                            actionCell.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;"><i class="bi bi-lock-fill me-1"></i>In Stock</span>';
                        }
                    }
                });
                if (cardHasStocked) {
                    const cardDelBtn = card.querySelector('.card-header button.btn-outline-danger');
                    if (cardDelBtn) {
                        cardDelBtn.disabled = true;
                        cardDelBtn.title = 'Cannot delete a card containing stocked items';
                    }
                }
            });
            syncFinishedTable();
        } else {
            existingFinished.forEach(function(f) {
                addFinishedRow();
                const card = document.getElementById('finishedCard_' + finishedCounter);
                if (card) {
                    if (card.querySelector('.fg-input-product')) card.querySelector('.fg-input-product').value = f.item_name || '';
                    const hsnInput = card.querySelector('.fg-input-hsn');
                    if (hsnInput) {
                        hsnInput.value = f.hsn_code || '';
                        setHsnInputMetadata(hsnInput, hsnInput.value);
                    }
                    if (card.querySelector('.fg-input-qty')) card.querySelector('.fg-input-qty').value = parseInt(f.qty) || 1;
                    if (card.querySelector('.fg-input-cost')) card.querySelector('.fg-input-cost').value = parseFloat(f.unit_price) || 0;
                    if (card.querySelector('.fg-input-mrp')) card.querySelector('.fg-input-mrp').value = parseFloat(f.mrp) || '';
                    if (card.querySelector('.fg-input-selling')) card.querySelector('.fg-input-selling').value = parseFloat(f.selling_price) || '';
                    if (card.querySelector('.fg-input-tax-mode')) card.querySelector('.fg-input-tax-mode').value = f.tax_mode || 'Include GST';
                    if (card.querySelector('.fg-input-gst')) card.querySelector('.fg-input-gst').value = f.gst_type || 'Exempted';
                    if (card.querySelector('.fg-input-tax-type')) card.querySelector('.fg-input-tax-type').value = f.tax_input_type || 'Percentage';
                    if (card.querySelector('.fg-input-sgst')) card.querySelector('.fg-input-sgst').value = parseFloat(f.sgst) || 0;
                    if (card.querySelector('.fg-input-cgst')) card.querySelector('.fg-input-cgst').value = parseFloat(f.cgst) || 0;
                    if (card.querySelector('.fg-input-igst')) card.querySelector('.fg-input-igst').value = parseFloat(f.igst) || 0;
                    onFinishedHsnChange(finishedCounter);
                }
            });
        }
    }
}

function getPurchaseDraftStorageKey() {
    const base = isProductAddingForm ? 'pb_create_draft_product_adding' : 'pb_create_draft_purchase_billing';
    if (isEditMode) {
        const billId = document.querySelector('#formPurchaseBill [name="bill_id"]')?.value
            || new URLSearchParams(window.location.search).get('id')
            || '0';
        return base + '_edit_' + String(billId);
    }
    return base;
}

function collectPurchaseDraft(form) {
    if (!form) return null;
    const header = {};
    const excludedNames = new Set(['csrf_token', 'product_adding_redirect', 'bill_id', 'existing_attachment_paths[]']);
    Array.from(form.elements).forEach(function (el) {
        if (!el.name || excludedNames.has(el.name)) return;
        if (el.closest('#rollsContainer, #otherContainer, #finishedGoodsContainer, #simplePurchaseContainer')) return;
        if (el.type === 'file' || el.type === 'submit' || el.type === 'button' || el.type === 'reset') return;
        if (el.type === 'checkbox' || el.type === 'radio') {
            if (!header[el.name]) header[el.name] = [];
            if (el.checked) header[el.name].push(el.value);
        } else {
            header[el.name] = el.value;
        }
    });
    const supplierSearch = document.getElementById('supplierSearchInput');
    const supplierSearchValue = supplierSearch ? supplierSearch.value : '';

    const draft = {
        savedAt: Date.now(),
        header: header,
        supplierSearchValue: supplierSearchValue,
        activeTab: '',
        rolls: [],
        other: [],
        finished: [],
        simpleRows: []
    };

    if (!isProductAddingForm) {
        form.querySelectorAll('#simplePurchaseContainer .simple-purchase-card').forEach(function (card) {
            const val = function (sel) {
                const el = card.querySelector(sel);
                return el ? el.value : '';
            };
            draft.simpleRows.push({
                product_type: val('.simple-input-type') || 'rolls',
                name: val('.simple-input-name'),
                qty: val('.simple-input-qty'),
                price: val('.simple-input-price'),
                hsn: val('.simple-input-hsn'),
                tax_mode: val('.simple-input-tax-mode') || 'Include GST',
                gst_type: val('.simple-input-gst') || 'Exempted',
                tax_input_type: val('.simple-input-tax-type') || 'Percentage',
                sgst: val('.simple-input-sgst') || 0,
                cgst: val('.simple-input-cgst') || 0,
                igst: val('.simple-input-igst') || 0
            });
        });
        return draft;
    }

    if (document.getElementById('tabFinishedBtn')?.classList.contains('active')) draft.activeTab = 'finished';
    else if (document.getElementById('tabOtherBtn')?.classList.contains('active')) draft.activeTab = 'other';
    else if (document.getElementById('tabRollsBtn')?.classList.contains('active')) draft.activeTab = 'rolls';

    form.querySelectorAll('#rollsContainer .roll-card').forEach(function (row) {
        const val = function (sel) {
            const el = row.querySelector(sel);
            return el ? el.value : '';
        };
        draft.rolls.push({
            code: val('.roll-input-code'),
            color: val('.roll-input-color'),
            pattern: val('.roll-input-pattern'),
            rq: val('.roll-input-rq'),
            weight: val('.roll-input-weight'),
            price: val('.roll-input-price'),
            hsn: val('.roll-input-hsn'),
            taxMode: val('.roll-input-tax-mode') || 'Include GST',
            gst: val('.roll-input-gst') || 'Exempted',
            sgst: val('.roll-input-sgst') || 0,
            cgst: val('.roll-input-cgst') || 0,
            igst: val('.roll-input-igst') || 0,
            purchaseDate: val('.roll-input-purchase-date'),
            expiryDate: val('.roll-input-expiry-date')
        });
    });

    form.querySelectorAll('#otherContainer .other-card').forEach(function (card) {
        const val = function (sel) {
            const el = card.querySelector(sel);
            return el ? el.value : '';
        };
        draft.other.push({
            code: val('.other-input-code'),
            name: val('.other-input-name'),
            hsn: val('.other-input-hsn'),
            qty: val('.other-input-qty'),
            unit: val('.other-input-unit') || 'Pieces',
            price: val('.other-input-price'),
            taxMode: val('.other-input-tax-mode') || 'Include GST',
            gst: val('.other-input-gst') || 'Exempted',
            taxType: val('.other-input-tax-type') || 'Percentage',
            sgst: val('.other-input-sgst') || 0,
            cgst: val('.other-input-cgst') || 0,
            igst: val('.other-input-igst') || 0,
            purchaseDate: val('.other-input-purchase-date'),
            expiryDate: val('.other-input-expiry-date')
        });
    });

    form.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(function (card) {
        const styleName = card.querySelector('.fg-input-product')?.value || '';
        const variants = [];
        card.querySelectorAll('.fg-variant-row').forEach(function (row) {
            const val = function (sel) {
                const el = row.querySelector(sel);
                return el ? el.value : '';
            };
            const attrs = {};
            row.querySelectorAll('.fg-variant-attribute').forEach(function (control) {
                const type = String(control.dataset.attributeType || '').toLowerCase();
                if (type) attrs[type] = control.value || '';
            });
            const vNameEl = row.querySelector('.fg-variant-name');
            variants.push({
                billItemId: val('.fg-variant-bill-item-id'),
                originalVariantId: row.dataset.originalVariantId || '',
                originalVariantCode: row.dataset.originalVariantCode || '',
                isStocked: row.dataset.isStocked === '1',
                variantName: vNameEl ? vNameEl.value : '',
                userEdited: Boolean(vNameEl && vNameEl.dataset.userEdited === '1'),
                category: val('.fg-variant-category'),
                subcategory: val('.fg-variant-subcategory'),
                subSubcategory: val('.fg-variant-sub-subcategory'),
                attributes: attrs,
                weight: val('.fg-variant-weight'),
                brandName: val('.fg-variant-brand-name'),
                qty: val('.fg-variant-qty'),
                hsn: val('.fg-variant-hsn'),
                gstRate: val('.fg-variant-gst-rate'),
                purchaseCost: val('.fg-variant-purchase-cost'),
                mrp: val('.fg-variant-mrp'),
                selling: val('.fg-variant-selling'),
                purchaseDate: val('.fg-variant-purchase-date'),
                expiryDate: val('.fg-variant-expiry-date'),
                taxMode: val('.fg-variant-tax-mode') || 'Include GST',
                gstType: val('.fg-variant-gst-type') || 'Exempted',
                gstRateSaved: val('.fg-variant-gst-rate-saved')
            });
        });
        draft.finished.push({ styleName: styleName, variants: variants });
    });

    return draft;
}

function hasMeaningfulPurchaseDraft(draft) {
    if (!draft || typeof draft !== 'object') return false;
    if (draft.rolls.length > 0 || draft.other.length > 0 || draft.finished.length > 0) return true;
    if (draft.simpleRows.some(r => String(r.name || '').trim() !== '' || String(r.hsn || '').trim() !== '' || parseFloat(r.price) > 0)) {
        return true;
    }
    const header = draft.header || {};
    return ['supplier_id', 'supplier_invoice_no', 'notes', 'invoice_total_qty'].some(
        key => String(header[key] ?? '').trim() !== ''
    );
}

function restorePurchaseDraft(form) {
    if (!form) return false;
    let raw = null;
    try {
        raw = localStorage.getItem(getPurchaseDraftStorageKey());
    } catch (e) {
        return false;
    }
    if (!raw) return false;

    let draft = null;
    try {
        draft = JSON.parse(raw);
    } catch (e) {
        return false;
    }
    if (!draft || typeof draft !== 'object') return false;

    const header = draft.header || {};
    if (header.concern_id !== undefined) {
        const concernEl = form.querySelector('[name="concern_id"]');
        if (concernEl && !concernEl.closest('#rollsContainer, #otherContainer, #finishedGoodsContainer, #simplePurchaseContainer')) {
            concernEl.value = String(header.concern_id);
            concernEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    Object.entries(header).forEach(function ([name, val]) {
        if (name === 'concern_id') return;
        const controls = Array.from(form.elements).filter(function (el) {
            return el.name === name && !el.closest('#rollsContainer, #otherContainer, #finishedGoodsContainer, #simplePurchaseContainer');
        });
        controls.forEach(function (el) {
            if (el.type === 'file' || el.type === 'submit' || el.type === 'button' || el.type === 'reset') return;
            if (el.type === 'checkbox' || el.type === 'radio') {
                el.checked = Array.isArray(val) && val.includes(el.value);
            } else {
                el.value = String(val ?? '');
            }
        });
    });

    const supplierEl = form.querySelector('[name="supplier_id"]');
    if (supplierEl && header.supplier_id) {
        supplierEl.dispatchEvent(new Event('change', { bubbles: true }));
    }
    const supplierSearch = document.getElementById('supplierSearchInput');
    if (supplierSearch && draft.supplierSearchValue) {
        supplierSearch.value = draft.supplierSearchValue;
    }

    if (!isProductAddingForm) {
        const simpleContainer = document.getElementById('simplePurchaseContainer');
        if (simpleContainer && Array.isArray(draft.simpleRows) && draft.simpleRows.length > 0) {
            simpleContainer.innerHTML = '';
            simplePurchaseCounter = 0;
            draft.simpleRows.forEach(function (item) {
                addSimplePurchaseRow(item);
            });
            syncSimplePurchaseTable();
        }
    } else {
        if (Array.isArray(draft.rolls) && draft.rolls.length > 0) {
            const rollsContainer = document.getElementById('rollsContainer');
            if (rollsContainer) {
                rollsContainer.innerHTML = '';
                rollCounter = 0;
                draft.rolls.forEach(function (r) {
                    addRollRow();
                    const row = document.getElementById('rollCard_' + rollCounter);
                    if (!row) return;
                    const setVal = function (sel, v) { const el = row.querySelector(sel); if (el) el.value = v ?? ''; };
                    setVal('.roll-input-code', r.code);
                    setVal('.roll-input-color', r.color);
                    setVal('.roll-input-pattern', r.pattern);
                    setVal('.roll-input-rq', r.rq);
                    setVal('.roll-input-weight', r.weight);
                    setVal('.roll-input-price', r.price);
                    const hsnInput = row.querySelector('.roll-input-hsn');
                    if (hsnInput) {
                        hsnInput.value = r.hsn || '';
                        setHsnInputMetadata(hsnInput, hsnInput.value);
                    }
                    setVal('.roll-input-tax-mode', r.taxMode || 'Include GST');
                    setVal('.roll-input-gst', r.gst || 'Exempted');
                    setVal('.roll-input-sgst', r.sgst || 0);
                    setVal('.roll-input-cgst', r.cgst || 0);
                    setVal('.roll-input-igst', r.igst || 0);
                    setVal('.roll-input-purchase-date', r.purchaseDate);
                    setVal('.roll-input-expiry-date', r.expiryDate);
                    onRollHsnChange(rollCounter);
                });
            }
        }

        if (Array.isArray(draft.other) && draft.other.length > 0) {
            const otherContainer = document.getElementById('otherContainer');
            if (otherContainer) {
                otherContainer.innerHTML = '';
                otherCounter = 0;
                draft.other.forEach(function (g) {
                    addOtherRow();
                    const card = document.getElementById('otherCard_' + otherCounter);
                    if (!card) return;
                    const setVal = function (sel, v) { const el = card.querySelector(sel); if (el) el.value = v ?? ''; };
                    setVal('.other-input-code', g.code);
                    setVal('.other-input-name', g.name);
                    const hsnInput = card.querySelector('.other-input-hsn');
                    if (hsnInput) {
                        hsnInput.value = g.hsn || '';
                        setHsnInputMetadata(hsnInput, hsnInput.value);
                    }
                    setVal('.other-input-qty', g.qty);
                    setVal('.other-input-unit', g.unit || 'Pieces');
                    setVal('.other-input-price', g.price);
                    setVal('.other-input-tax-mode', g.taxMode || 'Include GST');
                    setVal('.other-input-gst', g.gst || 'Exempted');
                    setVal('.other-input-tax-type', g.taxType || 'Percentage');
                    setVal('.other-input-sgst', g.sgst || 0);
                    setVal('.other-input-cgst', g.cgst || 0);
                    setVal('.other-input-igst', g.igst || 0);
                    setVal('.other-input-purchase-date', g.purchaseDate);
                    setVal('.other-input-expiry-date', g.expiryDate);
                    onOtherHsnChange(otherCounter);
                });
            }
        }

        if (Array.isArray(draft.finished) && draft.finished.length > 0) {
            const fgContainer = document.getElementById('finishedGoodsContainer');
            if (fgContainer) {
                fgContainer.innerHTML = '';
                finishedCounter = 0;
                draft.finished.forEach(function (fg) {
                    addFinishedRow();
                    const cardId = finishedCounter;
                    const card = document.getElementById('finishedCard_' + cardId);
                    if (!card) return;
                    const productInput = card.querySelector('.fg-input-product');
                    if (productInput) productInput.value = fg.styleName || '';
                    const tbody = card.querySelector(`#fgVariantTableBody_${cardId}`);
                    if (!tbody) return;
                    tbody.innerHTML = '';
                    card.dataset.nextVariantRow = '0';

                    (fg.variants || []).forEach(function (v) {
                        const rowIndex = addFinishedVariantRow(cardId, v.attributes || {});
                        const row = document.getElementById(`fgVariantRow_${cardId}_${rowIndex}`);
                        if (!row) return;
                        const setVal = function (sel, val) { const el = row.querySelector(sel); if (el) el.value = val ?? ''; };
                        const vNameEl = row.querySelector('.fg-variant-name');
                        if (vNameEl) {
                            vNameEl.value = v.variantName || '';
                            if (v.userEdited) vNameEl.dataset.userEdited = '1';
                        }
                        setVal('.fg-variant-category', v.category);
                        setVal('.fg-variant-subcategory', v.subcategory);
                        setVal('.fg-variant-sub-subcategory', v.subSubcategory);
                        row.querySelectorAll('.fg-variant-attribute').forEach(function (control) {
                            const type = String(control.dataset.attributeType || '').toLowerCase();
                            const val = (v.attributes || {})[type] || '';
                            if (!val) return;
                            if (control.tagName === 'SELECT' && ![...control.options].some(option => option.value === val)) {
                                control.add(new Option(val, val));
                            }
                            control.value = val;
                            if (control.tagName === 'SELECT') control.dataset.previousValue = val;
                        });
                        setVal('.fg-variant-weight', v.weight);
                        setVal('.fg-variant-brand-name', v.brandName);
                        setVal('.fg-variant-qty', v.qty);
                        setVal('.fg-variant-hsn', v.hsn);
                        const hsnInput = row.querySelector('.fg-variant-hsn');
                        if (hsnInput) setHsnInputMetadata(hsnInput, hsnInput.value);
                        setVal('.fg-variant-gst-rate', v.gstRate);
                        setVal('.fg-variant-purchase-cost', v.purchaseCost);
                        setVal('.fg-variant-mrp', v.mrp);
                        setVal('.fg-variant-selling', v.selling);
                        setVal('.fg-variant-purchase-date', v.purchaseDate);
                        setVal('.fg-variant-expiry-date', v.expiryDate);
                        setVal('.fg-variant-bill-item-id', v.billItemId || '');
                        setVal('.fg-variant-tax-mode', v.taxMode || 'Include GST');
                        setVal('.fg-variant-gst-type', v.gstType || 'Exempted');
                        setVal('.fg-variant-gst-rate-saved', v.gstRateSaved);
                        updateProductAddingVariantRow(cardId, rowIndex);
                        if (isProductAddingForm && isEditMode && !v.isStocked && Number(v.originalVariantId || 0) > 0) {
                            initVariantIdentityTracking(row, {
                                variant_id: Number(v.originalVariantId),
                                variant_product_code: v.originalVariantCode || v.originalVariantId,
                                item_code: v.originalVariantCode || v.originalVariantId,
                            });
                        }
                    });
                });
            }
        }

        syncRollsTable();
        syncOtherTable();
        syncFinishedTable();

        if (draft.activeTab === 'finished') document.getElementById('tabFinishedBtn')?.click();
        else if (draft.activeTab === 'other') document.getElementById('tabOtherBtn')?.click();
        else if (draft.activeTab === 'rolls') document.getElementById('tabRollsBtn')?.click();
    }

    const banner = document.getElementById('purchaseDraftRestoredBanner');
    if (banner) banner.classList.remove('d-none');
    return true;
}

function initPurchaseDraftPersistence() {
    if (hasPrefillData && !isEditMode) return;
    const form = document.getElementById('formPurchaseBill');
    if (!form || form.classList.contains('d-none')) return;

    restorePurchaseDraft(form);

    let saveTimer = null;
    let isClearingDraft = false;
    const saveNow = function () {
        if (isClearingDraft) return;
        if (saveTimer) {
            clearTimeout(saveTimer);
            saveTimer = null;
        }
        try {
            const draft = collectPurchaseDraft(form);
            if (draft && hasMeaningfulPurchaseDraft(draft)) {
                localStorage.setItem(getPurchaseDraftStorageKey(), JSON.stringify(draft));
            } else {
                localStorage.removeItem(getPurchaseDraftStorageKey());
            }
        } catch (e) {
            // Ignore storage quota / private mode errors
        }
    };
    const scheduleSave = function () {
        if (isClearingDraft) return;
        if (saveTimer) clearTimeout(saveTimer);
        saveTimer = setTimeout(saveNow, 250);
    };

    form.addEventListener('input', scheduleSave);
    form.addEventListener('change', scheduleSave);
    form.addEventListener('click', function (event) {
        if (event.target.closest('#btnClearPurchaseDraft')) return;
        if (event.target.closest('button')) {
            setTimeout(saveNow, 50);
        }
    });
    window.addEventListener('offline', saveNow);
    window.addEventListener('pagehide', saveNow);
    window.addEventListener('beforeunload', saveNow);

    const clearBtn = document.getElementById('btnClearPurchaseDraft');
    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            isClearingDraft = true;
            if (saveTimer) {
                clearTimeout(saveTimer);
                saveTimer = null;
            }
            window.removeEventListener('offline', saveNow);
            window.removeEventListener('pagehide', saveNow);
            window.removeEventListener('beforeunload', saveNow);
            try {
                localStorage.removeItem(getPurchaseDraftStorageKey());
            } catch (e) {}
            window.location.reload();
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if (isProductAddingForm) {
        if (hasPrefillData) {
            loadInitialData();
        }
        syncRollsTable();
        syncOtherTable();
        syncFinishedTable();
    } else {
        if (hasPrefillData) {
            loadInitialData();
        } else {
            addSimplePurchaseRow();
        }
        syncSimplePurchaseTable();
    }
    initPurchaseDraftPersistence();

    const wholeNumberQtySelector = '.fg-variant-qty, [data-quick-fill-field="quantity"], .fg-input-qty, .other-input-qty, .simple-input-qty';
    document.addEventListener('keydown', function (event) {
        if (!event.target.matches(wholeNumberQtySelector)) return;
        if (['.', ',', 'e', 'E', '+', '-'].includes(event.key)) {
            event.preventDefault();
        }
    });
    document.addEventListener('input', function (event) {
        if (!event.target.matches(wholeNumberQtySelector)) return;
        const cleaned = event.target.value.replace(/[^0-9]/g, '');
        if (event.target.value !== cleaned) {
            event.target.value = cleaned;
        }
    });

    const bulkLabelForm = document.getElementById('productAddingBulkLabelForm');
    const bulkStockButton = document.getElementById('productAddingBulkStockButton');
    const bulkStockForm = document.getElementById('productAddingBulkStockForm');
    const selectAllLinesButton = document.getElementById('productAddingSelectAllLines');
    if (bulkLabelForm && bulkStockButton && bulkStockForm) {
        const updateBulkStockButton = function () {
            const selectedItems = Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]:checked'));
            const eligibleItems = selectedItems.filter(function (input) {
                return input.dataset.labelsComplete === '1' && input.dataset.inStock !== '1';
            });
            bulkStockButton.disabled = eligibleItems.length === 0;
            bulkStockButton.title = eligibleItems.length > 0
                ? `Add ${eligibleItems.length} label-complete selected line(s) to stock`
                : 'Select pending lines with complete label coverage';
        };
        if (selectAllLinesButton) {
            selectAllLinesButton.addEventListener('click', function () {
                const allInputs = Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]'));
                const anyUnchecked = allInputs.some(input => !input.checked);
                allInputs.forEach(function (input) {
                    input.checked = anyUnchecked;
                });
                selectAllLinesButton.textContent = anyUnchecked ? 'Deselect all' : 'Select all';
                updateBulkStockButton();
                const feedback = document.getElementById('productAddingBulkLabelFeedback');
                if (feedback) {
                    feedback.textContent = '';
                    feedback.classList.add('d-none');
                }
            });
        }
        bulkLabelForm.addEventListener('change', function (event) {
            if (event.target.matches('input[type="checkbox"][name="item_ids[]"]')) {
                updateBulkStockButton();
                const feedback = document.getElementById('productAddingBulkLabelFeedback');
                if (feedback) {
                    feedback.textContent = '';
                    feedback.classList.add('d-none');
                }
            }
        });
        bulkStockForm.addEventListener('submit', function (event) {
            if (bulkStockForm.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            bulkStockForm.querySelectorAll('input[name="item_ids[]"], input[name="item_ids_json"]').forEach(function (input) {
                input.remove();
            });
            const selectedItems = Array.from(bulkLabelForm.querySelectorAll('input[type="checkbox"][name="item_ids[]"]:checked'));
            const eligibleItems = selectedItems.filter(function (input) {
                return input.dataset.labelsComplete === '1' && input.dataset.inStock !== '1';
            });
            if (eligibleItems.length === 0) {
                event.preventDefault();
                const feedback = document.getElementById('productAddingBulkLabelFeedback');
                if (feedback) {
                    feedback.textContent = 'Select pending lines with complete label coverage before adding stock.';
                    feedback.classList.remove('d-none');
                }
                return;
            }
            bulkStockForm.dataset.submitting = '1';
            const jsonInput = document.createElement('input');
            jsonInput.type = 'hidden';
            jsonInput.name = 'item_ids_json';
            jsonInput.value = JSON.stringify(eligibleItems.map(function (input) { return Number(input.value); }));
            bulkStockForm.appendChild(jsonInput);

            if (bulkStockButton) {
                bulkStockButton.dataset.originalHtml = bulkStockButton.innerHTML;
                bulkStockButton.disabled = true;
                bulkStockButton.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span>Adding ${eligibleItems.length} to Stock...`;
            }
        });
        window.addEventListener('pageshow', function () {
            delete bulkStockForm.dataset.submitting;
            if (bulkStockButton && bulkStockButton.dataset.originalHtml) {
                bulkStockButton.innerHTML = bulkStockButton.dataset.originalHtml;
                delete bulkStockButton.dataset.originalHtml;
            }
            updateBulkStockButton();
        });
        updateBulkStockButton();
    }

    // Keep validation messages beside the fields that need attention.
    const form = document.getElementById('formPurchaseBill');
    const getFieldLabel = function (input) {
        const fieldColumn = input.closest('.col, [class*="col-"]');
        const label = fieldColumn ? fieldColumn.querySelector('label') : null;
        return (label ? label.textContent : input.name)
            .replace(/\*/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    };
    const showFieldError = function (input) {
        const anchor = input.closest('.input-group') || input;
        let feedback = anchor.nextElementSibling;
        if (!feedback || !feedback.classList.contains('invalid-feedback')) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback purchase-field-feedback';
            anchor.insertAdjacentElement('afterend', feedback);
        }

        const label = getFieldLabel(input);
        if (input.validity.valueMissing) {
            feedback.textContent = `${label} is required.`;
        } else if (input.validity.rangeUnderflow) {
            feedback.textContent = `${label} must be at least ${input.min}.`;
        } else if (input.validity.stepMismatch || input.validity.badInput) {
            feedback.textContent = `Enter a valid ${label.toLowerCase()}.`;
        } else if (input.validity.customError) {
            feedback.textContent = input.validationMessage;
        } else {
            feedback.textContent = `Enter a valid ${label.toLowerCase()}.`;
        }

        input.classList.add('is-invalid');
        feedback.classList.remove('d-none');
        feedback.classList.add('d-block');
    };
    const clearFieldError = function (input) {
        input.classList.remove('is-invalid');
        const anchor = input.closest('.input-group') || input;
        const feedback = anchor.nextElementSibling;
        if (feedback && feedback.classList.contains('invalid-feedback')) {
            feedback.classList.remove('d-block');
            feedback.classList.add('d-none');
        }
    };
    const invoiceInput = form.querySelector('#billSupplierInvoiceNo');
    const supplierInput = form.querySelector('#supplierSelect');
    const invoiceStatus = form.querySelector('#billSupplierInvoiceStatus');
    let invoiceCheckTimer = null;
    let invoiceCheckRequest = 0;
    let invoiceSubmitPending = false;
    let allowSubmitAfterInvoiceCheck = false;
    let matchedPurchaseBill = null;
    const getCurrentProductAddingQty = function () {
        let total = 0;
        form.querySelectorAll('#rollsContainer .roll-card .roll-input-rq').forEach(el => {
            total += parseFloat(el.value) || 0;
        });
        form.querySelectorAll('#garmentOtherContainer .other-card .other-input-qty').forEach(el => {
            total += parseFloat(el.value) || 0;
        });
        form.querySelectorAll('#finishedGoodsContainer .finished-card .fg-variant-qty, #finishedGoodsContainer .finished-card .fg-input-qty').forEach(el => {
            total += parseFloat(el.value) || 0;
        });
        return total;
    };
    const updateProductAddingQtyMismatchAlert = function () {
        if (!isProductAddingForm || !matchedPurchaseBill || !invoiceStatus) return;
        const invQty = parseFloat(matchedPurchaseBill.invoice_qty) || 0;
        const remQty = parseFloat(matchedPurchaseBill.remaining_qty) || 0;
        const sourceLabel = matchedPurchaseBill.source_module === 'product_adding' ? 'Product Adding' : 'Purchase Billing';
        const currentQty = getCurrentProductAddingQty();
        if (currentQty > 0 && Math.abs(currentQty - remQty) > 0.0001) {
            invoiceStatus.textContent = `Qty Mismatch Alert: Product Adding qty (${currentQty}) does not match ${sourceLabel} invoice qty (${remQty}). Saving is still allowed.`;
            invoiceStatus.className = 'form-text small text-warning fw-semibold';
        } else {
            invoiceStatus.textContent = `Matched ${sourceLabel} Invoice #${matchedPurchaseBill.bill_no} (Qty: ${invQty}) — Supplier auto-filled.`;
            invoiceStatus.className = 'form-text small text-info fw-semibold';
        }
    };
    const clearInvoiceError = function () {
        matchedPurchaseBill = null;
        if (invoiceInput) {
            invoiceInput.setCustomValidity('');
            clearFieldError(invoiceInput);
        }
        if (invoiceStatus) {
            invoiceStatus.textContent = '';
            invoiceStatus.className = 'form-text small';
        }
    };
    const checkSupplierInvoiceNumber = async function () {
        if (!invoiceInput || !supplierInput || !invoiceCheckUrl) return false;
        const supplierId = supplierInput.value;
        const invoiceNo = invoiceInput.value.trim();
        if (!invoiceNo) {
            clearInvoiceError();
            return false;
        }

        const requestId = ++invoiceCheckRequest;
        if (invoiceStatus) {
            invoiceStatus.textContent = 'Checking invoice number...';
            invoiceStatus.className = 'form-text small text-muted';
        }
        const requestData = new FormData();
        requestData.append('csrf_token', form.querySelector('input[name="csrf_token"]')?.value || '');
        requestData.append('supplier_id', supplierId);
        requestData.append('supplier_invoice_no', invoiceNo);
        requestData.append('bill_id', form.querySelector('input[name="bill_id"]')?.value || '');
        requestData.append('concern_id', form.querySelector('[name="concern_id"]')?.value || '');
        requestData.append('product_adding_redirect', form.querySelector('[name="product_adding_redirect"]')?.value || '');

        try {
            const response = await fetch(invoiceCheckUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: requestData
            });
            const responseText = await response.text();
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (parseError) {
                console.error('Invoice verification endpoint returned a non-JSON response.', response.status);
                if (requestId !== invoiceCheckRequest) return false;
                clearInvoiceError();
                if (invoiceStatus) {
                    invoiceStatus.textContent = 'Invoice pre-check is unavailable; duplicates will still be checked when saving.';
                    invoiceStatus.className = 'form-text small text-warning';
                }
                return false;
            }
            if (requestId !== invoiceCheckRequest) return false;
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to verify this invoice number.');
            }
            if (result.duplicate) {
                matchedPurchaseBill = null;
                const message = result.message || 'This supplier invoice number has already been recorded for the selected supplier.';
                invoiceInput.setCustomValidity(message);
                showFieldError(invoiceInput);
                if (invoiceStatus) {
                    invoiceStatus.textContent = '';
                    invoiceStatus.className = 'form-text small text-danger';
                    if (result.existing_invoice_edit_url) {
                        invoiceStatus.appendChild(document.createTextNode('An unstocked Purchase Billing invoice exists. '));
                        const editLink = document.createElement('a');
                        editLink.href = result.existing_invoice_edit_url;
                        editLink.className = 'btn btn-sm btn-outline-primary ms-1';
                        editLink.textContent = 'Load existing invoice to edit';
                        invoiceStatus.appendChild(editLink);
                    }
                }
                return true;
            }

            clearInvoiceError();
            if (result.matched_purchase_bill) {
                matchedPurchaseBill = result.matched_purchase_bill;
                if (!isEditMode && !supplierInput.value && matchedPurchaseBill.supplier_id) {
                    supplierInput.value = String(matchedPurchaseBill.supplier_id);
                    const selectedOpt = supplierInput.options[supplierInput.selectedIndex];
                    const searchInput = document.getElementById('supplierSearchInput');
                    if (searchInput && selectedOpt) {
                        searchInput.value = selectedOpt.textContent.trim();
                        searchInput.classList.remove('is-invalid');
                    }
                    supplierInput.setCustomValidity('');
                }
                if (!isEditMode) {
                    const setIfPresent = (selector, val) => {
                        if (!val) return;
                        const el = form.querySelector(selector);
                        if (el) {
                            el.value = val;
                            el.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    };
                    setIfPresent('[name="bill_date"]', matchedPurchaseBill.bill_date);
                    setIfPresent('[name="payment_status"]', matchedPurchaseBill.payment_status);
                    setIfPresent('[name="payment_method"]', matchedPurchaseBill.payment_method);
                    setIfPresent('#globalTaxMode', matchedPurchaseBill.tax_mode);
                    setIfPresent('#globalGstType', matchedPurchaseBill.gst_type);
                    setIfPresent('[name="notes"]', matchedPurchaseBill.notes);
                    if (typeof syncGlobalTaxControlsToAllRows === 'function') {
                        syncGlobalTaxControlsToAllRows();
                    }
                    if (matchedPurchaseBill.has_attachment && attachmentsInput) {
                        attachmentsInput.required = false;
                        attachmentsInput.setCustomValidity('');
                        attachmentsInput.classList.remove('is-invalid');
                    }
                    const matchedAttWrap = document.getElementById('matchedAttachmentsPreview');
                    if (matchedAttWrap) {
                        const atts = Array.isArray(matchedPurchaseBill.attachments) ? matchedPurchaseBill.attachments : [];
                        if (atts.length > 0) {
                            let attHtml = '<span class="d-block text-muted mb-1">Matched invoice attachment(s):</span><div class="d-flex flex-wrap gap-2">';
                            atts.forEach((att, idx) => {
                                const safeUrl = String(att.url || '').replace(/"/g, '&quot;');
                                if (att.is_pdf) {
                                    attHtml += `<a href="${safeUrl}" target="_blank" rel="noopener" class="border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center text-decoration-none text-danger" style="width:68px;" title="Open PDF"><i class="bi bi-file-earmark-pdf fs-4 my-1"></i><span class="text-muted text-truncate w-100 text-center" style="font-size:0.62rem;">PDF #${idx + 1}</span></a>`;
                                } else {
                                    attHtml += `<a href="${safeUrl}" target="_blank" rel="noopener" class="border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center text-decoration-none" style="width:68px;" title="View Attachment ${idx + 1}"><img src="${safeUrl}" alt="Attachment ${idx + 1}" class="rounded-1" style="width:58px;height:44px;object-fit:cover;"><span class="text-muted text-truncate w-100 text-center" style="font-size:0.62rem;">File #${idx + 1}</span></a>`;
                                }
                            });
                            attHtml += '</div>';
                            matchedAttWrap.innerHTML = attHtml;
                            matchedAttWrap.classList.remove('d-none');
                        } else {
                            matchedAttWrap.innerHTML = '';
                            matchedAttWrap.classList.add('d-none');
                        }
                    }
                    if (invoiceStatus) {
                        invoiceStatus.textContent = 'Matched invoice found — supplier, payment, tax & attachment details auto-loaded.';
                        invoiceStatus.className = 'form-text small text-success';
                    }
                }
                updateProductAddingQtyMismatchAlert();
            } else {
                if (attachmentsInput && !hasExistingAttachments) {
                    attachmentsInput.required = true;
                }
                if (invoiceStatus) {
                    invoiceStatus.textContent = 'Invoice number is available.';
                    invoiceStatus.className = 'form-text small text-success';
                }
            }
            return false;
        } catch (error) {
            if (requestId !== invoiceCheckRequest) return false;
            const message = error.message || 'Unable to verify this invoice number. Try again.';
            invoiceInput.setCustomValidity(message);
            showFieldError(invoiceInput);
            if (invoiceStatus) invoiceStatus.textContent = '';
            return true;
        }
    };
    const scheduleSupplierInvoiceCheck = function () {
        clearTimeout(invoiceCheckTimer);
        invoiceCheckRequest++;
        clearInvoiceError();
        if (!invoiceInput?.value.trim()) return;
        invoiceCheckTimer = setTimeout(checkSupplierInvoiceNumber, 300);
    };
    if (invoiceInput && supplierInput) {
        invoiceInput.addEventListener('input', scheduleSupplierInvoiceCheck);
        invoiceInput.addEventListener('blur', function () {
            clearTimeout(invoiceCheckTimer);
            checkSupplierInvoiceNumber();
        });
        supplierInput.addEventListener('change', scheduleSupplierInvoiceCheck);
        if (!isEditMode && !hasPrefillData) {
            const urlParams = new URLSearchParams(window.location.search);
            const prefillInv = (urlParams.get('prefill_invoice') || '').trim();
            const prefillCid = (urlParams.get('prefill_concern_id') || '').trim();
            const prefillSid = (urlParams.get('prefill_supplier_id') || '').trim();
            if (prefillCid && concernInput && !concernInput.value) {
                concernInput.value = prefillCid;
                concernInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (prefillSid && supplierInput && !supplierInput.value) {
                supplierInput.value = prefillSid;
                const selectedOpt = supplierInput.options[supplierInput.selectedIndex];
                const searchInput = document.getElementById('supplierSearchInput');
                if (searchInput && selectedOpt) {
                    searchInput.value = selectedOpt.textContent.trim();
                }
            }
            if (prefillInv && !invoiceInput.value) {
                invoiceInput.value = prefillInv;
                checkSupplierInvoiceNumber();
            }
        }
        if (isProductAddingForm) {
            const syncQtyAlertIfMatched = function (event) {
                if (event.target && event.target.matches('.roll-input-rq, .other-input-qty, .fg-variant-qty, .fg-input-qty')) {
                    updateProductAddingQtyMismatchAlert();
                }
            };
            form.addEventListener('input', syncQtyAlertIfMatched);
            form.addEventListener('change', syncQtyAlertIfMatched);
        }

        form.addEventListener('submit', function (event) {
            if (document.activeElement && document.activeElement.id === 'fgSearchInput') {
                event.preventDefault();
                event.stopPropagation();
                return;
            }
            if (allowSubmitAfterInvoiceCheck) {
                allowSubmitAfterInvoiceCheck = false;
                return;
            }
            if (supplierInput && !supplierInput.value) {
                event.preventDefault();
                event.stopPropagation();
                supplierInput.setCustomValidity('Please choose a supplier.');
                showFieldError(supplierInput);
                const searchInput = document.getElementById('supplierSearchInput');
                if (searchInput) {
                    searchInput.classList.add('is-invalid');
                    searchInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    searchInput.focus();
                }
                form.classList.add('was-validated');
                return;
            } else if (supplierInput) {
                supplierInput.setCustomValidity('');
                document.getElementById('supplierSearchInput')?.classList.remove('is-invalid');
            }
            event.preventDefault();
            if (invoiceSubmitPending) return;
            invoiceSubmitPending = true;
            clearTimeout(invoiceCheckTimer);
            checkSupplierInvoiceNumber().then(function (isDuplicate) {
                if (isDuplicate) {
                    invoiceInput.focus();
                    return;
                }
                if (isProductAddingForm && isEditMode && typeof openVariantRegenerateFlowModal === 'function') {
                    const changedVariantRows = getChangedVariantRowsForEdit();
                    if (changedVariantRows.length > 0) {
                        openVariantRegenerateFlowModal(changedVariantRows, function (deleteOldVariants) {
                            const delInput = document.getElementById('deleteOldVariantsOnEditInput');
                            const idsInput = document.getElementById('regenerateVariantItemIdsInput');
                            if (delInput) delInput.value = deleteOldVariants ? '1' : '0';
                            if (idsInput) idsInput.value = changedVariantRows.map(r => r.billItemId).join(',');
                            allowSubmitAfterInvoiceCheck = true;
                            if (event.submitter) {
                                form.requestSubmit(event.submitter);
                            } else {
                                form.requestSubmit();
                            }
                        });
                        return;
                    }
                }
                allowSubmitAfterInvoiceCheck = true;
                if (event.submitter) {
                    form.requestSubmit(event.submitter);
                } else {
                    form.requestSubmit();
                }
            }).finally(function () {
                invoiceSubmitPending = false;
            });
        }, true);
    }
    const attachmentsInput = form.querySelector('input[name="attachments[]"]');
    const attachmentsPreview = document.getElementById('billAttachmentsPreview');
    const hasExistingAttachments = Boolean(window.PURCHASE_BILLING_CONFIG && window.PURCHASE_BILLING_CONFIG.hasExistingAttachments);

    const openAttachmentLightbox = function (src, title) {
        let modalEl = document.getElementById('billAttachmentLightboxModal');
        if (!modalEl) {
            modalEl = document.createElement('div');
            modalEl.id = 'billAttachmentLightboxModal';
            modalEl.className = 'modal fade';
            modalEl.tabIndex = -1;
            modalEl.innerHTML = `
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg">
                        <div class="modal-header py-2 px-3">
                            <h6 class="modal-title fw-bold text-truncate" id="billAttachmentLightboxTitle"></h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-center bg-light p-3">
                            <img id="billAttachmentLightboxImg" src="" alt="Preview" class="img-fluid rounded border shadow-sm" style="max-height:75vh;">
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modalEl);
        }
        const titleEl = document.getElementById('billAttachmentLightboxTitle');
        const imgEl = document.getElementById('billAttachmentLightboxImg');
        if (titleEl) titleEl.textContent = title || 'Attachment Preview';
        if (imgEl) imgEl.src = src;
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    const renderAttachmentsPreview = function () {
        if (!attachmentsInput || !attachmentsPreview) return;
        const files = Array.from(attachmentsInput.files || []);
        attachmentsPreview.innerHTML = '';
        if (files.length === 0) {
            attachmentsPreview.classList.add('d-none');
            return;
        }
        attachmentsPreview.classList.remove('d-none');

        files.forEach(function (file, idx) {
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            const isPdf = ext === 'pdf' || file.type === 'application/pdf';
            const card = document.createElement('div');
            card.className = 'position-relative border rounded-2 bg-white p-1 shadow-sm d-flex flex-column align-items-center';
            card.style.width = '68px';

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn btn-danger p-0 position-absolute top-0 end-0 d-flex align-items-center justify-content-center rounded-circle';
            removeBtn.style.cssText = 'width:16px;height:16px;font-size:10px;transform:translate(35%,-35%);z-index:2;';
            removeBtn.title = 'Remove file';
            removeBtn.innerHTML = '&times;';
            removeBtn.addEventListener('click', function () {
                const dt = new DataTransfer();
                Array.from(attachmentsInput.files || []).forEach(function (f, i) {
                    if (i !== idx) dt.items.add(f);
                });
                attachmentsInput.files = dt.files;
                validateAttachments();
                renderAttachmentsPreview();
            });
            card.appendChild(removeBtn);

            if (isPdf) {
                const pdfUrl = URL.createObjectURL(file);
                const link = document.createElement('a');
                link.href = pdfUrl;
                link.target = '_blank';
                link.rel = 'noopener';
                link.className = 'd-flex flex-column align-items-center justify-content-center text-decoration-none text-danger';
                link.style.cssText = 'width:58px;height:44px;';
                link.innerHTML = '<i class="bi bi-file-earmark-pdf fs-4"></i>';
                card.appendChild(link);
            } else {
                const imgUrl = URL.createObjectURL(file);
                const img = document.createElement('img');
                img.src = imgUrl;
                img.alt = file.name;
                img.className = 'rounded-1';
                img.style.cssText = 'width:58px;height:44px;object-fit:cover;cursor:pointer;';
                img.title = 'Click to preview: ' + file.name;
                img.addEventListener('click', function () {
                    openAttachmentLightbox(imgUrl, file.name);
                });
                card.appendChild(img);
            }

            const label = document.createElement('div');
            label.className = 'text-muted text-truncate w-100 text-center mt-0.5';
            label.style.fontSize = '0.62rem';
            label.title = file.name;
            label.textContent = file.name;
            card.appendChild(label);

            attachmentsPreview.appendChild(card);
        });
    };

    const validateAttachments = function (showInline = false) {
        if (!attachmentsInput) return true;

        const allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'pdf'];
        const allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/heif', 'image/heic'];
        const allowedMimeTypes = {
            jpg: allowedImageMimes,
            jpeg: allowedImageMimes,
            png: allowedImageMimes,
            webp: allowedImageMimes,
            avif: allowedImageMimes,
            pdf: ['application/pdf', 'application/x-pdf']
        };
        const selectedFiles = Array.from(attachmentsInput.files || []);
        const hasMatchedAttachment = !!(matchedPurchaseBill && matchedPurchaseBill.has_attachment);
        if (selectedFiles.length === 0 && !hasExistingAttachments && !hasMatchedAttachment) {
            const msg = 'Please upload at least one tax invoice / bill attachment file.';
            attachmentsInput.setCustomValidity(msg);
            if (showInline) {
                showFieldError(attachmentsInput);
            }
            return false;
        }
        const invalidType = selectedFiles.some(function (file) {
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!allowedExtensions.includes(ext)) return true;
            if (file.type && !allowedMimeTypes[ext].includes(file.type.toLowerCase())) return true;
            return false;
        });
        const oversizedFile = selectedFiles.some(function (file) {
            return file.size <= 0 || file.size > 5 * 1024 * 1024;
        });

        const msg = invalidType
            ? 'Attachments must be JPG, PNG, WEBP, AVIF, or PDF files.'
            : (oversizedFile ? 'Each attachment must be no larger than 5 MB.' : '');

        attachmentsInput.setCustomValidity(msg);
        if (msg) {
            if (showInline) {
                showFieldError(attachmentsInput);
            }
            return false;
        }
        clearFieldError(attachmentsInput);
        return true;
    };

    const compressAttachmentImage = function (file) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ext === 'pdf' || ext === 'avif' || file.size <= 350 * 1024 || typeof createImageBitmap !== 'function') {
            return Promise.resolve(file);
        }
        return createImageBitmap(file).then(function (bitmap) {
            const maxDim = 1920;
            let width = bitmap.width;
            let height = bitmap.height;
            if (width > maxDim || height > maxDim) {
                const ratio = Math.min(maxDim / width, maxDim / height);
                width = Math.max(1, Math.round(width * ratio));
                height = Math.max(1, Math.round(height * ratio));
            }
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                bitmap.close?.();
                return file;
            }
            ctx.drawImage(bitmap, 0, 0, width, height);
            bitmap.close?.();
            return new Promise(function (resolve) {
                canvas.toBlob(function (blob) {
                    if (!blob || blob.size >= file.size) {
                        resolve(file);
                        return;
                    }
                    const baseName = file.name.replace(/\.[^.]+$/, '') || 'attachment';
                    resolve(new File([blob], baseName + '.webp', { type: 'image/webp', lastModified: Date.now() }));
                }, 'image/webp', 0.82);
            });
        }).catch(function () {
            return file;
        });
    };

    if (attachmentsInput) {
        attachmentsInput.addEventListener('change', async function () {
            const isValid = validateAttachments(true);
            if (!isValid && Array.from(attachmentsInput.files || []).length > 0) {
                if (attachmentsPreview) {
                    attachmentsPreview.innerHTML = '';
                    attachmentsPreview.classList.add('d-none');
                }
                return;
            }
            const selected = Array.from(attachmentsInput.files || []);
            if (selected.length > 0 && typeof DataTransfer !== 'undefined') {
                const optimized = await Promise.all(selected.map(compressAttachmentImage));
                const dt = new DataTransfer();
                optimized.forEach(function (f) { dt.items.add(f); });
                attachmentsInput.files = dt.files;
                validateAttachments(false);
            }
            renderAttachmentsPreview();
        });
    }

    form.addEventListener('submit', function (event) {
        if (form.dataset.submitting === '1') {
            event.preventDefault();
            event.stopPropagation();
            return;
        }
        if (document.activeElement && document.activeElement.id === 'fgSearchInput') {
            event.preventDefault();
            event.stopPropagation();
            return;
        }
        if (supplierInput && !supplierInput.value) {
            supplierInput.setCustomValidity('Please choose a supplier.');
        } else if (supplierInput) {
            supplierInput.setCustomValidity('');
            document.getElementById('supplierSearchInput')?.classList.remove('is-invalid');
        }
        validateAttachments();
        if (isProductAddingForm) {
            if (!validateAllProductAddingHierarchyRows(true)) {
                event.preventDefault();
                event.stopPropagation();
                form.classList.add('was-validated');
                return;
            }
            form.querySelectorAll('#finishedGoodsContainer .finished-card').forEach(function (card) {
                card.querySelectorAll('.fg-variant-row').forEach(row => {
                    updateProductAddingVariantRow(parseInt(card.id.replace('finishedCard_', ''), 10), parseInt(row.dataset.rowIndex, 10));
                });
            });
            if (matchedPurchaseBill && invoiceInput) {
                updateProductAddingQtyMismatchAlert();
            }
        }
        const invalidFields = Array.from(form.elements).filter(function (control) {
            return control.willValidate && !control.checkValidity();
        });
        const hasItem = isProductAddingForm
            ? form.querySelector('.roll-card, .other-card, .finished-card')
            : form.querySelector('.simple-purchase-card');
        const itemsError = document.getElementById('itemsValidationError');

        invalidFields.forEach(showFieldError);

        if (!hasItem && itemsError) {
            itemsError.classList.remove('d-none');
        } else if (itemsError) {
            itemsError.classList.add('d-none');
        }

        if (invalidFields.length > 0 || !hasItem) {
            event.preventDefault();
            event.stopPropagation();
            if (invalidFields.length > 0 && itemsError) {
                const missingLabels = invalidFields
                    .map(getFieldLabel)
                    .filter(Boolean)
                    .filter((v, i, a) => a.indexOf(v) === i);
                if (missingLabels.length > 0) {
                    itemsError.textContent = 'Please check required field(s): ' + missingLabels.join(', ');
                    itemsError.classList.remove('d-none');
                }
            }
            const firstInvalid = invalidFields[0];
            if (firstInvalid) {
                const pane = firstInvalid.closest('.tab-pane');
                if (pane && pane.id === 'paneRolls') document.getElementById('tabRollsBtn')?.click();
                if (pane && pane.id === 'paneOther') document.getElementById('tabOtherBtn')?.click();
                if (pane && pane.id === 'paneFinished') document.getElementById('tabFinishedBtn')?.click();
                const focusTarget = (firstInvalid === supplierInput)
                    ? (document.getElementById('supplierSearchInput') || firstInvalid)
                    : firstInvalid;
                if (firstInvalid === supplierInput && focusTarget) {
                    focusTarget.classList.add('is-invalid');
                }
                setTimeout(() => {
                    focusTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    focusTarget.focus();
                }, 150);
            }
        } else {
            form.dataset.submitting = '1';
            if (isProductAddingForm && !form.querySelector('[data-disabled-for-json-submit="1"]')) {
                const fgCards = form.querySelectorAll('#finishedGoodsContainer .finished-card');
                if (fgCards.length > 0) {
                    const payload = [];
                    fgCards.forEach(function (card) {
                        const cardObj = {
                            product: card.querySelector('.fg-input-product')?.value || '',
                            variants: []
                        };
                        card.querySelectorAll('.fg-variant-row').forEach(function (row) {
                            const rowObj = {};
                            row.querySelectorAll('input[name], select[name], textarea[name]').forEach(function (el) {
                                if (el.disabled) return;
                                const m = el.name.match(/\[([^\[\]]+)\]$/);
                                if (m && m[1]) {
                                    rowObj[m[1]] = el.value;
                                }
                            });
                            cardObj.variants.push(rowObj);
                        });
                        payload.push(cardObj);
                    });
                    let jsonInput = form.querySelector('input[name="finished_goods_json"]');
                    if (!jsonInput) {
                        jsonInput = document.createElement('input');
                        jsonInput.type = 'hidden';
                        jsonInput.name = 'finished_goods_json';
                        form.appendChild(jsonInput);
                    }
                    jsonInput.value = JSON.stringify(payload);
                    form.querySelectorAll('#finishedGoodsContainer [name^="finished_goods["]').forEach(function (el) {
                        el.dataset.disabledForJsonSubmit = '1';
                        el.disabled = true;
                    });
                }
            }
            event.preventDefault();
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
                if (!btn.disabled) {
                    btn.dataset.disabledForSubmit = '1';
                    btn.disabled = true;
                }
            });
            setTimeout(function () {
                if (form.dataset.submitting === '1') {
                    delete form.dataset.submitting;
                    form.querySelectorAll('[data-disabled-for-submit="1"]').forEach(function (btn) {
                        btn.disabled = false;
                        delete btn.dataset.disabledForSubmit;
                    });
                }
            }, 15000);
            HTMLFormElement.prototype.submit.call(form);
        }
        form.classList.add('was-validated');
    }, false);

    window.addEventListener('pageshow', function () {
        delete form.dataset.submitting;
        form.querySelectorAll('[data-disabled-for-json-submit="1"]').forEach(function (el) {
            el.disabled = false;
            delete el.dataset.disabledForJsonSubmit;
        });
        form.querySelectorAll('[data-disabled-for-submit="1"]').forEach(function (btn) {
            btn.disabled = false;
            delete btn.dataset.disabledForSubmit;
        });
    });

    form.addEventListener('input', function (event) {
        const input = event.target;
        if (input && typeof input.checkValidity === 'function' && input.checkValidity()) {
            clearFieldError(input);
        }
    });
    form.addEventListener('change', function (event) {
        const input = event.target;
        if (input === attachmentsInput) validateAttachments();
        if (input && typeof input.checkValidity === 'function' && input.checkValidity()) {
            clearFieldError(input);
        }
    });
});

function captureVariantIdentitySnapshot(row) {
    if (!row) return '';
    const norm = (val) => String(val ?? '').trim().toLowerCase();
    const numNorm = (val) => {
        const n = parseFloat(val);
        return Number.isFinite(n) ? n.toFixed(2) : '0.00';
    };
    const attrs = {};
    row.querySelectorAll('.fg-variant-attribute').forEach((control) => {
        const type = norm(control.dataset.attributeType);
        if (!type) return;
        let val = norm(control.value);
        if (type === 'size' && !val) val = 'free size';
        if (type === 'color' && !val) val = 'standard';
        attrs[type] = val;
    });
    const sortedAttrs = {};
    Object.keys(attrs).sort().forEach((k) => {
        if (attrs[k] !== '') sortedAttrs[k] = attrs[k];
    });
    const weightNorm = (val) => {
        const n = parseFloat(val);
        return Number.isFinite(n) ? n.toFixed(3) : '0.000';
    };
    return JSON.stringify({
        category: norm(row.querySelector('.fg-variant-category')?.value),
        subcategory: norm(row.querySelector('.fg-variant-subcategory')?.value),
        subSubcategory: norm(row.querySelector('.fg-variant-sub-subcategory')?.value),
        mrp: numNorm(row.querySelector('.fg-variant-mrp')?.value),
        sellingPrice: numNorm(row.querySelector('.fg-variant-selling')?.value),
        weight: weightNorm(row.querySelector('.fg-variant-weight')?.value),
        expiryDate: String(row.querySelector('.fg-variant-expiry-date')?.value || '').trim().slice(0, 10),
        attrs: sortedAttrs,
    });
}

function initVariantIdentityTracking(row, item) {
    if (!row || !item || !item.variant_id) return;
    row.dataset.originalVariantId = String(item.variant_id);
    row.dataset.originalVariantCode = String(item.variant_product_code || item.item_code || item.variant_id);
    row.dataset.originalVariantSnapshot = captureVariantIdentitySnapshot(row);
    row.dataset.variantIdentityChanged = '0';

    const actionCell = row.querySelector('td[data-label="Actions"]');
    if (actionCell && !actionCell.querySelector('.fg-variant-id-status-wrap')) {
        const wrap = document.createElement('div');
        wrap.className = 'fg-variant-id-status-wrap mt-1 d-flex flex-column align-items-center gap-1';
        wrap.innerHTML = `<span class="badge bg-secondary-subtle text-secondary border fg-variant-id-pill" style="font-size:0.65rem;">ID #${escapeHtml(String(item.variant_id))}</span>`;
        actionCell.appendChild(wrap);
    }
}

function updateRowVariantChangeBadge(row) {
    if (!row || !row.dataset.originalVariantSnapshot || row.dataset.isStocked === '1') return;
    const currentSnapshot = captureVariantIdentitySnapshot(row);
    const changed = currentSnapshot !== row.dataset.originalVariantSnapshot;
    row.dataset.variantIdentityChanged = changed ? '1' : '0';

    const wrap = row.querySelector('.fg-variant-id-status-wrap');
    const origId = row.dataset.originalVariantId || '';
    if (changed) {
        row.classList.add('table-warning');
        if (wrap) {
            wrap.innerHTML = `
                <span class="badge bg-light text-muted border text-decoration-line-through" style="font-size:0.62rem;" title="Old Variant ID will be replaced">ID #${escapeHtml(origId)}</span>
                <span class="badge bg-warning text-dark fg-variant-changed-badge" style="font-size:0.62rem;"><i class="bi bi-arrow-repeat me-1"></i>New ID on save</span>
            `;
        }
    } else {
        row.classList.remove('table-warning');
        if (wrap) {
            wrap.innerHTML = `<span class="badge bg-secondary-subtle text-secondary border fg-variant-id-pill" style="font-size:0.65rem;">ID #${escapeHtml(origId)}</span>`;
        }
    }
}

function getChangedVariantRowsForEdit() {
    const changed = [];
    document.querySelectorAll('#finishedGoodsContainer .fg-variant-row').forEach((row) => {
        if (row.dataset.isStocked === '1') return;
        const billItemId = row.querySelector('.fg-variant-bill-item-id')?.value || '';
        const origVariantId = row.dataset.originalVariantId || '';
        if (!billItemId || !origVariantId) return;
        updateRowVariantChangeBadge(row);
        if (row.dataset.variantIdentityChanged === '1') {
            const itemName = row.querySelector('.fg-variant-sub-subcategory')?.value?.trim()
                || row.querySelector('.fg-variant-name')?.value?.trim()
                || 'Finished Garment';
            const size = row.querySelector('.fg-variant-attribute[data-attribute-type="size"]')?.value?.trim() || '';
            const color = row.querySelector('.fg-variant-attribute[data-attribute-type="color"]')?.value?.trim() || '';
            changed.push({
                billItemId,
                variantId: origVariantId,
                variantCode: row.dataset.originalVariantCode || origVariantId,
                itemName,
                summary: [itemName, size, color].filter(Boolean).join(' · '),
            });
        }
    });
    return changed;
}

function openVariantRegenerateFlowModal(changedRows, onProceed) {
    const modalEl = document.getElementById('variantRegenerateFlowModal');
    if (!modalEl || !window.bootstrap || !window.bootstrap.Modal) {
        if (confirm('Variant-based data changed. Generate new Variant ID(s)?')) {
            const delOld = confirm('Auto-delete old Variant ID(s) from Catalog Variant ID list?');
            onProceed(delOld);
        }
        return;
    }

    const step1El = document.getElementById('variantFlowStep1');
    const step2El = document.getElementById('variantFlowStep2');
    const listEl = document.getElementById('variantFlowStep1List');
    const badgesEl = document.getElementById('variantFlowStep2Badges');

    if (listEl) {
        listEl.innerHTML = changedRows.map((r) => `
            <li class="d-flex align-items-center justify-content-between gap-2 py-1 border-bottom border-light-subtle">
                <span class="text-truncate fw-medium text-dark">${escapeHtml(r.summary)}</span>
                <span class="badge bg-secondary-subtle text-secondary border flex-shrink-0">Old ID #${escapeHtml(r.variantId)}</span>
            </li>
        `).join('');
    }
    if (badgesEl) {
        const uniqueIds = [...new Set(changedRows.map((r) => r.variantId))];
        badgesEl.innerHTML = uniqueIds.map((id) => `
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">Variant ID #${escapeHtml(id)}</span>
        `).join('');
    }

    step1El?.classList.remove('d-none');
    step2El?.classList.add('d-none');

    const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
    const btnStep1Confirm = document.getElementById('btnVariantFlowConfirmStep1');
    const btnStep2Back = document.getElementById('btnVariantFlowBackStep2');
    const btnDeleteYes = document.getElementById('btnVariantFlowDeleteYes');
    const btnDeleteNo = document.getElementById('btnVariantFlowDeleteNo');

    if (btnStep1Confirm) {
        btnStep1Confirm.onclick = function () {
            step1El?.classList.add('d-none');
            step2El?.classList.remove('d-none');
        };
    }
    if (btnStep2Back) {
        btnStep2Back.onclick = function () {
            step2El?.classList.add('d-none');
            step1El?.classList.remove('d-none');
        };
    }
    if (btnDeleteYes) {
        btnDeleteYes.onclick = function () {
            modal.hide();
            onProceed(true);
        };
    }
    if (btnDeleteNo) {
        btnDeleteNo.onclick = function () {
            modal.hide();
            onProceed(false);
        };
    }

    modal.show();
}

document.addEventListener('DOMContentLoaded', function () {
    const fgContainer = document.getElementById('finishedGoodsContainer');
    if (!fgContainer) return;

    const fgSearchInput = document.getElementById('fgSearchInput');
    const fgCategoryFilter = document.getElementById('fgCategoryFilter');
    const fgSearchClearBtn = document.getElementById('fgSearchClearBtn');
    const fgSearchCountBadge = document.getElementById('fgSearchCountBadge');

    function syncFgCategoryFilterOptions() {
        if (!fgCategoryFilter) return;
        const prev = fgCategoryFilter.value;
        const cats = new Set();
        fgContainer.querySelectorAll('.fg-variant-row').forEach((row) => {
            const c = String(row.querySelector('.fg-variant-category')?.value || '').trim();
            if (c) cats.add(c);
        });
        const sorted = Array.from(cats).sort((a, b) => a.localeCompare(b));
        fgCategoryFilter.innerHTML = '<option value="">All Categories</option>'
            + sorted.map((c) => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');
        if (prev && cats.has(prev)) {
            fgCategoryFilter.value = prev;
        }
    }

    function filterFinishedGoodsRows() {
        const rows = Array.from(fgContainer.querySelectorAll('.fg-variant-row'));
        const q = String(fgSearchInput?.value || '').trim().toLowerCase();
        const catFilter = String(fgCategoryFilter?.value || '').trim().toLowerCase();
        let shown = 0;

        rows.forEach((row) => {
            const cat = String(row.querySelector('.fg-variant-category')?.value || '').trim().toLowerCase();
            const sub = String(row.querySelector('.fg-variant-subcategory')?.value || '').trim().toLowerCase();
            const itm = String(row.querySelector('.fg-variant-sub-subcategory')?.value || '').trim().toLowerCase();
            const name = String(row.querySelector('.fg-variant-name')?.value || '').trim().toLowerCase();
            const brand = String(row.querySelector('.fg-variant-brand-name')?.value || '').trim().toLowerCase();
            const vid = String(row.dataset.originalVariantId || '').trim().toLowerCase();
            const vcode = String(row.dataset.originalVariantCode || '').trim().toLowerCase();

            const matchCat = !catFilter || cat === catFilter;
            const matchQ = !q || [cat, sub, itm, name, brand, vid, vcode].some((val) => val.includes(q));
            const visible = matchCat && matchQ;

            row.style.display = visible ? '' : 'none';
            if (visible) shown++;
        });

        if (fgSearchClearBtn) {
            fgSearchClearBtn.classList.toggle('d-none', q === '' && catFilter === '');
        }
        if (fgSearchCountBadge) {
            fgSearchCountBadge.textContent = rows.length > 0 ? `Showing ${shown} of ${rows.length}` : '';
        }
    }

    if (fgSearchInput) {
        fgSearchInput.addEventListener('input', filterFinishedGoodsRows);
        fgSearchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });
    }
    if (fgCategoryFilter) fgCategoryFilter.addEventListener('change', filterFinishedGoodsRows);
    if (fgSearchClearBtn) {
        fgSearchClearBtn.addEventListener('click', function () {
            if (fgSearchInput) fgSearchInput.value = '';
            if (fgCategoryFilter) fgCategoryFilter.value = '';
            filterFinishedGoodsRows();
        });
    }

    const fgObserver = new MutationObserver(() => {
        syncFgCategoryFilterOptions();
        filterFinishedGoodsRows();
    });
    fgObserver.observe(fgContainer, { childList: true, subtree: true });
    setTimeout(() => { syncFgCategoryFilterOptions(); filterFinishedGoodsRows(); }, 250);

    const handleVariantFieldEdit = function (event) {
        const target = event.target;
        if (!target || !target.closest) return;
        const row = target.closest('.fg-variant-row');
        if (row && row.dataset.originalVariantSnapshot) {
            updateRowVariantChangeBadge(row);
        }
        if (target.classList && target.classList.contains('fg-variant-category')) {
            syncFgCategoryFilterOptions();
        }
        if (fgSearchInput?.value || fgCategoryFilter?.value) {
            filterFinishedGoodsRows();
        }
    };
    fgContainer.addEventListener('input', handleVariantFieldEdit);
    fgContainer.addEventListener('change', handleVariantFieldEdit);
    initProductAddingHierarchyAutocomplete();
});

function initProductAddingHierarchyAutocomplete() {
    if (window.__paHierarchyAutocompleteBound) return;
    window.__paHierarchyAutocompleteBound = true;

    let dropdown = document.getElementById('paHierarchyAutocompleteDropdown');
    if (!dropdown) {
        dropdown = document.createElement('div');
        dropdown.id = 'paHierarchyAutocompleteDropdown';
        dropdown.className = 'bg-white border rounded-3 shadow-lg d-none';
        dropdown.style.cssText = 'position:fixed;z-index:2050;max-height:240px;overflow-y:auto;min-width:220px;';
        document.body.appendChild(dropdown);
    }

    let activeInput = null;
    let activeItems = [];
    let highlightedIndex = -1;

    function getTierFromInput(el) {
        if (!el || !el.classList) return '';
        if (el.classList.contains('fg-variant-category') || el.dataset.quickFillHierarchy === 'category') return 'category';
        if (el.classList.contains('fg-variant-subcategory') || el.dataset.quickFillHierarchy === 'subcategory') return 'subcategory';
        if (el.classList.contains('fg-variant-sub-subcategory') || el.dataset.quickFillHierarchy === 'sub-subcategory') return 'sub-subcategory';
        return '';
    }

    function getSiblingValues(el) {
        const row = el.closest('.fg-variant-row');
        if (row) {
            return {
                category: row.querySelector('.fg-variant-category')?.value || '',
                subcategory: row.querySelector('.fg-variant-subcategory')?.value || '',
            };
        }
        const panel = el.closest('.fg-quick-fill-panel');
        if (panel) {
            return {
                category: panel.querySelector('[data-quick-fill-hierarchy="category"]')?.value || '',
                subcategory: panel.querySelector('[data-quick-fill-hierarchy="subcategory"]')?.value || '',
            };
        }
        return { category: '', subcategory: '' };
    }

    function buildSuggestions(el, tier) {
        const query = String(el.value || '').trim().toLowerCase();
        const siblings = getSiblingValues(el);
        const cats = getProductAddingScopedRows(productAddingCategories);
        const subs = getProductAddingScopedRows(productAddingSubcategories);
        const subSubs = getProductAddingScopedRows(productAddingSubSubcategories);

        const catNameById = new Map();
        cats.forEach(c => catNameById.set(String(c.id), String(c.name || '').trim()));
        const subById = new Map();
        subs.forEach(s => subById.set(String(s.id), s));

        const results = [];
        const seen = new Set();

        if (tier === 'category') {
            cats.forEach(c => {
                const name = String(c.name || '').trim();
                const key = name.toLowerCase();
                if (!key || seen.has(key)) return;
                if (query && !key.includes(query)) return;
                seen.add(key);
                results.push({ label: name, meta: c.default_hsn ? `HSN: ${c.default_hsn}` : '', id: String(c.id), tier: 'category' });
            });
        } else if (tier === 'subcategory') {
            const catId = resolveProductAddingCategoryId(siblings.category);
            const pool = catId ? subs.filter(s => String(s.category_id) === catId) : subs;
            const list = pool.length > 0 ? pool : subs;
            list.forEach(s => {
                const name = String(s.name || '').trim();
                const key = name.toLowerCase();
                if (!key || seen.has(key)) return;
                if (query && !key.includes(query)) return;
                seen.add(key);
                const parentCat = catNameById.get(String(s.category_id)) || '';
                results.push({ label: name, meta: parentCat, id: String(s.id), categoryId: String(s.category_id), parentCat, tier: 'subcategory' });
            });
        } else if (tier === 'sub-subcategory') {
            const catId = resolveProductAddingCategoryId(siblings.category);
            const subId = resolveProductAddingSubcategoryId(catId, siblings.subcategory) || resolveProductAddingSubcategoryId('', siblings.subcategory);
            const pool = subId ? subSubs.filter(ss => String(ss.subcategory_id) === subId) : subSubs;
            const list = pool.length > 0 ? pool : subSubs;
            list.forEach(ss => {
                const name = String(ss.name || '').trim();
                const key = name.toLowerCase();
                if (!key || seen.has(key)) return;
                if (query && !key.includes(query)) return;
                seen.add(key);
                const parentSub = subById.get(String(ss.subcategory_id));
                const parentCat = parentSub ? (catNameById.get(String(parentSub.category_id)) || '') : '';
                const meta = [parentCat, parentSub?.name || ''].filter(Boolean).join(' › ');
                results.push({ label: name, meta, id: String(ss.id), subcategoryId: String(ss.subcategory_id), parentSub: parentSub?.name || '', parentCat, tier: 'sub-subcategory' });
            });
        }

        return results.slice(0, 60);
    }

    function positionDropdown(el) {
        const rect = el.getBoundingClientRect();
        const width = Math.max(rect.width, 230);
        const spaceBelow = window.innerHeight - rect.bottom;
        dropdown.style.width = `${width}px`;
        dropdown.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - width - 8))}px`;
        if (spaceBelow < 180 && rect.top > 200) {
            dropdown.style.top = 'auto';
            dropdown.style.bottom = `${window.innerHeight - rect.top + 2}px`;
        } else {
            dropdown.style.bottom = 'auto';
            dropdown.style.top = `${rect.bottom + 2}px`;
        }
    }

    function hideDropdown() {
        dropdown.classList.add('d-none');
        activeInput = null;
        activeItems = [];
        highlightedIndex = -1;
    }

    function renderDropdown(el, fromTyping = false) {
        const tier = getTierFromInput(el);
        if (!tier) {
            hideDropdown();
            return;
        }
        activeInput = el;
        activeItems = buildSuggestions(el, tier);
        highlightedIndex = -1;

        const typedTrim = String(el.value || '').trim();
        if (
            fromTyping
            && !el.dataset.paSkipAutoPick
            && typedTrim.length >= 2
            && activeItems.length === 1
            && activeItems[0].label.toLowerCase() !== typedTrim.toLowerCase()
        ) {
            const matchLabel = activeItems[0].label;
            const rawVal = String(el.value || '');
            selectItem(0);
            if (matchLabel.toLowerCase().startsWith(rawVal.toLowerCase()) && typeof el.setSelectionRange === 'function') {
                el.focus();
                el.setSelectionRange(rawVal.length, matchLabel.length);
            }
            return;
        }
        delete el.dataset.paSkipAutoPick;

        if (activeItems.length === 0) {
            dropdown.innerHTML = `<div class="px-3 py-2 text-muted small">No matching suggestions</div>`;
        } else {
            dropdown.innerHTML = activeItems.map((item, idx) => `
                <button type="button" class="dropdown-item d-flex justify-content-between align-items-center gap-2 py-1 px-2 small pa-hier-opt" data-opt-idx="${idx}" style="white-space:normal;">
                    <span class="fw-semibold text-dark">${escapeHtml(item.label)}</span>
                    ${item.meta ? `<span class="text-muted text-truncate" style="font-size:0.72rem;max-width:130px;">${escapeHtml(item.meta)}</span>` : ''}
                </button>
            `).join('');
        }
        positionDropdown(el);
        dropdown.classList.remove('d-none');
    }

    function getSiblingInputs(el) {
        const row = el.closest('.fg-variant-row');
        if (row) {
            return {
                categoryEl: row.querySelector('.fg-variant-category'),
                subcategoryEl: row.querySelector('.fg-variant-subcategory'),
                itemEl: row.querySelector('.fg-variant-sub-subcategory'),
            };
        }
        const panel = el.closest('.fg-quick-fill-panel');
        if (panel) {
            return {
                categoryEl: panel.querySelector('[data-quick-fill-hierarchy="category"]'),
                subcategoryEl: panel.querySelector('[data-quick-fill-hierarchy="subcategory"]'),
                itemEl: panel.querySelector('[data-quick-fill-hierarchy="sub-subcategory"]'),
            };
        }
        return {};
    }

    function selectItem(idx) {
        if (!activeInput || !activeItems[idx]) return;
        const chosen = activeItems[idx];
        const target = activeInput;
        target.dataset.paSkipAutoPick = '1';
        target.value = chosen.label;
        hideDropdown();

        const sibs = getSiblingInputs(target);
        if (chosen.tier === 'category' && sibs.subcategoryEl && !String(sibs.subcategoryEl.value || '').trim()) {
            const matchingSubs = getProductAddingScopedRows(productAddingSubcategories)
                .filter(s => String(s.category_id) === String(chosen.id));
            if (matchingSubs.length === 1) {
                sibs.subcategoryEl.dataset.paSkipAutoPick = '1';
                sibs.subcategoryEl.value = String(matchingSubs[0].name || '').trim();
                sibs.subcategoryEl.dispatchEvent(new Event('input', { bubbles: true }));
                sibs.subcategoryEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
        } else if (chosen.tier === 'subcategory' && sibs.categoryEl && !String(sibs.categoryEl.value || '').trim() && chosen.parentCat) {
            sibs.categoryEl.dataset.paSkipAutoPick = '1';
            sibs.categoryEl.value = chosen.parentCat;
            sibs.categoryEl.dispatchEvent(new Event('input', { bubbles: true }));
            sibs.categoryEl.dispatchEvent(new Event('change', { bubbles: true }));
        } else if (chosen.tier === 'sub-subcategory') {
            if (sibs.categoryEl && !String(sibs.categoryEl.value || '').trim() && chosen.parentCat) {
                sibs.categoryEl.dataset.paSkipAutoPick = '1';
                sibs.categoryEl.value = chosen.parentCat;
                sibs.categoryEl.dispatchEvent(new Event('input', { bubbles: true }));
                sibs.categoryEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (sibs.subcategoryEl && !String(sibs.subcategoryEl.value || '').trim() && chosen.parentSub) {
                sibs.subcategoryEl.dataset.paSkipAutoPick = '1';
                sibs.subcategoryEl.value = chosen.parentSub;
                sibs.subcategoryEl.dispatchEvent(new Event('input', { bubbles: true }));
                sibs.subcategoryEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        target.dispatchEvent(new Event('input', { bubbles: true }));
        target.dispatchEvent(new Event('change', { bubbles: true }));
    }

    dropdown.addEventListener('mousedown', (e) => {
        const btn = e.target.closest('.pa-hier-opt');
        if (!btn) return;
        e.preventDefault();
        selectItem(Number(btn.getAttribute('data-opt-idx')));
    });

    document.addEventListener('focusin', (e) => {
        if (getTierFromInput(e.target)) {
            renderDropdown(e.target, false);
        } else if (!dropdown.contains(e.target)) {
            hideDropdown();
        }
    });

    document.addEventListener('click', (e) => {
        if (getTierFromInput(e.target)) {
            renderDropdown(e.target, false);
        } else if (!dropdown.contains(e.target)) {
            hideDropdown();
        }
    });

    document.addEventListener('input', (e) => {
        if (e.target === activeInput && getTierFromInput(e.target)) {
            renderDropdown(e.target, true);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (getTierFromInput(e.target) && (e.key === 'Backspace' || e.key === 'Delete')) {
            e.target.dataset.paSkipAutoPick = '1';
        }
        if (!activeInput || dropdown.classList.contains('d-none')) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (activeItems.length > 0) {
                highlightedIndex = (highlightedIndex + 1) % activeItems.length;
                dropdown.querySelectorAll('.pa-hier-opt').forEach((b, i) => b.classList.toggle('active', i === highlightedIndex));
                dropdown.querySelectorAll('.pa-hier-opt')[highlightedIndex]?.scrollIntoView({ block: 'nearest' });
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (activeItems.length > 0) {
                highlightedIndex = (highlightedIndex - 1 + activeItems.length) % activeItems.length;
                dropdown.querySelectorAll('.pa-hier-opt').forEach((b, i) => b.classList.toggle('active', i === highlightedIndex));
                dropdown.querySelectorAll('.pa-hier-opt')[highlightedIndex]?.scrollIntoView({ block: 'nearest' });
            }
        } else if ((e.key === 'Enter' || e.key === 'Tab') && (highlightedIndex >= 0 || activeItems.length === 1)) {
            if (e.key === 'Enter') e.preventDefault();
            selectItem(highlightedIndex >= 0 ? highlightedIndex : 0);
        } else if (e.key === 'Escape') {
            hideDropdown();
        }
    }, true);

    window.addEventListener('scroll', () => {
        if (activeInput && !dropdown.classList.contains('d-none')) {
            positionDropdown(activeInput);
        }
    }, true);
}
