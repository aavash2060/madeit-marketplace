<?php
// /madeit/admin/delete-product.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

function col_exists(PDO $pdo, string $table, string $col): bool {
    $q = $pdo->prepare("
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ");
    $q->execute([$table, $col]);
    return (bool)$q->fetchColumn();
}

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: manage-products.php?error=invalid_id");
    exit;
}

$productId = (int)$_GET['id'];

// Build dynamic soft-delete fields based on your schema
$setParts = [];
if (col_exists($pdo, 'products', 'status'))     $setParts[] = "status = 'inactive'";
if (col_exists($pdo, 'products', 'approved'))   $setParts[] = "approved = 0";
if (col_exists($pdo, 'products', 'available'))  $setParts[] = "available = 0";
if (col_exists($pdo, 'products', 'is_active'))  $setParts[] = "is_active = 0";
if (col_exists($pdo, 'products', 'deleted_at')) $setParts[] = "deleted_at = NOW()";

if (empty($setParts)) {
    // Nothing to update safely — bail with a helpful message
    header("Location: manage-products.php?error=no_soft_delete_columns");
    exit;
}

$sql = "UPDATE products SET " . implode(', ', $setParts) . " WHERE id = ?";
$stmt = $pdo->prepare($sql);

if ($stmt->execute([$productId])) {
    // Optional: also remove from any search indexes/caches here
    header("Location: manage-products.php?success=soft_deleted");
    exit;
} else {
    header("Location: manage-products.php?error=update_failed");
    exit;
}
