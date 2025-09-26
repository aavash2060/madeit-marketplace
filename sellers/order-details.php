
<?php
// /madeit/sellers/order-details.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) { header('Location: /madeit/auth/login.php'); exit; }

// CSRF
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf_token'];

// Helpers
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function table_exists(PDO $pdo, string $tbl): bool {
  $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME=? LIMIT 1");
  $q->execute([$tbl]);
  return (bool)$q->fetchColumn();
}
function priceExpr(PDO $pdo): string {
  $cols = [];
  foreach (['price_at_purchase','unit_price','price','item_price'] as $c) {
    $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='order_items' AND COLUMN_NAME=? LIMIT 1");
    $q->execute([$c]); if ($q->fetchColumn()) $cols[] = "oi.$c";
  }
  return $cols ? ('COALESCE('.implode(', ',$cols).', p.price, 0)') : 'COALESCE(p.price,0)';
}
function badge_class(string $status): string {
  $s = strtolower($status);
  if ($s === 'cancelled') return 'badge red';
  if (in_array($s, ['shipped','delivered','completed'], true)) return 'badge green';
  // pending/paid/processing → orange (as in admin-dashboard.css)
  return 'badge orange';
}

// Seller
$st = $pdo->prepare("SELECT id, shop_name, name FROM sellers WHERE user_id = ? LIMIT 1");
$st->execute([ (int)$_SESSION['user_id'] ]);
$seller = $st->fetch(PDO::FETCH_ASSOC);
if (!$seller) { header('Location: /madeit/sellers/orders.php'); exit; }
$sellerId = (int)$seller['id'];

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) { header('Location: /madeit/sellers/orders.php'); exit; }

$priceExpr = priceExpr($pdo);

