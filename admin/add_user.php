<?php
require '../includes/config.php';
require '../includes/auth.php';

if ($_SESSION['role'] !== 'admin') {
    header("Location: /login.php");
    exit();
}

$errors  = [];
$success = '';
$name = $email = $role = '';

/* ═══════════════════════════════════════════════════════
   PASSWORD RULES
   Must have: uppercase, lowercase, digit, special char
   Must be at least 8 characters
═══════════════════════════════════════════════════════ */
function validatePassword(string $pw): array {
    $errs = [];
    if (strlen($pw) < 8)                      $errs[] = 'at least 8 characters';
    if (!preg_match('/[A-Z]/', $pw))          $errs[] = 'one uppercase letter (A–Z)';
    if (!preg_match('/[a-z]/', $pw))          $errs[] = 'one lowercase letter (a–z)';
    if (!preg_match('/[0-9]/', $pw))          $errs[] = 'one number (0–9)';
    if (!preg_match('/[\W_]/', $pw))          $errs[] = 'one special character (!@#$%^&* …)';
    return $errs;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name             = trim($_POST['name']             ?? '');
    $email            = trim($_POST['email']            ?? '');
    $password         = $_POST['password']              ?? '';
    $confirm_password = $_POST['confirm_password']      ?? '';
    $role             = $_POST['role']                  ?? '';

    /* ── Validate name ─────────────────────────────── */
    if (empty($name))               $errors[] = 'Full name is required.';

    /* ── Validate email ────────────────────────────── */
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }

    /* ── Validate password strength ────────────────── */
    $pw_errs = validatePassword($password);
    if (!empty($pw_errs)) {
        $errors[] = 'Password must contain: ' . implode(', ', $pw_errs) . '.';
    }

    /* ── Confirm password ──────────────────────────── */
    if ($password !== $confirm_password) {
        $errors[] = 'Passwords do not match.';
    }

    /* ── Validate role ─────────────────────────────── */
    if (!in_array($role, ['admin', 'staff'], true)) {
        $errors[] = 'Please select a valid role.';
    }

    /* ── Check email uniqueness ────────────────────── */
    if (empty($errors) || (filter_var($email, FILTER_VALIDATE_EMAIL))) {
        $st = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $st->bind_param("s", $email);
        $st->execute();
        $st->store_result();
        if ($st->num_rows > 0) $errors[] = 'That email address is already registered.';
        $st->close();
    }

    /* ── Create user ───────────────────────────────── */
    if (empty($errors)) {
        $hashed = hashPassword($password);
        $st = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?,?,?,?)");
        $st->bind_param("ssss", $name, $email, $hashed, $role);
        if ($st->execute()) {
            $success = "User <strong>" . htmlspecialchars($name) . "</strong> created successfully.";
            $name = $email = $role = '';
        } else {
            $errors[] = 'Database error: ' . $conn->error;
        }
        $st->close();
    }
}

