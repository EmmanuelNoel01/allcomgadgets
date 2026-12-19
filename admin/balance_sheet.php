<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Balance Sheet";

/* ── Update sale price ───────────────────────────────────────── */
$bs_flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_sale_price'])) {
    $sale_id    = (int)$_POST['sale_id'];
    $sale_price = floatval(str_replace(',', '', $_POST['sale_price']));
    $amount_paid = floatval(str_replace(',', '', $_POST['amount_paid']));
    if ($sale_id > 0 && $sale_price > 0) {
        $stmt = $conn->prepare("UPDATE sales SET sale_price=?, amount_paid=? WHERE id=?");
        $stmt->bind_param("ddi", $sale_price, $amount_paid, $sale_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['bs_flash'] = '<div class="alert alert-success alert-dismissible fade show" role="alert"><i class="bi bi-check-circle-fill me-2"></i>Sale price updated successfully.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    header('Location: balance_sheet.php' . (!empty($_SERVER['QUERY_STRING']) ? '?'.$_SERVER['QUERY_STRING'] : ''));
    exit;
}
if (!empty($_SESSION['bs_flash'])) {
    $bs_flash = $_SESSION['bs_flash'];
    unset($_SESSION['bs_flash']);
}

require '../includes/header.php';
require '../includes/profit_logic.php';

// ── Negative records: count + total loss (no LIMIT — cheap aggregates) ───────
$neg_count_sql = "
    SELECT COUNT(*) AS total, IFNULL(SUM(profit),0) AS total_loss FROM (
        SELECT (s.sale_price - IFNULL(COALESCE(p.buying_price, g.buying_price), 0)) AS profit
        FROM sales s
        LEFT JOIN phones  p ON s.phone_id  = p.id
        LEFT JOIN gadgets g ON s.gadget_id = g.id
        HAVING profit < 0
    ) sub";
$neg_meta       = $conn->query($neg_count_sql)?->fetch_assoc() ?? ['total'=>0,'total_loss'=>0];
$neg_total_rows = (int) $neg_meta['total'];
$neg_total_loss = (float) $neg_meta['total_loss'];

// ── Negative records: paginated page fetch ────────────────────────────────────
$neg_per_page   = 15;
$neg_page       = max(1, (int)($_GET['neg_page'] ?? 1));
$neg_offset     = ($neg_page - 1) * $neg_per_page;
$neg_total_pages = max(1, (int)ceil($neg_total_rows / $neg_per_page));
$neg_open       = isset($_GET['neg_page']) || isset($_GET['neg_open']);

$neg_page_sql = "
    SELECT s.id AS sale_id, s.sale_date, s.customer_name, s.sale_price,
           IFNULL(COALESCE(p.buying_price, g.buying_price), 0) AS buying_price,
           (s.sale_price - IFNULL(COALESCE(p.buying_price, g.buying_price), 0)) AS profit,
           CASE WHEN s.phone_id IS NOT NULL THEN CONCAT(p.brand,' ',p.model)
                WHEN s.gadget_id IS NOT NULL THEN g.name ELSE 'Unknown' END AS product_name,
           s.phone_id, s.gadget_id
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    HAVING profit < 0
    ORDER BY profit ASC
    LIMIT $neg_per_page OFFSET $neg_offset";
$neg_res  = $conn->query($neg_page_sql);
$neg_rows = $neg_res ? $neg_res->fetch_all(MYSQLI_ASSOC) : [];

// ── Chart data: last 30 days daily revenue, gross profit, expenses ────────────
$chart_days = 30;
$chart_labels = $chart_revenue = $chart_profit = $chart_expenses = [];
for ($i = $chart_days - 1; $i >= 0; $i--) {
    $chart_labels[]   = date('d M', strtotime("-$i days"));
    $chart_revenue[]  = 0;
    $chart_profit[]   = 0;
    $chart_expenses[] = 0;
}
$chart_start = date('Y-m-d', strtotime("-".($chart_days-1)." days"));
$chart_end   = date('Y-m-d');

$rev_sql = "
    SELECT DATE(sale_date) AS day, SUM(sale_price) AS rev,
           SUM(sale_price - IFNULL(COALESCE(p.buying_price, g.buying_price),0)) AS gp
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    WHERE DATE(sale_date) BETWEEN '$chart_start' AND '$chart_end'
    GROUP BY day";
$exp_sql = "
    SELECT DATE(created_at) AS day, SUM(amount) AS exp
    FROM expenditures
    WHERE DATE(created_at) BETWEEN '$chart_start' AND '$chart_end'
    GROUP BY day";

$rev_data = []; $exp_data = [];
if ($r = $conn->query($rev_sql))  while ($row = $r->fetch_assoc())  $rev_data[$row['day']] = $row;
if ($r = $conn->query($exp_sql))  while ($row = $r->fetch_assoc())  $exp_data[$row['day']] = $row['exp'];

// Map into indexed arrays aligned with $chart_labels
for ($i = 0; $i < $chart_days; $i++) {
    $day = date('Y-m-d', strtotime("-".($chart_days-1-$i)." days"));
    $chart_revenue[$i]  = isset($rev_data[$day]) ? (float)$rev_data[$day]['rev']  : 0;
    $chart_profit[$i]   = isset($rev_data[$day]) ? (float)$rev_data[$day]['gp']   : 0;
    $chart_expenses[$i] = isset($exp_data[$day]) ? (float)$exp_data[$day]          : 0;
}
$chart_labels_json   = json_encode($chart_labels);
$chart_revenue_json  = json_encode($chart_revenue);
$chart_profit_json   = json_encode($chart_profit);
$chart_expenses_json = json_encode($chart_expenses);
?>

<style>
/* ───────── Page shell ───────────────────────────────────────── */
.bs-page { background:#f0f2f7; min-height:100%; padding:16px; }

/* ───────── Page header ──────────────────────────────────────── */
.bs-page-header h4   { font-size:1.2rem; font-weight:700; color:#1a2a4a; margin:0; }
.bs-page-header .sub { font-size:.8rem; color:#8a94a6; margin-top:2px; }

/* ───────── Stat cards ───────────────────────────────────────── */
.stat-card {
    background:#fff; border-radius:14px; padding:14px 16px;
    box-shadow:0 2px 12px rgba(0,0,0,.07);
    display:flex; align-items:center; gap:12px; height:100%;
    transition:transform .2s, box-shadow .2s; overflow:hidden;
}
.stat-card:hover { transform:translateY(-2px); box-shadow:0 6px 20px rgba(0,0,0,.10); }
.stat-icon {
    width:42px; height:42px; border-radius:12px;
    display:flex; align-items:center; justify-content:center;
    font-size:1.2rem; flex-shrink:0;
}
.stat-icon.green  { background:#e8f8f0; color:#22c55e; }
.stat-icon.red    { background:#fff0f0; color:#ef4444; }
.stat-icon.blue   { background:#e8f0fe; color:#3b82f6; }
.stat-icon.orange { background:#fff7e6; color:#f59e0b; }
.stat-icon.purple { background:#f3e8ff; color:#a855f7; }
.stat-body { min-width:0; flex:1; }
.stat-body .lbl   { font-size:.65rem; font-weight:700; color:#8a94a6; text-transform:uppercase; letter-spacing:.4px; white-space:nowrap; }
.stat-body .val   { font-size:1rem; font-weight:800; color:#1a2a4a; line-height:1.2; margin-top:2px; word-break:break-word; }
.stat-body .hint  { font-size:.67rem; color:#b0b8c9; margin-top:2px; }

/* Mobile: 1 column for stat cards */
@media(max-width:575px) {
    .bs-page { padding:12px; }
    .stat-cards-row > div { flex: 0 0 100%; max-width:100%; }
    .stat-card { padding:12px 14px; }
    .stat-body .val { font-size:.95rem; }
    .bs-page-header h4 { font-size:1.05rem; }
}

/* ───────── Generic white card ───────────────────────────────── */
.bs-card { background:#fff; border-radius:16px; box-shadow:0 4px 20px rgba(0,0,0,.07); overflow:hidden; }
.bs-card-header {
    padding:14px 16px 10px; border-bottom:1px solid #f0f2f7;
    display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px;
}
.bs-card-header h6 { font-size:.9rem; font-weight:700; color:#1a2a4a; margin:0; }
.record-badge { font-size:.7rem; background:#e8f0fe; color:#3b82f6; padding:2px 9px; border-radius:20px; font-weight:600; }

/* ───────── Filter bar ───────────────────────────────────────── */
.filter-bar {
    background:#fff; border-radius:14px; padding:14px 16px;
    box-shadow:0 2px 12px rgba(0,0,0,.06); margin-bottom:16px;
}
.filter-bar .form-control, .filter-bar .btn { border-radius:9px; font-size:.83rem; }
.filter-bar .form-label { font-size:.7rem; font-weight:600; color:#8a94a6; text-transform:uppercase; margin-bottom:3px; }

/* ───────── Tables ───────────────────────────────────────────── */
.bs-table { width:100%; border-collapse:collapse; font-size:.78rem; }
.bs-table thead th {
    background:#f8f9fb; color:#8a94a6; font-weight:600;
    font-size:.67rem; text-transform:uppercase; letter-spacing:.3px;
    padding:9px 10px; border-bottom:1px solid #f0f2f7; white-space:nowrap;
}
.bs-table tbody td { padding:9px 10px; border-bottom:1px solid #f8f9fb; color:#374151; vertical-align:middle; }
.bs-table tbody tr:last-child td { border-bottom:none; }
.bs-table tbody tr:hover td { background:#fafbff; }
.bs-table tfoot td { padding:9px 10px; font-weight:700; background:#f8f9fb; font-size:.78rem; }

/* ───────── Profit colours ───────────────────────────────────── */
.c-pos { color:#22c55e; font-weight:700; }
.c-neg { color:#ef4444; font-weight:700; }

/* ───────── Fix button ───────────────────────────────────────── */
.btn-fix {
    background:#fff7e6; color:#f59e0b; border:1px solid #fde68a;
    border-radius:7px; padding:3px 8px; font-size:.7rem; font-weight:600;
    text-decoration:none; display:inline-flex; align-items:center; gap:3px;
    transition:all .2s;
}
.btn-fix:hover { background:#fde68a; color:#b45309; }

/* ───────── Collapsible negative section ─────────────────────── */
.neg-toggle-header {
    cursor:pointer; user-select:none;
    background:linear-gradient(135deg,#fff5f5,#ffe4e4);
    transition:background .2s;
}
.neg-toggle-header:hover { background:linear-gradient(135deg,#fee2e2,#fecaca); }
.neg-badge { background:#ef4444; color:#fff; border-radius:20px; padding:2px 9px; font-size:.68rem; font-weight:700; }
.bs-table .neg-row td { background:#fff9f9; }
.bs-table .neg-row:hover td { background:#fff0f0; }
.neg-body { transition:all .3s ease; }

/* ───────── Pagination ───────────────────────────────────────── */
.bs-pag { display:flex; align-items:center; justify-content:space-between; padding:10px 14px; flex-wrap:wrap; gap:6px; }
.bs-pag .info { font-size:.72rem; color:#8a94a6; }
.bs-pag ul { display:flex; gap:3px; list-style:none; margin:0; padding:0; flex-wrap:wrap; }
.bs-pag li a, .bs-pag li span {
    display:inline-flex; align-items:center; justify-content:center;
    min-width:30px; height:30px; padding:0 6px;
    border-radius:8px; font-size:.74rem; font-weight:600; text-decoration:none;
    border:1.5px solid #e8ecf4; color:#5a6478; background:#fff;
    transition:all .18s;
}
.bs-pag li a:hover { background:#3b82f6; color:#fff; border-color:#3b82f6; }
.bs-pag li.active a { background:#3b82f6; color:#fff; border-color:#3b82f6; }
.bs-pag li.active-neg a { background:#ef4444; color:#fff; border-color:#ef4444; }
.bs-pag li.disabled span { color:#cdd2dc; background:#f8f9fb; }

/* ───────── Empty state ──────────────────────────────────────── */
.empty-state { padding:36px 16px; text-align:center; color:#c0c8d8; }
.empty-state i { font-size:2.2rem; display:block; margin-bottom:8px; }

/* ───────── Chart container ──────────────────────────────────── */
.chart-wrap { padding:16px 14px 8px; position:relative; }
</style>

<div class="bs-page">

    <?= $bs_flash ?>

    <!-- ──────────── Page header ──────────────────────────────────── -->
    <div class="d-flex align-items-start justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h4 class="bs-page-header"><i class="bi bi-bar-chart-line-fill me-2 text-primary"></i>Balance Sheet</h4>
            <div class="sub">
                <?php if (!empty($from) && !empty($to)): ?>
                    <?= date('d M Y', strtotime($from)) ?> to <?= date('d M Y', strtotime($to)) ?>
                <?php else: ?>
                    Showing today to <?= date('d M Y') ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="analytics.php" class="btn btn-sm btn-primary" style="border-radius:9px;font-size:.78rem;">
                <i class="bi bi-graph-up me-1"></i><span class="d-none d-sm-inline">Sales Analytics &amp; </span>Predictions
            </a>
            <a href="balance_sheet.php" class="btn btn-sm btn-outline-secondary" style="border-radius:9px;font-size:.78rem;">
                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
            </a>
        </div>
    </div>

    <!-- ──────────── Stat cards ───────────────────────────────────── -->
    <div class="row g-2 mb-3 stat-cards-row">
        <div class="col-12 col-sm-6 col-xl">
            <div class="stat-card">
                <div class="stat-icon green"><i class="bi bi-graph-up-arrow"></i></div>
                <div class="stat-body">
                    <div class="lbl">Net Profit</div>
                    <div class="val c-pos">UGX <?= number_format($profit_amount) ?></div>
                    <div class="hint">After expenses</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="stat-card">
                <div class="stat-icon red"><i class="bi bi-graph-down-arrow"></i></div>
                <div class="stat-body">
                    <div class="lbl">Net Loss</div>
                    <div class="val c-neg">UGX <?= number_format($loss_amount) ?></div>
                    <div class="hint"><?= $break_even ? '✓ Break Even' : 'Deficit' ?></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="bi bi-cash-stack"></i></div>
                <div class="stat-body">
                    <div class="lbl">Sales Revenue</div>
                    <div class="val">UGX <?= number_format($total_income) ?></div>
                    <div class="hint">Gross sales</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="stat-card">
                <div class="stat-icon orange"><i class="bi bi-wallet2"></i></div>
                <div class="stat-body">
                    <div class="lbl">Monthly Profit</div>
                    <div class="val" style="color:#f59e0b;">UGX <?= number_format($monthly_profit_amount) ?></div>
                    <div class="hint"><?= date('F Y') ?></div>
                </div>
            </div>
        </div>
        <?php if ($neg_total_rows > 0): ?>
        <div class="col-12 col-sm-6 col-xl">
            <div class="stat-card" style="cursor:pointer;" onclick="toggleNeg()">
                <div class="stat-icon purple"><i class="bi bi-exclamation-triangle-fill"></i></div>
                <div class="stat-body">
                    <div class="lbl">Price Errors</div>
                    <div class="val c-neg"><?= number_format($neg_total_rows) ?> record<?= $neg_total_rows !== 1 ? 's' : '' ?></div>
                    <div class="hint">UGX <?= number_format(abs($neg_total_loss)) ?> loss, tap to review</div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ──────────── Chart row ────────────────────────────────────── -->
    <div class="row g-3 mb-3">
        <!-- Revenue vs Profit bar chart (last 30 days) -->
        <div class="col-xl-8">
            <div class="bs-card">
                <div class="bs-card-header">
                    <h6><i class="bi bi-bar-chart-fill me-2 text-primary"></i>Revenue vs Profit vs Expenses (Last 30 Days)</h6>
                    <span class="record-badge">Daily</span>
                </div>
                <div class="chart-wrap" style="height:300px;">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Donut: breakdown of this period's financials -->
        <div class="col-xl-4">
            <div class="bs-card">
                <div class="bs-card-header">
                    <h6><i class="bi bi-pie-chart-fill me-2 text-purple" style="color:#a855f7;"></i>Period Breakdown</h6>
                    <span class="record-badge">Summary</span>
                </div>
                <div class="chart-wrap d-flex align-items-center justify-content-center" style="height:300px;">
                    <canvas id="donutChart" style="max-height:260px;max-width:260px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- ──────────── Filter bar ───────────────────────────────────── -->
    <div class="filter-bar mb-4">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">From Date</label>
                <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">To Date</label>
                <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to) ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100" style="border-radius:9px;">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
            </div>
            <div class="col-md-2">
                <a href="balance_sheet.php" class="btn btn-outline-secondary w-100" style="border-radius:9px;">
                    <i class="bi bi-x-lg me-1"></i> Clear
                </a>
            </div>
        </form>
    </div>

    <!-- ──────────── Income & Expenditure tables ──────────────────── -->
    <div class="row g-3 mb-3">

        <div class="col-xl-7">
            <div class="bs-card">
                <div class="bs-card-header">
                    <h6><i class="bi bi-arrow-down-circle-fill text-success me-2"></i>Income | Sales Records</h6>
                    <span class="record-badge"><?= number_format($total_income_rows) ?> transaction<?= $total_income_rows !== 1 ? 's' : '' ?></span>
                </div>
                <div class="table-responsive">
                    <table class="bs-table">
                        <thead>
                            <tr>
                                <th>Date</th><th>Customer</th><th>Product</th>
                                <th class="text-end">Sale Price</th>
                                <th class="text-end">Cost</th>
                                <th class="text-end">Profit</th>
                                <th class="text-center">Fix</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($result_detail->num_rows === 0): ?>
                            <tr><td colspan="7"><div class="empty-state"><i class="bi bi-inbox"></i>No sales for this period.</div></td></tr>
                        <?php else: while ($row = $result_detail->fetch_assoc()): ?>
                            <tr>
                                <td style="white-space:nowrap;color:#8a94a6;"><?= date('d M Y', strtotime($row['sale_date'])) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($row['customer_name']) ?></td>
                                <td><?= htmlspecialchars($row['product_name']) ?></td>
                                <td class="text-end">UGX <?= number_format($row['sale_price']) ?></td>
                                <td class="text-end <?= $row['buying_price'] > $row['sale_price'] ? 'c-neg' : '' ?>">
                                    UGX <?= number_format($row['buying_price']) ?>
                                    <?php if ($row['buying_price'] > $row['sale_price']): ?>
                                        <i class="bi bi-exclamation-triangle-fill ms-1" title="Cost exceeds sale price"></i>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end <?= $row['profit'] >= 0 ? 'c-pos' : 'c-neg' ?>">UGX <?= number_format($row['profit']) ?></td>
                                <td class="text-center">
                                    <?php $ftype = !empty($row['phone_id']) ? 'phones' : 'gadgets'; $fid = !empty($row['phone_id']) ? (int)$row['phone_id'] : (int)$row['gadget_id']; ?>
                                    <?php if ($fid): ?>
                                    <a href="manage_inventory.php?type=<?= $ftype ?>&edit_id=<?= $fid ?>&return_to=balance_sheet" class="btn-fix" title="Fix buying price">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                    <?php endif; ?>
                                    <button class="btn-fix ms-1 edit-sale-btn"
                                        data-sale-id="<?= $row['sale_id'] ?>"
                                        data-sale-price="<?= $row['sale_price'] ?>"
                                        data-amount-paid="<?= $row['amount_paid'] ?? $row['sale_price'] ?>"
                                        data-product="<?= htmlspecialchars($row['product_name']) ?>"
                                        title="Fix sale price"
                                        style="background:#f0f4fb;border-color:#c7d2ef;color:#03246b;">
                                        <i class="bi bi-currency-dollar"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php $p1 = renderPagination($income_page, $total_income_rows, $per_page, 'income_page', ['from_date'=>$from,'to_date'=>$to,'expense_page'=>$expense_page]); ?>
                <?php if ($p1): ?><div class="px-3 pb-2"><?= $p1 ?></div><?php endif; ?>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="bs-card">
                <div class="bs-card-header">
                    <h6><i class="bi bi-arrow-up-circle-fill text-danger me-2"></i>Expenditure Records</h6>
                    <span class="record-badge"><?= number_format($total_expense_rows) ?> record<?= $total_expense_rows !== 1 ? 's' : '' ?></span>
                </div>
                <div class="table-responsive">
                    <table class="bs-table">
                        <thead>
                            <tr><th>Date</th><th>Title</th><th>Description</th><th class="text-end">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php if ($result_exp_detail->num_rows === 0): ?>
                            <tr><td colspan="4"><div class="empty-state"><i class="bi bi-inbox"></i>No expenditures for this period.</div></td></tr>
                        <?php else: while ($row = $result_exp_detail->fetch_assoc()): ?>
                            <tr>
                                <td style="white-space:nowrap;color:#8a94a6;"><?= date('d M Y', strtotime($row['created_at'])) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($row['title']) ?></td>
                                <td style="color:#8a94a6;"><?= htmlspecialchars($row['description']) ?></td>
                                <td class="text-end c-neg">UGX <?= number_format($row['amount']) ?></td>
                            </tr>
                        <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php $p2 = renderPagination($expense_page, $total_expense_rows, $per_page, 'expense_page', ['from_date'=>$from,'to_date'=>$to,'income_page'=>$income_page]); ?>
                <?php if ($p2): ?><div class="px-3 pb-2"><?= $p2 ?></div><?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ──────────── Negative records (collapsible, paginated) ───────── -->
    <?php if ($neg_total_rows > 0): ?>
    <div class="bs-card mb-4" id="negCard">

        <!-- Toggle header -->
        <div class="bs-card-header neg-toggle-header" onclick="toggleNeg()" id="negToggleBtn">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill text-danger fs-5"></i>
                <h6 class="mb-0" style="color:#b91c1c;">Wrong Cost Price Records</h6>
                <span class="neg-badge"><?= number_format($neg_total_rows) ?></span>
                <span id="negHint" style="font-size:.73rem;color:#8a94a6;">(click to <?= $neg_open ? 'collapse' : 'expand' ?>)</span>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span style="font-size:.8rem;color:#b91c1c;font-weight:700;">
                    Total Loss: UGX <?= number_format(abs($neg_total_loss)) ?>
                </span>
                <i class="bi bi-chevron-<?= $neg_open ? 'up' : 'down' ?> text-danger fs-6" id="negChevron"></i>
            </div>
        </div>

        <!-- Body -->
        <div id="negBody" class="neg-body" style="<?= $neg_open ? '' : 'display:none;' ?>">
            <div style="padding:9px 20px;background:#fff8f8;border-bottom:1px solid #ffe4e4;">
                <p class="mb-0" style="font-size:.78rem;color:#8a94a6;">
                    These sales have a <strong>cost price higher than the sale price</strong> almost always a data entry error on the phone record.
                    Click <strong>Fix</strong> to jump directly to that phone and correct the buying price.
                </p>
            </div>
            <div class="table-responsive">
                <table class="bs-table">
                    <thead>
                        <tr>
                            <th>#ID</th><th>Date</th><th>Customer</th><th>Product</th>
                            <th class="text-end">Sale Price</th>
                            <th class="text-end">Cost Price</th>
                            <th class="text-end">Loss</th>
                            <th class="text-center">Fix</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($neg_rows)): ?>
                        <tr><td colspan="8"><div class="empty-state"><i class="bi bi-inbox"></i>No records on this page.</div></td></tr>
                    <?php else: foreach ($neg_rows as $row):
                        $inv_type = !empty($row['phone_id']) ? 'phones' : 'gadgets';
                        $inv_id   = !empty($row['phone_id']) ? (int)$row['phone_id'] : (int)$row['gadget_id'];
                    ?>
                        <tr class="neg-row">
                            <td style="color:#8a94a6;">#<?= $row['sale_id'] ?></td>
                            <td style="white-space:nowrap;color:#8a94a6;"><?= date('d M Y', strtotime($row['sale_date'])) ?></td>
                            <td class="fw-semibold"><?= htmlspecialchars($row['customer_name']) ?></td>
                            <td><?= htmlspecialchars($row['product_name']) ?></td>
                            <td class="text-end">UGX <?= number_format($row['sale_price']) ?></td>
                            <td class="text-end c-neg fw-bold">UGX <?= number_format($row['buying_price']) ?></td>
                            <td class="text-end c-neg fw-bold">UGX <?= number_format($row['profit']) ?></td>
                            <td class="text-center">
                                <a href="manage_inventory.php?type=<?= $inv_type ?>&edit_id=<?= $inv_id ?>&return_to=balance_sheet" class="btn-fix">
                                    <i class="bi bi-pencil-square"></i> Fix
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6" style="text-align:right;color:#8a94a6;font-weight:400;font-size:.75rem;">
                                Showing <?= number_format($neg_offset+1) ?>–<?= number_format(min($neg_offset+$neg_per_page,$neg_total_rows)) ?>
                                of <?= number_format($neg_total_rows) ?> &nbsp;|&nbsp; Total Loss:
                            </td>
                            <td class="text-end c-neg">UGX <?= number_format(abs($neg_total_loss)) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <?php if ($neg_total_pages > 1):
                $np = $_GET; unset($np['neg_page']); $np['neg_open']=1;
                $nb = '?'.http_build_query($np).'&neg_page=';
            ?>
            <div class="bs-pag" style="border-top:1px solid #ffe4e4;background:#fff8f8;">
                <span class="info">
                    Page <?= number_format($neg_page) ?> of <?= number_format($neg_total_pages) ?>
                    &nbsp;(<?= number_format($neg_total_rows) ?> total)
                </span>
                <ul>
                    <!-- First -->
                    <li class="<?= $neg_page<=1?'disabled':'' ?>">
                        <?= $neg_page<=1 ? '<span title="First"><i class="bi bi-chevron-double-left"></i></span>' : '<a href="'.$nb.'1" title="First"><i class="bi bi-chevron-double-left"></i></a>' ?>
                    </li>
                    <!-- Prev -->
                    <li class="<?= $neg_page<=1?'disabled':'' ?>">
                        <?= $neg_page<=1 ? '<span><i class="bi bi-chevron-left"></i></span>' : '<a href="'.$nb.max(1,$neg_page-1).'"><i class="bi bi-chevron-left"></i></a>' ?>
                    </li>
                    <?php
                    $w=2; $s=max(1,$neg_page-$w); $e=min($neg_total_pages,$neg_page+$w);
                    if ($s>1) { echo '<li><a href="'.$nb.'1">1</a></li>'; if($s>2) echo '<li class="disabled"><span>…</span></li>'; }
                    for ($i=$s;$i<=$e;$i++): ?>
                    <li class="<?= $i===$neg_page?'active-neg':'' ?>">
                        <a href="<?= $nb.$i ?>" style="<?= $i===$neg_page?'background:#ef4444;color:#fff;border-color:#ef4444;':'' ?>"><?= number_format($i) ?></a>
                    </li>
                    <?php endfor;
                    if ($e<$neg_total_pages) { if($e<$neg_total_pages-1) echo '<li class="disabled"><span>…</span></li>'; echo '<li><a href="'.$nb.$neg_total_pages.'">'.number_format($neg_total_pages).'</a></li>'; }
                    ?>
                    <!-- Next -->
                    <li class="<?= $neg_page>=$neg_total_pages?'disabled':'' ?>">
                        <?= $neg_page>=$neg_total_pages ? '<span><i class="bi bi-chevron-right"></i></span>' : '<a href="'.$nb.min($neg_total_pages,$neg_page+1).'"><i class="bi bi-chevron-right"></i></a>' ?>
                    </li>
                    <!-- Last -->
                    <li class="<?= $neg_page>=$neg_total_pages?'disabled':'' ?>">
                        <?= $neg_page>=$neg_total_pages ? '<span title="Last"><i class="bi bi-chevron-double-right"></i></span>' : '<a href="'.$nb.$neg_total_pages.'" title="Last"><i class="bi bi-chevron-double-right"></i></a>' ?>
                    </li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php else: ?>
    <div class="bs-card mb-4">
        <div class="empty-state" style="color:#22c55e;padding:36px 20px;">
            <i class="bi bi-check-circle-fill" style="font-size:2.4rem;display:block;margin-bottom:8px;color:#22c55e;"></i>
            No negative profit records. All cost prices look correct.
        </div>
    </div>
    <?php endif; ?>

</div><!-- /bs-page -->

<!-- ── Edit Sale Price Modal ───────────────────────────────── -->
<div class="modal fade" id="editSaleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <form method="post" id="editSaleForm">
      <input type="hidden" name="sale_id" id="es_sale_id">
      <div class="modal-content" style="border-radius:16px;border:none;">
        <div class="modal-header" style="border-bottom:1px solid #f3f4f6;padding:16px 20px;">
          <h6 class="modal-title" style="font-weight:700;color:#1a2a4a;margin:0;">Edit Sale Price</h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" style="padding:18px 20px;">
          <div style="font-size:.78rem;color:#8a94a6;margin-bottom:14px;" id="es_product_name"></div>
          <div class="mb-3">
            <label style="font-size:.74rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.4px;display:block;margin-bottom:4px;">Sale Price (UGX) *</label>
            <input type="text" id="es_sale_price_display" class="form-control" inputmode="numeric" placeholder="e.g. 1,500,000" autocomplete="off" required>
            <input type="hidden" name="sale_price" id="es_sale_price_raw">
            <div style="font-size:.72rem;color:#9ca3af;margin-top:3px;" id="es_price_hint"></div>
          </div>
          <div class="mb-1">
            <label style="font-size:.74rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.4px;display:block;margin-bottom:4px;">Amount Paid (UGX) *</label>
            <input type="text" id="es_amount_paid_display" class="form-control" inputmode="numeric" placeholder="e.g. 1,500,000" autocomplete="off" required>
            <input type="hidden" name="amount_paid" id="es_amount_paid_raw">
            <div style="font-size:.72rem;color:#9ca3af;margin-top:3px;" id="es_paid_hint"></div>
          </div>
        </div>
        <div class="modal-footer" style="border-top:1px solid #f3f4f6;padding:12px 20px;">
          <button type="submit" name="update_sale_price" class="btn btn-primary" style="border-radius:9px;font-weight:700;font-size:.85rem;">
            <i class="bi bi-check-lg me-1"></i> Update
          </button>
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" style="border-radius:9px;font-size:.85rem;">Cancel</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
// ── Shared tooltip formatter ──────────────────────────────────────────────────
const ugxFmt = v => 'UGX ' + Number(v).toLocaleString('en-US', {maximumFractionDigits:0});

// ── Custom 3-D shadow plugin ──────────────────────────────────────────────────
const shadowPlugin = {
    id: 'shadowBars',
    beforeDatasetsDraw(chart) {
        const ctx = chart.ctx;
        ctx.save();
        ctx.shadowColor   = 'rgba(0,0,0,0.18)';
        ctx.shadowBlur    = 10;
        ctx.shadowOffsetX = 4;
        ctx.shadowOffsetY = 6;
    },
    afterDatasetsDraw(chart) { chart.ctx.restore(); }
};

// ── Bar chart: Revenue / Gross Profit / Expenses last 30 days ────────────────
const barCtx = document.getElementById('revenueChart').getContext('2d');

const revGrad = barCtx.createLinearGradient(0,0,0,300);
revGrad.addColorStop(0,'rgba(59,130,246,0.85)');
revGrad.addColorStop(1,'rgba(99,172,255,0.5)');

const proGrad = barCtx.createLinearGradient(0,0,0,300);
proGrad.addColorStop(0,'rgba(34,197,94,0.9)');
proGrad.addColorStop(1,'rgba(74,222,128,0.5)');

const expGrad = barCtx.createLinearGradient(0,0,0,300);
expGrad.addColorStop(0,'rgba(239,68,68,0.85)');
expGrad.addColorStop(1,'rgba(252,165,165,0.5)');

new Chart(barCtx, {
    type: 'bar',
    plugins: [shadowPlugin],
    data: {
        labels: <?= $chart_labels_json ?>,
        datasets: [
            {
                label: 'Revenue',
                data: <?= $chart_revenue_json ?>,
                backgroundColor: revGrad,
                borderRadius: 7, borderSkipped: false,
                hoverBackgroundColor: 'rgba(59,130,246,1)',
            },
            {
                label: 'Gross Profit',
                data: <?= $chart_profit_json ?>,
                backgroundColor: proGrad,
                borderRadius: 7, borderSkipped: false,
                hoverBackgroundColor: 'rgba(34,197,94,1)',
            },
            {
                label: 'Expenses',
                data: <?= $chart_expenses_json ?>,
                backgroundColor: expGrad,
                borderRadius: 7, borderSkipped: false,
                hoverBackgroundColor: 'rgba(239,68,68,1)',
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        animation: { duration: 900, easing: 'easeOutQuart' },
        plugins: {
            legend: {
                position: 'top',
                labels: { usePointStyle: true, padding: 20, font: { size: 12 } }
            },
            tooltip: {
                backgroundColor: 'rgba(26,42,74,0.92)',
                padding: 14, cornerRadius: 10,
                callbacks: { label: ctx => '  ' + ctx.dataset.label + ': ' + ugxFmt(ctx.parsed.y) }
            }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 10 }, maxRotation: 45, color: '#8a94a6' }
            },
            y: {
                grid: { color: 'rgba(0,0,0,0.05)', drawBorder: false },
                ticks: {
                    color: '#8a94a6', font: { size: 10 },
                    callback: v => v >= 1e6 ? (v/1e6).toFixed(1)+'M' : v >= 1e3 ? (v/1e3).toFixed(0)+'K' : v
                }
            }
        }
    }
});

// ── Donut: period breakdown ───────────────────────────────────────────────────
const dCtx = document.getElementById('donutChart').getContext('2d');
const grossProfit  = <?= max(0, $gross_profit) ?>;
const totalExpense = <?= max(0, $total_expenses) ?>;
const netProfit    = <?= max(0, $net_profit) ?>;

new Chart(dCtx, {
    type: 'doughnut',
    plugins: [shadowPlugin],
    data: {
        labels: ['Gross Profit', 'Expenses', 'Net Profit'],
        datasets: [{
            data: [grossProfit || 0.001, totalExpense || 0.001, netProfit || 0.001],
            backgroundColor: ['rgba(59,130,246,0.85)','rgba(239,68,68,0.85)','rgba(34,197,94,0.9)'],
            hoverBackgroundColor: ['#3b82f6','#ef4444','#22c55e'],
            borderWidth: 3,
            borderColor: '#fff',
            hoverOffset: 18,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        animation: { animateRotate: true, duration: 1000, easing: 'easeOutQuart' },
        plugins: {
            legend: { position: 'bottom', labels: { usePointStyle:true, padding:14, font:{size:11} } },
            tooltip: {
                backgroundColor: 'rgba(26,42,74,0.92)',
                padding: 12, cornerRadius: 10,
                callbacks: { label: ctx => '  ' + ctx.label + ': ' + ugxFmt(ctx.parsed) }
            }
        }
    }
});

// ── Collapsible negative section ─────────────────────────────────────────────
function toggleNeg() {
    const body    = document.getElementById('negBody');
    const chevron = document.getElementById('negChevron');
    const hint    = document.getElementById('negHint');
    const open    = body.style.display !== 'none';
    body.style.display = open ? 'none' : '';
    chevron.className  = open
        ? 'bi bi-chevron-down text-danger fs-6'
        : 'bi bi-chevron-up text-danger fs-6';
    if (hint) hint.textContent = '(click to ' + (open ? 'expand' : 'collapse') + ')';
}

/* ── Edit Sale Price modal ───────────────────────────────────── */
function fmtNum(raw) {
    return raw === '' ? '' : Number(raw).toLocaleString('en-US', {maximumFractionDigits: 0});
}

document.querySelectorAll('.edit-sale-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const saleId     = this.getAttribute('data-sale-id');
        const salePrice  = this.getAttribute('data-sale-price');
        const amtPaid    = this.getAttribute('data-amount-paid');
        const product    = this.getAttribute('data-product');

        document.getElementById('es_sale_id').value          = saleId;
        document.getElementById('es_product_name').textContent = product;

        const spDisp = document.getElementById('es_sale_price_display');
        const spRaw  = document.getElementById('es_sale_price_raw');
        spDisp.value = fmtNum(salePrice);
        spRaw.value  = salePrice;

        const apDisp = document.getElementById('es_amount_paid_display');
        const apRaw  = document.getElementById('es_amount_paid_raw');
        apDisp.value = fmtNum(amtPaid);
        apRaw.value  = amtPaid;

        const modal = new bootstrap.Modal(document.getElementById('editSaleModal'));
        modal.show();
    });
});

/* Live comma formatting inside the modal */
document.getElementById('es_sale_price_display').addEventListener('input', function () {
    const raw = this.value.replace(/[^0-9]/g, '');
    this.value = fmtNum(raw);
    document.getElementById('es_sale_price_raw').value = raw;
    document.getElementById('es_price_hint').textContent = raw ? 'UGX ' + fmtNum(raw) : '';
});
document.getElementById('es_amount_paid_display').addEventListener('input', function () {
    const raw = this.value.replace(/[^0-9]/g, '');
    this.value = fmtNum(raw);
    document.getElementById('es_amount_paid_raw').value = raw;
    document.getElementById('es_paid_hint').textContent = raw ? 'UGX ' + fmtNum(raw) : '';
});
</script>

<?php require '../includes/footer.php'; ?>
