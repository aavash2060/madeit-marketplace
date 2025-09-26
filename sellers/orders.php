<?php
// /madeit/sellers/orders.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) {
  header('Location: /madeit/auth/login.php'); exit;
}

/* CSRF */
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token'];

/* Seller */
$st = $pdo->prepare("SELECT id, shop_name, name FROM sellers WHERE user_id = ? LIMIT 1");
$st->execute([ (int)$_SESSION['user_id'] ]);
$seller = $st->fetch(PDO::FETCH_ASSOC);
if (!$seller) { header('Location: /madeit/sellers/dashboard.php'); exit; }
$sellerId = (int)$seller['id'];

/* Filters */
$valid = ['all','pending','paid','processing','shipped','delivered','completed','cancelled'];
$status = strtolower(trim($_GET['status'] ?? 'all'));
if (!in_array($status, $valid, true)) $status = 'all';

$start = $_GET['start'] ?? date('Y-m-01');
$end   = $_GET['end']   ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end))   $end   = date('Y-m-d');

/* Safe price expr */
function priceExpr(PDO $pdo): string {
  $cols = [];
  foreach (['price_at_purchase','unit_price','price','item_price'] as $c) {
    $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='order_items' AND COLUMN_NAME=? LIMIT 1");
    $q->execute([$c]);
    if ($q->fetchColumn()) $cols[] = "oi.$c";
  }
  return $cols ? ('COALESCE('.implode(', ',$cols).', p.price, 0)') : 'COALESCE(p.price,0)';
}
$priceExpr = priceExpr($pdo);

/* Query orders that include this seller's items */
$where  = "p.seller_id = ? AND o.created_at BETWEEN ? AND ?";
$params = [$sellerId, $start.' 00:00:00', $end.' 23:59:59'];
if ($status !== 'all') { $where .= " AND o.status = ?"; $params[] = $status; }

$sql = "
  SELECT 
    o.id, o.status, o.created_at, o.total_amount,
    u.name AS customer_name,
    SUM(oi.quantity) AS items_count,
    SUM(oi.quantity * {$priceExpr}) AS seller_subtotal
  FROM orders o
  JOIN order_items oi ON oi.order_id = o.id
  JOIN products p     ON p.id = oi.product_id
  LEFT JOIN users u   ON u.id = o.user_id
  WHERE $where
  GROUP BY o.id
  ORDER BY o.created_at DESC
  LIMIT 300
";
$st = $pdo->prepare($sql);
$st->execute($params);
$orders = $st->fetchAll(PDO::FETCH_ASSOC);

/* Helpers */
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function badge_class(string $s): string {
  $s = strtolower($s);
  if ($s === 'cancelled') return 'badge red';
  if (in_array($s, ['delivered','completed','shipped'], true)) return 'badge green';
  // pending, paid, processing -> orange to match provided CSS
  return 'badge orange';
}

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <div class="dashboard-header">
    <div>
      <h1>Incoming Orders</h1>
      <p>Viewing orders with items from <strong><?= h($seller['shop_name'] ?? $seller['name']) ?></strong></p>
    </div>
  </div>

  <form method="get" class="admin-form" style="margin-bottom:12px;">
    <label>Status
      <select name="status" onchange="this.form.submit()">
        <?php foreach ($valid as $opt): ?>
          <option value="<?= h($opt) ?>" <?= $opt===$status?'selected':'' ?>><?= ucfirst($opt) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>From
      <input type="date" name="start" value="<?= h($start) ?>">
    </label>
    <label>To
      <input type="date" name="end" value="<?= h($end) ?>">
    </label>
    <button class="btn-sm" type="submit">Filter</button>
    <?php if ($status!=='all' || $start!==date('Y-m-01') || $end!==date('Y-m-d')): ?>
      <a class="btn-sm" href="/madeit/sellers/orders.php">Reset</a>
    <?php endif; ?>
  </form>

  <div style="overflow:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Order #</th>
          <th>Date</th>
          <th>Customer</th>
          <th>Status</th>
          <th>Items (yours)</th>
          <th>Subtotal (yours)</th>
          <th>Update</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$orders): ?>
        <tr><td colspan="8">No orders found.</td></tr>
      <?php else: foreach ($orders as $o): $bc = badge_class($o['status']); ?>
        <tr data-order-id="<?= (int)$o['id'] ?>">
          <td>#<?= (int)$o['id'] ?></td>
          <td><?= h(date('Y-m-d H:i', strtotime($o['created_at']))) ?></td>
          <td><?= h($o['customer_name'] ?? 'Customer') ?></td>
          <td>
            <span class="status-badge <?= $bc ?>"><?= h(ucfirst($o['status'])) ?></span>
          </td>
          <td><?= (int)$o['items_count'] ?></td>
          <td>$<?= number_format((float)$o['seller_subtotal'], 2) ?></td>
          <td style="white-space:nowrap;">
            <form class="inline-status" method="post" action="/madeit/sellers/update_order_status.php">
              <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
              <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
              <select name="new_status" class="status-select">
                <?php
                  $opts = ['pending','paid','processing','shipped','delivered','completed','cancelled'];
                  foreach ($opts as $opt):
                ?>
                  <option value="<?= $opt ?>" <?= strtolower($o['status'])===$opt?'selected':'' ?>><?= ucfirst($opt) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn-sm" type="submit">Update</button>
            </form>
          </td>
          <td style="white-space:nowrap;">
            <a class="btn-sm" href="/madeit/sellers/order-details.php?id=<?= (int)$o['id'] ?>">View</a>
            <a class="btn-sm" href="/madeit/sellers/packing-slip.php?id=<?= (int)$o['id'] ?>" target="_blank">Packing Slip</a>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <p class="small" style="margin-top:8px;">
    Status updates are reflected for the customer and admin immediately after change.
  </p>
</section>

<script>
  // Progressive enhancement: update status via fetch, update the badge inline.
  document.querySelectorAll('form.inline-status').forEach(function(f){
    f.addEventListener('submit', async function(e){
      e.preventDefault();
      const fd = new FormData(f);
      try {
        const res = await fetch(f.action, {
          method: 'POST',
          headers: { 'Accept': 'application/json' },
          body: fd
        });
        const data = await res.json();
        if (!data || !data.ok) throw new Error(data?.error || 'Update failed');

        // Update the badge text + class
        const row = f.closest('tr');
        const badge = row.querySelector('.status-badge');
        const s = (data.status || '').toLowerCase();
        let cls = 'badge orange';
        if (s === 'cancelled') cls = 'badge red';
        if (['shipped','delivered','completed'].includes(s)) cls = 'badge green';
        badge.className = 'status-badge ' + cls;
        badge.textContent = s.charAt(0).toUpperCase() + s.slice(1);

      } catch (err) {
        alert(err.message || 'Could not update status.');
      }
    });
  });
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
