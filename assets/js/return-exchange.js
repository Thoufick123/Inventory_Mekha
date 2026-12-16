document.addEventListener('DOMContentLoaded', function() {
    const lookupForm = document.getElementById('shopReturnLookupForm');
    const lookupButton = document.getElementById('shop_return_lookup_button');
    const lookupStatus = document.getElementById('shop_return_lookup_status');
    const invoiceList = document.getElementById('shop_return_invoice_list');
    const returnForm = document.getElementById('shopReturnForm');
    const invoiceItemsBody = document.getElementById('shop_return_invoice_items');
    const replacementItemsBody = document.getElementById('shop_return_replacement_items');
    const replacementForm = document.getElementById('shop_return_replacement_form');
    const replacementSkuInput = document.getElementById('shop_return_replacement_sku');
    const replacementItems = [];
    let activeInvoice = null;
    let invoiceItems = [];
    let returnType = 'RETURN';
    let activeEditReturnId = 0;
    const initialEditReturnId = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.initialEditReturnId : 0);
    const todayDate = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.todayDate : '');
    const customerInvoicesUrl = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.customerInvoicesUrl : '');
    const invoiceDetailsUrl = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.invoiceDetailsUrl : '');
    const editDetailsUrl = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.editDetailsUrl : '');
    const replacementLookupUrl = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.replacementLookupUrl : '');
    const createReturnUrl = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.createReturnUrl : '');
    const updateReturnUrl = (window.RETURN_EXCHANGE_CONFIG ? window.RETURN_EXCHANGE_CONFIG.updateReturnUrl : '');

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function(character) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[character];
        });
    }

    function formatMoney(value) {
        return '₹' + (Number(value) || 0).toFixed(2);
    }

    function roundMoney(value) {
        return Math.round((Number(value) || 0) * 100) / 100;
    }

    function calculateReplacementAmounts(item, quantity) {
        const configuredRate = item.gst_rate === null || item.gst_rate === undefined || item.gst_rate === ''
            ? null
            : Number(item.gst_rate);
        const isExempt = activeInvoice && activeInvoice.gst_type === 'exempt';
        const gstRate = isExempt ? 0 : (configuredRate === null ? 0 : configuredRate);
        const priceMode = activeInvoice && activeInvoice.gst_price_mode === 'include' ? 'include' : 'exclude';
        const grossAmount = Math.round(Number(item.price) * quantity * 100) / 100;
        let taxAmount = 0;
        let totalAmount = grossAmount;

        if (priceMode === 'include' && gstRate > 0) {
            const taxableAmount = Math.round((grossAmount / (1 + gstRate / 100)) * 100) / 100;
            taxAmount = Math.round((grossAmount - taxableAmount) * 100) / 100;
        } else {
            taxAmount = Math.round((grossAmount * gstRate / 100) * 100) / 100;
            totalAmount = Math.round((grossAmount + taxAmount) * 100) / 100;
        }

        return {
            taxAmount: taxAmount,
            totalAmount: totalAmount,
            gstLabel: isExempt
                ? 'Exempt'
                : (configuredRate === null ? 'Not set' : gstRate.toFixed(2) + '%')
        };
    }

    function showFormError(message) {
        const error = document.getElementById('shop_return_form_error');
        error.textContent = message;
        error.classList.remove('d-none');
    }

    function clearFormError() {
        const error = document.getElementById('shop_return_form_error');
        error.textContent = '';
        error.classList.add('d-none');
    }

    function renderInvoices(invoices) {
        invoiceList.innerHTML = '';
        if (!invoices.length) {
            invoiceList.classList.add('d-none');
            lookupStatus.innerHTML = '<span class="text-warning">No POS bills or invoices found for this phone number or bill number.</span>';
            return;
        }

        lookupStatus.innerHTML = '<span class="text-primary fw-semibold">Found ' + invoices.length + ' invoice(s). Select a bill to continue.</span>';
        invoices.forEach(function(invoice) {
            const alreadyUsed = Number(invoice.already_used) === 1;
            const date = String(invoice.created_at || invoice.invoice_date || '').replace('T', ' ');
            const button = alreadyUsed
                ? '<button type="button" class="btn btn-sm btn-outline-secondary" disabled>Already Used</button>'
                : '<button type="button" class="btn btn-sm btn-outline-success" data-select-invoice="' + Number(invoice.invoice_id) + '">Select Bill</button>';
            const item = document.createElement('div');
            item.className = 'list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2';
            item.innerHTML =
                '<div class="font-monospace fw-semibold text-primary">' + escapeHtml(invoice.invoice_no) + '</div>' +
                '<div class="small text-muted flex-grow-1 text-md-end">' +
                    escapeHtml(invoice.customer_name) + ' · ' + escapeHtml(date) +
                    (invoice.concern_name ? ' · ' + escapeHtml(invoice.concern_name) : '') +
                '</div>' +
                '<strong class="text-success">' + formatMoney(invoice.net_amount) + '</strong>' +
                button;
            invoiceList.appendChild(item);
        });
        invoiceList.classList.remove('d-none');
    }

    async function lookupCustomerInvoices(event) {
        if (event) event.preventDefault();
        const searchTerm = document.getElementById('shop_return_phone').value.trim();
        if (!searchTerm) return;

        lookupButton.disabled = true;
        lookupStatus.innerHTML = '<span class="text-primary"><i class="bi bi-arrow-repeat me-1"></i>Searching POS bills and customer invoices...</span>';
        invoiceList.classList.add('d-none');
        try {
            const editQuery = activeEditReturnId ? '&edit_return_id=' + encodeURIComponent(activeEditReturnId) : '';
            const response = await fetch(customerInvoicesUrl + '?query=' + encodeURIComponent(searchTerm) + editQuery, {headers: {'Accept': 'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Invoice lookup failed.');
            renderInvoices(data.invoices || []);
        } catch (error) {
            lookupStatus.innerHTML = '<span class="text-danger">' + escapeHtml(error.message) + '</span>';
        } finally {
            lookupButton.disabled = false;
        }
    }

    function renderInvoiceItems() {
        if (!invoiceItems.length) {
            invoiceItemsBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">This invoice has no item lines.</td></tr>';
            return;
        }
        invoiceItemsBody.innerHTML = invoiceItems.map(function(item, index) {
            const pieceTag = item.tag_code ? String(item.tag_code) : '';
            const itemCode = pieceTag ? 'Piece Tag: ' + pieceTag : String(item.product_code || '');
            const invoiceScannedCodes = Array.isArray(item.invoice_scanned_codes) ? item.invoice_scanned_codes : [];
            const returnScannedCodes = Array.isArray(item.return_scanned_codes) ? item.return_scanned_codes : [];
            const returnCondition = item.return_condition || 'Good (Restock)';
            const label = escapeHtml(itemCode) + ' · ' + escapeHtml(item.product_name) +
                (item.size ? ' · Size: ' + escapeHtml(item.size) : '');
            return '<tr data-invoice-line="' + index + '" data-sku="' + escapeHtml(item.product_code) + '" data-tag-code="' + escapeHtml(item.tag_code) + '">' +
                '<td><strong class="d-block">' + label + '</strong><small class="text-muted d-block">Product Code: ' + escapeHtml(item.product_code) + '</small>' +
                    (invoiceScannedCodes.length ? '<small class="text-muted d-block">Invoice scanned: ' + escapeHtml(invoiceScannedCodes.join(', ')) + '</small>' : '') +
                    '<small class="text-primary d-block shop-return-scanned-code ' + (returnScannedCodes.length ? '' : 'd-none') + '">' +
                        (returnScannedCodes.length ? 'Return scanned: ' + escapeHtml(returnScannedCodes.join(', ')) : '') +
                    '</small></td>' +
                '<td class="text-center">' + Number(item.sold_qty) + '</td>' +
                '<td class="text-center"><input type="number" class="form-control form-control-sm text-center shop-return-qty" min="0" max="' + Number(item.sold_qty) + '" step="1" value="' + Number(item.return_qty || 0) + '" aria-label="Return quantity for ' + escapeHtml(item.product_code) + '"></td>' +
                '<td><select class="form-select form-select-sm shop-return-condition" aria-label="Condition for ' + escapeHtml(item.product_code) + '">' +
                    '<option value="Good (Restock)" ' + (returnCondition === 'Good (Restock)' ? 'selected' : '') + '>Good (Restock)</option>' +
                    '<option value="Damaged (Do Not Restock)" ' + (returnCondition === 'Damaged (Do Not Restock)' ? 'selected' : '') + '>Damaged (Do Not Restock)</option>' +
                '</select></td>' +
                '<td class="text-end font-monospace">' + formatMoney(item.paid_unit_price) + '</td>' +
                '<td class="text-end fw-bold font-monospace shop-return-line-credit">₹0.00</td>' +
            '</tr>';
        }).join('');
        document.getElementById('shop_return_selected_count').textContent = '0 of ' + invoiceItems.length + ' line item(s) · 0 pcs';
    }

    function renderReplacementItems() {
        if (!replacementItems.length) {
            replacementItemsBody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Scan a replacement product from shop stock.</td></tr>';
            return;
        }
        replacementItemsBody.innerHTML = replacementItems.map(function(item, index) {
            const scannedCodes = Array.isArray(item.scanned_codes) ? item.scanned_codes : [];
            const lineAmounts = calculateReplacementAmounts(item, Number(item.qty));
            return '<tr data-replacement-index="' + index + '">' +
                '<td><strong class="d-block">' + escapeHtml(item.name) + '</strong><small class="text-muted font-monospace d-block">' + escapeHtml(item.product_code) + '</small>' +
                    (scannedCodes.length ? '<small class="text-primary font-monospace d-block">Scanned: ' + escapeHtml(scannedCodes.join(', ')) + '</small>' : '') + '</td>' +
                '<td class="text-center">' + Number(item.available_qty) + '</td>' +
                '<td class="text-center"><input type="number" class="form-control form-control-sm text-center shop-replacement-qty" min="0" max="' + Number(item.available_qty) + '" step="1" value="' + Number(item.qty) + '" aria-label="Replacement quantity for ' + escapeHtml(item.product_code) + '"></td>' +
                '<td class="text-end font-monospace">' + formatMoney(item.price) + '</td>' +
                '<td class="text-end"><span class="shop-replacement-gst-rate">' + escapeHtml(lineAmounts.gstLabel) + '</span><small class="d-block text-muted shop-replacement-gst-amount">' + formatMoney(lineAmounts.taxAmount) + '</small></td>' +
                '<td class="text-end fw-bold font-monospace">' + formatMoney(lineAmounts.totalAmount) + '</td>' +
                '<td><button type="button" class="btn btn-sm btn-link text-danger p-0 shop-remove-replacement" aria-label="Remove ' + escapeHtml(item.product_code) + '"><i class="bi bi-x-circle"></i></button></td>' +
            '</tr>';
        }).join('');
    }

    function setReturnType(type) {
        if (type === 'RETURN' && returnType === 'EXCHANGE') {
            replacementItems.length = 0;
            renderReplacementItems();
        }
        returnType = type;
        document.getElementById('shop_return_type').value = type;
        document.getElementById('shop_return_payment_section').classList.toggle('d-none', type !== 'RETURN');
        document.getElementById('shop_return_replacement_section').classList.toggle('d-none', type !== 'EXCHANGE');
        if (type === 'EXCHANGE') {
            document.getElementById('shop_return_settlement_mode').value = 'Exchange Adjustment';
        } else {
            const selectedPayment = document.querySelector('.shop-return-payment.active');
            document.getElementById('shop_return_settlement_mode').value = selectedPayment
                ? selectedPayment.getAttribute('data-settlement')
                : 'Cash';
        }
        document.querySelectorAll('.shop-return-action').forEach(function(button) {
            button.classList.toggle('active', button.getAttribute('data-return-type') === type);
        });
        updateReturnTotals();
    }

    function updateReturnTotals() {
        let returnAmount = 0;
        let selectedLineCount = 0;
        let selectedQty = 0;
        invoiceItemsBody.querySelectorAll('tr[data-invoice-line]').forEach(function(row) {
            const index = Number(row.getAttribute('data-invoice-line'));
            const item = invoiceItems[index];
            const qtyInput = row.querySelector('.shop-return-qty');
            const quantity = Math.min(Number(item.sold_qty), Math.max(0, Number(qtyInput.value) || 0));
            const lineCredit = quantity * Number(item.paid_unit_price);
            row.querySelector('.shop-return-line-credit').textContent = formatMoney(lineCredit);
            returnAmount += lineCredit;
            if (quantity > 0) {
                selectedLineCount += 1;
                selectedQty += quantity;
            }
        });

        let replacementAmount = 0;
        replacementItemsBody.querySelectorAll('tr[data-replacement-index]').forEach(function(row) {
            const index = Number(row.getAttribute('data-replacement-index'));
            const item = replacementItems[index];
            const qtyInput = row.querySelector('.shop-replacement-qty');
            item.qty = Math.min(Number(item.available_qty), Math.max(0, Number(qtyInput.value) || 0));
            const lineAmounts = calculateReplacementAmounts(item, item.qty);
            row.querySelector('.shop-replacement-gst-rate').textContent = lineAmounts.gstLabel;
            row.querySelector('.shop-replacement-gst-amount').textContent = formatMoney(lineAmounts.taxAmount);
            row.children[5].textContent = formatMoney(lineAmounts.totalAmount);
            replacementAmount += lineAmounts.totalAmount;
        });

        document.getElementById('shop_return_selected_count').textContent =
            selectedLineCount + ' of ' + invoiceItems.length + ' line item(s) · ' + selectedQty + ' pcs';
        document.getElementById('shop_return_paid_total').textContent = '-' + formatMoney(returnAmount);
        document.getElementById('shop_return_replacement_total').textContent = '+' + formatMoney(replacementAmount);
        updateBillPreview();
        const balance = document.getElementById('shop_return_balance');
        if (returnType === 'RETURN') {
            balance.textContent = 'Refund Customer: ' + formatMoney(returnAmount);
            balance.className = 'text-danger';
        } else {
            const difference = replacementAmount - returnAmount;
            if (difference > 0) {
                balance.textContent = 'Customer Pays Extra: ' + formatMoney(difference);
                balance.className = 'text-primary';
            } else if (difference < 0) {
                balance.textContent = 'Refund Customer: ' + formatMoney(Math.abs(difference));
                balance.className = 'text-danger';
            } else {
                balance.textContent = 'Even Exchange (' + formatMoney(returnAmount) + ')';
                balance.className = 'text-success';
            }

        }
    }

    function updateBillPreview() {
                const preview = document.getElementById('shop_return_bill_preview');
                if (!preview) return;
                preview.classList.toggle('d-none', returnType !== 'EXCHANGE');
                if (!activeInvoice || returnType !== 'EXCHANGE') return;

                const previewRows = [];
                let taxableSubtotal = 0;
                let taxTotal = 0;
                let originalTaxableSubtotal = 0;
                let retainedOriginalTaxable = 0;

                invoiceItems.forEach(function(item) {
                    const soldQty = Number(item.sold_qty) || 0;
                    originalTaxableSubtotal += Number(item.total_price) || 0;
                    const row = invoiceItemsBody.querySelector('tr[data-invoice-line="' + invoiceItems.indexOf(item) + '"]');
                    const returnQty = row ? Math.min(soldQty, Math.max(0, Number(row.querySelector('.shop-return-qty').value) || 0)) : 0;
                    const remainingQty = Math.max(0, soldQty - returnQty);
                    if (remainingQty <= 0) return;

                    const ratio = soldQty > 0 ? remainingQty / soldQty : 0;
                    const lineTaxable = roundMoney((Number(item.total_price) || 0) * ratio);
                    const recordedTax = item.gst_amount === null || item.gst_amount === ''
                        ? NaN
                        : Number(item.gst_amount);
                    const fallbackTax = lineTaxable * (Number(item.gst_rate) || 0) / 100;
                    const lineTax = roundMoney((Number.isFinite(recordedTax) ? recordedTax : fallbackTax) * ratio);
                    const lineTotal = roundMoney(lineTaxable + lineTax);
                    taxableSubtotal += lineTaxable;
                    taxTotal += lineTax;
                    retainedOriginalTaxable += lineTaxable;
                    previewRows.push({
                        name: item.product_name,
                        action: 'Retained',
                        code: item.product_code,
                        hsn: item.hsn_code || '-',
                        qty: remainingQty,
                        mrp: Number(item.mrp_price) || 0,
                        selling: Number(item.unit_price) || 0,
                        gstRate: Number(item.gst_rate) || 0,
                        tax: lineTax,
                        taxable: lineTaxable,
                        total: lineTotal
                    });
                });

                replacementItems.forEach(function(item) {
                    const qty = Number(item.qty) || 0;
                    if (qty <= 0) return;
                    const amounts = calculateReplacementAmounts(item, qty);
                    const taxable = roundMoney(amounts.totalAmount - amounts.taxAmount);
                    taxableSubtotal += taxable;
                    taxTotal += amounts.taxAmount;
                    previewRows.push({
                        name: item.name,
                        action: 'Replacement',
                        code: item.product_code,
                        hsn: item.hsn_code || '-',
                        qty: qty,
                        mrp: Number(item.mrp) || 0,
                        selling: Number(item.price) || 0,
                        gstRate: amounts.gstLabel,
                        tax: amounts.taxAmount,
                        taxable: taxable,
                        total: amounts.totalAmount
                    });
                });

                const originalDiscount = Number(activeInvoice.discount_amount) || 0;
                const discountRatio = originalTaxableSubtotal > 0 ? retainedOriginalTaxable / originalTaxableSubtotal : 0;
                const adjustedDiscount = roundMoney(Math.min(originalDiscount, originalDiscount * discountRatio));
                const shipping = Number(activeInvoice.shipping_amount) || 0;
                const newBillTotal = roundMoney(taxableSubtotal + taxTotal + shipping - adjustedDiscount);

                document.getElementById('shop_return_preview_customer').textContent = activeInvoice.customer_name || '-';
                document.getElementById('shop_return_preview_address').textContent = activeInvoice.customer_address
                    ? ' · ' + activeInvoice.customer_address
                    : '';
                document.getElementById('shop_return_preview_items').innerHTML = previewRows.length
                    ? previewRows.map(function(row) {
                        const gstLabel = typeof row.gstRate === 'string'
                            ? row.gstRate
                            : (row.gstRate > 0 ? row.gstRate.toFixed(2) + '%' : 'Exempt');
                        return '<tr>' +
                            '<td><span class="badge ' + (row.action === 'Retained' ? 'bg-secondary-subtle text-secondary' : 'bg-primary-subtle text-primary') + ' mb-1">' + escapeHtml(row.action) + '</span><strong class="d-block">' + escapeHtml(row.name) + '</strong><small class="text-muted font-monospace">' + escapeHtml(row.code) + '</small></td>' +
                            '<td class="font-monospace">' + escapeHtml(row.hsn) + '</td>' +
                            '<td class="text-center">' + Number(row.qty) + '</td>' +
                            '<td class="text-end">' + formatMoney(row.mrp) + '</td>' +
                            '<td class="text-end">' + formatMoney(row.selling) + '</td>' +
                            '<td class="text-end">' + escapeHtml(gstLabel) + '<small class="d-block text-muted">' + formatMoney(row.tax) + '</small></td>' +
                            '<td class="text-end fw-bold">' + (row.action === 'Replacement' ? '+' : '') + formatMoney(row.total) + '</td>' +
                        '</tr>';
                    }).join('')
                    : '<tr><td colspan="7" class="text-center text-muted py-3">Select returned quantities and add a replacement product.</td></tr>';
                document.getElementById('shop_return_preview_subtotal').textContent = formatMoney(taxableSubtotal);
                document.getElementById('shop_return_preview_tax').textContent = formatMoney(taxTotal);
                document.getElementById('shop_return_preview_discount').textContent = formatMoney(adjustedDiscount);
                document.getElementById('shop_return_preview_shipping').textContent = formatMoney(shipping);
                document.getElementById('shop_return_preview_total').textContent = formatMoney(newBillTotal);
    }

    async function loadInvoice(invoiceId, editData = null) {
        clearFormError();
        lookupStatus.innerHTML = '<span class="text-primary">Loading invoice items...</span>';
        try {
            let data = editData;
            if (!data) {
                const editQuery = activeEditReturnId ? '&edit_return_id=' + encodeURIComponent(activeEditReturnId) : '';
                const response = await fetch(invoiceDetailsUrl + '?invoice_id=' + encodeURIComponent(invoiceId) + editQuery, {headers: {'Accept': 'application/json'}});
                data = await response.json();
                if (!response.ok || !data.success) throw new Error(data.message || 'Could not load invoice.');
            }
            activeInvoice = data.invoice;
            invoiceItems = data.items || [];
            const isEditing = activeEditReturnId > 0;
            if (!isEditing || editData) {
                replacementItems.length = 0;
            }
            document.getElementById('shop_return_invoice_id').value = activeInvoice.id;
            document.getElementById('shop_return_customer_id').value = activeInvoice.customer_id;
            document.getElementById('shop_return_concern_id').value = activeInvoice.concern_id;
            document.getElementById('shop_return_summary_invoice').textContent = activeInvoice.invoice_no;
            document.getElementById('shop_return_summary_customer').textContent = activeInvoice.customer_name + ' · ' + activeInvoice.customer_phone;
            document.getElementById('shop_return_summary_date').textContent = activeInvoice.invoice_date;
            document.getElementById('shop_return_summary_total').textContent = formatMoney(activeInvoice.net_amount);
            if (editData) {
                const currentReturn = editData.return;
                activeEditReturnId = Number(currentReturn.id);
                document.getElementById('shop_return_id').value = activeEditReturnId;
                document.getElementById('shop_return_date').value = String(currentReturn.return_date || '').substring(0, 10);
                document.getElementById('shop_return_reason').value = currentReturn.reason || '';
                document.getElementById('shop_return_settlement_reference_input').value = currentReturn.settlement_reference || '';
                document.getElementById('shop_return_photo_url').value = currentReturn.photo_url || '';
                returnType = currentReturn.type || 'RETURN';
                document.getElementById('shop_return_settlement_mode').value = currentReturn.settlement_mode || 'Cash';
                replacementItems.push(...(editData.out_items || []));
                document.getElementById('shop_return_change_invoice').classList.remove('d-none');
                document.getElementById('modalShopReturnTitle').textContent = 'Edit Return / Exchange';
                document.getElementById('shop_return_process_button').innerHTML = '<i class="bi bi-check2-circle me-1"></i> Save Return / Exchange';
                returnForm.action = updateReturnUrl;
            } else if (!isEditing) {
                activeEditReturnId = 0;
                document.getElementById('shop_return_id').value = '';
                document.getElementById('shop_return_date').value = todayDate;
                document.getElementById('shop_return_reason').value = '';
                document.getElementById('shop_return_settlement_reference_input').value = '';
                document.getElementById('shop_return_photo_url').value = '';
                document.getElementById('shop_return_settlement_mode').value = 'Cash';
                document.getElementById('shop_return_change_invoice').classList.add('d-none');
                document.getElementById('modalShopReturnTitle').textContent = 'Step 2: Select Items & Action Type';
                document.getElementById('shop_return_process_button').innerHTML = '<i class="bi bi-check2-circle me-1"></i> Process Shop Return / Exchange';
                returnForm.action = createReturnUrl;
            } else {
                document.getElementById('shop_return_change_invoice').classList.remove('d-none');
            }
            document.querySelectorAll('.shop-return-payment').forEach(function(button) {
                button.classList.toggle('active', button.getAttribute('data-settlement') === document.getElementById('shop_return_settlement_mode').value);
            });
            renderInvoiceItems();
            renderReplacementItems();
            setReturnType(returnType);
            lookupStatus.innerHTML = '<span class="text-success">Invoice loaded. Select the items being returned.</span>';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalShopReturn')).show();
        } catch (error) {
            lookupStatus.innerHTML = '<span class="text-danger">' + escapeHtml(error.message) + '</span>';
        }
    }

    async function addReplacement() {
        if (!activeInvoice) return;
        const sku = replacementSkuInput.value.trim();
        if (!sku) return;
        clearFormError();
        const button = document.getElementById('shop_return_add_replacement');
        button.disabled = true;
        try {
            const returnQuery = activeEditReturnId ? '&return_id=' + encodeURIComponent(activeEditReturnId) : '';
            const url = replacementLookupUrl + '?invoice_id=' + encodeURIComponent(activeInvoice.id) + '&sku=' + encodeURIComponent(sku) + returnQuery;
            const response = await fetch(url, {headers: {'Accept': 'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Replacement product lookup failed.');
            const variant = data.variant;
            if (Number(variant.available_qty) <= 0) throw new Error('Replacement product has no good available shop stock.');
            const existing = replacementItems.find(function(item) { return Number(item.id) === Number(variant.id); });
            if (existing) {
                if (Number(existing.qty) + 1 > Number(existing.available_qty)) throw new Error('Requested replacement quantity exceeds available stock.');
                existing.qty = Number(existing.qty) + 1;
                if (!Array.isArray(existing.scanned_codes)) existing.scanned_codes = [];
                existing.scanned_codes.push(sku);
            } else {
                replacementItems.push({
                    id: Number(variant.id),
                    product_code: variant.product_code,
                    name: variant.name,
                    size: variant.size,
                    price: Number(variant.price),
                    mrp: Number(variant.mrp) || 0,
                    hsn_code: variant.hsn_code || '',
                    gst_rate: variant.gst_rate === null || variant.gst_rate === undefined
                        ? null
                        : Number(variant.gst_rate),
                    available_qty: Number(variant.available_qty),
                    qty: 1,
                    scanned_codes: [sku]
                });
            }
            replacementSkuInput.value = '';
            renderReplacementItems();
            updateReturnTotals();
        } catch (error) {
            showFormError(error.message);
        } finally {
            button.disabled = false;
            replacementSkuInput.focus();
        }
    }

    lookupForm.addEventListener('submit', lookupCustomerInvoices);
    document.getElementById('shop_return_change_invoice').addEventListener('click', function() {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalShopReturn')).hide();
        lookupStatus.innerHTML = '<span class="text-primary">Choose the invoice to keep or change for this return.</span>';
        document.getElementById('shop_return_phone').focus();
    });
    invoiceList.addEventListener('click', function(event) {
        const button = event.target.closest('[data-select-invoice]');
        if (button) loadInvoice(button.getAttribute('data-select-invoice'));
    });
    document.querySelectorAll('.shop-return-action').forEach(function(button) {
        button.addEventListener('click', function() {
            setReturnType(button.getAttribute('data-return-type'));
        });
    });
    document.querySelectorAll('.shop-return-payment').forEach(function(button) {
        button.addEventListener('click', function() {
            document.querySelectorAll('.shop-return-payment').forEach(function(option) {
                option.classList.toggle('active', option === button);
            });
            document.getElementById('shop_return_settlement_mode').value = button.getAttribute('data-settlement');
        });
    });
    invoiceItemsBody.addEventListener('input', updateReturnTotals);
    invoiceItemsBody.addEventListener('change', updateReturnTotals);
    document.getElementById('shop_return_scan_item').addEventListener('click', function() {
        const scannedCode = document.getElementById('shop_return_item_search').value.trim();
        const scanCode = scannedCode.toUpperCase();
        if (!scanCode) return;
        const matchingIndexes = [];
        invoiceItems.forEach(function(item, index) {
            const codes = [item.product_code, item.tag_code, item.variant_id].concat(
                Array.isArray(item.invoice_scanned_codes) ? item.invoice_scanned_codes : []
            );
            if (codes.some(function(code) { return String(code || '').trim().toUpperCase() === scanCode; })) {
                matchingIndexes.push(index);
            }
        });
        if (!matchingIndexes.length) {
            showFormError('This SKU or product tag is not on the selected invoice.');
            return;
        }
        const index = matchingIndexes.find(function(lineIndex) {
            const input = invoiceItemsBody.querySelectorAll('.shop-return-qty')[lineIndex];
            return Number(input.value) < Number(input.max);
        });
        if (index === undefined) {
            showFormError('The full sold quantity is already selected for this invoice item.');
            return;
        }
        clearFormError();
        invoiceItemsBody.querySelectorAll('.shop-return-scanned-row').forEach(function(row) {
            row.classList.remove('shop-return-scanned-row');
        });
        const scannedRow = invoiceItemsBody.querySelector('tr[data-invoice-line="' + index + '"]');
        scannedRow.classList.add('shop-return-scanned-row');
        scannedRow.scrollIntoView({behavior: 'smooth', block: 'center'});
        const input = invoiceItemsBody.querySelectorAll('.shop-return-qty')[index];
        input.value = Number(input.value) + 1;
        const item = invoiceItems[index];
        if (!Array.isArray(item.return_scanned_codes)) item.return_scanned_codes = [];
        item.return_scanned_codes.push(scannedCode);
        const scanDetails = scannedRow.querySelector('.shop-return-scanned-code');
        scanDetails.textContent = 'Return scanned: ' + item.return_scanned_codes.join(', ');
        scanDetails.classList.remove('d-none');
        document.getElementById('shop_return_item_search').value = '';
        updateReturnTotals();
        document.getElementById('shop_return_item_search').focus();
    });
    document.getElementById('shop_return_item_search').addEventListener('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            document.getElementById('shop_return_scan_item').click();
        }
    });
    document.getElementById('shop_return_add_replacement').addEventListener('click', addReplacement);
    replacementSkuInput.addEventListener('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            addReplacement();
        }
    });
    replacementItemsBody.addEventListener('input', updateReturnTotals);
    replacementItemsBody.addEventListener('click', function(event) {
        const button = event.target.closest('.shop-remove-replacement');
        if (!button) return;
        const row = button.closest('tr[data-replacement-index]');
        replacementItems.splice(Number(row.getAttribute('data-replacement-index')), 1);
        renderReplacementItems();
        updateReturnTotals();
        syncReturnAvailableStockCheckboxes();
    });

    const returnFilterIds = ['returnFilterCategory', 'returnFilterSubcategory', 'returnFilterProduct', 'returnFilterAttribute', 'returnFilterPrice'];
    function populateReturnFilterDatalist(listId, values) {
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

    function syncReturnAvailableStockCheckboxes() {
        const rows = Array.from(document.querySelectorAll('#returnAvailableStockTbody tr.return-stock-row'));
        let visibleCount = 0;
        let checkedVisibleCount = 0;
        rows.forEach(row => {
            const vid = String(row.dataset.variantId || '');
            const cb = row.querySelector('.return-stock-row-check');
            if (!cb) return;
            cb.checked = replacementItems.some(it => String(it.id) === vid);
            if (row.style.display !== 'none') {
                visibleCount++;
                if (cb.checked) checkedVisibleCount++;
            }
        });
        const selectAll = document.getElementById('returnStockSelectAll');
        if (selectAll) {
            selectAll.checked = visibleCount > 0 && checkedVisibleCount === visibleCount;
            selectAll.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < visibleCount;
        }
    }

    function filterReturnAvailableStocks() {
        const rows = Array.from(document.querySelectorAll('#returnAvailableStockTbody tr.return-stock-row'));
        const activeConcernId = activeInvoice ? Number(activeInvoice.concern_id || 0) : 0;
        const qCat = (document.getElementById('returnFilterCategory')?.value || '').trim().toLowerCase();
        const qSub = (document.getElementById('returnFilterSubcategory')?.value || '').trim().toLowerCase();
        const qProd = (document.getElementById('returnFilterProduct')?.value || '').trim().toLowerCase();
        const qAttr = (document.getElementById('returnFilterAttribute')?.value || '').trim().toLowerCase();
        const qPrice = (document.getElementById('returnFilterPrice')?.value || '').trim().toLowerCase();

        const cats = [], subs = [], prods = [], attrs = [], prices = [];
        let visibleCount = 0;

        rows.forEach(row => {
            const rowConcernId = Number(row.dataset.concernId || 0);
            if (activeConcernId > 0 && rowConcernId !== activeConcernId) {
                row.style.display = 'none';
                return;
            }
            const oCat = row.dataset.category || '';
            const oSub = row.dataset.subcategory || '';
            const oName = row.dataset.name || '';
            const oSku = row.dataset.sku || '';
            const oFullCode = row.dataset.fullCode || '';
            const oAttr = row.dataset.attributes || '';
            const oSize = row.dataset.size || '';
            const oPrice = row.dataset.price || '';

            if (oCat) cats.push(oCat);
            if (oSub && (!qCat || oCat.toLowerCase().includes(qCat))) subs.push(oSub);
            if (oName) prods.push(oName);
            if (oAttr) {
                oAttr.split(',').forEach(part => { const t = part.trim(); if (t) attrs.push(t); });
            } else if (oSize) {
                attrs.push(oSize);
            }
            if (oPrice) prices.push(oPrice);

            const isVisible = (!qCat || oCat.toLowerCase().includes(qCat))
                && (!qSub || oSub.toLowerCase().includes(qSub))
                && (!qProd || oName.toLowerCase().includes(qProd) || oSku.toLowerCase().includes(qProd) || oFullCode.toLowerCase().includes(qProd))
                && (!qAttr || oAttr.toLowerCase().includes(qAttr) || oSize.toLowerCase().includes(qAttr))
                && (!qPrice || oPrice.toLowerCase().includes(qPrice));
            row.style.display = isVisible ? '' : 'none';
            if (isVisible) visibleCount++;
        });

        populateReturnFilterDatalist('returnFilterCategoryList', cats);
        populateReturnFilterDatalist('returnFilterSubcategoryList', subs);
        populateReturnFilterDatalist('returnFilterProductList', prods);
        populateReturnFilterDatalist('returnFilterAttributeList', attrs);
        populateReturnFilterDatalist('returnFilterPriceList', prices);

        const badge = document.getElementById('returnAvailableMatchCount');
        if (badge) badge.textContent = `${visibleCount} ${visibleCount === 1 ? 'item' : 'items'}`;
        const emptyRow = document.getElementById('returnAvailableEmptyRow');
        if (emptyRow) emptyRow.style.display = visibleCount === 0 ? '' : 'none';
        syncReturnAvailableStockCheckboxes();
    }

    function addOrRemoveReturnRow(row, shouldAdd) {
        const vid = Number(row.dataset.variantId || 0);
        if (!vid) return;
        const cb = row.querySelector('.return-stock-row-check');
        const idx = replacementItems.findIndex(it => Number(it.id) === vid);
        if (shouldAdd) {
            if (idx === -1) {
                const maxStock = Math.max(0, Number(row.dataset.stock || 0));
                if (maxStock <= 0) {
                    if (cb) cb.checked = false;
                    return;
                }
                const fullCode = row.dataset.fullCode || row.dataset.sku || '';
                replacementItems.push({
                    id: vid,
                    product_code: row.dataset.sku || fullCode,
                    name: row.dataset.name || '',
                    size: row.dataset.size || 'Free',
                    price: Number(row.dataset.price || 0),
                    mrp: Number(row.dataset.mrp || 0),
                    hsn_code: row.dataset.hsn || '',
                    gst_rate: Number(row.dataset.gst || 0),
                    available_qty: maxStock,
                    qty: 1,
                    scanned_codes: fullCode ? [fullCode] : []
                });
            }
            if (cb) cb.checked = true;
        } else {
            if (idx !== -1) replacementItems.splice(idx, 1);
            if (cb) cb.checked = false;
        }
    }

    returnFilterIds.forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', filterReturnAvailableStocks);
            el.addEventListener('change', filterReturnAvailableStocks);
        }
    });
    document.getElementById('btnClearReturnStockFilters')?.addEventListener('click', () => {
        returnFilterIds.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        filterReturnAvailableStocks();
    });
    document.getElementById('returnAvailableStockTbody')?.addEventListener('click', (e) => {
        const row = e.target.closest('tr.return-stock-row');
        if (!row) return;
        const cb = row.querySelector('.return-stock-row-check');
        if (!cb) return;
        if (e.target !== cb) cb.checked = !cb.checked;
        addOrRemoveReturnRow(row, cb.checked);
        renderReplacementItems();
        updateReturnTotals();
        syncReturnAvailableStockCheckboxes();
    });
    document.getElementById('returnStockSelectAll')?.addEventListener('change', (e) => {
        const checked = Boolean(e.target.checked);
        document.querySelectorAll('#returnAvailableStockTbody tr.return-stock-row').forEach(row => {
            if (row.style.display === 'none') return;
            addOrRemoveReturnRow(row, checked);
        });
        renderReplacementItems();
        updateReturnTotals();
        syncReturnAvailableStockCheckboxes();
    });
    const modalReturnStocksEl = document.getElementById('modalReturnAvailableStocks');
    const modalShopReturnEl = document.getElementById('modalShopReturn');
    let reopenShopReturnAfterStocks = false;
    document.getElementById('btnOpenReturnAvailableStocks')?.addEventListener('click', () => {
        if (!modalReturnStocksEl || typeof bootstrap === 'undefined') return;
        reopenShopReturnAfterStocks = Boolean(modalShopReturnEl && modalShopReturnEl.classList.contains('show'));
        bootstrap.Modal.getOrCreateInstance(modalReturnStocksEl).show();
    });
    modalReturnStocksEl?.addEventListener('show.bs.modal', filterReturnAvailableStocks);
    modalReturnStocksEl?.addEventListener('shown.bs.modal', () => {
        const backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length > 1) {
            backdrops[backdrops.length - 1].style.zIndex = '1060';
        }
    });
    modalReturnStocksEl?.addEventListener('hidden.bs.modal', () => {
        if (reopenShopReturnAfterStocks && modalShopReturnEl) {
            reopenShopReturnAfterStocks = false;
            if (!modalShopReturnEl.classList.contains('show')) {
                bootstrap.Modal.getOrCreateInstance(modalShopReturnEl).show();
            } else {
                document.body.classList.add('modal-open');
            }
        }
    });
    returnForm.addEventListener('submit', function(event) {
        clearFormError();
        const inItems = [];
        invoiceItemsBody.querySelectorAll('tr[data-invoice-line]').forEach(function(row) {
            const index = Number(row.getAttribute('data-invoice-line'));
            const item = invoiceItems[index];
            const qty = Number(row.querySelector('.shop-return-qty').value) || 0;
            if (qty > 0) {
                inItems.push({
                    invoice_item_id: Number(item.invoice_item_id),
                    variant_id: Number(item.variant_id),
                    qty: qty,
                    condition_state: row.querySelector('.shop-return-condition').value,
                    scanned_codes: Array.isArray(item.return_scanned_codes) ? item.return_scanned_codes : []
                });
            }
        });
        const outItems = replacementItems.filter(function(item) { return Number(item.qty) > 0; }).map(function(item) {
            return {
                variant_id: item.id,
                qty: Number(item.qty),
                unit_price: Number(item.price),
                scanned_codes: Array.isArray(item.scanned_codes) ? item.scanned_codes : []
            };
        });
        if (!activeInvoice || inItems.length === 0) {
            event.preventDefault();
            showFormError('Select at least one invoice item and enter a return quantity.');
            return;
        }
        if (returnType === 'EXCHANGE' && outItems.length === 0) {
            event.preventDefault();
            showFormError('Scan at least one replacement product for this exchange.');
            return;
        }
        document.getElementById('shop_return_in_items').value = JSON.stringify(inItems);
        document.getElementById('shop_return_out_items').value = JSON.stringify(outItems);
        document.getElementById('shop_return_settlement_reference').value = document.getElementById('shop_return_settlement_reference_input').value.trim();
        document.getElementById('shop_return_process_button').disabled = true;
    });

    async function openRmaForEdit(returnId) {
        activeEditReturnId = Number(returnId) || 0;
        if (!activeEditReturnId) return;
        lookupStatus.innerHTML = '<span class="text-primary"><i class="bi bi-arrow-repeat me-1"></i>Loading return details for editing...</span>';
        try {
            const response = await fetch(editDetailsUrl + encodeURIComponent(activeEditReturnId), {headers: {'Accept': 'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Could not load this return.');
            await loadInvoice(data.invoice.id, data);
        } catch (error) {
            lookupStatus.innerHTML = '<span class="text-danger">' + escapeHtml(error.message) + '</span>';
            activeEditReturnId = 0;
        }
    }

    if (initialEditReturnId > 0) {
        openRmaForEdit(initialEditReturnId);
    }
});

