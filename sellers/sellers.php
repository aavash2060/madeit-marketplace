<?php
// File: sellers/onboard.php
require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/auth_guard.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

// Check if user already is a seller
$stmt = $pdo->prepare("SELECT * FROM sellers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$seller = $stmt->fetch();

if ($seller) {
    header('Location: dashboard.php'); // redirect to seller dashboard if already seller
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $shop_name = $_POST['shop_name'] ?? '';
    $description = $_POST['description'] ?? '';

    $stmt = $pdo->prepare("INSERT INTO sellers (user_id, shop_name, description) VALUES (?, ?, ?)");
    $stmt->execute([$_SESSION['user_id'], $shop_name, $description]);

    header('Location: dashboard.php');
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Become a Seller</title>
</head>
<body>
<h2>Seller Onboarding</h2>
<form method="POST">
    <label>Shop Name:</label>
    <input type="text" name="shop_name" required><br>
    <label>Description:</label><br>
    <textarea name="description" rows="4" cols="50" required></textarea><br>
    <button type="submit">Register as Seller</button>
</form>
</body>
</html>
