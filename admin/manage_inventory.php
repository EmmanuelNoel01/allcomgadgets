<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Inventory";

/* ══════════════════════════════════════════════════
   POST HANDLERS  (unchanged logic, same queries)
══════════════════════════════════════════════════ */
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['update_phone'])) {
        $id           = intval($_POST['phone_id']);
        $brand        = $_POST['brand'];
        $model        = $_POST['model'];
        $imei         = $_POST['imei'];
        $storage      = $_POST['storage'];
        $color        = $_POST['color'];
        $condition    = $_POST['condition'];
        $buying_price = floatval(str_replace(',', '', $_POST['buying_price']));
        $quantity     = intval($_POST['quantity']);
        $status       = $_POST['status'];
        $stmt = $conn->prepare("UPDATE phones SET brand=?,model=?,imei=?,storage=?,color=?,`condition`=?,buying_price=?,quantity=?,status=? WHERE id=?");
        $stmt->bind_param("ssssssdisi", $brand,$model,$imei,$storage,$color,$condition,$buying_price,$quantity,$status,$id);
        $stmt->execute(); $stmt->close();
        $flash = '<div class="inv-flash inv-flash-ok"><i class="bi bi-check-circle-fill"></i> Phone updated successfully.</div>';
    }

    if (isset($_POST['delete_phone'])) {
        $id = intval($_POST['phone_id']);
        $stmt = $conn->prepare("DELETE FROM phones WHERE id=?");
        $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close();
        $flash = '<div class="inv-flash inv-flash-err"><i class="bi bi-trash-fill"></i> Phone deleted.</div>';
    }

    if (isset($_POST['update_gadget'])) {
        $id            = intval($_POST['gadget_id']);
        $name          = $_POST['name'];
        $model         = $_POST['model'];
        $serial_number = $_POST['serial_number'];
        $specifications= $_POST['specifications'];
        $buying_price  = floatval(str_replace(',', '', $_POST['buying_price']));
        $quantity      = intval($_POST['quantity']);
        $stmt = $conn->prepare("UPDATE gadgets SET name=?,model=?,serial_number=?,specifications=?,buying_price=?,quantity=? WHERE id=?");
        $stmt->bind_param("ssssdii",$name,$model,$serial_number,$specifications,$buying_price,$quantity,$id);
        $stmt->execute(); $stmt->close();
        $flash = '<div class="inv-flash inv-flash-ok"><i class="bi bi-check-circle-fill"></i> Gadget updated successfully.</div>';
    }

    if (isset($_POST['delete_gadget'])) {
        $id = intval($_POST['gadget_id']);
        $stmt = $conn->prepare("DELETE FROM gadgets WHERE id=?");
        $stmt->bind_param("i",$id); $stmt->execute(); $stmt->close();
        $flash = '<div class="inv-flash inv-flash-err"><i class="bi bi-trash-fill"></i> Gadget deleted.</div>';
    }
}

/* ══════════════════════════════════════════════════
   PARAMS
══════════════════════════════════════════════════ */
$search_type    = $_GET['type']         ?? 'phones';
$brand_search   = trim($_GET['brand_search']  ?? '');
$model_search   = trim($_GET['model_search']  ?? '');
$date_from      = $_GET['date_from']    ?? '';
$date_to        = $_GET['date_to']      ?? '';
$supplier_filter= $_GET['supplier']     ?? '';
$q              = trim($_GET['q']       ?? '');   // unified search bar
$rows_per_page  = max(10, intval($_GET['rows'] ?? 25));
$page           = max(1,  intval($_GET['page'] ?? 1));
$offset         = ($page - 1) * $rows_per_page;
$edit_id        = intval($_GET['edit_id'] ?? 0);

require '../includes/header.php';
?>

