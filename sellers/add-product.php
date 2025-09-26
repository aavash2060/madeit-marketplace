<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
?>





<?php
require_once '../includes/db.php';
require_once '../includes/session.php';

$errors = [];
$success = '';

// Get seller ID from session
$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    header("Location: ../auth/login.php");
    exit;
}

$stmt = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ?");
$stmt->execute([$userId]);
$seller = $stmt->fetch();
$sellerId = $seller['id'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sellerId) {
    $name = trim($_POST['name']);
    $desc = trim($_POST['description']);
    $price = floatval($_POST['price']);

    if ($_FILES['image']['error'] === 0) {
        $imageName = time() . '-' . basename($_FILES['image']['name']);
        $targetPath = '../uploads/' . $imageName;

        if (move_uploaded_file($_FILES['image']['tmp_name'], $targetPath)) {
            $stmt = $pdo->prepare("INSERT INTO products (seller_id, name, description, price, image_url, approved) VALUES (?, ?, ?, ?, ?, 0)");
            $stmt->execute([$sellerId, $name, $desc, $price, $imageName]);

            $success = "Product submitted! Awaiting admin approval.";
        } else {
            $errors[] = "Failed to move uploaded file.";
        }
    } else {
        $errors[] = "Error uploading image.";
    }
}
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Add Product - Seller</title>
  <link rel="stylesheet" href="/madeit/assets/css/style.css">
</head>
<body>

<div class="auth-container">
  <h2>Add New Product</h2>

  <?php if ($errors): ?>
    <div class="auth-error">
      <?php foreach ($errors as $e): ?>
        <p><?= htmlspecialchars($e) ?></p>
      <?php endforeach; ?>
    </div>
  <?php elseif ($success): ?>
    <div class="auth-success"><?= $success ?></div>
  <?php endif; ?>

  <form action="add-product.php" method="POST" enctype="multipart/form-data">
  <label for="image">Upload Product Image:</label>
  <input type="file" name="image" accept="image/*" required>

  <label for="name">Product Name:</label>
  <input type="text" name="name" required>

  <label for="description">Description:</label>
  <textarea name="description" required></textarea>

  <label for="price">Price:</label>
  <input type="number" name="price" step="0.01" required>

  <button type="submit">Add Product</button>
</form>

</div>

</body>
</html>
