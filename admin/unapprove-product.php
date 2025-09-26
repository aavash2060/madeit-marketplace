<?php
require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
  header('Location: ../index.php'); exit;
}

$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($productId <= 0) { header('Location: manage-products.php?error=invalid'); exit; }

$pdo->prepare("UPDATE products SET approved = 0, status = 'pending' WHERE id = ?")->execute([$productId]);

header('Location: manage-products.php?success=unapproved'); exit;
