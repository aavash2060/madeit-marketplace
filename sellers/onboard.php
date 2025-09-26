<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/auth_guard.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

// Check if user is already a seller
$stmt = $pdo->prepare("SELECT * FROM sellers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$seller = $stmt->fetch();

if ($seller) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? ''); // NEW: Seller's actual name
    $shop_name = trim($_POST['shop_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $logo_url = trim($_POST['logo_url'] ?? '');
    $opening_hours = trim($_POST['opening_hours'] ?? '');
    $shipping_policies = trim($_POST['shipping_policies'] ?? '');

    if (!$name || !$shop_name || !$description) {
        $error = "Name, Shop Name and Description are required.";
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO sellers (user_id, name, shop_name, description, logo_url, opening_hours, shipping_policies, approved)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            $name,
            $shop_name,
            $description,
            $logo_url,
            $opening_hours,
            $shipping_policies
        ]);

        $success = "Your application has been submitted. Await admin approval.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Seller Onboarding</title>
    <link rel="stylesheet" href="/madeit/assets/css/style.css">
</head>
<body>
    <div class="auth-container">
        <h2>Become a Seller</h2>

        <?php if ($error): ?>
            <div class="auth-error"><?= htmlspecialchars($error) ?></div>
        <?php elseif ($success): ?>
            <div class="auth-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <label>Your Name:</label> <!-- NEW FIELD -->
            <input type="text" name="name" required>

            <label>Shop Name:</label>
            <input type="text" name="shop_name" required>

            <label>Description:</label>
            <textarea name="description" required></textarea>

            <label>Logo URL:</label>
            <input type="text" name="logo_url">

            <label>Opening Hours:</label>
            <input type="text" name="opening_hours" placeholder="e.g., Mon–Fri 9am–6pm">

            <label>Shipping Policies:</label>
            <textarea name="shipping_policies"></textarea>

            <button type="submit">Register as Seller</button>
        </form>
    </div>
</body>
</html>
