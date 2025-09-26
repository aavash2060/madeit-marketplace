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

// CSRF
$csrf = $_POST['csrf'] ?? '';
if (empty($_SESSION['csrf_token_admin']) || !hash_equals($_SESSION['csrf_token_admin'], $csrf)) {
  header('Location: manage-orders.php?error=csrf');
  exit;
}

$orderId = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
$action  = $_POST['action'] ?? '';

if ($orderId <= 0 || $action === '') {
  header('Location: manage-orders.php?error=invalid');
  exit;
}

// Ensure order exists
$st = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? LIMIT 1");
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);
if (!$order) {
  header('Location: manage-orders.php?error=not_found');
  exit;
}

try {
  switch ($action) {
    case 'mark_paid':
      // allowed from pending only
      if ($order['status'] !== 'pending') {
        header('Location: manage-orders.php?error=bad_transition');
        exit;
      }
      $u = $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?");
      $u->execute([$orderId]);
      header('Location: manage-orders.php?success=paid');
      exit;

    case 'complete':
      // allowed from paid only
      if ($order['status'] !== 'paid') {
        header('Location: manage-orders.php?error=bad_transition');
        exit;
      }
      $u = $pdo->prepare("UPDATE orders SET status = 'completed' WHERE id = ?");
      $u->execute([$orderId]);
      header('Location: manage-orders.php?success=completed');
      exit;

    case 'cancel':
      // allowed from pending/paid
      if (!in_array($order['status'], ['pending','paid'], true)) {
        header('Location: manage-orders.php?error=bad_transition');
        exit;
      }
      $u = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
      $u->execute([$orderId]);
      header('Location: manage-orders.php?success=cancelled');
      exit;

    default:
      header('Location: manage-orders.php?error=unknown_action');
      exit;
  }
} catch (Throwable $e) {
  header('Location: manage-orders.php?error=' . urlencode($e->getMessage()));
  exit;
}
