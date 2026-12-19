<?php
if (session_status() === PHP_SESSION_NONE)
    session_start();

// Mark active link
$current_path = $_SERVER['SCRIPT_NAME'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ALLCOM GADGETS | <?= htmlspecialchars($page_title ?? 'Dashboard') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <link href="../assets/css/staff.css" rel="stylesheet">

    <style>
    /* ═══════════════════════════════════════════════
       RESET + BASE
    ═══════════════════════════════════════════════ */
    *, *::before, *::after { box-sizing: border-box; }
    html, body { height: 100%; margin: 0; overflow: hidden; }
    body { display: flex; flex-direction: row; background: #f4f5fb; }

    /* ═══════════════════════════════════════════════
       CSS VARIABLES
    ═══════════════════════════════════════════════ */
    :root {
        --sb-bg:          #1a1f5e;
        --sb-bg-dark:     #12163f;
        --sb-accent:      #e91e8c;
        --sb-accent-dim:  rgba(233,30,140,0.15);
        --sb-text:        rgba(255,255,255,0.72);
        --sb-text-bright: #ffffff;
        --sb-hover-bg:    rgba(255,255,255,0.08);
        --sb-active-bg:   rgba(233,30,140,0.18);
        --sb-width:       265px;
        --sb-width-mini:  68px;
        --topbar-h:       56px;
    }

    /* ═══════════════════════════════════════════════
       SIDEBAR SHELL
    ═══════════════════════════════════════════════ */
    .sidebar {
        width: var(--sb-width);
        background: var(--sb-bg);
        display: flex;
        flex-direction: column;
        flex-shrink: 0;
        height: 100vh;
        position: relative;
        z-index: 200;
        transition: width 0.28s cubic-bezier(.4,0,.2,1);
        overflow: hidden;
    }

    /* ── Brand / Logo ───────────────────────────── */
    .sidebar-brand {
        padding: 20px 18px 16px;
        background: var(--sb-bg-dark);
        display: flex;
        align-items: center;
        gap: 12px;
        flex-shrink: 0;
        min-height: 72px;
        position: relative;
    }
    .sidebar-brand .brand-logo {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        object-fit: cover;
        flex-shrink: 0;
        border: 2px solid rgba(233,30,140,0.5);
    }
    .sidebar-brand .brand-info { overflow: hidden; flex: 1; }
    .sidebar-brand .brand-name {
        font-size: 1rem;
        font-weight: 800;
        color: #fff;
        white-space: nowrap;
        line-height: 1.2;
        letter-spacing: -.3px;
    }
    .sidebar-brand .brand-tagline {
        font-size: 0.62rem;
        color: var(--sb-accent);
        white-space: nowrap;
        font-weight: 600;
        letter-spacing: .4px;
        text-transform: uppercase;
    }

    /* Collapse toggle button */
    .sb-toggle {
        position: absolute;
        right: -14px;
        top: 50%;
        transform: translateY(-50%);
        width: 28px; height: 28px;
        background: var(--sb-accent);
        border: none;
        border-radius: 50%;
        color: #fff;
        font-size: .75rem;
        display: flex; align-items: center; justify-content: center;
        cursor: pointer;
        z-index: 10;
        box-shadow: 0 2px 8px rgba(233,30,140,.4);
        transition: transform .28s, right .28s;
        flex-shrink: 0;
    }
    .sidebar.mini .sb-toggle { transform: translateY(-50%) rotate(180deg); }

    /* ── Search bar ─────────────────────────────── */
    .sb-search {
        padding: 12px 14px 8px;
        flex-shrink: 0;
    }
    .sb-search-inner {
        display: flex;
        align-items: center;
        gap: 8px;
        background: rgba(255,255,255,0.08);
        border-radius: 10px;
        padding: 7px 12px;
        border: 1.5px solid rgba(255,255,255,0.1);
        transition: border-color .15s;
    }
    .sb-search-inner:focus-within {
        border-color: var(--sb-accent);
        background: rgba(255,255,255,0.12);
    }
    .sb-search-inner i { color: rgba(255,255,255,.45); font-size: .85rem; flex-shrink: 0; }
    .sb-search-inner input {
        background: none; border: none; outline: none;
        color: #fff; font-size: .82rem; width: 100%;
    }
    .sb-search-inner input::placeholder { color: rgba(255,255,255,.35); }

    /* ── Scrollable nav ─────────────────────────── */
    .sidebar-nav {
        flex: 1;
        overflow-y: auto;
        overflow-x: hidden;
        padding: 4px 0 12px;
        scrollbar-width: thin;
        scrollbar-color: rgba(255,255,255,0.15) transparent;
    }
    .sidebar-nav::-webkit-scrollbar { width: 3px; }
    .sidebar-nav::-webkit-scrollbar-track { background: transparent; }
    .sidebar-nav::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.15); border-radius: 3px; }

    /* Section labels */
    .nav-label {
        font-size: 0.58rem;
        font-weight: 700;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        color: rgba(255,255,255,0.3);
        padding: 16px 18px 5px;
        white-space: nowrap;
        overflow: hidden;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .nav-label::after {
        content: '';
        flex: 1;
        height: 1px;
        background: rgba(255,255,255,0.08);
    }

    /* Nav links */
    .sidebar-nav a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 18px;
        color: var(--sb-text);
        text-decoration: none;
        font-size: 0.84rem;
        font-weight: 500;
        border-left: 3px solid transparent;
        transition: background .18s, color .18s, border-color .18s;
        white-space: nowrap;
        overflow: hidden;
        position: relative;
        margin: 1px 0;
    }
    .sidebar-nav a .nav-icon {
        font-size: 1rem;
        flex-shrink: 0;
        width: 22px;
        text-align: center;
        transition: color .18s;
    }
    .sidebar-nav a .nav-text {
        flex: 1;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: opacity .18s;
    }
    .sidebar-nav a .nav-badge {
        background: var(--sb-accent);
        color: #fff;
        font-size: .6rem;
        font-weight: 700;
        padding: 2px 6px;
        border-radius: 99px;
        flex-shrink: 0;
    }
    .sidebar-nav a:hover {
        background: var(--sb-hover-bg);
        color: var(--sb-text-bright);
        border-left-color: rgba(233,30,140,0.5);
    }
    .sidebar-nav a:hover .nav-icon { color: var(--sb-accent); }
    .sidebar-nav a.active {
        background: var(--sb-active-bg);
        color: var(--sb-text-bright);
        border-left-color: var(--sb-accent);
        font-weight: 700;
    }
    .sidebar-nav a.active .nav-icon { color: var(--sb-accent); }

    /* ── User profile footer ────────────────────── */
    .sb-user-footer {
        flex-shrink: 0;
        border-top: 1px solid rgba(255,255,255,0.08);
        padding: 14px 16px;
        display: flex;
        align-items: center;
        gap: 11px;
        background: var(--sb-bg-dark);
        overflow: hidden;
    }
    .sb-user-avatar {
        width: 36px; height: 36px;
        background: linear-gradient(135deg, var(--sb-accent), #ff6ec4);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: .9rem; color: #fff; font-weight: 800;
        flex-shrink: 0;
    }
    .sb-user-info { flex: 1; overflow: hidden; min-width: 0; }
    .sb-user-name {
        font-size: .82rem; font-weight: 700; color: #fff;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.2;
    }
    .sb-user-role {
        font-size: .65rem; color: var(--sb-accent); text-transform: uppercase;
        letter-spacing: .5px; font-weight: 600;
    }
    .sb-logout {
        background: rgba(233,30,140,0.15); border: none;
        color: rgba(255,255,255,.6); padding: 7px; border-radius: 9px;
        cursor: pointer; font-size: .9rem; flex-shrink: 0;
        text-decoration: none; display: flex; align-items: center;
        transition: background .15s, color .15s;
    }
    .sb-logout:hover { background: var(--sb-accent); color: #fff; }

    /* ═══════════════════════════════════════════════
       MINI (collapsed) SIDEBAR
    ═══════════════════════════════════════════════ */
    .sidebar.mini {
        width: var(--sb-width-mini);
    }
    .sidebar.mini .brand-info,
    .sidebar.mini .sb-search,
    .sidebar.mini .nav-label,
    .sidebar.mini .nav-text,
    .sidebar.mini .nav-badge,
    .sidebar.mini .sb-user-info,
    .sidebar.mini .sb-logout { display: none; }
    .sidebar.mini .sidebar-nav a {
        padding: 11px 0;
        justify-content: center;
        border-left: none;
        border-right: 3px solid transparent;
    }
    .sidebar.mini .sidebar-nav a:hover {
        border-right-color: var(--sb-accent);
        border-left: none;
    }
    .sidebar.mini .sidebar-nav a.active {
        border-right-color: var(--sb-accent);
        border-left: none;
    }
    .sidebar.mini .sidebar-nav a .nav-icon { width: auto; }
    .sidebar.mini .sidebar-brand { justify-content: center; padding: 16px 10px; }
    .sidebar.mini .sb-user-footer { justify-content: center; }
    /* Show only avatar when mini */
    .sidebar.mini .sb-logout { display: none; }

    /* Tooltip on mini icons */
    .sidebar.mini .sidebar-nav a { position: relative; }
    .sidebar.mini .sidebar-nav a::after {
        content: attr(data-label);
        position: absolute;
        left: calc(100% + 10px);
        top: 50%; transform: translateY(-50%);
        background: #12163f;
        color: #fff;
        padding: 5px 10px;
        border-radius: 8px;
        font-size: .75rem;
        font-weight: 600;
        white-space: nowrap;
        pointer-events: none;
        opacity: 0;
        transition: opacity .15s;
        z-index: 999;
        border: 1px solid rgba(233,30,140,.3);
        box-shadow: 0 4px 12px rgba(0,0,0,.2);
    }
    .sidebar.mini .sidebar-nav a:hover::after { opacity: 1; }

    /* ═══════════════════════════════════════════════
       MAIN CONTENT
    ═══════════════════════════════════════════════ */
    .main-content {
        flex: 1;
        display: flex;
        flex-direction: column;
        height: 100vh;
        overflow: hidden;
        min-width: 0;
    }

    /* Top bar */
    .top-bar {
        background: #fff;
        border-bottom: 1px solid #eceef8;
        color: #1a1f5e;
        padding: 0 22px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-shrink: 0;
        gap: 10px;
        height: var(--topbar-h);
        box-shadow: 0 1px 8px rgba(26,31,94,.06);
    }
    .top-bar .tb-left {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    .top-bar .tb-page-title {
        font-size: .95rem;
        font-weight: 700;
        color: #1a1f5e;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .top-bar .tb-right {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
    }
    .top-bar .tb-user-pill {
        display: flex; align-items: center; gap: 8px;
        background: #f4f5fb;
        border-radius: 99px;
        padding: 5px 12px 5px 5px;
        font-size: .78rem; font-weight: 600; color: #1a1f5e;
        white-space: nowrap;
    }
    .top-bar .tb-user-pill .pill-avatar {
        width: 26px; height: 26px;
        background: linear-gradient(135deg, #1a1f5e, #e91e8c);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: .68rem; color: #fff; font-weight: 800;
    }
    .top-bar .tb-role-badge {
        font-size: .6rem; font-weight: 700; padding: 2px 7px;
        border-radius: 99px; background: #e91e8c; color: #fff;
        text-transform: uppercase; letter-spacing: .4px;
    }

    /* Hamburger button — hidden on desktop */
    .btn-hamburger {
        display: none;
        background: #eceef8;
        border: none;
        color: #1a1f5e;
        border-radius: 9px;
        padding: 7px 10px;
        font-size: 1.1rem;
        cursor: pointer;
        flex-shrink: 0;
        transition: background .18s;
    }
    .btn-hamburger:hover { background: #dde1f0; }

    /* Page scroll area */
    main.container {
        flex: 1;
        overflow-y: auto;
        overflow-x: hidden;
    }

    /* ═══════════════════════════════════════════════
       OVERLAY (mobile only)
    ═══════════════════════════════════════════════ */
    .sidebar-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(10,12,40,0.55);
        z-index: 199;
        backdrop-filter: blur(2px);
    }
    .sidebar-overlay.show { display: block; }

    /* ═══════════════════════════════════════════════
       RESPONSIVE
    ═══════════════════════════════════════════════ */
    @media (max-width: 1100px) and (min-width: 769px) {
        .sidebar { width: var(--sb-width-mini); }
        .sidebar .brand-info,
        .sidebar .sb-search,
        .sidebar .nav-label,
        .sidebar .nav-text,
        .sidebar .nav-badge,
        .sidebar .sb-user-info { display: none; }
        .sidebar .sidebar-nav a {
            padding: 11px 0;
            justify-content: center;
            border-left: none;
            border-right: 3px solid transparent;
        }
        .sidebar .sidebar-nav a:hover { border-right-color: var(--sb-accent); border-left: none; }
        .sidebar .sidebar-nav a.active { border-right-color: var(--sb-accent); border-left: none; }
        .sidebar .sidebar-brand { justify-content: center; padding: 16px 10px; }
        .sidebar .sb-user-footer { justify-content: center; }
        .sidebar .sb-logout { display: none; }
        .sidebar .sb-toggle { display: none; }
        /* tooltips */
        .sidebar .sidebar-nav a { position: relative; }
        .sidebar .sidebar-nav a::after {
            content: attr(data-label);
            position: absolute;
            left: calc(100% + 10px);
            top: 50%; transform: translateY(-50%);
            background: #12163f;
            color: #fff;
            padding: 5px 10px;
            border-radius: 8px;
            font-size: .75rem; font-weight: 600;
            white-space: nowrap; pointer-events: none;
            opacity: 0; transition: opacity .15s;
            z-index: 999;
            border: 1px solid rgba(233,30,140,.3);
            box-shadow: 0 4px 12px rgba(0,0,0,.2);
        }
        .sidebar .sidebar-nav a:hover::after { opacity: 1; }
    }

    @media (max-width: 768px) {
        .sidebar {
            position: fixed;
            top: 0; left: 0;
            width: var(--sb-width);
            transform: translateX(-100%);
            z-index: 300;
            box-shadow: 6px 0 32px rgba(0,0,0,.3);
        }
        .sidebar.open { transform: translateX(0); }
        .sidebar .sb-toggle { display: none; }
        .btn-hamburger { display: flex; align-items: center; justify-content: center; }
        body { overflow: hidden; }
    }

    @media (max-width: 400px) {
        .sidebar { width: 240px; }
    }

    /* ── Pink accent strip in topbar ── */
    .top-bar::after {
        content: '';
        position: absolute;
        bottom: 0; left: 0; right: 0;
        height: 2px;
        background: linear-gradient(90deg, #1a1f5e, #e91e8c, #1a1f5e);
        opacity: .4;
    }
    .top-bar { position: relative; }
    </style>
</head>

<body>

<!-- Mobile overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

<!-- ═══════ SIDEBAR ══════════════════════════════════════ -->
<div class="sidebar" id="mainSidebar">

    <!-- Brand -->
    <div class="sidebar-brand">
        <img src="/assets/img/logo.png" alt="Allcom Logo" class="brand-logo">
        <div class="brand-info">
            <div class="brand-name">ALLCOM GADGETS</div>
        </div>
        <!-- Desktop collapse toggle -->
        <button class="sb-toggle" id="sidebarToggle" onclick="toggleSidebar()" title="Collapse sidebar">
            <i class="bi bi-chevron-left" id="toggleIcon"></i>
        </button>
    </div>

    <!-- Search -->
    <div class="sb-search" id="sbSearch">
        <div class="sb-search-inner">
            <i class="bi bi-search"></i>
            <input type="text" id="sbSearchInput" placeholder="Search menu..." autocomplete="off" oninput="filterNav(this.value)">
        </div>
    </div>

    <!-- Navigation -->
    <nav class="sidebar-nav" id="sidebarNav">

    <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>

        <div class="nav-label">Main</div>
        <a href="/admin/dashboard.php"       data-label="Dashboard"       class="<?= str_contains($current_path,'dashboard')       ? 'active' : '' ?>">
            <i class="bi bi-speedometer2 nav-icon"></i><span class="nav-text">Dashboard</span>
        </a>
        <a href="/admin/balance_sheet.php"   data-label="Balance Sheet"   class="<?= str_contains($current_path,'balance_sheet')   ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-line nav-icon"></i><span class="nav-text">Balance Sheet</span>
        </a>
        <a href="/admin/analytics.php"       data-label="Analytics"       class="<?= str_contains($current_path,'analytics')       ? 'active' : '' ?>">
            <i class="bi bi-graph-up-arrow nav-icon"></i><span class="nav-text">Analytics</span>
        </a>

        <div class="nav-label">Inventory</div>
        <a href="/admin/add_phone.php"       data-label="Add Phone"       class="<?= str_contains($current_path,'add_phone')       ? 'active' : '' ?>">
            <i class="bi bi-phone-fill nav-icon"></i><span class="nav-text">Add Phone</span>
        </a>
        <a href="/admin/upload_gadget.php"   data-label="Add Gadget"      class="<?= str_contains($current_path,'upload_gadget')   ? 'active' : '' ?>">
            <i class="fas fa-headphones nav-icon"></i><span class="nav-text">Add Gadget / Accessories</span>
        </a>
        <a href="/admin/manage_inventory.php" data-label="Edit Inventory" class="<?= str_contains($current_path,'manage_inventory')? 'active' : '' ?>">
            <i class="bi bi-pencil-square nav-icon"></i><span class="nav-text">Edit Inventory</span>
        </a>

        <div class="nav-label">Sales</div>
        <a href="/staff/sales.php"           data-label="Sell Phones"     class="<?= str_contains($current_path,'/sales.php')      ? 'active' : '' ?>">
            <i class="bi bi-cash-stack nav-icon"></i><span class="nav-text">Sell Phones</span>
        </a>
        <a href="/sell_gadget.php"           data-label="Sell Gadgets"    class="<?= str_contains($current_path,'sell_gadget')     ? 'active' : '' ?>">
            <i class="bi bi-receipt nav-icon"></i><span class="nav-text">Sell Gadgets</span>
        </a>
        <a href="/admin/qr_sale.php"         data-label="QR Sale"         class="<?= str_contains($current_path,'qr_sale')         ? 'active' : '' ?>">
            <i class="bi bi-qr-code-scan nav-icon"></i><span class="nav-text">Quick Sale QR</span>
        </a>
        <a href="/expenditures.php"          data-label="Expenditures"    class="<?= str_contains($current_path,'expenditures')    ? 'active' : '' ?>">
            <i class="bi bi-wallet2 nav-icon"></i><span class="nav-text">Expenditures</span>
        </a>

        <div class="nav-label">Operations</div>
        <a href="/staff/returns.php"         data-label="Returns"         class="<?= str_contains($current_path,'returns')         ? 'active' : '' ?>">
            <i class="bi bi-arrow-return-left nav-icon"></i><span class="nav-text">Returns</span>
        </a>
        <a href="/staff/swaps.php"           data-label="Swaps"           class="<?= str_contains($current_path,'/swaps.php')      ? 'active' : '' ?>">
            <i class="bi bi-arrow-left-right nav-icon"></i><span class="nav-text">Swaps</span>
        </a>
        <a href="/staff/swaps_debtors.php"   data-label="Swap Debtors"    class="<?= str_contains($current_path,'swaps_debtors')   ? 'active' : '' ?>">
            <i class="bi bi-exclamation-circle nav-icon"></i><span class="nav-text">Swap Debtors</span>
        </a>
        <a href="/staff/sales_debtors.php"   data-label="Sales Debtors"   class="<?= str_contains($current_path,'sales_debtors')   ? 'active' : '' ?>">
            <i class="bi bi-exclamation-triangle nav-icon"></i><span class="nav-text">Sales Debtors</span>
        </a>
        <a href="/admin/debt_approval.php"   data-label="Approve Debts"   class="<?= str_contains($current_path,'debt_approval')   ? 'active' : '' ?>">
            <i class="bi bi-check-circle nav-icon"></i><span class="nav-text">Approve Debts</span>
        </a>
        <a href="/admin/swap_approval.php"   data-label="Approve Swaps"   class="<?= str_contains($current_path,'swap_approval')   ? 'active' : '' ?>">
            <i class="bi bi-check2-circle nav-icon"></i><span class="nav-text">Approve Swaps</span>
        </a>

        <div class="nav-label">Admin</div>
        <a href="/admin/manage_users.php"    data-label="Manage Staff"    class="<?= str_contains($current_path,'manage_users')    ? 'active' : '' ?>">
            <i class="bi bi-people-fill nav-icon"></i><span class="nav-text">Manage Staff</span>
        </a>

    <?php else: ?>

        <div class="nav-label">Sales</div>
        <a href="/staff/sales.php"           data-label="Sell Phones"     class="<?= str_contains($current_path,'/sales.php')      ? 'active' : '' ?>">
            <i class="bi bi-cash-stack nav-icon"></i><span class="nav-text">Sell Phones</span>
        </a>
        <a href="/sell_gadget.php"           data-label="Sell Gadgets"    class="<?= str_contains($current_path,'sell_gadget')     ? 'active' : '' ?>">
            <i class="bi bi-receipt nav-icon"></i><span class="nav-text">Sell Gadgets</span>
        </a>
        <a href="/expenditures.php"          data-label="Expenditures"    class="<?= str_contains($current_path,'expenditures')    ? 'active' : '' ?>">
            <i class="bi bi-wallet2 nav-icon"></i><span class="nav-text">Expenditures</span>
        </a>

        <div class="nav-label">Operations</div>
        <a href="/staff/dashboard.php"       data-label="Dashboard"       class="<?= str_contains($current_path,'dashboard')       ? 'active' : '' ?>">
            <i class="bi bi-speedometer2 nav-icon"></i><span class="nav-text">Dashboard</span>
        </a>
        <a href="/staff/returns.php"         data-label="Returns"         class="<?= str_contains($current_path,'returns')         ? 'active' : '' ?>">
            <i class="bi bi-arrow-return-left nav-icon"></i><span class="nav-text">Returns</span>
        </a>
        <a href="/staff/swaps.php"           data-label="Swaps"           class="<?= str_contains($current_path,'/swaps.php')      ? 'active' : '' ?>">
            <i class="bi bi-arrow-left-right nav-icon"></i><span class="nav-text">Swaps</span>
        </a>
        <a href="/staff/swaps_debtors.php"   data-label="Swap Debtors"    class="<?= str_contains($current_path,'swaps_debtors')   ? 'active' : '' ?>">
            <i class="bi bi-exclamation-circle nav-icon"></i><span class="nav-text">Swap Debtors</span>
        </a>
        <a href="/staff/sales_debtors.php"   data-label="Sales Debtors"   class="<?= str_contains($current_path,'sales_debtors')   ? 'active' : '' ?>">
            <i class="bi bi-exclamation-triangle nav-icon"></i><span class="nav-text">Sales Debtors</span>
        </a>

    <?php endif; ?>

    </nav>

    <!-- User footer -->
    <div class="sb-user-footer" id="sbUserFooter">
        <div class="sb-user-avatar">
            <?= strtoupper(substr($_SESSION['name'] ?? $_SESSION['email'] ?? 'U', 0, 1)) ?>
        </div>
        <div class="sb-user-info">
            <div class="sb-user-name"><?= htmlspecialchars($_SESSION['name'] ?? $_SESSION['email'] ?? '') ?></div>
            <div class="sb-user-role"><?= ucfirst($_SESSION['role'] ?? 'staff') ?></div>
        </div>
        <a href="/logout.php" class="sb-logout" title="Logout">
            <i class="bi bi-box-arrow-right"></i>
        </a>
    </div>

</div>
<!-- ═══════ END SIDEBAR ═══════════════════════════════════ -->

<!-- ═══════ MAIN CONTENT ══════════════════════════════════ -->
<div class="main-content">

    <div class="top-bar">
        <div class="tb-left">
            <!-- Mobile hamburger -->
            <button class="btn-hamburger" id="hamburgerBtn" onclick="openSidebar()" aria-label="Open menu">
                <i class="bi bi-list"></i>
            </button>
            <span class="tb-page-title">
                <i class="bi bi-house-door me-1" style="color:#e91e8c;"></i>
                <?= htmlspecialchars($page_title ?? 'Dashboard') ?>
            </span>
        </div>
    </div>

    <main class="container mt-4">

<script>
/* ── Sidebar: open / close (mobile) ── */
function openSidebar() {
    document.getElementById('mainSidebar').classList.add('open');
    document.getElementById('sidebarOverlay').classList.add('show');
    document.body.style.overflow = 'hidden';
}
function closeSidebar() {
    document.getElementById('mainSidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
    document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSidebar(); });

/* ── Sidebar: collapse / expand (desktop) ── */
function toggleSidebar() {
    const sb = document.getElementById('mainSidebar');
    const icon = document.getElementById('toggleIcon');
    sb.classList.toggle('mini');
    // persist state
    localStorage.setItem('sb_mini', sb.classList.contains('mini') ? '1' : '0');
}
// Restore state on load
(function() {
    if (localStorage.getItem('sb_mini') === '1') {
        const sb = document.getElementById('mainSidebar');
        if (sb) sb.classList.add('mini');
    }
})();

/* ── Search / filter nav links ── */
function filterNav(query) {
    const q = query.toLowerCase().trim();
    const links = document.querySelectorAll('#sidebarNav a');
    const labels = document.querySelectorAll('#sidebarNav .nav-label');
    if (!q) {
        links.forEach(a => a.style.display = '');
        labels.forEach(l => l.style.display = '');
        return;
    }
    labels.forEach(l => l.style.display = 'none');
    links.forEach(a => {
        const text = (a.textContent || a.dataset.label || '').toLowerCase();
        a.style.display = text.includes(q) ? '' : 'none';
    });
}
</script>