function openViewReturnModal(r) {
    if (!r) return;
    document.getElementById('view_return_no').innerText = r.return_no || '';
    document.getElementById('view_return_customer').innerText = r.customer_name || '-';
    document.getElementById('view_return_variant').innerText = r.returned_variant_name || '-';
    document.getElementById('view_return_sku').innerText = r.returned_product_code || '-';
    document.getElementById('view_return_qty').innerText = '+' + parseFloat(r.returned_qty || 0).toLocaleString('en-IN', {minimumFractionDigits: 2});
    document.getElementById('view_return_date').innerText = r.return_date ? r.return_date.substring(0, 10) : '-';
    document.getElementById('view_return_reason').innerText = r.reason || 'None specified';

    const typeBadge = document.getElementById('view_return_type_badge');
    const excRow = document.getElementById('view_exchange_row');
    if (r.type === 'exchange') {
        typeBadge.className = 'badge bg-info text-dark';
        typeBadge.innerText = 'EXCHANGE';
        if (excRow) {
            excRow.style.display = 'flex';
            document.getElementById('view_exchange_info').innerText = (r.exchange_variant_name || '') + ' (-' + (r.exchange_qty || 0) + ')';
        }
    } else {
        typeBadge.className = 'badge bg-secondary';
        typeBadge.innerText = 'RETURN';
        if (excRow) excRow.style.display = 'none';
    }

    const modal = new bootstrap.Modal(document.getElementById('modalViewReturn'));
    modal.show();
}