// Order header
$oh = $pdo->prepare("
  SELECT o.*, u.name AS customer_name, u.email
  FROM orders o
  LEFT JOIN users u ON u.id = o.user_id
  WHERE o.id = ?
  LIMIT 1
");
$oh->execute([$orderId]);
$order = $oh->fetch(PDO::FETCH_ASSOC);
if (!$order) { header('Location: /madeit/sellers/orders.php'); exit; }

// Ensure this order includes this seller’s items
$chk = $pdo->prepare("
  SELECT COUNT(*) FROM order_items oi
  JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = ? AND p.seller_id = ?
");
$chk->execute([$orderId, $sellerId]);
if ((int)$chk->fetchColumn() === 0) { header('Location: /madeit/sellers/orders.php'); exit; }

// Single- vs multi-seller
$ss = $pdo->prepare("
  SELECT COUNT(DISTINCT p.seller_id)
  FROM order_items oi
  JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = ?
");
$ss->execute([$orderId]);
$isSingleSeller = ((int)$ss->fetchColumn() === 1);

// Seller items
$it = $pdo->prepare("
  SELECT p.id AS product_id, p.name, p.image_url,
         oi.quantity, {$priceExpr} AS unit_price
  FROM order_items oi
  JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = ? AND p.seller_id = ?
");
$it->execute([$orderId, $sellerId]);
$items = $it->fetchAll(PDO::FETCH_ASSOC);

// Seller subtotal
$sellerSubtotal = 0.0;
foreach ($items as $r){ $sellerSubtotal += (float)$r['unit_price'] * (int)$r['quantity']; }

// Optional per-seller status table
$hasOSS = table_exists($pdo, 'order_seller_status');
$oss = null;
if ($hasOSS) {
  $q = $pdo->prepare("SELECT * FROM order_seller_status WHERE order_id=? AND seller_id=?");
  $q->execute([$orderId, $sellerId]);
  $oss = $q->fetch(PDO::FETCH_ASSOC);
}

// Handle POST (status + shipping)
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (empty($_POST['csrf_token']) || !hash_equals($csrf, $_POST['csrf_token'])) {
    $err = 'Security token mismatch.';
  } else {
    $newStatus = strtolower(trim($_POST['status'] ?? ''));
    $allowed = ['processing','shipped','delivered','completed'];
    if (!in_array($newStatus, $allowed, true)) $newStatus = '';

    $carrier  = trim($_POST['shipping_carrier'] ?? '');
    $tracking = trim($_POST['shipping_tracking'] ?? '');
    $eta      = trim($_POST['shipping_eta'] ?? '');

    try {
      $pdo->beginTransaction();

      if ($hasOSS) {
        $up = $pdo->prepare("
          INSERT INTO order_seller_status (order_id, seller_id, status, shipping_carrier, shipping_tracking, shipping_eta)
          VALUES (?, ?, ?, ?, ?, ?)
          ON DUPLICATE KEY UPDATE
            status = VALUES(status),
            shipping_carrier = VALUES(shipping_carrier),
            shipping_tracking = VALUES(shipping_tracking),
            shipping_eta = VALUES(shipping_eta)
        ");
        $up->execute([$orderId, $sellerId, $newStatus ?: ($oss['status'] ?? 'processing'), $carrier ?: null, $tracking ?: null, $eta ?: null]);

        if ($isSingleSeller && $newStatus) {
          $uo = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
          $uo->execute([$newStatus, $orderId]);
          $order['status'] = $newStatus;
        }
      } else {
        if ($isSingleSeller && $newStatus) {
          $uo = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
          $uo->execute([$newStatus, $orderId]);
          $order['status'] = $newStatus;
        } else if (!$isSingleSeller && $newStatus) {
          $err = "This is a multi-seller order. Ask admin to enable per-seller tracking (table: order_seller_status).";
        }
      }

      $pdo->commit();
      if (!$err) $msg = 'Status & shipping updated.';
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $err = 'Update failed: '.$e->getMessage();
    }
  }
}

$badge = badge_class($order['status']);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <div class="dashboard-header" style="text-align:left;">
    <h1>Order #<?= (int)$order['id'] ?></h1>
    <p>
      <span class="<?= $badge ?>"><?= h(ucfirst($order['status'])) ?></span>
      &nbsp;·&nbsp; Placed: <?= h(date('Y-m-d H:i', strtotime($order['created_at']))) ?>
      &nbsp;·&nbsp; Customer: <?= h($order['customer_name'] ?? 'Customer') ?>
      <?= $isSingleSeller ? '' : ' · <span class="small">Multi-seller order</span>' ?>
    </p>
  </div>

  <?php if ($msg): ?><div class="success-msg"><?= h($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="error-msg"><?= h($err) ?></div><?php endif; ?>

  <!-- KPI cards (consistent with admin-dashboard.css) -->
  <div class="dashboard-stats" style="margin-top:8px;">
    <div class="stat-card">
      <h2>$<?= number_format($sellerSubtotal, 2) ?></h2>
      <p>Your Items Subtotal</p>
    </div>
    <div class="stat-card">
      <h2><?= count($items) ?></h2>
      <p>Lines (Yours)</p>
    </div>
  </div>

  <!-- Items -->
  <div class="card" style="margin-top:8px;">
    <h3>Items from Your Shop</h3>
    <div style="overflow:auto; margin-top:8px;">
      <table class="admin-table">
        <thead>
          <tr><th>Product</th><th>Qty</th><th>Unit</th><th>Total</th></tr>
        </thead>
        <tbody>
          <?php foreach ($items as $r): ?>
            <tr>
              <td><?= h($r['name']) ?></td>
              <td><?= (int)$r['quantity'] ?></td>
              <td>$<?= number_format((float)$r['unit_price'], 2) ?></td>
              <td>$<?= number_format((float)$r['unit_price']*(int)$r['quantity'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Update status / shipping -->
  <div class="card" style="margin-top:14px;">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
      <h3 style="margin:0;">Update Status & Shipping</h3>
      <a class="btn-sm" target="_blank" href="/madeit/sellers/packing-slip.php?id=<?= (int)$order['id'] ?>">Print Packing Slip</a>
    </div>

    <form method="POST" class="admin-form" style="margin-top:10px;">
      <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

      <label>
        Status
        <?php $cur = $oss['status'] ?? strtolower($order['status']); ?>
        <select name="status">
          <?php foreach (['processing','shipped','delivered','completed'] as $opt): ?>
            <option value="<?= $opt ?>" <?= $cur===$opt?'selected':'' ?>><?= ucfirst($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>
        Carrier
        <input type="text" name="shipping_carrier" value="<?= h($oss['shipping_carrier'] ?? '') ?>" placeholder="e.g., DHL, FedEx">
      </label>

      <label>
        Tracking #
        <input type="text" name="shipping_tracking" value="<?= h($oss['shipping_tracking'] ?? '') ?>">
      </label>

      <label>
        ETA
        <input type="date" name="shipping_eta" value="<?= h($oss['shipping_eta'] ?? '') ?>">
      </label>

      <button class="btn-sm" type="submit">Save</button>
    </form>
  </div>

  <!-- Shipping address -->
  <div class="card" style="margin-top:14px;">
    <h3>Shipping Address</h3>
    <p>
      <strong><?= h($order['shipping_name'] ?? '') ?></strong><br>
      <?= nl2br(h($order['shipping_address'] ?? '')) ?><br>
      Method: <?= h(ucfirst($order['shipping_method'] ?? 'standard')) ?>
    </p>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
```
