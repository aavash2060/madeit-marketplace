<?php
require_once __DIR__.'/../includes/session.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/reviews_lib.php';

if (empty($_SESSION['user_id'])) { header('Location: /madeit/auth/login.php'); exit; }

// map user → seller
$st = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ? LIMIT 1");
$st->execute([$_SESSION['user_id']]);
$sellerId = (int)($st->fetchColumn() ?: 0);
if (!$sellerId) { header('Location: /madeit/sellers/dashboard.php'); exit; }

$reviewId = (int)($_POST['review_id'] ?? 0);
$reply    = trim($_POST['reply'] ?? '');

if ($reviewId <= 0 || $reply === '') { header('Location: /madeit/sellers/dashboard.php'); exit; }

// ensure this review belongs to a product of this seller
if (!reviewBelongsToProductOfSeller($pdo, $reviewId, $sellerId)) { header('Location: /madeit/sellers/dashboard.php'); exit; }

$ins = $pdo->prepare("INSERT INTO review_replies (review_id, seller_id, reply, status) VALUES (?, ?, ?, 'pending')");
$ins->execute([$reviewId, $sellerId, $reply]);

// redirect back to product
$pidSt = $pdo->prepare("SELECT product_id FROM reviews WHERE id = ?");
$pidSt->execute([$reviewId]);
$productId = (int)$pidSt->fetchColumn();

header("Location: /madeit/product-details.php?id=$productId#reviews");
