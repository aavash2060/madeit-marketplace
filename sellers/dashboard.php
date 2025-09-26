<?php
// /madeit/sellers/dashboard.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: /madeit/index.php');
    exit;
}

$userId   = (int)($_SESSION['user_id'] ?? 0);
$userName = $_SESSION['name'] ?? 'Seller';

/* ─────────────────────────────────────────────────────────────
   Seller profile
───────────────────────────────────────────────────────────── */
$stmt = $pdo->prepare("SELECT id, shop_name, name, approved, commission_rate FROM sellers WHERE user_id = ? LIMIT 1");
$stmt->execute([$userId]);
$seller = $stmt->fetch(PDO::FETCH_ASSOC);

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

if (!$seller) {
    // Minimal registration (collect seller.name + shop_name)
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name     = trim($_POST['name'] ?? '');
        $shopName = trim($_POST['shop_name'] ?? '');
        if ($name === '' || $shopName === '') {
            $error = "Please enter both your name and shop name.";
        } else {
            $ins = $pdo->prepare("INSERT INTO sellers (user_id, name, shop_name, approved) VALUES (?, ?, ?, 0)");
            $ins->execute([$userId, $name, $shopName]);
            header('Location: /madeit/sellers/dashboard.php');
            exit;
        }
    }
    include __DIR__ . '/../includes/header.php';
    ?>
    <link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css" />
    <section class="admin-section" style="display:flex;justify-content:center;align-items:center;">
      <div style="max-width:480px;width:100%;">
        <h1>Register as a Seller</h1>
        <?php if ($error): ?><p class="error-msg"><?= h($error) ?></p><?php endif; ?>
        <form method="POST" class="admin-form" style="margin-top:10px;">
          <label>Your Name
            <input type="text" name="name" required value="<?= h($userName) ?>">
          </label>
          <label>Shop Name
            <input type="text" name="shop_name" required>
          </label>
          <button type="submit">Register</button>
        </form>
      </div>
    </section>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$sellerId = (int)$seller['id'];

/* ─────────────────────────────────────────────────────────────
   Quick counts (overall)
───────────────────────────────────────────────────────────── */
$st = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ?");
$st->execute([$sellerId]);
$totalProducts = (int)$st->fetchColumn();

