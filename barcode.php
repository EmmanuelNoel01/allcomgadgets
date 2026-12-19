<?php
/*
 * barcode_scan.php
 *
 * Optional database lookup:
 * - Database: gadgetst_management
 * - Table: products
 * - Expected columns: barcode, name, price
 *
 * Update the database settings and column names to match your system.
 */

$product = null;
$error = '';
$scannedBarcode = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $scannedBarcode = trim((string)($_POST['barcode'] ?? ''));

    if ($scannedBarcode === '') {
        $error = 'No barcode was received. Please scan again.';
    } else {
        // CHANGE THESE SETTINGS to match your database.
        $dbHost = 'localhost';
        $dbName = 'gadgetst_management';
        $dbUser = 'YOUR_DATABASE_USERNAME';
        $dbPass = 'YOUR_DATABASE_PASSWORD';

        try {
            $pdo = new PDO(
                "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
                $dbUser,
                $dbPass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            // CHANGE table/column names here if your schema differs.
            $stmt = $pdo->prepare(
                'SELECT barcode, name, price FROM products WHERE barcode = :barcode LIMIT 1'
            );
            $stmt->execute(['barcode' => $scannedBarcode]);
            $product = $stmt->fetch();

            if (!$product) {
                $error = 'Barcode not found in the product database.';
            }
        } catch (PDOException $e) {
            // Do not expose database credentials or detailed errors on a public page.
            error_log('Barcode lookup failed: ' . $e->getMessage());
            $error = 'The product lookup is unavailable. Check the database connection and table/column names.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barcode Scanner</title>
    <style>
        :root {
            --bg: #f3f6fb;
            --card: #ffffff;
            --ink: #172033;
            --muted: #697386;
            --primary: #2457d6;
            --border: #dce3ee;
            --success: #147d45;
            --danger: #b42318;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 28px 16px;
            display: grid;
            place-items: center;
            background: var(--bg);
            color: var(--ink);
            font-family: Arial, Helvetica, sans-serif;
        }
        .page { width: 100%; max-width: 680px; }
        .brand { text-align: center; margin-bottom: 22px; }
        .brand .icon {
            width: 64px; height: 64px; margin: 0 auto 14px;
            display: grid; place-items: center; border-radius: 18px;
            color: white; background: var(--primary); font-size: 30px;
        }
        h1 { margin: 0 0 8px; font-size: clamp(26px, 5vw, 36px); }
        .subtitle { color: var(--muted); margin: 0; line-height: 1.5; }
        .card {
            background: var(--card); border: 1px solid var(--border);
            border-radius: 18px; padding: clamp(20px, 5vw, 32px);
            box-shadow: 0 12px 35px rgba(20, 35, 70, .07);
        }
        label { display: block; font-weight: 700; margin-bottom: 10px; }
        .scan-form { display: flex; gap: 10px; }
        input {
            min-width: 0; flex: 1; padding: 15px 14px; border: 1px solid #bac6d8;
            border-radius: 10px; font-size: 17px; outline: none;
        }
        input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(36,87,214,.12); }
        button {
            border: 0; border-radius: 10px; padding: 0 20px;
            background: var(--primary); color: white; font-size: 15px;
            font-weight: 700; cursor: pointer;
        }
        button:hover { filter: brightness(.94); }
        .hint { margin: 12px 0 0; font-size: 13px; color: var(--muted); }
        .result { margin-top: 24px; padding: 20px; border-radius: 12px; }
        .result.success { background: #effaf3; border: 1px solid #b7e4c7; }
        .result.error { background: #fff3f2; border: 1px solid #f3c2be; }
        .status { font-weight: 700; margin: 0 0 12px; }
        .success .status { color: var(--success); }
        .error .status { color: var(--danger); }
        .barcode {
            display: block; overflow-wrap: anywhere; font-size: clamp(23px, 5vw, 32px);
            font-weight: 800; letter-spacing: 1px; margin: 8px 0 18px;
        }
        .details { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .detail-label { display: block; color: var(--muted); font-size: 13px; margin-bottom: 5px; }
        .detail-value { font-weight: 700; overflow-wrap: anywhere; }
        .footer { text-align: center; color: var(--muted); font-size: 12px; margin-top: 18px; }
        @media (max-width: 480px) {
            .scan-form { flex-direction: column; }
            button { padding: 14px; }
            .details { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<main class="page">
    <header class="brand">
        <div class="icon" aria-hidden="true">▥</div>
        <h1>Barcode Scanner</h1>
        <p class="subtitle">Scan an item's barcode to view its information.</p>
    </header>

    <section class="card">
        <form method="POST" action="" id="scanForm" autocomplete="off">
            <label for="barcode">Scan or enter barcode</label>
            <div class="scan-form">
                <input
                    id="barcode"
                    name="barcode"
                    type="text"
                    placeholder="Waiting for barcode scan..."
                    value="<?= htmlspecialchars($scannedBarcode, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="off"
                    autofocus
                    required
                >
                <button type="submit">Look Up</button>
            </div>
            <p class="hint">Click the field if needed, then scan. Most barcode readers submit automatically when configured to add Enter.</p>
        </form>

        <?php if ($product): ?>
            <div class="result success" role="status">
                <p class="status">✓ Product found</p>
                <span class="detail-label">Scanned barcode</span>
                <span class="barcode"><?= htmlspecialchars((string)$product['barcode'], ENT_QUOTES, 'UTF-8') ?></span>
                <div class="details">
                    <div>
                        <span class="detail-label">Product name</span>
                        <span class="detail-value"><?= htmlspecialchars((string)$product['name'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div>
                        <span class="detail-label">Price</span>
                        <span class="detail-value"><?= htmlspecialchars(number_format((float)$product['price'], 2), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>
        <?php elseif ($error !== ''): ?>
            <div class="result error" role="alert">
                <p class="status">Barcode lookup</p>
                <span class="detail-label">Scanned barcode</span>
                <span class="barcode"><?= htmlspecialchars($scannedBarcode !== '' ? $scannedBarcode : '—', ENT_QUOTES, 'UTF-8') ?></span>
                <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        <?php endif; ?>
    </section>
    <p class="footer">Barcode lookup system</p>
</main>

<script>
    const barcodeInput = document.getElementById('barcode');
    const scanForm = document.getElementById('scanForm');

    // Focus the scanner field on page load.
    window.addEventListener('load', () => {
        barcodeInput.focus();
        barcodeInput.select();
    });

    // Most USB scanners send Enter after the barcode. Submit the form.
    barcodeInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            if (barcodeInput.value.trim() !== '') scanForm.requestSubmit();
        }
    });
</script>
</body>
</html>
