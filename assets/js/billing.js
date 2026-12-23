document.addEventListener('DOMContentLoaded', function() {
    const posEditData = (window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.posEditData : null);
    const isEditingPosInvoice = Boolean(posEditData);
    let initialEditSnapshot = null;
    let cart = []; // Cart items array
    let currentPaymentMethod = posEditData ? posEditData.payment_method : 'cash';

    const qrInput = document.getElementById('pos_qr_input');
    const btnAddQr = document.getElementById('btn_add_qr');
    const cartTableBody = document.getElementById('cart_table_body');
    const cartEmptyState = document.getElementById('cart_empty_state');
    const cartItemsJson = document.getElementById('cart_items_json');
    const btnCompleteSale = document.getElementById('btn_complete_sale');
    const checkoutHelperHint = document.getElementById('checkout_helper_hint');
    const posInlineError = document.getElementById('pos_inline_error');
    const inputPaymentMethod = document.getElementById('input_payment_method');
    const onlineClassificationWrap = document.getElementById('online_classification_wrap');
    const toggleOnline = document.getElementById('toggle_online');
    const gstTypeSelect = document.getElementById('gst_type');
    const gstPriceModeSelect = document.getElementById('gst_price_mode');

    // Display fields
    const displayItemsCount = document.getElementById('display_items_count');
    const displayTaxableSubtotal = document.getElementById('display_taxable_subtotal');
    const badgeGstIncl = document.getElementById('badge_gst_incl');
    const displayCgst = document.getElementById('display_cgst');
    const displaySgst = document.getElementById('display_sgst');
    const badgeDiscount = document.getElementById('badge_discount');
    const displaySavings = document.getElementById('display_savings');
    const displayNetPayable = document.getElementById('display_net_payable');
    const displayRoundOff = document.getElementById('display_round_off');
    const overallDiscountInput = document.getElementById('pos_overall_discount');
    const shippingAmountInput = document.getElementById('pos_shipping_amount');
    const paymentStatusSelect = document.getElementById('pos_payment_status');
    const advancePaymentSection = document.getElementById('advance_payment_section');
    const advancePaidInput = document.getElementById('advance_paid_amount');
    const pendingCodAmount = document.getElementById('pending_cod_amount');

    // Cash received fields
    const cashSection = document.getElementById('cash_received_section');
    const cashCustomerGave = document.getElementById('cash_customer_gave');
    const displayAmountDue = document.getElementById('display_amount_due');
    const displayChangeReturn = document.getElementById('display_change_return');
    const splitPaymentSection = document.getElementById('split_payment_section');
    const splitCashAmount = document.getElementById('split_cash_amount');
    const splitUpiAmount = document.getElementById('split_upi_amount');
    const splitTotalAmount = document.getElementById('split_total_amount');
    const splitBalanceStatus = document.getElementById('split_balance_status');
    const splitAutoBalance = document.getElementById('split_auto_balance');

    // Customer fields
    const custMobile = document.getElementById('cust_mobile');
    const custName = document.getElementById('cust_name');
    const custAddress = document.getElementById('cust_address');
    const custLookupDropdown = document.getElementById('cust_lookup_dropdown');
    const custHistoryBadge = document.getElementById('customer_history_badge');
    const custHistoryBadgeText = document.getElementById('customer_history_badge_text');
    const billingPartyType = document.getElementById('billing_party_type');
    const billingPartyButtons = document.getElementById('billing_party_buttons');
    const companyDetailsWrap = document.getElementById('company_details_wrap');
    const companyName = document.getElementById('company_name');
    const companyAddress = document.getElementById('company_address');
    const companyPhone = document.getElementById('company_phone');
    const companyEmail = document.getElementById('company_email');
    const companyGstin = document.getElementById('company_gstin');
    const directBillWrap = document.getElementById('direct_bill_wrap');
    const directBillCheckbox = document.getElementById('is_direct_bill');
    const customerContactFields = document.getElementById('customer_contact_fields');
    const posCouponsPanel = document.getElementById('pos_coupons_panel');
    const posScannerCard = document.getElementById('pos_scanner_card');
    const posBillingForm = document.getElementById('pos_billing_form');
    const posNetRoundMode = (window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.posNetRoundMode : 'ceil');

    function roundPosNetAmount(amount) {
        const exactAmount = Math.round((Number(amount) || 0) * 100) / 100;
        if (posNetRoundMode === 'round') return Math.round(exactAmount);
        if (posNetRoundMode === 'exact') return exactAmount;
        return Math.ceil(exactAmount);
    }

    function formatPosNetAmount(amount) {
        return amount.toLocaleString('en-IN', {
            minimumFractionDigits: posNetRoundMode === 'exact' ? 2 : 0,
            maximumFractionDigits: posNetRoundMode === 'exact' ? 2 : 0
        });
    }

    function setFieldValidation(input, errorElement, message, isValid) {
        input.classList.toggle('is-invalid', !isValid);
        input.setAttribute('aria-invalid', String(!isValid));
        errorElement.textContent = message;
    }

    function validateCompanyPhone(showError = true) {
        const isValid = /^[6-9][0-9]{9}$/.test(companyPhone.value.trim());
        if (showError) {
            setFieldValidation(
                companyPhone,
                document.getElementById('company_phone_error'),
                'Enter a valid 10-digit phone number.',
                isValid
            );
        }
        return isValid;
    }

    function validateCompanyEmail(showError = true) {
        const isValid = companyEmail.value.trim() === '' || companyEmail.checkValidity();
        if (showError) {
            setFieldValidation(
                companyEmail,
                document.getElementById('company_email_error'),
                'Enter a valid email address.',
                isValid
            );
        }
        return isValid;
    }

    function showPosInlineError(message, focusElement = null) {
        if (posInlineError) {
            posInlineError.textContent = message;
            posInlineError.classList.remove('d-none');
            posInlineError.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        if (focusElement) {
            focusElement.focus();
        }
    }

    function clearPosInlineError() {
        if (posInlineError) {
            posInlineError.textContent = '';
            posInlineError.classList.add('d-none');
        }
    }

    function updateCompanyDetailsAvailability() {
        const enabled = billingPartyType.value === 'company';
        companyDetailsWrap.querySelectorAll('input').forEach(input => {
            input.disabled = !enabled;
        });
        companyName.required = enabled;
        companyPhone.required = enabled;
    }

    function clearCompanyDetails() {
        [companyName, companyAddress, companyPhone, companyEmail, companyGstin].forEach(input => {
            input.value = '';
        });
    }

    function updateCustomerBadge(orderCount) {
        if (!custHistoryBadge || !custHistoryBadgeText) return;
        const count = parseInt(orderCount, 10) || 0;
        const orderLabel = count === 1 ? '1 previous order' : `${count} previous orders`;
        custHistoryBadgeText.textContent = `Saved - ${orderLabel}`;
        custHistoryBadge.classList.remove('d-none');
    }

    function clearCustomerBadge() {
        if (!custHistoryBadge) return;
        custHistoryBadge.classList.add('d-none');
    }

    function hideCustomerDropdown() {
        if (!custLookupDropdown) return;
        custLookupDropdown.innerHTML = '';
        custLookupDropdown.classList.add('d-none');
    }

    function updateBillingPartyFields() {
        const isCompany = billingPartyType && billingPartyType.value === 'company';
        const customerChannelWrap = document.getElementById('customer_channel_wrap');
        billingPartyButtons.querySelectorAll('[data-billing-party]').forEach(button => {
            const isActive = button.dataset.billingParty === billingPartyType.value;
            button.classList.toggle('active', isActive);
            button.classList.toggle('btn-primary', isActive);
            button.classList.toggle('btn-outline-primary', !isActive);
        });
        customerChannelWrap.classList.toggle('d-none', isCompany);
        companyDetailsWrap.classList.toggle('d-none', !isCompany);
        directBillWrap.classList.toggle('d-none', !isCompany);
        customerContactFields.classList.toggle('d-none', isCompany);
        const customerAddressWrap = document.getElementById('customer_address_field_wrap');
        if (customerAddressWrap) {
            customerAddressWrap.classList.toggle('d-none', isCompany);
        }
        if (custAddress) {
            custAddress.disabled = isCompany;
        }
        posCouponsPanel.classList.toggle('d-none', isCompany);
        posScannerCard.classList.remove('d-none');

        updateCompanyDetailsAvailability();
        customerContactFields.querySelectorAll('input').forEach(input => {
            input.disabled = isCompany;
        });

        clearCustomerBadge();
        hideCustomerDropdown();

        if (isCompany) {
            const channelSelect = document.getElementById('pos_customer_channel');
            const directChannel = channelSelect && Array.from(channelSelect.options).find(option => option.value === 'direct');
            if (channelSelect && directChannel && channelSelect.value !== 'direct') {
                channelSelect.value = 'direct';
                channelSelect.dispatchEvent(new Event('change'));
                document.getElementById('customerChannelDropdownBtn').textContent = directChannel.textContent.trim();
            }
            document.getElementById('pos_coupon_select').value = '';
            document.getElementById('coupon_mode_direct').checked = true;
            document.getElementById('coupon_mode_product').checked = false;
            document.getElementById('applied_coupon_id').value = '';
            document.getElementById('applied_coupon_mode').value = 'DIRECT';
            const couponFeedback = document.getElementById('pos_coupon_feedback');
            couponFeedback.classList.add('d-none');
            couponFeedback.textContent = '';
            cart.forEach(item => {
                delete item.use_coupon;
            });
            if (typeof window.renderCart === 'function') {
                window.renderCart();
            } else {
                calculateCartTotals();
            }
        } else {
            directBillCheckbox.checked = false;
            custMobile.value = '';
            custName.value = '';
            custAddress.value = '';
            clearCompanyDetails();
            updateCompanyDetailsAvailability();
        }
    }

    billingPartyType.addEventListener('change', updateBillingPartyFields);
    billingPartyButtons.querySelectorAll('[data-billing-party]').forEach(button => {
        button.addEventListener('click', function() {
            billingPartyType.value = this.dataset.billingParty;
            billingPartyType.dispatchEvent(new Event('change'));
        });
    });
    if (billingPartyType) updateBillingPartyFields();

    if (companyGstin) {
        companyGstin.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });
    }

    companyPhone.addEventListener('input', function() {
        this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
        validateCompanyPhone(true);
    });
    companyPhone.addEventListener('blur', function() {
        validateCompanyPhone(true);
    });
    companyEmail.addEventListener('input', function() {
        validateCompanyEmail(true);
    });
    companyEmail.addEventListener('blur', function() {
        validateCompanyEmail(true);
    });

    function getVariantCartQuantity(variantId, skipIndex = -1) {
        return cart.reduce((total, item, index) => {
            return index !== skipIndex && String(item.id) === String(variantId)
                ? total + (parseInt(item.qty, 10) || 0)
                : total;
        }, 0);
    }

    // 2. Mobile Number Auto-Lookup & Order History Suggestions
    function selectCustomer(cust) {
        if (!cust) return;
        if (custMobile) custMobile.value = cust.phone || '';
        if (custName) custName.value = cust.name || '';
        if (custAddress) custAddress.value = cust.address || cust.city || '';
        updateCustomerBadge(cust.order_count || 0);
        hideCustomerDropdown();
    }

    let customerLookupTimer = null;
    function performCustomerLookup(query, autoSelectExact = false) {
        const trimmed = (query || '').trim();
        if (trimmed.length < 3) {
            hideCustomerDropdown();
            clearCustomerBadge();
            return;
        }

        fetch((window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.customerLookupUrl : '/api/pos/customer-lookup?phone=') + encodeURIComponent(trimmed))
            .then(res => res.json())
            .then(async data => {
                if (data.found && data.customer) {
                    if (autoSelectExact || (trimmed.length === 10 && data.customer.phone === trimmed)) {
                        selectCustomer(data.customer);
                    } else {
                        renderCustomerDropdown(data.customers || [data.customer]);
                    }
                } else {
                    hideCustomerDropdown();
                    clearCustomerBadge();
                }
            })
            .catch(() => {
                hideCustomerDropdown();
            });
    }

    function renderCustomerDropdown(customers) {
        if (!custLookupDropdown || !customers || !customers.length) {
            hideCustomerDropdown();
            return;
        }

        custLookupDropdown.innerHTML = '';
        customers.forEach(c => {
            const item = document.createElement('div');
            item.className = 'cust-suggest-item p-2 rounded-2 border-bottom';
            item.style.cursor = 'pointer';
            item.style.transition = 'background 0.15s ease';
            const orders = parseInt(c.order_count, 10) || 0;
            const ordersText = orders === 1 ? '1 previous order' : `${orders} previous orders`;

            item.innerHTML = `
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark" style="font-size: 0.88rem;">${escapeHtml(c.name || 'Customer')}</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill" style="font-size: 0.72rem;">${escapeHtml(c.phone || '')}</span>
                </div>
                <div class="text-muted small text-truncate mt-0.5" style="font-size: 0.75rem;">${escapeHtml(c.address || c.city || 'No address on file')}</div>
                <div class="text-success small fw-semibold mt-1" style="font-size: 0.76rem;">
                    <i class="bi bi-bag-check me-1"></i>${ordersText}
                </div>
            `;

            item.addEventListener('mouseenter', () => item.style.backgroundColor = '#f1f5f9');
            item.addEventListener('mouseleave', () => item.style.backgroundColor = 'transparent');
            item.addEventListener('click', (e) => {
                e.preventDefault();
                selectCustomer(c);
            });

            custLookupDropdown.appendChild(item);
        });

        custLookupDropdown.classList.remove('d-none');
    }

    if (custMobile) {
        custMobile.addEventListener('input', function() {
            const phone = this.value.trim();
            clearTimeout(customerLookupTimer);
            if (phone.length < 3) {
                hideCustomerDropdown();
                clearCustomerBadge();
                return;
            }
            if (phone.length === 10) {
                performCustomerLookup(phone, true);
            } else {
                customerLookupTimer = setTimeout(() => {
                    performCustomerLookup(phone, false);
                }, 200);
            }
        });

        custMobile.addEventListener('focus', function() {
            const phone = this.value.trim();
            if (phone.length >= 3) {
                performCustomerLookup(phone, false);
            }
        });
    }

    // Close dropdown on outside click
    document.addEventListener('click', function(e) {
        if (custLookupDropdown && !custLookupDropdown.contains(e.target) && e.target !== custMobile) {
            hideCustomerDropdown();
        }
    });

    // Prevent Enter key in customer inputs from submitting the billing form or redirecting to old bill!
    if (posBillingForm) {
        posBillingForm.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                const tag = e.target ? e.target.tagName : '';
                const id = e.target ? e.target.id : '';
                if (tag === 'INPUT' && id !== 'qr_input' && e.target.type !== 'submit') {
                    e.preventDefault();
                    if (id === 'cust_mobile') {
                        const firstItem = custLookupDropdown ? custLookupDropdown.querySelector('.cust-suggest-item') : null;
                        if (firstItem && !custLookupDropdown.classList.contains('d-none')) {
                            firstItem.click();
                        } else if (custMobile.value.trim().length === 10) {
                            performCustomerLookup(custMobile.value.trim(), true);
                            if (custName && !custName.value.trim()) {
                                custName.focus();
                            } else if (qrInput) {
                                qrInput.focus();
                            }
                        } else if (custName) {
                            custName.focus();
                        }
                    } else if (id === 'cust_name' && custAddress) {
                        custAddress.focus();
                    } else if (id === 'cust_address' && qrInput) {
                        qrInput.focus();
                    }
                    return false;
                }
            }
        });
    }

    // Clear print_id from URL so subsequent refresh does not reload the old bill receipt modal
    if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        if (url.searchParams.has('print_id')) {
            url.searchParams.delete('print_id');
            window.history.replaceState({}, document.title, url.pathname + (url.search ? url.search : ''));
        }
    }

    // -----------------------------------------------------------------
    // SCANNER OPTIONS & HARDWARE CONFIGURATION
    // -----------------------------------------------------------------
    let scannerSettings = {
        mode: 'gun', // 'gun', 'manual'
        sound: true,
        qtyRule: 'auto', // 'auto', 'prompt'
        autoFocus: true
    };

    try {
        const saved = localStorage.getItem('invento_pos_scanner_settings');
        if (saved) {
            scannerSettings = Object.assign(scannerSettings, JSON.parse(saved));
            if (scannerSettings.mode === 'camera') scannerSettings.mode = 'gun';
        }
    } catch(e) {}

    function playPosBeep(type = 'success') {
        if (!scannerSettings.sound) return;
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            if (type === 'success') {
                osc.type = 'sine';
                osc.frequency.setValueAtTime(1400, ctx.currentTime);
                gain.gain.setValueAtTime(0.2, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.12);
                osc.start();
                osc.stop(ctx.currentTime + 0.12);
            } else {
                osc.type = 'sawtooth';
                osc.frequency.setValueAtTime(280, ctx.currentTime);
                gain.gain.setValueAtTime(0.25, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
                osc.start();
                osc.stop(ctx.currentTime + 0.25);
            }
        } catch(e) {}
    }

    function updateScannerUI() {
        const lblMode = document.getElementById('label_active_mode');
        const iconMode = document.getElementById('icon_active_mode');
        const activeIcon = document.getElementById('active_input_icon');

        if (scannerSettings.mode === 'manual') {
            if (lblMode) lblMode.textContent = 'Manual Typing';
            if (iconMode) iconMode.className = 'bi bi-keyboard text-secondary';
            if (activeIcon) activeIcon.className = 'bi bi-keyboard';
        } else {
            if (lblMode) lblMode.textContent = 'Barcode Gun';
            if (iconMode) iconMode.className = 'bi bi-upc text-primary';
            if (activeIcon) activeIcon.className = 'bi bi-qr-code';
        }

        const iconBeep = document.getElementById('icon_quick_beep');
        const lblBeep = document.getElementById('label_quick_beep');
        if (iconBeep && lblBeep) {
            if (scannerSettings.sound) {
                iconBeep.className = 'bi bi-volume-up-fill text-success';
                lblBeep.textContent = 'Beep ON';
                lblBeep.className = 'text-success fw-semibold';
            } else {
                iconBeep.className = 'bi bi-volume-mute-fill text-muted';
                lblBeep.textContent = 'Muted';
                lblBeep.className = 'text-muted fw-normal';
            }
        }

        const badgeQty = document.getElementById('badge_quick_qty');
        if (badgeQty) {
            badgeQty.textContent = (scannerSettings.qtyRule === 'prompt') ? 'Ask Qty' : '+1 / Scan';
            badgeQty.className = (scannerSettings.qtyRule === 'prompt') ? 'badge bg-warning text-dark border' : 'badge bg-light text-dark border';
        }

        const optSound = document.getElementById('opt_sound_enabled');
        if (optSound) optSound.checked = scannerSettings.sound;
        const optFocus = document.getElementById('opt_auto_focus');
        if (optFocus) optFocus.checked = scannerSettings.autoFocus;

        const qtyAuto = document.getElementById('qty_rule_auto');
        const qtyPrompt = document.getElementById('qty_rule_prompt');
        if (scannerSettings.qtyRule === 'prompt') {
            if (qtyPrompt) qtyPrompt.checked = true;
        } else {
            if (qtyAuto) qtyAuto.checked = true;
        }

        ['gun', 'manual'].forEach(k => {
            const card = document.getElementById('card_opt_' + k);
            if (card) {
                if ((k === 'gun' && scannerSettings.mode === 'gun') ||
                    (k === 'manual' && scannerSettings.mode === 'manual')) {
                    card.classList.add('active');
                } else {
                    card.classList.remove('active');
                }
            }
        });
    }

    function saveSettings() {
        try {
            localStorage.setItem('invento_pos_scanner_settings', JSON.stringify(scannerSettings));
        } catch(e) {}
    }

    window.selectScannerDevice = function(mode) {
        scannerSettings.mode = mode;
        saveSettings();
        updateScannerUI();
    };

    ['gun', 'manual'].forEach(k => {
        const card = document.getElementById('card_opt_' + k);
        if (card) {
            card.addEventListener('click', () => {
                selectScannerDevice(k === 'gun' ? 'gun' : 'manual');
            });
        }
    });

    const btnQuickToggleBeep = document.getElementById('btn_quick_toggle_beep');
    if (btnQuickToggleBeep) {
        btnQuickToggleBeep.addEventListener('click', function() {
            scannerSettings.sound = !scannerSettings.sound;
            playPosBeep('success');
            saveSettings();
            updateScannerUI();
        });
    }

    const btnQuickToggleQty = document.getElementById('btn_quick_toggle_qty');
    if (btnQuickToggleQty) {
        btnQuickToggleQty.addEventListener('click', function() {
            scannerSettings.qtyRule = (scannerSettings.qtyRule === 'prompt') ? 'auto' : 'prompt';
            saveSettings();
            updateScannerUI();
        });
    }

    const badgeModeClick = document.getElementById('badge_scanner_mode');
    const btnOpenOptions = document.getElementById('btnOpenScannerOptions');
    function showScannerOptionsModal() {
        const modalEl = document.getElementById('modalScannerOptions');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }
    if (badgeModeClick) badgeModeClick.addEventListener('click', showScannerOptionsModal);
    if (btnOpenOptions) btnOpenOptions.addEventListener('click', showScannerOptionsModal);

    const btnTestSound = document.getElementById('btnTestSound');
    if (btnTestSound) {
        btnTestSound.addEventListener('click', function() {
            const prev = scannerSettings.sound;
            scannerSettings.sound = true;
            playPosBeep('success');
            scannerSettings.sound = prev;
        });
    }

    const btnSaveOpts = document.getElementById('btnSaveScannerOptions');
    if (btnSaveOpts) {
        btnSaveOpts.addEventListener('click', function() {
            const optSound = document.getElementById('opt_sound_enabled');
            if (optSound) scannerSettings.sound = optSound.checked;
            const optFocus = document.getElementById('opt_auto_focus');
            if (optFocus) scannerSettings.autoFocus = optFocus.checked;
            const qtyPrompt = document.getElementById('qty_rule_prompt');
            if (qtyPrompt) scannerSettings.qtyRule = qtyPrompt.checked ? 'prompt' : 'auto';

            saveSettings();
            updateScannerUI();

            const modalEl = document.getElementById('modalScannerOptions');
            if (modalEl && window.bootstrap) {
                const inst = bootstrap.Modal.getInstance(modalEl);
                if (inst) inst.hide();
            }
        });
    }

    updateScannerUI();

    // 3. Scan & Add Product Function
    function addProductByQuery(query, fromCamera = false) {
        if (!query) return;
        query = query.trim();
        if (!query) return;

        const scannerStatus = document.getElementById('scanner_status_text');
        if (scannerStatus) scannerStatus.textContent = 'Searching item...';

        fetch((window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.variantLookupUrl : '/api/pos/variant-lookup?q=') + encodeURIComponent(query))
            .then(res => res.json())
            .then(async data => {
                if (data.success && data.variant) {
                    const v = data.variant;
                    if (cart.length > 0 && Number(cart[0].concern_id) !== Number(v.concern_id)) {
                        playPosBeep('error');
                        showPosInlineError('A POS bill can contain products from only one concern. Complete this bill before adding products from another concern.');
                        return;
                    }
                    const availableQty = Math.max(0, Math.floor(Number(v.available_qty) || 0));
                    if (availableQty <= 0) {
                        playPosBeep('error');
                        if (scannerStatus) scannerStatus.textContent = 'Out of stock.';
                        showPosInlineError('No available stock for this product.');
                        return;
                    }
                    if (v.gst_pct === null || !Number.isFinite(Number(v.gst_pct))) {
                        showPosInlineError('Set and verify this product\'s GST rate in the catalog before billing it.');
                        return;
                    }
                    let qtyToAdd = 1;
                    if (scannerSettings.qtyRule === 'prompt') {
                        qtyToAdd = 1;
                        showPosInlineError('Quantity prompt mode is disabled. The scanned item was added with quantity 1.');
                    }

                    const currentQty = getVariantCartQuantity(v.id);
                    const isComplementary = Boolean(v.is_complementary);
                    if (currentQty + qtyToAdd > availableQty) {
                        const remainingQty = Math.max(0, availableQty - currentQty);
                        playPosBeep('error');
                        if (scannerStatus) {
                            scannerStatus.textContent = remainingQty > 0
                                ? 'Only ' + remainingQty + ' more available.'
                                : 'Available stock already in cart.';
                        }
                        showPosInlineError('Available stock: ' + availableQty + '. Already in cart: ' + currentQty + '. You can add only ' + remainingQty + ' more.');
                        return;
                    }

                    let chosenComplementaryMode = isComplementary ? await promptComplementaryChoice(v) : null;
                    if (isComplementary && !chosenComplementaryMode) {
                        qrInput.value = '';
                        if (scannerStatus) scannerStatus.textContent = 'Cancelled complementary item.';
                        if (scannerSettings.autoFocus && !fromCamera) qrInput.focus();
                        return;
                    }
                    const treatAsFreeComplementary = isComplementary && chosenComplementaryMode === 'free';
                    const existingIndex = cart.findIndex(item =>
                        String(item.id) === String(v.id)
                        && !item.batch_id
                        && (!isComplementary || (item.complementary_mode || (item.is_complementary ? 'free' : 'billed')) === chosenComplementaryMode)
                    );
                    if (existingIndex > -1) {
                        cart[existingIndex].qty += qtyToAdd;
                        cart[existingIndex].available_qty = availableQty;
                        if (!Array.isArray(cart[existingIndex].scanned_codes)) {
                            cart[existingIndex].scanned_codes = [];
                        }
                        const normScanCode = formatPosVariantScanCode(query, v.id, v.product_code);
                        if (normScanCode && !cart[existingIndex].scanned_codes.includes(normScanCode)) {
                            cart[existingIndex].scanned_codes.push(normScanCode);
                        }
                    } else {
                        const normScanCode = formatPosVariantScanCode(query, v.id, v.product_code);
                        cart.push({
                            id: v.id,
                            concern_id: Number(v.concern_id),
                            name: v.name,
                            product_code: v.product_code,
                            scanned_codes: normScanCode ? [normScanCode] : [],
                            size: v.size,
                            price: Number(v.price),
                            is_complementary: treatAsFreeComplementary,
                            is_complementary_product: isComplementary,
                            complementary_mode: isComplementary ? chosenComplementaryMode : null,
                            mrp: v.mrp,
                            gst_pct: Number(v.gst_pct),
                            discount: 0.00,
                            qty: qtyToAdd,
                            available_qty: availableQty
                        });
                    }
                    if (getSelectedCouponMode() === 'PRODUCT_BUY') {
                        setCouponProduct(existingIndex > -1 ? existingIndex : cart.length - 1);
                    }

                    playPosBeep('success');

                    if (fromCamera) {
                        logCameraScanChip(v, true);
                    }

                    if (scannerStatus) {
                        scannerStatus.textContent = 'Added: ' + v.name + ' (+' + qtyToAdd + ')';
                        setTimeout(() => { scannerStatus.textContent = 'Ready for next scan...'; }, 2000);
                    }

                    qrInput.value = '';
                    renderCart();

                    if (scannerSettings.autoFocus && !fromCamera) {
                        qrInput.focus();
                    }
                } else {
                    playPosBeep('error');
                    if (fromCamera) {
                        logCameraScanChip(null, false);
                        if (camStatusDisplay) {
                            camStatusDisplay.innerHTML = '<span class="text-danger fw-bold"><i class="bi bi-x-circle"></i> Not found: ' + query + '</span>';
                        }
                    } else {
                        showPosInlineError(data.message || 'Product not found in this concern catalog.');
                    }
                    if (scannerStatus) scannerStatus.textContent = 'Item not found.';
                    if (scannerSettings.autoFocus && !fromCamera) {
                        qrInput.focus();
                    }
                }
            })
            .catch(err => {
                playPosBeep('error');
                const message = err && err.message ? err.message : String(err);
                if (fromCamera) {
                    if (camStatusDisplay) camStatusDisplay.textContent = 'Could not add scanned product: ' + message;
                } else {
                    showPosInlineError('Could not add scanned product: ' + message);
                }
                if (scannerStatus) scannerStatus.textContent = message;
            });
    }

    function promptComplementaryChoice(variant) {
        return new Promise(resolve => {
            const modalEl = document.getElementById('complementaryChoiceModal');
            if (!modalEl || typeof bootstrap === 'undefined') {
                resolve('free');
                return;
            }
            const actualPrice = Number(variant.price || 0).toFixed(2);
            document.getElementById('compChoiceProductName').textContent = variant.name || 'Complementary Product';
            document.getElementById('compChoiceProductMeta').textContent = `Code: ${variant.product_code || '-'} • Size: ${variant.size || '-'}`;
            document.getElementById('compChoiceActualPrice').textContent = '₹' + actualPrice;
            document.getElementById('compChoiceBilledBtnPrice').textContent = '₹' + actualPrice;

            const freeBtn = document.getElementById('btnComplementaryFree');
            const billedBtn = document.getElementById('btnComplementaryBilled');
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            let settled = false;

            const cleanup = () => {
                freeBtn.removeEventListener('click', onFree);
                billedBtn.removeEventListener('click', onBilled);
                modalEl.removeEventListener('hidden.bs.modal', onHidden);
            };
            const finish = (choice) => {
                if (settled) return;
                settled = true;
                cleanup();
                resolve(choice);
            };
            const onFree = () => { modal.hide(); finish('free'); };
            const onBilled = () => { modal.hide(); finish('billed'); };
            const onHidden = () => { finish(null); };

            freeBtn.addEventListener('click', onFree);
            billedBtn.addEventListener('click', onBilled);
            modalEl.addEventListener('hidden.bs.modal', onHidden);
            modal.show();
        });
    }

    // QR Input Submit triggers
    if (btnAddQr && qrInput) {
        btnAddQr.addEventListener('click', () => addProductByQuery(qrInput.value));
        qrInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addProductByQuery(this.value);
            }
        });
    }

    // 4. Render Cart Function
    const canEditBilledPrice = Boolean(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.canEditBilledPrice);

    function formatPosVariantScanCode(rawCode, variantId, productCode) {
        const s = String(rawCode ?? '').trim();
        const pc = String(productCode ?? '').trim();
        if (s !== '' && !/^\d+$/.test(s)) {
            return s;
        }
        if (pc !== '' && !/^\d+$/.test(pc)) {
            return pc;
        }
        const num = /^\d+$/.test(s) ? parseInt(s, 10) : (parseInt(variantId, 10) || 0);
        if (num > 0) {
            return 'GRMV' + (num < 1000 ? String(num).padStart(3, '0') : String(num));
        }
        return s || pc;
    }

    function calculateLineAmounts(item) {
        const gstType = gstTypeSelect ? gstTypeSelect.value : 'both';
        const priceMode = gstPriceModeSelect ? gstPriceModeSelect.value : 'include';
        const gstRate = gstType === 'exempt' ? 0 : (parseFloat(item.gst_pct) || 0);
        const unitPrice = item.is_complementary
            ? (parseFloat(item.price) || 0)
            : (item.custom_unit_price !== undefined && item.custom_unit_price !== null
                ? (parseFloat(item.custom_unit_price) || 0)
                : (parseFloat(item.price) || 0));
        const qty = Math.max(1, parseInt(item.qty, 10) || 1);
        const grossAmount = Math.round(unitPrice * qty * 100) / 100;
        const discount = Math.min(grossAmount, Math.max(0, parseFloat(item.discount) || 0));
        const discountedAmount = Math.round(Math.max(0, grossAmount - discount) * 100) / 100;

        if (item.is_complementary) {
            const baseUnitPrice = (priceMode === 'include' && gstRate > 0)
                ? Math.round((unitPrice / (1 + gstRate / 100)) * 100) / 100
                : Math.round(unitPrice * 100) / 100;
            return {
                baseUnitPrice,
                taxableAmount: 0,
                gstAmount: 0,
                discount: 0,
                billedAmount: 0,
                gstRate
            };
        }

        if (priceMode === 'include' && gstRate > 0) {
            const baseUnitPrice = Math.round((unitPrice / (1 + gstRate / 100)) * 100) / 100;
            const taxableAmount = Math.round((discountedAmount / (1 + gstRate / 100)) * 100) / 100;
            const gstAmount = Math.round((discountedAmount - taxableAmount) * 100) / 100;
            return { baseUnitPrice, taxableAmount, gstAmount, discount, billedAmount: discountedAmount, gstRate };
        }

        const taxableAmount = discountedAmount;
        const gstAmount = Math.round((taxableAmount * gstRate / 100) * 100) / 100;
        return {
            baseUnitPrice: Math.round(unitPrice * 100) / 100,
            taxableAmount,
            gstAmount,
            discount,
            billedAmount: Math.round((taxableAmount + gstAmount) * 100) / 100,
            gstRate
        };
    }

    function maxQuantityForCartLine(index) {
        const item = cart[index];
        const otherVariantQty = getVariantCartQuantity(item.id, index);
        const stockLimit = Math.max(0, Math.floor(Number(item.available_qty) - otherVariantQty));
        return item.batch_id
            ? Math.min(stockLimit, Math.floor(Number(item.batch_remaining_qty) || 0))
            : stockLimit;
    }

    window.renderCart = function() {
        if (!cartTableBody) return;

        cartTableBody.innerHTML = '';
        if (cart.length > 0 && getSelectedCouponMode() === 'PRODUCT_BUY' && document.getElementById('pos_coupon_select')?.value) {
            ensureCouponProductSelection();
        }

        if (cart.length === 0) {
            cartEmptyState.classList.remove('d-none');
            btnCompleteSale.style.background = '#94a3b8';
            btnCompleteSale.style.color = '#ffffff';
            btnCompleteSale.style.cursor = 'not-allowed';
            btnCompleteSale.style.boxShadow = 'none';
            if (checkoutHelperHint) {
                checkoutHelperHint.innerHTML = '<span class="text-secondary"><i class="bi bi-info-circle me-1"></i> Scan or enter a product above to begin billing.</span>';
            }
        } else {
            cartEmptyState.classList.add('d-none');
            btnCompleteSale.style.background = 'var(--primary)';
            btnCompleteSale.style.color = '#ffffff';
            btnCompleteSale.style.cursor = 'pointer';
            btnCompleteSale.style.boxShadow = '0 4px 6px -1px rgba(79, 70, 229, 0.2), 0 2px 4px -2px rgba(79, 70, 229, 0.2)';
            if (checkoutHelperHint) {
                checkoutHelperHint.innerHTML = '<span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i> Ready to checkout. Click Complete Sale to continue.</span>';
            }

            cart.forEach((item, index) => {
                const tr = document.createElement('tr');
                const line = calculateLineAmounts(item);
                const qty = Math.max(1, parseInt(item.qty, 10) || 1);
                const discount = parseFloat(item.discount) || 0;
                const qtyMax = maxQuantityForCartLine(index);
                const scannedCodes = Array.isArray(item.scanned_codes) ? item.scanned_codes : [];
                const isCouponProduct = item.use_coupon
                    && getSelectedCouponMode() === 'PRODUCT_BUY'
                    && Boolean(document.getElementById('pos_coupon_select')?.value);
                tr.dataset.index = index;

                tr.innerHTML = `
                    <td class="text-muted fw-bold">${index + 1}</td>
                    <td>
                        <strong class="text-dark d-block">${escapeHtml(item.name)}${isCouponProduct ? ' <span class="badge bg-success-subtle text-success border border-success-subtle">Coupon product</span>' : ''}</strong>
                        <small class="text-muted font-monospace">Size: ${escapeHtml(item.size)}${item.is_complementary ? ' &bull; Complimentary (Free)' : (item.is_complementary_product ? ' &bull; Complimentary (Billed)' : '')}${item.batch_no ? ' &bull; Batch: ' + escapeHtml(item.batch_no) : ''}</small>
                        ${scannedCodes.length ? `<small class="text-primary d-block font-monospace">Scanned code: ${escapeHtml(scannedCodes.join(', '))}</small>` : ''}
                        <div class="form-check form-check-inline mt-1 coupon-item-toggle ${getSelectedCouponMode() === 'PRODUCT_BUY' && document.getElementById('pos_coupon_select')?.value ? '' : 'd-none'}">
                            <input class="form-check-input item-use-coupon-cb" type="radio" name="coupon_product_line" id="use_coupon_cb_${index}" data-index="${index}" ${item.use_coupon ? 'checked' : ''}>
                            <label class="form-check-label small text-primary fw-semibold" for="use_coupon_cb_${index}">Apply coupon to this product</label>
                        </div>
                    </td>
                    <td>
                        <input type="number" min="1" max="${qtyMax}" step="1" class="form-control form-control-sm text-center font-monospace item-qty-input"
                               value="${qty}" data-index="${index}" aria-label="Quantity for ${escapeHtml(item.name)}" style="width: 100%; max-width: 40px; min-width: 0; font-size: 0.75rem; padding: 0.15rem 0.1rem;">
                    </td>
                    <td class="fw-bold font-monospace item-base-price" style="font-size: 0.72rem;">₹${line.baseUnitPrice.toFixed(2)}</td>
                    <td>
                        <span class="badge bg-light text-primary border">${line.gstRate}%</span>
                    </td>
                    <td>
                        <input type="number" min="0" step="1" class="form-control form-control-sm text-end font-monospace item-discount-input${(!canEditBilledPrice || item.is_complementary) ? ' bg-light text-muted' : ''}" 
                               value="${discount.toFixed(0)}" data-index="${index}" aria-label="Discount for ${escapeHtml(item.name)}"
                               ${(!canEditBilledPrice || item.is_complementary) ? 'readonly tabindex="-1" title="Price / discount editing requires Billed Price Edit permission"' : ''}
                               style="width: 100%; max-width: 48px; min-width: 0; font-size: 0.75rem; padding: 0.15rem 0.2rem;">
                    </td>
                    <td>
                        <div class="input-group input-group-sm justify-content-end" style="width: 100%; min-width: 0; flex-wrap: nowrap;">
                            <span class="input-group-text bg-light px-1.5 flex-shrink-0" style="font-size: 0.72rem; white-space: nowrap;">${(!canEditBilledPrice && !item.is_complementary) ? '<i class="bi bi-lock-fill text-muted me-0.5" title="Billed price locked"></i>' : ''}₹</span>
                            <input type="number" min="0" step="0.01" class="form-control form-control-sm text-end font-monospace fw-bold item-billed-price-input${(!canEditBilledPrice || item.is_complementary) ? ' bg-light text-muted' : ' text-dark'}"
                                   value="${line.billedAmount.toFixed(2)}" data-index="${index}" aria-label="Billed price for ${escapeHtml(item.name)}"
                                   style="width: 1%; flex: 1 1 0; min-width: 0; font-size: 0.72rem; padding: 0.15rem 0.2rem;" ${(item.is_complementary || !canEditBilledPrice) ? 'readonly tabindex="-1" title="Billed price editing requires Billed Price Edit permission"' : ''}>
                        </div>
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeCartItem(${index})" title="Remove item">
                            <i class="bi bi-x-circle-fill"></i>
                        </button>
                    </td>
                `;
                cartTableBody.appendChild(tr);
            });

            document.querySelectorAll('.item-use-coupon-cb').forEach(cb => {
                cb.addEventListener('change', function() {
                    if (!this.checked) return;
                    const idx = parseInt(this.getAttribute('data-index'));
                    setCouponProduct(idx);
                    renderCart();
                });
            });

            // Attach discount change listeners
            document.querySelectorAll('.item-discount-input').forEach(input => {
                input.addEventListener('change', function() {
                    if (!canEditBilledPrice) {
                        renderCart();
                        showPosInlineError('You do not have permission to edit billed prices or discounts in POS Billing.');
                        return;
                    }
                    const idx = parseInt(this.getAttribute('data-index'));
                    const qty = Math.max(1, parseInt(cart[idx].qty, 10) || 1);
                    const unitPrice = cart[idx].custom_unit_price !== undefined ? (parseFloat(cart[idx].custom_unit_price) || 0) : (parseFloat(cart[idx].price) || 0);
                    const maxDiscount = Math.max(0, unitPrice * qty);
                    cart[idx].discount = Math.min(maxDiscount, Math.max(0, parseFloat(this.value) || 0));
                    renderCart();
                });
            });

            // Attach billed price change listeners
            document.querySelectorAll('.item-billed-price-input').forEach(input => {
                input.addEventListener('change', function() {
                    const idx = parseInt(this.getAttribute('data-index'));
                    if (!canEditBilledPrice) {
                        renderCart();
                        showPosInlineError('You do not have permission to edit billed prices in POS Billing.');
                        return;
                    }
                    if (cart[idx].is_complementary) {
                        this.value = '0.00';
                        return;
                    }
                    const targetBilled = Math.max(0, parseFloat(this.value) || 0);
                    const qty = Math.max(1, parseInt(cart[idx].qty, 10) || 1);
                    const gstType = gstTypeSelect ? gstTypeSelect.value : 'both';
                    const priceMode = gstPriceModeSelect ? gstPriceModeSelect.value : 'include';
                    const gstRate = gstType === 'exempt' ? 0 : (parseFloat(cart[idx].gst_pct) || 0);
                    const basePrice = parseFloat(cart[idx].price) || 0;
                    const grossAmount = Math.round(basePrice * qty * 100) / 100;
                    const targetDiscounted = (priceMode === 'exclude' && gstRate > 0)
                        ? (targetBilled / (1 + gstRate / 100))
                        : targetBilled;
                    if (targetDiscounted > grossAmount + 0.005) {
                        cart[idx].custom_unit_price = Math.round((targetDiscounted / qty) * 100) / 100;
                        cart[idx].discount = 0;
                    } else {
                        delete cart[idx].custom_unit_price;
                        cart[idx].discount = Math.round(Math.max(0, grossAmount - targetDiscounted) * 100) / 100;
                    }
                    renderCart();
                });
            });

            document.querySelectorAll('.item-qty-input').forEach(input => {
                input.addEventListener('input', function() {
                    const idx = parseInt(this.getAttribute('data-index'));
                    const maxQty = maxQuantityForCartLine(idx);
                    const enteredQty = parseInt(this.value, 10);
                    if (Number.isFinite(enteredQty) && enteredQty > maxQty) {
                        this.value = maxQty;
                    }
                    if (maxQty > 0) {
                        cart[idx].qty = Math.min(maxQty, Math.max(1, parseInt(this.value, 10) || 1));
                        calculateCartTotals();
                    }
                });
                input.addEventListener('change', function() {
                    const idx = parseInt(this.getAttribute('data-index'));
                    const maxQty = maxQuantityForCartLine(idx);
                    const requestedQty = Math.max(1, parseInt(this.value, 10) || 1);
                    if (requestedQty > maxQty) {
                        showPosInlineError('Only ' + maxQty + ' units are available for this item.');
                    }
                    cart[idx].qty = Math.min(requestedQty, maxQty);
                    if (cart[idx].qty < 1) {
                        cart.splice(idx, 1);
                        renderCart();
                        return;
                    }
                    const maxDiscount = Math.max(0, (parseFloat(cart[idx].price) || 0) * cart[idx].qty);
                    cart[idx].discount = Math.min(maxDiscount, Math.max(0, parseFloat(cart[idx].discount) || 0));
                    renderCart();
                });
            });
        }

        calculateCartTotals();
        if (typeof syncPosAvailableStockCheckboxes === 'function') {
            syncPosAvailableStockCheckboxes();
        }
    };

    const posFilterIds = ['posFilterCategory', 'posFilterSubcategory', 'posFilterSubSubcategory', 'posFilterProduct', 'posFilterAttribute', 'posFilterPrice'];
    function populatePosFilterDatalist(listId, values) {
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

    function syncPosAvailableStockCheckboxes() {
        const rows = Array.from(document.querySelectorAll('#posAvailableStockTbody tr.pos-stock-row'));
        const billConcernSel = document.getElementById('pos_bill_concern');
        const selectedBillConcernId = billConcernSel ? Number(billConcernSel.value || 0) : 0;
        let visibleCount = 0;
        let checkedVisibleCount = 0;
        rows.forEach(row => {
            const vid = String(row.dataset.variantId || '');
            const cb = row.querySelector('.pos-stock-row-check');
            if (!cb) return;
            cb.checked = cart.some(it => !it.batch_id && String(it.id) === vid);
            if (row.style.display !== 'none') {
                visibleCount++;
                if (cb.checked) checkedVisibleCount++;
            }
        });
        const selectAll = document.getElementById('posStockSelectAll');
        if (selectAll) {
            selectAll.checked = visibleCount > 0 && checkedVisibleCount === visibleCount;
            selectAll.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < visibleCount;
        }
    }

    function filterPosAvailableStocks() {
        const rows = Array.from(document.querySelectorAll('#posAvailableStockTbody tr.pos-stock-row'));
        const billConcernSel = document.getElementById('pos_bill_concern');
        const selectedBillConcernId = billConcernSel ? Number(billConcernSel.value || 0) : 0;
        const qCat = (document.getElementById('posFilterCategory')?.value || '').trim().toLowerCase();
        const qSub = (document.getElementById('posFilterSubcategory')?.value || '').trim().toLowerCase();
        const qSsub = (document.getElementById('posFilterSubSubcategory')?.value || '').trim().toLowerCase();
        const qProd = (document.getElementById('posFilterProduct')?.value || '').trim().toLowerCase();
        const qAttr = (document.getElementById('posFilterAttribute')?.value || '').trim().toLowerCase();
        const qPrice = (document.getElementById('posFilterPrice')?.value || '').trim().toLowerCase();

        const cats = [], subs = [], ssubs = [], prods = [], attrs = [], prices = [];
        let visibleCount = 0;

        rows.forEach(row => {
            if (billConcernSel && selectedBillConcernId > 0 && Number(row.dataset.concernId || 0) !== selectedBillConcernId) {
                row.style.display = 'none';
                return;
            }
            const oCat = row.dataset.category || '';
            const oSub = row.dataset.subcategory || '';
            const oSsub = row.dataset.subsubcategory || '';
            const oName = row.dataset.name || '';
            const oSku = row.dataset.sku || '';
            const oFullCode = row.dataset.fullCode || '';
            const oAttr = row.dataset.attributes || '';
            const oSize = row.dataset.size || '';
            const oPrice = row.dataset.price || '';

            if (oCat) cats.push(oCat);
            if (oSub && (!qCat || oCat.toLowerCase().includes(qCat))) subs.push(oSub);
            if (oSsub && (!qCat || oCat.toLowerCase().includes(qCat)) && (!qSub || oSub.toLowerCase().includes(qSub))) ssubs.push(oSsub);
            if (oName) prods.push(oName);
            if (oAttr) {
                oAttr.split(',').forEach(part => { const t = part.trim(); if (t) attrs.push(t); });
            } else if (oSize) {
                attrs.push(oSize);
            }
            if (oPrice) prices.push(oPrice);

            const isVisible = (!qCat || oCat.toLowerCase().includes(qCat))
                && (!qSub || oSub.toLowerCase().includes(qSub))
                && (!qSsub || oSsub.toLowerCase().includes(qSsub))
                && (!qProd || oName.toLowerCase().includes(qProd) || oSku.toLowerCase().includes(qProd) || oFullCode.toLowerCase().includes(qProd))
                && (!qAttr || oAttr.toLowerCase().includes(qAttr) || oSize.toLowerCase().includes(qAttr))
                && (!qPrice || oPrice.toLowerCase().includes(qPrice));
            row.style.display = isVisible ? '' : 'none';
            if (isVisible) visibleCount++;
        });

        populatePosFilterDatalist('posFilterCategoryList', cats);
        populatePosFilterDatalist('posFilterSubcategoryList', subs);
        populatePosFilterDatalist('posFilterSubSubcategoryList', ssubs);
        populatePosFilterDatalist('posFilterProductList', prods);
        populatePosFilterDatalist('posFilterAttributeList', attrs);
        populatePosFilterDatalist('posFilterPriceList', prices);

        const badge = document.getElementById('posAvailableMatchCount');
        if (badge) badge.textContent = `${visibleCount} ${visibleCount === 1 ? 'item' : 'items'}`;
        const emptyRow = document.getElementById('posAvailableEmptyRow');
        if (emptyRow) emptyRow.style.display = visibleCount === 0 ? '' : 'none';
        syncPosAvailableStockCheckboxes();
    }

    function addOrRemovePosRowToCart(row, checked) {
        const vid = row.dataset.variantId || '';
        const existingIdx = cart.findIndex(it => !it.batch_id && String(it.id) === String(vid));
        if (checked) {
            if (existingIdx === -1) {
                cart.push({
                    id: Number(vid),
                    concern_id: Number(row.dataset.concernId || 0),
                    name: row.dataset.name || '',
                    product_code: row.dataset.sku || '',
                    scanned_codes: [formatPosVariantScanCode(row.dataset.sku || String(vid), vid, row.dataset.sku)],
                    size: row.dataset.size || 'Free',
                    price: Number(row.dataset.price || 0),
                    is_complementary: false,
                    is_complementary_product: false,
                    complementary_mode: null,
                    mrp: Number(row.dataset.mrp || 0),
                    gst_pct: Number(row.dataset.gst || 0),
                    discount: 0.00,
                    qty: 1,
                    available_qty: Number(row.dataset.stock || 0)
                });
            }
        } else if (existingIdx > -1) {
            cart.splice(existingIdx, 1);
        }
    }

    posFilterIds.forEach(fid => {
        const el = document.getElementById(fid);
        if (el) {
            el.addEventListener('input', filterPosAvailableStocks);
            el.addEventListener('change', filterPosAvailableStocks);
        }
    });
    document.getElementById('btnClearPosStockFilters')?.addEventListener('click', () => {
        posFilterIds.forEach(fid => { const el = document.getElementById(fid); if (el) el.value = ''; });
        filterPosAvailableStocks();
    });
    document.getElementById('posAvailableStockTbody')?.addEventListener('click', (e) => {
        const row = e.target.closest('tr.pos-stock-row');
        if (!row) return;
        const cb = row.querySelector('.pos-stock-row-check');
        if (!cb) return;
        if (e.target !== cb) {
            cb.checked = !cb.checked;
        }
        addOrRemovePosRowToCart(row, cb.checked);
        renderCart();
    });
    document.getElementById('posStockSelectAll')?.addEventListener('change', (e) => {
        const checked = Boolean(e.target.checked);
        document.querySelectorAll('#posAvailableStockTbody tr.pos-stock-row').forEach(row => {
            if (row.style.display === 'none') return;
            addOrRemovePosRowToCart(row, checked);
        });
        renderCart();
    });
    document.getElementById('modalPosAvailableStocks')?.addEventListener('show.bs.modal', filterPosAvailableStocks);
    filterPosAvailableStocks();

    window.removeCartItem = function(index) {
        cart.splice(index, 1);
        renderCart();
    };

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    const customerChannelSelect = document.getElementById('pos_customer_channel');
    const orderChannelPaymentFields = document.getElementById('order_channel_payment_fields');

    function isOrderChannelSelected() {
        if (!customerChannelSelect) return false;
        const opt = customerChannelSelect.options[customerChannelSelect.selectedIndex];
        return Boolean(opt && opt.dataset && opt.dataset.orderChannel === '1');
    }

    function updateCustomerChannelFields() {
        const showOrderFields = isOrderChannelSelected();
        if (orderChannelPaymentFields) {
            orderChannelPaymentFields.style.display = showOrderFields ? 'block' : 'none';
        }
        if (!showOrderFields) {
            if (shippingAmountInput) shippingAmountInput.value = '0.00';
            if (paymentStatusSelect) paymentStatusSelect.value = 'paid';
            if (advancePaidInput) advancePaidInput.value = '0.00';
            if (pendingCodAmount) pendingCodAmount.value = '0.00';
        }
        calculateCartTotals();
    }

    if (customerChannelSelect) {
        customerChannelSelect.addEventListener('change', updateCustomerChannelFields);
    }

    // 5. Calculate Cart Totals
    function getPaidAmount(netPayable) {
        if (!isOrderChannelSelected()) return netPayable;
        const status = paymentStatusSelect ? paymentStatusSelect.value : 'paid';
        if (status === 'unpaid') return 0;
        if (status === 'partial') {
            return Math.min(netPayable, Math.max(0, parseFloat(advancePaidInput ? advancePaidInput.value : '0') || 0));
        }
        return netPayable;
    }

    function updatePaymentStatusDetails(netPayable) {
        const showOrderFields = isOrderChannelSelected();
        const status = showOrderFields && paymentStatusSelect ? paymentStatusSelect.value : 'paid';
        if (advancePaymentSection) {
            advancePaymentSection.style.display = showOrderFields ? 'flex' : 'none';
        }
        if (advancePaidInput) {
            advancePaidInput.disabled = !showOrderFields || status === 'unpaid' || status === 'paid';
            if (!showOrderFields || status === 'unpaid') {
                advancePaidInput.value = '0.00';
            } else if (status === 'paid') {
                advancePaidInput.value = netPayable.toFixed(2);
            }
        }
        const paidAmount = getPaidAmount(netPayable);
        if (pendingCodAmount) pendingCodAmount.value = Math.max(0, netPayable - paidAmount).toFixed(2);
        if (cashSection) {
            const requireCashGiven = currentPaymentMethod === 'cash' && status === 'paid';
            cashSection.style.display = requireCashGiven ? 'block' : 'none';
            if (cashCustomerGave) {
                cashCustomerGave.required = requireCashGiven;
                cashCustomerGave.setAttribute('aria-required', requireCashGiven ? 'true' : 'false');
            }
        }
        updateSplitBreakdown(paidAmount);
    }

    function getSelectedCouponMode() {
        return document.getElementById('coupon_mode_product')?.checked ? 'PRODUCT_BUY' : 'DIRECT';
    }

    function setCouponProduct(selectedIndex) {
        cart.forEach((item, index) => {
            item.use_coupon = index === selectedIndex;
        });
    }

    function ensureCouponProductSelection() {
        let selectedIndex = -1;
        cart.forEach((item, index) => {
            if (item.use_coupon) selectedIndex = index;
        });
        if (selectedIndex < 0 && cart.length > 0) {
            selectedIndex = cart.length - 1;
        }
        setCouponProduct(selectedIndex);
    }

    function evaluateCouponDiscount(itemsTotal) {
        const select = document.getElementById('pos_coupon_select');
        const hiddenId = document.getElementById('applied_coupon_id');
        const hiddenMode = document.getElementById('applied_coupon_mode');
        const feedback = document.getElementById('pos_coupon_feedback');
        const mode = getSelectedCouponMode();
        if (hiddenMode) hiddenMode.value = mode;

        if (!select || !select.value) {
            if (hiddenId) hiddenId.value = '';
            if (feedback) {
                feedback.classList.add('d-none');
                feedback.textContent = '';
            }
            return { valid: true, discount: 0 };
        }

        const opt = select.options[select.selectedIndex];
        const couponType = (opt.dataset.type || 'FIXED').toUpperCase();
        const couponVal = parseFloat(opt.dataset.value || '0') || 0;
        const minBill = parseFloat(opt.dataset.min || '0') || 0;
        let extraTotal = 0;
        cart.forEach(item => {
            if (item.use_coupon) {
                extraTotal += calculateLineAmounts(item).billedAmount;
            }
        });
        extraTotal = Math.round(extraTotal * 100) / 100;

        let error = '';
        let discount = 0;

        if (mode === 'DIRECT') {
            const reqMin = couponType === 'FIXED' ? Math.max(minBill, couponVal) : minBill;
            if (itemsTotal + 0.0001 < reqMin) {
                error = `Bill total must be at least ₹${reqMin.toFixed(2)} for this coupon.`;
            } else {
                const raw = couponType === 'PERCENT' ? Math.round(itemsTotal * (couponVal / 100) * 100) / 100 : couponVal;
                discount = Math.min(itemsTotal, Math.max(0, raw));
            }
        } else {
            if (extraTotal <= 0) {
                error = 'Select one product to apply this coupon.';
            } else if (itemsTotal + 0.0001 < minBill) {
                error = `Overall bill total must be at least ₹${minBill.toFixed(2)}.`;
            } else if (couponType === 'FIXED' && extraTotal + 0.0001 < couponVal) {
                error = `Coupon product(s) total (₹${extraTotal.toFixed(2)}) must be at least ₹${couponVal.toFixed(2)}.`;
            } else {
                const raw = couponType === 'PERCENT' ? Math.round(extraTotal * (couponVal / 100) * 100) / 100 : couponVal;
                discount = Math.min(extraTotal, Math.max(0, raw));
            }
        }

        if (error) {
            if (hiddenId) hiddenId.value = '';
            if (feedback) {
                feedback.className = 'small mt-2 text-danger fw-semibold';
                feedback.textContent = error;
            }
            return { valid: false, discount: 0 };
        }

        if (hiddenId) hiddenId.value = select.value;
        if (feedback) {
            feedback.className = 'small mt-2 text-success fw-semibold';
            feedback.textContent = `Coupon ${opt.dataset.code || ''} applied (${mode === 'DIRECT' ? 'Direct Bill' : 'Product Buy'}): -₹${discount.toFixed(2)}`;
        }
        return { valid: true, discount: Math.round(discount * 100) / 100 };
    }

    document.getElementById('pos_coupon_select')?.addEventListener('change', function() {
        if (this.value && getSelectedCouponMode() === 'PRODUCT_BUY') {
            ensureCouponProductSelection();
        }
        renderCart();
    });

    document.querySelectorAll('input[name="coupon_mode_radio"]').forEach(radio => {
        radio.addEventListener('change', function() {
            if (getSelectedCouponMode() === 'PRODUCT_BUY') {
                ensureCouponProductSelection();
            }
            renderCart();
        });
    });

    let latestNetPayable = 0;

    function getCurrentNetPayable() {
        if (Number.isFinite(latestNetPayable) && latestNetPayable >= 0) {
            return latestNetPayable;
        }
        return parseFloat((displayNetPayable ? displayNetPayable.textContent : '0').replace(/[₹,\s]/g, '')) || 0;
    }

    function calculateCartTotals() {
        let taxableSubtotal = 0.00;
        let totalGst = 0.00;
        let totalDiscount = 0.00;
        let totalItemsCount = 0;

        cart.forEach(item => {
            const line = calculateLineAmounts(item);
            taxableSubtotal += line.taxableAmount;
            totalGst += line.gstAmount;
            totalDiscount += line.discount;
            totalItemsCount += Math.max(1, parseInt(item.qty, 10) || 1);
        });

        const itemsTotal = Math.round(cart.reduce((sum, item) => {
            return sum + calculateLineAmounts(item).billedAmount;
        }, 0) * 100) / 100;
        const couponResult = evaluateCouponDiscount(itemsTotal);
        const couponDiscount = couponResult.discount;
        const rawOverallDiscount = Math.max(0, parseFloat(overallDiscountInput ? overallDiscountInput.value : '0') || 0);
        const overallDiscount = Math.round(Math.min(Math.max(0, itemsTotal - couponDiscount), rawOverallDiscount) * 100) / 100;
        const shippingAmount = Math.max(0, parseFloat(shippingAmountInput ? shippingAmountInput.value : '0') || 0);
        const exactNetPayable = Math.round((Math.max(0, itemsTotal - couponDiscount - overallDiscount) + shippingAmount) * 100) / 100;
        const netPayable = roundPosNetAmount(exactNetPayable);
        const roundOffAmount = Math.round((netPayable - exactNetPayable) * 100) / 100;
        latestNetPayable = netPayable;

        // Update displays
        if (displayItemsCount) displayItemsCount.textContent = totalItemsCount;
        if (displayTaxableSubtotal) displayTaxableSubtotal.textContent = '₹' + taxableSubtotal.toFixed(2);
        
        if (badgeGstIncl) {
            const priceMode = gstPriceModeSelect ? gstPriceModeSelect.value : 'include';
            const gstType = gstTypeSelect ? gstTypeSelect.value : 'both';
            const badgePrefix = gstType === 'exempt' ? 'Exempt ₹' : (priceMode === 'include' ? 'Included ₹' : 'Added ₹');
            badgeGstIncl.textContent = badgePrefix + totalGst.toFixed(2);
        }
        if (displayCgst) displayCgst.textContent = '₹' + (totalGst / 2.0).toFixed(2);
        if (displaySgst) displaySgst.textContent = '₹' + (totalGst / 2.0).toFixed(2);

        const combinedDiscount = Math.round((totalDiscount + couponDiscount + overallDiscount) * 100) / 100;
        if (badgeDiscount) badgeDiscount.textContent = '-₹' + combinedDiscount.toFixed(2);
        if (displaySavings) displaySavings.textContent = '₹' + combinedDiscount.toFixed(2);

        if (displayNetPayable) displayNetPayable.textContent = '₹' + formatPosNetAmount(netPayable);
        if (displayRoundOff) {
            displayRoundOff.textContent = 'Round Off: ' + (roundOffAmount > 0 ? '+' : '-') + '₹' + Math.abs(roundOffAmount).toFixed(2);
            displayRoundOff.style.display = Math.abs(roundOffAmount) >= 0.005 ? '' : 'none';
        }

        // Update hidden JSON
        if (cartItemsJson) cartItemsJson.value = JSON.stringify(cart);

        // Update cash received change calculation
        updateCashChange(netPayable);
        updatePaymentStatusDetails(netPayable);
        if (typeof updateEditSaveButtonVisibility === 'function') {
            updateEditSaveButtonVisibility();
        }
    }

    function updateSplitBreakdown(netPayable) {
        if (!splitCashAmount || !splitUpiAmount || !splitTotalAmount || !splitBalanceStatus) return;

        const cashAmount = Math.max(0, parseFloat(splitCashAmount.value) || 0);
        const upiAmount = Math.max(0, parseFloat(splitUpiAmount.value) || 0);
        const splitTotal = Math.round((cashAmount + upiAmount) * 100) / 100;
        const difference = Math.round((netPayable - splitTotal) * 100) / 100;
        const roundedNet = Math.round(netPayable);
        const isBalanced = Math.abs(difference) < 0.01 || Math.abs(roundedNet - splitTotal) < 0.01;
        splitTotalAmount.textContent = '₹' + splitTotal.toFixed(2);

        if (isBalanced) {
            splitBalanceStatus.textContent = 'Balanced (₹0.00)';
            splitBalanceStatus.className = 'badge rounded-pill bg-success-subtle text-success border border-success-subtle';
        } else {
            splitBalanceStatus.textContent = (difference > 0 ? 'Remaining ' : 'Over by ') + '₹' + Math.abs(difference).toFixed(2);
            splitBalanceStatus.className = 'badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle';
        }
    }

    function balanceSplitForCash() {
        if (!splitCashAmount || !splitUpiAmount || !displayNetPayable) return;
        const netPayable = getCurrentNetPayable();
        const paidAmount = getPaidAmount(netPayable);
        const cashAmount = Math.max(0, parseFloat(splitCashAmount.value) || 0);
        splitUpiAmount.value = Math.max(0, paidAmount - cashAmount).toFixed(2);
        updateSplitBreakdown(paidAmount);
    }

    if (gstTypeSelect) {
        gstTypeSelect.addEventListener('change', () => renderCart());
    }
    if (gstPriceModeSelect) {
        if (typeof posEditData === 'undefined' || !posEditData) {
            const defMode = gstPriceModeSelect.getAttribute('data-default-mode') || 'include';
            gstPriceModeSelect.value = defMode;
        }
        gstPriceModeSelect.addEventListener('change', () => renderCart());
    }
    if (overallDiscountInput) {
        overallDiscountInput.addEventListener('input', () => renderCart());
    }
    if (shippingAmountInput) {
        shippingAmountInput.addEventListener('input', () => renderCart());
    }
    if (paymentStatusSelect) {
        paymentStatusSelect.addEventListener('change', () => renderCart());
    }
    if (advancePaidInput) {
        advancePaidInput.addEventListener('input', () => {
            const currentNet = getCurrentNetPayable();
            updatePaymentStatusDetails(currentNet);
        });
    }

    // 6. Payment Method Selection (Cards)
    function updateOnlineClassificationVisibility() {
        const isCash = currentPaymentMethod === 'cash';
        if (onlineClassificationWrap) onlineClassificationWrap.classList.toggle('d-none', !isCash);
        if (!isCash && toggleOnline) toggleOnline.checked = false;
    }

    updateOnlineClassificationVisibility();

    document.querySelectorAll('.pay-method-btn').forEach(card => {
        card.addEventListener('click', function() {
            document.querySelectorAll('.pay-method-btn').forEach(c => c.classList.remove('active'));
            this.classList.add('active');
            this.setAttribute('aria-pressed', 'true');
            document.querySelectorAll('.pay-method-btn').forEach(button => {
                if (button !== this) button.setAttribute('aria-pressed', 'false');
            });
            currentPaymentMethod = this.getAttribute('data-method');
            if (inputPaymentMethod) inputPaymentMethod.value = currentPaymentMethod;
            updateOnlineClassificationVisibility();

            if (splitPaymentSection) {
                splitPaymentSection.style.display = currentPaymentMethod === 'split' ? 'block' : 'none';
            }

            const currentNet = getCurrentNetPayable();
            updatePaymentStatusDetails(currentNet);
        });
    });

    if (splitCashAmount) {
        splitCashAmount.addEventListener('input', balanceSplitForCash);
    }
    if (splitUpiAmount) {
        splitUpiAmount.addEventListener('input', function() {
            const netPayable = getCurrentNetPayable();
            updateSplitBreakdown(getPaidAmount(netPayable));
        });
    }
    if (splitAutoBalance) {
        splitAutoBalance.addEventListener('click', balanceSplitForCash);
    }

    // 7. Cash Received & Change Calculator
    function calculateCashGiven() {
        return Math.max(0, parseFloat(cashCustomerGave ? cashCustomerGave.value : '0') || 0);
    }

    function updateCashChange(netPayable) {
        const cashGiven = calculateCashGiven();

        if (netPayable <= 0) {
            if (displayAmountDue) displayAmountDue.textContent = '₹0.00';
            if (displayChangeReturn) displayChangeReturn.textContent = '₹0.00';
            return;
        }

        const amountDue = Math.max(0, netPayable);
        if (displayAmountDue) displayAmountDue.textContent = '₹' + formatPosNetAmount(amountDue);

        const changeReturn = Math.max(0, cashGiven - netPayable);
        if (displayChangeReturn) displayChangeReturn.textContent = '₹' + formatPosNetAmount(changeReturn);
    }

    if (cashCustomerGave) {
        cashCustomerGave.addEventListener('input', function() {
            const currentNet = getCurrentNetPayable();
            updateCashChange(currentNet);
        });
    }

    function validatePaymentDetails() {
        const overallDiscRaw = overallDiscountInput ? overallDiscountInput.value.trim() : '0';
        const overallDiscVal = overallDiscRaw === '' ? 0 : Number(overallDiscRaw);
        if ((overallDiscRaw !== '' && !/^\d+(?:\.\d{1,2})?$/.test(overallDiscRaw))
            || !Number.isFinite(overallDiscVal) || overallDiscVal < 0 || overallDiscVal > 9999999999.99) {
            showPosInlineError('Enter a valid non-negative overall discount amount.', overallDiscountInput);
            return false;
        }

        const shippingRaw = shippingAmountInput ? shippingAmountInput.value.trim() : '0';
        const shippingAmount = shippingRaw === '' ? 0 : Number(shippingRaw);
        if ((shippingRaw !== '' && !/^\d+(?:\.\d{1,2})?$/.test(shippingRaw))
            || !Number.isFinite(shippingAmount) || shippingAmount < 0 || shippingAmount > 9999999999.99) {
            showPosInlineError('Enter a valid non-negative shipping amount.', shippingAmountInput);
            return false;
        }

        const paymentStatus = paymentStatusSelect ? paymentStatusSelect.value : 'paid';
        const currentNet = getCurrentNetPayable();
        const advancePaid = Math.max(0, parseFloat(advancePaidInput ? advancePaidInput.value : '0') || 0);
        if (paymentStatus === 'partial' && (advancePaid <= 0 || advancePaid >= currentNet)) {
            showPosInlineError('For Partially Paid / COD, advance paid must be greater than zero and less than the invoice total.', advancePaidInput);
            return false;
        }
        if (paymentStatus === 'unpaid' && advancePaid > 0) {
            showPosInlineError('Unpaid / COD invoices cannot have an advance payment.');
            return false;
        }
        if (currentPaymentMethod === 'split') {
            const cashRaw = splitCashAmount ? splitCashAmount.value.trim() : '';
            const upiRaw = splitUpiAmount ? splitUpiAmount.value.trim() : '';
            const cashAmount = Number(cashRaw);
            const upiAmount = Number(upiRaw);
            const expectedPaidAmount = getCurrentNetPayable ? getPaidAmount(currentNet) : 0;
            const splitTotal = Math.round((cashAmount + upiAmount) * 100) / 100;
            const matchesExact = Math.abs(splitTotal - Math.round(expectedPaidAmount * 100) / 100) < 0.01;
            const matchesRounded = Math.abs(splitTotal - Math.round(expectedPaidAmount)) < 0.01;
            if (!/^\d+(?:\.\d{1,2})?$/.test(cashRaw)
                || !/^\d+(?:\.\d{1,2})?$/.test(upiRaw)
                || !Number.isFinite(cashAmount)
                || !Number.isFinite(upiAmount)
                || (!matchesExact && !matchesRounded)) {
                showPosInlineError('Cash and UPI split amounts must add up to the amount paid.', splitCashAmount);
                return false;
            }
        }
        if (currentPaymentMethod === 'cash' && paymentStatus === 'paid') {
            const cashGivenRaw = cashCustomerGave ? cashCustomerGave.value.trim() : '';
            if (!cashGivenRaw || !/^\d+(?:\.\d{1,2})?$/.test(cashGivenRaw)) {
                showPosInlineError('Enter the amount the customer gave.', cashCustomerGave);
                return false;
            }
            const cashGiven = calculateCashGiven();
            if (cashGiven + 0.01 < currentNet) {
                showPosInlineError('Customer gave less than the invoice total. Choose Partially Paid / COD and enter the advance amount.', paymentStatusSelect);
                return false;
            }
        }
        return true;
    }

    if (posBillingForm) {
        posBillingForm.addEventListener('submit', function(e) {
            if (billingPartyType.value === 'customer') {
                const mobileVal = custMobile.value.trim();
                if (mobileVal !== '' && !/^[6-9][0-9]{9}$/.test(mobileVal)) {
                    e.preventDefault();
                    showPosInlineError('Enter a valid 10-digit customer mobile number.', custMobile);
                    return false;
                }
                if (!custName.value.trim()) {
                    e.preventDefault();
                    showPosInlineError('Enter the customer name.', custName);
                    return false;
                }
            } else if (!companyName.value.trim()) {
                e.preventDefault();
                showPosInlineError('Enter the company name.', companyName);
                return false;
            } else if (!validateCompanyPhone(true)) {
                e.preventDefault();
                return false;
            } else if (!validateCompanyEmail(true)) {
                e.preventDefault();
                return false;
            } else if (companyGstin.value.trim() && !companyGstin.checkValidity()) {
                e.preventDefault();
                showPosInlineError('Enter a valid 15-character GSTIN.', companyGstin);
                return false;
            }
            if (!validatePaymentDetails()) e.preventDefault();
        });
    }

    // 8. Complete Sale Validation
    if (btnCompleteSale) {
        btnCompleteSale.addEventListener('click', function(e) {
            if (cart.length === 0) {
                e.preventDefault();
                showPosInlineError('Billing cart is empty. Scan a garment QR code or type an SKU before completing the sale.', qrInput);
                return false;
            }

            // Customer or company details are mandatory.
            if (billingPartyType.value === 'customer') {
                const mobileVal = custMobile.value.trim();
                if (mobileVal !== '' && !/^[6-9][0-9]{9}$/.test(mobileVal)) {
                    e.preventDefault();
                    showPosInlineError('Enter a valid 10-digit customer mobile number.', custMobile);
                    return false;
                }
                if (!custName.value.trim()) {
                    e.preventDefault();
                    showPosInlineError('Enter the customer name.', custName);
                    return false;
                }
            } else {
                if (!companyName.value.trim()) {
                    e.preventDefault();
                    showPosInlineError('Enter the company name.', companyName);
                    return false;
                }
                if (!validateCompanyPhone(true)) {
                    e.preventDefault();
                    return false;
                }
                if (!validateCompanyEmail(true)) {
                    e.preventDefault();
                    return false;
                }
                if (companyGstin.value.trim() && !companyGstin.checkValidity()) {
                    e.preventDefault();
                    showPosInlineError('Enter a valid 15-character GSTIN.', companyGstin);
                    return false;
                }
            }

            if (!validatePaymentDetails()) {
                e.preventDefault();
                return false;
            }
        });
    }

    // Initialize Empty State & Customer Channel Visibility
    updateCustomerChannelFields();
    if (posEditData) {
        document.getElementById('pos_invoice_date').value = posEditData.invoice_date;
        billingPartyType.value = posEditData.billing_party_type;
        if (customerChannelSelect) customerChannelSelect.value = posEditData.customer_channel;
        updateBillingPartyFields();
        if (custMobile) custMobile.value = posEditData.customer_mobile;
        if (custName) custName.value = posEditData.customer_name;
        if (custAddress) custAddress.value = posEditData.customer_address;
        if (companyName) companyName.value = posEditData.company_name;
        if (companyAddress) companyAddress.value = posEditData.company_address;
        if (companyPhone) companyPhone.value = posEditData.company_phone;
        if (companyEmail) companyEmail.value = posEditData.company_email;
        if (companyGstin) companyGstin.value = posEditData.company_gstin;
        if (directBillCheckbox) directBillCheckbox.checked = posEditData.is_direct_bill;
        if (gstTypeSelect) gstTypeSelect.value = posEditData.gst_type;
        if (gstPriceModeSelect) gstPriceModeSelect.value = posEditData.gst_price_mode;
        const couponSelect = document.getElementById('pos_coupon_select');
        const appliedCouponId = Number(posEditData.applied_coupon_id) || 0;
        const couponMode = posEditData.coupon_mode === 'PRODUCT_BUY' ? 'PRODUCT_BUY' : 'DIRECT';
        if (couponSelect && appliedCouponId) couponSelect.value = String(appliedCouponId);
        document.getElementById('coupon_mode_direct').checked = couponMode === 'DIRECT';
        document.getElementById('coupon_mode_product').checked = couponMode === 'PRODUCT_BUY';
        document.getElementById('applied_coupon_id').value = appliedCouponId ? String(appliedCouponId) : '';
        document.getElementById('applied_coupon_mode').value = couponMode;
        if (paymentStatusSelect) paymentStatusSelect.value = posEditData.payment_status;
        if (overallDiscountInput) overallDiscountInput.value = Number(posEditData.overall_discount || 0).toFixed(2);
        if (shippingAmountInput) shippingAmountInput.value = Number(posEditData.shipping_amount).toFixed(2);
        if (advancePaidInput) advancePaidInput.value = Number(posEditData.paid_amount).toFixed(2);
        if (cashCustomerGave && (posEditData.payment_method === 'cash' || !posEditData.payment_method) && Number(posEditData.paid_amount || 0) > 0) {
            cashCustomerGave.value = Number(posEditData.paid_amount).toFixed(2);
        }
        if (toggleOnline) toggleOnline.checked = posEditData.is_online;
        const channelOption = customerChannelSelect && customerChannelSelect.options[customerChannelSelect.selectedIndex];
        const channelButton = document.getElementById('customerChannelDropdownBtn');
        if (channelOption && channelButton) channelButton.textContent = channelOption.textContent.trim();
        const paymentButton = document.querySelector('.pay-method-btn[data-method="' + posEditData.payment_method + '"]');
        if (paymentButton) paymentButton.click();
        cart = Array.isArray(posEditData.items) ? posEditData.items : [];
        if (appliedCouponId && couponMode === 'PRODUCT_BUY') {
            ensureCouponProductSelection();
        }
    }
    updateCustomerChannelFields();
    renderCart();

    function capturePosEditSnapshot() {
        if (!posBillingForm) return '';
        const parts = [];
        const fields = posBillingForm.querySelectorAll('input, select, textarea');
        fields.forEach(function(el) {
            if (!el.name && !el.id) return;
            if (el.name === 'csrf_token' || el.id === 'pos_qr_input') return;
            const key = el.name || el.id;
            if (el.type === 'checkbox' || el.type === 'radio') {
                parts.push(key + ':' + (el.value || '') + '=' + (el.checked ? '1' : '0'));
            } else {
                parts.push(key + '=' + (el.value ?? ''));
            }
        });
        return parts.join('|');
    }

    function updateEditSaveButtonVisibility() {
        if (!isEditingPosInvoice || !btnCompleteSale || initialEditSnapshot === null) return;
        const isDirty = capturePosEditSnapshot() !== initialEditSnapshot;
        if (isDirty) {
            btnCompleteSale.classList.remove('d-none');
            if (checkoutHelperHint && cart.length > 0) {
                checkoutHelperHint.innerHTML = '<span class="text-success"><i class="bi bi-check-circle-fill me-1"></i> Changes detected. Click Save Invoice Changes &amp; Print to update.</span>';
            }
        } else {
            btnCompleteSale.classList.add('d-none');
            if (checkoutHelperHint && cart.length > 0) {
                checkoutHelperHint.innerHTML = '<span class="text-muted"><i class="bi bi-info-circle me-1"></i> No changes made yet. Edit any item or field to save changes.</span>';
            }
        }
    }

    if (isEditingPosInvoice && posBillingForm) {
        initialEditSnapshot = capturePosEditSnapshot();
        updateEditSaveButtonVisibility();
        posBillingForm.addEventListener('input', updateEditSaveButtonVisibility);
        posBillingForm.addEventListener('change', updateEditSaveButtonVisibility);
        document.querySelectorAll('.pay-method-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                setTimeout(updateEditSaveButtonVisibility, 0);
            });
        });
    }

    let customerChannelsData = (window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.customerChannelsData : []);
    const channelCsrf = (window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.channelCsrf : '');
    const canEditChannel = Boolean(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.canEditChannel);
    const canDeleteChannel = Boolean(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.canDeleteChannel);
    const editChannelIdInput = document.getElementById('edit_channel_id');
    const channelNameInput = document.getElementById('new_channel_name');
    const channelOrderCheck = document.getElementById('new_channel_is_order');
    const channelErrBox = document.getElementById('new_channel_error');
    const saveChannelBtn = document.getElementById('btn_save_customer_channel');
    const cancelEditChannelBtn = document.getElementById('btn_cancel_edit_channel');
    const channelFormTitle = document.getElementById('channel_form_mode_title');
    const channelTbody = document.getElementById('customer_channels_tbody');
    const channelModalEl = document.getElementById('modalAddCustomerChannel');
    const channelDropdownBtn = document.getElementById('customerChannelDropdownBtn');
    const channelDropdownMenu = document.getElementById('customerChannelDropdownMenu');

    function updateChannelDropdownButtonLabel() {
        if (!channelDropdownBtn || !customerChannelSelect) return;
        const opt = customerChannelSelect.options[customerChannelSelect.selectedIndex];
        channelDropdownBtn.textContent = opt ? opt.textContent.trim() : 'Direct Customer';
    }

    function openEditChannelInModal(ch) {
        if (!ch) return;
        if (editChannelIdInput) editChannelIdInput.value = ch.id || '';
        if (channelNameInput) {
            channelNameInput.value = ch.channel_name || '';
        }
        if (channelOrderCheck) {
            channelOrderCheck.checked = Number(ch.is_order_channel) === 1;
            channelOrderCheck.disabled = false;
        }
        if (channelFormTitle) channelFormTitle.textContent = 'Edit Customer Channel: ' + ch.channel_name;
        if (saveChannelBtn) saveChannelBtn.innerHTML = '<i class="bi bi-save me-1"></i> Update Field';
        if (cancelEditChannelBtn) cancelEditChannelBtn.classList.remove('d-none');
        if (channelErrBox) channelErrBox.classList.add('d-none');
        if (channelModalEl && window.bootstrap) {
            channelModalEl.dataset.keepEdit = '1';
            bootstrap.Modal.getOrCreateInstance(channelModalEl).show();
            setTimeout(() => { channelNameInput && channelNameInput.focus(); }, 200);
        }
    }

    function deleteChannelByRecord(ch, btnEl = null) {
        if (!ch || !ch.id) return;
        if (!confirm('Delete customer channel "' + ch.channel_name + '"?')) return;
        if (btnEl) btnEl.disabled = true;
        fetch((window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.channelDeleteUrl : '/m/billing/channels/delete'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ csrf_token: channelCsrf, channel_id: String(ch.id || 0) }).toString()
        })
        .then(r => r.json())
        .then(data => {
            if (btnEl) btnEl.disabled = false;
            if (!data || !data.success) {
                const msg = (data && data.message) || 'Could not delete customer channel.';
                if (channelErrBox) {
                    channelErrBox.textContent = msg;
                    channelErrBox.classList.remove('d-none');
                } else {
                    showPosInlineError(msg);
                }
                return;
            }
            const nextKey = customerChannelSelect && customerChannelSelect.value === ch.channel_key ? null : customerChannelSelect.value;
            resetChannelForm();
            syncCustomerChannelDropdown(data.channels || [], nextKey);
        })
        .catch(() => {
            if (btnEl) btnEl.disabled = false;
            showPosInlineError('Network error while deleting customer channel.');
        });
    }

    function renderCustomChannelDropdownMenu() {
        if (!channelDropdownMenu) return;
        const currentKey = customerChannelSelect ? customerChannelSelect.value : '';
        const canDeleteAny = canDeleteChannel && Array.isArray(customerChannelsData) && customerChannelsData.length > 1;
        channelDropdownMenu.innerHTML = '';

        if (!Array.isArray(customerChannelsData) || customerChannelsData.length === 0) {
            channelDropdownMenu.innerHTML = '<div class="px-3 py-2 text-muted small">No channels found.</div>';
            return;
        }

        customerChannelsData.forEach(ch => {
            const isSelected = currentKey === ch.channel_key;
            const row = document.createElement('div');
            row.className = 'd-flex align-items-center justify-content-between rounded-2 px-2 py-1';
            row.style.cursor = 'pointer';
            row.style.marginBottom = '3px';
            row.style.minHeight = '36px';
            if (isSelected) {
                row.style.backgroundColor = 'var(--primary-light)';
                row.style.color = 'var(--primary)';
            }

            const labelWrap = document.createElement('div');
            labelWrap.className = 'd-flex align-items-center gap-2 flex-grow-1 text-truncate me-2';
            labelWrap.innerHTML = `
                <i class="bi ${isSelected ? 'bi-check-circle-fill text-primary' : 'bi-circle text-muted opacity-50'}" style="font-size: 0.78rem;"></i>
                <span class="fw-semibold small text-truncate">${escapeHtml(ch.channel_name)}</span>
                ${Number(ch.is_order_channel) === 1
                    ? `<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.64rem; padding: 2px 6px;">Shipping &amp; Payment</span>`
                    : ''}
            `;
            labelWrap.addEventListener('click', function () {
                if (customerChannelSelect) {
                    customerChannelSelect.value = ch.channel_key;
                    updateChannelDropdownButtonLabel();
                    updateCustomerChannelFields();
                    renderCustomChannelDropdownMenu();
                    renderCustomerChannelsTable();
                }
                if (channelDropdownBtn && window.bootstrap) {
                    bootstrap.Dropdown.getOrCreateInstance(channelDropdownBtn).hide();
                }
            });

            const actions = document.createElement('div');
            actions.className = 'd-flex align-items-center gap-1 flex-shrink-0';
            if (canEditChannel && Number(ch.id) > 0) {
                const editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'btn btn-sm btn-outline-secondary';
                editBtn.style.cssText = 'width: 28px; height: 28px; padding: 0; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; background: #ffffff;';
                editBtn.innerHTML = '<i class="bi bi-pencil-square" style="font-size:0.78rem;"></i>';
                editBtn.title = 'Edit ' + ch.channel_name;
                editBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (channelDropdownBtn && window.bootstrap) {
                        bootstrap.Dropdown.getOrCreateInstance(channelDropdownBtn).hide();
                    }
                    openEditChannelInModal(ch);
                });
                actions.appendChild(editBtn);
            }
            if (canDeleteAny && Number(ch.id) > 0) {
                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-sm btn-outline-danger';
                delBtn.style.cssText = 'width: 28px; height: 28px; padding: 0; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; background: #ffffff;';
                delBtn.innerHTML = '<i class="bi bi-trash3" style="font-size:0.78rem;"></i>';
                delBtn.title = 'Delete ' + ch.channel_name;
                delBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    deleteChannelByRecord(ch, delBtn);
                });
                actions.appendChild(delBtn);
            }

            row.appendChild(labelWrap);
            row.appendChild(actions);
            if (!isSelected) {
                row.addEventListener('mouseenter', () => { row.style.backgroundColor = '#f8fafc'; });
                row.addEventListener('mouseleave', () => { row.style.backgroundColor = ''; });
            }
            channelDropdownMenu.appendChild(row);
        });
    }

    function syncCustomerChannelDropdown(channels, selectKey = null) {
        if (!customerChannelSelect || !Array.isArray(channels)) return;
        customerChannelsData = channels;
        const previousVal = selectKey !== null ? selectKey : customerChannelSelect.value;
        customerChannelSelect.innerHTML = '';
        channels.forEach(ch => {
            const opt = document.createElement('option');
            opt.value = ch.channel_key;
            opt.textContent = ch.channel_name;
            opt.dataset.channelId = ch.id || 0;
            opt.dataset.orderChannel = Number(ch.is_order_channel) === 1 ? '1' : '0';
            customerChannelSelect.appendChild(opt);
        });
        if (previousVal && Array.from(customerChannelSelect.options).some(o => o.value === previousVal)) {
            customerChannelSelect.value = previousVal;
        } else if (channels.length > 0) {
            customerChannelSelect.value = channels[0].channel_key;
        }
        updateChannelDropdownButtonLabel();
        updateCustomerChannelFields();
        renderCustomChannelDropdownMenu();
        renderCustomerChannelsTable();
    }

    function resetChannelForm() {
        if (editChannelIdInput) editChannelIdInput.value = '';
        if (channelNameInput) channelNameInput.value = '';
        if (channelOrderCheck) {
            channelOrderCheck.checked = false;
            channelOrderCheck.disabled = false;
        }
        if (channelErrBox) channelErrBox.classList.add('d-none');
        if (channelFormTitle) channelFormTitle.textContent = 'Add New Customer Channel / Field';
        if (saveChannelBtn) saveChannelBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Save Field';
        if (cancelEditChannelBtn) cancelEditChannelBtn.classList.add('d-none');
    }

    function renderCustomerChannelsTable() {
        if (!channelTbody) return;
        const currentKey = customerChannelSelect ? customerChannelSelect.value : 'direct';
        const canDeleteAny = canDeleteChannel && Array.isArray(customerChannelsData) && customerChannelsData.length > 1;
        if (!Array.isArray(customerChannelsData) || customerChannelsData.length === 0) {
            channelTbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted small py-3">No channels saved.</td></tr>';
            return;
        }
        channelTbody.innerHTML = '';
        customerChannelsData.forEach(ch => {
            const isSelected = currentKey === ch.channel_key;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <span class="fw-semibold text-dark">${escapeHtml(ch.channel_name)}</span>
                    ${isSelected ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size:0.65rem;">Selected</span>' : ''}
                </td>
                <td class="text-center">
                    ${Number(ch.is_order_channel) === 1
                        ? '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.70rem;">Shipping &amp; Advance/Pending</span>'
                        : '<span class="badge bg-light text-muted border" style="font-size:0.70rem;">Direct Bill</span>'}
                </td>
                <td class="text-end text-nowrap">
                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 me-1 btn-select-channel" title="Use this channel"><i class="bi bi-check2"></i></button>
                    ${canEditChannel ? '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 me-1 btn-edit-channel" title="Edit channel"><i class="bi bi-pencil-square"></i></button>' : ''}
                    ${canDeleteAny ? '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 btn-delete-channel" title="Delete channel"><i class="bi bi-trash3"></i></button>' : ''}
                </td>
            `;
            tr.querySelector('.btn-select-channel')?.addEventListener('click', function () {
                if (customerChannelSelect) {
                    customerChannelSelect.value = ch.channel_key;
                    updateChannelDropdownButtonLabel();
                    updateCustomerChannelFields();
                    renderCustomChannelDropdownMenu();
                    renderCustomerChannelsTable();
                }
                if (channelModalEl && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(channelModalEl).hide();
                }
            });
            tr.querySelector('.btn-edit-channel')?.addEventListener('click', function () {
                openEditChannelInModal(ch);
            });
            tr.querySelector('.btn-delete-channel')?.addEventListener('click', function () {
                deleteChannelByRecord(ch, this);
            });
            channelTbody.appendChild(tr);
        });
    }

    if (channelModalEl) {
        channelModalEl.addEventListener('show.bs.modal', function () {
            if (channelModalEl.dataset.keepEdit === '1') {
                delete channelModalEl.dataset.keepEdit;
            } else {
                resetChannelForm();
            }
            renderCustomerChannelsTable();
        });
    }
    if (cancelEditChannelBtn) {
        cancelEditChannelBtn.addEventListener('click', function () {
            resetChannelForm();
        });
    }

    updateChannelDropdownButtonLabel();
    renderCustomChannelDropdownMenu();

    if (saveChannelBtn && customerChannelSelect) {
        saveChannelBtn.addEventListener('click', function () {
            const editId = (editChannelIdInput ? editChannelIdInput.value : '').trim();
            const channelName = (channelNameInput ? channelNameInput.value : '').trim();
            if (!channelName) {
                if (channelErrBox) {
                    channelErrBox.textContent = 'Please enter a customer channel / field name.';
                    channelErrBox.classList.remove('d-none');
                }
                return;
            }
            if (channelErrBox) channelErrBox.classList.add('d-none');
            saveChannelBtn.disabled = true;

            const isEditMode = editId !== '' && Number(editId) > 0;
            const endpoint = isEditMode
                ? (window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.channelUpdateUrl : '/m/billing/channels/update')
                : (window.POS_BILLING_CONFIG ? window.POS_BILLING_CONFIG.channelAddUrl : '/m/billing/channels/add');
            const params = {
                csrf_token: channelCsrf,
                channel_name: channelName,
                is_order_channel: (channelOrderCheck && channelOrderCheck.checked) ? '1' : '0'
            };
            if (isEditMode) params.channel_id = editId;

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams(params).toString()
            })
            .then(r => r.json())
            .then(async data => {
                saveChannelBtn.disabled = false;
                if (!data || !data.success || !data.channel) {
                    if (channelErrBox) {
                        channelErrBox.textContent = (data && data.message) || 'Could not save customer channel.';
                        channelErrBox.classList.remove('d-none');
                    }
                    return;
                }
                resetChannelForm();
                if (channelOrderCheck) channelOrderCheck.disabled = false;
                if (Array.isArray(data.channels)) {
                    syncCustomerChannelDropdown(data.channels, data.channel.channel_key);
                } else {
                    const ch = data.channel;
                    let opt = Array.from(customerChannelSelect.options).find(o => o.value === ch.channel_key);
                    if (!opt) {
                        opt = document.createElement('option');
                        customerChannelSelect.appendChild(opt);
                    }
                    opt.value = ch.channel_key;
                    opt.textContent = ch.channel_name;
                    opt.dataset.channelId = ch.id || 0;
                    opt.dataset.orderChannel = Number(ch.is_order_channel) === 1 ? '1' : '0';
                    customerChannelSelect.value = ch.channel_key;
                    updateChannelDropdownButtonLabel();
                    updateCustomerChannelFields();
                    renderCustomChannelDropdownMenu();
                }
            })
            .catch(() => {
                saveChannelBtn.disabled = false;
                if (channelErrBox) {
                    channelErrBox.textContent = 'Network error while saving customer channel.';
                    channelErrBox.classList.remove('d-none');
                }
            });
        });
    }
});

