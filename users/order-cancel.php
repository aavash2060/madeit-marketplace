<?php
// /madeit/users/order-cancel.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';



if (empty($_SESSION['user_id'])) {
  header('Location: /madeit/auth/login.php'); exit;
}

// Policy (must match details page)
define('CANCEL_ALLOWED_STATUSES', 'pending,processing');
define('CANCEL_HOURS', 24);

function colExists(PDO $pdo, string $table, string $col): bool {
  $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=? LIMIT 1");
  $q->execute([$table,$col]);
  return (bool)$q->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: /madeit/users/orders.php'); exit;
}
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
  header('Location: /madeit/users/orders.php?err=csrf'); exit;
}

$userId  = (int)$_SESSION['user_id'];
$orderId = (int)($_POST['order_id'] ?? 0);
if ($orderId <= 0) { header('Location: /madeit/users/orders.php?err=badid'); exit; }

// Load order (ownership)
$os = $pdo->prepare("SELECT id, user_id, status, created_at FROM orders WHERE id=? AND user_id=? LIMIT 1");
$os->execute([$orderId, $userId]);
$order = $os->fetch(PDO::FETCH_ASSOC);
if (!$order) { header('Location: /madeit/users/orders.php?err=notfound'); exit; }

$allowedStatuses = explode(',', CANCEL_ALLOWED_STATUSES);
$hoursSince = (time() - strtotime($order['created_at'])) / 3600.0;

if (!in_array($order['status'], $allowedStatuses, true) || $hoursSince > CANCEL_HOURS) {
  header('Location: /madeit/users/order-details.php?id='.$orderId.'&err=policy'); exit;
}

try {
  $pdo->beginTransaction();

  // Update order status
  $up = $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=?");
  $up->execute([$orderId]);

  // Optional: restock if products.available exists
  if (colExists($pdo, 'products', 'available')) {
    $it = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id=?");
    $it->execute([$orderId]);
    while ($row = $it->fetch(PDO::FETCH_ASSOC)) {
      $upd = $pdo->prepare("UPDATE products SET available = available + ? WHERE id = ?");
      $upd->execute([(int)$row['quantity'], (int)$row['product_id']]);
    }
  }

  $pdo->commit();
  header('Location: /madeit/users/order-details.php?id='.$orderId.'&ok=cancelled'); exit;

} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  header('Location: /madeit/users/order-details.php?id='.$orderId.'&err=server'); exit;
}

