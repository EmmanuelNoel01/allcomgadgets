<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Staff Dashboard";

$user_id = $_SESSION['user_id'];

// Shop-wide today stats
$today_sales = $conn->query("
    SELECT COUNT(*) as count, IFNULL(SUM(sale_price),0) as total, IFNULL(SUM(amount_paid),0) as paid
    FROM sales
    WHERE DATE(sale_date) = CURDATE()
")->fetch_assoc();

// My monthly performance
$my_monthly = $conn->query("
    SELECT COUNT(*) as count, IFNULL(SUM(sale_price),0) as total
    FROM sales
    WHERE sold_by = $user_id AND MONTH(sale_date) = MONTH(CURRENT_DATE())
")->fetch_assoc();

// My today's sales with pagination
$limit  = 10;
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$total_my = (int)$conn->query("
    SELECT COUNT(*) FROM sales
    WHERE DATE(sale_date) = CURDATE() AND sold_by = $user_id
")->fetch_row()[0];
$total_pages = max(1, (int)ceil($total_my / $limit));
$page = min($page, $total_pages);
$offset = ($page - 1) * $limit;

$my_today_sales_stmt = $conn->prepare("
    SELECT s.id, s.sale_date, s.customer_name, s.sale_price, s.amount_paid, s.balance_due,
           CASE
               WHEN s.phone_id  IS NOT NULL THEN CONCAT(p.brand, ' ', p.model)
               WHEN s.gadget_id IS NOT NULL THEN g.name
               ELSE 'Unknown Product'
           END AS product_name,
           COALESCE(u.name, 'Unknown') AS sold_by_name
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    LEFT JOIN users   u ON s.sold_by   = u.id
    WHERE DATE(s.sale_date) = CURDATE() AND s.sold_by = ?
    ORDER BY s.sale_date DESC
    LIMIT ? OFFSET ?
");
$my_today_sales_stmt->bind_param("iii", $user_id, $limit, $offset);
$my_today_sales_stmt->execute();
$my_today_sales = $my_today_sales_stmt->get_result();

// Recent 8 sales by this staff member (for transaction list)
$recent_mine = $conn->query("
    SELECT s.sale_date, s.customer_name, s.sale_price, s.amount_paid,
           CASE
               WHEN s.phone_id  IS NOT NULL THEN CONCAT(p.brand,' ',p.model)
               WHEN s.gadget_id IS NOT NULL THEN g.name
               ELSE 'Unknown'
           END AS product_name
    FROM sales s
    LEFT JOIN phones  p ON s.phone_id  = p.id
    LEFT JOIN gadgets g ON s.gadget_id = g.id
    WHERE s.sold_by = $user_id
    ORDER BY s.sale_date DESC LIMIT 8
");

require '../includes/header.php';
?>

<style>
/* ═══════════════════════════════════════════════════════
   STAFF DASHBOARD — Reference design
   Clean white cards · light grey bg · rounded corners
═══════════════════════════════════════════════════════ */

.db-page { background:#f4f5fb; padding:28px; min-height:100%; }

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
    display:grid;
    grid-template-columns:repeat(auto-fit, minmax(160px,1fr));
    gap:16px; margin-bottom:24px;
}
.db-stat-card {
    background:#fff; border-radius:20px; padding:20px 20px 18px;
    box-shadow:0 2px 14px rgba(26,31,94,.07);
    display:flex; align-items:flex-start; gap:14px;
    text-decoration:none; color:inherit;
    transition:transform .18s, box-shadow .18s;
}
.db-stat-card:hover { transform:translateY(-3px); box-shadow:0 8px 24px rgba(26,31,94,.12); }
.db-stat-icon {
    width:46px; height:46px; border-radius:14px; flex-shrink:0;
    display:flex; align-items:center; justify-content:center; font-size:1.2rem;
}
.dsi-navy   { background:#eceef8; color:#1a1f5e; }
.dsi-pink   { background:#fce4f1; color:#e91e8c; }
.dsi-green  { background:#dcfce7; color:#15803d; }
.dsi-orange { background:#fff3e0; color:#ea6c00; }
.dsi-purple { background:#f3e8ff; color:#7c3aed; }
.dsi-teal   { background:#e0f2fe; color:#0369a1; }
.db-stat-body .sc-lbl { font-size:.68rem; font-weight:700; color:#9ca3af; text-transform:uppercase; letter-spacing:.5px; }
.db-stat-body .sc-val { font-size:1.4rem; font-weight:900; color:#1a1f5e; line-height:1.1; margin-top:2px; }
.db-stat-body .sc-sub { font-size:.68rem; color:#9ca3af; margin-top:3px; }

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

/* ── Donut statistic card ──────────────────────────── */
.db-donut-wrap {
    position:relative; width:150px; height:150px;
    margin:0 auto 12px;
}
.db-donut-center {
    position:absolute; inset:0;
    display:flex; flex-direction:column; align-items:center; justify-content:center;
}
.db-donut-center .dc-lbl { font-size:.65rem; color:#9ca3af; font-weight:600; text-transform:uppercase; }
.db-donut-center .dc-val { font-size:1.25rem; font-weight:900; color:#1a1f5e; line-height:1.1; }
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
.db-badge {
    display:inline-flex; align-items:center; gap:5px;
    padding:4px 11px; border-radius:50px; font-size:.7rem; font-weight:700;
}
.dbb-success { background:#dcfce7; color:#15803d; }
.dbb-warn    { background:#fff3e0; color:#ea6c00; }
.dbb-pink    { background:#fce4f1; color:#e91e8c; }
.dbb-info    { background:#e0f2fe; color:#0369a1; }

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

/* ── Pagination ────────────────────────────────────── */
.db-pag {
    display:flex; align-items:center; justify-content:space-between;
    padding:12px 20px; flex-wrap:wrap; gap:8px; border-top:1px solid #f4f5fb;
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
.db-pag li.pg-active a { background:#e91e8c; color:#fff; border-color:#e91e8c; }
.db-pag li.pg-disabled span { color:#d1d5db; }
.db-pag li.pg-dots span { border:none; background:transparent; }

/* ── Empty state ───────────────────────────────────── */
.db-empty { padding:40px 20px; text-align:center; }
.db-empty i { font-size:2.4rem; display:block; margin-bottom:8px; color:#d1d5db; }
.db-empty p { font-size:.84rem; color:#9ca3af; margin:0; }

/* ── Responsive ────────────────────────────────────── */
@media(max-width:768px) {
    .db-page { padding:16px; }
    .db-stats-row { grid-template-columns:repeat(2,1fr); }
    .db-stat-body .sc-val { font-size:1.1rem; }
}
</style>

<?php
/* Donut data: my today vs shop today */
$my_today_count  = (int)$conn->query("SELECT COUNT(*) FROM sales WHERE DATE(sale_date)=CURDATE() AND sold_by=$user_id")->fetch_row()[0];
$shop_today_count = (int)($today_sales['count'] ?? 1);
$my_pct = $shop_today_count > 0 ? round($my_today_count / $shop_today_count * 100) : 0;
$my_pct_rest = max(0, 100 - $my_pct);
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
            <?= strtoupper(substr($_SESSION['name'] ?? 'S', 0, 1)) ?>
        </div>
        <div class="db-greeting-text">
            <div class="gt-title"><?= $tod ?> <?= $tod_emoji ?> <?= htmlspecialchars($_SESSION['name'] ?? 'Staff') ?></div>
            <div class="gt-sub">ALLCOM GADGETS &nbsp;·&nbsp; <?= date('l, d M Y') ?> &nbsp;·&nbsp; <span id="liveClock" style="color:#e91e8c;font-weight:700;"></span></div>
        </div>
    </div>
</div>

<!-- ── Stat cards ────────────────────────────────── -->
<div class="db-stats-row">

    <div class="db-stat-card">
        <div class="db-stat-icon dsi-pink"><i class="bi bi-cash-stack"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Shop Sales Today</div>
            <div class="sc-val"><?= number_format($today_sales['count'] ?? 0) ?></div>
            <div class="sc-sub">transactions</div>
        </div>
    </div>

    <div class="db-stat-card">
        <div class="db-stat-icon dsi-navy"><i class="bi bi-graph-up-arrow"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">Today's Revenue</div>
            <div class="sc-val" style="font-size:1rem;">UGX <?= number_format($today_sales['total'] ?? 0) ?></div>
            <div class="sc-sub">all staff</div>
        </div>
    </div>

    <div class="db-stat-card">
        <div class="db-stat-icon dsi-green"><i class="bi bi-person-check"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">My Monthly Sales</div>
            <div class="sc-val" style="font-size:1rem;">UGX <?= number_format($my_monthly['total'] ?? 0) ?></div>
            <div class="sc-sub"><?= date('M Y') ?></div>
        </div>
    </div>

    <div class="db-stat-card">
        <div class="db-stat-icon dsi-orange"><i class="bi bi-trophy"></i></div>
        <div class="db-stat-body">
            <div class="sc-lbl">My Sales Today</div>
            <div class="sc-val"><?= number_format($my_today_count) ?></div>
            <div class="sc-sub">personal count</div>
        </div>
    </div>

</div>

<!-- ── Main two-column ───────────────────────────── -->
<div class="db-main">

    <!-- LEFT: My Sales Today table -->
    <div class="db-card">
        <div class="db-card-header">
            <div>
                <h6><i class="bi bi-calendar-check me-2" style="color:#e91e8c;"></i>My Sales Today</h6>
                <div class="dch-sub"><?= date('d M Y') ?></div>
            </div>
            <span style="font-size:.72rem;color:#9ca3af;background:#f4f5fb;padding:4px 12px;border-radius:50px;">
                <?= number_format($total_my) ?> records
            </span>
        </div>
        <div class="table-responsive">
            <table class="db-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Customer</th>
                        <th class="text-end">Sale Price</th>
                        <th class="text-end">Amount Paid</th>
                        <th class="text-end">Balance Due</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($my_today_sales->num_rows === 0): ?>
                    <tr><td colspan="6">
                        <div class="db-empty">
                            <i class="bi bi-inbox"></i>
                            <p>No sales recorded today.</p>
                        </div>
                    </td></tr>
                <?php else: while ($row = $my_today_sales->fetch_assoc()): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars($row['product_name']) ?></td>
                        <td><?= htmlspecialchars($row['customer_name']) ?></td>
                        <td class="text-end">UGX <?= number_format($row['sale_price']) ?></td>
                        <td class="text-end" style="color:#15803d;font-weight:700;">UGX <?= number_format($row['amount_paid']) ?></td>
                        <td class="text-end" style="font-weight:700;color:<?= $row['balance_due'] > 0 ? '#dc2626' : '#15803d' ?>;">
                            UGX <?= number_format($row['balance_due']) ?>
                        </td>
                        <td style="color:#9ca3af;font-size:.75rem;"><?= date('H:i', strtotime($row['sale_date'])) ?></td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1):
            $pb = '?page=';
            $s = max(1, $page-2); $e = min($total_pages, $page+2);
        ?>
        <div class="db-pag">
            <span class="pag-info">
                Showing <?= number_format(($page-1)*$limit+1) ?> – <?= number_format(min($page*$limit,$total_my)) ?> of <?= number_format($total_my) ?>
            </span>
            <ul>
                <li class="<?= $page<=1?'pg-disabled':'' ?>"><?= $page<=1?'<span><i class="bi bi-chevron-left"></i></span>':'<a href="'.$pb.($page-1).'"><i class="bi bi-chevron-left"></i></a>' ?></li>
                <?php if($s>1): ?><li><a href="<?= $pb ?>1">1</a></li><?php if($s>2): ?><li class="pg-dots"><span>…</span></li><?php endif; endif; ?>
                <?php for($i=$s;$i<=$e;$i++): ?><li class="<?= $i===$page?'pg-active':'' ?>"><a href="<?= $pb.$i ?>"><?= $i ?></a></li><?php endfor; ?>
                <?php if($e<$total_pages): ?><?php if($e<$total_pages-1): ?><li class="pg-dots"><span>…</span></li><?php endif; ?><li><a href="<?= $pb.$total_pages ?>"><?= $total_pages ?></a></li><?php endif; ?>
                <li class="<?= $page>=$total_pages?'pg-disabled':'' ?>"><?= $page>=$total_pages?'<span><i class="bi bi-chevron-right"></i></span>':'<a href="'.$pb.($page+1).'"><i class="bi bi-chevron-right"></i></a>' ?></li>
            </ul>
        </div>
        <?php endif; ?>
    </div>

    <!-- RIGHT column -->
    <div style="display:flex;flex-direction:column;gap:20px;">

        <!-- Donut — my contribution to today's sales -->
        <div class="db-card" style="padding:22px 18px 10px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                <span style="font-size:.93rem;font-weight:800;color:#1a1f5e;">My Contribution</span>
                <span style="font-size:.72rem;color:#9ca3af;background:#f4f5fb;padding:4px 12px;border-radius:50px;">Today</span>
            </div>
            <div class="db-donut-wrap">
                <canvas id="myDonut" width="150" height="150"></canvas>
                <div class="db-donut-center">
                    <span class="dc-lbl">My share</span>
                    <span class="dc-val"><?= $my_pct ?>%</span>
                </div>
            </div>
            <div class="db-donut-legend">
                <div class="dl-item"><div class="dl-dot" style="background:#e91e8c;"></div>Mine (<?= $my_today_count ?>)</div>
                <div class="dl-item"><div class="dl-dot" style="background:#1a1f5e;"></div>Others</div>
            </div>
        </div>

        <!-- Recent transactions by this staff -->
        <div class="db-card">
            <div class="db-card-header">
                <div>
                    <h6>Recent Sales</h6>
                    <div class="dch-sub">My latest transactions</div>
                </div>
            </div>
            <?php
            $av_colors = ['txn-av-navy','txn-av-pink','txn-av-green','txn-av-orange','txn-av-purple'];
            $av_i = 0;
            if ($recent_mine && $recent_mine->num_rows > 0):
                while ($tx = $recent_mine->fetch_assoc()):
                    $initials = strtoupper(substr($tx['product_name'],0,2));
                    $avClass  = $av_colors[$av_i % count($av_colors)];
                    $av_i++;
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
            <?php if ($av_i < $recent_mine->num_rows): ?><div class="txn-sep"></div><?php endif; ?>
            <?php endwhile;
            else: ?>
            <div class="db-empty" style="padding:30px 20px;">
                <i class="bi bi-inbox"></i>
                <p>No sales yet.</p>
            </div>
            <?php endif; ?>
        </div>

    </div>

</div><!-- /db-main -->
</div><!-- /db-page -->

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('myDonut'), {
    type: 'doughnut',
    data: {
        datasets: [{
            data: [<?= $my_pct ?>, <?= $my_pct_rest ?>],
            backgroundColor: ['#e91e8c', '#1a1f5e'],
            borderWidth: 4,
            borderColor: '#fff',
            hoverOffset: 0,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '72%',
        animation: { duration: 900, easing: 'easeOutQuart' },
        plugins: { legend: { display: false }, tooltip: { enabled: false } }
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
        const s   = String(now.getSeconds()).padStart(2,'0');
        el.textContent = h + ':' + m + ':' + s;
    }
    setTimeout(tick, 1000);
})();
</script>

<?php require '../includes/footer.php'; ?>
