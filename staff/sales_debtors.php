<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Sales Debtors";

// Clear debt — sets Pending for admin approval
if (isset($_POST['clear_debt'])) {
    $swap_id = (int)$_POST['swap_id'];
    $q = $conn->prepare("SELECT amount_paid, balance_due FROM swaps WHERE id = ?");
    $q->bind_param("i", $swap_id); $q->execute();
    $data = $q->get_result()->fetch_assoc();
    if ($data) {
        $new_paid = $data['amount_paid'] + $data['balance_due'];
        $upd = $conn->prepare("UPDATE swaps SET amount_paid = ?, balance_due = 0, approval_status = 'Pending' WHERE id = ?");
        $upd->bind_param("di", $new_paid, $swap_id);
        $upd->execute();
        $_SESSION['notification'] = "Debt clearance submitted for admin approval.";
    }
    header("Location: ".$_SERVER['PHP_SELF']); exit;
}

// Pagination
$limit  = 15;
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$total       = (int)$conn->query("SELECT COUNT(*) FROM swaps WHERE balance_due > 0")->fetch_row()[0];
$total_pages = max(1, (int)ceil($total / $limit));
$page  = min($page, $total_pages);
$offset= ($page - 1) * $limit;

$swaps = $conn->query("
    SELECT s.*, u.name AS staff_name
    FROM swaps s
    LEFT JOIN users u ON s.swapped_by = u.id
    WHERE s.balance_due > 0
    ORDER BY s.swap_date DESC
    LIMIT $limit OFFSET $offset
");

require '../includes/header.php';
?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-exclamation-triangle me-2"></i>Sales Debtors</div>
    <div class="sf-page-sub">Outstanding swap balances pending payment</div>

    <?php if (isset($_SESSION['notification'])): ?>
        <div class="sf-flash sf-flash-ok"><i class="bi bi-check-circle-fill"></i><?= htmlspecialchars($_SESSION['notification']); unset($_SESSION['notification']); ?></div>
    <?php endif; ?>

    <!-- Hero summary -->
    <div class="sf-hero" style="margin-bottom:20px;">
        <div class="sf-hero-stat">
            <div class="h-val"><?= number_format($total) ?></div>
            <div class="h-lbl">Outstanding Balances</div>
        </div>
        <?php
        $tot_bal = (float)$conn->query("SELECT IFNULL(SUM(balance_due),0) FROM swaps WHERE balance_due > 0")->fetch_row()[0];
        ?>
        <div class="sf-hero-divider"></div>
        <div class="sf-hero-stat">
            <div class="h-val">UGX <?= number_format($tot_bal) ?></div>
            <div class="h-lbl">Total Balance Due</div>
        </div>
    </div>

    <div class="sf-card">
        <div class="sf-card-header">
            <h6><i class="bi bi-table"></i> Outstanding Swap Balances</h6>
            <span style="font-size:.73rem;color:#9ca3af;"><?= number_format($total) ?> record<?= $total !== 1 ? 's' : '' ?></span>
        </div>
        <div class="sf-table-wrap">
            <table class="sf-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Old Phone</th>
                        <th class="text-end">Valued</th>
                        <th>New Phone</th>
                        <th class="text-end">Selling Price</th>
                        <th class="text-end">Top-Up</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance Due</th>
                        <th>Date</th>
                        <th>By</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($swaps->num_rows === 0): ?>
                    <tr><td colspan="11">
                        <div class="sf-empty"><i class="bi bi-check-circle" style="color:#10b981;"></i><p>No outstanding balances.</p></div>
                    </td></tr>
                <?php else: while ($row = $swaps->fetch_assoc()):
                    $topup = max(0, $row['selling_price'] - $row['valued_amount']);
                ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars($row['recipient_name']) ?></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars($row['old_phone_brand'].' '.$row['old_phone_model']) ?></div>
                            <div style="font-family:monospace;font-size:.7rem;color:#9ca3af;"><?= htmlspecialchars($row['old_phone_serial']) ?></div>
                            <div style="font-size:.7rem;color:#9ca3af;"><?= htmlspecialchars($row['old_phone_storage'] ?? '') ?> <?= htmlspecialchars($row['old_phone_color'] ?? '') ?></div>
                        </td>
                        <td class="text-end">UGX <?= number_format($row['valued_amount']) ?></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars($row['new_phone_brand_model']) ?></div>
                            <div style="font-family:monospace;font-size:.7rem;color:#9ca3af;"><?= htmlspecialchars($row['new_phone_serial']) ?></div>
                        </td>
                        <td class="text-end">UGX <?= number_format($row['selling_price']) ?></td>
                        <td class="text-end">UGX <?= number_format($topup) ?></td>
                        <td class="text-end sf-pos">UGX <?= number_format($row['amount_paid']) ?></td>
                        <td class="text-end sf-neg fw-bold">UGX <?= number_format($row['balance_due']) ?></td>
                        <td style="color:#9ca3af;font-size:.75rem;white-space:nowrap;"><?= date('d M Y', strtotime($row['swap_date'])) ?></td>
                        <td><span class="sf-badge sfb-navy"><?= htmlspecialchars($row['staff_name'] ?? 'Unknown') ?></span></td>
                        <td>
                            <form method="post" onsubmit="return confirm('Submit debt clearance for admin approval?')">
                                <input type="hidden" name="swap_id" value="<?= $row['id'] ?>">
                                <button type="submit" name="clear_debt" class="sf-btn sf-btn-warning sf-btn-sm">
                                    <i class="bi bi-check2-circle"></i> Clear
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
            $s = max(1,$page-2); $e = min($total_pages,$page+2);
        ?>
        <div class="sf-pag">
            <span class="sf-pag-info">Page <?= $page ?> of <?= $total_pages ?> (<?= number_format($total) ?> records)</span>
            <ul>
                <li class="<?= $page<=1?'pg-disabled':'' ?>"><?= $page<=1?'<span><i class="bi bi-chevron-left"></i></span>':'<a href="'.$pb.($page-1).'"><i class="bi bi-chevron-left"></i></a>' ?></li>
                <?php if($s>1): ?><li><a href="<?= $pb ?>1">1</a></li><?php if($s>2): ?><li class="pg-dots"><span>...</span></li><?php endif; endif; ?>
                <?php for($i=$s;$i<=$e;$i++): ?><li class="<?= $i===$page?'pg-active':'' ?>"><a href="<?= $pb.$i ?>"><?= $i ?></a></li><?php endfor; ?>
                <?php if($e<$total_pages): ?><?php if($e<$total_pages-1): ?><li class="pg-dots"><span>...</span></li><?php endif; ?><li><a href="<?= $pb.$total_pages ?>"><?= $total_pages ?></a></li><?php endif; ?>
                <li class="<?= $page>=$total_pages?'pg-disabled':'' ?>"><?= $page>=$total_pages?'<span><i class="bi bi-chevron-right"></i></span>':'<a href="'.$pb.($page+1).'"><i class="bi bi-chevron-right"></i></a>' ?></li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
