<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Process Returns";

$filter_customer  = isset($_GET['customer'])  ? $conn->real_escape_string($_GET['customer'])  : '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to   = $_GET['date_to']   ?? '';

$sales_sql = "SELECT id, customer_name, phone_id FROM sales WHERE approval_status != 'Rejected' AND approval_status != 'approved'";
if ($filter_customer !== '') $sales_sql .= " AND customer_name LIKE '%$filter_customer%'";
if ($filter_date_from !== '') $sales_sql .= " AND sale_date >= '$filter_date_from 00:00:00'";
if ($filter_date_to   !== '') $sales_sql .= " AND sale_date <= '$filter_date_to 23:59:59'";
$sales_sql .= " ORDER BY id DESC";
$sales = $conn->query($sales_sql);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $sale_id     = (int)$_POST['sale_id'];
    $reason      = $conn->real_escape_string($_POST['reason']);
    $status      = 'Returned';
    $returned_by = $conn->real_escape_string($_POST['returned_by']);
    $processed_by= $_SESSION['user_id'];

    $result = $conn->query("SELECT phone_id FROM sales WHERE id = $sale_id");
    if ($result && $result->num_rows > 0) {
        $row      = $result->fetch_assoc();
        $phone_id = (int)$row['phone_id'];

        $insert = $conn->query("INSERT INTO returns (sale_id, phone_id, return_reason, status, processed_by, return_date) VALUES ($sale_id, $phone_id, '$reason', '$status', $processed_by, NOW())");
        if ($insert) {
            $conn->query("UPDATE phones SET status = 'Available', quantity = quantity + 1 WHERE id = $phone_id");
            $conn->query("UPDATE sales SET approval_status = 'Rejected', amount_paid = 0 WHERE id = $sale_id");
            $_SESSION['success'] = "Return processed successfully!";
        } else {
            $_SESSION['error'] = "Failed to record return.";
        }
    } else {
        $_SESSION['error'] = "Invalid sale selected.";
    }
    header("Location: returns.php"); exit();
}

// Paginated returned phones
$limit  = 10;
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$total_rows  = (int)$conn->query("SELECT COUNT(*) FROM returns WHERE status = 'Returned'")->fetch_row()[0];
$total_pages = max(1, (int)ceil($total_rows / $limit));
$page  = min($page, $total_pages);
$offset= ($page-1)*$limit;

