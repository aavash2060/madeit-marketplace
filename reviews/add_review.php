<?php
require_once __DIR__.'/../includes/session.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/reviews_lib.php';

if (empty($_SESSION['user_id'])) { header('Location: /madeit/auth/login.php'); exit; }

$userId    = (int)$_SESSION['user_id'];
$productId = (int)($_POST['product_id'] ?? 0);
$rating    = (int)($_POST['rating'] ?? 0);
$comment   = trim($_POST['comment'] ?? '');

if ($productId <= 0 || $rating < 1 || $rating > 5) {
  header("Location: /madeit/product-details.php?id=$productId#reviews"); exit;
}

// Optional gate: only buyers can review
if (!isBuyerOfProduct($pdo, $userId, $productId)) {
  header("Location: /madeit/product-details.php?id=$productId#reviews"); exit;
}

try {
  $ins = $pdo->prepare("INSERT INTO reviews (product_id, user_id, rating, comment, status) VALUES (?, ?, ?, ?, 'pending')");
  $ins->execute([$productId, $userId, $rating, $comment ?: null]);
} catch (PDOException $e) {
  // If unique constraint exists (product_id,user_id) -> update instead
  if ($e->errorInfo[1] == 1062) {
    $upd = $pdo->prepare("UPDATE reviews SET rating = ?, comment = ?, status = 'pending', updated_at = NOW() WHERE product_id = ? AND user_id = ?");
    $upd->execute([$rating, $comment ?: null, $productId, $userId]);
  } else { throw $e; }
}

header("Location: /madeit/product-details.php?id=$productId#reviews");
