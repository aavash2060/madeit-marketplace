<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';
include __DIR__ . '/includes/header.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ---- 1) Validate product id ----
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    echo "<main class='container'><p>Invalid product ID.</p></main>";
    include __DIR__ . '/includes/footer.php';
    exit;
}

// ---- 2) Handle review submit (requires login) ----
// insert as 'pending'; if a review exists, update & set to 'pending'
$reviewErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_review'])) {
    if (empty($_SESSION['user_id'])) {
        $reviewErrors[] = 'You must be logged in to post a review.';
    } else {
        $rating  = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;
        $comment = trim($_POST['comment'] ?? '');
        if ($rating < 1 || $rating > 5) $reviewErrors[] = 'Rating must be between 1 and 5.';

        if (empty($reviewErrors)) {
            $chk = $pdo->prepare("SELECT id FROM reviews WHERE product_id = ? AND user_id = ? LIMIT 1");
            $chk->execute([$id, $_SESSION['user_id']]);
            $existingId = $chk->fetchColumn();

            if ($existingId) {
                $upd = $pdo->prepare("UPDATE reviews SET rating = ?, comment = ?, status = 'pending', updated_at = NOW() WHERE id = ?");
                $upd->execute([$rating, $comment ?: null, $existingId]);
            } else {
                $ins = $pdo->prepare("INSERT INTO reviews (product_id, user_id, rating, comment, status) VALUES (?, ?, ?, ?, 'pending')");
                $ins->execute([$id, $_SESSION['user_id'], $rating, $comment ?: null]);
            }
            header("Location: product-details.php?id={$id}#reviews");
            exit;
        }
    }
}

// ---- 3) Fetch product + seller + category + rating summary ----
// only approved reviews count toward avg/count; ensure seller_name is never NULL
$sql = "
  SELECT 
    p.id, p.name, p.description, p.price, p.available, p.image_url,
    p.category_id, p.seller_id,
    c.name AS category_name,
    COALESCE(s.shop_name, s.name, CONCAT('Seller #', s.id), 'Unknown Seller') AS seller_name,
    (SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') AS avg_rating,
    (SELECT COUNT(*)     FROM reviews r WHERE r.product_id = p.id AND r.status = 'approved') AS rating_count
  FROM products p
  LEFT JOIN categories c ON c.id = p.category_id
  LEFT JOIN sellers s    ON s.id = p.seller_id
  WHERE p.id = ?
  LIMIT 1
";
$st = $pdo->prepare($sql);
$st->execute([$id]);
$product = $st->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    echo "<main class='container'><p>Product not found or unavailable.</p></main>";
    include __DIR__ . '/includes/footer.php';
    exit;
}

