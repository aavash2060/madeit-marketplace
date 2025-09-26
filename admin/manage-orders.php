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

if (empty($_SESSION['csrf_token_admin'])) {
    $_SESSION['csrf_token_admin'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token_admin'];

// -------- Filters --------
$status     = $_GET['status']     ?? 'all';         // all | pending | paid | completed | cancelled
$q          = trim($_GET['q'] ?? '');
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date   = $_GET['end_date']   ?? date('Y-m-d');

$clauses = [];
$params  = [];

// Date range (created_at)
$clauses[] = "DATE(o.created_at) BETWEEN ? AND ?";
$params[]  = $start_date;
$params[]  = $end_date;

// Status filter
if ($status !== 'all' && $status !== '') {
    $clauses[] = "o.status = ?";
    $params[]  = $status;
}

// Search: order id (numeric) or customer name/email
if ($q !== '') {
    if (ctype_digit($q)) {
        $clauses[] = "o.id = ?";
        $params[]  = (int)$q;
    } else {
        $clauses[] = "(u.name LIKE ? OR u.email LIKE ?)";
        $params[]  = "%{$q}%";
        $params[]  = "%{$q}%";
    }
}

$where = $clauses ? ("WHERE " . implode(" AND ", $clauses)) : "";

// -------- Fetch orders --------
$sql = "
  SELECT
    o.id, o.user_id, o.total_amount, o.payment_method, o.status, o.created_at,
    o.promo_code, o.discount_amount, o.shipping_cost, o.shipping_method,
    u.name AS customer_name, u.email AS customer_email
  FROM orders o
  LEFT JOIN users u ON u.id = o.user_id
  $where
  ORDER BY o.created_at DESC, o.id DESC
  LIMIT 1000
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// -------- Quick stats (same filters) --------
$sqlStats = "
  SELECT
    COUNT(*)                                         AS cnt,
    SUM(CASE WHEN o.status='pending'   THEN 1 END)   AS pending_cnt,
    SUM(CASE WHEN o.status='paid'      THEN 1 END)   AS paid_cnt,
    SUM(CASE WHEN o.status='completed' THEN 1 END)   AS completed_cnt,
    SUM(CASE WHEN o.status='cancelled' THEN 1 END)   AS cancelled_cnt,
    SUM(o.total_amount)                              AS gmv
  FROM orders o
  LEFT JOIN users u ON u.id = o.user_id
  $where
";
$st = $pdo->prepare($sqlStats);
$st->execute($params);
$stats = $st->fetch(PDO::FETCH_ASSOC) ?: [];

include '../includes/header.php';

// Helper for a small colored badge
function badge($text, $cls) {
    $t = htmlspecialchars($text);
    return "<span class=\"badge {$cls}\">{$t}</span>";
}

function status_badge($s) {
    $s = strtolower((string)$s);
    $cls = [
        'pending'   => 'bdg-yellow',
        'paid'      => 'bdg-blue',
        'completed' => 'bdg-green',
        'cancelled' => 'bdg-red',
    ][$s] ?? 'bdg-gray';
    return badge(ucfirst($s), $cls);
}
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">



<section class="admin-section">
  <h1>Manage Orders</h1>
  <p>View and update customer orders. Use quick actions to change status.</p>

  <!-- Filters -->
  <form method="GET" class="filters" style="margin:14px 0 20px;">
    <div class="row">
      <label>From <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>"></label>
      <label>To <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>"></label>
      <label>Status
        <select name="status">
          <option value="all"      <?= $status==='all'?'selected':'' ?>>All</option>
          <option value="pending"  <?= $status==='pending'?'selected':'' ?>>Pending</option>
          <option value="paid"     <?= $status==='paid'?'selected':'' ?>>Paid</option>
          <option value="completed"<?= $status==='completed'?'selected':'' ?>>Completed</option>
          <option value="cancelled"<?= $status==='cancelled'?'selected':'' ?>>Cancelled</option>
        </select>
      </label>
      <label>Search <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Order #, name, email"></label>
      <button class="btn-sm" type="submit">Apply</button>
      <a class="btn-inline" href="manage-orders.php">Reset</a>
    </div>
  </form>

  <!-- Quick stats -->
  <div class="dashboard-stats" style="margin-bottom:16px;">
    <div class="stat-card"><h2><?= (int)($stats['cnt'] ?? 0) ?></h2><p>Orders</p></div>
    <div class="stat-card"><h2>$<?= number_format((float)($stats['gmv'] ?? 0), 2) ?></h2><p>GMV (filtered)</p></div>
    <div class="stat-card"><h2><?= (int)($stats['pending_cnt'] ?? 0) ?></h2><p>Pending</p></div>
    <div class="stat-card"><h2><?= (int)($stats['paid_cnt'] ?? 0) ?></h2><p>Paid</p></div>
    <div class="stat-card"><h2><?= (int)($stats['completed_cnt'] ?? 0) ?></h2><p>Completed</p></div>
    <div class="stat-card"><h2><?= (int)($stats['cancelled_cnt'] ?? 0) ?></h2><p>Cancelled</p></div>
  </div>

  <table class="admin-table table-subtle">
    <thead>
      <tr>
        <th>Order</th>
        <th>Customer</th>
        <th>Total</th>
        <th>Promo</th>
        <th>Shipping</th>
        <th>Payment</th>
        <th>Status</th>
        <th>Placed</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($orders)): ?>
      <tr><td colspan="9">No orders match your filters.</td></tr>
    <?php else: ?>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td>#<?= (int)$o['id'] ?></td>
          <td>
            <?= htmlspecialchars($o['customer_name'] ?? '—') ?><br>
            <span class="small"><?= htmlspecialchars($o['customer_email'] ?? '') ?></span>
          </td>
          <td>
            $<?= number_format((float)$o['total_amount'], 2) ?>
          </td>
          <td>
            <?php if (!empty($o['promo_code'])): ?>
              <?= badge('Code: ' . htmlspecialchars($o['promo_code']), 'bdg-gray') ?><br>
              <span class="small">−$<?= number_format((float)$o['discount_amount'], 2) ?></span>
            <?php else: ?>
              <span class="small">—</span>
            <?php endif; ?>
          </td>
          <td>
            <?= htmlspecialchars(ucfirst((string)$o['shipping_method'])) ?><br>
            <span class="small">$<?= number_format((float)$o['shipping_cost'], 2) ?></span>
          </td>
          <td><?= htmlspecialchars(ucfirst((string)$o['payment_method'])) ?></td>
          <td><?= status_badge($o['status']) ?></td>
          <td><?= htmlspecialchars(date('Y-m-d H:i', strtotime($o['created_at']))) ?></td>
          <td class="actions">
            <a href="view-order.php?id=<?= (int)$o['id'] ?>" class="btn-sm">Details</a>

            <?php if ($o['status'] === 'pending'): ?>
              <form method="POST" action="order_status_action.php" onsubmit="return confirm('Mark order #<?= (int)$o['id'] ?> as Paid?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="action" value="mark_paid">
                <button class="btn-sm">Mark Paid</button>
              </form>
              <form method="POST" action="order_status_action.php" onsubmit="return confirm('Cancel order #<?= (int)$o['id'] ?>?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="action" value="cancel">
                <button class="btn-sm red">Cancel</button>
              </form>
            <?php elseif ($o['status'] === 'paid'): ?>
              <form method="POST" action="order_status_action.php" onsubmit="return confirm('Complete order #<?= (int)$o['id'] ?>?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="action" value="complete">
                <button class="btn-sm">Complete</button>
              </form>
              <form method="POST" action="order_status_action.php" onsubmit="return confirm('Cancel order #<?= (int)$o['id'] ?>?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="action" value="cancel">
                <button class="btn-sm red">Cancel</button>
              </form>
            <?php elseif ($o['status'] === 'completed'): ?>
              <span class="small">No actions</span>
            <?php elseif ($o['status'] === 'cancelled'): ?>
              <span class="small">No actions</span>
            <?php endif; ?>

          </td>
        </tr>
      <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
  </table>
</section>


