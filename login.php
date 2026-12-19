<?php ob_start();
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'includes/config.php';

define('MAX_ATTEMPTS', 4);
define('WARN_AT',      2);

$error   = '';
$warning = '';

/* ── Auto-migrate: add lockout columns if they don't exist yet ── */
$cols = [];
$cr = $conn->query("SHOW COLUMNS FROM users");
if ($cr) { while ($c = $cr->fetch_assoc()) $cols[] = $c['Field']; }

if (!in_array('login_attempts', $cols)) {
    $conn->query("ALTER TABLE users ADD COLUMN login_attempts TINYINT NOT NULL DEFAULT 0");
}
if (!in_array('locked_until', $cols)) {
    $conn->query("ALTER TABLE users ADD COLUMN locked_until DATETIME DEFAULT NULL");
}
if (!in_array('is_locked', $cols)) {
    $conn->query("ALTER TABLE users ADD COLUMN is_locked TINYINT(1) NOT NULL DEFAULT 0");
}

/* ── Login logic ──────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (empty($password)) {
        $error = 'Password is required.';
    } else {

        $stmt = $conn->prepare(
            "SELECT id, name, email, password, role, login_attempts, is_locked
             FROM users WHERE email = ? LIMIT 1"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $error = 'Invalid email or password.';
        } else {
            $attempts = (int)($user['login_attempts'] ?? 0);

            if ((int)($user['is_locked'] ?? 0) === 1) {
                $error = 'Your account is locked. Please contact an administrator to regain access.';

            } elseif (verifyPassword($password, $user['password'])) {

                $conn->query("UPDATE users SET login_attempts=0, locked_until=NULL, last_login=NOW() WHERE id={$user['id']}");

                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['name']      = $user['name'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['logged_in'] = true;

                ob_end_clean();
                header("Location: " . ($user['role'] === 'admin' ? 'admin/dashboard.php' : 'staff/dashboard.php'));
                exit();

            } else {
                $new_attempts = $attempts + 1;
                $lock_sql     = '';

                if ($new_attempts >= MAX_ATTEMPTS) {
                    $lock_sql = ", is_locked=1";
                    $error    = 'Your account has been <strong>locked</strong> due to too many failed attempts. '
                              . 'Contact an administrator to unlock it.';
                } else {
                    $remaining = MAX_ATTEMPTS - $new_attempts;
                    if ($remaining <= WARN_AT) {
                        $warning = 'Warning: you have <strong>' . $remaining . ' attempt'
                                 . ($remaining !== 1 ? 's' : '')
                                 . '</strong> remaining before your account is permanently locked.';
                    }
                    $error = 'Invalid email or password.';
                }

                $conn->query("UPDATE users SET login_attempts={$new_attempts}{$lock_sql} WHERE id={$user['id']}");
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | ALLCOM GADGETS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root { --navy:#1a1f5e; --navy2:#12163f; --pink:#e91e8c; --pink2:#c4186f; }
*,*::before,*::after { box-sizing:border-box; margin:0; padding:0; }

body {
    min-height:100vh;
    background:#07091a;
    font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;
    display:flex;
    overflow:hidden;
}

/* ── Full-screen canvas behind everything ── */
#bgCanvas {
    position:fixed; inset:0; width:100%; height:100%;
    z-index:0; pointer-events:none; display:block;
}