// ---- 3.1) Is the logged-in user the seller of this product? (for reply form) ----
$isOwnerSeller = false;
if (!empty($_SESSION['user_id'])) {
    $own = $pdo->prepare("SELECT s.id 
                          FROM sellers s 
                          JOIN products p ON p.seller_id = s.id 
                          WHERE s.user_id = ? AND p.id = ? LIMIT 1");
    $own->execute([$_SESSION['user_id'], $product['id']]);
    $isOwnerSeller = (bool)$own->fetchColumn();
}

// ---- 4) Fetch reviews (approved for everyone; plus the current user's own review even if pending) ----
$revParams = [$id];

if (!empty($_SESSION['user_id'])) {
  $revSql = "
    SELECT r.id, r.user_id, r.rating, r.comment, r.created_at, r.status,
           COALESCE(u.name, u.email) AS reviewer
    FROM reviews r
    LEFT JOIN users u ON u.id = r.user_id
    WHERE r.product_id = ?
      AND (r.status = 'approved' OR r.user_id = ?)
    ORDER BY r.created_at DESC
    LIMIT 50
  ";
  $revParams[] = (int)$_SESSION['user_id'];
} else {
  $revSql = "
    SELECT r.id, r.user_id, r.rating, r.comment, r.created_at, r.status,
           COALESCE(u.name, u.email) AS reviewer
    FROM reviews r
    LEFT JOIN users u ON u.id = r.user_id
    WHERE r.product_id = ? AND r.status = 'approved'
    ORDER BY r.created_at DESC
    LIMIT 50
  ";
}

$rev = $pdo->prepare($revSql);
$rev->execute($revParams);
$reviews = $rev->fetchAll(PDO::FETCH_ASSOC);

// ---- 4.1) Fetch approved seller replies for the loaded reviews ----
$repliesByReview = [];
$reviewIds = array_column($reviews, 'id');
if (!empty($reviewIds)) {
    $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
    $qr = $pdo->prepare("
      SELECT rr.review_id, rr.reply, rr.created_at,
             COALESCE(s.shop_name, s.name, CONCAT('Seller #', s.id)) AS seller_name
      FROM review_replies rr
      JOIN sellers s ON s.id = rr.seller_id
      WHERE rr.status = 'approved' AND rr.review_id IN ($placeholders)
      ORDER BY rr.created_at ASC
    ");
    $qr->execute($reviewIds);
    foreach ($qr->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $repliesByReview[(int)$row['review_id']][] = $row;
    }
}

// ---- 5) Related products (same category, exclude current) ----
$rel = $pdo->prepare("
  SELECT p.id, p.name, p.price, p.image_url
  FROM products p
  WHERE p.category_id = ?
    AND p.id <> ?
    AND p.approved = 1
    AND p.available > 0
  ORDER BY p.created_at DESC
  LIMIT 8
");
$rel->execute([(int)$product['category_id'], $id]);
$related = $rel->fetchAll(PDO::FETCH_ASSOC);

// ---- 6) Pending reviews count for admins (for this product) ----
$pendingCount = 0;
if (($_SESSION['role'] ?? '') === 'admin') {
  $pc = $pdo->prepare("SELECT COUNT(*) FROM reviews WHERE product_id = ? AND status = 'pending'");
  $pc->execute([$id]);
  $pendingCount = (int)$pc->fetchColumn();
}
?>

<head>
  <link rel="stylesheet" href="/madeit/assets/css/style.css">
</head>

<section class="section-container product-detail">
  <div class="product-images">
    <img src="/madeit/uploads/<?= htmlspecialchars($product['image_url']) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
  </div>

  <div class="product-info-detail">
    <h1><?= htmlspecialchars($product['name']) ?></h1>

    <?php if ($product['avg_rating'] !== null): ?>
      <div class="meta" style="margin: 6px 0 10px;">
        <span class="stars"><?= number_format((float)$product['avg_rating'], 1) ?>★</span>
        <span class="count">(<?= (int)$product['rating_count'] ?> reviews)</span>
        <span class="category"> · in <?= htmlspecialchars($product['category_name'] ?? 'Uncategorized') ?></span>
      </div>
    <?php else: ?>
      <div class="meta" style="margin: 6px 0 10px;">
        <span class="category">in <?= htmlspecialchars($product['category_name'] ?? 'Uncategorized') ?></span>
      </div>
    <?php endif; ?>

    <p class="price">$<?= number_format((float)$product['price'], 2) ?></p>

    <p class="stock <?= (int)$product['available'] > 0 ? 'in' : 'out' ?>">
      <?php if ((int)$product['available'] > 0): ?>
        In stock: <?= (int)$product['available'] ?>
      <?php else: ?>
        Out of stock
      <?php endif; ?>
    </p>

    <p class="seller" style="margin: 8px 0 16px;">
      <strong>Seller:</strong>
      <?php if (!empty($product['seller_id'])): ?>
        <a href="seller.php?id=<?= (int)$product['seller_id'] ?>">
          <?= htmlspecialchars($product['seller_name'] ?? 'Unknown Seller') ?>
        </a>
      <?php else: ?>
        <?= htmlspecialchars($product['seller_name'] ?? 'Unknown Seller') ?>
      <?php endif; ?>
    </p>

    <p class="description"><?= nl2br(htmlspecialchars($product['description'] ?? 'No description available.')) ?></p>

    <!-- Add to Cart Form -->
    <form action="/madeit/add_to_cart.php" method="POST" style="margin-top: 20px;">
      <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
      <label for="quantity">Quantity:</label>
      <input
        type="number"
        id="quantity"
        name="quantity"
        value="1"
        min="1"
        max="<?= max(1, (int)$product['available']) ?>"
        style="width: 60px; margin-left: 10px;"
        <?= (int)$product['available'] <= 0 ? 'disabled' : '' ?>
      >
      <button type="submit" class="btn-primary" style="margin-left: 20px;" <?= (int)$product['available'] <= 0 ? 'disabled' : '' ?>>
        Add to Cart
      </button>
    </form>
  </div>
</section>

<!-- Reviews -->
<section id="reviews" class="section-container product-reviews" style="margin-top: 30px;">
  <h2 style="display:flex; align-items:center; justify-content:space-between;">
    <span>Customer Reviews</span>
    <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
      <a
        href="/madeit/admin/manage-reviews.php?status=pending&product_id=<?= (int)$product['id'] ?>"
        class="btn-sm"
        style="text-decoration:none; padding:6px 10px; border-radius:6px; background:#111827; color:#fff;"
        title="Moderate reviews for this product"
      >
        Review queue<?= $pendingCount ? " ({$pendingCount})" : "" ?>
      </a>
    <?php endif; ?>
  </h2>

  <?php if (!empty($reviewErrors)): ?>
    <div class="alert error">
      <?php foreach ($reviewErrors as $err): ?>
        <p><?= htmlspecialchars($err) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="reviews-list">
    <?php if (empty($reviews)): ?>
      <p>No reviews yet.</p>
    <?php else: ?>
      <?php foreach ($reviews as $rv): ?>
        <?php
          $isOwner = !empty($_SESSION['user_id']) && ((int)$rv['user_id'] === (int)$_SESSION['user_id']);
          // Build a status badge visible ONLY to the author if not approved
          $statusBadge = '';
          if ($isOwner && isset($rv['status']) && $rv['status'] !== 'approved') {
            $label = ucfirst($rv['status']); // pending | rejected | hidden
            $color = ($rv['status'] === 'pending') ? '#EAB308' : (($rv['status'] === 'rejected') ? '#DC2626' : '#6B7280');
            $statusBadge = '<span style="margin-left:8px; padding:2px 6px; border-radius:10px; background:'.$color.'; color:#fff; font-size:12px;">'.$label.'</span>';
          }
        ?>
        <article class="review" style="border-bottom: 1px solid #eee; padding: 10px 0;">
          <div class="review-head" style="display:flex; gap:10px; align-items:center;">
            <strong><?= htmlspecialchars($rv['reviewer'] ?? 'User') ?></strong>
            <span><?= (int)$rv['rating'] ?>★</span>
            <time datetime="<?= htmlspecialchars($rv['created_at']) ?>" style="color:#666;">
              <?= htmlspecialchars(date('M j, Y', strtotime($rv['created_at']))) ?>
            </time>
            <?= $statusBadge ?>
          </div>

          <?php if (!empty($rv['comment'])): ?>
            <p class="review-text" style="margin:6px 0 0;"><?= nl2br(htmlspecialchars($rv['comment'])) ?></p>
          <?php endif; ?>

          <?php if ($isOwner): ?>
            <div class="review-actions" style="margin-top:6px;">
              <button type="button" class="btn-sm" onclick="toggleEdit(<?= (int)$rv['id'] ?>)">Edit</button>
              <form method="POST" action="/madeit/reviews/delete_review.php" style="display:inline;" onsubmit="return confirm('Delete this review?');">
                <input type="hidden" name="review_id" value="<?= (int)$rv['id'] ?>">
                <button type="submit" class="btn-sm red">Delete</button>
              </form>
            </div>

            <!-- Inline edit form (hidden until Edit is clicked) -->
            <form id="edit-form-<?= (int)$rv['id'] ?>" class="edit-review-form" method="POST" action="/madeit/reviews/edit_review.php" style="display:none; margin-top:8px;">
              <input type="hidden" name="review_id" value="<?= (int)$rv['id'] ?>">
              <label>Rating</label>
              <select name="rating" required>
                <?php for ($i=5;$i>=1;$i--): ?>
                  <option value="<?= $i ?>" <?= ((int)$rv['rating'] === $i) ? 'selected' : '' ?>><?= $i ?> ★</option>
                <?php endfor; ?>
              </select>

              <label style="display:block; margin-top:6px;">Comment</label>
              <textarea name="comment" rows="3"><?= htmlspecialchars($rv['comment'] ?? '') ?></textarea>

              <div style="margin-top:6px;">
                <button type="submit" class="btn-sm">Save</button>
                <button type="button" class="btn-sm" onclick="toggleEdit(<?= (int)$rv['id'] ?>)">Cancel</button>
              </div>
              <p class="muted" style="margin-top:4px;">After editing, your review goes back to moderation (pending) until an admin approves it.</p>
            </form>
          <?php endif; ?>

          <?php if (!empty($repliesByReview[(int)$rv['id']])): ?>
            <?php foreach ($repliesByReview[(int)$rv['id']] as $rep): ?>
              <div class="seller-reply" style="margin:8px 0 0 16px; padding:10px; background:#fafafa; border-left:3px solid #ddd;">
                <strong>Seller reply — <?= htmlspecialchars($rep['seller_name']) ?></strong><br>
                <?= nl2br(htmlspecialchars($rep['reply'])) ?>
                <div class="muted" style="font-size:12px;"><?= date('M j, Y', strtotime($rep['created_at'])) ?></div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>

          <?php if ($isOwnerSeller): ?>
            <form method="POST" action="/madeit/sellers/reply_review.php" style="margin:10px 0 0 16px;">
              <input type="hidden" name="review_id" value="<?= (int)$rv['id'] ?>">
              <textarea name="reply" rows="2" placeholder="Write a seller reply…" required></textarea>
              <button class="btn-sm" type="submit">Reply</button>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="review-form-card" style="margin-top: 16px;">
    <h3>Write a review</h3>
    <?php if (empty($_SESSION['user_id'])): ?>
      <p><a href="/madeit/auth/login.php">Log in</a> to write a review.</p>
    <?php else: ?>
      <form method="POST" action="product-details.php?id=<?= (int)$product['id'] ?>#reviews">
        <input type="hidden" name="add_review" value="1">
        <label for="rating">Rating</label>
        <select id="rating" name="rating" required>
          <option value="">Select…</option>
          <option value="5">5 – Excellent</option>
          <option value="4">4 – Good</option>
          <option value="3">3 – Average</option>
          <option value="2">2 – Poor</option>
          <option value="1">1 – Terrible</option>
        </select>

        <label for="comment" style="display:block; margin-top:8px;">Comment (optional)</label>
        <textarea id="comment" name="comment" rows="4" placeholder="What did you like or dislike?"></textarea>

        <button type="submit" class="btn-primary" style="margin-top:8px;">Submit Review</button>
      </form>
    <?php endif; ?>
  </div>
</section>

<!-- Tiny JS for inline edit toggle (move to /madeit/assets/js/main.js if you prefer) -->
<script>
function toggleEdit(id){
  const el = document.getElementById('edit-form-' + id);
  if (!el) return;
  el.style.display = (el.style.display === 'none' || !el.style.display) ? 'block' : 'none';
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
