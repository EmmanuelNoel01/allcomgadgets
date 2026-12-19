<?php
// Enable error reporting
error_reporting(E_ALL);

// Display errors on the page
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

// Log errors to a file
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/php_errors.log');
?>
<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Phone Swaps";

/* =========================================================
   AJAX: LIVE SEARCH FOR STOCK PHONES BY IMEI PREFIX
   ========================================================= */
if (isset($_GET['lookup_imei'])) {
    header('Content-Type: application/json; charset=utf-8');

    $imei = preg_replace('/\D/', '', $_GET['lookup_imei']);
    $phonesFound = [];

    if ($imei !== '' && strlen($imei) <= 20) {
        $search = $imei . '%';

        $stmt = $conn->prepare("
            SELECT id, brand, model, imei, storage, color,
                   `condition`, price, buying_price
            FROM phones
            WHERE imei LIKE ?
              AND quantity > 0
              AND status = 'Available'
            ORDER BY imei
            LIMIT 10
        ");

        $stmt->bind_param("s", $search);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $phonesFound[] = $row;
        }
    }

    echo json_encode([
        'found' => count($phonesFound) > 0,
        'phones' => $phonesFound
    ]);

    exit;
}

/* =========================================================
   POST: RECORD PHONE SWAP
   ========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $old_brand = trim($_POST['old_brand'] ?? '');
    $old_model = trim($_POST['old_model'] ?? '');
    $old_imei_raw = preg_replace('/\D/', '', $_POST['old_imei'] ?? '');
    $old_storage = trim($_POST['old_storage'] ?? '');
    $old_color = trim($_POST['old_color'] ?? '');
    $old_condition = trim($_POST['old_condition'] ?? '');

    $old_buying_price = (float) str_replace(
        ',', '', $_POST['old_buying_price'] ?? '0'
    );

    $new_phone_id = (int) ($_POST['new_phone_id'] ?? 0);

    $new_selling_price = (float) str_replace(
        ',', '', $_POST['new_selling_price'] ?? '0'
    );

    $recipient_name = trim($_POST['recipient_name'] ?? '');

    $amount_paid = (float) str_replace(
        ',', '', $_POST['amount_paid'] ?? '0'
    );

    $top_up_needed = $new_selling_price - $old_buying_price;
    $balance_due = max(0, $top_up_needed - $amount_paid);

    if (
        $old_brand === '' ||
        $old_model === '' ||
        $old_condition === '' ||
        $old_buying_price <= 0 ||
        $new_phone_id <= 0 ||
        $new_selling_price <= 0 ||
        $recipient_name === '' ||
        $amount_paid < 0
    ) {
        $_SESSION['error'] = "Please fill in all required fields correctly.";
        header("Location: swaps.php");
        exit;
    }

    if ($old_imei_raw === '' || strlen($old_imei_raw) < 10) {
        $_SESSION['error'] = "The customer's IMEI must be at least 10 digits.";
        header("Location: swaps.php");
        exit;
    }

    $conn->begin_transaction();

    try {
        // Lock the selected stock phone.
        $stmt = $conn->prepare("
            SELECT id, brand, model, imei, buying_price, price,
                   quantity, status
            FROM phones
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->bind_param("i", $new_phone_id);
        $stmt->execute();

        $phoneRow = $stmt->get_result()->fetch_assoc();

        if (
            !$phoneRow ||
            (int) $phoneRow['quantity'] <= 0 ||
            $phoneRow['status'] !== 'Available'
        ) {
            throw new Exception("The selected phone is no longer available.");
        }

        $new_brand_model = $phoneRow['brand'] . ' ' . $phoneRow['model'];
        $new_serial = $phoneRow['imei'];
        $new_buying_price = (float) $phoneRow['buying_price'];
        $old_bm = $old_brand . ' ' . $old_model;
        $swapped_by = (int) $_SESSION['user_id'];

        $swap_profit_val = ($balance_due == 0)
            ? ($new_selling_price - $new_buying_price)
            : 0.0;  // 0 means "not yet calculated"; locked in on debt approval

        $stmt = $conn->prepare("
            INSERT INTO swaps (
                old_phone_id, new_phone_id, top_up_amount,
                swapped_by, old_phone_serial, new_phone_serial,
                old_phone_brand_model, new_phone_brand_model,
                valued_amount, amount_paid, recipient_name, balance_due,
                old_phone_brand, old_phone_model, old_phone_storage,
                old_phone_color, old_phone_condition, old_phone_buying_price,
                selling_price, swap_profit, approval_status
            ) VALUES (
                NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending'
            )
        ");

        // 19 params: i d i s s s s d d s d s s s s s d d d
        $stmt->bind_param(
            "idissssddsdsssssddd",
            $new_phone_id,        // i  new_phone_id
            $amount_paid,         // d  top_up_amount (cash movement)
            $swapped_by,          // i  swapped_by
            $old_imei_raw,        // s  old_phone_serial
            $new_serial,          // s  new_phone_serial
            $old_bm,              // s  old_phone_brand_model
            $new_brand_model,     // s  new_phone_brand_model
            $old_buying_price,    // d  valued_amount
            $amount_paid,         // d  amount_paid
            $recipient_name,      // s  recipient_name
            $balance_due,         // d  balance_due
            $old_brand,           // s  old_phone_brand
            $old_model,           // s  old_phone_model
            $old_storage,         // s  old_phone_storage
            $old_color,           // s  old_phone_color
            $old_condition,       // s  old_phone_condition
            $old_buying_price,    // d  old_phone_buying_price
            $new_selling_price,   // d  selling_price
            $swap_profit_val      // d  swap_profit
        );

        $stmt->execute();
        $swap_id = $conn->insert_id;

        // Deduct one phone from stock.
        $stmt = $conn->prepare("
            UPDATE phones
            SET quantity = quantity - 1,
                status = CASE
                    WHEN quantity - 1 <= 0 THEN 'Swapped'
                    ELSE status
                END
            WHERE id = ? AND quantity > 0
        ");

        $stmt->bind_param("i", $new_phone_id);
        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            throw new Exception("Unable to update stock quantity.");
        }

        // Add the customer's old phone to stock.
        $stmt = $conn->prepare("
            INSERT INTO phones (
                brand, model, imei, storage, color, `condition`,
                buying_price, price, quantity, added_by, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 'Available')
            ON DUPLICATE KEY UPDATE
                quantity = quantity + 1,
                buying_price = VALUES(buying_price),
                price = VALUES(price),
                status = 'Available'
        ");

        $stmt->bind_param(
            "ssssssddi",
            $old_brand,
            $old_model,
            $old_imei_raw,
            $old_storage,
            $old_color,
            $old_condition,
            $old_buying_price,
            $old_buying_price,
            $swapped_by
        );

        $stmt->execute();

        $conn->commit();

        $_SESSION['success'] = "Swap recorded successfully! Swap ID: #$swap_id";
        header("Location: swaps.php");
        exit;

    } catch (Throwable $e) {
        $conn->rollback();

        error_log("Phone swap error: " . $e->getMessage());

        $_SESSION['error'] = "Unable to record swap. Please verify the details and try again.";
        header("Location: swaps.php");
        exit;
    }
}

require '../includes/header.php';
?>

<?php if (isset($_SESSION['success'])): ?>
<div class="sf-flash sf-flash-ok"><i class="bi bi-check-circle-fill"></i><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['error'])): ?>
<div class="sf-flash sf-flash-err"><i class="bi bi-exclamation-circle-fill"></i><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-arrow-left-right me-2"></i>Record Phone Swap</div>
    <div class="sf-page-sub">Fill in all three sections, then submit to complete the swap</div>

    <form method="POST" id="swapForm" novalidate>
    <div class="row g-4">

        <!-- ── Customer's Old Phone ───────────────────── -->
        <div class="col-lg-4">
            <div class="sf-section">
                <div class="sf-section-header amber">
                    <i class="bi bi-phone"></i> Customer's Old Phone
                </div>
                <div class="sf-section-body">

                    <div class="mb-3">
                        <label class="sf-label">IMEI <span style="color:#dc2626;">*</span></label>
                        <div style="display:flex;align-items:center;gap:0;border:1.5px solid #e5e7eb;border-radius:10px;overflow:hidden;">
                            <span style="padding:9px 12px;background:#f8f9ff;color:#1a1f5e;flex-shrink:0;">
                                <i class="bi bi-upc-scan"></i>
                            </span>
                            <input type="text" name="old_imei" id="old_imei"
                                   class="sf-input" style="border:none;border-radius:0;flex:1;"
                                   placeholder="Scan customer IMEI"
                                   inputmode="none" maxlength="15" autocomplete="off" required autofocus>
                        </div>
                        <div id="old_imei_feedback" style="font-size:.75rem;margin-top:4px;"></div>
                        <div style="font-size:.7rem;color:#9ca3af;margin-top:2px;">Scan the customer's 15-digit IMEI.</div>
                    </div>

                    <div class="mb-2">
                        <label class="sf-label">Brand <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="old_brand" class="sf-input" placeholder="e.g. Samsung" required>
                    </div>
                    <div class="mb-2">
                        <label class="sf-label">Model <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="old_model" class="sf-input" placeholder="e.g. Galaxy A52" required>
                    </div>
                    <div class="mb-2">
                        <label class="sf-label">Storage</label>
                        <select name="old_storage" class="sf-select">
                            <option value="">Select storage</option>
                            <option>32GB</option><option>64GB</option><option>128GB</option>
                            <option>256GB</option><option>512GB</option><option>1TB</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="sf-label">Color</label>
                        <input type="text" name="old_color" class="sf-input" placeholder="e.g. Black">
                    </div>
                    <div class="mb-2">
                        <label class="sf-label">Condition <span style="color:#dc2626;">*</span></label>
                        <select name="old_condition" class="sf-select" required>
                            <option value="">Select</option>
                            <option>New</option><option>Refurbished</option><option>Used</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="sf-label">Our Valuation (UGX) <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="old_buying_display" class="sf-input money formatted" placeholder="0" required>
                        <input type="hidden" name="old_buying_price" id="old_buying_price">
                        <div style="font-size:.7rem;color:#9ca3af;margin-top:2px;">Value we assign to the customer's phone.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Phone From Stock ───────────────────────── -->
        <div class="col-lg-4">
            <div class="sf-section">
                <div class="sf-section-header navy">
                    <i class="bi bi-phone-fill"></i> Phone From Our Stock
                </div>
                <div class="sf-section-body">

                    <div class="mb-3">
                        <label class="sf-label">Search by IMEI <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="imei_search" class="sf-input"
                               placeholder="Type IMEI digits..." inputmode="numeric" autocomplete="off" spellcheck="false">
                        <div id="imei_feedback" style="font-size:.75rem;margin-top:4px;" aria-live="polite"></div>
                        <div id="imei_suggestions" class="sf-suggestions" style="display:none;"></div>
                        <div style="font-size:.7rem;color:#9ca3af;margin-top:2px;">Start typing — matching IMEIs appear automatically.</div>
                    </div>

                    <input type="hidden" name="new_phone_id" id="new_phone_id">

                    <div id="new_phone_details" class="d-none">
                        <div class="sf-flash sf-flash-ok" style="margin-bottom:10px;padding:8px 12px;">
                            <i class="bi bi-check-circle-fill"></i> Stock phone selected.
                        </div>
                        <table class="sf-detail-table">
                            <tr><td>Brand</td><td id="np_brand"></td></tr>
                            <tr><td>Model</td><td id="np_model"></td></tr>
                            <tr><td>IMEI</td><td id="np_imei" style="font-family:monospace;font-size:.75rem;"></td></tr>
                            <tr><td>Storage</td><td id="np_storage"></td></tr>
                            <tr><td>Color</td><td id="np_color"></td></tr>
                            <tr><td>Condition</td><td id="np_condition"></td></tr>
                            <tr><td>Buying Price</td><td id="np_price"></td></tr>
                        </table>
                        <button type="button" id="change_stock_phone" class="sf-btn sf-btn-outline sf-btn-sm mt-3">
                            <i class="bi bi-arrow-repeat"></i> Choose another phone
                        </button>
                    </div>

                    <div class="mb-2 mt-3">
                        <label class="sf-label">Selling Price (UGX) <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="new_selling_display" class="sf-input money formatted" placeholder="Auto-filled or override" required>
                        <input type="hidden" name="new_selling_price" id="new_selling_price">
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Customer & Payment ─────────────────────── -->
        <div class="col-lg-4">
            <div class="sf-section">
                <div class="sf-section-header green">
                    <i class="bi bi-person-fill"></i> Customer &amp; Payment
                </div>
                <div class="sf-section-body">

                    <div class="mb-3">
                        <label class="sf-label">Customer Name <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="recipient_name" class="sf-input" placeholder="Full name" required>
                    </div>

                    <div style="border-top:1px solid #eceef8;padding-top:12px;margin-bottom:10px;">
                        <div style="font-size:.72rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px;">Swap Summary</div>

                        <div class="mb-2">
                            <label class="sf-label">Our Phone Selling Price</label>
                            <input type="text" id="sum_selling" class="sf-input readonly" readonly>
                        </div>
                        <div class="mb-2">
                            <label class="sf-label">Customer Phone Valued At</label>
                            <input type="text" id="sum_valued" class="sf-input readonly" readonly>
                        </div>
                        <div class="mb-2">
                            <label class="sf-label" style="color:#dc2626;">Top-Up Required</label>
                            <input type="text" id="sum_topup" class="sf-input readonly sf-neg" readonly>
                        </div>
                    </div>

                    <div style="border-top:1px solid #eceef8;padding-top:12px;">
                        <div class="mb-2">
                            <label class="sf-label">Amount Paid Now <span style="color:#dc2626;">*</span></label>
                            <input type="text" id="amount_paid_display" class="sf-input money formatted" placeholder="0" required>
                            <input type="hidden" name="amount_paid" id="amount_paid">
                        </div>
                        <div class="mb-2">
                            <label class="sf-label">Balance Due</label>
                            <input type="text" id="sum_balance" class="sf-input readonly" readonly>
                        </div>
                        <div class="mb-2">
                            <label class="sf-label" style="color:#059669;">Estimated Profit</label>
                            <input type="text" id="sum_profit" class="sf-input readonly sf-pos" readonly>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- /row -->

    <div class="d-flex justify-content-end mt-4">
        <button type="submit" class="sf-btn sf-btn-primary" style="font-size:.9rem;padding:12px 28px;">
            <i class="bi bi-arrow-left-right"></i> Complete Swap
        </button>
    </div>

    </form>
</div><!-- /sf-page -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const fmt = n => Math.round(n).toLocaleString('en-UG');
    const unFmt = s => parseFloat(String(s).replace(/,/g, '')) || 0;

    const form = document.getElementById('swapForm');

    const oldImei = document.getElementById('old_imei');
    const oldImeiFeedback = document.getElementById('old_imei_feedback');
    const oldBrandInput = document.querySelector('[name="old_brand"]');

    const oldBuyingDisplay = document.getElementById('old_buying_display');
    const oldBuyingHidden = document.getElementById('old_buying_price');

    const newSellingDisplay = document.getElementById('new_selling_display');
    const newSellingHidden = document.getElementById('new_selling_price');

    const amtPaidDisplay = document.getElementById('amount_paid_display');
    const amtPaidHidden = document.getElementById('amount_paid');

    const sumSelling = document.getElementById('sum_selling');
    const sumValued = document.getElementById('sum_valued');
    const sumTopup = document.getElementById('sum_topup');
    const sumBalance = document.getElementById('sum_balance');
    const sumProfit = document.getElementById('sum_profit');

    const imeiInput = document.getElementById('imei_search');
    const imeiFeedback = document.getElementById('imei_feedback');
    const suggestions = document.getElementById('imei_suggestions');

    const npDetails = document.getElementById('new_phone_details');
    const npPhoneId = document.getElementById('new_phone_id');

    const changeStockPhone = document.getElementById('change_stock_phone');

    let newPhoneBuyingPrice = 0;

    // ---------------------------------------------------------
    // MONEY INPUTS
    // ---------------------------------------------------------

    function bindMoney(displayEl, hiddenEl) {
        displayEl.addEventListener('input', function () {
            const raw = this.value.replace(/\D/g, '');

            this.value = raw
                ? parseInt(raw, 10).toLocaleString('en-UG')
                : '';

            hiddenEl.value = raw || '0';
            recalculate();
        });
    }

    bindMoney(oldBuyingDisplay, oldBuyingHidden);
    bindMoney(newSellingDisplay, newSellingHidden);
    bindMoney(amtPaidDisplay, amtPaidHidden);

    // ---------------------------------------------------------
    // SWAP SUMMARY
    // ---------------------------------------------------------

    function recalculate() {
        const selling = unFmt(newSellingHidden.value);
        const valued  = unFmt(oldBuyingHidden.value);
        const paid    = unFmt(amtPaidHidden.value);

        const topup   = Math.max(0, selling - valued);
        const balance = Math.max(0, topup - paid);

        // Profit = what we sold the stock phone for − what we bought it for.
        // The customer pays via old phone valuation + cash top-up.
        // Both together equal the selling price, so:
        //   profit = selling_price − stock_phone_buying_price
        const profit = selling - newPhoneBuyingPrice;

        sumSelling.value = selling ? 'UGX ' + fmt(selling) : '';
        sumValued.value  = valued  ? 'UGX ' + fmt(valued)  : '';
        sumTopup.value   = 'UGX ' + fmt(topup);

        sumBalance.value = balance > 0
            ? 'UGX ' + fmt(balance) + ' - Outstanding'
            : 'UGX 0 - Fully Paid';

        sumProfit.value = newPhoneBuyingPrice > 0
            ? 'UGX ' + fmt(profit)
            : '(select stock phone first)';

        sumBalance.classList.toggle('text-danger', balance > 0);
        sumBalance.classList.toggle('text-success', balance === 0);
    }

    // ---------------------------------------------------------
    // CUSTOMER OLD PHONE: SCANNER-ONLY IMEI
    // ---------------------------------------------------------

    let scanBuffer = '';
    let lastScanKeyTime = 0;
    let scanValid = false;

    function resetScan() {
        scanBuffer = '';
        lastScanKeyTime = 0;
    }

    function showScanMessage(message, type) {
        oldImeiFeedback.textContent = message;
        oldImeiFeedback.className = 'mt-2 text-' + type;
    }

    oldImei.addEventListener('keydown', function (e) {

        if (e.ctrlKey || e.metaKey || e.altKey) {
            e.preventDefault();
            return;
        }

        if (/^\d$/.test(e.key)) {
            e.preventDefault();

            const now = performance.now();

            if (lastScanKeyTime && now - lastScanKeyTime > 80) {
                resetScan();
            }

            if (!scanBuffer) {
                scanValid = false;
            }

            scanBuffer += e.key;
            lastScanKeyTime = now;

            if (scanBuffer.length > 15) {
                resetScan();
                oldImei.value = '';
                scanValid = false;

                showScanMessage(
                    'Invalid scan. The barcode must contain exactly 15 digits.',
                    'danger'
                );
                return;
            }

            oldImei.value = scanBuffer;

            showScanMessage(
                'Scanning... ' + scanBuffer.length + ' of 15 digits',
                'muted'
            );

            return;
        }

        if (e.key === 'Enter') {
            e.preventDefault();

            if (scanBuffer.length === 15) {
                oldImei.value = scanBuffer;
                scanValid = true;

                showScanMessage(
                    'IMEI scanned successfully: ' + scanBuffer,
                    'success'
                );

                resetScan();
                oldBrandInput.focus();

            } else {
                oldImei.value = '';
                scanValid = false;
                resetScan();

                showScanMessage(
                    'Scan rejected. The barcode must contain exactly 15 digits.',
                    'danger'
                );
            }

            return;
        }

        e.preventDefault();
    });

    oldImei.addEventListener('paste', e => e.preventDefault());
    oldImei.addEventListener('drop', e => e.preventDefault());

    oldImei.addEventListener('input', function () {
        if (this.value !== scanBuffer && !scanValid) {
            this.value = scanBuffer;
        }
    });

    oldImei.addEventListener('focus', function () {
        this.select();
    });

    // Prevent Enter from submitting the form unexpectedly.
    form.addEventListener('keydown', function (e) {
        if (
            e.key === 'Enter' &&
            e.target.tagName === 'INPUT' &&
            e.target.id !== 'old_imei'
        ) {
            e.preventDefault();
        }
    });

    // ---------------------------------------------------------
    // STOCK PHONE LIVE IMEI SEARCH
    // ---------------------------------------------------------

    let searchTimer = null;
    let searchController = null;
    let searchSequence = 0;
    let selectedStockPhone = false;

    function clearStockSelection() {
        selectedStockPhone = false;
        npPhoneId.value = '';
        newPhoneBuyingPrice = 0;
        npDetails.classList.add('d-none');
        newSellingDisplay.value = '';
        newSellingHidden.value = '0';
        suggestions.innerHTML = '';
        suggestions.style.display = 'none';
        recalculate();
    }

    function showSuggestionsMessage(message, type) {
        imeiFeedback.textContent = message;
        imeiFeedback.className = 'mt-2 text-' + type;
    }

    function selectStockPhone(phone) {
        selectedStockPhone = true;

        npPhoneId.value = phone.id;
        newPhoneBuyingPrice = parseFloat(phone.buying_price) || 0;

        document.getElementById('np_brand').textContent = phone.brand || '';
        document.getElementById('np_model').textContent = phone.model || '';
        document.getElementById('np_imei').textContent = phone.imei || '';
        document.getElementById('np_storage').textContent = phone.storage || '';
        document.getElementById('np_color').textContent = phone.color || '';
        document.getElementById('np_condition').textContent = phone.condition || '';

        const price = parseFloat(phone.price) || 0;
        const buyingPrice = parseFloat(phone.buying_price) || 0;

        document.getElementById('np_price').textContent = 'UGX ' + fmt(buyingPrice);

        newSellingDisplay.value = price
            ? price.toLocaleString('en-UG')
            : '';

        newSellingHidden.value = String(price);

        // Show the exact selected IMEI in the search box.
        imeiInput.value = phone.imei;

        suggestions.innerHTML = '';

        showSuggestionsMessage('Phone selected successfully.', 'success');

        npDetails.classList.remove('d-none');

        recalculate();
    }

    async function searchStockPhones(query) {
        if (searchController) {
            searchController.abort();
        }

        const controller = new AbortController();
        searchController = controller;

        const thisSequence = ++searchSequence;

        try {
            const response = await fetch(
                'swaps.php?lookup_imei=' + encodeURIComponent(query),
                {
                    signal: controller.signal,
                    headers: { 'Accept': 'application/json' }
                }
            );

            if (!response.ok) {
                throw new Error('Database search failed.');
            }

            const data = await response.json();

            // Ignore responses belonging to older searches.
            if (
                thisSequence !== searchSequence ||
                imeiInput.value.replace(/\D/g, '') !== query
            ) {
                return;
            }

            suggestions.innerHTML = '';

            if (!data.found || !data.phones.length) {
                showSuggestionsMessage(
                    'No matching available stock phones.',
                    'danger'
                );
                return;
            }

            showSuggestionsMessage(
                data.phones.length + ' matching phone(s). Select the IMEI you want.',
                'primary'
            );

            data.phones.forEach(function (phone) {
                const item = document.createElement('button');

                item.type = 'button';
                item.className = 'sf-suggestion-item';

                const title = document.createElement('div');
                title.className = 'fw-bold';
                title.textContent = phone.imei;

                const description = document.createElement('div');
                description.className = 'si-imei';
                description.textContent =
                    (phone.brand || '') + ' ' +
                    (phone.model || '') +
                    ' | ' + (phone.storage || '') +
                    ' | UGX ' + fmt(parseFloat(phone.price) || 0);

                item.appendChild(title);
                item.appendChild(description);

                item.addEventListener('click', function () {
                    if (searchController) { searchController.abort(); searchController = null; }
                    clearTimeout(searchTimer);
                    searchSequence++;
                    selectStockPhone(phone);
                });

                suggestions.appendChild(item);
            });
            suggestions.style.display = 'block';

        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            if (thisSequence === searchSequence) {
                suggestions.innerHTML = '';

                showSuggestionsMessage(
                    'Search failed. Please check your connection and try again.',
                    'danger'
                );
            }
        }
    }

    // Search automatically as the user types.
    imeiInput.addEventListener('input', function () {
        clearTimeout(searchTimer);

        if (searchController) {
            searchController.abort();
            searchController = null;
        }

        searchSequence++;

        clearStockSelection();
        suggestions.innerHTML = '';

        const query = this.value.replace(/\D/g, '');

        if (!query) {
            showSuggestionsMessage('', 'muted');
            return;
        }

        // Keep the field limited to digits.
        if (this.value !== query) {
            this.value = query;
        }

        showSuggestionsMessage('Searching matching IMEIs...', 'muted');

        // A short delay prevents unnecessary database requests per keystroke.
        searchTimer = setTimeout(function () {
            searchStockPhones(query);
        }, 180);
    });

    // Choose another phone after selecting one.
    changeStockPhone.addEventListener('click', function () {
        clearStockSelection();

        imeiInput.value = '';
        suggestions.innerHTML = '';
        imeiFeedback.textContent = '';

        imeiInput.focus();
    });

    // ---------------------------------------------------------
    // FINAL FORM VALIDATION
    // ---------------------------------------------------------

    form.addEventListener('submit', function (e) {

        if (!scanValid || !/^\d{15}$/.test(oldImei.value)) {
            e.preventDefault();

            showScanMessage(
                'Please scan the customer IMEI barcode before continuing.',
                'danger'
            );

            oldImei.focus();
            return;
        }

        if (!npPhoneId.value || !selectedStockPhone) {
            e.preventDefault();

            showSuggestionsMessage(
                'Type the stock IMEI and select a matching phone first.',
                'danger'
            );

            imeiInput.focus();
            return;
        }

        if (unFmt(oldBuyingHidden.value) <= 0) {
            e.preventDefault();
            alert('Enter a valid valuation for the customer phone.');
            oldBuyingDisplay.focus();
            return;
        }

        if (unFmt(newSellingHidden.value) <= 0) {
            e.preventDefault();
            alert('Enter a valid selling price.');
            newSellingDisplay.focus();
            return;
        }

        const topup = Math.max(
            0,
            unFmt(newSellingHidden.value) - unFmt(oldBuyingHidden.value)
        );

        if (unFmt(amtPaidHidden.value) > topup) {
            e.preventDefault();
            alert('The amount paid cannot exceed the top-up required.');
            amtPaidDisplay.focus();
            return;
        }
    });

    recalculate();
});
</script>

<?php require '../includes/footer.php'; ?>
