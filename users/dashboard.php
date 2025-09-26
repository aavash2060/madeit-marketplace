<?php
// /madeit/users/dashboard.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: /madeit/auth/login.php');
    exit;
}

$userId   = (int)$_SESSION['user_id'];
$userName = $_SESSION['name'] ?? 'User';

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function col_exists(PDO $pdo, string $table, string $col): bool {
  $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE()
                        AND TABLE_NAME = ?
                        AND COLUMN_NAME = ?
                      LIMIT 1");
  $q->execute([$table, $col]);
  return (bool)$q->fetchColumn();
}

try {
    // Orders count
    $st = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
    $st->execute([$userId]);
    $orderCount = (int)$st->fetchColumn();

    // Favorites/Wishlist count (use favorites table; fall back to wishlist if needed)
    if (col_exists($pdo, 'favorites', 'user_id')) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ?");
    } else {
        $st = $pdo->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
    }
    $st->execute([$userId]);
    $wishlistCount = (int)$st->fetchColumn();

    // Profile update needed? (if last update > 6 months)
    $dateCol = col_exists($pdo, 'users', 'updated_at') ? 'updated_at' : 'created_at';
    $st = $pdo->prepare("SELECT {$dateCol} FROM users WHERE id = ?");
    $st->execute([$userId]);
    $lastUpdated = $st->fetchColumn();
    $profileUpdateNeeded = ($lastUpdated && (strtotime($lastUpdated) < strtotime('-6 months'))) ? 1 : 0;

    // Recent orders
    $st = $pdo->prepare("
        SELECT id, status, total_amount, created_at
        FROM orders
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $st->execute([$userId]);
    $recentOrders = $st->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $orderCount = $wishlistCount = $profileUpdateNeeded = 0;
    $recentOrders = [];
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <div class="dashboard-header">
    <h1>My Dashboard</h1>
    <p>Welcome, <?= h($userName) ?>. Manage your account, orders, and favorites.</p>
  </div>

  <!-- STAT CARDS -->
  <div class="dashboard-stats">
    <div class="stat-card" tabindex="0">
      <h2><?= (int)$orderCount ?></h2>
      <p>Total Orders</p>
    </div>
    <div class="stat-card" tabindex="0">
      <h2><?= (int)$wishlistCount ?></h2>
      <p>Favorites</p>
    </div>
    <div class="stat-card" tabindex="0">
      <h2><?= (int)$profileUpdateNeeded ?></h2>
      <p>Profile Updates Needed</p>
      <?php if ($profileUpdateNeeded): ?>
        <div style="margin-top:8px;">
          <span class="badge orange">Update recommended</span>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- QUICK ACTIONS -->
  <div class="dashboard-actions">
    <h3>Quick Actions</h3>
    <div class="action-buttons">
      <a href="/madeit/users/orders.php" class="btn">📦 My Orders</a>
      <a href="/madeit/users/wishlist.php" class="btn">❤️ Favorites</a>
      <a href="/madeit/users/profile.php" class="btn">👤 Edit Profile</a>
      <a href="/madeit/index.php" class="btn">🛍 Continue Shopping</a>
    </div>
  </div>

  <!-- RECENT ORDERS -->
  <h3 style="margin-top:32px;">Recent Orders</h3>
  <div style="overflow:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Order #</th>
          <th>Date</th>
          <th>Status</th>
          <th>Total</th>
          <th>View</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentOrders)): ?>
          <tr><td colspan="5">You have no recent orders.</td></tr>
        <?php else: ?>
          <?php foreach ($recentOrders as $o): ?>
            <?php
              $status = strtolower((string)$o['status']);
              // Map to existing badge colors in admin-dashboard.css
              $badgeClass = 'badge';
              if (in_array($status, ['delivered','completed','paid'], true)) {
                  $badgeClass .= ' green';
              } elseif (in_array($status, ['processing','shipped','pending'], true)) {
                  $badgeClass .= ' orange';
              } elseif ($status === 'cancelled') {
                  $badgeClass .= ' red';
              }
            ?>
            <tr>
              <td>#<?= (int)$o['id'] ?></td>
              <td><?= h(date('Y-m-d H:i', strtotime($o['created_at']))) ?></td>
              <td><span class="<?= $badgeClass ?>"><?= h(ucfirst($status)) ?></span></td>
              <td>$<?= number_format((float)$o['total_amount'], 2) ?></td>
              <td><a class="btn-sm" href="/madeit/users/order-details.php?id=<?= (int)$o['id'] ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- SUPPORT -->
  <div class="card" style="margin-top:24px;">
    <p>Need help with an order, delivery, or returns? <a href="/madeit/help.php">Contact Support</a></p>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
