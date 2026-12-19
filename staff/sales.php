<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Record Sale";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $phone_id      = (int) $_POST['phone_id'];
    $customer_name = $conn->real_escape_string($_POST['customer_name']);
    $customer_phone= $conn->real_escape_string($_POST['customer_phone']);
    $sale_price    = (float) str_replace(',', '', $_POST['sale_price']);
    $amount_paid   = (float) str_replace(',', '', $_POST['amount_paid']);

    $conn->begin_transaction();
    try {
        $phoneCheck = $conn->query("SELECT id, status, quantity FROM phones WHERE id = $phone_id FOR UPDATE");
        $phone = $phoneCheck->fetch_assoc();
        if (!$phone) throw new Exception("Phone not found.");
        if ($phone['status'] === 'sold' || $phone['quantity'] <= 0)
            throw new Exception("This phone has already been sold or is unavailable.");

        $stmt = $conn->prepare("INSERT INTO sales (phone_id, customer_name, customer_phone, sale_price, amount_paid, sold_by) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issddi", $phone_id, $customer_name, $customer_phone, $sale_price, $amount_paid, $_SESSION['user_id']);
        if (!$stmt->execute()) throw new Exception("Insert failed: " . $stmt->error);
        $sale_id = $conn->insert_id;

        $update = $conn->query("UPDATE phones SET quantity = quantity - 1, status = 'sold' WHERE id = $phone_id");
        if (!$update) throw new Exception("Failed to update phone status.");

        $conn->commit();
        header("Location: /sale_success.php?sale_id=$sale_id");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error'] = "Error processing sale: " . $e->getMessage();
    }
}

$phones = $conn->query("SELECT * FROM phones WHERE status != 'sold' AND quantity > 0");
require '../includes/header.php';
?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-cash-stack me-2"></i>Record New Sale</div>
    <div class="sf-page-sub">Fill in the details below and preview before confirming</div>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="sf-flash sf-flash-err"><i class="bi bi-exclamation-circle-fill"></i><?= htmlspecialchars($_SESSION['error']) ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="sf-card">
        <div class="sf-card-header">
            <h6><i class="bi bi-receipt"></i> Sale Details</h6>
        </div>
        <div class="sf-card-body">

            <form id="saleForm" method="POST" class="needs-validation" novalidate>

                <div class="row g-3 mb-3">
                    <div class="col-md-12">
                        <label class="sf-label">Select Phone</label>
                        <select name="phone_id" id="phone-id" class="sf-input" required>
                            <option value="">-- Select Phone --</option>
                            <?php while ($phone = $phones->fetch_assoc()): ?>
                                <option value="<?= $phone['id'] ?>">
                                    <?= htmlspecialchars($phone['brand'].' '.$phone['model'].' | IMEI: '.$phone['imei'].' | '.$phone['color'].' | '.$phone['storage']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <div class="sf-invalid">Please select a phone</div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="sf-label">Selling Price (UGX)</label>
                        <input type="text" name="sale_price" id="sale_price" class="sf-input money formatted" required data-money-skip>
                        <div class="sf-invalid">Please enter sale price</div>
                    </div>
                    <div class="col-md-6">
                        <label class="sf-label">Amount Paid (UGX)</label>
                        <input type="text" name="amount_paid" id="amount_paid" class="sf-input money formatted" required data-money-skip>
                        <div class="sf-invalid">Please enter amount paid</div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="sf-label">Balance Due</label>
                        <input type="text" id="balance_due" class="sf-input readonly" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="sf-label">Customer Name</label>
                        <input type="text" name="customer_name" id="customer_name" class="sf-input" required>
                        <div class="sf-invalid">Please enter customer name</div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="sf-label">Customer Phone</label>
                        <input type="text" name="customer_phone" id="customer_phone" class="sf-input" required>
                        <div class="sf-invalid">Please enter customer phone</div>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="button" class="sf-btn sf-btn-primary" id="previewButton">
                        <i class="bi bi-eye"></i> Preview Sale
                    </button>
                    <button type="submit" class="sf-btn sf-btn-success" style="display:none;" id="recordSaleButton">
                        <i class="bi bi-check-lg"></i> Confirm &amp; Record
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<!-- Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:16px;border:none;box-shadow:0 8px 32px rgba(0,0,0,.12);">
            <div class="modal-header" style="border-bottom:1px solid #eceef8;padding:16px 20px;">
                <h5 class="modal-title" style="font-weight:700;color:#1a1f5e;font-size:.95rem;">
                    <i class="bi bi-eye me-2"></i>Sale Preview
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px;">
                <table style="width:100%;font-size:.85rem;border-collapse:collapse;">
                    <?php foreach([
                        ['Phone',         'previewPhone'],
                        ['Selling Price', 'previewSalePrice'],
                        ['Amount Paid',   'previewAmountPaid'],
                        ['Balance Due',   'previewBalanceDue'],
                        ['Customer',      'previewCustomerName'],
                        ['Phone No.',     'previewCustomerPhone'],
                    ] as [$lbl,$id]): ?>
                    <tr style="border-bottom:1px solid #eceef8;">
                        <td style="padding:9px 0;color:#6b7280;font-weight:600;width:40%;"><?= $lbl ?></td>
                        <td style="padding:9px 0;color:#1a1f5e;font-weight:700;" id="<?= $id ?>"></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <div class="modal-footer" style="border-top:1px solid #eceef8;padding:14px 20px;">
                <button type="button" class="sf-btn sf-btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="sf-btn sf-btn-success" id="confirmSaleButton">
                    <i class="bi bi-check-lg"></i> Confirm Sale
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Select2 -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function(){
    $('#phone-id').select2({ placeholder:'Select Phone', width:'100%', dropdownParent:$('body') });
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const priceInput   = document.getElementById('sale_price');
    const paidInput    = document.getElementById('amount_paid');
    const balanceDisplay = document.getElementById('balance_due');
    const phoneSelect  = document.getElementById('phone-id');
    const previewButton= document.getElementById('previewButton');

    const format   = n => Math.round(n).toLocaleString('en-UG');
    const unformat = s => parseFloat(String(s).replace(/,/g,'')) || 0;

    const updateBalance = () => {
        const price   = unformat(priceInput.value);
        const paid    = unformat(paidInput.value);
        const balance = price - paid;
        balanceDisplay.value = balance >= 0 ? 'UGX ' + format(balance) : 'UGX 0';
    };

    priceInput.addEventListener('input',  function(){ this.value = format(unformat(this.value)); updateBalance(); });
    paidInput.addEventListener('input',   function(){ this.value = format(unformat(this.value)); updateBalance(); });

    previewButton.addEventListener('click', function () {
        const form = document.getElementById('saleForm');
        if (!form.checkValidity()) { form.classList.add('was-validated'); return; }
        document.getElementById('previewPhone').textContent        = phoneSelect.options[phoneSelect.selectedIndex]?.textContent ?? '';
        document.getElementById('previewSalePrice').textContent    = priceInput.value;
        document.getElementById('previewAmountPaid').textContent   = paidInput.value;
        document.getElementById('previewBalanceDue').textContent   = balanceDisplay.value;
        document.getElementById('previewCustomerName').textContent = document.getElementById('customer_name').value;
        document.getElementById('previewCustomerPhone').textContent= document.getElementById('customer_phone').value;
        new bootstrap.Modal(document.getElementById('previewModal')).show();
    });

    document.getElementById('confirmSaleButton').addEventListener('click', function(){
        document.getElementById('recordSaleButton').click();
    });
});
</script>

<?php require '../includes/footer.php'; ?>
