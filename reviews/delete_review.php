<?php
require_once __DIR__.'/../includes/session.php';
require_once __DIR__.'/../includes/db.php';

if (empty($_SESSION['user_id'])) { header('Location: /madeit/auth/login.php'); exit; }

$reviewId = (int)($_POST['review_id'] ?? 0);
$st = $pdo->prepare("SELECT product_id FROM reviews WHERE id = ? AND user_id = ?");
$st->execute([$reviewId, $_SESSION['user_id']]);
$productId = (int)($st->fetchColumn() ?: 0);
if (!$productId) { header('Location: /madeit/'); exit; }

$pdo->prepare("DELETE FROM reviews WHERE id = ?")->execute([$reviewId]);
header("Location: /madeit/product-details.php?id=$productId#reviews");
