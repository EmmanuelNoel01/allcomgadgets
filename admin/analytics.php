<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Sales Analytics & Predictions";

/* ══════════════════════════════════════════════════════
   DATE RANGE — shared across all chart queries
══════════════════════════════════════════════════════ */
$an_from = $_GET['an_from'] ?? date('Y-m-01');           // default: 1st of this month
$an_to   = $_GET['an_to']   ?? date('Y-m-d');
if ($an_from > $an_to) $an_from = $an_to;
$an_from_safe = $conn->real_escape_string($an_from);
$an_to_safe   = $conn->real_escape_string($an_to);

/* ══════════════════════════════════════════════════════
   FORECAST PAGINATION
══════════════════════════════════════════════════════ */
$pred_limit  = 15;
$pred_page   = max(1, (int)($_GET['pred_page'] ?? 1));
$pred_offset = ($pred_page - 1) * $pred_limit;

// Total count for pagination (no LIMIT)
$pred_total_res = $conn->query("
    SELECT COUNT(*) FROM (
        SELECT p.brand, p.model
        FROM sales s
        JOIN phones p ON s.phone_id = p.id
        GROUP BY p.brand, p.model
        HAVING COUNT(s.id) >= 2
    ) x
");
$pred_total = $pred_total_res ? (int)$pred_total_res->fetch_row()[0] : 0;
$pred_pages = max(1, (int)ceil($pred_total / $pred_limit));
$pred_page  = min($pred_page, $pred_pages);
$pred_offset = ($pred_page - 1) * $pred_limit;

/* ══════════════════════════════════════════════════════
   QUERY 1 — Top 10 best-selling models (date filtered)
══════════════════════════════════════════════════════ */
$top_data = $conn->query("
    SELECT CONCAT(p.brand,' ',p.model) AS product,
           COUNT(s.id)                  AS units_sold,
           IFNULL(SUM(s.sale_price),0)  AS revenue,
           IFNULL(SUM(s.sale_price - IFNULL(p.buying_price,0)),0) AS profit
    FROM sales s
    JOIN phones p ON s.phone_id = p.id
    WHERE DATE(s.sale_date) BETWEEN '$an_from_safe' AND '$an_to_safe'
    GROUP BY p.brand, p.model
    ORDER BY units_sold DESC
    LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

/* ══════════════════════════════════════════════════════
   QUERY 2 — Bottom 10 slowest movers (date filtered)
══════════════════════════════════════════════════════ */
$bot_data = $conn->query("
    SELECT CONCAT(p.brand,' ',p.model) AS product,
           COUNT(s.id)                  AS units_sold,
           IFNULL(SUM(s.sale_price),0)  AS revenue
    FROM sales s
    JOIN phones p ON s.phone_id = p.id
    WHERE DATE(s.sale_date) BETWEEN '$an_from_safe' AND '$an_to_safe'
    GROUP BY p.brand, p.model
    ORDER BY units_sold ASC
    LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

/* ══════════════════════════════════════════════════════
   QUERY 3 — Revenue + Profit + Losses trend (date filtered, daily)
══════════════════════════════════════════════════════ */
$trend_data = $conn->query("
    SELECT DATE(s.sale_date)             AS day,
           SUM(s.sale_price)             AS revenue,
           SUM(s.sale_price - IFNULL(COALESCE(p.buying_price,g.buying_price),0)) AS profit,
           SUM(s.balance_due)            AS losses
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    WHERE DATE(s.sale_date) BETWEEN '$an_from_safe' AND '$an_to_safe'
    GROUP BY DATE(s.sale_date)
    ORDER BY day ASC
")->fetch_all(MYSQLI_ASSOC);

/* Build continuous day-by-day arrays */
$trend_labels = $trend_rev = $trend_prof = $trend_loss = [];
$dt = new DateTime($an_from); $dt_end = new DateTime($an_to);
$td_map = [];
foreach ($trend_data as $r) $td_map[$r['day']] = $r;
while ($dt <= $dt_end) {
    $d = $dt->format('Y-m-d');
    $trend_labels[] = $dt->format('d M');
    $trend_rev[]    = isset($td_map[$d]) ? (float)$td_map[$d]['revenue'] : 0;
    $trend_prof[]   = isset($td_map[$d]) ? (float)$td_map[$d]['profit']  : 0;
    $trend_loss[]   = isset($td_map[$d]) ? (float)$td_map[$d]['losses']  : 0;
    $dt->modify('+1 day');
}

/* ══════════════════════════════════════════════════════
   QUERY 4 — Brand velocity (date filtered)
══════════════════════════════════════════════════════ */
$vel_data = $conn->query("
    SELECT p.brand,
           COUNT(s.id) AS total_units,
           ROUND(COUNT(s.id) / GREATEST(DATEDIFF('$an_to_safe','$an_from_safe')/30+1,1),1) AS avg_per_month
    FROM sales s
    JOIN phones p ON s.phone_id = p.id
    WHERE DATE(s.sale_date) BETWEEN '$an_from_safe' AND '$an_to_safe'
    GROUP BY p.brand
    ORDER BY avg_per_month DESC
    LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

/* ══════════════════════════════════════════════════════
   QUERY 5 — Forecast (paginated, all-time history)
══════════════════════════════════════════════════════ */
$pred_data = $conn->query("
    SELECT CONCAT(p.brand,' ',p.model) AS product,
           COUNT(s.id)                  AS total_sold,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1),1) AS avg_per_month,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1)*1.10,1) AS pred_next_month,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1)*1.10/4.33,2) AS pred_next_week,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1)*1.10*12,1) AS pred_next_year,
           ROUND(AVG(s.sale_price))     AS avg_sale_price,
           ROUND(AVG(IFNULL(p.buying_price,0))) AS avg_buying_price
    FROM sales s
    JOIN phones p ON s.phone_id = p.id
    GROUP BY p.brand, p.model
    HAVING total_sold >= 2
    ORDER BY pred_next_month DESC
    LIMIT $pred_limit OFFSET $pred_offset
