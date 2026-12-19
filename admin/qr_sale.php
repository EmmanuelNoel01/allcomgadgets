<?php
require '../includes/config.php';
require '../includes/auth.php';

$page_title = "Quick Sale QR Code";

// Detect the base URL automatically
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'];
$sale_url = $protocol . '://' . $host . '/quick_sale.php';

require '../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-6 col-md-8">

        <div class="card shadow text-center">
            <div class="card-header py-3 bg-primary text-white">
                <h5 class="mb-0 fw-bold">
                    <i class="bi bi-qr-code me-2"></i> Quick Sale QR Code
                </h5>
            </div>
            <div class="card-body p-4">

                <p class="text-muted mb-4">
                    Print or display this QR code at the counter. When scanned, it opens
                    the sale form. A staff member must enter their credentials before the
                    sale is recorded.
                </p>

                <!-- QR code rendered here -->
                <div id="qrcode" class="d-flex justify-content-center mb-3"></div>

                <div class="input-group input-group-sm mb-4">
                    <input type="text" class="form-control text-center bg-light"
                           id="saleUrl" value="<?= htmlspecialchars($sale_url) ?>" readonly>
                    <button class="btn btn-outline-secondary" onclick="copyUrl()" title="Copy URL">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>

                <div class="d-flex gap-2 justify-content-center flex-wrap">
                    <button class="btn btn-success" onclick="printQR()">
                        <i class="bi bi-printer me-1"></i> Print QR Code
                    </button>
                    <button class="btn btn-outline-primary" onclick="downloadQR()">
                        <i class="bi bi-download me-1"></i> Download PNG
                    </button>
                    <a href="<?= htmlspecialchars($sale_url) ?>" target="_blank"
                       class="btn btn-outline-secondary">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Open Sale Page
                    </a>
                </div>

            </div>
        </div>

        <!-- Instructions -->
        <div class="card shadow mt-4">
            <div class="card-header fw-semibold">
                <i class="bi bi-info-circle me-1 text-primary"></i> How It Works
            </div>
            <div class="card-body">
                <ol class="mb-0">
                    <li class="mb-2">Print or display this QR code at the sales counter or on a product.</li>
                    <li class="mb-2">A customer or staff member scans it with any phone camera, no app needed.</li>
                    <li class="mb-2">The sale form opens: select phone, enter price, amount paid, and customer details.</li>
                    <li class="mb-2">Before the sale is recorded, a <strong>staff credential prompt</strong> appears.</li>
                    <li>The staff member enters their email and password, and the sale is then recorded under their name.</li>
                </ol>
            </div>
        </div>

    </div>
</div>

<!-- QR Code library (no server dependency) -->
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
const saleUrl = <?= json_encode($sale_url) ?>;

const qr = new QRCode(document.getElementById('qrcode'), {
    text:          saleUrl,
    width:         260,
    height:        260,
    colorDark:     '#0d1b2a',
    colorLight:    '#ffffff',
    correctLevel:  QRCode.CorrectLevel.H
});

function copyUrl() {
    navigator.clipboard.writeText(saleUrl).then(() => {
        const btn = event.currentTarget;
        btn.innerHTML = '<i class="bi bi-check2"></i>';
        setTimeout(() => btn.innerHTML = '<i class="bi bi-clipboard"></i>', 1500);
    });
}

function printQR() {
    const canvas = document.querySelector('#qrcode canvas');
    if (!canvas) { alert('QR code not ready yet.'); return; }

    const win = window.open('', '_blank');
    win.document.write(`
        <html><head><title>Quick Sale QR Code</title>
        <style>
            body { margin: 0; display: flex; flex-direction: column;
                   align-items: center; justify-content: center;
                   min-height: 100vh; font-family: sans-serif; }
            img  { width: 280px; height: 280px; }
            p    { margin-top: 12px; font-size: 13px; color: #444; word-break: break-all; text-align: center; max-width: 300px; }
            h3   { margin-bottom: 6px; }
        </style></head><body>
        <h3>ALLCOM GADGETS Quick Sale</h3>
        <img src="${canvas.toDataURL('image/png')}">
        <p>${saleUrl}</p>
        <script>window.onload = () => { window.print(); window.close(); }<\/script>
        </body></html>
    `);
    win.document.close();
}

function downloadQR() {
    const canvas = document.querySelector('#qrcode canvas');
    if (!canvas) { alert('QR code not ready yet.'); return; }

    const link = document.createElement('a');
    link.download = 'quick-sale-qr.png';
    link.href = canvas.toDataURL('image/png');
    link.click();
}
</script>

<?php require '../includes/footer.php'; ?>
