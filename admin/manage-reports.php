
<?php
// /madeit/admin/manage-reports.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

/* -----------------------------
   Filters (dates)
------------------------------*/
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date   = $_GET['end_date']   ?? date('Y-m-d');

$start_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) ? $start_date : date('Y-m-01');
$end_date   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)   ? $end_date   : date('Y-m-d');

/* -----------------------------
   Safe price expression builder
------------------------------*/
function db_has_column(PDO $pdo, string $table, string $column): bool {
  $sql = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = ?
            AND COLUMN_NAME = ?
          LIMIT 1";
  $q = $pdo->prepare($sql);
  $q->execute([$table, $column]);
  return (bool)$q->fetchColumn();
}

$priceCandidates = [];
// Prefer price_at_purchase first
if (db_has_column($pdo, 'order_items', 'price_at_purchase')) $priceCandidates[] = 'oi.price_at_purchase';
if (db_has_column($pdo, 'order_items', 'unit_price'))        $priceCandidates[] = 'oi.unit_price';
if (db_has_column($pdo, 'order_items', 'price'))             $priceCandidates[] = 'oi.price';
if (db_has_column($pdo, 'order_items', 'item_price'))        $priceCandidates[] = 'oi.item_price';

// Build COALESCE(...) fallback chain, finally to product price
$priceExpr = $priceCandidates
  ? ('COALESCE(' . implode(', ', $priceCandidates) . ', p.price, 0)')
  : 'COALESCE(p.price,0)';

/* -----------------------------
   CSV Export (Top Products)
------------------------------*/
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment;filename=top-products-'.date('Ymd-His').'.csv');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Product ID', 'Product', 'Units Sold', 'Revenue']);

    $sql = "
      SELECT p.id, p.name,
             SUM(oi.quantity) AS total_quantity,
             SUM(oi.quantity * {$priceExpr}) AS revenue
      FROM order_items oi
      JOIN products p ON oi.product_id = p.id
      JOIN orders o   ON o.id = oi.order_id
      WHERE o.status IN ('paid','completed')
        AND DATE(o.created_at) BETWEEN ? AND ?
      GROUP BY p.id, p.name
      ORDER BY total_quantity DESC
      LIMIT 500
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$start_date, $end_date]);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($out, [
          (int)$r['id'],
          $r['name'],
          (int)$r['total_quantity'],
          number_format((float)$r['revenue'], 2, '.', '')
        ]);
    }
    exit;
}

/* -----------------------------
   Summary metrics
------------------------------*/
// Revenue (using orders totals, consistent with accounting)
$revOrdersStmt = $pdo->prepare("
  SELECT IFNULL(SUM(total_amount),0)
  FROM orders
  WHERE status IN ('paid','completed')
    AND DATE(created_at) BETWEEN ? AND ?
");
$revOrdersStmt->execute([$start_date, $end_date]);
$totalRevenue = (float)$revOrdersStmt->fetchColumn();

// Paid/completed orders count
$ordersStmt = $pdo->prepare("
  SELECT COUNT(*)
  FROM orders
  WHERE status IN ('paid','completed')
    AND DATE(created_at) BETWEEN ? AND ?
");
$ordersStmt->execute([$start_date, $end_date]);
$totalOrders = (int)$ordersStmt->fetchColumn();

// AOV (average order value)
$aov = $totalOrders > 0 ? ($totalRevenue / $totalOrders) : 0.0;

/* -----------------------------
   Top-selling products (units + revenue via safe expression)
------------------------------*/
$topProductsStmt = $pdo->prepare("
  SELECT p.id, p.name,
         SUM(oi.quantity) AS total_quantity,
         SUM(oi.quantity * {$priceExpr}) AS revenue
  FROM order_items oi
  JOIN products p ON oi.product_id = p.id
  JOIN orders o   ON o.id = oi.order_id
  WHERE o.status IN ('paid','completed')
    AND DATE(o.created_at) BETWEEN ? AND ?
  GROUP BY p.id, p.name
  ORDER BY total_quantity DESC
  LIMIT 8
");
$topProductsStmt->execute([$start_date, $end_date]);
$topProducts = $topProductsStmt->fetchAll(PDO::FETCH_ASSOC);

include '../includes/header.php';

// helper
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">


<section class="admin-section">
  <div class="dashboard-header">
    <div>
      <h1>Reports & Analytics</h1>
      <p>Paid/Completed orders between <?= h($start_date) ?> and <?= h($end_date) ?>.</p>
    </div>
    <div>
      <a class="btn-link" href="dashboard.php">← Dashboard</a>
    </div>
  </div>

  <!-- Filters -->
  <form method="GET" class="filters">
    <label>From <input type="date" name="start_date" value="<?= h($start_date) ?>"></label>
    <label>To <input type="date" name="end_date" value="<?= h($end_date) ?>"></label>
    <button type="submit" class="btn-sm">Apply</button>
    <a class="btn-link" href="?start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>&export=csv">⬇️ Export Top Products CSV</a>
  </form>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="kpi">
      <h2>$<?= number_format($totalRevenue, 2) ?></h2>
      <p>Revenue (Paid+Completed)</p>
      <div class="small">From orders.total_amount</div>
    </div>
    <div class="kpi">
      <h2><?= number_format($totalOrders) ?></h2>
      <p>Paid Orders</p>
      <div class="small">Count of orders in range</div>
    </div>
    <div class="kpi">
      <h2>$<?= number_format($aov, 2) ?></h2>
      <p>AOV</p>
      <div class="small">Revenue / Paid Orders</div>
    </div>
  </div>

  <!-- Top Products -->
  <div class="card">
    <h3>Top-Selling Products</h3>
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
          <tr><td colspan="4">No sales in this date range.</td></tr>
        <?php else: ?>
          <?php foreach ($topProducts as $p): ?>
            <tr>
              <td><?= (int)$p['id'] ?></td>
              <td><?= h($p['name']) ?></td>
              <td><?= (int)$p['total_quantity'] ?></td>
              <td>$<?= number_format((float)$p['revenue'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
    <div class="small" style="margin-top:8px;">
      Revenue uses line price fallback: <code>price_at_purchase → unit_price → price → products.price</code>.
    </div>
  </div>
</section>


