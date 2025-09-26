<?php
// /madeit/users/order-details.php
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

// CSRF
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token'];

// Helpers
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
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

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
  header('Location: /madeit/users/orders.php');
  exit;
}

$priceExpr = priceExpr($pdo);

// Load order (ensure it belongs to this user)
$os = $pdo->prepare("
  SELECT id, user_id, status, total_amount, created_at,
         shipping_name, shipping_address, shipping_method,
         payment_method, promo_code, discount_amount, shipping_cost
  FROM orders
  WHERE id = ? AND user_id = ?
  LIMIT 1
");
$os->execute([$id, $userId]);
$order = $os->fetch(PDO::FETCH_ASSOC);
if (!$order) {
  header('Location: /madeit/users/orders.php');
  exit;
}

// Load items
$is = $pdo->prepare("
  SELECT oi.product_id, oi.quantity, {$priceExpr} AS unit_price,
         p.name, p.image_url
  FROM order_items oi
  JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = ?
");
$is->execute([$order['id']]);
$items = $is->fetchAll(PDO::FETCH_ASSOC);

// Totals (derive subtotal from items for display; final total from order row)
$subtotal = 0.0;
foreach ($items as $it) {
  $subtotal += (float)$it['unit_price'] * (int)$it['quantity'];
}
$discount = (float)($order['discount_amount'] ?? 0);
$shipping = (float)($order['shipping_cost'] ?? 0);
$total    = (float)$order['total_amount'];

// Policies
define('CANCEL_ALLOWED_STATUSES', 'pending,processing');
define('CANCEL_HOURS', 24);
define('MODIFY_ALLOWED_STATUSES', 'pending,processing');
define('MODIFY_HOURS', 24);

$createdTs   = strtotime($order['created_at']);
$hoursSince  = (time() - $createdTs) / 3600.0;
$allowedCancel = in_array($order['status'], explode(',', CANCEL_ALLOWED_STATUSES), true)
                 && $hoursSince <= CANCEL_HOURS;
$allowedModify = in_array($order['status'], explode(',', MODIFY_ALLOWED_STATUSES), true)
                 && $hoursSince <= MODIFY_HOURS;

// Badge class mapping to your CSS
$status = strtolower((string)$order['status']);
$badgeClass = 'badge';
if (in_array($status, ['delivered','completed','paid'], true)) {
  $badgeClass .= ' green';
} elseif (in_array($status, ['shipped','processing','pending'], true)) {
  $badgeClass .= ' orange';
} elseif ($status === 'cancelled') {
  $badgeClass .= ' red';
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <div class="dashboard-header" style="text-align:left;">
    <h1>Order #<?= (int)$order['id'] ?></h1>
    <p class="small">
      <strong>Status:</strong> <span class="<?= $badgeClass ?>"><?= h(ucfirst($status)) ?></span>
      · <strong>Placed:</strong> <?= h(date('Y-m-d H:i', strtotime($order['created_at']))) ?>
    </p>
  </div>

  <!-- Top cards: Shipping (left) + Totals (right) -->
  <div class="order-header">
    <!-- Shipping card -->
    <div class="card">
      <h3>Shipping</h3>
      <div class="meta">
        <div><strong>Name:</strong> <?= h($order['shipping_name'] ?? '') ?></div>
        <div><strong>Address:</strong><br><?= nl2br(h($order['shipping_address'] ?? '')) ?></div>
        <div><strong>Method:</strong> <?= h(ucfirst($order['shipping_method'] ?? 'standard')) ?></div>
      </div>

      <?php if ($allowedModify): ?>
        <div class="toolbar">
          <details>
            <summary class="btn-outline">Modify shipping (within policy)</summary>
            <form action="/madeit/users/order-modify.php" method="POST" class="admin-form" style="margin-top:10px;">
              <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
              <input type="hidden" name="order_id"   value="<?= (int)$order['id'] ?>">

              <label>
                Name
                <input type="text" name="shipping_name" required value="<?= h($order['shipping_name'] ?? '') ?>">
              </label>

              <label style="flex:1 1 100%;">
                Address
                <textarea name="shipping_address" rows="3" required><?= h($order['shipping_address'] ?? '') ?></textarea>
              </label>

              <label>
                Shipping Method
                <select name="shipping_method">
                  <option value="standard" <?= ($order['shipping_method']==='standard'?'selected':'') ?>>Standard (Free)</option>
                  <option value="express"  <?= ($order['shipping_method']==='express'?'selected':'') ?>>Express (+$10)</option>
                </select>
              </label>

              <button class="btn-sm" type="submit">Save Changes</button>
            </form>
          </details>
        </div>
        <div class="warn small">You may modify shipping within <?= (int)MODIFY_HOURS ?> hours while status is <?= str_replace(',', ' / ', MODIFY_ALLOWED_STATUSES) ?>.</div>
      <?php endif; ?>
    </div>

    <!-- Totals card -->
    <div class="card summary-box">
      <h3>Totals</h3>
      <div class="summary-row"><span>Subtotal</span><span>$<?= number_format($subtotal, 2) ?></span></div>
      <div class="summary-row"><span>Promo Discount</span><span>- $<?= number_format($discount, 2) ?></span></div>
      <div class="summary-row"><span>Shipping</span><span>$<?= number_format($shipping, 2) ?></span></div>
      <div class="summary-row summary-total"><span>Total</span><span>$<?= number_format($total, 2) ?></span></div>
      <p class="small" style="margin-top:6px;">
        <strong>Payment:</strong> <?= h(ucfirst($order['payment_method'] ?? '')) ?>
        <?php if (!empty($order['promo_code'])): ?>
          <br><strong>Promo:</strong> <code><?= h($order['promo_code']) ?></code>
        <?php endif; ?>
      </p>

      <?php if ($allowedCancel): ?>
        <form method="POST" action="/madeit/users/order-cancel.php" onsubmit="return confirm('Cancel this order?');" class="actions" style="margin-top:8px;">
          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
          <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
          <button class="btn-sm red" type="submit">Cancel Order</button>
        </form>
        <div class="small" style="margin-top:6px;">
          You can cancel within <?= (int)CANCEL_HOURS ?> hours while status is <?= str_replace(',', ' / ', CANCEL_ALLOWED_STATUSES) ?>.
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Items list -->
  <div class="card">
    <h3>Items</h3>
    <div style="overflow:auto;">
      <table class="admin-table items-table">
        <thead>
          <tr>
            <th>Product</th>
            <th class="small">Qty</th>
            <th>Unit</th>
            <th>Line Total</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td>
                <?php if (!empty($it['image_url'])): ?>
                  <img src="/madeit/uploads/<?= h($it['image_url']) ?>" alt="<?= h($it['name']) ?>" style="width:56px;height:56px;object-fit:cover;border-radius:8px;border:1px solid #f0f0f0;margin-right:8px;vertical-align:middle;">
                <?php endif; ?>
                <?= h($it['name']) ?>
              </td>
              <td><?= (int)$it['quantity'] ?></td>
              <td>$<?= number_format((float)$it['unit_price'], 2) ?></td>
              <td>$<?= number_format((float)$it['unit_price'] * (int)$it['quantity'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
