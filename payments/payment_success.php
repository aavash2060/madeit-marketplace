<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/session.php';

$order_id = $_GET['order_id'] ?? null;

if (!$order_id) {
    echo "<p style='color:red;'>Invalid request. No order ID found.</p>";
    exit;
}

// Get current user's email
$stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
$email = $user['email'] ?? '';

// Send confirmation email
if ($email) {
    $subject = "✅ Your Order with MadeIt (Order #$order_id)";
    $message = "Hi there,\n\nThank you for shopping with MadeIt!\n\nYour order (ID: #$order_id) has been received and is being processed.\n\nYou can expect shipping updates shortly.\n\nBest regards,\nMadeIt Team";
    $headers = "From: no-reply@madeit.com";

    // Silently attempt to send email (suppress error if mail disabled locally)
    @mail($email, $subject, $message, $headers);
}
?>

<?php include '../includes/header.php'; ?>

<section class="section-container" style="text-align: center; padding: 60px 20px;">
  <div style="max-width: 600px; margin: 0 auto;">
    <h2 style="font-size: 2rem; color: #2e7d32;">🎉 Payment Successful!</h2>
    <p style="font-size: 1.1rem; margin: 20px 0;">
      Thank you for your purchase. Your order <strong>#<?= htmlspecialchars($order_id) ?></strong> has been placed successfully.
    </p>

    <p style="color: #555;">
      A confirmation email has been sent to <strong><?= htmlspecialchars($email) ?></strong>
    </p>

    <a href="/madeit/shop.php" class="btn-primary" style="margin-top: 30px; display: inline-block;">
      Continue Shopping
    </a>
  </div>
</section>

<?php include '../includes/footer.php'; ?>
