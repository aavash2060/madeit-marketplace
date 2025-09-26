<?php
require_once 'includes/db.php';
require_once 'includes/session.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: auth/login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update'])) {
        foreach ($_POST['quantities'] as $cart_id => $qty) {
            $qty = max(1, (int)$qty);
            $stmt = $pdo->prepare("UPDATE carts SET quantity = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$qty, $cart_id, $user_id]);
        }
    } elseif (isset($_POST['remove'])) {
        $cart_id = (int)$_POST['remove'];
        $stmt = $pdo->prepare("DELETE FROM carts WHERE id = ? AND user_id = ?");
        $stmt->execute([$cart_id, $user_id]);
    }
    header('Location: cart.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT c.id AS cart_id, p.id AS product_id, p.name, p.price, p.image_url, c.quantity 
    FROM carts c
    JOIN products p ON c.product_id = p.id
    WHERE c.user_id = ?
");
$stmt->execute([$user_id]);
$cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = 0;
foreach ($cart_items as $item) {
    $total += $item['price'] * $item['quantity'];
}
?>

<?php include 'includes/header.php'; ?>

<section class="section-container">
  <h2>Your Shopping Cart</h2>
  <?php if (!$cart_items): ?>
    <p>Your cart is empty. <a href="shop.php">Go shopping</a>.</p>
  <?php else: ?>
    <form method="POST" action="cart.php">
      <table class="cart-table" style="width:100%; max-width:900px; margin:auto;">
        <thead>
          <tr>
            <th>Product</th>
            <th>Price</th>
            <th>Quantity</th>
            <th>Subtotal</th>
            <th>Remove</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cart_items as $item): ?>
            <tr>
              <td>
                <img src="uploads/<?php echo htmlspecialchars($item['image_url']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" style="height:50px; vertical-align:middle;">
                <?php echo htmlspecialchars($item['name']); ?>
              </td>
              <td>$<?php echo number_format($item['price'], 2); ?></td>
              <td>
                <input type="number" name="quantities[<?php echo $item['cart_id']; ?>]" value="<?php echo $item['quantity']; ?>" min="1" style="width:50px;">
              </td>
              <td>$<?php echo number_format($item['price'] * $item['quantity'], 2); ?></td>
              <td>
                <button type="submit" name="remove" value="<?php echo $item['cart_id']; ?>" style="background:none; border:none; color:red; cursor:pointer;">✕</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div style="max-width:900px; margin:auto; text-align:right; margin-top:15px;">
        <strong>Total: $<?php echo number_format($total, 2); ?></strong>
      </div>

      <div style="max-width:900px; margin:auto; margin-top:20px; text-align:right;">
        <button type="submit" name="update" class="btn-primary">Update Cart</button>
        <a href="checkout.php" class="btn-primary" style="margin-left:10px;">Proceed to Checkout</a>
      </div>
    </form>
  <?php endif; ?>
</section>

<?php include 'includes/footer.php'; ?>