<style>
/* ── Shell ───────────────────────────────────────────────────── */
.inv-page { background:#f4f5fb; min-height:100%; padding:28px 24px; }

/* ── Page title ──────────────────────────────────────────────── */
.inv-title { font-size:2rem; font-weight:800; color:#1a1f5e; margin:0 0 6px; }
.inv-sub   { font-size:.82rem; color:#9ca3af; margin:0 0 24px; }

/* ── Stat pills row ──────────────────────────────────────────── */
.inv-stats { display:flex; gap:12px; flex-wrap:wrap; margin-bottom:24px; }
.inv-stat-pill {
    background:#fff; border-radius:14px; padding:14px 20px;
    box-shadow:0 2px 10px rgba(0,0,0,.06); min-width:130px;
    display:flex; flex-direction:column; gap:2px;
}
.inv-stat-pill .sp-lbl { font-size:.68rem; font-weight:700; color:#9ca3af; text-transform:uppercase; letter-spacing:.5px; }
.inv-stat-pill .sp-val { font-size:1.5rem; font-weight:800; color:#1a1f5e; line-height:1.1; }
.inv-stat-pill .sp-bar { height:5px; border-radius:99px; margin-top:6px; }
.sp-bar.yellow { background:linear-gradient(90deg,#1a1f5e,#2a3180); }
.sp-bar.green  { background:linear-gradient(90deg,#34d399,#6ee7b7); }
.sp-bar.blue   { background:linear-gradient(90deg,#60a5fa,#93c5fd); }
.sp-bar.red    { background:linear-gradient(90deg,#f87171,#fca5a5); }

/* ── Main card ───────────────────────────────────────────────── */
.inv-card {
    background:#fff; border-radius:20px;
    box-shadow:0 4px 24px rgba(0,0,0,.07); overflow:hidden;
}

/* ── Toolbar ─────────────────────────────────────────────────── */
.inv-toolbar {
    display:flex; align-items:center; gap:10px; flex-wrap:wrap;
    padding:16px 20px; border-bottom:1px solid #f3f4f6;
}
/* Tab pills */
.inv-tab-pill {
    padding:7px 18px; border-radius:99px; font-size:.82rem; font-weight:600;
    border:1.5px solid #e5e7eb; color:#6b7280; background:#fff;
    cursor:pointer; text-decoration:none; transition:all .18s;
    white-space:nowrap;
}
.inv-tab-pill:hover { border-color:#1a1f5e; background:#eceef8; color:#1a1f5e; }
.inv-tab-pill.active { background:#1a1f5e; color:#fff; border-color:#1a1f5e; }
/* Filter chips */
.inv-chip {
    padding:7px 14px; border-radius:99px; font-size:.78rem; font-weight:600;
    border:1.5px solid #e5e7eb; color:#6b7280; background:#fff;
    cursor:pointer; display:inline-flex; align-items:center; gap:5px;
    white-space:nowrap; transition:all .18s;
}
.inv-chip:hover { border-color:#1a1f5e; background:#eceef8; color:#1a1f5e; }
.inv-chip.has-value { border-color:#1a1f5e; color:#1a1f5e; background:#eceef8; }
.inv-chip select, .inv-chip input[type=date], .inv-chip input[type=text] {
    border:none; background:transparent; outline:none;
    font-size:.78rem; font-weight:600; color:inherit;
    max-width:110px; cursor:pointer;
}
.inv-chip select option { background:#fff; color:#111827; }
/* Search bar */
.inv-search-wrap {
    display:flex; align-items:center; gap:8px;
    background:#eceef8; border-radius:99px; padding:7px 16px;
    flex:1; min-width:160px; max-width:340px;
    border:1.5px solid transparent; transition:border-color .18s;
}
.inv-search-wrap:focus-within { border-color:#1a1f5e; background:#fff; }
.inv-search-wrap i { color:#1a1f5e; font-size:1rem; flex-shrink:0; }
.inv-search-wrap input {
    border:none; background:transparent; outline:none;
    font-size:.85rem; color:#1a1f5e; width:100%;
}
.inv-search-wrap input::placeholder { color:#9ca3af; }
/* Right-side buttons */
.inv-toolbar-right { margin-left:auto; display:flex; gap:8px; align-items:center; }
.inv-btn {
    padding:8px 18px; border-radius:99px; font-size:.8rem; font-weight:700;
    border:none; cursor:pointer; display:inline-flex; align-items:center; gap:6px;
    transition:all .18s; text-decoration:none;
}
.inv-btn.primary { background:#1a1f5e; color:#fff; }
.inv-btn.primary:hover { background:#12163f; }
.inv-btn.outline { background:#fff; color:#1a1f5e; border:1.5px solid #c7d2ef; }
.inv-btn.outline:hover { background:#eceef8; border-color:#1a1f5e; }
.inv-btn.yellow { background:#1a1f5e; color:#fff; }
.inv-btn.yellow:hover { background:#12163f; }

/* ── Table ───────────────────────────────────────────────────── */
.inv-table { width:100%; border-collapse:collapse; font-size:.83rem; }
.inv-table thead th {
    background:#eceef8; color:#1a1f5e; font-weight:700;
    font-size:.7rem; text-transform:uppercase; letter-spacing:.5px;
    padding:11px 16px; border-bottom:1px solid #d0d5e8;
    white-space:nowrap; user-select:none;
}
.inv-table thead th.sortable { cursor:pointer; }
.inv-table thead th.sortable:hover { color:#374151; }
.inv-table thead th .sort-icon { margin-left:4px; opacity:.4; font-size:.65rem; }
.inv-table tbody td {
    padding:12px 16px; border-bottom:1px solid #f4f5fb;
    color:#1a1f5e; vertical-align:middle;
}
.inv-table tbody tr:last-child td { border-bottom:none; }
.inv-table tbody tr { transition:background .12s; }
.inv-table tbody tr:hover td { background:#eceef8; }
.inv-table tbody tr.highlighted td { background:#dce4f5; outline:2px solid #1a1f5e; }

/* Model cell */
.phone-model-cell .pm-brand { font-weight:700; color:#1a1f5e; font-size:.84rem; }
.phone-model-cell .pm-model { font-size:.72rem; color:#9ca3af; margin-top:1px; }
/* IMEI chip */
.imei-chip {
    font-family:monospace; font-size:.72rem; background:#f3f4f6;
    color:#374151; padding:2px 8px; border-radius:6px; white-space:nowrap;
}
/* Status badge */
.status-badge {
    display:inline-flex; align-items:center; gap:5px;
    padding:3px 10px; border-radius:99px; font-size:.7rem; font-weight:700;
}
.status-badge::before { content:''; width:6px; height:6px; border-radius:50%; display:inline-block; }
.sb-available  { background:#ecfdf5; color:#065f46; } .sb-available::before  { background:#10b981; }
.sb-sold       { background:#eff6ff; color:#1e40af; } .sb-sold::before       { background:#3b82f6; }
.sb-returned   { background:#fffbeb; color:#92400e; } .sb-returned::before   { background:#f59e0b; }
.sb-swapped    { background:#f3e8ff; color:#6b21a8; } .sb-swapped::before    { background:#a855f7; }
.sb-damaged    { background:#fff1f2; color:#9f1239; } .sb-damaged::before    { background:#f43f5e; }
/* Condition badge */
.cond-badge { font-size:.7rem; font-weight:600; padding:2px 9px; border-radius:99px; }
.cb-new   { background:#ecfdf5; color:#065f46; }
.cb-used  { background:#f3f4f6; color:#374151; }
.cb-refurb{ background:#eff6ff; color:#1e40af; }
/* Price cell */
.price-cell { font-weight:700; color:#1a1f5e; white-space:nowrap; }
/* Action buttons */
.act-btn {
    width:32px; height:32px; border-radius:9px; border:1.5px solid #e5e7eb;
    background:#fff; color:#6b7280; display:inline-flex; align-items:center;
    justify-content:center; cursor:pointer; transition:all .15s; font-size:.85rem;
}
.act-btn:hover { border-color:#1a1f5e; color:#1a1f5e; background:#eceef8; }
.act-btn.del:hover { border-color:#f87171; color:#b91c1c; background:#fff1f2; }

/* ── Pagination ──────────────────────────────────────────────── */
.inv-pag-row {
    display:flex; align-items:center; justify-content:space-between;
    padding:14px 20px; border-top:1px solid #f3f4f6; flex-wrap:wrap; gap:10px;
}
.inv-pag-info { font-size:.75rem; color:#9ca3af; }
.inv-pag-list { display:flex; gap:4px; list-style:none; margin:0; padding:0; flex-wrap:wrap; }
.inv-pag-list li a,
.inv-pag-list li span {
    display:inline-flex; align-items:center; justify-content:center;
    min-width:34px; height:34px; padding:0 6px;
    border-radius:10px; font-size:.78rem; font-weight:600;
    border:1.5px solid #e5e7eb; color:#6b7280; background:#fff;
    text-decoration:none; transition:all .15s; white-space:nowrap;
}
.inv-pag-list li a:hover   { background:#eceef8; border-color:#1a1f5e; color:#1a1f5e; }
.inv-pag-list li.pg-active a { background:#1a1f5e; color:#fff; border-color:#1a1f5e; }
.inv-pag-list li.pg-disabled span { color:#d1d5db; background:#fafafa; cursor:default; }
.inv-pag-list li.pg-dots span { border:none; background:transparent; color:#9ca3af; }

/* ── Fix-mode banner ─────────────────────────────────────────── */
.fix-banner {
    display:flex; align-items:center; gap:12px; flex-wrap:wrap;
    background:#eceef8; border:1.5px solid #c7d2ef; border-radius:14px;
    padding:12px 18px; margin-bottom:20px; font-size:.84rem; color:#1a1f5e;
}
.fix-banner i { font-size:1.1rem; color:#1a1f5e; flex-shrink:0; }

/* ── Flash messages ──────────────────────────────────────────── */
.inv-flash {
    display:flex; align-items:center; gap:10px;
    padding:12px 18px; border-radius:12px; font-size:.84rem; font-weight:600;
    margin-bottom:16px;
}
.inv-flash-ok  { background:#ecfdf5; color:#065f46; border:1.5px solid #a7f3d0; }
.inv-flash-err { background:#fff1f2; color:#9f1239; border:1.5px solid #fecdd3; }

/* ── Empty state ─────────────────────────────────────────────── */
.inv-empty { padding:52px 20px; text-align:center; color:#d1d5db; }
.inv-empty i { font-size:2.8rem; display:block; margin-bottom:10px; }
.inv-empty p { font-size:.88rem; color:#9ca3af; margin:0; }
</style>

<div class="inv-page">

<?= $flash ?>

<?php if ($edit_id > 0): ?>
<div class="fix-banner">
    <i class="bi bi-exclamation-triangle-fill"></i>
    <span>Showing only the phone with a <strong>wrong buying price</strong> from the Balance Sheet. Correct the buying price below and click <strong>Update</strong>.</span>
    <a href="manage_inventory.php?type=phones" class="inv-btn outline" style="margin-left:auto;padding:5px 14px;font-size:.76rem;">
        <i class="bi bi-arrow-left"></i> Back to full list
    </a>
</div>
<?php endif; ?>

<?php
/* ══════════════════════════════════════════════════
   STAT QUERIES for pills
══════════════════════════════════════════════════ */
$stats = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM phones WHERE status='Available') AS avail,
        (SELECT COUNT(*) FROM phones WHERE status='Sold')      AS sold,
        (SELECT COUNT(*) FROM phones WHERE status='Damaged')   AS damaged,
        (SELECT COUNT(*) FROM gadgets WHERE quantity > 0)      AS gadgets
")->fetch_assoc();
?>

<!-- ── Stat pills ──────────────────────────────────────────── -->
<div class="inv-stats">
    <div class="inv-stat-pill">
        <span class="sp-lbl">Available</span>
        <span class="sp-val"><?= number_format($stats['avail']) ?></span>
        <div class="sp-bar green"></div>
    </div>
    <div class="inv-stat-pill">
        <span class="sp-lbl">Damaged</span>
        <span class="sp-val"><?= number_format($stats['damaged']) ?></span>
        <div class="sp-bar red"></div>
    </div>
    <div class="inv-stat-pill">
        <span class="sp-lbl">Gadgets</span>
        <span class="sp-val"><?= number_format($stats['gadgets']) ?></span>
        <div class="sp-bar yellow"></div>
    </div>
</div>

<!-- ── Main card ──────────────────────────────────────────── -->
<div class="inv-card">

    <!-- Toolbar -->
    <form method="get" id="filterForm">
    <input type="hidden" name="type" value="<?= htmlspecialchars($search_type) ?>">
    <input type="hidden" name="rows" value="<?= $rows_per_page ?>">
    <div class="inv-toolbar">

        <!-- Type tabs -->
        <a href="?type=phones<?= $brand_search ? '&brand_search='.urlencode($brand_search) : '' ?>"
           class="inv-tab-pill <?= $search_type==='phones'?'active':'' ?>">
            <i class="bi bi-phone me-1"></i> Phones
        </a>
        <a href="?type=gadgets<?= $brand_search ? '&brand_search='.urlencode($brand_search) : '' ?>"
           class="inv-tab-pill <?= $search_type==='gadgets'?'active':'' ?>">
            <i class="bi bi-headphones me-1"></i> Gadgets
        </a>

        <!-- Filter chips (phones only) -->
        <?php if ($search_type === 'phones'): ?>
        <span class="inv-chip <?= $brand_search?'has-value':'' ?>">
            <i class="bi bi-upc-scan"></i>
            <input type="text" name="brand_search" id="imeiChipInput" placeholder="Search by IMEI" value="<?= htmlspecialchars($brand_search) ?>" style="width:140px;" autocomplete="off" inputmode="numeric">
        </span>
        <span class="inv-chip <?= $supplier_filter?'has-value':'' ?>">
            <i class="bi bi-person"></i>
            <input type="text" name="supplier" placeholder="Supplier" value="<?= htmlspecialchars($supplier_filter) ?>" style="width:90px;">
        </span>
        <span class="inv-chip <?= $date_from?'has-value':'' ?>">
            <i class="bi bi-calendar"></i>
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" title="From date">
        </span>
        <span class="inv-chip <?= $date_to?'has-value':'' ?>">
            <i class="bi bi-calendar-check"></i>
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" title="To date">
        </span>
        <?php endif; ?>

        <!-- Unified search bar -->
        <div class="inv-search-wrap">
            <i class="bi bi-search"></i>
            <input type="text" name="q" placeholder="Search IMEI, model, color..." value="<?= htmlspecialchars($q) ?>">
        </div>

        <!-- Right: rows + search + add -->
        <div class="inv-toolbar-right">
            <span class="inv-chip" style="padding:5px 10px;">
                <i class="bi bi-list-ol"></i>
                <select name="rows" onchange="document.getElementById('filterForm').submit()" style="width:50px;">
                    <?php foreach([10,25,50,100] as $r): ?>
                    <option value="<?=$r?>" <?=$rows_per_page==$r?'selected':''?>><?=$r?></option>
                    <?php endforeach; ?>
                </select>
            </span>
            <button type="submit" class="inv-btn yellow">
                <i class="bi bi-funnel"></i> Search
            </button>
            <a href="manage_inventory.php?type=<?= htmlspecialchars($search_type) ?>" class="inv-btn outline">
                <i class="bi bi-x"></i> Clear
            </a>
            <?php if ($search_type === 'phones'): ?>
            <a href="add_phone.php" class="inv-btn primary">
                <i class="bi bi-plus"></i> Add Phone
            </a>
            <?php else: ?>
            <a href="upload_gadget.php" class="inv-btn primary">
                <i class="bi bi-plus"></i> Add Gadget
            </a>
            <?php endif; ?>
        </div>
    </div>
    </form>

    <?php
    /* ══════════════════════════════════════════════════
       BUILD QUERY
    ══════════════════════════════════════════════════ */
    if ($search_type === 'phones') {

        if ($edit_id > 0) {
            $where  = "WHERE id = $edit_id";
            $params = []; $types = '';
        } else {
            $where  = "WHERE status != 'sold'";
            $params = []; $types = '';

            if ($brand_search !== '') { $where .= " AND imei LIKE ?"; $params[] = "%$brand_search%"; $types .= 's'; }
            if ($supplier_filter!=='') { $where .= " AND supplier LIKE ?"; $params[] = "%$supplier_filter%"; $types .= 's'; }
            if ($date_from !== '')    { $where .= " AND DATE(added_at) >= ?"; $params[] = $date_from; $types .= 's'; }
            if ($date_to   !== '')    { $where .= " AND DATE(added_at) <= ?"; $params[] = $date_to;   $types .= 's'; }
            if ($q !== '') {
                $where .= " AND (brand LIKE ? OR model LIKE ? OR imei LIKE ? OR color LIKE ? OR supplier LIKE ?)";
                $qw = "%$q%";
                $params = array_merge($params, [$qw,$qw,$qw,$qw,$qw]);
                $types .= 'sssss';
            }
        }

        // Count
        $cnt_stmt = $conn->prepare("SELECT COUNT(*) FROM phones $where");
        if ($params) $cnt_stmt->bind_param($types, ...$params);
        $cnt_stmt->execute(); $cnt_stmt->bind_result($total_rows); $cnt_stmt->fetch(); $cnt_stmt->close();
        $total_pages = max(1, (int)ceil($total_rows / $rows_per_page));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $rows_per_page;

        // Data
        $data_stmt = $conn->prepare("SELECT * FROM phones $where ORDER BY added_at DESC LIMIT ?,?");
        $dp = array_merge($params, [$offset, $rows_per_page]);
        $dt = $types . 'ii';
        $data_stmt->bind_param($dt, ...$dp);
        $data_stmt->execute();
        $result = $data_stmt->get_result();

        // ── Phones table ────────────────────────────
        ?>
        <div class="table-responsive">
        <table class="inv-table">
            <thead>
                <tr>
                    <th>Device</th>
                    <th>IMEI</th>
                    <th>Storage</th>
                    <th>Color</th>
                    <th>Condition</th>
                    <th>Buying Price</th>
                    <th>Supplier</th>
                    <th>Status</th>
                    <th>Added</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($result->num_rows === 0): ?>
                <tr><td colspan="10">
                    <div class="inv-empty">
                        <i class="bi bi-inbox"></i>
                        <p>No phones found matching your filters.</p>
                    </div>
                </td></tr>
            <?php else: while ($phone = $result->fetch_assoc()):
                $sb = 'sb-'.strtolower($phone['status']);
                $cb = match($phone['condition']) { 'New'=>'cb-new','Refurbished'=>'cb-refurb', default=>'cb-used' };
                $is_fix = ($edit_id === (int)$phone['id']);
            ?>
                <tr class="<?= $is_fix?'highlighted':'' ?>">
                    <td>
                        <div class="phone-model-cell">
                            <div class="pm-brand"><?= htmlspecialchars($phone['brand']) ?></div>
                            <div class="pm-model"><?= htmlspecialchars($phone['model']) ?></div>
                        </div>
                    </td>
                    <td><span class="imei-chip"><?= htmlspecialchars($phone['imei']) ?></span></td>
                    <td><?= htmlspecialchars($phone['storage']) ?></td>
                    <td><?= htmlspecialchars($phone['color']) ?></td>
                    <td><span class="cond-badge <?= $cb ?>"><?= htmlspecialchars($phone['condition']) ?></span></td>
                    <td class="price-cell">UGX <?= number_format($phone['buying_price']) ?></td>
                    <td><?= htmlspecialchars($phone['supplier'] ?? '') ?></td>
                    <td><span class="status-badge <?= $sb ?>"><?= htmlspecialchars($phone['status']) ?></span></td>
                    <td style="color:#9ca3af;white-space:nowrap;font-size:.75rem;"><?= date('d M Y', strtotime($phone['added_at'])) ?></td>
                    <td>
                        <div style="display:flex;gap:5px;">
                            <button class="act-btn edit-phone-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editPhoneModal"
                                    data-phone='<?= htmlspecialchars(json_encode($phone), ENT_QUOTES) ?>'
                                    title="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Delete this phone record?');">
                                <input type="hidden" name="phone_id" value="<?= $phone['id'] ?>">
                                <button type="submit" name="delete_phone" class="act-btn del" title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endwhile; endif; ?>
            </tbody>
        </table>
        </div>
        <?php

        $data_stmt->close();

    } else {
        // ══ GADGETS ══════════════════════════════════
        $gw = "WHERE 1=1"; $gp = []; $gt = '';
        if ($q !== '') {
            $gw .= " AND (name LIKE ? OR model LIKE ? OR serial_number LIKE ?)";
            $qw = "%$q%"; $gp = array_merge($gp,[$qw,$qw,$qw]); $gt .= 'sss';
        }
        $gcnt = $conn->prepare("SELECT COUNT(*) FROM gadgets $gw");
        if ($gp) $gcnt->bind_param($gt,...$gp);
        $gcnt->execute(); $gcnt->bind_result($total_rows); $gcnt->fetch(); $gcnt->close();
        $total_pages = max(1,(int)ceil($total_rows/$rows_per_page));
        $page   = min($page,$total_pages);
        $offset = ($page-1)*$rows_per_page;

        $gd = $conn->prepare("SELECT * FROM gadgets $gw ORDER BY added_at DESC LIMIT ?,?");
        $gdp = array_merge($gp,[$offset,$rows_per_page]); $gdt = $gt.'ii';
        $gd->bind_param($gdt,...$gdp); $gd->execute(); $gres = $gd->get_result();
        ?>
        <div class="table-responsive">
        <table class="inv-table">
            <thead>
                <tr>
                    <th>Name</th><th>Model</th><th>Serial No.</th>
                    <th>Specifications</th><th>Buying Price</th>
                    <th>Qty</th><th>Supplier</th><th>Added</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($gres->num_rows === 0): ?>
                <tr><td colspan="9">
                    <div class="inv-empty"><i class="bi bi-inbox"></i><p>No gadgets found.</p></div>
                </td></tr>
            <?php else: while ($g = $gres->fetch_assoc()): ?>
                <tr>
                    <td class="fw-semibold"><?= htmlspecialchars($g['name']) ?></td>
                    <td><?= htmlspecialchars($g['model'] ?? '') ?></td>
                    <td><span class="imei-chip"><?= htmlspecialchars($g['serial_number'] ?? '') ?></span></td>
                    <td style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#6b7280;"><?= htmlspecialchars($g['specifications'] ?? '') ?></td>
                    <td class="price-cell">UGX <?= number_format($g['buying_price']) ?></td>
                    <td><?= $g['quantity'] ?></td>
                    <td><?= htmlspecialchars($g['supplier'] ?? '') ?></td>
                    <td style="color:#9ca3af;white-space:nowrap;font-size:.75rem;"><?= date('d M Y', strtotime($g['added_at'])) ?></td>
                    <td>
                        <div style="display:flex;gap:5px;">
                            <button class="act-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editGadgetModal"
                                    data-gadget='<?= htmlspecialchars(json_encode($g), ENT_QUOTES) ?>'
                                    title="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Delete this gadget?');">
                                <input type="hidden" name="gadget_id" value="<?= $g['id'] ?>">
                                <button type="submit" name="delete_gadget" class="act-btn del" title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endwhile; endif; ?>
            </tbody>
        </table>
        </div>
        <?php $gd->close();
    }
    ?>

    <!-- ── Pagination ──────────────────────────────────────── -->
    <?php if ($total_pages > 1):
        $pbase_params = array_filter([
            'type'         => $search_type,
            'brand_search' => $brand_search,
            'supplier'     => $supplier_filter,
            'date_from'    => $date_from,
            'date_to'      => $date_to,
            'q'            => $q,
            'rows'         => $rows_per_page,
        ]);
        $pbase = '?' . http_build_query($pbase_params) . '&page=';

        $start_r = max(1, $page - 2);
        $end_r   = min($total_pages, $page + 2);
    ?>
    <div class="inv-pag-row">
        <span class="inv-pag-info">
            Showing <?= number_format(($page-1)*$rows_per_page+1) ?>
            to <?= number_format(min($page*$rows_per_page,$total_rows)) ?>
            of <?= number_format($total_rows) ?> records
        </span>
        <ul class="inv-pag-list">

            <!-- First -->
            <li class="<?= $page<=1?'pg-disabled':'' ?>">
                <?= $page<=1
                    ? '<span title="First"><i class="bi bi-chevron-double-left"></i></span>'
                    : '<a href="'.$pbase.'1" title="First"><i class="bi bi-chevron-double-left"></i></a>' ?>
            </li>
            <!-- Prev -->
            <li class="<?= $page<=1?'pg-disabled':'' ?>">
                <?= $page<=1
                    ? '<span><i class="bi bi-chevron-left"></i></span>'
                    : '<a href="'.$pbase.($page-1).'"><i class="bi bi-chevron-left"></i></a>' ?>
            </li>

            <?php if ($start_r > 1): ?>
                <li><a href="<?= $pbase ?>1">1</a></li>
                <?php if ($start_r > 2): ?><li class="pg-dots"><span>...</span></li><?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $start_r; $i <= $end_r; $i++): ?>
            <li class="<?= $i===$page?'pg-active':'' ?>">
                <a href="<?= $pbase.$i ?>"><?= number_format($i) ?></a>
            </li>
            <?php endfor; ?>

            <?php if ($end_r < $total_pages): ?>
                <?php if ($end_r < $total_pages - 1): ?><li class="pg-dots"><span>...</span></li><?php endif; ?>
                <li><a href="<?= $pbase.$total_pages ?>"><?= number_format($total_pages) ?></a></li>
            <?php endif; ?>

            <!-- Next -->
            <li class="<?= $page>=$total_pages?'pg-disabled':'' ?>">
                <?= $page>=$total_pages
                    ? '<span><i class="bi bi-chevron-right"></i></span>'
                    : '<a href="'.$pbase.($page+1).'"><i class="bi bi-chevron-right"></i></a>' ?>
            </li>
            <!-- Last -->
            <li class="<?= $page>=$total_pages?'pg-disabled':'' ?>">
                <?= $page>=$total_pages
                    ? '<span title="Last"><i class="bi bi-chevron-double-right"></i></span>'
                    : '<a href="'.$pbase.$total_pages.'" title="Last"><i class="bi bi-chevron-double-right"></i></a>' ?>
            </li>

        </ul>
    </div>
    <?php endif; ?>

</div><!-- /inv-card -->
</div><!-- /inv-page -->

<!-- ═══════════════════════════════════════════════
     EDIT PHONE MODAL  (unchanged logic)
═══════════════════════════════════════════════ -->
<div class="modal fade" id="editPhoneModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" id="editPhoneForm">
      <input type="hidden" name="phone_id" id="phone_id">
      <div class="modal-content" style="border-radius:16px;border:none;">
        <div class="modal-header" style="border-bottom:1px solid #f3f4f6;padding:18px 24px;">
          <h5 class="modal-title" style="font-weight:700;color:#1a1f5e;">Edit Phone</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3" style="padding:20px 24px;">
          <div class="col-md-6"><label class="form-label fw-semibold">Brand</label><input type="text" id="edit_brand" name="brand" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Model</label><input type="text" id="edit_model" name="model" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">IMEI</label><input type="text" id="edit_imei" name="imei" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Storage</label><input type="text" id="edit_storage" name="storage" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Color</label><input type="text" id="edit_color" name="color" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Condition</label>
            <select id="edit_condition" name="condition" class="form-select" required>
              <option value="New">New</option><option value="Refurbished">Refurbished</option><option value="Used">Used</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Buying Price (UGX)</label>
            <input type="text" inputmode="numeric" id="edit_buying_price" name="buying_price" class="form-control" required autocomplete="off">
          </div>
          <div class="col-md-6"><label class="form-label fw-semibold">Quantity</label><input type="number" min="0" id="edit_quantity" name="quantity" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Status</label>
            <select id="edit_status" name="status" class="form-select" required>
              <option value="Available">Available</option><option value="Sold">Sold</option>
              <option value="Returned">Returned</option><option value="Swapped">Swapped</option>
              <option value="Damaged">Damaged</option>
            </select>
          </div>
        </div>
        <div class="modal-footer" style="border-top:1px solid #f3f4f6;padding:14px 24px;">
          <button type="submit" name="update_phone" class="inv-btn yellow" style="border-radius:9px;padding:9px 22px;">
            <i class="bi bi-check-lg"></i> Update
          </button>
          <button type="button" class="inv-btn outline" data-bs-dismiss="modal" style="border-radius:9px;padding:9px 22px;">Cancel</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══════════════════════════════════════════════
     EDIT GADGET MODAL  (unchanged logic)
═══════════════════════════════════════════════ -->
<div class="modal fade" id="editGadgetModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" id="editGadgetForm">
      <input type="hidden" name="gadget_id" id="gadget_id">
      <div class="modal-content" style="border-radius:16px;border:none;">
        <div class="modal-header" style="border-bottom:1px solid #f3f4f6;padding:18px 24px;">
          <h5 class="modal-title" style="font-weight:700;color:#1a1f5e;">Edit Gadget</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3" style="padding:20px 24px;">
          <div class="col-md-6"><label class="form-label fw-semibold">Name</label><input type="text" id="edit_gname" name="name" class="form-control" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Model</label><input type="text" id="edit_gmodel" name="model" class="form-control"></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Serial Number</label><input type="text" id="edit_gserial" name="serial_number" class="form-control"></div>
          <div class="col-12"><label class="form-label fw-semibold">Specifications</label><textarea id="edit_gspecs" name="specifications" class="form-control" rows="2"></textarea></div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Buying Price (UGX)</label>
            <input type="text" inputmode="numeric" id="edit_gbuying_price" name="buying_price" class="form-control" required autocomplete="off">
          </div>
          <div class="col-md-6"><label class="form-label fw-semibold">Quantity</label><input type="number" min="0" id="edit_gquantity" name="quantity" class="form-control" required></div>
        </div>
        <div class="modal-footer" style="border-top:1px solid #f3f4f6;padding:14px 24px;">
          <button type="submit" name="update_gadget" class="inv-btn yellow" style="border-radius:9px;padding:9px 22px;">
            <i class="bi bi-check-lg"></i> Update
          </button>
          <button type="button" class="inv-btn outline" data-bs-dismiss="modal" style="border-radius:9px;padding:9px 22px;">Cancel</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ── IMEI type-search: submit form after user pauses typing ─── */
    const imeiInput = document.getElementById('imeiChipInput');
    if (imeiInput) {
        let imeiTimer;
        imeiInput.addEventListener('input', function () {
            clearTimeout(imeiTimer);
            imeiTimer = setTimeout(function () {
                document.getElementById('filterForm').submit();
            }, 420); // wait 420ms after last keystroke
        });
        // Highlight chip border while typing
        imeiInput.addEventListener('focus', function () {
            this.closest('.inv-chip').style.borderColor = '#1a1f5e';
            this.closest('.inv-chip').style.color = '#1a1f5e';
        });
        imeiInput.addEventListener('blur', function () {
            if (!this.value) {
                this.closest('.inv-chip').style.borderColor = '';
                this.closest('.inv-chip').style.color = '';
            }
        });
    }

    /* ── Phone modal ───────────────────────────────────── */
    document.getElementById('editPhoneModal')
        .addEventListener('show.bs.modal', function (e) {
            const p = JSON.parse(e.relatedTarget.getAttribute('data-phone'));
            document.getElementById('phone_id').value         = p.id;
            document.getElementById('edit_brand').value       = p.brand;
            document.getElementById('edit_model').value       = p.model;
            document.getElementById('edit_imei').value        = p.imei;
            document.getElementById('edit_storage').value     = p.storage;
            document.getElementById('edit_color').value       = p.color;
            document.getElementById('edit_condition').value   = p.condition;
            document.getElementById('edit_quantity').value    = p.quantity;
            document.getElementById('edit_status').value      = p.status;
            // Format buying price with commas
            const bp = document.getElementById('edit_buying_price');
            bp.value = p.buying_price
                ? Number(p.buying_price).toLocaleString('en-US',{maximumFractionDigits:0})
                : '';
        });

    /* ── Gadget modal ──────────────────────────────────── */
    document.getElementById('editGadgetModal')
        .addEventListener('show.bs.modal', function (e) {
            const g = JSON.parse(e.relatedTarget.getAttribute('data-gadget'));
            document.getElementById('gadget_id').value          = g.id;
            document.getElementById('edit_gname').value         = g.name;
            document.getElementById('edit_gmodel').value        = g.model    ?? '';
            document.getElementById('edit_gserial').value       = g.serial_number ?? '';
            document.getElementById('edit_gspecs').value        = g.specifications ?? '';
            document.getElementById('edit_gquantity').value     = g.quantity;
            const gbp = document.getElementById('edit_gbuying_price');
            gbp.value = g.buying_price
                ? Number(g.buying_price).toLocaleString('en-US',{maximumFractionDigits:0})
                : '';
        });

    /* ── Strip commas before submit ────────────────────── */
    ['editPhoneForm','editGadgetForm'].forEach(function(fid) {
        const f = document.getElementById(fid);
        if (!f) return;
        f.addEventListener('submit', function () {
            f.querySelectorAll('input[inputmode="numeric"]').forEach(function(inp) {
                inp.value = inp.value.replace(/,/g, '');
            });
        });
    });

    /* ── Money formatter for modal price inputs ─────────── */
    ['edit_buying_price','edit_gbuying_price'].forEach(function(id) {
        const inp = document.getElementById(id);
        if (!inp) return;
        inp.addEventListener('input', function () {
            const digits = this.value.replace(/\D/g,'');
            const pos = this.selectionStart, oldLen = this.value.length;
            this.value = digits ? Number(digits).toLocaleString('en-US') : '';
            const newLen = this.value.length;
            try { this.setSelectionRange(pos+(newLen-oldLen), pos+(newLen-oldLen)); } catch(_) {}
        });
        inp.addEventListener('focus', function () { this.value = this.value.replace(/,/g,''); });
        inp.addEventListener('blur',  function () {
            if (this.value) this.value = Number(this.value.replace(/\D/g,'')).toLocaleString('en-US');
        });
    });

    /* ── Auto-open modal when coming from balance sheet ─── */
    <?php if ($edit_id > 0): ?>
    const fixBtn = document.querySelector('.edit-phone-btn[data-phone]');
    if (fixBtn) {
        fixBtn.closest('tr').classList.add('highlighted');
        setTimeout(function() { fixBtn.click(); }, 400);
    }
    <?php endif; ?>
});
</script>

<?php require '../includes/footer.php'; ?>
