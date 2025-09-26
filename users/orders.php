<?php
// /madeit/users/orders.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) {
  header('Location: /madeit/auth/login.php');
  exit;
}

$userId = (int)$_SESSION['user_id'];

// Allowed statuses for filter UI
$validStatuses = ['all','pending','paid','processing','shipped','delivered','cancelled','completed'];
$status = strtolower(trim($_GET['status'] ?? 'all'));
if (!in_array($status, $validStatuses, true)) $status = 'all';

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// Prefer captured item price; fall back to product price
function priceExpr(PDO $pdo): string {
  $parts = [];
  foreach (['price_at_purchase','unit_price','price','item_price'] as $col) {
    $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE()
                          AND TABLE_NAME='order_items'
                          AND COLUMN_NAME=? LIMIT 1");
    $q->execute([$col]);
    if ($q->fetchColumn()) $parts[] = "oi.$col";
  }
  return $parts ? ('COALESCE('.implode(', ', $parts).', p.price, 0)') : 'COALESCE(p.price,0)';
}
$priceExpr = priceExpr($pdo);

// Build WHERE (case-insensitive status filter; trims and handles nulls)
$params = [$userId];
$where  = "o.user_id = ?";
if ($status !== 'all') {
  $where .= " AND LOWER(TRIM(COALESCE(o.status,''))) = ?";
  $params[] = $status;
}

// Query with normalized status for display (no blanks)
$sql = "
  SELECT 
    o.id,
    LOWER(COALESCE(NULLIF(TRIM(o.status), ''), 'pending')) AS status,
    o.created_at,
    o.total_amount,
    COUNT(oi.id)                                   AS line_count,
    COALESCE(SUM(oi.quantity),0)                   AS items_count,
    COALESCE(SUM(oi.quantity * {$priceExpr}),0.00) AS subtotal
  FROM orders o
  LEFT JOIN order_items oi ON oi.order_id = o.id
  LEFT JOIN products p     ON p.id = oi.product_id
  WHERE $where
  GROUP BY o.id
  ORDER BY o.created_at DESC
  LIMIT 200
";
$st = $pdo->prepare($sql);
$st->execute($params);
$orders = $st->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <div class="dashboard-header" style="text-align:left;">
    <h1>My Orders</h1>
    <p class="small">View your order history, filter by status, and open details.</p>
  </div>

  <!-- Filter -->
  <form method="get" class="admin-form" style="margin: 10px 0 20px;">
    <label>
      Status
      <select name="status" onchange="this.form.submit()">
        <?php foreach ($validStatuses as $opt): ?>
          <option value="<?= h($opt) ?>" <?= $opt===$status?'selected':'' ?>>
            <?= ucfirst($opt) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if ($status!=='all'): ?>
      <a class="btn-sm" href="/madeit/users/orders.php">Reset</a>
    <?php endif; ?>
  </form>

  <!-- Table -->
  <div style="overflow:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Order #</th>
          <th>Date</th>
          <th>Status</th>
          <th>Items</th>
          <th>Subtotal</th>
          <th>Total</th>
          <th>View</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$orders): ?>
          <tr><td colspan="7">No orders found.</td></tr>
        <?php else: ?>
          <?php foreach ($orders as $o): ?>
            <?php
              $stLower = is_string($o['status']) ? strtolower($o['status']) : '';
              if ($stLower === '' || $stLower === null) { $stLower = 'pending'; } // final safety

              // Map to your defined badge colors (green / orange / red)
              $badge = 'badge';
              if (in_array($stLower, ['delivered','completed','paid'], true)) {
                $badge .= ' green';
              } elseif (in_array($stLower, ['pending','processing','shipped'], true)) {
                $badge .= ' orange';
              } elseif ($stLower === 'cancelled') {
                $badge .= ' red';
              }
            ?>
            <tr>
              <td>#<?= (int)$o['id'] ?></td>
              <td><?= h(date('Y-m-d H:i', strtotime($o['created_at']))) ?></td>
              <td><span class="<?= $badge ?>"><?= h(ucfirst($stLower)) ?></span></td>
              <td><?= (int)($o['items_count'] ?? 0) ?></td>
              <td>$<?= number_format((float)($o['subtotal'] ?? 0), 2) ?></td>
              <td>$<?= number_format((float)$o['total_amount'], 2) ?></td>
              <td><a class="btn-sm" href="/madeit/users/order-details.php?id=<?= (int)$o['id'] ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
