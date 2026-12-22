function openViewAccountModal(acc) {
    if (!acc) return;
    document.getElementById('view_account_name').innerText = acc.name || '-';
    const badge = document.getElementById('view_account_type');
    badge.innerText = (acc.account_type || 'cash').toUpperCase();
    badge.className = 'badge ' + (acc.account_type === 'bank' ? 'bg-primary' : 'bg-warning text-dark');
    document.getElementById('view_account_no').innerText = acc.account_number || 'Internal Drawer';
    const balEl = document.getElementById('view_account_balance');
    const bal = parseFloat(acc.balance || 0);
    balEl.innerText = '₹' + bal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    balEl.className = 'fw-bold fs-5 ' + (bal >= 0 ? 'text-success' : 'text-danger');
    document.getElementById('view_account_concern').innerText = acc.concern_name || 'Active Concern';

    const modal = new bootstrap.Modal(document.getElementById('modalViewAccount'));
    modal.show();
}

function openEditAccountModal(acc) {
    if (!acc) return;
    document.getElementById('edit_account_id').value = acc.id || '';
    document.getElementById('edit_account_name').value = acc.name || '';
    document.getElementById('edit_account_type').value = acc.account_type || 'cash';
    document.getElementById('edit_account_number').value = acc.account_number || '';

    const modal = new bootstrap.Modal(document.getElementById('modalEditAccount'));
    modal.show();
}