$page_title = "Add User";
require '../includes/header.php';
?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-person-plus-fill me-2"></i>Create a staff or admin account</div>
    <div class="sf-page-sub"></div>

    <div class="sf-card" style="max-width:680px;">
        <div class="sf-card-header">
            <h6><i class="bi bi-person-badge me-2"></i>Account Details</h6>
        </div>
        <div class="sf-card-body">

            <?php if (!empty($errors)): ?>
            <div class="sf-flash sf-flash-err mb-3">
                <i class="bi bi-exclamation-circle-fill"></i>
                <div>
                    <?php foreach ($errors as $e): ?>
                        <div><?= htmlspecialchars($e) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($success): ?>
            <div class="sf-flash sf-flash-ok mb-3">
                <i class="bi bi-check-circle-fill"></i>
                <div><?= $success ?></div>
            </div>
            <?php endif; ?>

            <form method="POST" novalidate id="addUserForm">

                <!-- Name + Email -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="sf-label">Full Name <span style="color:#e91e8c;">*</span></label>
                        <input type="text" name="name" class="sf-input"
                               value="<?= htmlspecialchars($name) ?>" required
                               placeholder="">
                    </div>
                    <div class="col-md-6">
                        <label class="sf-label">Email Address <span style="color:#e91e8c;">*</span></label>
                        <input type="email" name="email" id="emailInput" class="sf-input"
                               value="<?= htmlspecialchars($email) ?>" required
                               placeholder="">
                        <div class="field-hint" id="emailHint"></div>
                    </div>
                </div>

                <!-- Password -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="sf-label">Password <span style="color:#e91e8c;">*</span></label>
                        <div style="position:relative;">
                            <input type="password" name="password" id="passwordInput" class="sf-input"
                                   required placeholder="Min 8 chars" autocomplete="new-password"
                                   style="padding-right:40px;">
                            <span onclick="togglePw('passwordInput','eyeIcon1')"
                                  style="position:absolute;right:12px;top:50%;transform:translateY(-50%);cursor:pointer;color:#7b82a8;">
                                <i class="bi bi-eye" id="eyeIcon1"></i>
                            </span>
                        </div>

                        <!-- Strength bar -->
                        <div style="margin-top:8px;">
                            <div style="display:flex;gap:4px;height:4px;border-radius:4px;overflow:hidden;">
                                <div class="str-seg" id="s1" style="flex:1;background:#eceef8;border-radius:4px;transition:background .2s;"></div>
                                <div class="str-seg" id="s2" style="flex:1;background:#eceef8;border-radius:4px;transition:background .2s;"></div>
                                <div class="str-seg" id="s3" style="flex:1;background:#eceef8;border-radius:4px;transition:background .2s;"></div>
                                <div class="str-seg" id="s4" style="flex:1;background:#eceef8;border-radius:4px;transition:background .2s;"></div>
                            </div>
                            <div id="strLabel" style="font-size:.68rem;color:#9ca3af;margin-top:4px;"></div>
                        </div>

                        <!-- Rule checklist -->
                        <div style="margin-top:10px;display:flex;flex-direction:column;gap:3px;" id="pwRules">
                            <div class="pw-rule" id="r-len">  <i class="bi bi-x-circle-fill"></i> At least 8 characters</div>
                            <div class="pw-rule" id="r-upper"><i class="bi bi-x-circle-fill"></i> One uppercase (A–Z)</div>
                            <div class="pw-rule" id="r-lower"><i class="bi bi-x-circle-fill"></i> One lowercase (a–z)</div>
                            <div class="pw-rule" id="r-num">  <i class="bi bi-x-circle-fill"></i> One number (0–9)</div>
                            <div class="pw-rule" id="r-spec"> <i class="bi bi-x-circle-fill"></i> One special character (!@#$%…)</div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="sf-label">Confirm Password <span style="color:#e91e8c;">*</span></label>
                        <div style="position:relative;">
                            <input type="password" name="confirm_password" id="confirmInput" class="sf-input"
                                   required placeholder="Repeat password" autocomplete="new-password"
                                   style="padding-right:40px;">
                            <span onclick="togglePw('confirmInput','eyeIcon2')"
                                  style="position:absolute;right:12px;top:50%;transform:translateY(-50%);cursor:pointer;color:#7b82a8;">
                                <i class="bi bi-eye" id="eyeIcon2"></i>
                            </span>
                        </div>
                        <div class="field-hint" id="confirmHint" style="margin-top:5px;"></div>
                    </div>
                </div>

                <!-- Role -->
                <div class="mb-4">
                    <label class="sf-label">Role <span style="color:#e91e8c;">*</span></label>
                    <select name="role" class="sf-select" required>
                        <option value="">— Select role —</option>
                        <option value="staff" <?= $role === 'staff' ? 'selected' : '' ?>>Staff</option>
                        <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>

                <div class="d-flex gap-3">
                    <a href="manage_users.php" class="sf-btn sf-btn-outline">
                        <i class="bi bi-arrow-left"></i> Back
                    </a>
                    <button type="submit" class="sf-btn sf-btn-primary" id="submitBtn">
                        <i class="bi bi-person-check-fill me-1"></i> Create User
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<style>
.field-hint { font-size:.72rem; margin-top:4px; display:none; }
.field-hint.show { display:block; }
.field-hint.ok  { color:#15803d; }
.field-hint.bad { color:#e53935; }

.pw-rule {
    font-size:.72rem; color:#9ca3af; display:flex; align-items:center; gap:5px;
    transition:color .15s;
}
.pw-rule.pass { color:#15803d; }
.pw-rule.pass i::before { content:"\f26b"; } /* bi-check-circle-fill */
.pw-rule i { font-size:.75rem; }
</style>

<script>
/* ── Show / hide password ──────────────────── */
function togglePw(inputId, iconId) {
    const inp = document.getElementById(inputId);
    const ico = document.getElementById(iconId);
    const hide = inp.type === 'password';
    inp.type = hide ? 'text' : 'password';
    ico.className = hide ? 'bi bi-eye-slash' : 'bi bi-eye';
}

/* ── Live email validation ──────────────────── */
const emailInput = document.getElementById('emailInput');
const emailHint  = document.getElementById('emailHint');

function isValidEmail(v) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim());
}

emailInput.addEventListener('input', function () {
    const v = this.value.trim();
    if (!v) { emailHint.className = 'field-hint'; return; }
    if (isValidEmail(v)) {
        emailHint.textContent = '✓ Valid email format';
        emailHint.className   = 'field-hint show ok';
        this.style.borderColor = '#15803d';
    } else {
        emailHint.textContent = '✗ Enter a valid email (e.g. name@domain.com)';
        emailHint.className   = 'field-hint show bad';
        this.style.borderColor = '#e53935';
    }
});

/* ── Password strength + rule checker ──────── */
const pwInput      = document.getElementById('passwordInput');
const confirmInput = document.getElementById('confirmInput');
const confirmHint  = document.getElementById('confirmHint');
const segs         = [document.getElementById('s1'),document.getElementById('s2'),
                      document.getElementById('s3'),document.getElementById('s4')];
const strLabel     = document.getElementById('strLabel');

const rules = {
    'r-len':   pw => pw.length >= 8,
    'r-upper': pw => /[A-Z]/.test(pw),
    'r-lower': pw => /[a-z]/.test(pw),
    'r-num':   pw => /[0-9]/.test(pw),
    'r-spec':  pw => /[\W_]/.test(pw),
};

const strengthColors = ['','#e53935','#f59e0b','#0ea5e9','#15803d'];
const strengthLabels = ['','Weak','Fair','Good','Strong'];

pwInput.addEventListener('input', function () {
    const pw    = this.value;
    let  score  = 0;

    for (const [id, test] of Object.entries(rules)) {
        const el   = document.getElementById(id);
        const pass = test(pw);
        el.classList.toggle('pass', pass);
        if (pass) score++;
    }

    // Map 5-point score to 4 segments
    const level = score <= 1 ? 1 : score <= 2 ? 2 : score <= 3 ? 3 : score <= 4 ? 3 : 4;
    segs.forEach((s, i) => {
        s.style.background = i < level ? strengthColors[level] : '#eceef8';
    });
    strLabel.textContent = pw ? strengthLabels[level] : '';
    strLabel.style.color = strengthColors[level];

    checkMatch();
});

/* ── Confirm password match ─────────────────── */
function checkMatch() {
    const pw  = pwInput.value;
    const cpw = confirmInput.value;
    if (!cpw) { confirmHint.className = 'field-hint'; return; }
    if (pw === cpw) {
        confirmHint.textContent = '✓ Passwords match';
        confirmHint.className   = 'field-hint show ok';
        confirmInput.style.borderColor = '#15803d';
    } else {
        confirmHint.textContent = '✗ Passwords do not match';
        confirmHint.className   = 'field-hint show bad';
        confirmInput.style.borderColor = '#e53935';
    }
}
confirmInput.addEventListener('input', checkMatch);

/* ── Block submit if any rule fails ─────────── */
document.getElementById('addUserForm').addEventListener('submit', function (e) {
    const pw  = pwInput.value;
    const cpw = confirmInput.value;

    // Email check
    if (!isValidEmail(emailInput.value)) {
        e.preventDefault();
        emailHint.textContent = '✗ Enter a valid email before submitting.';
        emailHint.className   = 'field-hint show bad';
        emailInput.focus();
        return;
    }

    // Password rules
    const failedRules = Object.entries(rules).filter(([,test]) => !test(pw));
    if (failedRules.length > 0) {
        e.preventDefault();
        pwInput.focus();
        return;
    }

    // Match
    if (pw !== cpw) {
        e.preventDefault();
        confirmInput.focus();
    }
});
</script>

<?php require '../includes/footer.php'; ?>
