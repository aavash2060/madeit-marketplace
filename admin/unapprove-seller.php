<?php
require_once '../includes/db.php';
require_once '../includes/auth_guard.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../index.php'); exit; }

$sellerId = isset($_GET['seller_id']) ? (int)$_GET['seller_id'] : 0;
if ($sellerId <= 0) { header('Location: manage-users.php?error=invalid'); exit; }

$pdo->prepare("UPDATE sellers SET approved = 0 WHERE id = ?")->execute([$sellerId]);
header('Location: manage-users.php?success=seller_unapproved'); exit;
