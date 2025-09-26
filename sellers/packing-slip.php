<?php
// /madeit/sellers/packing-slip.php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) { exit('Login required'); }

$st = $pdo->prepare("SELECT id, shop_name, name FROM sellers WHERE user_id = ? LIMIT 1");
$st->execute([ (int)$_SESSION['user_id'] ]);
$seller = $st->fetch(PDO::FETCH_ASSOC);
if (!$seller) { exit('Seller not found'); }
$sellerId = (int)$seller['id'];

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) exit('Bad order id');

$oh = $pdo->prepare("SELECT o.*, u.name AS customer_name FROM orders o LEFT JOIN users u ON u.id=o.user_id WHERE o.id=? LIMIT 1");
$oh->execute([$orderId]);
$order = $oh->fetch(PDO::FETCH_ASSOC);
if (!$order) exit('Order not found');

// ensure this order includes seller items
$chk = $pdo->prepare("SELECT COUNT(*) FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? AND p.seller_id=?");
$chk->execute([$orderId, $sellerId]);
if ((int)$chk->fetchColumn() === 0) exit('Not authorized for this order');

// seller items
function priceExpr(PDO $pdo): string {
  $cols = [];
  foreach (['price_at_purchase','unit_price','price','item_price'] as $c) {
    $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='order_items' AND COLUMN_NAME=? LIMIT 1");
    $q->execute([$c]); if ($q->fetchColumn()) $cols[] = "oi.$c";
  }
  return $cols ? ('COALESCE('.implode(', ',$cols).', p.price, 0)') : 'COALESCE(p.price,0)';
}
$px = priceExpr($pdo);

$it = $pdo->prepare("
  SELECT p.name, oi.quantity, {$px} AS unit_price
  FROM order_items oi
  JOIN products p ON p.id=oi.product_id
  WHERE oi.order_id=? AND p.seller_id=?
");
$it->execute([$orderId,$sellerId]);
$items = $it->fetchAll(PDO::FETCH_ASSOC);

$shopName = $seller['shop_name'] ?: $seller['name'];
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Packing Slip #<?= (int)$order['id'] ?> — <?= htmlspecialchars($shopName) ?></title>
  <style>
    body{font:14px/1.5 system-ui,Segoe UI,Roboto,Arial;color:#111;background:#fff;margin:24px}
    h1,h2,h3{margin:0 0 6px}
    .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px}
    .box{border:1px solid #ddd;border-radius:8px;padding:12px;margin-bottom:12px}
    table{width:100%;border-collapse:collapse;margin-top:8px}
    th,td{border-bottom:1px solid #eee;padding:8px 6px;text-align:left}
    .right{text-align:right}
    .muted{color:#666}
    .actions{margin-top:10px}
    @media print {.actions{display:none}}
  </style>
</head>
<body>
  <div class="header">
    <div>
      <h1>Packing Slip</h1>
      <div class="muted">Order #<?= (int)$order['id'] ?> · <?= htmlspecialchars(date('Y-m-d', strtotime($order['created_at']))) ?></div>
      <div>Seller: <strong><?= htmlspecialchars($shopName) ?></strong></div>
    </div>
    <div class="box">
      <strong>Ship To:</strong><br>
      <?= htmlspecialchars($order['shipping_name'] ?? '') ?><br>
      <?= nl2br(htmlspecialchars($order['shipping_address'] ?? '')) ?>
    </div>
  </div>

  <div class="box">
    <h3>Items</h3>
    <table>
      <thead><tr><th>Product</th><th class="right">Qty</th><th class="right">Unit</th><th class="right">Line Total</th></tr></thead>
      <tbody>
        <?php $sub=0; foreach ($items as $r): $line=(float)$r['unit_price']*(int)$r['quantity']; $sub+=$line; ?>
          <tr>
            <td><?= htmlspecialchars($r['name']) ?></td>
            <td class="right"><?= (int)$r['quantity'] ?></td>
            <td class="right">$<?= number_format((float)$r['unit_price'],2) ?></td>
            <td class="right">$<?= number_format($line,2) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr><td colspan="3" class="right"><strong>Subtotal</strong></td><td class="right"><strong>$<?= number_format($sub,2) ?></strong></td></tr>
      </tbody>
    </table>
  </div>

  <div class="actions">
    <button onclick="window.print()">Print</button>
  </div>
</body>
</html>
