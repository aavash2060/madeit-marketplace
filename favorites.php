<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';

// Redirect if not logged in
if (!isLoggedIn()) {
    header('Location: /madeit/auth/login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Fetch favorite products of the logged-in user
$sql = "SELECT p.id, p.name, p.price, p.image_url 
        FROM favorites f
        JOIN products p ON f.product_id = p.id
        WHERE f.user_id = :user_id";

$stmt = $pdo->prepare($sql);
$stmt->execute(['user_id' => $userId]);
$favorites = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<section class="section-container">
  <h2>Your Favorites</h2>

  <?php if (empty($favorites)): ?>
    <p>You haven't added any favorites yet.</p>
  <?php else: ?>
    <div class="product-grid">
      <?php foreach ($favorites as $product): ?>
        <article class="product-card" aria-label="<?= htmlspecialchars($product['name']) ?>">
          <img 
            src="/madeit/uploads/<?= htmlspecialchars($product['image_url']) ?>" 
            alt="<?= htmlspecialchars($product['name']) ?>" 
            loading="lazy"
            width="250"
            height="220"
          >
          <div class="product-info">
            <h3><?= htmlspecialchars($product['name']) ?></h3>
            <p class="price">$<?= number_format($product['price'], 2) ?></p>
            <a href="/madeit/product-details.php?id=<?= htmlspecialchars($product['id']) ?>" class="view-btn" aria-label="View details for <?= htmlspecialchars($product['name']) ?>">View Details</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
