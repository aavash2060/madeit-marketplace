<?php
// /madeit/admin/view-order.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
  header('Location: ../index.php');
  exit;
}

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($orderId <= 0) {
  header('Location: manage-orders.php');
  exit;
}

if (empty($_SESSION['csrf_token_admin'])) {
  $_SESSION['csrf_token_admin'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token_admin'];

/* ---------------------------
   Fetch order header
---------------------------- */
$qh = $pdo->prepare("
  SELECT
    o.id, o.user_id, o.total_amount, o.status, o.created_at,
    o.payment_method, o.shipping_method, o.shipping_name, o.shipping_address,
    o.promo_code, o.discount_amount, o.shipping_cost,
    u.name  AS customer_name,
    u.email AS customer_email
  FROM orders o
  LEFT JOIN users u ON u.id = o.user_id
  WHERE o.id = ?
  LIMIT 1
");
$qh->execute([$orderId]);
$order = $qh->fetch(PDO::FETCH_ASSOC);

if (!$order) {
  header('Location: manage-orders.php?error=not_found');
  exit;
}

/* ---------------------------
   Fetch order items
   (use price_at_purchase; fallback to product price in PHP)
---------------------------- */
$qi = $pdo->prepare("
  SELECT
    oi.id, oi.product_id, oi.quantity, oi.price_at_purchase,
    p.name AS product_name, p.image_url, p.price AS current_price, p.seller_id,
    COALESCE(s.shop_name, s.name, CONCAT('Seller #', s.id)) AS seller_name
  FROM order_items oi
  JOIN products p ON p.id = oi.product_id
  LEFT JOIN sellers s ON s.id = p.seller_id
  WHERE oi.order_id = ?
  ORDER BY oi.id ASC
");
$qi->execute([$orderId]);
$items = $qi->fetchAll(PDO::FETCH_ASSOC);

/* ---------------------------
   Compute items subtotal from lines
---------------------------- */
$itemsSubtotal = 0.0;
foreach ($items as $it) {
  $unit = is_null($it['price_at_purchase']) ? (float)$it['current_price'] : (float)$it['price_at_purchase'];
  $itemsSubtotal += $unit * (int)$it['quantity'];
}
$discount = (float)($order['discount_amount'] ?? 0);
$shipCost = (float)($order['shipping_cost'] ?? 0);
$computedTotal = max(0, round($itemsSubtotal - $discount + $shipCost, 2));
$dbTotal       = (float)$order['total_amount'];

include '../includes/header.php';

/* ---------------------------
   Helpers
---------------------------- */
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function status_badge($s) {
  $s = strtolower((string)$s);
  $map = [
    'pending'   => 'bdg-yellow',
    'paid'      => 'bdg-blue',
    'completed' => 'bdg-green',
    'cancelled' => 'bdg-red',
  ];
  $cls = $map[$s] ?? 'bdg-gray';
  return '<span class="badge '.$cls.'">'.ucfirst($s).'</span>';
}
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Order #<?= (int)$order['id'] ?> <?= status_badge($order['status']) ?></h1>

  <div class="toolbar">
    <a class="btn-outline" href="manage-orders.php">← Back to Orders</a>
    <a class="btn-outline" href="view-order.php?id=<?= (int)$order['id'] ?>">Refresh</a>
    <!-- Quick actions -->
    <span class="small">Quick Actions:</span>
    <?php if ($order['status'] === 'pending'): ?>
      <form method="POST" action="order_status_action.php" onsubmit="return confirm('Mark as Paid?');">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
        <input type="hidden" name="action" value="mark_paid">
        <button class="btn-sm">Mark Paid</button>
      </form>
      <form method="POST" action="order_status_action.php" onsubmit="return confirm('Cancel this order?');">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
        <input type="hidden" name="action" value="cancel">
        <button class="btn-sm red">Cancel</button>
      </form>
    <?php elseif ($order['status'] === 'paid'): ?>
      <form method="POST" action="order_status_action.php" onsubmit="return confirm('Complete this order?');">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
        <input type="hidden" name="action" value="complete">
        <button class="btn-sm">Complete</button>
      </form>
      <form method="POST" action="order_status_action.php" onsubmit="return confirm('Cancel this order?');">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
        <input type="hidden" name="action" value="cancel">
        <button class="btn-sm red">Cancel</button>
      </form>
    <?php else: ?>
      <span class="small">No actions available for this status.</span>
    <?php endif; ?>
  </div>

  <div class="order-header">
    <!-- Customer & Shipping -->
    <div class="card">
      <h3>Customer</h3>
      <div class="meta"><?= h($order['customer_name'] ?? '—') ?> · <?= h($order['customer_email'] ?? '') ?></div>

      <h3 style="margin-top:12px;">Shipping</h3>
      <div><strong>Name:</strong> <?= h($order['shipping_name'] ?? '—') ?></div>
      <div><strong>Address:</strong><br><?= nl2br(h($order['shipping_address'] ?? '—')) ?></div>
      <div class="meta" style="margin-top:6px;">
        Method: <?= h(ucfirst((string)$order['shipping_method'])) ?> · Cost: $<?= number_format((float)$order['shipping_cost'], 2) ?>
      </div>
    </div>

    <!-- Payment & Totals -->
    <div class="card summary-box">
      <h3>Payment</h3>
      <div>Method: <strong><?= h(ucfirst((string)$order['payment_method'])) ?></strong></div>
      <div>Placed: <strong><?= h(date('Y-m-d H:i', strtotime($order['created_at']))) ?></strong></div>
      <div class="summary-row" style="margin-top:10px;"><span>Items Subtotal</span><span>$<?= number_format($itemsSubtotal, 2) ?></span></div>
      <div class="summary-row"><span>Discount <?= $order['promo_code'] ? '(' . h($order['promo_code']) . ')' : '' ?></span><span>− $<?= number_format($discount, 2) ?></span></div>
      <div class="summary-row"><span>Shipping</span><span>+ $<?= number_format($shipCost, 2) ?></span></div>
      <div class="summary-row summary-total"><span>Total</span><span>$<?= number_format($dbTotal, 2) ?></span></div>

      <?php if (abs($computedTotal - $dbTotal) > 0.01): ?>
        <div class="warn">
          ⚠️ Calculated total ($<?= number_format($computedTotal, 2) ?>) does not match stored total ($<?= number_format($dbTotal, 2) ?>).
          Check discounts/shipping or historical pricing.
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Items -->
  <div class="card">
    <h3>Items (<?= count($items) ?>)</h3>
    <table class="items-table">
      <thead>
        <tr>
          <th>Product</th>
          <th>Seller</th>
          <th>Unit Price</th>
          <th>Qty</th>
          <th>Line Total</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($items)): ?>
          <tr><td colspan="5">No items found for this order.</td></tr>
        <?php else: ?>
          <?php foreach ($items as $it): 
            $unit = is_null($it['price_at_purchase']) ? (float)$it['current_price'] : (float)$it['price_at_purchase'];
            $line = $unit * (int)$it['quantity'];
            $img  = $it['image_url'] ? '/madeit/uploads/' . ltrim($it['image_url'], '/') : '/madeit/assets/images/placeholder.png';
          ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:10px;">
                <img src="<?= h($img) ?>" alt="<?= h($it['product_name']) ?>">
                <div>
                  <div><a href="/madeit/product-details.php?id=<?= (int)$it['product_id'] ?>" target="_blank"><?= h($it['product_name']) ?></a></div>
                  <div class="small">Product #<?= (int)$it['product_id'] ?></div>
                </div>
              </div>
            </td>
            <td><?= h($it['seller_name'] ?? '—') ?></td>
            <td>$<?= number_format($unit, 2) ?></td>
            <td><?= (int)$it['quantity'] ?></td>
            <td><strong>$<?= number_format($line, 2) ?></strong></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

