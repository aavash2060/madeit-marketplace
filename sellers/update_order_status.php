<?php
// /madeit/sellers/update_order_status.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

function out_json($ok, $payload = []) {
  if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
  echo json_encode($ok ? array_merge(['ok'=>true], $payload)
                       : array_merge(['ok'=>false], $payload));
  exit;
}
function back_redirect($params = []) {
  $ref = $_SERVER['HTTP_REFERER'] ?? '/madeit/sellers/orders.php';
  $sep = (strpos($ref, '?') === false) ? '?' : '&';
  header('Location: '.$ref.$sep.http_build_query($params));
  exit;
}
function wants_json(): bool {
  $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
  return (stripos($accept, 'application/json') !== false) || isset($_POST['ajax']);
}

if (empty($_SESSION['user_id'])) {
  wants_json() ? out_json(false, ['error'=>'Not authenticated'])
               : back_redirect(['error'=>'auth']);
}

if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
  wants_json() ? out_json(false, ['error'=>'Invalid CSRF token'])
               : back_redirect(['error'=>'csrf']);
}

$userId    = (int)$_SESSION['user_id'];
$orderId   = (int)($_POST['order_id'] ?? 0);
$newStatus = strtolower(trim((string)($_POST['new_status'] ?? '')));

// Strict, friendly whitelist
$allowed = ['pending','paid','processing','shipped','delivered','completed','cancelled'];
if ($orderId <= 0 || !in_array($newStatus, $allowed, true)) {
  wants_json() ? out_json(false, ['error'=>'Invalid input'])
               : back_redirect(['error'=>'input']);
}

// Get seller id for current user
$st = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ? LIMIT 1");
$st->execute([$userId]);
$sellerId = (int)$st->fetchColumn();
if ($sellerId <= 0) {
  wants_json() ? out_json(false, ['error'=>'Seller profile not found'])
               : back_redirect(['error'=>'noseller']);
}

// Ensure this order has at least one item from this seller
$chk = $pdo->prepare("
  SELECT COUNT(*) FROM order_items oi
  JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = ? AND p.seller_id = ?
");
$chk->execute([$orderId, $sellerId]);
if ((int)$chk->fetchColumn() <= 0) {
  wants_json() ? out_json(false, ['error'=>'You cannot update this order'])
               : back_redirect(['error'=>'notyours']);
}

// Get current status
$cs = $pdo->prepare("SELECT status FROM orders WHERE id = ? LIMIT 1");
$cs->execute([$orderId]);
$current = strtolower((string)$cs->fetchColumn());
if ($current === '') {
  wants_json() ? out_json(false, ['error'=>'Order not found'])
               : back_redirect(['error'=>'notfound']);
}

// Transition rules (keep or relax as needed)
$allowedNext = [
  'pending'    => ['paid','processing','cancelled'],
  'paid'       => ['processing','cancelled'],
  'processing' => ['shipped','cancelled'],
  'shipped'    => ['delivered'],
  'delivered'  => ['completed'],
  'completed'  => [],
  'cancelled'  => [],
];
if ($current !== $newStatus) {
  $next = $allowedNext[$current] ?? [];
  if (!in_array($newStatus, $next, true)) {
    $msg = "Invalid transition: $current → $newStatus";
    wants_json() ? out_json(false, ['error'=>$msg])
                 : back_redirect(['error'=>'transition']);
  }
}

// Update
try {
  $pdo->beginTransaction();

  // touch updated_at if exists
  $hasUpdatedAt = $pdo->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='updated_at' LIMIT 1")->fetchColumn();

  if ($hasUpdatedAt) {
    $upd = $pdo->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ? LIMIT 1");
    $upd->execute([$newStatus, $orderId]);
  } else {
    $upd = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ? LIMIT 1");
    $upd->execute([$newStatus, $orderId]);
  }

  $pdo->commit();

  // JSON or redirect with flash
  wants_json() ? out_json(true, ['status'=>$newStatus])
               : back_redirect(['ok'=>'1','set'=>$newStatus]);

} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('update_order_status error: '.$e->getMessage());
  wants_json() ? out_json(false, ['error'=>'DB error'])
               : back_redirect(['error'=>'dberror']);
}
