(function () {
    const priceFieldPattern = /(price|mrp|cost|amount|balance|salary|wage|rate|subtotal|taxable|gst_amount|refund|charge|valuation|value|discount)/i;
    const nonMoneyPattern = /(qty|quantity|weight|percent|percentage|gst.?rate|tax.?rate|rate.?percent|shipping.?rate|attribute.?value|attr.?value|addattrmodalvalues)/i;
    const normalizedPriceInputs = new WeakSet();

    function roundRupee(amount) {
        return amount < 0 ? -Math.floor(Math.abs(amount) + 0.5) : Math.floor(amount + 0.5);
    }

    function formatRupeeText(text) {
        return text.replace(/(₹\s*)([+-]?)([0-9][0-9,]*(?:\.[0-9]+)?)/g, function (_, prefix, sign, rawAmount) {
            const amount = Number(rawAmount.replace(/,/g, ''));
            if (!Number.isFinite(amount)) return prefix + sign + rawAmount;
            const rounded = roundRupee(sign === '-' ? -amount : amount);
            return prefix + (rounded < 0 ? '-' : sign === '+' ? '+' : '')
                + new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(Math.abs(rounded));
        });
    }

    function formatTextNode(node) {
        if (node.parentElement && node.parentElement.closest('#formPurchaseBill, [data-preserve-decimals="1"], .purchase-cost-cell')) {
            return;
        }
        if (node.nodeType === Node.TEXT_NODE && node.nodeValue && node.nodeValue.indexOf('₹') !== -1) {
            const formatted = formatRupeeText(node.nodeValue);
            if (formatted !== node.nodeValue) node.nodeValue = formatted;
        }
    }

    function shouldPreserveDecimals(input) {
        if (!input || !input.closest) return false;
        if (input.dataset && input.dataset.preserveDecimals === '1') return true;
        if (input.getAttribute('step') === 'any') return true;
        if (input.closest('#formPurchaseBill, [data-preserve-decimals="1"]')) return true;
        return false;
    }

    function isPercentageDiscount(input) {
        if (!/discount/i.test([input.name, input.id].join(' '))) return false;
        const scope = input.closest('.row') || input.form;
        const typeInput = scope && scope.querySelector('[name*="discount_type"], [name*="discount_mode"]');
        return !!(typeInput && /percent/i.test(typeInput.value));
    }

    function normalizePriceInput(input) {
        if (input.type !== 'number' && input.type !== 'text') return;
        if (normalizedPriceInputs.has(input)) return;
        const identifier = [input.name, input.id, input.getAttribute('aria-label'), input.placeholder].join(' ');
        if (!priceFieldPattern.test(identifier) || nonMoneyPattern.test(identifier)) return;
        if (shouldPreserveDecimals(input)) {
            if (input.type === 'number') input.step = 'any';
            return;
        }
        normalizedPriceInputs.add(input);
        if (input.type === 'number') input.step = 'any';
        else input.inputMode = 'numeric';
        function roundValue() {
            if (isPercentageDiscount(input)) return;
            const numericValue = Number(input.value.replace(/,/g, '').replace(/^₹\s*/, ''));
            if (input.value !== '' && Number.isFinite(numericValue)) {
                input.value = String(roundRupee(numericValue));
            }
        }
        input.addEventListener('blur', roundValue);
        input.addEventListener('change', roundValue);
    }

    function processElement(element) {
        if (element.nodeType === Node.TEXT_NODE) {
            formatTextNode(element);
            return;
        }
        if (element.nodeType !== Node.ELEMENT_NODE) return;
        if (element.matches('input[type="number"], input[type="text"]')) normalizePriceInput(element);
        element.querySelectorAll('input[type="number"], input[type="text"]').forEach(normalizePriceInput);
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        let node;
        while ((node = walker.nextNode())) formatTextNode(node);
    }

    document.querySelectorAll('input[type="number"], input[type="text"]').forEach(normalizePriceInput);
    processElement(document.body);
    document.querySelectorAll('[name*="discount_type"], [name*="discount_mode"]').forEach(function (typeInput) {
        typeInput.addEventListener('change', function () {
            const scope = typeInput.closest('.row') || typeInput.form;
            const discountValue = scope && scope.querySelector('[name*="discount_value"], [name*="discount_rate"]');
            if (discountValue && discountValue.type === 'number') {
                discountValue.step = /percent/i.test(typeInput.value) ? 'any' : '1';
            }
        });
    });
    document.addEventListener('submit', function (event) {
        event.target.querySelectorAll('input[type="number"], input[type="text"]').forEach(function (input) {
            if (input.type !== 'number' && input.type !== 'text') return;
            if (shouldPreserveDecimals(input)) return;
            const identifier = [input.name, input.id, input.getAttribute('aria-label'), input.placeholder].join(' ');
            if (!priceFieldPattern.test(identifier) || nonMoneyPattern.test(identifier) || isPercentageDiscount(input)) return;
            const numericValue = Number(input.value.replace(/,/g, '').replace(/^₹\s*/, ''));
            if (input.value !== '' && Number.isFinite(numericValue)) {
                input.value = String(roundRupee(numericValue));
            }
        });
    }, true);
    new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            if (mutation.type === 'characterData') {
                formatTextNode(mutation.target);
            } else {
                mutation.addedNodes.forEach(processElement);
            }
        });
    }).observe(document.body, { childList: true, characterData: true, subtree: true });
})();
