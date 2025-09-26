<?php
// /madeit/users/order-modify.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) {
  header('Location: /madeit/auth/login.php'); exit;
}

// Policy (must match details page)
define('MODIFY_ALLOWED_STATUSES', 'pending,processing');
define('MODIFY_HOURS', 24);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: /madeit/users/orders.php'); exit;
}
if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
  header('Location: /madeit/users/orders.php?err=csrf'); exit;
}

$userId  = (int)$_SESSION['user_id'];
$orderId = (int)($_POST['order_id'] ?? 0);
if ($orderId <= 0) { header('Location: /madeit/users/orders.php?err=badid'); exit; }

$shipName = trim($_POST['shipping_name'] ?? '');
$shipAddr = trim($_POST['shipping_address'] ?? '');
$shipMeth = $_POST['shipping_method'] ?? 'standard';
if ($shipName === '' || $shipAddr === '') {
  header('Location: /madeit/users/order-details.php?id='.$orderId.'&err=missing'); exit;
}

// Load order (ownership)
$os = $pdo->prepare("SELECT id, user_id, status, created_at FROM orders WHERE id=? AND user_id=? LIMIT 1");
$os->execute([$orderId, $userId]);
$order = $os->fetch(PDO::FETCH_ASSOC);
if (!$order) { header('Location: /madeit/users/orders.php?err=notfound'); exit; }

$allowedStatuses = explode(',', MODIFY_ALLOWED_STATUSES);
$hoursSince = (time() - strtotime($order['created_at'])) / 3600.0;

if (!in_array($order['status'], $allowedStatuses, true) || $hoursSince > MODIFY_HOURS) {
  header('Location: /madeit/users/order-details.php?id='.$orderId.'&err=policy'); exit;
}

// Update shipping fields
$up = $pdo->prepare("UPDATE orders SET shipping_name = ?, shipping_address = ?, shipping_method = ? WHERE id = ?");
$up->execute([$shipName, $shipAddr, $shipMeth, $orderId]);

header('Location: /madeit/users/order-details.php?id='.$orderId.'&ok=modified');
exit;