/* ── Left: animation stage (takes remaining space) ── */
.anim-side {
    flex:1;
    position:relative;
    z-index:1;
    display:flex;
    align-items:flex-end;
    padding:0 0 56px 60px;
    min-height:100vh;
}
.anim-brand {
    animation: fadeUp .9s .3s cubic-bezier(.4,0,.2,1) both;
}
.anim-brand .brand-name {
    font-size:clamp(2rem, 4vw, 3.4rem);
    font-weight:900;
    line-height:1.1;
    letter-spacing:-1px;
    background: linear-gradient(135deg,#fff 0%,#d0d5ff 40%,#e91e8c 100%);
    -webkit-background-clip:text;
    -webkit-text-fill-color:transparent;
    background-clip:text;
    margin-bottom:10px;
}
.anim-brand .brand-tagline {
    font-size:.95rem;
    color:rgba(255,255,255,0.45);
    font-weight:400;
    letter-spacing:.5px;
}

/* ── Right: original glass card — floats on the right ── */
.login-side {
    width:440px;
    flex-shrink:0;
    min-height:100vh;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    padding:40px 32px;
    position:relative;
    z-index:2;
}

/* wrapper holds the floating logo + card together */
.login-wrap {
    width:100%;
    max-width:390px;
    animation: slideInRight .7s cubic-bezier(.4,0,.2,1) both;
}
@keyframes slideInRight {
    from { opacity:0; transform:translateX(60px); }
    to   { opacity:1; transform:translateX(0); }
}
@keyframes fadeUp {
    from { opacity:0; transform:translateY(30px); }
    to   { opacity:1; transform:translateY(0); }
}

/* Floating logo badge above card */
.logo-float {
    display:flex;
    justify-content:center;
    margin-bottom:-28px;
    position:relative;
    z-index:2;
}
.logo-float img {
    width:72px; height:72px;
    border-radius:50%; object-fit:cover;
    border:3px solid rgba(255,255,255,0.35);
    box-shadow:
        0 0 0 6px  rgba(233,30,140,0.25),
        0 0 0 12px rgba(26,31,94,0.15),
        0 8px 24px rgba(0,0,0,0.5);
    backdrop-filter:blur(8px);
    -webkit-backdrop-filter:blur(8px);
}

/* Glass card */
.glass-card {
    width:100%;
    background:rgba(255,255,255,0.08);
    backdrop-filter:blur(32px);
    -webkit-backdrop-filter:blur(32px);
    border-radius:24px;
    border:1.5px solid rgba(255,255,255,0.18);
    box-shadow:0 8px 40px rgba(0,0,0,0.5), inset 0 1px 0 rgba(255,255,255,0.2);
    padding:52px 36px 36px;
    position:relative;
    z-index:1;
}
.card-title { font-size:2rem; font-weight:800; color:#fff; letter-spacing:-.5px; line-height:1; margin-bottom:6px; }
.card-sub   { font-size:.84rem; color:rgba(255,255,255,0.60); margin-bottom:28px; }

/* Alerts */
.glass-alert {
    border-radius:12px; font-size:.82rem; padding:11px 14px; margin-bottom:16px;
    display:flex; align-items:flex-start; gap:9px; font-weight:500;
}
.glass-alert i { flex-shrink:0; font-size:.9rem; margin-top:1px; }
.glass-alert.err  { background:rgba(220,38,38,0.18);  border:1.5px solid rgba(220,38,38,0.45);  color:#fecdd3; }
.glass-alert.warn { background:rgba(245,158,11,0.18); border:1.5px solid rgba(245,158,11,0.45); color:#fde68a; }
.glass-alert.info { background:rgba(14,165,233,0.18); border:1.5px solid rgba(14,165,233,0.45); color:#bae6fd; }

/* Inputs */
.input-wrap { position:relative; margin-bottom:16px; }
.glass-input {
    width:100%;
    background:rgba(255,255,255,0.10);
    border:1.5px solid rgba(255,255,255,0.20);
    border-radius:14px;
    padding:14px 48px 14px 18px;
    font-size:.92rem;
    color:#fff;
    outline:none;
    transition:border-color .2s, background .2s, box-shadow .2s;
    font-family:inherit;
}
.glass-input::placeholder { color:rgba(255,255,255,0.4); }
.glass-input:focus {
    border-color:var(--pink);
    background:rgba(233,30,140,0.10);
    box-shadow:0 0 0 3px rgba(233,30,140,0.22);
}
.glass-input.is-invalid { border-color:rgba(248,113,113,0.8); }
.glass-input.is-valid   { border-color:rgba(74,222,128,0.8); }

.input-icon {
    position:absolute; right:16px; top:50%; transform:translateY(-50%);
    color:rgba(255,255,255,0.45); font-size:1.05rem; cursor:pointer;
    transition:color .15s; display:flex; align-items:center;
}
.input-icon:hover { color:var(--pink); }

.field-hint { font-size:.72rem; margin-top:5px; padding-left:4px; display:none; }
.field-hint.show { display:block; }
.field-hint.ok  { color:rgba(134,239,172,0.9); }
.field-hint.bad { color:rgba(252,165,165,0.9); }

/* Remember */
.remember-row { display:flex; align-items:center; gap:9px; margin-bottom:24px; }
.remember-row input[type=checkbox] { width:17px; height:17px; accent-color:var(--pink); cursor:pointer; }
.remember-row label { font-size:.84rem; color:rgba(255,255,255,0.65); cursor:pointer; user-select:none; }

/* Button */
.btn-login {
    width:100%; padding:14px; border:none; border-radius:14px;
    background:linear-gradient(135deg,var(--navy) 0%,var(--pink) 100%);
    color:#fff; font-size:.94rem; font-weight:800; letter-spacing:.4px;
    cursor:pointer; transition:all .2s;
    box-shadow:0 4px 24px rgba(233,30,140,0.4);
    position:relative; overflow:hidden; margin-bottom:4px;
}
.btn-login::after {
    content:''; position:absolute; inset:0;
    background:linear-gradient(135deg,rgba(255,255,255,0.10),transparent);
    opacity:0; transition:opacity .2s;
}
.btn-login:hover  { transform:translateY(-2px); box-shadow:0 8px 32px rgba(233,30,140,.55); }
.btn-login:hover::after { opacity:1; }
.btn-login:active { transform:translateY(0); }

.card-brand {
    text-align:center; font-size:.7rem;
    color:rgba(255,255,255,0.3); margin-top:18px; letter-spacing:.3px;
}
.card-brand strong { color:rgba(255,255,255,0.6); }

/* Mobile */
@media(max-width:768px){
    body { flex-direction:column; overflow-y:auto; }
    .anim-side { min-height:220px; align-items:center; justify-content:center; padding:40px 24px 24px; }
    .anim-brand { text-align:center; }
    .login-side { width:100%; min-height:auto; padding:0 20px 48px; }
    .login-wrap  { max-width:100%; }
}
</style>
</head>
<body id="background">

<canvas id="bgCanvas"></canvas>

<!-- Left: animation lives on the canvas, branding anchored bottom-left -->
<div class="anim-side">
    <div class="anim-brand">
        <div class="brand-name">ALLCOM<br>GADGETS</div>
        <!-- <div class="brand-tagline">Uganda's Premier Gadget Store</div> -->
    </div>
</div>

<!-- Right: original glass card -->
<div class="login-side">
<div class="login-wrap">

    <div class="logo-float">
        <img src="assets/img/logo.png" alt="Allcom Gadgets">
    </div>

    <div class="glass-card">
        <div class="card-title">Login</div>
        <div class="card-sub">Sign in to your account</div>

        <?php if ($error): ?>
        <div class="glass-alert err">
            <i class="bi bi-exclamation-circle-fill"></i>
            <span><?= $error ?></span>
        </div>
        <?php endif; ?>
        <?php if ($warning): ?>
        <div class="glass-alert warn">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span><?= $warning ?></span>
        </div>
        <?php endif; ?>
        <?php if (isset($_GET['timeout'])): ?>
        <div class="glass-alert info">
            <i class="bi bi-clock-history"></i>
            <span>Session expired. Please sign in again.</span>
        </div>
        <?php endif; ?>

        <form method="POST" novalidate id="loginForm">

            <div class="input-wrap">
                <input type="email" name="email" id="emailInput"
                       class="glass-input <?= ($error && !$warning) ? 'is-invalid' : '' ?>"
                       placeholder="Email address"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       required autofocus>
                <span class="input-icon" style="cursor:default;"><i class="bi bi-person"></i></span>
            </div>
            <div class="field-hint" id="emailHint"></div>

            <div class="input-wrap" style="margin-bottom:12px;">
                <input type="password" name="password" id="passwordInput"
                       class="glass-input <?= $error ? 'is-invalid' : '' ?>"
                       placeholder="Password" required>
                <span class="input-icon" onclick="togglePw()">
                    <i class="bi bi-eye-slash" id="eyeIcon"></i>
                </span>
            </div>

            <div class="remember-row">
                <input type="checkbox" id="rememberMe" name="remember">
                <label for="rememberMe">Remember me</label>
            </div>

            <button type="submit" class="btn-login">Login</button>
        </form>

        <div class="card-brand">Powered by <strong>ALLCOM GADGETS</strong></div>
    </div>

</div>
</div>

<script>
(function(){
    const cv  = document.getElementById('bgCanvas');
    const ctx = cv.getContext('2d');

    /* ═══════════════════════════════════════════════════
       SPIRAL ANIMATION
       An Archimedean spiral spins and grows from the
       exact centre of the left panel.
       Multiple spiral arms in brand colours rotate at
       slightly different speeds. Soft particles drift
       along the arms. The whole thing breathes gently.
    ═══════════════════════════════════════════════════ */

    function rgba(r,g,b,a){ return `rgba(${r},${g},${b},${a})`; }
    const P  = [233,  30, 140];   /* pink  */
    const N  = [ 26,  31,  94];   /* navy  */
    const IC = [180, 200, 255];   /* ice   */
    const PU = [140,  60, 220];   /* purple*/

    /* Particles that ride the spiral */
    const DOTS = [];
    function mkDot(arm){
        return {
            arm,
            t    : Math.random(),           /* position along the arm 0–1 */
            speed: Math.random()*0.0006 + 0.0003,
            size : Math.random()*2.5 + 0.8,
            alpha: Math.random()*0.7 + 0.2
        };
    }

    function resize(){
        cv.width  = window.innerWidth;
        cv.height = window.innerHeight;
        DOTS.length = 0;
        for(let i = 0; i < 120; i++) DOTS.push(mkDot(i % 4));
    }
    resize();
    window.addEventListener('resize', resize);

<script>
(function(){
    const cv  = document.getElementById('bgCanvas');
    const ctx = cv.getContext('2d');

    function rgba(r,g,b,a){ return 'rgba('+r+','+g+','+b+','+a+')'; }
    const P  = [233, 30,  140];
    const N  = [ 26, 31,   94];
    const IC = [180,200,  255];
    const PU = [140, 60,  220];

    /* ── Dots that ride the arms ── */
    const DOTS = [];
    function mkDot(arm){
        return { arm, t:Math.random(), size:Math.random()*2.2+0.6, alpha:Math.random()*0.65+0.2 };
    }

    /* ── Resize: recalculate bounds ── */
    function getPanel(){
        const panelW = Math.min(440, cv.width * 0.42);
        const leftW  = cv.width - panelW;
        const cx     = leftW / 2;
        const cy     = cv.height / 2;
        /* maxR: spiral must stay inside leftW×height box, with 15% padding */
        const maxR   = Math.min(leftW, cv.height) * 0.30;
        return { leftW, cx, cy, maxR };
    }

    function resize(){
        cv.width  = window.innerWidth;
        cv.height = window.innerHeight;
        DOTS.length = 0;
        for(let i = 0; i < 100; i++) DOTS.push(mkDot(i % 4));
    }
    resize();
    window.addEventListener('resize', resize);

    /* ── Background ── */
    function drawBg(p){
        ctx.fillStyle = '#06071a';
        ctx.fillRect(0, 0, cv.width, cv.height);
        const g = ctx.createRadialGradient(p.cx,p.cy,0, p.cx,p.cy,p.maxR*2.4);
        g.addColorStop(0,   rgba(...P, 0.09));
        g.addColorStop(0.5, rgba(...N, 0.07));
        g.addColorStop(1,   rgba(...N, 0));
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, p.leftW, cv.height);
    }

    /* ── One spiral arm ──
       Archimedean spiral: r = b * θ, starting at 0
       All maths stay inside maxR by construction.         */
    function drawSpiral(p, turns, phase, col, alpha, tOff){
        const { cx, cy, maxR } = p;
        const steps = 350;
        const b     = maxR / (turns * Math.PI * 2);

        ctx.beginPath();
        for(let i = 0; i <= steps; i++){
            const pct = i / steps;
            const ang = pct * turns * Math.PI * 2 + phase + tOff;
            const r   = b * ang;
            const x   = cx + Math.cos(ang) * r;
            const y   = cy + Math.sin(ang) * r;
            i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y);
        }

        const tipX = cx + Math.cos(turns*Math.PI*2 + phase + tOff) * maxR;
        const tipY = cy + Math.sin(turns*Math.PI*2 + phase + tOff) * maxR;
        const gr   = ctx.createLinearGradient(cx, cy, tipX, tipY);
        gr.addColorStop(0,   rgba(...col, alpha * 1.3));
        gr.addColorStop(0.5, rgba(...col, alpha));
        gr.addColorStop(1,   rgba(...col, 0));

        ctx.strokeStyle = gr;
        ctx.lineWidth   = 1.6;
        ctx.lineCap     = 'round';
        ctx.stroke();
    }

    /* ── Bright pulsing core ── */
    function drawCore(p, t){
        const { cx, cy } = p;
        const r = 16 * (1 + 0.12 * Math.sin(t * 2.2));

        const g1 = ctx.createRadialGradient(cx,cy,0, cx,cy,r*3.5);
        g1.addColorStop(0,   rgba(...P,  0.30));
        g1.addColorStop(0.5, rgba(...PU, 0.12));
        g1.addColorStop(1,   rgba(...P,  0));
        ctx.beginPath(); ctx.arc(cx,cy,r*3.5,0,Math.PI*2);
        ctx.fillStyle = g1; ctx.fill();

        const g2 = ctx.createRadialGradient(cx-r*.3,cy-r*.3,0, cx,cy,r);
        g2.addColorStop(0,   rgba(255,255,255,0.95));
        g2.addColorStop(0.3, rgba(...P,  0.90));
        g2.addColorStop(0.8, rgba(...N,  0.70));
        g2.addColorStop(1,   rgba(...N,  0.50));
        ctx.beginPath(); ctx.arc(cx,cy,r,0,Math.PI*2);
        ctx.fillStyle = g2; ctx.fill();
    }

    /* ── Dots riding the arms ── */
    const ARM_DEF = [
        { turns:3.5, phase:0,            col:P,  speed:0.00042 },
        { turns:3.2, phase:Math.PI*.5,   col:IC, speed:0.00034 },
        { turns:3.8, phase:Math.PI,      col:PU, speed:0.00050 },
        { turns:3.0, phase:Math.PI*1.5,  col:P,  speed:0.00038 },
    ];
    function drawDots(p, t){
        const { cx, cy, maxR } = p;
        DOTS.forEach(d => {
            const arm = ARM_DEF[d.arm];
            d.t = (d.t + arm.speed) % 1;
            const ang = d.t * arm.turns * Math.PI * 2 + arm.phase + t * arm.speed * 1000;
            const b   = maxR / (arm.turns * Math.PI * 2);
            const r   = b * ang;
            const x   = cx + Math.cos(ang) * r;
            const y   = cy + Math.sin(ang) * r;
            const a   = d.alpha * d.t * (1 - d.t * 0.5);
            ctx.beginPath(); ctx.arc(x, y, d.size, 0, Math.PI*2);
            ctx.fillStyle = rgba(...arm.col, a);
            ctx.fill();
        });
    }

    /* ── Typewriter text ── */
    const LINE1 = 'ALLCOM GADGETS', LINE2 = '256';
    const TOTAL  = LINE1.length + LINE2.length;
    const CHAR_MS = 85, WRITE_MS = TOTAL * CHAR_MS;
    const HOLD_MS = 1000, FADE_MS = 1000, PAUSE_MS = 300;
    const T_TOTAL = WRITE_MS + HOLD_MS + FADE_MS + PAUSE_MS;
    let start=null, cursorBlink=true, lastBlink=0;

    function drawWriting(p, vis, alpha, cur){
        const { cx, cy, maxR } = p;
        const fs1 = Math.min(p.leftW * 0.085, 52);
        const fs2 = Math.min(fs1 * 1.28, 66);
        const y1  = cy + maxR + fs1 * 1.4;
        const y2  = y1 + fs2 * 1.2;

        ctx.save();
        ctx.globalAlpha  = alpha;
        ctx.textBaseline = 'middle';
        ctx.textAlign    = 'left';
        ctx.shadowColor  = '#e91e8c';
        ctx.shadowBlur   = 20;

        const tg = ctx.createLinearGradient(cx-180,0,cx+180,0);
        tg.addColorStop(0,'#ffffff'); tg.addColorStop(.5,'#d0d5ff'); tg.addColorStop(1,'#e91e8c');

        const c1 = Math.min(vis, LINE1.length);
        const c2 = Math.max(0, vis - LINE1.length);

        ctx.font = '900 '+fs1+'px Segoe UI,Arial,sans-serif';
        const fw1 = ctx.measureText(LINE1).width;
        ctx.font = '900 '+fs2+'px Segoe UI,Arial,sans-serif';
        const fw2 = ctx.measureText(LINE2).width;
        const x1s = cx - fw1/2, x2s = cx - fw2/2;

        ctx.font = '900 '+fs1+'px Segoe UI,Arial,sans-serif';
        ctx.fillStyle = tg;
        ctx.fillText(LINE1.slice(0,c1), x1s, y1);

        if(c2 > 0){
            ctx.font = '900 '+fs2+'px Segoe UI,Arial,sans-serif';
            ctx.shadowColor='#fff'; ctx.shadowBlur=16;
            const tg2 = ctx.createLinearGradient(cx-80,0,cx+80,0);
            tg2.addColorStop(0,'#e91e8c'); tg2.addColorStop(1,'#ff6ec4');
            ctx.fillStyle = tg2;
            ctx.fillText(LINE2.slice(0,c2), x2s, y2);
        }

        if(cur){
            ctx.shadowBlur=6; ctx.shadowColor='#e91e8c'; ctx.fillStyle='#e91e8c';
            let bx,by,bh;
            if(vis <= LINE1.length){
                ctx.font='900 '+fs1+'px Segoe UI,Arial,sans-serif';
                bx = x1s + ctx.measureText(LINE1.slice(0,c1)).width + 3;
                by = y1 - fs1*.46; bh = fs1*.92;
            } else {
                ctx.font='900 '+fs2+'px Segoe UI,Arial,sans-serif';
                bx = x2s + ctx.measureText(LINE2.slice(0,c2)).width + 3;
                by = y2 - fs2*.46; bh = fs2*.92;
            }
            ctx.fillRect(bx, by, Math.max(2, fs1*.05), bh);
        }
        ctx.restore();
    }

    /* ── Main render loop ── */
    function frame(ts){
        if(!start) start=ts;
        const el = (ts - start) % T_TOTAL;
        const t  = ts * 0.001;

        if(ts - lastBlink > 530){ cursorBlink=!cursorBlink; lastBlink=ts; }

        const p  = getPanel();

        /* Draw plain background across full canvas */
        drawBg(p);

        /* ── HARD CLIP: nothing draws outside the left panel ── */
        ctx.save();
        ctx.beginPath();
        ctx.rect(0, 0, p.leftW, cv.height);
        ctx.clip();

        /* Clear any leaked shadow before drawing inside clip */
        ctx.shadowBlur = 0;

        /* 4 spiral arms at different speeds */
        drawSpiral(p, 3.5, 0,              P,  0.80,  t * 0.30);
        drawSpiral(p, 3.2, Math.PI * 0.5,  IC, 0.50, -t * 0.22);
        drawSpiral(p, 3.8, Math.PI,        PU, 0.65,  t * 0.18);
        drawSpiral(p, 3.0, Math.PI * 1.5,  P,  0.45, -t * 0.26);

        drawDots(p, t);
        drawCore(p, t);

        /* Typewriter text — also clipped to left panel */
        if(el < WRITE_MS)
            drawWriting(p, Math.floor((el / WRITE_MS) * TOTAL), 1, cursorBlink);
        else if(el < WRITE_MS + HOLD_MS)
            drawWriting(p, TOTAL, 1, cursorBlink);
        else if(el < WRITE_MS + HOLD_MS + FADE_MS){
            const prog = (el - WRITE_MS - HOLD_MS) / FADE_MS;
            const ep   = prog < .5 ? 2*prog*prog : 1 - Math.pow(-2*prog+2,2)/2;
            drawWriting(p, TOTAL, 1 - ep, false);
        }

        ctx.restore(); /* end hard clip */

        requestAnimationFrame(frame);
    }
    requestAnimationFrame(frame);
})();

function togglePw(){
    var i=document.getElementById('passwordInput'),ic=document.getElementById('eyeIcon');
    var h=i.type==='password'; i.type=h?'text':'password';
    ic.className=h?'bi bi-eye':'bi bi-eye-slash';
}
var em=document.getElementById('emailInput'), eh=document.getElementById('emailHint');
function okEmail(v){ return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()); }
em.addEventListener('input',function(){
    var v=this.value.trim();
    if(!v){ eh.className='field-hint'; this.classList.remove('is-valid','is-invalid'); return; }
    if(okEmail(v)){
        this.classList.remove('is-invalid'); this.classList.add('is-valid');
        eh.textContent='\u2713 Valid email'; eh.className='field-hint show ok';
    } else {
        this.classList.remove('is-valid'); this.classList.add('is-invalid');
        eh.textContent='\u2717 Enter a valid email (e.g. name@domain.com)';
        eh.className='field-hint show bad';
    }
});
em.addEventListener('blur',function(){
    if(!this.value.trim()){ eh.className='field-hint'; this.classList.remove('is-valid','is-invalid'); }
});
document.getElementById('loginForm').addEventListener('submit',function(e){
    if(!okEmail(em.value)){
        e.preventDefault(); em.classList.add('is-invalid');
        eh.textContent='\u2717 Enter a valid email before submitting.';
        eh.className='field-hint show bad'; em.focus();
    }
});
</script>
</body>
</html>
