<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Swap Debtors";

// ─── Clear debt action (staff submits → marks Pending for admin approval) ──
if (isset($_POST['clear_debt'])) {
    $swap_id = (int) $_POST['swap_id'];

    $swap_query = $conn->prepare("SELECT amount_paid, balance_due, selling_price, old_phone_buying_price FROM swaps WHERE id = ?");
    $swap_query->bind_param("i", $swap_id);
    $swap_query->execute();
    $swap_data = $swap_query->get_result()->fetch_assoc();

    if ($swap_data) {
        $new_amount_paid = $swap_data['amount_paid'] + $swap_data['balance_due'];

        // Profit = old_phone_buying_price + total_received − new_phone_buying_price
        // We store selling_price as the price of the stock phone at time of swap.
        // buying_price of the stock phone is what we paid for it — stored in swaps.old_phone_buying_price
        // We approximate profit here; exact profit uses new phone's buying_price from phones table.
        // Set approval_status to Pending so admin can approve.
        $stmt = $conn->prepare("
            UPDATE swaps
            SET amount_paid = ?, balance_due = 0, approval_status = 'Pending'
            WHERE id = ?
        ");
        $stmt->bind_param("di", $new_amount_paid, $swap_id);
        $stmt->execute();
        $_SESSION['notification'] = "Debt clearance submitted for admin approval.";
    }

    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// ─── Pagination ─────────────────────────────────────────────────────────────
$limit  = 20;
$page   = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$total = $conn->query("SELECT COUNT(*) AS total FROM swaps WHERE balance_due > 0")->fetch_assoc()['total'];
$total_pages = ceil($total / $limit);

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

<?php if (isset($_SESSION['notification'])): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?= htmlspecialchars($_SESSION['notification']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['notification']); ?>
<?php endif; ?>

<div class="card shadow">
    <div class="card-header">
        <h5 class="m-0 font-weight-bold text-danger">
            <i class="bi bi-exclamation-triangle-fill me-1"></i> Outstanding Swap Balances
        </h5>
    </div>
    <div class="card-body table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-dark">
                <tr>
                    <th>Customer</th>
                    <th>Old Phone (Brought In)</th>
                    <th>Valued At</th>
                    <th>New Phone (Given Out)</th>
                    <th>Selling Price</th>
                    <th>Top-Up Required</th>
                    <th>Paid</th>
                    <th class="text-danger">Balance Due</th>
                    <th>Swap Date</th>
                    <th>Processed By</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($swaps->num_rows > 0): ?>
                    <?php while ($row = $swaps->fetch_assoc()):
                        $topup = max(0, $row['selling_price'] - $row['valued_amount']);
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($row['recipient_name']) ?></td>
                            <td>
                                <strong><?= htmlspecialchars($row['old_phone_brand'] . ' ' . $row['old_phone_model']) ?></strong><br>
                                <small>IMEI: <?= htmlspecialchars($row['old_phone_serial']) ?></small><br>
                                <small>Storage: <?= htmlspecialchars($row['old_phone_storage'] ?? '—') ?> | Color: <?= htmlspecialchars($row['old_phone_color'] ?? '—') ?></small><br>
                                <small>Condition: <span class="badge bg-secondary"><?= htmlspecialchars($row['old_phone_condition'] ?? '—') ?></span></small>
                            </td>
                            <td>UGX <?= number_format($row['valued_amount']) ?></td>
                            <td>
                                <strong><?= htmlspecialchars($row['new_phone_brand_model']) ?></strong><br>
                                <small>IMEI: <?= htmlspecialchars($row['new_phone_serial']) ?></small>
                            </td>
                            <td>UGX <?= number_format($row['selling_price']) ?></td>
                            <td>UGX <?= number_format($topup) ?></td>
                            <td>UGX <?= number_format($row['amount_paid']) ?></td>
                            <td class="text-danger fw-bold">UGX <?= number_format($row['balance_due']) ?></td>
                            <td><?= date('d-M-Y', strtotime($row['swap_date'])) ?></td>
                            <td><span class="badge bg-primary"><?= htmlspecialchars($row['staff_name'] ?? 'Unknown') ?></span></td>
                            <td>
                                <form method="post" onsubmit="return confirm('Submit debt clearance for admin approval?')">
                                    <input type="hidden" name="swap_id" value="<?= $row['id'] ?>">
                                    <button type="submit" name="clear_debt" class="btn btn-warning btn-sm">
                                        <i class="bi bi-check2-circle"></i> Clear Debt
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted py-3">No outstanding swap balances.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <nav>
            <ul class="pagination justify-content-center">
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
