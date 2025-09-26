<?php
require_once '../includes/db.php';
require_once '../includes/auth_guard.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../index.php'); exit; }

$userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($userId <= 0) { header('Location: manage-users.php?error=invalid'); exit; }

$pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$userId]);
header('Location: manage-users.php?success=suspended'); exit;
