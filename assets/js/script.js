document.addEventListener('DOMContentLoaded', function () {

    // ─── Bootstrap tooltips ───────────────────────────────────────────────────
    const tooltipTriggerList = [].slice.call(
        document.querySelectorAll('[data-bs-toggle="tooltip"]')
    );
    tooltipTriggerList.map(el => new bootstrap.Tooltip(el));

    // ─── Bootstrap form validation ────────────────────────────────────────────
    document.querySelectorAll('.needs-validation').forEach(form => {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });

    // ─── Swap price-difference calculator (existing) ─────────────────────────
    const calculateSwapDifference = () => {
        const returnSelect   = document.querySelector('select[name="return_id"]');
        const newPhoneSelect = document.querySelector('select[name="new_phone_id"]');
        const topUpInput     = document.querySelector('input[name="top_up_amount"]');
        const diffDisplay    = document.getElementById('price-difference');

        if (returnSelect && newPhoneSelect && topUpInput && diffDisplay) {
            const returnOption   = returnSelect.options[returnSelect.selectedIndex];
            const newPhoneOption = newPhoneSelect.options[newPhoneSelect.selectedIndex];

            if (returnOption.value && newPhoneOption.value) {
                const oldPrice   = parseFloat(returnOption.dataset.price);
                const newPrice   = parseFloat(newPhoneOption.dataset.price);
                const topUp      = parseFloat(topUpInput.value) || 0;
                const difference = newPrice - oldPrice + topUp;

                diffDisplay.value = difference >= 0
                    ? `Customer pays: UGX ${difference.toLocaleString()}`
                    : `Refund to customer: UGX ${Math.abs(difference).toLocaleString()}`;
            }
        }
    };

    document.querySelectorAll('[data-price-calc]').forEach(el => {
        el.addEventListener('change', calculateSwapDifference);
    });

    // =========================================================================
    //  MONEY INPUT FORMATTER
    //  Applies to any input with class "money-input" OR data-money attribute,
    //  AND to inputs whose name matches a known money field pattern.
    //  - Displays value with commas as the user types
    //  - Strips commas before the form submits so the server receives a plain number
    // =========================================================================

    /**
     * Parse a displayed string like "1,250,000" → 1250000
     */
    function parseMoney(str) {
        return parseFloat(String(str).replace(/[^0-9.]/g, '')) || 0;
    }

    /**
     * Format a plain number like 1250000 → "1,250,000"
     */
    function formatMoney(value) {
        const num = parseMoney(value);
        if (!num) return '';
        return num.toLocaleString('en-US', { maximumFractionDigits: 0 });
    }

    // Names that should always be treated as money fields
    const MONEY_FIELD_NAMES = [
        'buying_price', 'price', 'unit_price', 'sale_price',
        'amount_paid', 'amount', 'top_up_amount', 'selling_price'
    ];

    /**
     * Returns true if this input element should be treated as a money field.
     */
    function isMoneyInput(el) {
        if (el.tagName !== 'INPUT') return false;
        if (el.dataset.moneySkip !== undefined) return false;  // has its own formatter
        if (el.classList.contains('money-input')) return true;
        if (el.dataset.money !== undefined) return true;
        const name = (el.name || '').toLowerCase();
        return MONEY_FIELD_NAMES.some(fn => name === fn || name.endsWith('_' + fn));
    }

    /**
     * Convert a money input from type="number" to type="text" so we can
     * show commas (browsers block commas in number inputs).
     */
    function upgradeMoneyInput(input) {
        if (input.dataset.moneyUpgraded) return;  // already done
        input.dataset.moneyUpgraded = 'true';

        // Swap to text so commas can be rendered
        if (input.type === 'number') {
            const currentVal = input.value;
            input.type = 'text';
            input.inputMode = 'numeric';
            input.setAttribute('autocomplete', 'off');
            if (currentVal && currentVal !== '0') {
                input.value = formatMoney(currentVal);
            }
        }

        // Format on every keystroke
        input.addEventListener('input', function () {
            const raw      = this.value.replace(/[^0-9]/g, '');
            const cursor   = this.selectionStart;
            const oldLen   = this.value.length;

            this.value = raw ? Number(raw).toLocaleString('en-US') : '';

            // Restore cursor position (accounting for added/removed commas)
            const newLen  = this.value.length;
            const newCursor = cursor + (newLen - oldLen);
            try { this.setSelectionRange(newCursor, newCursor); } catch (_) {}
        });

        // Show formatted value on blur, raw digits on focus (easier editing)
        input.addEventListener('focus', function () {
            const digits = this.value.replace(/,/g, '');
            this.value = digits;
        });

        input.addEventListener('blur', function () {
            if (this.value !== '') {
                this.value = formatMoney(this.value);
            }
        });
    }

    /**
     * Before the form submits, strip commas from every money field so the
     * server receives plain numbers like "1250000".
     */
    function attachStripOnSubmit(form) {
        if (form.dataset.moneyStrip) return;
        form.dataset.moneyStrip = 'true';

        form.addEventListener('submit', function () {
            form.querySelectorAll('input').forEach(input => {
                if (isMoneyInput(input)) {
                    input.value = input.value.replace(/,/g, '');
                }
            });
        });
    }

    // Upgrade all current money inputs and watch for dynamically added ones
    function scanAndUpgrade(root) {
        root.querySelectorAll('input').forEach(input => {
            if (isMoneyInput(input)) {
                upgradeMoneyInput(input);
            }
        });

        root.querySelectorAll('form').forEach(form => {
            attachStripOnSubmit(form);
        });
    }

    scanAndUpgrade(document);

    // Handle inputs inside modals / dynamically injected HTML
    const observer = new MutationObserver(mutations => {
        mutations.forEach(mutation => {
            mutation.addedNodes.forEach(node => {
                if (node.nodeType === 1) {   // Element node
                    if (isMoneyInput(node)) upgradeMoneyInput(node);
                    scanAndUpgrade(node);
                }
            });
        });
    });

    observer.observe(document.body, { childList: true, subtree: true });

});