")->fetch_all(MYSQLI_ASSOC);

/* Chart data for the top-15 all-time prediction (chart always shows top 15) */
$pred_chart_data = $conn->query("
    SELECT CONCAT(p.brand,' ',p.model) AS product,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1),1) AS avg_per_month,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1)*1.10,1) AS pred_next_month,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1)*1.10/4.33,2) AS pred_next_week,
           ROUND(COUNT(s.id) / GREATEST(TIMESTAMPDIFF(MONTH,MIN(s.sale_date),CURDATE())+1,1)*1.10*12,1) AS pred_next_year
    FROM sales s
    JOIN phones p ON s.phone_id = p.id
    GROUP BY p.brand, p.model
    HAVING COUNT(s.id) >= 2
    ORDER BY pred_next_month DESC
    LIMIT 15
")->fetch_all(MYSQLI_ASSOC);

/* ══════════════════════════════════════════════════════
   QUERY 6 — Gadgets top sellers (date filtered)
══════════════════════════════════════════════════════ */
$gad_data = $conn->query("
    SELECT CONCAT(g.name,' ',IFNULL(g.model,'')) AS product,
           COUNT(s.id)              AS units_sold,
           IFNULL(SUM(s.sale_price),0) AS revenue
    FROM sales s
    JOIN gadgets g ON s.gadget_id = g.id
    WHERE DATE(s.sale_date) BETWEEN '$an_from_safe' AND '$an_to_safe'
    GROUP BY g.id
    ORDER BY units_sold DESC
    LIMIT 8
")->fetch_all(MYSQLI_ASSOC);

/* ══════════════════════════════════════════════════════
   JSON for charts
══════════════════════════════════════════════════════ */
$top_labels  = json_encode(array_column($top_data,'product'));
$top_units_j = json_encode(array_map('intval',   array_column($top_data,'units_sold')));
$top_rev_j   = json_encode(array_map('floatval', array_column($top_data,'revenue')));
$top_prof_j  = json_encode(array_map('floatval', array_column($top_data,'profit')));

$bot_labels_j = json_encode(array_column($bot_data,'product'));
$bot_units_j  = json_encode(array_map('intval',  array_column($bot_data,'units_sold')));

$trend_labels_j = json_encode($trend_labels);
$trend_rev_j    = json_encode($trend_rev);
$trend_prof_j   = json_encode($trend_prof);
$trend_loss_j   = json_encode($trend_loss);

$vel_brands_j = json_encode(array_column($vel_data,'brand'));
$vel_avgs_j   = json_encode(array_map('floatval',array_column($vel_data,'avg_per_month')));

$gad_labels_j = json_encode(array_column($gad_data,'product'));
$gad_units_j  = json_encode(array_map('intval',  array_column($gad_data,'units_sold')));

$pred_chart_labels_j  = json_encode(array_column($pred_chart_data,'product'));
$pred_chart_avgs_j    = json_encode(array_map('floatval',array_column($pred_chart_data,'avg_per_month')));
$pred_chart_nexts_j   = json_encode(array_map('floatval',array_column($pred_chart_data,'pred_next_month')));
$pred_chart_weeks_j   = json_encode(array_map('floatval',array_column($pred_chart_data,'pred_next_week')));
$pred_chart_years_j   = json_encode(array_map('floatval',array_column($pred_chart_data,'pred_next_year')));

/* Summary stats */
$top_product   = $top_data[0]['product']       ?? '—';
$top_units_val = $top_data[0]['units_sold']     ?? 0;
$hottest_pred  = $pred_chart_data[0]['product'] ?? '—';
$hottest_next  = $pred_chart_data[0]['pred_next_month'] ?? 0;
$total_brands  = count($vel_data);
$total_models  = $pred_total;

require '../includes/header.php';
?>

<style>
.an-page { background:#f4f5fb; min-height:100%; padding:24px; }

/* ── Date range filter bar ─────────────────────────── */
.an-filter-bar {
    display:flex; align-items:center; gap:10px; flex-wrap:wrap;
    background:#fff; border-radius:16px; padding:14px 20px;
    box-shadow:0 2px 14px rgba(26,31,94,.07); margin-bottom:24px;
}
.an-filter-bar label { font-size:.72rem; font-weight:700; color:#7b82a8; text-transform:uppercase; letter-spacing:.4px; }
.an-filter-bar input[type=date] {
    border:1.5px solid #eceef8; border-radius:10px; padding:7px 11px;
    font-size:.82rem; color:#1a1f5e; outline:none;
    transition:border-color .15s;
}
.an-filter-bar input[type=date]:focus { border-color:#e91e8c; box-shadow:0 0 0 3px rgba(233,30,140,.1); }
.an-filter-btn {
    padding:7px 18px; border-radius:10px; border:none; cursor:pointer;
    font-size:.82rem; font-weight:700; transition:all .15s;
}
.an-filter-btn.go  { background:#e91e8c; color:#fff; }
.an-filter-btn.go:hover { background:#c4186f; }
.an-filter-btn.rst { background:#f4f5fb; color:#1a1f5e; text-decoration:none; display:inline-flex; align-items:center; }
.an-filter-active { font-size:.78rem; color:#e91e8c; font-weight:700; margin-left:4px; }

/* ── Cards ─────────────────────────────────────────── */
.an-card {
    background:#fff; border-radius:20px;
    box-shadow:0 2px 14px rgba(26,31,94,.07); overflow:hidden; margin-bottom:24px;
}
.an-card-header {
    padding:18px 22px 14px;
    display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;
}
.an-card-header h6 { font-size:.95rem; font-weight:800; color:#1a1f5e; margin:0; }
.an-badge { font-size:.7rem; padding:4px 12px; border-radius:50px; font-weight:700; }
.an-badge.blue   { background:#eceef8; color:#1a1f5e; }
.an-badge.green  { background:#dcfce7; color:#15803d; }
.an-badge.red    { background:#fff1f2; color:#e53935; }
.an-badge.orange { background:#fff3e0; color:#ea6c00; }
.an-badge.purple { background:#f3e8ff; color:#7c3aed; }
.an-badge.pink   { background:#fce4f1; color:#e91e8c; }
.chart-box { padding:4px 18px 18px; }

/* ── Stat summary cards ─────────────────────────────── */
.sum-card {
    background:#fff; border-radius:20px; padding:18px 20px;
    box-shadow:0 2px 14px rgba(26,31,94,.07);
    display:flex; align-items:center; gap:14px; height:100%;
    transition:transform .2s,box-shadow .2s;
}
.sum-card:hover { transform:translateY(-3px); box-shadow:0 8px 28px rgba(26,31,94,.12); }
.sum-icon { width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;flex-shrink:0; }
.sum-icon.blue   { background:#eceef8;color:#1a1f5e; }
.sum-icon.green  { background:#dcfce7;color:#15803d; }
.sum-icon.orange { background:#fff3e0;color:#ea6c00; }
.sum-icon.purple { background:#f3e8ff;color:#7c3aed; }
.sum-lbl { font-size:.7rem;font-weight:700;color:#7b82a8;text-transform:uppercase;letter-spacing:.5px; }
.sum-val { font-size:1.1rem;font-weight:800;color:#1a1f5e;line-height:1.2;margin-top:2px; }
.sum-sub { font-size:.68rem;color:#9ca3af;margin-top:2px; }

/* ── Forecast table ────────────────────────────────── */
.pred-table { width:100%;border-collapse:collapse;font-size:.82rem; }
.pred-table thead th {
    background:#f4f5fb;color:#7b82a8;font-weight:700;font-size:.7rem;
    text-transform:uppercase;letter-spacing:.4px;
    padding:11px 16px;border-bottom:1px solid #eceef8;white-space:nowrap;
}
.pred-table tbody td { padding:12px 16px;border-bottom:1px solid #f4f5fb;vertical-align:middle;color:#374151; }
.pred-table tbody tr:last-child td { border-bottom:none; }
.pred-table tbody tr:hover td { background:#fafbff; }
.buy-badge { display:inline-flex;align-items:center;gap:5px;padding:4px 11px;border-radius:50px;font-size:.7rem;font-weight:700; }
.buy-badge.high   { background:#dcfce7;color:#15803d; }
.buy-badge.medium { background:#fff3e0;color:#ea6c00; }
.buy-badge.low    { background:#f3e8ff;color:#7c3aed; }

/* ── Pagination ────────────────────────────────────── */
.an-pag {
    display:flex; align-items:center; justify-content:space-between;
    padding:12px 20px; flex-wrap:wrap; gap:8px; border-top:1px solid #f4f5fb;
}
.an-pag .pag-info { font-size:.73rem; color:#9ca3af; }
.an-pag ul { display:flex; gap:4px; list-style:none; margin:0; padding:0; flex-wrap:wrap; }
.an-pag li a, .an-pag li span {
    display:inline-flex; align-items:center; justify-content:center;
    min-width:32px; height:32px; padding:0 7px; border-radius:9px;
    font-size:.75rem; font-weight:600; border:1.5px solid #eceef8;
    color:#9ca3af; background:#fff; text-decoration:none; transition:all .15s;
}
.an-pag li a:hover { background:#eceef8; color:#1a1f5e; }
.an-pag li.pag-active a { background:#e91e8c; color:#fff; border-color:#e91e8c; }
.an-pag li.pag-disabled span { color:#d1d5db; }
.an-pag li.pag-dots span { border:none; background:transparent; }

/* ── Advice chips ──────────────────────────────────── */
.advice-row { display:flex;gap:10px;flex-wrap:wrap;padding:16px 20px;border-top:1px solid #f4f5fb; }
.advice-chip {
    display:inline-flex;align-items:center;gap:7px;
    background:#f0f9ff;border:1.5px solid #bae6fd;border-radius:10px;
    padding:7px 13px;font-size:.78rem;color:#0369a1;font-weight:600;
    transition:transform .18s;
}
.advice-chip:hover { transform:scale(1.03); }

/* ── Forecast view toggle ──────────────────────────── */
.view-toggle { display:flex; gap:6px; }
.view-btn {
    padding:5px 14px; border-radius:50px; border:1.5px solid #eceef8;
    font-size:.75rem; font-weight:700; cursor:pointer; background:#fff; color:#9ca3af;
    transition:all .15s;
}
.view-btn.active { background:#1a1f5e; color:#fff; border-color:#1a1f5e; }

/* ── Empty state ───────────────────────────────────── */
.an-empty { padding:40px 20px; text-align:center; }
.an-empty i { font-size:2rem; color:#d1d5db; display:block; margin-bottom:8px; }
.an-empty p { font-size:.84rem; color:#9ca3af; margin:0; }
</style>

<div class="an-page">

<!-- ── Page title ───────────────────────────────── -->
<div class="d-flex align-items-center justify-content-between mb-3" style="flex-wrap:wrap;gap:12px;">
    <div>
        <h4 style="font-size:1.3rem;font-weight:800;color:#1a1f5e;margin:0;">
            <i class="bi bi-graph-up me-2" style="color:#e91e8c;"></i>Sales Analytics &amp; Predictions
        </h4>
        <div style="font-size:.78rem;color:#9ca3af;margin-top:3px;">
            Showing data for <strong style="color:#1a1f5e;"><?= date('d M Y', strtotime($an_from)) ?></strong>
            to <strong style="color:#1a1f5e;"><?= date('d M Y', strtotime($an_to)) ?></strong>
        </div>
    </div>
    <a href="balance_sheet.php" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:10px;border:1.5px solid #eceef8;font-size:.8rem;font-weight:700;color:#1a1f5e;text-decoration:none;background:#fff;">
        <i class="bi bi-arrow-left"></i> Balance Sheet
    </a>
</div>

<!-- ── Date range filter ────────────────────────── -->
<form method="get" class="an-filter-bar">
    <i class="bi bi-funnel-fill" style="color:#e91e8c;font-size:1rem;"></i>
    <label>From</label>
    <input type="date" name="an_from" value="<?= htmlspecialchars($an_from) ?>">
    <label>To</label>
    <input type="date" name="an_to" value="<?= htmlspecialchars($an_to) ?>">
    <?php if (isset($_GET['pred_page'])): ?>
        <input type="hidden" name="pred_page" value="<?= (int)$_GET['pred_page'] ?>">
    <?php endif; ?>
    <button type="submit" class="an-filter-btn go"><i class="bi bi-check2 me-1"></i>Apply</button>
    <a href="analytics.php" class="an-filter-btn rst"><i class="bi bi-x me-1"></i>Reset</a>
    <?php if ($an_from !== date('Y-m-01') || $an_to !== date('Y-m-d')): ?>
        <span class="an-filter-active"><i class="bi bi-circle-fill me-1" style="font-size:.5rem;"></i>Custom range active</span>
    <?php endif; ?>
</form>

<!-- ── Summary stat cards ───────────────────────── -->
<?php
    $period_rev  = array_sum($trend_rev);
    $period_prof = array_sum($trend_prof);
    $period_loss = array_sum($trend_loss);
?>
<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="sum-card">
            <div class="sum-icon blue"><i class="bi bi-trophy-fill"></i></div>
            <div>
                <div class="sum-lbl">Best Seller</div>
                <div class="sum-val" style="font-size:.9rem;"><?= htmlspecialchars($top_product) ?></div>
                <div class="sum-sub"><?= number_format($top_units_val) ?> units in period</div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="sum-card">
            <div class="sum-icon green"><i class="bi bi-graph-up-arrow"></i></div>
            <div>
                <div class="sum-lbl">Period Revenue</div>
                <div class="sum-val" style="font-size:.88rem;">UGX <?= number_format($period_rev) ?></div>
                <div class="sum-sub">Gross profit: UGX <?= number_format($period_prof) ?></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="sum-card">
            <div class="sum-icon orange"><i class="bi bi-exclamation-triangle-fill"></i></div>
            <div>
                <div class="sum-lbl">Outstanding Debt</div>
                <div class="sum-val" style="font-size:.88rem;">UGX <?= number_format($period_loss) ?></div>
                <div class="sum-sub">Unpaid balances in period</div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="sum-card">
            <div class="sum-icon purple"><i class="bi bi-rocket-takeoff-fill"></i></div>
            <div>
                <div class="sum-lbl">Top Forecast</div>
                <div class="sum-val" style="font-size:.88rem;"><?= htmlspecialchars($hottest_pred) ?></div>
                <div class="sum-sub">~<?= number_format($hottest_next,1) ?> units next month</div>
            </div>
        </div>
    </div>
</div>

<!-- ── Revenue · Profit · Losses trend ──────────── -->
<div class="an-card">
    <div class="an-card-header">
        <div>
            <h6><i class="bi bi-bar-chart-line me-2" style="color:#e91e8c;"></i>Revenue, Profit &amp; Losses</h6>
            <div style="font-size:.72rem;color:#9ca3af;margin-top:1px;">Daily breakdown for selected period</div>
        </div>
        <span class="an-badge pink">Selected Period</span>
    </div>
    <div class="chart-box" style="height:260px;">
        <canvas id="trendChart"></canvas>
    </div>
</div>

<!-- ── Top sellers + Slow movers ────────────────── -->
<div class="row g-4">
    <div class="col-xl-6">
        <div class="an-card" style="margin-bottom:0;">
            <div class="an-card-header">
                <h6><i class="bi bi-bar-chart-fill me-2" style="color:#1a1f5e;"></i>Top 10 Best-Selling Models</h6>
                <span class="an-badge blue">By Units</span>
            </div>
            <div class="chart-box" style="height:300px;">
                <canvas id="topChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="an-card" style="margin-bottom:0;">
            <div class="an-card-header">
                <h6><i class="bi bi-arrow-down-circle-fill me-2 text-danger"></i>Slowest Moving Models</h6>
                <span class="an-badge red">Fewest Sales</span>
            </div>
            <div class="chart-box" style="height:300px;">
                <canvas id="botChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- ── Brand velocity + Gadgets ─────────────────── -->
<div class="row g-4 mt-0">
    <div class="col-xl-5">
        <div class="an-card" style="margin-bottom:0;">
            <div class="an-card-header">
                <h6><i class="bi bi-pie-chart-fill me-2" style="color:#7c3aed;"></i>Brand Sales Velocity</h6>
                <span class="an-badge purple">Avg Units/Month</span>
            </div>
            <div class="chart-box d-flex align-items-center justify-content-center" style="height:280px;">
                <canvas id="velChart" style="max-height:260px;max-width:260px;"></canvas>
            </div>
        </div>
    </div>
    <div class="col-xl-7">
        <div class="an-card" style="margin-bottom:0;">
            <div class="an-card-header">
                <h6><i class="bi bi-headphones me-2 text-warning"></i>Top Gadgets / Accessories</h6>
                <span class="an-badge orange">Units Sold</span>
            </div>
            <div class="chart-box" style="height:280px;">
                <canvas id="gadChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- ── Demand Forecast & Prediction ─────────────── -->
<div class="an-card" style="margin-top:24px;">
    <div class="an-card-header">
        <div>
            <h6><i class="bi bi-rocket-takeoff-fill me-2 text-success"></i>Demand Forecast &amp; Stock Recommendation</h6>
            <div style="font-size:.72rem;color:#9ca3af;margin-top:2px;">
                Based on all-time sales history. Projection = avg/month × 1.10 (10% growth). Models with &lt; 2 sales excluded.
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="an-badge green">All-time history</span>
            <div class="view-toggle" id="forecastToggle">
                <button class="view-btn active" onclick="switchForecast('month',this)">Next Month</button>
                <button class="view-btn" onclick="switchForecast('week',this)">Next Week</button>
                <button class="view-btn" onclick="switchForecast('year',this)">Next Year</button>
            </div>
        </div>
    </div>

    <!-- Forecast chart — togglable by period -->
    <div class="chart-box" style="height:260px;">
        <canvas id="predChart"></canvas>
    </div>

    <!-- Forecast table (paginated) -->
    <div class="table-responsive">
        <table class="pred-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Model</th>
                    <th class="text-center">Total Sold</th>
                    <th class="text-center">Avg/Month</th>
                    <th class="text-center">Next Week</th>
                    <th class="text-center">Next Month</th>
                    <th class="text-center">Next Year</th>
                    <th class="text-end">Avg Sale Price</th>
                    <th class="text-end">Avg Cost</th>
                    <th class="text-end">Margin</th>
                    <th class="text-center">Advice</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($pred_data)): ?>
                <tr><td colspan="11">
                    <div class="an-empty"><i class="bi bi-inbox"></i><p>No models with enough data yet.</p></div>
                </td></tr>
            <?php else: ?>
            <?php foreach ($pred_data as $i => $p):
                $next = (float)$p['pred_next_month'];
                $margin = $p['avg_sale_price'] - $p['avg_buying_price'];
                if ($next >= 3)       { $badge = 'high';   $advice = 'Stock Up';        $icon = 'bi-arrow-up-circle-fill'; }
                elseif ($next >= 1.5) { $badge = 'medium'; $advice = 'Keep Stock';       $icon = 'bi-dash-circle-fill'; }
                else                  { $badge = 'low';    $advice = 'Monitor';          $icon = 'bi-arrow-down-circle-fill'; }
                $row_num = $pred_offset + $i + 1;
            ?>
            <tr>
                <td style="color:#9ca3af;"><?= $row_num ?></td>
                <td>
                    <div style="font-weight:700;color:#1a1f5e;"><?= htmlspecialchars($p['product']) ?></div>
                </td>
                <td class="text-center fw-semibold"><?= number_format($p['total_sold']) ?></td>
                <td class="text-center"><?= number_format($p['avg_per_month'],1) ?>/mo</td>
                <td class="text-center">
                    <span style="font-weight:700;color:#7c3aed;">~<?= number_format($p['pred_next_week'],1) ?></span>
                </td>
                <td class="text-center">
                    <span style="font-weight:800;color:#15803d;font-size:.9rem;">~<?= number_format($next,1) ?></span>
                </td>
                <td class="text-center">
                    <span style="font-weight:700;color:#1a1f5e;">~<?= number_format($p['pred_next_year'],0) ?></span>
                </td>
                <td class="text-end">UGX <?= number_format($p['avg_sale_price']) ?></td>
                <td class="text-end">UGX <?= number_format($p['avg_buying_price']) ?></td>
                <td class="text-end" style="font-weight:700;color:<?= $margin>0?'#15803d':'#e53935' ?>;">
                    UGX <?= number_format($margin) ?>
                </td>
                <td class="text-center">
                    <span class="buy-badge <?= $badge ?>">
                        <i class="bi <?= $icon ?>"></i> <?= $advice ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($pred_pages > 1):
        $pp_base = '?an_from='.urlencode($an_from).'&an_to='.urlencode($an_to).'&pred_page=';
        $pp_s = max(1,$pred_page-2); $pp_e = min($pred_pages,$pred_page+2);
    ?>
    <div class="an-pag">
        <span class="pag-info">
            Showing <?= number_format($pred_offset+1) ?>–<?= number_format(min($pred_offset+$pred_limit,$pred_total)) ?>
            of <?= number_format($pred_total) ?> models
        </span>
        <ul>
            <li class="<?= $pred_page<=1?'pag-disabled':'' ?>">
                <?= $pred_page<=1 ? '<span><i class="bi bi-chevron-left"></i></span>' : '<a href="'.$pp_base.($pred_page-1).'"><i class="bi bi-chevron-left"></i></a>' ?>
            </li>
            <?php if($pp_s>1): ?><li><a href="<?= $pp_base ?>1">1</a></li><?php if($pp_s>2): ?><li class="pag-dots"><span>…</span></li><?php endif; endif; ?>
            <?php for($pi=$pp_s;$pi<=$pp_e;$pi++): ?>
                <li class="<?= $pi===$pred_page?'pag-active':'' ?>"><a href="<?= $pp_base.$pi ?>"><?= $pi ?></a></li>
            <?php endfor; ?>
            <?php if($pp_e<$pred_pages): ?><?php if($pp_e<$pred_pages-1): ?><li class="pag-dots"><span>…</span></li><?php endif; ?><li><a href="<?= $pp_base.$pred_pages ?>"><?= $pred_pages ?></a></li><?php endif; ?>
            <li class="<?= $pred_page>=$pred_pages?'pag-disabled':'' ?>">
                <?= $pred_page>=$pred_pages ? '<span><i class="bi bi-chevron-right"></i></span>' : '<a href="'.$pp_base.($pred_page+1).'"><i class="bi bi-chevron-right"></i></a>' ?>
            </li>
        </ul>
    </div>
    <?php endif; ?>

    <!-- Buy recommendations -->
    <?php $buy_now = array_filter($pred_chart_data, fn($p) => (float)$p['pred_next_month'] >= 3); ?>
    <?php if (!empty($buy_now)): ?>
    <div style="padding:14px 20px 6px;border-top:1px solid #f4f5fb;">
        <div style="font-size:.78rem;font-weight:700;color:#374151;margin-bottom:8px;">
            <i class="bi bi-lightbulb-fill text-warning me-1"></i>
            Buy before next month — high demand models:
        </div>
        <div class="advice-row" style="padding:0;border:none;">
        <?php foreach ($buy_now as $p): ?>
            <span class="advice-chip">
                <i class="bi bi-bag-check-fill"></i>
                <?= htmlspecialchars($p['product']) ?>
                <span style="background:#0ea5e9;color:#fff;border-radius:9px;padding:1px 7px;font-size:.68rem;">
                    ~<?= number_format((float)$p['pred_next_month'],1) ?>/mo
                </span>
            </span>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <div style="height:14px;"></div>
</div>

</div><!-- /an-page -->

<!-- ════════════════════════ CHARTS ════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const ugx  = v => 'UGX ' + Number(v).toLocaleString('en-US',{maximumFractionDigits:0});
const abbr = v => v>=1e6?(v/1e6).toFixed(1)+'M':v>=1e3?(v/1e3).toFixed(0)+'K':v;

const shadow = {
    id:'shadow',
    beforeDatasetsDraw(c){ c.ctx.save(); c.ctx.shadowColor='rgba(0,0,0,0.12)'; c.ctx.shadowBlur=8; c.ctx.shadowOffsetY=4; },
    afterDatasetsDraw(c){ c.ctx.restore(); }
};

const TT = { backgroundColor:'rgba(17,24,39,0.93)', padding:12, cornerRadius:10, titleFont:{size:12}, bodyFont:{size:11} };

const PAL = [
    'rgba(26,31,94,.82)','rgba(233,30,140,.82)','rgba(249,115,22,.82)',
    'rgba(168,85,247,.82)','rgba(14,165,233,.82)','rgba(234,179,8,.82)',
    'rgba(16,185,129,.82)','rgba(239,68,68,.82)','rgba(99,102,241,.82)',
    'rgba(236,72,153,.82)'
];

/* ── Revenue / Profit / Losses trend ─────────────── */
new Chart(document.getElementById('trendChart'),{
    type:'line', plugins:[shadow],
    data:{
        labels: <?= $trend_labels_j ?>,
        datasets:[
            {
                label:'Revenue',
                data:<?= $trend_rev_j ?>,
                borderColor:'#e91e8c', backgroundColor:'rgba(233,30,140,0.08)',
                fill:true, tension:0.4, pointRadius:3, pointHoverRadius:7,
                pointBackgroundColor:'#e91e8c'
            },
            {
                label:'Gross Profit',
                data:<?= $trend_prof_j ?>,
                borderColor:'#1a1f5e', backgroundColor:'rgba(26,31,94,0.07)',
                fill:true, tension:0.4, pointRadius:3, pointHoverRadius:7,
                pointBackgroundColor:'#1a1f5e'
            },
            {
                label:'Outstanding Debt',
                data:<?= $trend_loss_j ?>,
                borderColor:'#f59e0b', backgroundColor:'rgba(245,158,11,0.07)',
                fill:true, tension:0.4, pointRadius:3, pointHoverRadius:7,
                pointBackgroundColor:'#f59e0b', borderDash:[5,4]
            }
        ]
    },
    options:{
        responsive:true, maintainAspectRatio:false,
        interaction:{mode:'index',intersect:false},
        animation:{duration:800,easing:'easeOutQuart'},
        plugins:{
            legend:{position:'top',labels:{usePointStyle:true,padding:16,font:{size:11}}},
            tooltip:{...TT, callbacks:{label:c=>'  '+c.dataset.label+': '+ugx(c.parsed.y)}}
        },
        scales:{
            x:{grid:{display:false},ticks:{color:'#9ca3af',font:{size:9},maxRotation:45}},
            y:{grid:{color:'rgba(0,0,0,0.04)'},ticks:{color:'#9ca3af',font:{size:9},callback:abbr},beginAtZero:true}
        }
    }
});

/* ── TOP 10 horizontal bar ───────────────────────── */
new Chart(document.getElementById('topChart'),{
    type:'bar', plugins:[shadow],
    data:{
        labels:<?= $top_labels ?>,
        datasets:[{
            label:'Units Sold', data:<?= $top_units_j ?>,
            backgroundColor:PAL, borderRadius:8, borderSkipped:false
        }]
    },
    options:{
        indexAxis:'y', responsive:true, maintainAspectRatio:false,
        animation:{duration:800},
        plugins:{legend:{display:false}, tooltip:{...TT,callbacks:{label:c=>'  Units: '+c.parsed.x}}},
        scales:{
            x:{grid:{color:'rgba(0,0,0,0.04)'},ticks:{color:'#9ca3af',font:{size:9}}},
            y:{grid:{display:false},ticks:{color:'#374151',font:{size:9,weight:'600'}}}
        }
    }
});

/* ── BOTTOM 10 slow movers ───────────────────────── */
new Chart(document.getElementById('botChart'),{
    type:'bar', plugins:[shadow],
    data:{
        labels:<?= $bot_labels_j ?>,
        datasets:[{
            label:'Units Sold', data:<?= $bot_units_j ?>,
            backgroundColor:'rgba(233,30,140,0.75)', borderRadius:8, borderSkipped:false
        }]
    },
    options:{
        indexAxis:'y', responsive:true, maintainAspectRatio:false,
        animation:{duration:800},
        plugins:{legend:{display:false}, tooltip:{...TT,callbacks:{label:c=>'  Units: '+c.parsed.x}}},
        scales:{
            x:{grid:{color:'rgba(0,0,0,0.04)'},ticks:{color:'#9ca3af',font:{size:9}}},
            y:{grid:{display:false},ticks:{color:'#374151',font:{size:9,weight:'600'}}}
        }
    }
});

/* ── Brand velocity donut ────────────────────────── */
new Chart(document.getElementById('velChart'),{
    type:'doughnut', plugins:[shadow],
    data:{
        labels:<?= $vel_brands_j ?>,
        datasets:[{ data:<?= $vel_avgs_j ?>, backgroundColor:PAL, borderWidth:3, borderColor:'#fff', hoverOffset:14 }]
    },
    options:{
        responsive:true, maintainAspectRatio:false, cutout:'60%',
        animation:{animateRotate:true,duration:900},
        plugins:{
            legend:{position:'bottom',labels:{usePointStyle:true,padding:10,font:{size:10}}},
            tooltip:{...TT,callbacks:{label:c=>'  '+c.label+': '+c.parsed+' units/mo'}}
        }
    }
});

/* ── Gadgets horizontal bar ──────────────────────── */
new Chart(document.getElementById('gadChart'),{
    type:'bar', plugins:[shadow],
    data:{
        labels:<?= $gad_labels_j ?>,
        datasets:[{
            label:'Units Sold', data:<?= $gad_units_j ?>,
            backgroundColor:'rgba(249,115,22,0.8)', borderRadius:7, borderSkipped:false
        }]
    },
    options:{
        indexAxis:'y', responsive:true, maintainAspectRatio:false,
        animation:{duration:800},
        plugins:{legend:{display:false}, tooltip:{...TT,callbacks:{label:c=>'  Units: '+c.parsed.x}}},
        scales:{
            x:{grid:{color:'rgba(0,0,0,0.04)'},ticks:{color:'#9ca3af',font:{size:9}}},
            y:{grid:{display:false},ticks:{color:'#374151',font:{size:9,weight:'600'}}}
        }
    }
});

/* ── Demand Forecast chart — week / month / year toggle ── */
const forecastData = {
    labels:  <?= $pred_chart_labels_j ?>,
    avgs:    <?= $pred_chart_avgs_j ?>,
    months:  <?= $pred_chart_nexts_j ?>,
    weeks:   <?= $pred_chart_weeks_j ?>,
    years:   <?= $pred_chart_years_j ?>
};

const predCtx = document.getElementById('predChart').getContext('2d');
const g1 = predCtx.createLinearGradient(0,0,0,220);
g1.addColorStop(0,'rgba(26,31,94,0.85)'); g1.addColorStop(1,'rgba(26,31,94,0.3)');
const g2 = predCtx.createLinearGradient(0,0,0,220);
g2.addColorStop(0,'rgba(233,30,140,0.85)'); g2.addColorStop(1,'rgba(233,30,140,0.3)');

const predChart = new Chart(predCtx,{
    type:'bar', plugins:[shadow],
    data:{
        labels: forecastData.labels,
        datasets:[
            { label:'Avg/Month (Historical)', data:forecastData.avgs,   backgroundColor:g1, borderRadius:7, borderSkipped:false },
            { label:'Projected Next Month',   data:forecastData.months, backgroundColor:g2, borderRadius:7, borderSkipped:false }
        ]
    },
    options:{
        responsive:true, maintainAspectRatio:false,
        interaction:{mode:'index',intersect:false},
        animation:{duration:700,easing:'easeOutQuart'},
        plugins:{
            legend:{position:'top',labels:{usePointStyle:true,padding:14,font:{size:11}}},
            tooltip:{...TT,callbacks:{label:c=>'  '+c.dataset.label+': ~'+c.parsed.y.toFixed(1)+' units'}}
        },
        scales:{
            x:{grid:{display:false},ticks:{color:'#374151',font:{size:9,weight:'600'},maxRotation:45}},
            y:{grid:{color:'rgba(0,0,0,0.04)'},ticks:{color:'#9ca3af',font:{size:9}},beginAtZero:true}
        }
    }
});

function switchForecast(period, btn) {
    // Toggle active button
    document.querySelectorAll('.view-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');

    let projData, projLabel;
    if (period === 'week')  { projData = forecastData.weeks;  projLabel = 'Projected Next Week'; }
    else if (period === 'year') { projData = forecastData.years;  projLabel = 'Projected Next Year'; }
    else                    { projData = forecastData.months; projLabel = 'Projected Next Month'; }

    predChart.data.datasets[1].data  = projData;
    predChart.data.datasets[1].label = projLabel;
    predChart.update();
}
</script>

<?php require '../includes/footer.php'; ?>
