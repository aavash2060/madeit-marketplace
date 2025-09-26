<?php
// /madeit/admin/purge-product.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php'); exit;
}

function table_exists(PDO $pdo, string $table): bool {
  $q = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
  $q->execute([$table]);
  return (bool)$q->fetchColumn();
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { header('Location: manage-products.php?error=invalid'); exit; }

// Get product + image path
$prod = $pdo->prepare("SELECT id, image_url FROM products WHERE id = ? LIMIT 1");
$prod->execute([$id]);
$product = $prod->fetch(PDO::FETCH_ASSOC);
if (!$product) { header('Location: manage-products.php?error=invalid'); exit; }

// Block hard delete if it has ever been ordered
$hasOrders = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE product_id = ?");
$hasOrders->execute([$id]);
if ((int)$hasOrders->fetchColumn() > 0) {
  header('Location: manage-products.php?error=has_orders'); exit;
}

try {
  $pdo->beginTransaction();

  // Delete replies -> reviews
  if (table_exists($pdo, 'review_replies')) {
    $pdo->prepare("
      DELETE rr FROM review_replies rr
      JOIN reviews r ON r.id = rr.review_id
      WHERE r.product_id = ?
    ")->execute([$id]);
  }
  if (table_exists($pdo, 'reviews')) {
    $pdo->prepare("DELETE FROM reviews WHERE product_id = ?")->execute([$id]);
  }

  // Clean related lightweight tables if they exist
  if (table_exists($pdo, 'carts')) {
    $pdo->prepare("DELETE FROM carts WHERE product_id = ?")->execute([$id]);
  }
  if (table_exists($pdo, 'favorites')) {
    $pdo->prepare("DELETE FROM favorites WHERE product_id = ?")->execute([$id]);
  }
  if (table_exists($pdo, 'product_images')) {
    $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$id]);
  }

  // Finally delete the product
  $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);

  $pdo->commit();

  // Remove image file (after commit)
  if (!empty($product['image_url'])) {
    $filename = basename($product['image_url']); // prevent path traversal
    $full = realpath(__DIR__ . '/../uploads') . DIRECTORY_SEPARATOR . $filename;
    if ($filename && is_file($full)) { @unlink($full); }
  }

  header('Location: manage-products.php?success=hard_deleted'); exit;

} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  header('Location: manage-products.php?error=purge_failed'); exit;
}
