<?php
/**
 * quick_sale.php
 * Public-facing sale page accessed via QR code.
 * No session/login required to view the form.
 * Staff must enter their credentials to authorise and record the sale.
 */

require_once 'includes/config.php';

if (session_status() === PHP_SESSION_NONE) session_start();

// ── AJAX: verify staff credentials ──────────────────────────────────────────
if (isset($_POST['action']) && $_POST['action'] === 'verify_staff') {
    header('Content-Type: application/json');

    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$email || !$password) {
        echo json_encode(['ok' => false, 'msg' => 'Email and password are required.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, name, password, role FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || !password_verify($password, $user['password'])) {
        echo json_encode(['ok' => false, 'msg' => 'Invalid email or password.']);
        exit;
    }

    // Store verified staff id in a short-lived session key (not a full login)
    $_SESSION['qs_staff_id']   = $user['id'];
    $_SESSION['qs_staff_name'] = $user['name'];
    $_SESSION['qs_expires']    = time() + 300; // 5-minute window to complete the sale

    echo json_encode(['ok' => true, 'name' => $user['name']]);
    exit;
}

// ── POST: record the sale ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['phone_id'])) {

    // Check the staff authorisation window is still valid
    if (
        empty($_SESSION['qs_staff_id']) ||
        empty($_SESSION['qs_expires'])  ||
        time() > $_SESSION['qs_expires']
    ) {
        $_SESSION['qs_error'] = "Staff authorisation expired. Please enter credentials again.";
        header("Location: quick_sale.php");
        exit;
    }

    $phone_id      = (int)   $_POST['phone_id'];
    $customer_name = $conn->real_escape_string(trim($_POST['customer_name']));
    $customer_phone= $conn->real_escape_string(trim($_POST['customer_phone']));
    $sale_price    = (float) str_replace(',', '', $_POST['sale_price']);
    $amount_paid   = (float) str_replace(',', '', $_POST['amount_paid']);
    $sold_by       = (int)   $_SESSION['qs_staff_id'];

    if (!$phone_id || !$customer_name || $sale_price <= 0 || $amount_paid < 0) {
        $_SESSION['qs_error'] = "Please fill in all required fields correctly.";
        header("Location: quick_sale.php");
        exit;
    }

    $conn->begin_transaction();
    try {
        $phoneCheck = $conn->query("SELECT id, status, quantity FROM phones WHERE id = $phone_id FOR UPDATE");
        $phone = $phoneCheck->fetch_assoc();

        if (!$phone || $phone['quantity'] <= 0) {
            throw new Exception("This phone is no longer available.");
        }

        $stmt = $conn->prepare("
            INSERT INTO sales (phone_id, customer_name, customer_phone, sale_price, amount_paid, sold_by)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("issddi", $phone_id, $customer_name, $customer_phone, $sale_price, $amount_paid, $sold_by);
        $stmt->execute();
        $sale_id = $conn->insert_id;

        $conn->query("UPDATE phones SET quantity = quantity - 1, status = 'sold' WHERE id = $phone_id");
        $conn->commit();

        // Clear the auth window
        unset($_SESSION['qs_staff_id'], $_SESSION['qs_staff_name'], $_SESSION['qs_expires']);

        header("Location: /sale_success.php?sale_id=$sale_id&from=quick_sale");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['qs_error'] = "Error: " . $e->getMessage();
        header("Location: quick_sale.php");
        exit;
    }
}

// ── Load available phones ────────────────────────────────────────────────────
$phones = $conn->query("
    SELECT id, brand, model, imei, storage, color, `condition`, price
    FROM phones
    WHERE quantity > 0 AND status = 'Available'
    ORDER BY brand, model
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quick Sale | ALLCOM GADGETS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <style>
        /* ── System design tokens ── */
        :root {
            --primary:      #1a1f5e;
            --primary-dark: #12163f;
            --accent:       #e91e8c;
            --accent-dark:  #c4186f;
            --success:      #0ea472;
            --light-bg:     #f4f5fb;
            --border:       #dde1f0;
            --text-muted:   #7b82a8;
        }

        * { box-sizing: border-box; }

        html, body {
            min-height: 100%;
            margin: 0;
            background-color: var(--light-bg);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* ── Top bar (mirrors system header) ── */
        .qs-topbar {
            background-color: var(--primary);
            color: #fff;
            padding: 10px 24px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.18);
        }
        .qs-topbar img {
            height: 44px;
            border-radius: 6px;
            object-fit: contain;
        }
        .qs-topbar .store-name { font-size: 1.15rem; font-weight: 700; }
        .qs-topbar .store-sub  { font-size: 0.78rem; opacity: .75; }

        /* ── Page wrapper ── */
        .qs-wrapper {
            max-width: 680px;
            margin: 32px auto 48px;
            padding: 0 16px;
        }

        /* ── Card styling (matches system .card) ── */
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(26,31,94,0.09);
        }
        .card-header {
            background-color: var(--light-bg);
            border-bottom: 1px solid var(--border);
            font-weight: 600;
            padding: 14px 20px;
        }
        .card-header.primary-header {
            background-color: var(--primary);
            color: #fff;
            border-bottom: none;
        }

        /* ── Form controls (matches system) ── */
        .form-control, .form-select {
            border-radius: 10px;
            border: 1.5px solid #dde1f0;
            font-size: 0.95rem;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(233,30,140,.12);
        }
        .form-label { font-weight: 600; font-size: 0.85rem; margin-bottom: 4px; color: #1a1f5e; }

        /* ── Buttons ── */
        .btn-primary {
            background-color: var(--primary);
            border-color: var(--primary);
        }
        .btn-primary:hover { background-color: var(--primary-dark); border-color: var(--primary-dark); }

        /* ── Balance display ── */
        #balance_display { font-weight: 700; background-color: #f4f5fb; }

        /* ── Staff badge ── */
        .staff-badge {
            background: #fce4f1; border: 1.5px solid #f9a8d4;
            border-radius: 10px; padding: 8px 14px;
            font-size: 0.88rem; color: #9c0a5a;
        }

        /* ── Auth overlay ── */
        .auth-overlay {
            position: fixed; inset: 0;
            background: rgba(18, 22, 63, 0.75);
            z-index: 1060;
            display: flex; align-items: center; justify-content: center;
            padding: 16px;
        }
        .auth-box {
            background: #fff;
            border-radius: 16px;
            width: 100%; max-width: 420px;
            box-shadow: 0 8px 40px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        .auth-box-header {
            background-color: var(--primary);
            color: #fff;
            padding: 20px 24px 16px;
            text-align: center;
        }
        .auth-box-header img { height: 48px; border-radius: 6px; margin-bottom: 10px; }
        .auth-box-header h5  { margin: 0; font-weight: 700; font-size: 1.05rem; }
        .auth-box-header p   { margin: 4px 0 0; font-size: 0.82rem; opacity: .8; }
        .auth-box-body { padding: 24px; }

        /* ── Select2 match system ── */
        .select2-container { width: 100% !important; }
        .select2-container--default .select2-selection--single {
            height: 38px; border: 1.5px solid #dde1f0;
            border-radius: 10px; padding: 4px 12px; font-size: 0.95rem;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 28px; color: #212529; }
        .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(233,30,140,.12);
        }
        .select2-dropdown { border: 1.5px solid #dde1f0; border-radius: 10px; font-size: 0.9rem; }
        .select2-search--dropdown .select2-search__field { border: 1.5px solid #dde1f0; border-radius: 10px; padding: 6px 10px; }
        .select2-results__option { padding: 8px 12px; }
        .select2-results__option--highlighted { background-color: var(--accent) !important; }

        /* ── Footer note ── */
        .qs-footer {
            text-align: center;
            color: var(--text-muted);
            font-size: 0.78rem;
            margin-top: 16px;
        }
    </style>
</head>
<body>

<!-- ── TOP BAR (mirrors system header) ──────────────────────────────────── -->
<div class="qs-topbar">
    <img src="/assets/img/logo.png" alt="ALLCOM GADGETS Logo">
    <div>
        <div class="store-name">ALLCOM GADGETS</div>
        <div class="store-sub"><i class="bi bi-lightning-charge-fill me-1"></i>Quick Sale</div>
    </div>
</div>

<!-- ── STAFF AUTH OVERLAY ────────────────────────────────────────────────── -->
<div class="auth-overlay d-none" id="authOverlay">
    <div class="auth-box">
        <div class="auth-box-header">
            <img src="/assets/img/logo.png" alt="Logo">
            <h5>Staff Authorisation</h5>
            <p>Enter your credentials to record this sale</p>
        </div>
        <div class="auth-box-body">
            <div id="authAlert" class="alert alert-danger d-none py-2 small"></div>
            <div id="authSuccess" class="alert alert-success d-none py-2 small"></div>

            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" id="staffEmail" class="form-control"
                       placeholder="your@email.com" autocomplete="username">
            </div>
            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" id="staffPassword" class="form-control"
                       placeholder="••••••••" autocomplete="current-password">
            </div>
            <div class="d-grid gap-2">
                <button class="btn btn-primary" id="authSubmitBtn">
                    <i class="bi bi-shield-lock me-1"></i> Verify &amp; Record Sale
                </button>
                <button class="btn btn-outline-secondary btn-sm" id="authCancelBtn">
                    Cancel, go back to form
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── MAIN FORM ─────────────────────────────────────────────────────────── -->
<div class="qs-wrapper">

    <?php if (!empty($_SESSION['qs_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= htmlspecialchars($_SESSION['qs_error']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['qs_error']); ?>
    <?php endif; ?>

    <div class="card">
        <div class="card-header primary-header">
            <i class="bi bi-cash-stack me-2"></i>Record New Sale
        </div>
        <div class="card-body p-4">

            <!-- Staff verified badge -->
            <div id="staffBadge" class="staff-badge d-none mb-3">
                <i class="bi bi-person-check-fill me-1"></i>
                Authorised by: <strong id="staffBadgeName"></strong>
                <span class="badge bg-success ms-1" style="font-size:0.72rem;">Verified</span>
            </div>

            <form id="saleForm" method="POST" novalidate>

                <!-- Phone -->
                <div class="mb-3">
                    <label class="form-label">
                        Select Phone <span class="text-danger">*</span>
                    </label>
                    <select name="phone_id" id="phone_id" class="form-select" required>
                        <option value="">Type to search by brand, model, IMEI…</option>
                        <?php while ($p = $phones->fetch_assoc()): ?>
                            <option value="<?= $p['id'] ?>" data-price="<?= $p['price'] ?>">
                                <?= htmlspecialchars($p['brand'] . ' ' . $p['model'] . ' | IMEI: ' . $p['imei'] . ' | ' . $p['storage'] . ' | ' . $p['color']) ?>
                                | UGX <?= number_format($p['price']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <!-- Prices -->
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label">
                            Selling Price (UGX) <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="sale_price" id="sale_price"
                               class="form-control" placeholder="0" required data-money-skip>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">
                            Amount Paid (UGX) <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="amount_paid" id="amount_paid"
                               class="form-control" placeholder="0" required data-money-skip>
                    </div>
                </div>

                <!-- Balance -->
                <div class="mb-3">
                    <label class="form-label">Balance Due</label>
                    <input type="text" id="balance_display"
                           class="form-control" readonly placeholder="UGX 0">
                </div>

                <hr class="my-3">

                <!-- Customer -->
                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <label class="form-label">
                            Customer Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="customer_name" class="form-control"
                               placeholder="Full name" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label">
                            Customer Phone <span class="text-danger">*</span>
                        </label>
                        <input type="tel" name="customer_phone" class="form-control"
                               placeholder="07XXXXXXXX" required>
                    </div>
                </div>

                <div class="d-grid">
                    <button type="button" class="btn btn-primary btn-lg" id="proceedBtn">
                        <i class="bi bi-shield-lock me-1"></i>
                        Make a Sale. Staff Sign-Off Required
                    </button>
                </div>

            </form>
        </div>
    </div>

    <div class="qs-footer mt-3">
        <i class="bi bi-lock-fill me-1"></i>
        A staff member must authorise every sale before it is recorded.
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {

    const fmt   = n => Math.round(n).toLocaleString('en-UG');
    const unFmt = s => parseFloat(String(s).replace(/,/g, '')) || 0;

    const salePriceEl = document.getElementById('sale_price');
    const amtPaidEl   = document.getElementById('amount_paid');
    const balanceEl   = document.getElementById('balance_display');

    // ── Select2 type-to-search on phone dropdown ──────────────────────────
    $('#phone_id').select2({
        placeholder:       'Type brand, model, IMEI, color...',
        allowClear:        true,
        width:             '100%',
        dropdownParent:    $('body'),
    });

    // Auto-fill selling price when a phone is picked
    $('#phone_id').on('change', function () {
        const selected = $(this).find(':selected');
        const price = parseFloat(selected.data('price')) || 0;
        if (price) {
            salePriceEl.value = price.toLocaleString('en-UG');
            updateBalance();
        } else {
            salePriceEl.value = '';
            updateBalance();
        }
    });

    function updateBalance() {
        const price = unFmt(salePriceEl.value);
        const paid  = unFmt(amtPaidEl.value);
        const bal   = Math.max(0, price - paid);
        balanceEl.value = bal > 0
            ? 'UGX ' + fmt(bal) + '  (Balance Outstanding)'
            : 'UGX 0  ✓ Fully Paid';
        balanceEl.classList.toggle('text-danger', bal > 0);
        balanceEl.classList.toggle('text-success', bal === 0);
    }

    function bindMoney(el) {
        el.addEventListener('input', function () {
            const raw = this.value.replace(/\D/g, '');
            this.value = raw ? parseInt(raw).toLocaleString('en-UG') : '';
            updateBalance();
        });
    }
    bindMoney(salePriceEl);
    bindMoney(amtPaidEl);

    // ── Auth overlay ──────────────────────────────────────────────────────
    const overlay        = document.getElementById('authOverlay');
    const authAlert      = document.getElementById('authAlert');
    const authSuccess    = document.getElementById('authSuccess');
    const staffEmail     = document.getElementById('staffEmail');
    const staffPass      = document.getElementById('staffPassword');
    const authSubmit     = document.getElementById('authSubmitBtn');
    const authCancel     = document.getElementById('authCancelBtn');
    const staffBadge     = document.getElementById('staffBadge');
    const staffBadgeName = document.getElementById('staffBadgeName');
    const proceedBtn     = document.getElementById('proceedBtn');
    const saleForm       = document.getElementById('saleForm');

    let staffVerified = false;

    proceedBtn.addEventListener('click', function () {
        if (!saleForm.checkValidity()) {
            saleForm.classList.add('was-validated');
            return;
        }
        if (staffVerified) {
            saleForm.submit();
            return;
        }
        overlay.classList.remove('d-none');
        staffEmail.focus();
    });

    authCancel.addEventListener('click', function () {
        overlay.classList.add('d-none');
        authAlert.classList.add('d-none');
        staffEmail.value = '';
        staffPass.value  = '';
    });

    authSubmit.addEventListener('click', verifyStaff);
    staffPass.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') verifyStaff();
    });

    function verifyStaff() {
        const email = staffEmail.value.trim();
        const pass  = staffPass.value;

        if (!email || !pass) {
            showAuthAlert('Please enter both email and password.');
            return;
        }

        authSubmit.disabled = true;
        authSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Verifying…';

        const fd = new FormData();
        fd.append('action',   'verify_staff');
        fd.append('email',    email);
        fd.append('password', pass);

        fetch('quick_sale.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    staffVerified = true;
                    authAlert.classList.add('d-none');
                    authSuccess.textContent = '✓ Verified as ' + data.name + '. Submitting sale…';
                    authSuccess.classList.remove('d-none');
                    staffBadgeName.textContent = data.name;
                    staffBadge.classList.remove('d-none');
                    setTimeout(() => {
                        overlay.classList.add('d-none');
                        saleForm.submit();
                    }, 900);
                } else {
                    showAuthAlert(data.msg || 'Verification failed.');
                    authSubmit.disabled = false;
                    authSubmit.innerHTML = '<i class="bi bi-shield-lock me-1"></i> Verify & Record Sale';
                }
            })
            .catch(() => {
                showAuthAlert('Network error. Please try again.');
                authSubmit.disabled = false;
                authSubmit.innerHTML = '<i class="bi bi-shield-lock me-1"></i> Verify & Record Sale';
            });
    }

    function showAuthAlert(msg) {
        authAlert.textContent = msg;
        authAlert.classList.remove('d-none');
        authSuccess.classList.add('d-none');
    }
});
</script>
</body>
</html>
