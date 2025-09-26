<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

include '../includes/header.php';

/*
  Pull users with any linked seller profile:
  - users.status:   'active' | 'pending' | 'suspended' (your existing values)
  - sellers.approved: 0/1 (admin controls this)
*/
$sql = "
SELECT
  u.id                               AS user_id,
  COALESCE(u.name, '')               AS user_name,
  u.email                            AS user_email,
  COALESCE(u.role, 'customer')       AS user_role,
  COALESCE(u.status, 'active')       AS user_status,
  u.created_at                       AS user_created_at,
  s.id                               AS seller_id,
  COALESCE(s.shop_name, s.name, CONCAT('Seller #', s.id)) AS seller_name,
  s.approved                         AS seller_approved
FROM users u
LEFT JOIN sellers s ON s.user_id = u.id
ORDER BY u.created_at DESC, u.id DESC
";
$users = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
?>

<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Manage Users & Sellers</h1>
  <p>View accounts, approve sellers, and manage access.</p>

  <table class="admin-table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Name / Email</th>
        <th>Role</th>
        <th>Seller</th>
        <th>Seller Status</th>
        <th>Account Status</th>
        <th>Registered</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <?php
        $uid           = (int)$u['user_id'];
        $sellerId      = $u['seller_id'] ? (int)$u['seller_id'] : 0;
        $userRole      = strtolower($u['user_role'] ?? 'customer');
        $userStatus    = strtolower($u['user_status'] ?? 'active');
        $sellerApproved = is_null($u['seller_approved']) ? null : (int)$u['seller_approved'];

        $sellerStatusLabel = '—';
        if (!is_null($sellerApproved)) {
          $sellerStatusLabel = $sellerApproved === 1 ? 'Approved' : 'Pending';
        }

        $accountStatusLabel = ucfirst($userStatus);

        // Badges (optional CSS classes in your admin-dashboard.css)
        $sellerBadgeClass  = is_null($sellerApproved) ? 'badge' : ($sellerApproved ? 'badge green' : 'badge orange');
        $accountBadgeClass = ($userStatus === 'suspended') ? 'badge red' : ($userStatus === 'pending' ? 'badge orange' : 'badge green');
      ?>
      <tr>
        <td><?= $uid ?></td>
        <td>
          <div><?= htmlspecialchars($u['user_name'] ?: '—') ?></div>
          <small style="color:#666;"><?= htmlspecialchars($u['user_email']) ?></small>
        </td>
        <td><?= htmlspecialchars(ucfirst($userRole)) ?></td>
        <td>
          <?php if ($sellerId): ?>
            <?= htmlspecialchars($u['seller_name'] ?? '—') ?>
            <!-- Optional: link to a public seller page if you have one -->
            <!-- <div><a href="/madeit/seller.php?id=<?= $sellerId ?>" target="_blank">View</a></div> -->
          <?php else: ?>
            <span class="muted">No seller profile</span>
          <?php endif; ?>
        </td>
        <td><span class="<?= $sellerBadgeClass ?>"><?= htmlspecialchars($sellerStatusLabel) ?></span></td>
        <td><span class="<?= $accountBadgeClass ?>"><?= htmlspecialchars($accountStatusLabel) ?></span></td>
        <td><?= $u['user_created_at'] ? date('Y-m-d', strtotime($u['user_created_at'])) : '-' ?></td>
        <td style="white-space:nowrap;">
          <?php if ($sellerId && $sellerApproved === 0): ?>
            <!-- Approve Seller -->
            <a class="btn-sm" href="approve-seller.php?seller_id=<?= $sellerId ?>">Approve Seller</a>
          <?php elseif ($sellerId && $sellerApproved === 1): ?>
            <!-- Unapprove Seller -->
            <a class="btn-sm red" href="unapprove-seller.php?seller_id=<?= $sellerId ?>">Unapprove</a>
          <?php endif; ?>

          <?php if ($userStatus !== 'suspended'): ?>
            <a class="btn-sm red" href="suspend-user.php?id=<?= $uid ?>" onclick="return confirm('Suspend this user?');">Suspend</a>
          <?php else: ?>
            <a class="btn-sm" href="unsuspend-user.php?id=<?= $uid ?>">Unsuspend</a>
          <?php endif; ?>

          <a class="btn-sm" href="reset-password.php?id=<?= $uid ?>">Reset Password</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php include '../includes/footer.php'; ?>
