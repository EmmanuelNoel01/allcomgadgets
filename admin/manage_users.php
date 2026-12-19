<?php
require '../includes/config.php';
require '../includes/auth.php';

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../errors/403.php"); exit();
}

$page_title = "Manage Staff";

$users = $conn->query("
    SELECT id, name, email, role, created_at, login_attempts, is_locked
    FROM users
    WHERE name != 'RUTAHIGWA EMMANUEL NOEL'
    ORDER BY is_locked DESC, created_at DESC
");

// Count totals for hero
$total_users  = (int)$conn->query("SELECT COUNT(*) FROM users WHERE name != 'RUTAHIGWA EMMANUEL NOEL'")->fetch_row()[0];
$total_admins = (int)$conn->query("SELECT COUNT(*) FROM users WHERE role='admin' AND name != 'RUTAHIGWA EMMANUEL NOEL'")->fetch_row()[0];
$total_staff  = $total_users - $total_admins;
$total_locked = (int)$conn->query("SELECT COUNT(*) FROM users WHERE is_locked=1")->fetch_row()[0];

require '../includes/header.php';
?>

<div class="sf-page">

    <div class="sf-page-title"><i class="bi bi-people me-2"></i>Manage Staff</div>
    <div class="sf-page-sub">View, edit and manage all user accounts</div>

    <?php if (isset($_GET['success'])): ?>
        <div class="sf-flash sf-flash-ok">
            <i class="bi bi-check-circle-fill"></i>
            <?= htmlspecialchars($_GET['success']) ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['error'])): ?>
        <div class="sf-flash sf-flash-err">
            <i class="bi bi-exclamation-circle-fill"></i>
            <?= htmlspecialchars($_GET['error']) ?>
        </div>
    <?php endif; ?>

    <!-- Hero -->
    <div class="sf-hero" style="margin-bottom:20px;">
        <div class="sf-hero-stat">
            <div class="h-val"><?= $total_users ?></div>
            <div class="h-lbl">Total Users</div>
        </div>
        <div class="sf-hero-divider"></div>
        <div class="sf-hero-stat">
            <div class="h-val"><?= $total_admins ?></div>
            <div class="h-lbl">Admins</div>
        </div>
        <div class="sf-hero-divider"></div>
        <div class="sf-hero-stat">
            <div class="h-val"><?= $total_staff ?></div>
            <div class="h-lbl">Staff</div>
        </div>
        <div class="sf-hero-divider"></div>
        <div class="sf-hero-stat">
            <div class="h-val" style="color:<?= $total_locked > 0 ? '#fca5a5' : '#fff' ?>;"><?= $total_locked ?></div>
            <div class="h-lbl">Locked</div>
        </div>
    </div>

    <div class="sf-card">
        <div class="sf-card-header">
            <h6><i class="bi bi-person-badge"></i> User Accounts</h6>
            <a href="add_user.php" class="sf-btn sf-btn-primary sf-btn-sm">
                <i class="bi bi-plus-circle"></i> Add User
            </a>
        </div>

        <div class="sf-table-wrap">
            <table class="sf-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php while ($user = $users->fetch_assoc()):
                    $locked = (int)$user['is_locked'] === 1;
                ?>
                    <tr style="<?= $locked ? 'background:#fff4f4;' : '' ?>">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <div style="width:34px;height:34px;border-radius:10px;background:linear-gradient(135deg,<?= $locked ? '#7f1d1d,#dc2626' : '#1a1f5e,#2a3180' ?>);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:.8rem;flex-shrink:0;">
                                    <?= strtoupper(substr($user['name'],0,2)) ?>
                                </div>
                                <div class="fw-semibold" style="color:#1a1f5e;">
                                    <?= htmlspecialchars($user['name']) ?>
                                    <?php if ($locked): ?>
                                        <i class="bi bi-lock-fill ms-1" style="color:#dc2626;font-size:.8rem;" title="Account locked"></i>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td style="color:#6b7280;"><?= htmlspecialchars($user['email']) ?></td>
                        <td>
                            <span class="sf-badge <?= $user['role']==='admin' ? 'sfb-danger' : 'sfb-info' ?>">
                                <?= ucfirst($user['role']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($locked): ?>
                                <span class="sf-badge" style="background:#fff1f2;color:#dc2626;">
                                    <i class="bi bi-lock-fill me-1"></i>Locked
                                </span>
                            <?php else: ?>
                                <span class="sf-badge" style="background:#dcfce7;color:#15803d;">
                                    <i class="bi bi-unlock-fill me-1"></i>Active
                                </span>
                            <?php endif; ?>
                        </td>
                        <td style="color:#9ca3af;font-size:.75rem;white-space:nowrap;">
                            <?= date('d M Y', strtotime($user['created_at'])) ?>
                        </td>
                        <td class="text-center">
                            <div style="display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:center;">
                                <a href="edit_user.php?id=<?= $user['id'] ?>" class="sf-btn sf-btn-warning sf-btn-sm">
                                    <i class="bi bi-pencil"></i> Edit
                                </a>
                                <?php if ($locked): ?>
                                <a href="unlock_user.php?id=<?= $user['id'] ?>"
                                   class="sf-btn sf-btn-sm"
                                   style="background:#15803d;color:#fff;"
                                   onclick="return confirm('Unlock account for <?= htmlspecialchars(addslashes($user['name'])) ?>?')">
                                    <i class="bi bi-unlock-fill"></i> Unlock
                                </a>
                                <?php endif; ?>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                <a href="delete_user.php?id=<?= $user['id'] ?>"
                                   class="sf-btn sf-btn-danger sf-btn-sm"
                                   onclick="return confirm('Delete this user permanently?')">
                                    <i class="bi bi-trash"></i> Delete
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