function openEditReturnModal(r) {
    if (!r) return;
    document.getElementById('edit_return_id').value = r.id || '';
    document.getElementById('edit_return_no').value = r.return_no || '';
    document.getElementById('edit_return_date').value = r.return_date ? r.return_date.substring(0, 10) : '';
    document.getElementById('edit_return_reason').value = r.reason || '';

    const modal = new bootstrap.Modal(document.getElementById('modalEditReturn'));
    modal.show();
}

function printReturnReceiptArea(format) {
    if (!['a4', 'pos'].includes(format)) return;
    const printArea = document.getElementById(format === 'a4' ? 'a4_return_invoice_print_area' : 'thermal_return_receipt_print_area');
    if (!printArea) return;

    const printWindow = window.open('', '_blank', 'width=900,height=700');
    if (!printWindow) {
        alert('Please allow pop-ups to print this receipt.');
        return;
    }

    const pageStyles = format === 'a4'
        ? `@page{size:A4 portrait;margin:10mm}
            body{font-family:Arial,sans-serif;color:#111;font-size:10pt}
            #a4_return_invoice_print_area{display:block!important;width:100%;max-width:190mm;margin:auto;padding:0!important;border:0!important;background:#fff!important;font-family:Arial,sans-serif!important;font-size:10pt!important}
            .a4-invoice-header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #222;padding-bottom:12px;margin-bottom:16px}
            .a4-invoice-brand{display:flex;align-items:flex-start;gap:10px;margin-bottom:6px}
            .a4-invoice-brand img{max-height:55px;max-width:110px;object-fit:contain;flex:0 0 auto}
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
            .a4-invoice-items th{background:#f1f5f9;text-align:left}
            .a4-invoice-items .number{text-align:right;white-space:nowrap}
            .a4-invoice-items small{display:block;color:#555}
            .a4-invoice-summary{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:18px}
            .a4-invoice-summary>table{width:44%;border-collapse:collapse}
            .a4-invoice-summary th,.a4-invoice-summary td{padding:5px 8px;border-bottom:1px solid #ccc;text-align:right}
            .a4-invoice-summary th{text-align:left}
            .a4-invoice-total th,.a4-invoice-total td{font-weight:bold;font-size:12pt;border-top:2px solid #222}
            .a4-invoice-discount{font-size:9pt;color:#444}
            .a4-return-section{border-top:2px dashed #444;padding-top:14px;margin-top:14px}
            .a4-return-section h3{font-size:12pt;text-transform:uppercase;margin:0 0 8px}
            .a4-invoice-footer{display:flex;justify-content:space-between;align-items:flex-end;border-top:1px solid #888;margin-top:36px;padding-top:10px}
            .a4-invoice-signature{border-top:1px solid #555;min-width:55mm;text-align:center;padding-top:6px}`
        : `@page{size:80mm auto;margin:0mm 2mm 0mm 1mm}
            html,body{width:100%;margin:0;padding:0;font-family:'Courier New',Consolas,monospace;color:#000;font-weight:700}
            #thermal_return_receipt_print_area{width:100%;max-width:66mm;margin:0;padding:0 2mm 0 0!important;border:0!important;background:#fff!important;font-family:'Courier New',Consolas,monospace!important;font-size:9.5px!important;font-weight:700!important;color:#000!important;line-height:1.25!important;overflow-wrap:anywhere}
            #thermal_return_receipt_print_area *{font-weight:700!important;color:#000!important}
            #thermal_return_receipt_print_area img{display:block;margin:0 auto 1px!important;max-height:38px!important}
            #thermal_return_receipt_print_area h5{font-size:13px!important;font-weight:900!important;margin:0 0 2px!important;color:#000!important}
            #thermal_return_receipt_print_area .pos-net-amount,#thermal_return_receipt_print_area .pos-net-amount span{font-size:13px!important;font-weight:900!important}
            #thermal_return_receipt_print_area .py-2{padding-top:3px!important;padding-bottom:3px!important}
            #thermal_return_receipt_print_area .pb-2{padding-bottom:3px!important}
            #thermal_return_receipt_print_area .pt-2{padding-top:3px!important}
            #thermal_return_receipt_print_area table{width:100%;table-layout:fixed;font-size:8.5px!important;font-weight:700!important;color:#000!important}
            #thermal_return_receipt_print_area .thermal-receipt-items th,#thermal_return_receipt_print_area .thermal-receipt-items td{padding:2px 1px;overflow-wrap:anywhere;word-break:break-word;white-space:normal!important;color:#000!important;font-weight:700!important}
            #thermal_return_receipt_print_area .thermal-receipt-items th{line-height:1.1;font-weight:800!important}
            #thermal_return_receipt_print_area .d-flex{gap:4px;flex-wrap:wrap}
            #thermal_return_receipt_print_area .pos-original-bill-only{display:none!important}`;

    printWindow.document.open();
    printWindow.document.write('<!doctype html><html><head><title>' + (format === 'a4' ? 'Tax Invoice & Return Receipt' : 'POS Return Receipt') + '</title><style>body{margin:0;padding:0}*{box-sizing:border-box} .w-100{width:100%}.d-block{display:block}.text-center{text-align:center}.text-end{text-align:right}.d-flex{display:flex;justify-content:space-between}.fw-bold{font-weight:700}.text-muted{color:#555}.text-danger{color:#b91c1c}.text-success{color:#047857}.text-primary{color:#1d4ed8}.border-bottom{border-bottom:1px solid #ccc}.border-top{border-top:1px solid #ccc}.pt-2{padding-top:8px}.py-2{padding-top:8px;padding-bottom:8px}.mt-1{margin-top:4px}.mt-2{margin-top:8px}.mb-0{margin-bottom:0}.mb-1{margin-bottom:4px}table{border-collapse:collapse}th,td{padding:3px 1px;vertical-align:top}hr{border:0;border-top:1px solid #bbb}' + pageStyles + '</style></head><body>' + printArea.outerHTML + '</body></html>');
    printWindow.onload = function() {
        printWindow.focus();
        printWindow.print();
        printWindow.onafterprint = function() {
            printWindow.close();
        };
    };
    printWindow.document.close();
}
