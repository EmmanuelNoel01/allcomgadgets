<?php
session_start();
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Debt Approval";

$limit  = 10;
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

if (isset($_POST['approve_debt'])) {
    $sale_id    = $_POST['sale_id'];
    $sale_query = $conn->query("SELECT amount_paid, balance_due FROM sales WHERE id = $sale_id");
    $sale_data  = $sale_query->fetch_assoc();
    if ($sale_data) {
        $new_amount_paid = $sale_data['amount_paid'] + $sale_data['balance_due'];
        $conn->query("UPDATE sales SET amount_paid = $new_amount_paid, balance_due = 0, approval_status = 'Approved' WHERE id = $sale_id");
        $_SESSION['notification'] = "Debt clearance approved successfully.";
    }
    header("Location: ".$_SERVER['PHP_SELF']."?page=$page"); exit;
}

// Fixed: proper COUNT query instead of num_rows
$total_count = (int)$conn->query("SELECT COUNT(*) FROM sales WHERE approval_status = 'Pending' AND balance_due > 0")->fetch_row()[0];
$total_pages = max(1, (int)ceil($total_count / $limit));
$page        = min($page, $total_pages);
$offset      = ($page - 1) * $limit;

$pending_requests = $conn->query("
    SELECT * FROM sales
    WHERE approval_status = 'Pending' AND balance_due > 0
    ORDER BY sale_date DESC
    LIMIT $limit OFFSET $offset
");

require '../includes/header.php';
?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-check-circle me-2"></i>Debt Approval</div>
    <div class="sf-page-sub">Review and approve pending sales debt clearance requests</div>

    <?php if (isset($_SESSION['notification'])): ?>
        <div class="sf-flash sf-flash-ok">
            <i class="bi bi-check-circle-fill"></i>
            <?= htmlspecialchars($_SESSION['notification']); unset($_SESSION['notification']); ?>
        </div>
    <?php endif; ?>

    <!-- Hero -->
    <div class="sf-hero" style="margin-bottom:20px;">
        <div class="sf-hero-stat">
            <div class="h-val"><?= number_format($total_count) ?></div>
            <div class="h-lbl">Pending Requests</div>
        </div>
        <div class="sf-hero-divider"></div>
        <div class="sf-hero-stat">
            <?php $tot = (float)$conn->query("SELECT IFNULL(SUM(balance_due),0) FROM sales WHERE approval_status='Pending' AND balance_due>0")->fetch_row()[0]; ?>
            <div class="h-val">UGX <?= number_format($tot) ?></div>
            <div class="h-lbl">Total Amount Pending</div>
        </div>
    </div>

    <div class="sf-card">
        <div class="sf-card-header">
            <h6><i class="bi bi-hourglass-split"></i> Pending Debt Clearance Requests</h6>
            <span style="font-size:.73rem;color:#9ca3af;"><?= number_format($total_count) ?> pending</span>
        </div>

        <div class="sf-table-wrap">
            <table class="sf-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th class="text-end">Amount Due</th>
                        <th>Requested On</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$pending_requests || $pending_requests->num_rows === 0): ?>
                    <tr><td colspan="5">
                        <div class="sf-empty">
                            <i class="bi bi-check-circle" style="color:#10b981;"></i>
                            <p>No pending debt clearance requests.</p>
                        </div>
                    </td></tr>
                <?php else: while ($req = $pending_requests->fetch_assoc()): ?>
                    <tr>
                        <td style="color:#9ca3af;">#<?= $req['id'] ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($req['customer_name']) ?></td>
                        <td class="text-end sf-neg fw-bold">UGX <?= number_format($req['balance_due']) ?></td>
                        <td style="color:#9ca3af;font-size:.75rem;white-space:nowrap;">
                            <?= date('d M Y', strtotime($req['sale_date'])) ?>
                        </td>
                        <td class="text-center">
                            <form method="post" onsubmit="return confirm('Approve this debt clearance?')">
                                <input type="hidden" name="sale_id" value="<?= $req['id'] ?>">
                                <button type="submit" name="approve_debt" class="sf-btn sf-btn-success sf-btn-sm">
                                    <i class="bi bi-check-lg"></i> Approve
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1):
            $pb = '?page=';
            $s  = max(1, $page - 2);
            $e  = min($total_pages, $page + 2);
        ?>
        <div class="sf-pag">
            <span class="sf-pag-info">
                Page <?= $page ?> of <?= $total_pages ?>
                (<?= number_format($total_count) ?> records)
            </span>
            <ul>
                <li class="<?= $page<=1?'pg-disabled':'' ?>">
                    <?= $page<=1
                        ? '<span><i class="bi bi-chevron-left"></i></span>'
                        : '<a href="'.$pb.($page-1).'"><i class="bi bi-chevron-left"></i></a>' ?>
                </li>
                <?php if ($s > 1): ?>
                    <li><a href="<?= $pb ?>1">1</a></li>
                    <?php if ($s > 2): ?><li class="pg-dots"><span>...</span></li><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $s; $i <= $e; $i++): ?>
                    <li class="<?= $i===$page?'pg-active':'' ?>">
                        <a href="<?= $pb.$i ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
                <?php if ($e < $total_pages): ?>
                    <?php if ($e < $total_pages - 1): ?><li class="pg-dots"><span>...</span></li><?php endif; ?>
                    <li><a href="<?= $pb.$total_pages ?>"><?= $total_pages ?></a></li>
                <?php endif; ?>
                <li class="<?= $page>=$total_pages?'pg-disabled':'' ?>">
                    <?= $page>=$total_pages
                        ? '<span><i class="bi bi-chevron-right"></i></span>'
                        : '<a href="'.$pb.($page+1).'"><i class="bi bi-chevron-right"></i></a>' ?>
                </li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