$returns = $conn->query("
    SELECT r.*, p.brand, p.model, s.customer_name, r.return_date
    FROM returns r
    JOIN phones p ON r.phone_id = p.id
    JOIN sales  s ON r.sale_id  = s.id
    WHERE r.status = 'Returned'
    ORDER BY r.return_date DESC
    LIMIT $limit OFFSET $offset
");

require '../includes/header.php';
?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-arrow-return-left me-2"></i>Process Returns</div>
    <div class="sf-page-sub">Record a phone return and view all returned phones</div>

    <?php if (!empty($_SESSION['success'])): ?>
        <div class="sf-flash sf-flash-ok"><i class="bi bi-check-circle-fill"></i><?= $_SESSION['success']; unset($_SESSION['success']); ?></div>
    <?php elseif (!empty($_SESSION['error'])): ?>
        <div class="sf-flash sf-flash-err"><i class="bi bi-exclamation-circle-fill"></i><?= $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- LEFT: New Return Form -->
        <div class="col-lg-5">
            <div class="sf-card">
                <div class="sf-card-header">
                    <h6><i class="bi bi-plus-circle"></i> New Return</h6>
                </div>
                <div class="sf-card-body">

                    <!-- Filter -->
                    <form method="GET" class="mb-4">
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="sf-label">Date From</label>
                                <input type="date" name="date_from" class="sf-input" value="<?= htmlspecialchars($filter_date_from) ?>">
                            </div>
                            <div class="col-6">
                                <label class="sf-label">Date To</label>
                                <input type="date" name="date_to" class="sf-input" value="<?= htmlspecialchars($filter_date_to) ?>">
                            </div>
                            <div class="col-9">
                                <label class="sf-label">Customer Name</label>
                                <input type="text" name="customer" class="sf-input" placeholder="Search customer" value="<?= htmlspecialchars($filter_customer) ?>">
                            </div>
                            <div class="col-3 d-flex align-items-end">
                                <button type="submit" class="sf-btn sf-btn-outline w-100" style="justify-content:center;">
                                    <i class="bi bi-funnel"></i>
                                </button>
                            </div>
                        </div>
                    </form>

                    <!-- Return Form -->
                    <form method="POST" class="needs-validation" novalidate>

                        <div class="mb-3">
                            <label class="sf-label">Select Sale</label>
                            <div class="sf-dropdown" id="saleDropdown">
                                <div class="sf-dropdown-trigger" id="saleDropdownTrigger">
                                    <span id="saleDropdownLabel">Select a sale</span>
                                    <i class="bi bi-chevron-down" style="font-size:.7rem;"></i>
                                </div>
                                <div class="sf-dropdown-menu" id="saleDropdownMenu">
                                    <?php while($sale = $sales->fetch_assoc()): ?>
                                    <div class="sf-dropdown-item" data-value="<?= $sale['id'] ?>">
                                        Sale #<?= $sale['id'] ?> &mdash; <?= htmlspecialchars($sale['customer_name']) ?> (Phone ID: <?= $sale['phone_id'] ?>)
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                            </div>
                            <input type="hidden" name="sale_id" id="saleIdInput">
                            <div class="sf-invalid">Please select a sale</div>
                        </div>

                        <div class="mb-3">
                            <label class="sf-label">Who Returned It?</label>
                            <input type="text" name="returned_by" class="sf-input" required placeholder="Enter name">
                            <div class="sf-invalid">Please enter who returned the phone</div>
                        </div>

                        <div class="mb-4">
                            <label class="sf-label">Reason for Return</label>
                            <textarea name="reason" class="sf-textarea" rows="3" required placeholder="Describe the reason..."></textarea>
                            <div class="sf-invalid">Please enter return reason</div>
                        </div>

                        <button type="submit" class="sf-btn sf-btn-primary">
                            <i class="bi bi-check-circle"></i> Process Return
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- RIGHT: Returned Phones Table -->
        <div class="col-lg-7">
            <div class="sf-card">
                <div class="sf-card-header">
                    <h6><i class="bi bi-clock-history"></i> Returned Phones</h6>
                    <span style="font-size:.73rem;color:#9ca3af;"><?= number_format($total_rows) ?> total</span>
                </div>
                <div class="sf-table-wrap">
                    <table class="sf-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Phone</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($returns->num_rows === 0): ?>
                            <tr><td colspan="5">
                                <div class="sf-empty"><i class="bi bi-inbox"></i><p>No returned phones yet.</p></div>
                            </td></tr>
                        <?php else: while ($r = $returns->fetch_assoc()): ?>
                            <tr>
                                <td style="color:#9ca3af;"><?= $r['id'] ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($r['brand'].' '.$r['model']) ?></td>
                                <td><?= htmlspecialchars($r['customer_name']) ?></td>
                                <td style="color:#9ca3af;font-size:.75rem;"><?= date('d M Y', strtotime($r['return_date'])) ?></td>
                                <td><span class="sf-badge sfb-warning"><?= $r['status'] ?></span></td>
                            </tr>
                        <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1):
                    $pb = '?page='; $pb .= '';
                    $pbase = '?page=';
                    $extra = '&customer='.urlencode($filter_customer).'&date_from='.$filter_date_from.'&date_to='.$filter_date_to;
                    $s = max(1,$page-2); $e = min($total_pages,$page+2);
                ?>
                <div class="sf-pag">
                    <span class="sf-pag-info">Page <?= $page ?> of <?= $total_pages ?> (<?= number_format($total_rows) ?> returns)</span>
                    <ul>
                        <li class="<?= $page<=1?'pg-disabled':'' ?>"><?= $page<=1?'<span><i class="bi bi-chevron-left"></i></span>':'<a href="'.$pbase.($page-1).$extra.'"><i class="bi bi-chevron-left"></i></a>' ?></li>
                        <?php if($s>1): ?><li><a href="<?= $pbase.'1'.$extra ?>">1</a></li><?php if($s>2): ?><li class="pg-dots"><span>...</span></li><?php endif; endif; ?>
                        <?php for($i=$s;$i<=$e;$i++): ?><li class="<?= $i===$page?'pg-active':'' ?>"><a href="<?= $pbase.$i.$extra ?>"><?= $i ?></a></li><?php endfor; ?>
                        <?php if($e<$total_pages): ?><?php if($e<$total_pages-1): ?><li class="pg-dots"><span>...</span></li><?php endif; ?><li><a href="<?= $pbase.$total_pages.$extra ?>"><?= $total_pages ?></a></li><?php endif; ?>
                        <li class="<?= $page>=$total_pages?'pg-disabled':'' ?>"><?= $page>=$total_pages?'<span><i class="bi bi-chevron-right"></i></span>':'<a href="'.$pbase.($page+1).$extra.'"><i class="bi bi-chevron-right"></i></a>' ?></li>
                    </ul>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
// Custom sale dropdown
const trigger = document.getElementById('saleDropdownTrigger');
const menu    = document.getElementById('saleDropdownMenu');
const label   = document.getElementById('saleDropdownLabel');
const input   = document.getElementById('saleIdInput');

trigger.addEventListener('click', function(){
    menu.classList.toggle('open');
    trigger.classList.toggle('open');
});

document.querySelectorAll('.sf-dropdown-item').forEach(function(item){
    item.addEventListener('click', function(){
        label.textContent = this.textContent.trim();
        input.value       = this.dataset.value;
        menu.classList.remove('open');
        trigger.classList.remove('open');
    });
});

document.addEventListener('click', function(e){
    if (!document.getElementById('saleDropdown').contains(e.target)){
        menu.classList.remove('open');
        trigger.classList.remove('open');
    }
});
</script>

<?php require '../includes/footer.php'; ?>