function printReceiptArea(format) {
    if (!['a4', 'pos'].includes(format)) return;
    const printArea = document.getElementById(format === 'a4' ? 'a4_invoice_print_area' : 'thermal_receipt_print_area');
    if (!printArea) return;

    const printWindow = window.open('', '_blank', 'width=900,height=700');
    if (!printWindow) {
        showPosInlineError('Please allow pop-ups to print this receipt.');
        return;
    }

    const pageStyles = format === 'a4'
        ? `@page{size:A4 portrait;margin:10mm}
            body{font-family:Arial,sans-serif;color:#111;font-size:10pt;font-weight:500}
            #a4_invoice_print_area{display:block!important;width:100%;max-width:190mm;margin:auto;padding:0!important;border:0!important;background:#fff!important;font-family:Arial,sans-serif!important;font-size:10pt!important;color:#111!important}
            .a4-invoice-header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #222;padding-bottom:12px;margin-bottom:16px}
            .a4-invoice-brand{display:flex;align-items:flex-start;gap:10px;margin-bottom:6px}
            .a4-invoice-brand img{max-height:80px;max-width:160px;object-fit:contain;flex:0 0 auto}
            .a4-invoice-company-details h1{font-size:20pt;margin:0 0 3px}
            .a4-invoice-title{text-align:right}
            .a4-invoice-title h2{font-size:20pt;margin:0 0 4px}
            .a4-invoice-parties{display:flex;align-items:stretch;gap:12px;margin-bottom:14px}
            .a4-invoice-parties>.a4-invoice-customer,.a4-invoice-parties>.a4-invoice-meta{flex:1 1 0;min-width:0;margin:0}
            .a4-invoice-meta,.a4-invoice-customer{border:1px solid #bbb;padding:10px 12px}
            .a4-invoice-meta h3,.a4-invoice-customer h3{font-size:11pt;text-transform:uppercase;margin:0 0 7px}
            .a4-invoice-meta>div{display:flex;justify-content:space-between;gap:8px;white-space:nowrap;font-size:9pt}
            .a4-invoice-meta>div+div{margin-top:5px}
            .a4-invoice-meta>div span{text-align:right}
            .a4-invoice-items{width:100%;border-collapse:collapse;margin-bottom:16px}
            .a4-invoice-items th,.a4-invoice-items td{border:1px solid #888;padding:7px 6px;vertical-align:top}
            .a4-invoice-items th{background:#f1f5f9;text-align:left;color:#111}
            .a4-invoice-items .number{text-align:right;white-space:nowrap}
            .a4-invoice-items small{display:block;color:#222}
            .a4-invoice-summary{display:flex;justify-content:space-between;align-items:flex-start;gap:20px}
            .a4-invoice-summary>table{width:44%;border-collapse:collapse}
            .a4-invoice-summary th,.a4-invoice-summary td{padding:5px 8px;border-bottom:1px solid #ccc;text-align:right}
            .a4-invoice-summary th{text-align:left}
            .a4-invoice-total th,.a4-invoice-total td{font-weight:bold;font-size:12pt;border-top:2px solid #222}
            .a4-invoice-discount{font-size:9pt;color:#444}
            .a4-invoice-footer{display:flex;justify-content:space-between;align-items:flex-end;border-top:1px solid #888;margin-top:45px;padding-top:10px}
            .a4-invoice-signature{border-top:1px solid #555;min-width:55mm;text-align:center;padding-top:6px}`
        : `@page{size:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWidthMm) || '80'}mm auto;margin:0mm ${((window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWidthMm) === '58') ? '1mm' : '2mm'} 0mm 1mm}
            html,body{width:100%;margin:0;padding:0;font-family:'Courier New',Consolas,monospace;color:#000;font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWeight) || '700'}}
            #thermal_receipt_print_area{width:100%;max-width:${((window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWidthMm) === '58') ? '48mm' : '66mm'};margin:0;padding:0 2mm 0 0!important;border:0!important;background:#fff!important;font-family:'Courier New',Consolas,monospace!important;font-size:${((window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWidthMm) === '58') ? '8.5px' : '9.5px'}!important;color:#000!important;font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWeight) || '700'}!important;line-height:1.25!important;overflow-wrap:anywhere}
            #thermal_receipt_print_area *{font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWeight) || '700'}!important;color:#000!important}
            #thermal_receipt_print_area img{display:block;margin:0 auto 1px!important;max-height:38px!important}
            #thermal_receipt_print_area h5{font-size:13px!important;font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalBold) ? '900' : '700'}!important;margin:0 0 2px!important;color:#000!important}
            #thermal_receipt_print_area .pos-net-amount,#thermal_receipt_print_area .pos-net-amount span{font-size:13px!important;font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalBold) ? '900' : '700'}!important}
            #thermal_receipt_print_area .py-2{padding-top:3px!important;padding-bottom:3px!important}
            #thermal_receipt_print_area .pb-2{padding-bottom:3px!important}
            #thermal_receipt_print_area .pt-2{padding-top:3px!important}
            #thermal_receipt_print_area table{width:100%;table-layout:fixed;font-size:8.5px!important;font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWeight) || '700'}!important;color:#000!important}
            #thermal_receipt_print_area .thermal-receipt-items th,#thermal_receipt_print_area .thermal-receipt-items td{padding:2px 1px;overflow-wrap:anywhere;word-break:break-word;white-space:normal!important;color:#000!important;font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalWeight) || '700'}!important}
            #thermal_receipt_print_area .thermal-receipt-items td.thermal-receipt-selling-price,
            #thermal_receipt_print_area .thermal-receipt-items td.thermal-receipt-billed-amount{white-space:nowrap!important;overflow-wrap:normal!important;word-break:keep-all!important}
            #thermal_receipt_print_area .thermal-receipt-round-off-row{flex-wrap:nowrap!important;justify-content:space-between}
            #thermal_receipt_print_area .thermal-receipt-round-off-amount{white-space:nowrap!important;flex-shrink:0}
            #thermal_receipt_print_area .thermal-receipt-items th{line-height:1.1;font-weight:${(window.POS_BILLING_CONFIG && window.POS_BILLING_CONFIG.thermalBold) ? '800' : '600'}!important}
            #thermal_receipt_print_area .d-flex{gap:4px;flex-wrap:wrap}`;

    printWindow.document.open();
    printWindow.document.write('<!doctype html><html><head><title>' + (format === 'a4' ? 'Tax Invoice' : 'POS Receipt') + '</title><style>body{margin:0;padding:0}*{box-sizing:border-box} .w-100{width:100%}.d-block{display:block}.text-center{text-align:center}.text-end{text-align:right}.d-flex{display:flex;justify-content:space-between}.fw-bold{font-weight:700}.text-muted{color:#333}.text-danger{color:#b91c1c}.text-success{color:#047857}.border-bottom{border-bottom:1px solid #ccc}.pt-2{padding-top:8px}.py-2{padding-top:8px;padding-bottom:8px}.mb-0{margin-bottom:0}table{border-collapse:collapse}th,td{padding:3px 1px;vertical-align:top}hr{border:0;border-top:1px solid #bbb}' + pageStyles + '</style></head><body>' + printArea.outerHTML + '</body></html>');
    printWindow.onload = function() {
        printWindow.focus();
        printWindow.print();
        printWindow.onafterprint = function() {
            printWindow.close();
        };
    };
    printWindow.document.close();
}
