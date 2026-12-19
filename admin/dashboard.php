<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require '../includes/config.php';
require '../includes/auth.php';
require '../includes/profit_logic.php';

$page_title = "Dashboard";

/* ── Core stats ──────────────────────────────────────────────── */
$stats = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM phones WHERE status != 'sold' AND quantity != '0') AS phone_count,
        (SELECT COUNT(*) FROM gadgets WHERE quantity != '0')                      AS gadgets_count,
        (SELECT COUNT(*) FROM sales WHERE DATE(sale_date) = CURDATE() AND approval_status != 'Rejected') AS today_sales,
        (SELECT COUNT(*) FROM returns WHERE status = 'Repairing')                AS pending_returns,
        (SELECT IFNULL(SUM(sale_price),0) FROM sales WHERE MONTH(sale_date) = MONTH(CURRENT_DATE())) AS monthly_revenue
")->fetch_assoc();

/* ── Last 5 sales (recent transactions panel) ────────────────── */
$recent5 = $conn->query("
    SELECT s.sale_date, s.sale_price, s.amount_paid, s.customer_name,
           CASE WHEN s.phone_id IS NOT NULL THEN CONCAT(p.brand,' ',p.model)
                WHEN s.gadget_id IS NOT NULL THEN g.name
                ELSE 'Unknown' END AS product_name
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    ORDER BY s.sale_date DESC LIMIT 8
");

/* ── Last 14 days daily revenue for chart (default; JS overrides on filter) ── */
$chart_from = $_GET['chart_from'] ?? date('Y-m-d', strtotime('-13 days'));
$chart_to   = $_GET['chart_to']   ?? date('Y-m-d');
// Clamp so chart_from <= chart_to
if ($chart_from > $chart_to) $chart_from = $chart_to;

$chart_labels = $chart_rev = $chart_profit = $chart_loss = [];
$dt = new DateTime($chart_from);
$dt_end = new DateTime($chart_to);
while ($dt <= $dt_end) {
    $chart_labels[] = $dt->format('d M');
    $chart_rev[]    = 0;
    $chart_profit[] = 0;
    $chart_loss[]   = 0;
    $dt->modify('+1 day');
}
$cr = $conn->query("
    SELECT DATE(sale_date) AS day,
           SUM(sale_price) AS rev,
           SUM(sale_price - IFNULL(COALESCE(p.buying_price,g.buying_price),0)) AS gp,
           SUM(balance_due) AS losses
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    WHERE DATE(sale_date) BETWEEN '$chart_from' AND '$chart_to'
    GROUP BY day");
$cd = [];
if ($cr) while ($row = $cr->fetch_assoc()) $cd[$row['day']] = $row;
$dt = new DateTime($chart_from);
foreach ($chart_labels as $i => $_) {
    $day = $dt->format('Y-m-d');
    $chart_rev[$i]    = isset($cd[$day]) ? (float)$cd[$day]['rev']    : 0;
    $chart_profit[$i] = isset($cd[$day]) ? (float)$cd[$day]['gp']     : 0;
    $chart_loss[$i]   = isset($cd[$day]) ? (float)$cd[$day]['losses'] : 0;
    $dt->modify('+1 day');
}
$chart_labels_j = json_encode($chart_labels);
$chart_rev_j    = json_encode($chart_rev);
$chart_profit_j = json_encode($chart_profit);
$chart_loss_j   = json_encode($chart_loss);

/* ── Pagination params ───────────────────────────────────────── */
$show = $_GET['show'] ?? '';

// Available phones — panel disabled, no longer clickable from dashboard
$available_phones = null;
$total_avail = 0; $pages_avail = 1; $page_avail = 1;

// Today / filtered sales
$from_date = $_GET['from_date'] ?? '';
$to_date   = $_GET['to_date']   ?? '';
$limit_ts  = 15;
$page_ts   = max(1,(int)($_GET['page_ts'] ?? 1));
$offset_ts = ($page_ts-1)*$limit_ts;

if ($from_date && $to_date)       $wc = "WHERE DATE(s.sale_date) BETWEEN '$from_date' AND '$to_date'";
elseif ($from_date)               $wc = "WHERE DATE(s.sale_date) >= '$from_date'";
elseif ($to_date)                 $wc = "WHERE DATE(s.sale_date) <= '$to_date'";
else                              $wc = "WHERE DATE(s.sale_date) = CURDATE()";

$total_ts = (int)$conn->query("SELECT COUNT(*) FROM sales s $wc")->fetch_row()[0];
$pages_ts = max(1,(int)ceil($total_ts/$limit_ts));
$today_sales_res = null;
if ($show === 'today_sales') {
    $today_sales_res = $conn->query("
        SELECT s.amount_paid, s.sale_date, s.customer_name,
               CASE WHEN s.phone_id IS NOT NULL THEN CONCAT(p.brand,' ',p.model)
                    WHEN s.gadget_id IS NOT NULL THEN g.name ELSE 'Unknown' END AS product_name,
               p.imei, COALESCE(u.name,'Unknown') AS sold_by_name
        FROM sales s
        LEFT JOIN phones  p ON s.phone_id  = p.id
        LEFT JOIN gadgets g ON s.gadget_id = g.id
        LEFT JOIN users   u ON s.sold_by   = u.id
        $wc ORDER BY s.sale_date DESC LIMIT $limit_ts OFFSET $offset_ts");
}

// Monthly breakdown
$show_monthly   = ($show === 'monthly_breakdown');
$daily_breakdown = null;
$limit_mb  = 10;
$page_mb   = max(1, (int)($_GET['page_mb'] ?? 1));
$offset_mb = ($page_mb - 1) * $limit_mb;
$total_mb  = 0;
$pages_mb  = 1;
if ($show_monthly) {
    $total_mb = (int)$conn->query("
        SELECT COUNT(DISTINCT DATE(sale_date)) FROM sales
        WHERE MONTH(sale_date)=MONTH(CURRENT_DATE())
          AND YEAR(sale_date)=YEAR(CURRENT_DATE())
    ")->fetch_row()[0];
    $pages_mb = max(1, (int)ceil($total_mb / $limit_mb));
    $page_mb  = min($page_mb, $pages_mb);
    $offset_mb = ($page_mb - 1) * $limit_mb;
    $daily_breakdown = $conn->query("
        SELECT DATE(sale_date) AS sale_day, COUNT(*) AS total_sales, SUM(sale_price) AS total_revenue
        FROM sales
        WHERE MONTH(sale_date)=MONTH(CURRENT_DATE())
          AND YEAR(sale_date)=YEAR(CURRENT_DATE())
        GROUP BY DATE(sale_date)
        ORDER BY sale_day DESC
        LIMIT $limit_mb OFFSET $offset_mb
    ");
}

require '../includes/header.php';
?>

<style>
/* ═══════════════════════════════════════════════════════
   ADMIN DASHBOARD — Reference design
   Clean white cards · light grey bg · rounded corners
   Two-column: left chart+table · right donut+txn list
═══════════════════════════════════════════════════════ */

.db-page { background:#f4f5fb; padding:28px; min-height:100%; }

/* ── Greeting row ──────────────────────────────────── */
.db-greeting {
    display:flex; align-items:center; gap:14px; flex-wrap:wrap; margin-bottom:28px;
}
.db-greeting-left { display:flex; align-items:center; gap:14px; }
.db-greeting-avatar {
    width:50px; height:50px; border-radius:50%;
    background:linear-gradient(135deg,#1a1f5e,#e91e8c);
    display:flex; align-items:center; justify-content:center;
    font-size:1.2rem; color:#fff; font-weight:900; flex-shrink:0;
}
.db-greeting-text .gt-title { font-size:1.15rem; font-weight:800; color:#1a1f5e; line-height:1.2; }
.db-greeting-text .gt-sub   { font-size:.78rem; color:#9ca3af; margin-top:1px; }

/* ── Stat cards row ────────────────────────────────── */
.db-stats-row {
    display:flex; gap:10px; flex-wrap:wrap; margin-bottom:24px;
}
.db-stat-card {
    background:#fff; border-radius:14px; padding:12px 14px;
    box-shadow:0 2px 10px rgba(0,0,0,.06); flex:1; min-width:0;
    text-decoration:none; display:flex; align-items:center; gap:10px;
    transition:transform .18s, box-shadow .18s; color:inherit;
}
.db-stat-card:hover { transform:translateY(-2px); box-shadow:0 5px 18px rgba(0,0,0,.10); color:inherit; }
.db-stat-icon {
    width:38px; height:38px; border-radius:10px; flex-shrink:0;
    display:flex; align-items:center; justify-content:center; font-size:1.1rem;
}
.dsi-navy   { background:#eceef8; color:#1a1f5e; }
.dsi-pink   { background:#fce4f1; color:#e91e8c; }
.dsi-green  { background:#dcfce7; color:#15803d; }
.dsi-orange { background:#fff3e0; color:#ea6c00; }
.dsi-purple { background:#f3e8ff; color:#7c3aed; }
.dsi-teal   { background:#e0f2fe; color:#0369a1; }
.db-stat-body { min-width:0; flex:1; overflow:hidden; }
.db-stat-body .sc-lbl { font-size:.62rem; font-weight:700; color:#9ca3af; text-transform:uppercase; letter-spacing:.4px; }
.db-stat-body .sc-val { font-size:1rem; font-weight:800; color:#1a1f5e; line-height:1.2; margin-top:1px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.db-stat-body .sc-sub { font-size:.62rem; color:#9ca3af; margin-top:1px; }

@media(max-width:768px){
    .db-stats-row { flex-direction:column; gap:10px; }
    .db-stat-card { flex:0 0 100%; width:100%; padding:14px 16px; gap:14px; border-radius:16px; }
    .db-stat-icon { width:44px; height:44px; font-size:1.2rem; border-radius:12px; }
    .db-stat-body .sc-val { font-size:1.2rem; white-space:normal; overflow:visible; text-overflow:unset; }
}

/* ── Main two-column ───────────────────────────────── */
.db-main { display:grid; grid-template-columns:1fr 310px; gap:20px; }
@media(max-width:1100px){ .db-main { grid-template-columns:1fr; } }

/* ── White card ────────────────────────────────────── */
.db-card {
    background:#fff; border-radius:20px;
    box-shadow:0 2px 14px rgba(26,31,94,.07); overflow:hidden;
}
.db-card-header {
    display:flex; align-items:center; justify-content:space-between;
    padding:18px 22px 14px;
}
.db-card-header h6 { font-size:.93rem; font-weight:800; color:#1a1f5e; margin:0; }
.db-card-header .dch-sub { font-size:.72rem; color:#9ca3af; margin-top:1px; }
.db-card-link {
    font-size:.75rem; font-weight:700; color:#1a1f5e;
    background:#f4f5fb; border-radius:50px; padding:5px 14px;
    text-decoration:none; transition:background .15s, color .15s;
    white-space:nowrap;
}
.db-card-link:hover { background:#e91e8c; color:#fff; }

/* ── Chart container ───────────────────────────────── */
.db-chart-box { padding:0 18px 18px; height:230px; }

/* ── Donut statistic card ──────────────────────────── */
.db-donut-wrap {
    position:relative; width:150px; height:150px;
    margin:0 auto 12px;
}
.db-donut-center {
    position:absolute; inset:0;
    display:flex; flex-direction:column; align-items:center; justify-content:center;
}
.db-donut-center .dc-lbl  { font-size:.65rem; color:#9ca3af; font-weight:600; text-transform:uppercase; }
.db-donut-center .dc-val  { font-size:1rem; font-weight:500; color:#1a1f5e; line-height:1.1; }
.db-donut-legend {
    display:flex; justify-content:center; gap:16px; padding:0 20px 16px;
}
.db-donut-legend .dl-item { display:flex; align-items:center; gap:5px; font-size:.7rem; color:#9ca3af; font-weight:600; }
.db-donut-legend .dl-dot  { width:8px; height:8px; border-radius:50%; flex-shrink:0; }

/* ── Transaction list ──────────────────────────────── */
.txn-item {
    display:flex; align-items:center; gap:12px;
    padding:12px 20px;
    transition:background .12s;
}
.txn-item:hover { background:#fafbff; }
.txn-sep { height:1px; background:#f4f5fb; margin:0 20px; }
.txn-avatar {
    width:40px; height:40px; border-radius:50%; flex-shrink:0;
    display:flex; align-items:center; justify-content:center;
    color:#fff; font-weight:800; font-size:.82rem;
}
.txn-av-navy   { background:linear-gradient(135deg,#1a1f5e,#2a3180); }
.txn-av-pink   { background:linear-gradient(135deg,#e91e8c,#ff4fa8); }
.txn-av-green  { background:linear-gradient(135deg,#059669,#34d399); }
.txn-av-orange { background:linear-gradient(135deg,#ea6c00,#fb923c); }
.txn-av-purple { background:linear-gradient(135deg,#7c3aed,#a78bfa); }
.txn-info { flex:1; min-width:0; }
.txn-name { font-size:.82rem; font-weight:700; color:#1a1f5e; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.txn-sub  { font-size:.68rem; color:#9ca3af; margin-top:1px; }
.txn-right { text-align:right; flex-shrink:0; }
.txn-amt  { font-size:.85rem; font-weight:800; white-space:nowrap; color:#15803d; }
.txn-time { font-size:.65rem; color:#9ca3af; margin-top:1px; }

/* ── Status badges ─────────────────────────────────── */
.db-badge { display:inline-flex; align-items:center; gap:5px; padding:4px 11px; border-radius:50px; font-size:.7rem; font-weight:700; }
.dbb-success { background:#dcfce7; color:#15803d; }
.dbb-process { background:#f4f5fb; color:#6b7280; }
.dbb-warn    { background:#fff3e0; color:#ea6c00; }
.dbb-pink    { background:#fce4f1; color:#e91e8c; }
.dbb-info    { background:#e0f2fe; color:#0369a1; }
.dbb-avail   { background:#dcfce7; color:#15803d; }

/* ── Generic table ─────────────────────────────────── */
.db-table { width:100%; border-collapse:collapse; font-size:.82rem; }
.db-table thead th {
    background:#f4f5fb; color:#1a1f5e; font-weight:700; font-size:.7rem;
    text-transform:uppercase; letter-spacing:.4px;
    padding:11px 20px; border-bottom:1px solid #eceef8; white-space:nowrap;
}
.db-table tbody td { padding:13px 20px; border-bottom:1px solid #f4f5fb; color:#374151; vertical-align:middle; }
.db-table tbody tr:last-child td { border-bottom:none; }
.db-table tbody tr:hover td { background:#fafbff; }

/* ── Filter bar ────────────────────────────────────── */
.db-filter {
    display:flex; gap:8px; flex-wrap:wrap;
    padding:14px 20px; border-bottom:1px solid #f4f5fb;
}
.db-filter input, .db-filter select {
    border-radius:10px; border:1.5px solid #eceef8;
    padding:7px 12px; font-size:.8rem; outline:none; color:#1a1f5e;
}
.db-filter input:focus { border-color:#e91e8c; box-shadow:0 0 0 3px rgba(233,30,140,.1); }
.db-filter-btn { padding:7px 16px; border-radius:10px; border:none; cursor:pointer; font-size:.8rem; font-weight:700; }
.db-filter-btn.go  { background:#e91e8c; color:#fff; }
.db-filter-btn.go:hover { background:#c4186f; }
.db-filter-btn.rst { background:#f4f5fb; color:#1a1f5e; }

/* ── Pagination ────────────────────────────────────── */
.db-pag {
    display:flex; align-items:center; justify-content:space-between;
    padding:12px 20px; flex-wrap:wrap; gap:8px;
    border-top:1px solid #f4f5fb;
}
.db-pag .pag-info { font-size:.73rem; color:#9ca3af; }
.db-pag ul { display:flex; gap:4px; list-style:none; margin:0; padding:0; flex-wrap:wrap; }
.db-pag li a, .db-pag li span {
    display:inline-flex; align-items:center; justify-content:center;
    min-width:32px; height:32px; padding:0 6px; border-radius:9px;
    font-size:.75rem; font-weight:600; border:1.5px solid #eceef8;
    color:#9ca3af; background:#fff; text-decoration:none; transition:all .15s;
}
.db-pag li a:hover { background:#eceef8; color:#1a1f5e; }
.db-pag li.pag-active a { background:#e91e8c; color:#fff; border-color:#e91e8c; }
.db-pag li.pag-disabled span { color:#d1d5db; }
.db-pag li.pag-dots span { border:none; background:transparent; }

/* ── Empty state ───────────────────────────────────── */
.db-empty { padding:40px 20px; text-align:center; }
.db-empty i { font-size:2.4rem; display:block; margin-bottom:8px; color:#d1d5db; }
.db-empty p { font-size:.84rem; color:#9ca3af; margin:0; }

/* ── Responsive ────────────────────────────────────── */
@media(max-width:768px) {
    .db-page { padding:16px; }
    .db-greeting { gap:10px; }
}
</style>

<?php
/* ── Donut: monthly revenue vs gross profit vs losses ── */
$month_revenue = (float)($stats['monthly_revenue'] ?? 0);
$gross_month   = (float)$conn->query("
    SELECT IFNULL(SUM(s.sale_price - IFNULL(COALESCE(p.buying_price,g.buying_price),0)),0)
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    WHERE MONTH(s.sale_date)=MONTH(CURDATE()) AND YEAR(s.sale_date)=YEAR(CURDATE())
")->fetch_row()[0];
$month_losses  = (float)$conn->query("
    SELECT IFNULL(SUM(balance_due),0) FROM sales
    WHERE MONTH(sale_date)=MONTH(CURDATE()) AND YEAR(sale_date)=YEAR(CURDATE())
")->fetch_row()[0];
$month_cogs    = max(0, $month_revenue - $gross_month); // cost of goods

// Donut segments: Gross Profit | COGS | Outstanding (losses/debt)
$donut_profit  = round($gross_month);
$donut_cogs    = round($month_cogs);
$donut_losses  = round($month_losses);
// Make sure they add up to something sensible for display
$donut_total   = $donut_profit + $donut_cogs + $donut_losses;
if ($donut_total <= 0) { $donut_profit = 1; $donut_cogs = 1; $donut_losses = 0; $donut_total = 2; }
$profit_pct    = round($donut_profit  / $donut_total * 100);
?>

<?php
$hour = (int)date('H');
$tod  = $hour < 12 ? 'Good Morning' : ($hour < 17 ? 'Good Afternoon' : 'Good Evening');
$tod_emoji = $hour < 12 ? '🌅' : ($hour < 17 ? '☀️' : '🌙');
?>
<div class="db-page">

<!-- ── Greeting row ──────────────────────────────── -->
<div class="db-greeting">
    <div class="db-greeting-left">
        <div class="db-greeting-avatar">
            <?= strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1)) ?>
        </div>
        <div class="db-greeting-text">
            <div class="gt-title"><?= $tod ?> <?= $tod_emoji ?> <?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></div>
            <div class="gt-sub">ALLCOM GADGETS &nbsp;·&nbsp; <?= date('l, d M Y') ?> &nbsp;·&nbsp; <span id="liveClock" style="color:#e91e8c;font-weight:700;"></span></div>
        </div>
    </div>
</div>

<!-- ── Stat cards ────────────────────────────────── -->
<div class="db-stats-row">

    <a href="?show=today_sales" class="db-stat-card" style="text-decoration:none;color:inherit;">
        <div class="db-stat-icon dsi-pink"><i class="bi bi-cash-stack"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Today's Sales</div>
            <div class="sc-val"><?= number_format($stats['today_sales']) ?></div>
            <div class="sc-sub">transactions</div>
        </div>
    </a>

    <div class="db-stat-card">
        <div class="db-stat-icon dsi-navy"><i class="bi bi-phone-fill"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Phones In Stock</div>
            <div class="sc-val"><?= number_format($stats['phone_count']) ?></div>
            <div class="sc-sub">available units</div>
        </div>
    </div>

    <div class="db-stat-card">
        <div class="db-stat-icon dsi-purple"><i class="bi bi-headphones"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Gadgets</div>
            <div class="sc-val"><?= number_format($stats['gadgets_count']) ?></div>
            <div class="sc-sub">in stock</div>
        </div>
    </div>

    <a href="?show=monthly_breakdown" class="db-stat-card" style="text-decoration:none;color:inherit;">
        <div class="db-stat-icon dsi-green"><i class="bi bi-graph-up-arrow"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Monthly Profit</div>
            <div class="sc-val" style="font-size:0.7rem;">UGX <?= number_format($monthly_profit_amount) ?></div>
            <div class="sc-sub"><?= date('M Y') ?></div>
        </div>
    </a>

    <a href="balance_sheet.php" class="db-stat-card" style="text-decoration:none;color:inherit;">
        <div class="db-stat-icon dsi-orange"><i class="bi bi-bar-chart-line"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Monthly Revenue</div>
            <div class="sc-val" style="font-size:0.7rem;">UGX <?= number_format($stats['monthly_revenue'] ?? 0) ?></div>
            <div class="sc-sub">this month</div>
        </div>
    </a>

    <div class="db-stat-card">
        <div class="db-stat-icon dsi-teal"><i class="bi bi-arrow-return-left"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Repairing</div>
            <div class="sc-val"><?= number_format($stats['pending_returns']) ?></div>
            <div class="sc-sub">pending returns</div>
        </div>
    </div>

</div>

<!-- ── Main two-column ───────────────────────────── -->
<div class="db-main">

    <!-- LEFT column -->
    <div style="display:flex;flex-direction:column;gap:20px;">

        <!-- Detail panels (expandable) -->
        <?php if ($show === 'today_sales'): ?>
        <div class="db-card">
            <div class="db-card-header">
                <div>
                    <h6><i class="bi bi-cash me-2" style="color:#e91e8c;"></i>Sales Records</h6>
                    <div class="dch-sub">Filtered sales history</div>
                </div>
                <a href="dashboard.php" class="db-card-link"><i class="bi bi-x me-1"></i>Close</a>
            </div>
            <div class="db-filter">
                <form method="get" style="display:contents;">
                    <input type="hidden" name="show" value="today_sales">
                    <input type="date" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
                    <input type="date" name="to_date"   value="<?= htmlspecialchars($to_date) ?>">
                    <button type="submit" class="db-filter-btn go"><i class="bi bi-funnel me-1"></i>Filter</button>
                    <a href="?show=today_sales" class="db-filter-btn rst">Reset</a>
                </form>
            </div>
            <div class="table-responsive">
                <table class="db-table">
                    <thead><tr>
                        <th>Product</th><th>IMEI</th><th>Amount Paid</th>
                        <th>Customer</th><th>Sold By</th><th>Time</th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$today_sales_res || $today_sales_res->num_rows === 0): ?>
                        <tr><td colspan="6"><div class="db-empty"><i class="bi bi-inbox"></i><p>No sales for this period.</p></div></td></tr>
                    <?php else: while ($row = $today_sales_res->fetch_assoc()): ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($row['product_name']) ?></td>
                            <td style="font-family:monospace;font-size:.72rem;"><?= htmlspecialchars($row['imei'] ?? '') ?></td>
                            <td style="font-weight:700;color:#15803d;">UGX <?= number_format($row['amount_paid']) ?></td>
                            <td><?= htmlspecialchars($row['customer_name']) ?></td>
                            <td><span class="db-badge dbb-info"><?= htmlspecialchars($row['sold_by_name']) ?></span></td>
                            <td style="color:#9ca3af;font-size:.72rem;"><?= date('d M Y H:i', strtotime($row['sale_date'])) ?></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages_ts > 1):
                $ts_pbase = '?show=today_sales&from_date='.urlencode($from_date).'&to_date='.urlencode($to_date).'&page_ts=';
                $ts = max(1,$page_ts-2); $te = min($pages_ts,$page_ts+2);
            ?>
            <div class="db-pag">
                <span class="pag-info">Page <?= $page_ts ?> of <?= number_format($pages_ts) ?> (<?= number_format($total_ts) ?> records)</span>
                <ul>
                    <li class="<?= $page_ts<=1?'pag-disabled':'' ?>"><?= $page_ts<=1?'<span><i class="bi bi-chevron-left"></i></span>':'<a href="'.$ts_pbase.($page_ts-1).'"><i class="bi bi-chevron-left"></i></a>' ?></li>
                    <?php if ($ts>1): ?><li><a href="<?= $ts_pbase ?>1">1</a></li><?php if($ts>2): ?><li class="pag-dots"><span>…</span></li><?php endif; endif; ?>
                    <?php for($i=$ts;$i<=$te;$i++): ?><li class="<?= $i===$page_ts?'pag-active':'' ?>"><a href="<?= $ts_pbase.$i ?>"><?= $i ?></a></li><?php endfor; ?>
                    <?php if ($te<$pages_ts): ?><?php if($te<$pages_ts-1): ?><li class="pag-dots"><span>…</span></li><?php endif; ?><li><a href="<?= $ts_pbase.$pages_ts ?>"><?= number_format($pages_ts) ?></a></li><?php endif; ?>
                    <li class="<?= $page_ts>=$pages_ts?'pag-disabled':'' ?>"><?= $page_ts>=$pages_ts?'<span><i class="bi bi-chevron-right"></i></span>':'<a href="'.$ts_pbase.($page_ts+1).'"><i class="bi bi-chevron-right"></i></a>' ?></li>
                </ul>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($show_monthly && $daily_breakdown): ?>
        <div class="db-card">
            <div class="db-card-header">
                <div>
                    <h6><i class="bi bi-calendar3 me-2" style="color:#1a1f5e;"></i>Daily Breakdown</h6>
                    <div class="dch-sub"><?= date('F Y') ?></div>
                </div>
                <a href="dashboard.php" class="db-card-link"><i class="bi bi-x me-1"></i>Close</a>
            </div>
            <div class="table-responsive">
                <table class="db-table">
                    <thead><tr><th>Date</th><th>Sales Count</th><th class="text-end">Revenue (UGX)</th></tr></thead>
                    <tbody>
                    <?php if ($daily_breakdown->num_rows === 0): ?>
                        <tr><td colspan="3"><div class="db-empty"><i class="bi bi-inbox"></i><p>No sales this month.</p></div></td></tr>
                    <?php else: while ($row = $daily_breakdown->fetch_assoc()): ?>
                        <tr>
                            <td><?= date('d M Y', strtotime($row['sale_day'])) ?></td>
                            <td><?= $row['total_sales'] ?></td>
                            <td class="text-end fw-bold" style="color:#15803d;">UGX <?= number_format($row['total_revenue']) ?></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages_mb > 1):
                $mb_pbase = '?show=monthly_breakdown&page_mb=';
                $mbs = max(1,$page_mb-2); $mbe = min($pages_mb,$page_mb+2);
            ?>
            <div class="db-pag">
                <span class="pag-info">Page <?= $page_mb ?> of <?= $pages_mb ?> (<?= $total_mb ?> days)</span>
                <ul>
                    <li class="<?= $page_mb<=1?'pag-disabled':'' ?>"><?= $page_mb<=1?'<span><i class="bi bi-chevron-left"></i></span>':'<a href="'.$mb_pbase.($page_mb-1).'"><i class="bi bi-chevron-left"></i></a>' ?></li>
                    <?php if ($mbs>1): ?><li><a href="<?= $mb_pbase ?>1">1</a></li><?php if($mbs>2): ?><li class="pag-dots"><span>…</span></li><?php endif; endif; ?>
                    <?php for($i=$mbs;$i<=$mbe;$i++): ?><li class="<?= $i===$page_mb?'pag-active':'' ?>"><a href="<?= $mb_pbase.$i ?>"><?= $i ?></a></li><?php endfor; ?>
                    <?php if ($mbe<$pages_mb): ?><?php if($mbe<$pages_mb-1): ?><li class="pag-dots"><span>…</span></li><?php endif; ?><li><a href="<?= $mb_pbase.$pages_mb ?>"><?= $pages_mb ?></a></li><?php endif; ?>
                    <li class="<?= $page_mb>=$pages_mb?'pag-disabled':'' ?>"><?= $page_mb>=$pages_mb?'<span><i class="bi bi-chevron-right"></i></span>':'<a href="'.$mb_pbase.($page_mb+1).'"><i class="bi bi-chevron-right"></i></a>' ?></li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Revenue chart card -->
        <div class="db-card">
            <div class="db-card-header">
                <div>
                    <h6>Revenue Overview</h6>
                    <div class="dch-sub">Revenue · Gross Profit · Outstanding Debt</div>
                </div>
            </div>
            <!-- Date range filter -->
            <form method="get" id="chartRangeForm" style="display:flex;gap:8px;flex-wrap:wrap;padding:0 20px 14px;align-items:center;">
                <?php if ($show): ?><input type="hidden" name="show" value="<?= htmlspecialchars($show) ?>"><?php endif; ?>
                <label style="font-size:.72rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.4px;margin:0;line-height:2;">From</label>
                <input type="date" name="chart_from" value="<?= htmlspecialchars($chart_from) ?>"
                    style="border:1.5px solid #eceef8;border-radius:10px;padding:6px 10px;font-size:.8rem;color:#1a1f5e;outline:none;">
                <label style="font-size:.72rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.4px;margin:0;line-height:2;">To</label>
                <input type="date" name="chart_to" value="<?= htmlspecialchars($chart_to) ?>"
                    style="border:1.5px solid #eceef8;border-radius:10px;padding:6px 10px;font-size:.8rem;color:#1a1f5e;outline:none;">
                <button type="submit" style="background:#e91e8c;color:#fff;border:none;border-radius:10px;padding:7px 16px;font-size:.8rem;font-weight:700;cursor:pointer;">Apply</button>
                <a href="dashboard.php" style="background:#f4f5fb;color:#1a1f5e;border-radius:10px;padding:7px 14px;font-size:.8rem;font-weight:700;text-decoration:none;">Reset</a>
            </form>
            <div class="db-chart-box">
                <canvas id="incomesChart"></canvas>
            </div>
        </div>

    </div>

    <!-- RIGHT column -->
    <div style="display:flex;flex-direction:column;gap:20px;">

        <!-- Donut statistic card -->
        <div class="db-card" style="padding:22px 18px 10px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                <span style="font-size:.93rem;font-weight:800;color:#1a1f5e;">Statistic</span>
                <span style="font-size:.72rem;color:#9ca3af;background:#f4f5fb;padding:4px 12px;border-radius:50px;"><?= date('M Y') ?></span>
            </div>
            <div class="db-donut-wrap">
                <canvas id="heroDonut" width="150" height="150"></canvas>
                <div class="db-donut-center">
                    <span class="dc-lbl">Profit</span>
                    <span class="dc-val" style="font-size:.88rem;">UGX <?= number_format(round($gross_month/1000)) ?>K</span>
                </div>
            </div>
            <div class="db-donut-legend" style="flex-direction:column;gap:6px;padding:0 16px 16px;">
                <div class="dl-item" style="justify-content:space-between;">
                    <span style="display:flex;align-items:center;gap:5px;"><div class="dl-dot" style="background:#e91e8c;"></div>Gross Profit</span>
                    <span style="font-weight:700;color:#1a1f5e;font-size:.72rem;">UGX <?= number_format($gross_month) ?></span>
                </div>
                <div class="dl-item" style="justify-content:space-between;">
                    <span style="display:flex;align-items:center;gap:5px;"><div class="dl-dot" style="background:#1a1f5e;"></div>Cost (COGS)</span>
                    <span style="font-weight:700;color:#1a1f5e;font-size:.72rem;">UGX <?= number_format($month_cogs) ?></span>
                </div>
                <div class="dl-item" style="justify-content:space-between;">
                    <span style="display:flex;align-items:center;gap:5px;"><div class="dl-dot" style="background:#f59e0b;"></div>Outstanding Debt</span>
                    <span style="font-weight:700;color:#ea6c00;font-size:.72rem;">UGX <?= number_format($month_losses) ?></span>
                </div>
            </div>
        </div>

        <!-- Recent transactions -->
        <div class="db-card">
            <div class="db-card-header">
                <div>
                    <h6>Recent Sales</h6>
                    <div class="dch-sub">Latest transactions</div>
                </div>
                <a href="?show=today_sales" class="db-card-link">See all</a>
            </div>

            <?php
            $av_colors = ['txn-av-navy','txn-av-pink','txn-av-green','txn-av-orange','txn-av-purple'];
            $av_i = 0;
            if ($recent5): while ($tx = $recent5->fetch_assoc()):
                $initials = strtoupper(substr($tx['product_name'],0,2));
                $avClass  = $av_colors[$av_i % count($av_colors)];
                $av_i++;
                $balance_due = $tx['sale_price'] - $tx['amount_paid'];
            ?>
            <div class="txn-item">
                <div class="txn-avatar <?= $avClass ?>"><?= $initials ?></div>
                <div class="txn-info">
                    <div class="txn-name"><?= htmlspecialchars($tx['product_name']) ?></div>
                    <div class="txn-sub"><?= htmlspecialchars($tx['customer_name']) ?></div>
                </div>
                <div class="txn-right">
                    <div class="txn-amt">+<?= number_format($tx['amount_paid']) ?></div>
                    <div class="txn-time"><?= date('d M', strtotime($tx['sale_date'])) ?></div>
                </div>
            </div>
            <?php if ($av_i < $recent5->num_rows): ?><div class="txn-sep"></div><?php endif; ?>
            <?php endwhile; endif; ?>
        </div>

    </div>

</div><!-- /db-main -->
</div><!-- /db-page -->

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
/* ── Shadow plugin ─────────────────────────────── */
const dbShadow = {
    id:'dbShadow',
    beforeDatasetsDraw(c){
        c.ctx.save();
        c.ctx.shadowColor='rgba(0,0,0,0.15)';
        c.ctx.shadowBlur=8;
        c.ctx.shadowOffsetX=3;
        c.ctx.shadowOffsetY=5;
    },
    afterDatasetsDraw(c){ c.ctx.restore(); }
};

const abbr = v => v>=1e6?(v/1e6).toFixed(1)+'M':v>=1e3?(v/1e3).toFixed(0)+'K':v;
const ugx  = v => 'UGX '+Number(v).toLocaleString('en-US',{maximumFractionDigits:0});

/* ── Hero donut ────────────────────────────────── */
new Chart(document.getElementById('heroDonut'), {
    type:'doughnut',
    data:{
        labels:['Gross Profit','Cost (COGS)','Outstanding Debt'],
        datasets:[{
            data:[<?= $donut_profit ?>, <?= $donut_cogs ?>, <?= $donut_losses ?>],
            backgroundColor:['#e91e8c','#1a1f5e','#f59e0b'],
            borderWidth:4,
            borderColor:'#fff',
            hoverOffset:6,
        }]
    },
    options:{
        responsive:true, maintainAspectRatio:false, cutout:'70%',
        animation:{duration:900,easing:'easeOutQuart'},
        plugins:{
            legend:{display:false},
            tooltip:{
                backgroundColor:'rgba(17,24,39,0.93)',padding:10,cornerRadius:10,
                callbacks:{label:c=>'  '+c.label+': UGX '+Number(c.parsed).toLocaleString()}
            }
        }
    }
});

/* ── Incomes Overview bar chart ────────────────── */
const ctx = document.getElementById('incomesChart').getContext('2d');
const revGrad = ctx.createLinearGradient(0,0,0,250);
revGrad.addColorStop(0,'rgba(233,30,140,0.85)');
revGrad.addColorStop(1,'rgba(233,30,140,0.25)');
const profGrad = ctx.createLinearGradient(0,0,0,250);
profGrad.addColorStop(0,'rgba(26,31,94,0.85)');
profGrad.addColorStop(1,'rgba(26,31,94,0.3)');
const lossGrad = ctx.createLinearGradient(0,0,0,250);
lossGrad.addColorStop(0,'rgba(245,158,11,0.85)');
lossGrad.addColorStop(1,'rgba(245,158,11,0.25)');

new Chart(ctx, {
    type:'bar',
    plugins:[dbShadow],
    data:{
        labels: <?= $chart_labels_j ?>,
        datasets:[
            { label:'Revenue',          data:<?= $chart_rev_j ?>,    backgroundColor:revGrad,  borderRadius:6, borderSkipped:false },
            { label:'Gross Profit',     data:<?= $chart_profit_j ?>, backgroundColor:profGrad, borderRadius:6, borderSkipped:false },
            { label:'Outstanding Debt', data:<?= $chart_loss_j ?>,   backgroundColor:lossGrad, borderRadius:6, borderSkipped:false }
        ]
    },
    options:{
        responsive:true, maintainAspectRatio:false,
        interaction:{mode:'index',intersect:false},
        animation:{duration:900,easing:'easeOutQuart'},
        plugins:{
            legend:{position:'top',labels:{usePointStyle:true,padding:16,font:{size:11}}},
            tooltip:{
                backgroundColor:'rgba(17,24,39,0.93)',padding:12,cornerRadius:10,
                callbacks:{label:c=>'  '+c.dataset.label+': '+ugx(c.parsed.y)}
            }
        },
        scales:{
            x:{grid:{display:false},ticks:{color:'#9ca3af',font:{size:9},maxRotation:45}},
            y:{grid:{color:'rgba(0,0,0,0.04)'},ticks:{color:'#9ca3af',font:{size:9},callback:abbr}}
        }
    }
});
</script>

<script>
/* Live clock */
(function tick(){
    const el = document.getElementById('liveClock');
    if(el){
        const now = new Date();
        const h   = String(now.getHours()).padStart(2,'0');
        const m   = String(now.getMinutes()).padStart(2,'0');
        //const s   = String(now.getSeconds()).padStart(2,'0');
        el.textContent = h + ':' + m;
    }
    setTimeout(tick, 1000);
})();
</script>

<?php require '../includes/footer.php'; ?>
