<?php
require 'includes/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unauthorized Access | ALLCOM GADGETS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #1a1f5e 0%, #e91e8c 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .ua-card { background: #fff; border-radius: 20px; padding: 48px 40px; text-align: center; max-width: 420px; box-shadow: 0 20px 60px rgba(10,12,40,.35); }
        .ua-icon { font-size: 3.5rem; color: #e91e8c; }
        .ua-title { font-size: 1.5rem; font-weight: 800; color: #1a1f5e; margin: 16px 0 8px; }
        .ua-msg { color: #7b82a8; font-size: .9rem; }
        .ua-btn { display: inline-flex; align-items: center; gap: 8px; margin-top: 24px; padding: 11px 28px; background: linear-gradient(135deg, #1a1f5e, #e91e8c); color: #fff; border-radius: 12px; text-decoration: none; font-weight: 700; font-size: .9rem; }
        .ua-btn:hover { opacity: .88; color: #fff; }
    </style>
</head>
<body>
    <div class="ua-card">
        <i class="bi bi-shield-lock-fill ua-icon"></i>
        <div class="ua-title">Access Denied</div>
        <p class="ua-msg">You don't have permission to access this page.</p>
        <a href="login.php" class="ua-btn">
            <i class="bi bi-box-arrow-in-right"></i> Return to Login
        </a>
    </div>
</body>
</html>