function openTopExpenseModal() {
    const modalEl = document.getElementById('modalAddExpense');
    if (!modalEl) return;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

document.addEventListener('DOMContentLoaded', function() {
    // 1. Tab restoration via URL query param (?tab=shift)
    const urlParams = new URLSearchParams(window.location.search);
    const activeTabParam = urlParams.get('tab');
    if (activeTabParam === 'shift') {
        const btn = document.getElementById('tab-shift-btn');
        if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
    }

    const coinConcernSelector = document.getElementById('modal_concern_id');
    if (coinConcernSelector) {
        coinConcernSelector.addEventListener('change', function() {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', 'shift');
            url.searchParams.set('coin_concern_id', this.value);
            url.searchParams.set('open_shift', '1');
            window.location.assign(url.toString());
        });
    }

    if (urlParams.get('open_shift') === '1') {
        urlParams.delete('open_shift');
        const query = urlParams.toString();
        window.history.replaceState(
            null,
            '',
            window.location.pathname + (query ? '?' + query : '') + window.location.hash
        );
        const openShiftModal = document.getElementById('modalOpenShift');
        if (openShiftModal) bootstrap.Modal.getOrCreateInstance(openShiftModal).show();
    }

    const manageCoinDenominationsModal = document.getElementById('modalManageCoinDenominations');
    let returnToShiftModal = null;
    if (manageCoinDenominationsModal) {
        document.querySelectorAll('[data-bs-target="#modalManageCoinDenominations"]').forEach(button => {
            button.addEventListener('click', function(event) {
                event.preventDefault();
                event.stopPropagation();
                const parentModal = this.closest('.modal');
                if (!parentModal) {
                    bootstrap.Modal.getOrCreateInstance(manageCoinDenominationsModal).show();
                    return;
                }

                returnToShiftModal = parentModal;
                parentModal.addEventListener('hidden.bs.modal', function() {
                    bootstrap.Modal.getOrCreateInstance(manageCoinDenominationsModal).show();
                }, { once: true });
                bootstrap.Modal.getOrCreateInstance(parentModal).hide();
            });
        });
        manageCoinDenominationsModal.addEventListener('hidden.bs.modal', function() {
            if (returnToShiftModal) {
                bootstrap.Modal.getOrCreateInstance(returnToShiftModal).show();
                returnToShiftModal = null;
            }
        });
    }

    // 2. Open Cashier Shift Register Real-Time Calculator
    const startingFloatInput = document.getElementById('starting_float');
    const denomInputs = document.querySelectorAll('.denom-input');
    const denomTotalBadge = document.getElementById('denomTotalBadge');
    const matchText = document.getElementById('matchText');
    const matchBadge = document.getElementById('matchBadge');
    const matchStatusBox = document.getElementById('matchStatusBox');
    const btnToggleLock = document.getElementById('btnToggleLock');
    const lockText = document.getElementById('lockText');
    const isFloatModified = document.getElementById('is_float_modified');

    function calculateDenomTotal() {
        let total = 0;
        denomInputs.forEach(input => {
            const count = parseFloat(input.value) || 0;
            const multiplier = parseFloat(input.getAttribute('data-value')) || 1;
            total += count * multiplier;
        });
        return total;
    }

    function updateFloatStatus() {
        if (!startingFloatInput) return;

        const startingFloat = parseFloat(startingFloatInput.value) || 0;
        const denomTotal = calculateDenomTotal();

        // Update badge text
        if (denomTotalBadge) {
            denomTotalBadge.textContent = 'Denom Total: ₹' + denomTotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        const variance = denomTotal - startingFloat;
        const mismatchRow = document.getElementById('mismatchReasonRow');
        const reasonInput = document.getElementById('variance_reason');
        const reasonError = document.getElementById('variance_reason_error');
        const labelStart = document.getElementById('label_starting_float');
        const labelDenom = document.getElementById('label_denom_total');

        if (labelStart) labelStart.textContent = startingFloat.toLocaleString('en-IN', { minimumFractionDigits: 2 });
        if (labelDenom) labelDenom.textContent = denomTotal.toLocaleString('en-IN', { minimumFractionDigits: 2 });

        if (Math.abs(variance) < 0.01) {
            // Exact Match
            if (matchText) {
                matchText.className = 'fw-bold text-success d-flex align-items-center gap-1';
                matchText.innerHTML = '<i class="bi bi-check-circle-fill"></i> <span>₹0.00 (Exact Match)</span>';
            }
            if (matchBadge) {
                matchBadge.textContent = 'Matched';
                matchBadge.style.background = '#dcfce7';
                matchBadge.style.color = '#15803d';
            }
            if (mismatchRow) mismatchRow.classList.add('d-none');
            if (reasonInput) {
                reasonInput.required = false;
                reasonInput.classList.remove('is-invalid');
            }
            if (reasonError) reasonError.classList.add('d-none');
        } else {
            // Variance / Mismatch
            const varFormatted = (variance > 0 ? '+' : '') + '₹' + variance.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (matchText) {
                matchText.className = 'fw-bold text-danger d-flex align-items-center gap-1';
                matchText.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> <span>Variance: ' + varFormatted + '</span>';
            }
            if (matchBadge) {
                matchBadge.textContent = 'Mismatch';
                matchBadge.style.background = '#fee2e2';
                matchBadge.style.color = '#b91c1c';
            }
            if (mismatchRow) mismatchRow.classList.remove('d-none');
            if (reasonInput) reasonInput.required = true;
        }
    }

    // Attach listeners
    denomInputs.forEach(input => {
        input.addEventListener('input', function() {
            updateFloatStatus();
        });
    });

    const concernLastClosedFloats = (window.CASH_FLOW_CONFIG ? window.CASH_FLOW_CONFIG.concernLastClosedFloats : {});
    const modalConcernSelect = document.getElementById('modal_concern_id');
    const openShiftPrevInfo = document.getElementById('openShiftPrevInfo');

    if (modalConcernSelect && startingFloatInput) {
        modalConcernSelect.addEventListener('change', function() {
            const cid = String(this.value || '');
            const hasPrev = Object.prototype.hasOwnProperty.call(concernLastClosedFloats, cid);
            const closingVal = hasPrev ? Number(concernLastClosedFloats[cid] || 0) : 0;
            startingFloatInput.value = closingVal.toFixed(2);
            if (openShiftPrevInfo) {
                openShiftPrevInfo.innerHTML = 'Current available petty cash: <strong>₹' + closingVal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</strong>. Starting cash float is locked to this amount.';
            }
            updateFloatStatus();
        });
    }

    // Form submit validation for mismatch reason + double-click guard
    const startShiftForm = document.querySelector('form[action*="/m/cash_flow/shift/open"]');
    if (startShiftForm) {
        startShiftForm.addEventListener('submit', function(e) {
            if (startShiftForm.dataset.submitting === '1') {
                e.preventDefault();
                return false;
            }
            const startingFloat = parseFloat(startingFloatInput ? startingFloatInput.value : 0) || 0;
            const denomTotal = calculateDenomTotal();
            const variance = denomTotal - startingFloat;
            const reasonInput = document.getElementById('variance_reason');
            const errorDiv = document.getElementById('variance_reason_error');

            if (Math.abs(variance) >= 0.01) {
                if (!reasonInput || !reasonInput.value.trim()) {
                    e.preventDefault();
                    if (errorDiv) errorDiv.classList.remove('d-none');
                    if (reasonInput) {
                        reasonInput.focus();
                        reasonInput.classList.add('is-invalid');
                    }
                    return false;
                }
            }
            if (errorDiv) errorDiv.classList.add('d-none');
            if (reasonInput) reasonInput.classList.remove('is-invalid');
            startShiftForm.dataset.submitting = '1';
            const submitBtn = startShiftForm.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
        });
    }

    const reasonInputElem = document.getElementById('variance_reason');
    if (reasonInputElem) {
        reasonInputElem.addEventListener('input', function() {
            const errorDiv = document.getElementById('variance_reason_error');
            if (this.value.trim()) {
                this.classList.remove('is-invalid');
                if (errorDiv) errorDiv.classList.add('d-none');
            }
        });
    }

    const closingFloatInput = document.getElementById('closing_float');
    const closeDenomInputs = document.querySelectorAll('.close-denom-input');
    const closeDenomTotalBadge = document.getElementById('closeDenomTotalBadge');
    const closeExpectedFloat = closingFloatInput ? parseFloat(closingFloatInput.dataset.expectedFloat) || 0 : 0;
    const closingMismatchReason = document.getElementById('closing_variance_reason');
    const closingMismatchReasonError = document.getElementById('closing_variance_reason_error');

    function updateClosingFloatStatus(denomTotal) {
        if (!closingFloatInput) return;

        const countedFloat = typeof denomTotal === 'number' ? denomTotal : 0;
        const variance = countedFloat - closeExpectedFloat;
        const mismatchRow = document.getElementById('closingMismatchReasonRow');
        const matchText = document.getElementById('closeMatchText');
        const matchBadge = document.getElementById('closeMatchBadge');
        const labelCloseDenom = document.getElementById('label_close_denom_total');

        if (labelCloseDenom) {
            labelCloseDenom.textContent = countedFloat.toLocaleString('en-IN', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        if (Math.abs(variance) < 0.01) {
            if (matchText) {
                matchText.className = 'fw-bold text-success d-flex align-items-center gap-1';
                matchText.innerHTML = '<i class="bi bi-check-circle-fill"></i> <span>₹0.00 (Exact Match)</span>';
            }
            if (matchBadge) {
                matchBadge.textContent = 'Matched';
                matchBadge.style.background = '#dcfce7';
                matchBadge.style.color = '#15803d';
            }
            if (mismatchRow) mismatchRow.classList.add('d-none');
            if (closingMismatchReason) {
                closingMismatchReason.required = false;
                closingMismatchReason.classList.remove('is-invalid');
            }
            if (closingMismatchReasonError) closingMismatchReasonError.classList.add('d-none');
            return;
        }

        const varianceText = (variance > 0 ? '+' : '') + '₹' + variance.toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        if (matchText) {
            matchText.className = 'fw-bold text-danger d-flex align-items-center gap-1';
            matchText.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> <span>Variance: ' + varianceText + '</span>';
        }
        if (matchBadge) {
            matchBadge.textContent = 'Mismatch';
            matchBadge.style.background = '#fee2e2';
            matchBadge.style.color = '#b91c1c';
        }
        if (mismatchRow) mismatchRow.classList.remove('d-none');
        if (closingMismatchReason) closingMismatchReason.required = true;
    }

    function updateClosingDenominationTotal() {
        let total = 0;

        closeDenomInputs.forEach(input => {
            const rawCount = input.value.trim();
            const count = parseFloat(rawCount) || 0;
            const value = parseFloat(input.dataset.value) || 1;
            total += count * value;
        });

        if (closeDenomTotalBadge) {
            closeDenomTotalBadge.textContent = 'Denom Total: ₹' + total.toLocaleString('en-IN', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        if (closingFloatInput) {
            closingFloatInput.readOnly = true;
            closingFloatInput.value = closeExpectedFloat.toFixed(2);
        }
        updateClosingFloatStatus(total);
        return total;
    }

    closeDenomInputs.forEach(input => {
        input.addEventListener('input', updateClosingDenominationTotal);
    });
    if (closingMismatchReason) {
        closingMismatchReason.addEventListener('input', function() {
            if (this.value.trim()) {
                this.classList.remove('is-invalid');
                if (closingMismatchReasonError) closingMismatchReasonError.classList.add('d-none');
            }
        });
    }

    const closeShiftForm = document.querySelector('form[action*="/m/cash_flow/shift/close"]');
    if (closeShiftForm) {
        closeShiftForm.addEventListener('submit', function(e) {
            if (closeShiftForm.dataset.submitting === '1') {
                e.preventDefault();
                return false;
            }
            const denomTotal = updateClosingDenominationTotal();
            if (Math.abs(denomTotal - closeExpectedFloat) >= 0.01
                && (!closingMismatchReason || !closingMismatchReason.value.trim())) {
                e.preventDefault();
                if (closingMismatchReasonError) closingMismatchReasonError.classList.remove('d-none');
                if (closingMismatchReason) {
                    closingMismatchReason.focus();
                    closingMismatchReason.classList.add('is-invalid');
                }
                return false;
            }
            closeShiftForm.dataset.submitting = '1';
            const submitBtn = closeShiftForm.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
        });
    }

    // Initialize on load
    updateFloatStatus();
    updateClosingDenominationTotal();
});
