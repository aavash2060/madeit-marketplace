<?php
require_once 'includes/db.php';
require_once 'includes/session.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: auth/login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$product_id = (int)($_POST['product_id'] ?? 0);
if (!$product_id) {
    header('Location: shop.php');
    exit;
}

// Check if product already in cart
$stmt = $pdo->prepare("SELECT id, quantity FROM carts WHERE user_id = ? AND product_id = ?");
$stmt->execute([$user_id, $product_id]);
$cartItem = $stmt->fetch();

if ($cartItem) {
    // Update quantity
    $newQty = $cartItem['quantity'] + 1;
    $stmt = $pdo->prepare("UPDATE carts SET quantity = ? WHERE id = ?");
    $stmt->execute([$newQty, $cartItem['id']]);
} else {
    // Insert new cart record
    $stmt = $pdo->prepare("INSERT INTO carts (user_id, product_id, quantity) VALUES (?, ?, 1)");
    $stmt->execute([$user_id, $product_id]);
}

header('Location: cart.php');
exit;