$ord = $pdo->prepare("
  SELECT COUNT(DISTINCT o.id)
  FROM orders o
  JOIN order_items oi ON oi.order_id = o.id
  JOIN products p     ON p.id = oi.product_id
  WHERE p.seller_id = ?
");
$ord->execute([$sellerId]);
$totalOrders = (int)$ord->fetchColumn();

/* ─────────────────────────────────────────────────────────────
   Reporting & Analytics (with safe revenue expression)
───────────────────────────────────────────────────────────── */
$group = $_GET['group'] ?? 'daily';
$allowedGroups = ['daily','weekly','monthly'];
if (!in_array($group, $allowedGroups, true)) $group = 'daily';

$defaultFrom = date('Y-m-d', strtotime('-30 days'));
$defaultTo   = date('Y-m-d');

$from = $_GET['from'] ?? $defaultFrom;
$to   = $_GET['to']   ?? $defaultTo;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = $defaultFrom;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = $defaultTo;

switch ($group) {
  case 'weekly':
    $bucketExpr = "DATE_FORMAT(o.created_at, '%x-W%v')";
    $bucketLabel = 'Week';
    break;
  case 'monthly':
    $bucketExpr = "DATE_FORMAT(o.created_at, '%Y-%m')";
    $bucketLabel = 'Month';
    break;
  case 'daily':
  default:
    $bucketExpr = "DATE(o.created_at)";
    $bucketLabel = 'Date';
    break;
}

function db_has_column(PDO $pdo, string $table, string $column): bool {
  $q = $pdo->prepare("
    SELECT 1
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    LIMIT 1
  ");
  $q->execute([$table, $column]);
  return (bool)$q->fetchColumn();
}

$priceParts = [];
if (db_has_column($pdo, 'order_items', 'price_at_purchase')) $priceParts[] = 'oi.price_at_purchase';
if (db_has_column($pdo, 'order_items', 'unit_price'))        $priceParts[] = 'oi.unit_price';
if (db_has_column($pdo, 'order_items', 'price'))             $priceParts[] = 'oi.price';
if (db_has_column($pdo, 'order_items', 'item_price'))        $priceParts[] = 'oi.item_price';
$priceExpr = $priceParts ? ('COALESCE('.implode(', ', $priceParts).', p.price, 0)') : 'COALESCE(p.price,0)';

$salesSql = "
  SELECT
    {$bucketExpr} AS bucket,
    SUM(oi.quantity * {$priceExpr})     AS revenue,
    SUM(oi.quantity)                    AS units,
    COUNT(DISTINCT o.id)                AS orders
  FROM order_items oi
  JOIN orders o   ON o.id = oi.order_id
  JOIN products p ON p.id = oi.product_id
  WHERE p.seller_id = ?
    AND o.status IN ('paid','completed')
    AND o.created_at BETWEEN ? AND ?
  GROUP BY bucket
  ORDER BY bucket
";
$salesStmt = $pdo->prepare($salesSql);
$salesStmt->execute([$sellerId, $from.' 00:00:00', $to.' 23:59:59']);
$salesRows = $salesStmt->fetchAll(PDO::FETCH_ASSOC);

$totalRevenue = 0.0; $totalUnits = 0; $totalPaidOrders = 0;
foreach ($salesRows as $row) {
  $totalRevenue   += (float)($row['revenue'] ?? 0);
  $totalUnits     += (int)($row['units'] ?? 0);
  $totalPaidOrders+= (int)($row['orders'] ?? 0);
}

$statusSql = "
  SELECT o.status,
         COUNT(DISTINCT o.id)             AS orders,
         SUM(oi.quantity * {$priceExpr})  AS revenue
  FROM order_items oi
  JOIN orders o   ON o.id = oi.order_id
  JOIN products p ON p.id = oi.product_id
  WHERE p.seller_id = ?
    AND o.created_at BETWEEN ? AND ?
  GROUP BY o.status
  ORDER BY orders DESC
";
$statusStmt = $pdo->prepare($statusSql);
$statusStmt->execute([$sellerId, $from.' 00:00:00', $to.' 23:59:59']);
$statusRows = $statusStmt->fetchAll(PDO::FETCH_ASSOC);

$popularSql = "
  SELECT p.id, p.name,
         SUM(oi.quantity)                    AS units,
         SUM(oi.quantity * {$priceExpr})     AS revenue
  FROM order_items oi
  JOIN orders o   ON o.id = oi.order_id
  JOIN products p ON p.id = oi.product_id
  WHERE p.seller_id = ?
    AND o.status IN ('paid','completed')
    AND o.created_at BETWEEN ? AND ?
  GROUP BY p.id, p.name
  ORDER BY units DESC
  LIMIT 10
";
$popularStmt = $pdo->prepare($popularSql);
$popularStmt->execute([$sellerId, $from.' 00:00:00', $to.' 23:59:59']);
$popularRows = $popularStmt->fetchAll(PDO::FETCH_ASSOC);

// Commission preview
$commissionRate = isset($seller['commission_rate']) ? (float)$seller['commission_rate'] : 0.10;
$estCommission  = round($totalRevenue * $commissionRate, 2);
$estPayout      = round($totalRevenue - $estCommission, 2);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <div class="dashboard-header" style="text-align:left;">
    <h1>Seller Dashboard</h1>
    <p>Welcome, <?= h($seller['name'] ?: $userName) ?> — Shop: <strong><?= h($seller['shop_name'] ?? '') ?></strong></p>
    <?php if ((int)($seller['approved'] ?? 0) === 0): ?>
      <p class="error-msg" style="margin-top:6px;">Your seller profile is pending admin approval.</p>
    <?php endif; ?>
  </div>

  <!-- KPI cards -->
  <div class="dashboard-stats">
    <div class="stat-card" tabindex="0">
      <h2><?= $totalProducts ?></h2>
      <p>Total Products</p>
    </div>
    <div class="stat-card" tabindex="0">
      <h2><?= $totalOrders ?></h2>
      <p>Total Orders (All)</p>
    </div>
    <div class="stat-card" tabindex="0">
      <h2>$<?= number_format($totalRevenue, 2) ?></h2>
      <p>Revenue (Paid/Completed)</p>
    </div>
    <div class="stat-card" tabindex="0">
      <h2>$<?= number_format($estPayout, 2) ?></h2>
      <p>Payout after <?= (int)round($commissionRate*100) ?>%</p>
    </div>
  </div>

  <!-- Quick actions -->
  <div class="dashboard-actions">
    <h3>Quick Actions</h3>
    <div class="action-buttons">
      <a href="/madeit/sellers/manage-product.php" class="btn">📦 Manage Products</a>
      <a href="/madeit/sellers/orders.php" class="btn">🧾 Orders</a>
      <a href="/madeit/shop.php" class="btn">🛍 View Shop</a>
      <a href="/madeit/sellers/export_csv.php?type=sales&group=<?= urlencode($group) ?>&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>" class="btn">⬇️ Export Sales CSV</a>
    </div>
  </div>

  <!-- Filters -->
  <form method="GET" class="admin-form" style="margin: 20px 0;">
    <label>Group by
      <select id="group" name="group">
        <option value="daily"   <?= $group==='daily'?'selected':'' ?>>Daily</option>
        <option value="weekly"  <?= $group==='weekly'?'selected':'' ?>>Weekly</option>
        <option value="monthly" <?= $group==='monthly'?'selected':'' ?>>Monthly</option>
      </select>
    </label>
    <label>From
      <input type="date" id="from" name="from" value="<?= h($from) ?>">
    </label>
    <label>To
      <input type="date" id="to" name="to" value="<?= h($to) ?>">
    </label>
    <button class="btn-sm" type="submit">Apply</button>
    <a class="btn-sm" href="/madeit/sellers/dashboard.php">Reset</a>
  </form>

  <!-- Sales by bucket -->
  <h3 style="margin-top: 10px;">Sales by <?= h($bucketLabel) ?></h3>
  <div style="overflow:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th><?= h($bucketLabel) ?></th>
          <th>Revenue</th>
          <th>Units</th>
          <th>Orders</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$salesRows): ?>
          <tr><td colspan="4">No sales in this range.</td></tr>
        <?php else: foreach ($salesRows as $r): ?>
          <tr>
            <td><?= h($r['bucket']) ?></td>
            <td>$<?= number_format((float)($r['revenue'] ?? 0), 2) ?></td>
            <td><?= (int)($r['units'] ?? 0) ?></td>
            <td><?= (int)($r['orders'] ?? 0) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Order status breakdown -->
  <h3 style="margin-top: 26px;">Order Status</h3>
  <div style="overflow:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Status</th>
          <th>Orders</hth>
          <th>Revenue</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$statusRows): ?>
          <tr><td colspan="3">No orders in this range.</td></tr>
        <?php else: foreach ($statusRows as $s): ?>
          <tr>
            <td><?= h(ucfirst($s['status'] ?? 'unknown')) ?></td>
            <td><?= (int)($s['orders'] ?? 0) ?></td>
            <td>$<?= number_format((float)($s['revenue'] ?? 0), 2) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Popular products -->
  <h3 style="margin-top: 26px;">Popular Products (Top 10)</h3>
  <div style="overflow:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Product</th>
          <th>Units</th>
          <th>Revenue</th>
          <th>View</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$popularRows): ?>
          <tr><td colspan="5">No data in this range.</td></tr>
        <?php else: foreach ($popularRows as $p): ?>
          <tr>
            <td><?= (int)$p['id'] ?></td>
            <td><?= h($p['name']) ?></td>
            <td><?= (int)$p['units'] ?></td>
            <td>$<?= number_format((float)$p['revenue'], 2) ?></td>
            <td><a class="btn-sm" href="/madeit/product-details.php?id=<?= (int)$p['id'] ?>" target="_blank">Open</a></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
