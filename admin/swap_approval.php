<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Swap Approval";

// ── Approve ──────────────────────────────────────────────────────────────────
if (isset($_POST['approve_swap'])) {
    $swap_id = (int)$_POST['swap_id'];
    $conn->begin_transaction();
    try {
        $res  = $conn->query("SELECT * FROM swaps WHERE id = $swap_id FOR UPDATE");
        if (!$res) throw new Exception("Could not fetch swap: ".$conn->error);
        $swap = $res->fetch_assoc();
        if (!$swap) throw new Exception("Swap #$swap_id not found.");

        $new_amount_paid = $swap['amount_paid'] + $swap['balance_due'];
        $np   = $swap['new_phone_id']
            ? $conn->query("SELECT buying_price FROM phones WHERE id = ".(int)$swap['new_phone_id'])->fetch_assoc()
            : null;
        $new_bp      = $np ? (float)$np['buying_price'] : 0;
        $old_valued  = (float)$swap['old_phone_buying_price'];
        $swap_profit = ($old_valued + $new_amount_paid) - $new_bp;

        $stmt = $conn->prepare("UPDATE swaps SET amount_paid=?, balance_due=0, swap_profit=?, approval_status='Approved' WHERE id=?");
        $stmt->bind_param("ddi", $new_amount_paid, $swap_profit, $swap_id);
        $stmt->execute();

        $tbl = $conn->query("SHOW TABLES LIKE 'swap_profits'");
        if ($tbl && $tbl->num_rows > 0) {
            $pstmt = $conn->prepare("INSERT INTO swap_profits (swap_id, profit, recorded_by, created_at) VALUES (?,?,?,NOW())");
            $pstmt->bind_param("idi", $swap_id, $swap_profit, $_SESSION['user_id']);
            $pstmt->execute();
        }
        $old_bm   = htmlspecialchars($swap['old_phone_brand_model'] ?? 'Old Phone');
        $new_bm   = htmlspecialchars($swap['new_phone_brand_model'] ?? 'New Phone');
        $desc     = "Swap profit: gave out $new_bm, received $old_bm. Customer: ".htmlspecialchars($swap['recipient_name']);
        $admin_id = (int)$_SESSION['user_id'];
        $conn->query("CREATE TABLE IF NOT EXISTS swap_profits (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            swap_id INT(11) DEFAULT NULL, profit DECIMAL(10,2) NOT NULL,
            description TEXT DEFAULT NULL, recorded_by INT(11) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY(swap_id), KEY(recorded_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $conn->query("DELETE FROM swap_profits WHERE swap_id = $swap_id");
        $pstmt2 = $conn->prepare("INSERT INTO swap_profits (swap_id, profit, description, recorded_by) VALUES (?,?,?,?)");
        $pstmt2->bind_param("idsi", $swap_id, $swap_profit, $desc, $admin_id);
        $pstmt2->execute();

        $conn->commit();
        $_SESSION['notification'] = "Swap #$swap_id approved. Profit: UGX ".number_format($swap_profit);
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error: ".$e->getMessage();
    }
    header("Location: ".$_SERVER['PHP_SELF']); exit;
}

// ── Reject ───────────────────────────────────────────────────────────────────
if (isset($_POST['reject_swap'])) {
    $swap_id = (int)$_POST['swap_id'];
    $stmt = $conn->prepare("UPDATE swaps SET approval_status='Rejected' WHERE id=?");
    $stmt->bind_param("i", $swap_id); $stmt->execute();
    $_SESSION['notification'] = "Swap #$swap_id rejected.";
    header("Location: ".$_SERVER['PHP_SELF']); exit;
}

// ── Pagination ────────────────────────────────────────────────────────────────
$limit       = 10;
$page        = max(1, (int)($_GET['page'] ?? 1));
$total_count = (int)$conn->query("SELECT COUNT(*) FROM swaps WHERE approval_status='Pending' AND balance_due>0")->fetch_row()[0];
$total_pages = max(1, (int)ceil($total_count / $limit));
$page        = min($page, $total_pages);
$offset      = ($page - 1) * $limit;

$pending_swaps = $conn->query("
    SELECT s.*, u.name AS staff_name
    FROM swaps s
    LEFT JOIN users u ON s.swapped_by = u.id
    WHERE s.approval_status = 'Pending' AND s.balance_due > 0
    ORDER BY s.swap_date DESC
    LIMIT $limit OFFSET $offset
");

require '../includes/header.php';
?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-check2-circle me-2"></i>Swap Approval</div>
    <div class="sf-page-sub">Review and approve or reject pending swap debt clearance requests</div>

    <?php if (isset($_SESSION['notification'])): ?>
        <div class="sf-flash sf-flash-ok">
            <i class="bi bi-check-circle-fill"></i>
            <?= htmlspecialchars($_SESSION['notification']); unset($_SESSION['notification']); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="sf-flash sf-flash-err">
            <i class="bi bi-exclamation-circle-fill"></i>
            <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>

    <!-- Hero -->
    <div class="sf-hero" style="margin-bottom:20px;">
        <div class="sf-hero-stat">
            <div class="h-val"><?= number_format($total_count) ?></div>
            <div class="h-lbl">Pending Approvals</div>
        </div>
        <div class="sf-hero-divider"></div>
        <div class="sf-hero-stat">
            <?php $tot_swap = (float)$conn->query("SELECT IFNULL(SUM(balance_due),0) FROM swaps WHERE approval_status='Pending' AND balance_due>0")->fetch_row()[0]; ?>
            <div class="h-val">UGX <?= number_format($tot_swap) ?></div>
            <div class="h-lbl">Total to Approve</div>
        </div>
    </div>

    <div class="sf-card">
        <div class="sf-card-header">
            <h6><i class="bi bi-hourglass-split"></i> Pending Swap Debt Clearance</h6>
            <span style="font-size:.73rem;color:#9ca3af;"><?= number_format($total_count) ?> pending</span>
        </div>

        <div class="sf-table-wrap">
            <table class="sf-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th>Old Phone</th>
                        <th class="text-end">Valued</th>
                        <th>New Phone</th>
                        <th class="text-end">Selling Price</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th>By</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$pending_swaps || $pending_swaps->num_rows === 0): ?>
                    <tr><td colspan="10">
                        <div class="sf-empty">
                            <i class="bi bi-check-circle" style="color:#10b981;"></i>
                            <p>No pending swap requests.</p>
                        </div>
                    </td></tr>
                <?php else: while ($swap = $pending_swaps->fetch_assoc()): ?>
                    <tr>
                        <td style="color:#9ca3af;">#<?= $swap['id'] ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($swap['recipient_name']) ?></td>
                        <td>
                            <div class="fw-semibold">
                                <?= htmlspecialchars(($swap['old_phone_brand'] ?? '').' '.($swap['old_phone_model'] ?? '')) ?>
                            </div>
                            <div style="font-family:monospace;font-size:.7rem;color:#9ca3af;">
                                <?= htmlspecialchars($swap['old_phone_serial']) ?>
                            </div>
                            <div style="font-size:.7rem;color:#9ca3af;">
                                <?= htmlspecialchars($swap['old_phone_storage'] ?? '') ?>
                                | <?= htmlspecialchars($swap['old_phone_color'] ?? '') ?>
                            </div>
                            <div style="font-size:.7rem;">
                                <span class="sf-badge sfb-navy" style="font-size:.65rem;">
                                    <?= htmlspecialchars($swap['old_phone_condition'] ?? '') ?>
                                </span>
                            </div>
                        </td>
                        <td class="text-end">UGX <?= number_format($swap['valued_amount']) ?></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars($swap['new_phone_brand_model']) ?></div>
                            <div style="font-family:monospace;font-size:.7rem;color:#9ca3af;">
                                <?= htmlspecialchars($swap['new_phone_serial']) ?>
                            </div>
                        </td>
                        <td class="text-end">UGX <?= number_format($swap['selling_price']) ?></td>
                        <td class="text-end sf-pos">UGX <?= number_format($swap['amount_paid']) ?></td>
                        <td class="text-end sf-neg fw-bold">UGX <?= number_format($swap['balance_due']) ?></td>
                        <td>
                            <span class="sf-badge sfb-navy">
                                <?= htmlspecialchars($swap['staff_name'] ?? 'Unknown') ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <div style="display:flex;gap:6px;justify-content:center;flex-wrap:wrap;">
                                <form method="post" onsubmit="return confirm('Approve and record profit?')">
                                    <input type="hidden" name="swap_id" value="<?= $swap['id'] ?>">
                                    <button type="submit" name="approve_swap" class="sf-btn sf-btn-success sf-btn-sm">
                                        <i class="bi bi-check-lg"></i> Approve
                                    </button>
                                </form>
                                <form method="post" onsubmit="return confirm('Reject this request?')">
                                    <input type="hidden" name="swap_id" value="<?= $swap['id'] ?>">
                                    <button type="submit" name="reject_swap" class="sf-btn sf-btn-danger sf-btn-sm">
                                        <i class="bi bi-x-lg"></i> Reject
                                    </button>
                                </form>
                            </div>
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
