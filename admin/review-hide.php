<?php
require_once '../includes/session.php'; require_once '../includes/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../index.php'); exit; }
$id = (int)($_GET['id'] ?? 0);
$pdo->prepare("UPDATE reviews SET status = 'hidden' WHERE id = ?")->execute([$id]);
header('Location: manage-reviews.php?status=pending');
