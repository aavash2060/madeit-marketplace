<?php
require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
  header('Location: ../index.php'); exit;
}

$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($productId <= 0) { header('Location: manage-products.php?error=invalid'); exit; }

// Set approved=1 (and optionally keep status for backwards compatibility)
$pdo->prepare("UPDATE products SET approved = 1, status = 'approved' WHERE id = ?")->execute([$productId]);

header('Location: manage-products.php?success=approved'); exit;
