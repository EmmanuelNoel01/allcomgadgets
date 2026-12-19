<?php
require '../includes/config.php';
require '../includes/auth.php';

/* Admin only */
if ($_SESSION['role'] !== 'admin') {
    header("Location: /login.php"); exit();
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: manage_users.php?error=Invalid+user"); exit();
}

/* Cannot unlock yourself — edge case safety */
if ($id === (int)$_SESSION['user_id']) {
    header("Location: manage_users.php?error=Cannot+modify+your+own+lock+status"); exit();
}

$stmt = $conn->prepare(
    "UPDATE users SET is_locked=0, login_attempts=0, locked_until=NULL WHERE id=?"
);
$stmt->bind_param("i", $id);
$stmt->execute();
$stmt->close();

header("Location: manage_users.php?success=Account+unlocked+successfully"); exit();
