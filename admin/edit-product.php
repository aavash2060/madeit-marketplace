<?php
require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if ($_SESSION['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

$productId = $_GET['id'] ?? null;
if (!$productId || !is_numeric($productId)) {
    header('Location: manage-products.php?error=invalid');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: manage-products.php?error=notfound');
    exit;
}

$success = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $price = floatval($_POST['price']);
    $stock = intval($_POST['stock']);
    $description = trim($_POST['description']);

    if (!$name || !$price || $stock < 0) {
        $errors[] = "Please fill all fields correctly.";
    } else {
        $stmt = $pdo->prepare("UPDATE products SET name = ?, price = ?, stock = ?, description = ? WHERE id = ?");
        $stmt->execute([$name, $price, $stock, $description, $productId]);
        $success = "Product updated successfully!";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
  <title>Edit Product</title>
  <link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">
</head>
<body>
<div class="admin-section">
  <h1>Edit Product</h1>

  <?php if ($errors): ?>
    <div class="auth-error">
      <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
  <?php elseif ($success): ?>
    <div class="auth-success"><?= $success ?></div>
  <?php endif; ?>

  <form method="POST">
    <label>Name:</label>
    <input type="text" name="name" value="<?= htmlspecialchars($product['name']) ?>" required>

    <label>Price:</label>
    <input type="number" step="0.01" name="price" value="<?= $product['price'] ?>" required>

    <label>Stock:</label>
    <input type="number" name="stock" value="<?= $product['stock'] ?>" required>

    <label>Description:</label>
    <textarea name="description" required><?= htmlspecialchars($product['description']) ?></textarea>

    <button type="submit">Save Changes</button>
  </form>
</div>
</body>
</html>
