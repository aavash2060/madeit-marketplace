<?php
// /madeit/admin/dashboard.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$adminName = htmlspecialchars($_SESSION['name'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

/*─────────────────────────────────────────────────────────────
  Helpers
──────────────────────────────────────────────────────────────*/
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function db_has_col(PDO $pdo, string $table, string $col): bool {
  $q = $pdo->prepare("
    SELECT 1
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    LIMIT 1
  ");
  $q->execute([$table, $col]);
  return (bool)$q->fetchColumn();
}

// Build a safe price expression for order_items with graceful fallback
function price_expr(PDO $pdo): string {
  $candidates = [];
  foreach (['price_at_purchase','unit_price','price','item_price'] as $col) {
    if (db_has_col($pdo, 'order_items', $col)) $candidates[] = "oi.$col";
  }
  return $candidates ? ('COALESCE('.implode(', ', $candidates).', p.price, 0)') : 'COALESCE(p.price,0)';
}
$priceExpr = price_expr($pdo);

// Badge helper (uses your bdg-* classes in admin-dashboard.css)
function status_badge(string $s): string {
  $s = strtolower(trim($s));
  if ($s === '') $s = 'pending';
  $map = [
    'pending'    => 'bdg-yellow',
    'paid'       => 'bdg-blue',
    'processing' => 'bdg-blue',
    'shipped'    => 'bdg-blue',
    'delivered'  => 'bdg-green',
    'completed'  => 'bdg-green',
    'cancelled'  => 'bdg-red',
    'refunded'   => 'bdg-red',
  ];
  $cls = $map[$s] ?? 'bdg-gray';
  return '<span class="badge '.$cls.'">'.ucfirst($s).'</span>';
}

/*─────────────────────────────────────────────────────────────
  Periods
──────────────────────────────────────────────────────────────*/
$today      = date('Y-m-d');
$monthStart = date('Y-m-01');
$topStart   = date('Y-m-d', strtotime('-30 days'));

/*─────────────────────────────────────────────────────────────
  Core counts
──────────────────────────────────────────────────────────────*/
$totalUsers       = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$totalSellersLive = (int)$pdo->query("SELECT COUNT(*) FROM sellers WHERE approved = 1")->fetchColumn();
$pendingSellers   = (int)$pdo->query("SELECT COUNT(*) FROM sellers WHERE approved = 0")->fetchColumn();
$totalProducts    = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$totalOrdersAll   = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();

/*─────────────────────────────────────────────────────────────
  Revenue (lifetime) from orders.total_amount (paid+completed)
──────────────────────────────────────────────────────────────*/
$totalRevenue = (float)$pdo->query("
  SELECT IFNULL(SUM(total_amount),0)
  FROM orders
  WHERE status IN ('paid','completed')
")->fetchColumn();

$paidOrderCount = (int)$pdo->query("
  SELECT COUNT(*)
  FROM orders
  WHERE status IN ('paid','completed')
")->fetchColumn();

/*─────────────────────────────────────────────────────────────
  Month GMV from items (paid+completed)
──────────────────────────────────────────────────────────────*/
$gmvMonthStmt = $pdo->prepare("
  SELECT IFNULL(SUM(oi.quantity * {$priceExpr}),0) AS gmv
  FROM order_items oi
  JOIN orders o   ON o.id = oi.order_id
  JOIN products p ON p.id = oi.product_id
  WHERE o.status IN ('paid','completed')
    AND DATE(o.created_at) BETWEEN ? AND ?
");
$gmvMonthStmt->execute([$monthStart, $today]);
$gmvMonth = (float)$gmvMonthStmt->fetchColumn();

$ordMonthStmt = $pdo->prepare("
  SELECT COUNT(*)
  FROM orders
  WHERE status IN ('paid','completed')
    AND DATE(created_at) BETWEEN ? AND ?
");
$ordMonthStmt->execute([$monthStart, $today]);
$ordersMonth = (int)$ordMonthStmt->fetchColumn();

// AOVs
$aovLifetime = $paidOrderCount > 0 ? $totalRevenue / $paidOrderCount : 0.0;
$aovMonth    = $ordersMonth   > 0 ? $gmvMonth     / $ordersMonth   : 0.0;

/*─────────────────────────────────────────────────────────────
  Latest orders (10) — normalize status for display
──────────────────────────────────────────────────────────────*/
$latestStmt = $pdo->query("
  SELECT
    o.id,
    o.total_amount,
    LOWER(COALESCE(NULLIF(TRIM(o.status), ''), 'pending')) AS status,
    o.payment_method,
    o.created_at,
    u.name  AS customer_name,
    u.email AS customer_email
  FROM orders o
  LEFT JOIN users u ON u.id = o.user_id
  ORDER BY o.created_at DESC, o.id DESC
  LIMIT 10
");
$latestOrders = $latestStmt->fetchAll(PDO::FETCH_ASSOC);

/*─────────────────────────────────────────────────────────────
  Top products (last 30 days) using safe price expr
──────────────────────────────────────────────────────────────*/
$topStmt = $pdo->prepare("
  SELECT p.id, p.name,
         SUM(oi.quantity)                              AS units,
         SUM(oi.quantity * {$priceExpr})               AS revenue
  FROM order_items oi
  JOIN orders o   ON o.id = oi.order_id
  JOIN products p ON p.id = oi.product_id
  WHERE o.status IN ('paid','completed')
    AND DATE(o.created_at) BETWEEN ? AND ?
  GROUP BY p.id, p.name
  ORDER BY units DESC
  LIMIT 8
");
$topStmt->execute([$topStart, $today]);
$topProducts = $topStmt->fetchAll(PDO::FETCH_ASSOC);

/*─────────────────────────────────────────────────────────────
  Pending sellers (5)
──────────────────────────────────────────────────────────────*/
$pndStmt = $pdo->query("
  SELECT s.id, s.shop_name, s.user_id, u.name AS user_name, u.email
  FROM sellers s
  LEFT JOIN users u ON u.id = s.user_id
  WHERE s.approved = 0
  ORDER BY s.id DESC
  LIMIT 5
");
$pendingSellerRows = $pndStmt->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-dashboard">
  <div class="dashboard-header">
    <div>
      <h1>Admin Dashboard</h1>
      <p>Welcome, <?= $adminName ?>. Here’s what’s happening across the marketplace.</p>
    </div>
    <div class="section-links">
      <a href="manage-users.php" class="btn-link">👤 Users</a>
      <a href="manage-products.php" class="btn-link">📦 Products</a>
      <a href="manage-orders.php" class="btn-link">🧾 Orders</a>
      <a href="manage-reports.php" class="btn-link">📊 Reports</a>
      <a href="manage-promotions.php" class="btn-link">🎁 Promotions</a>
      <a href="settings.php" class="btn-link">⚙️ Settings</a>
      <a href="sitemap.php" class="btn-link">Target</a>
      <a href="/madeit/site-map.php" class="btn-link">Sitemap</a>
    </div>
  </div>

  <!-- KPI ROW -->
  <div class="kpi-grid">
    <div class="kpi"><h2><?= number_format($totalUsers) ?></h2><p>Registered Customers</p></div>
    <div class="kpi"><h2><?= number_format($totalSellersLive) ?></h2><p>Active Sellers</p></div>
    <div class="kpi"><h2><?= number_format($pendingSellers) ?></h2><p>Pending Seller Approvals</p></div>
    <div class="kpi"><h2><?= number_format($totalProducts) ?></h2><p>Listed Products</p></div>
    <div class="kpi"><h2><?= number_format($totalOrdersAll) ?></h2><p>Total Orders (All)</p></div>
    <div class="kpi"><h2>$<?= number_format($totalRevenue, 2) ?></h2><p>Revenue (Paid+Completed)</p></div>
  </div>

  <!-- KPI ROW 2 -->
  <div class="kpi-grid secondary">
    <div class="kpi"><h2>$<?= number_format($gmvMonth, 2) ?></h2><p>GMV This Month</p></div>
    <div class="kpi"><h2><?= number_format($ordersMonth) ?></h2><p>Paid Orders This Month</p></div>
    <div class="kpi"><h2>$<?= number_format($aovMonth, 2) ?></h2><p>AOV (This Month)</p></div>
  </div>

  <div class="columns">
    <!-- Left: Latest Orders -->
    <div class="card">
      <h3>Latest Orders</h3>
      <table class="table">
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer</th>
            <th>Total</th>
            <th>Payment</th>
            <th>Status</th>
            <th>Placed</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($latestOrders)): ?>
            <tr><td colspan="7">No recent orders.</td></tr>
          <?php else: foreach ($latestOrders as $o): ?>
            <tr>
              <td>#<?= (int)$o['id'] ?></td>
              <td>
                <?= h($o['customer_name'] ?? '—') ?><br>
                <span class="small"><?= h($o['customer_email'] ?? '') ?></span>
              </td>
              <td>$<?= number_format((float)$o['total_amount'], 2) ?></td>
              <td><?= h(ucfirst((string)$o['payment_method'])) ?></td>
              <td><?= status_badge((string)$o['status']) ?></td>
              <td><?= h(date('Y-m-d H:i', strtotime($o['created_at']))) ?></td>
              <td><a class="btn-link" href="view-order.php?id=<?= (int)$o['id'] ?>">View</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <div style="margin-top:10px;">
        <a class="btn-link" href="manage-orders.php">View all orders</a>
      </div>
    </div>

    <!-- Right: Pending Sellers -->
    <div class="card">
      <h3>Pending Sellers</h3>
      <table class="table">
        <thead>
          <tr>
            <th>Shop</th>
            <th>Owner</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($pendingSellerRows)): ?>
            <tr><td colspan="3">No pending sellers.</td></tr>
          <?php else: foreach ($pendingSellerRows as $s): ?>
            <tr>
              <td><?= h($s['shop_name'] ?? '—') ?></td>
              <td>
                <?= h($s['user_name'] ?? '—') ?><br>
                <span class="small"><?= h($s['email'] ?? '') ?></span>
              </td>
              <td><a class="btn-link" href="manage-users.php?q=<?= urlencode($s['email'] ?? '') ?>">Review</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <div style="margin-top:10px;">
        <a class="btn-link" href="manage-users.php">Manage users & sellers</a>
      </div>
    </div>
  </div>

  <div class="card" style="margin-top:16px;">
    <h3>Top Products (Last 30 Days)</h3>
    <table class="table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Product</th>
          <th>Units Sold</th>
          <th>Revenue</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($topProducts)): ?>
          <tr><td colspan="4">No paid/completed sales in the last 30 days.</td></tr>
        <?php else: foreach ($topProducts as $tp): ?>
          <tr>
            <td><?= (int)$tp['id'] ?></td>
            <td><?= h($tp['name']) ?></td>
            <td><?= (int)$tp['units'] ?></td>
            <td>$<?= number_format((float)$tp['revenue'], 2) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
    <div style="margin-top:10px;">
      <a class="btn-link" href="manage-reports.php">Open Reports & CSV</a>
    </div>
  </div>
</section>
