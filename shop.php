<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/db.php';

/**
 * Helpers
 */
function tableExists(PDO $pdo, string $table): bool {
  try {
    $pdo->query("SELECT 1 FROM `$table` LIMIT 1");
    return true;
  } catch (Throwable $e) {
    return false;
  }
}

$hasReviews = tableExists($pdo, 'reviews'); // optional
// If your reviews table has different name/columns, tell me—we’ll adjust.

/**
 * 1) Pre-fetch UI data
 */
$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$sellers    = $pdo->query("SELECT id, COALESCE(shop_name, name) AS seller_name FROM sellers ORDER BY seller_name")->fetchAll(PDO::FETCH_ASSOC);

$priceRange = $pdo->query("SELECT MIN(price) AS min_price, MAX(price) AS max_price FROM products WHERE approved = 1 AND available > 0")->fetch(PDO::FETCH_ASSOC);
$hintMin = $priceRange['min_price'] !== null ? (float)$priceRange['min_price'] : 0.00;
$hintMax = $priceRange['max_price'] !== null ? (float)$priceRange['max_price'] : 0.00;

/**
 * 2) Read filters
 */
$selectedCategory = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$q               = isset($_GET['q']) ? trim($_GET['q']) : '';
$minPrice        = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
$maxPrice        = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
$selectedSeller  = isset($_GET['seller']) ? (int)$_GET['seller'] : 0;
$minRating       = isset($_GET['rating']) && $_GET['rating'] !== '' ? (int)$_GET['rating'] : 0;
$sort            = isset($_GET['sort']) ? $_GET['sort'] : 'newest';

/** Sort map — popularity from order_items count */
$sortMap = [
  'newest'     => 'p.created_at DESC',
  'price_asc'  => 'p.price ASC',
  'price_desc' => 'p.price DESC',
  'popularity' => 'COALESCE(s.sales_count, 0) DESC, p.created_at DESC'
];
$orderBy = $sortMap[$sort] ?? $sortMap['newest'];

/**
 * 3) Build query
 * - Popularity via order_items
 * - Ratings join only if reviews table exists (avg + count)
 */
$sql = "
  SELECT 
    p.id, p.name, p.price, p.image_url, p.created_at,
    c.name AS category_name,
    COALESCE(s.sales_count, 0) AS sales_count
    " . ($hasReviews ? ",
    COALESCE(r.avg_rating, 0) AS avg_rating,
    COALESCE(r.rating_count, 0) AS rating_count" : ",
    0 AS avg_rating,
    0 AS rating_count") . "
  FROM products p
  LEFT JOIN categories c ON p.category_id = c.id
  LEFT JOIN (
    SELECT product_id, COUNT(*) AS sales_count
    FROM order_items
    GROUP BY product_id
  ) s ON s.product_id = p.id
  " . ($hasReviews ? "
  LEFT JOIN (
    SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS rating_count
    FROM reviews
    GROUP BY product_id
  ) r ON r.product_id = p.id
  " : "") . "
  WHERE p.approved = 1 AND p.available > 0
";

$params = [];

/** Filters */
if ($selectedCategory > 0) {
  $sql .= " AND p.category_id = :category_id";
  $params[':category_id'] = $selectedCategory;
}

if ($q !== '') {
  $sql .= " AND (p.name LIKE :kw OR p.description LIKE :kw OR p.tags LIKE :kw)";
  $params[':kw'] = '%' . $q . '%';
}

if ($minPrice !== null) {
  $sql .= " AND p.price >= :min_price";
  $params[':min_price'] = $minPrice;
}
if ($maxPrice !== null) {
  $sql .= " AND p.price <= :max_price";
  $params[':max_price'] = $maxPrice;
}

if ($selectedSeller > 0) {
  $sql .= " AND p.seller_id = :seller_id";
  $params[':seller_id'] = $selectedSeller;
}

if ($hasReviews && $minRating > 0) {
  $sql .= " AND COALESCE(r.avg_rating, 0) >= :min_rating";
  $params[':min_rating'] = $minRating;
}

/** Sorting */
$sql .= " ORDER BY {$orderBy}";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet" href="assets/css/shop.css">

<section class="shop-section">
  <div class="shop-header">
    <h2>Explore Products</h2>
    <button class="filter-toggle" onclick="document.querySelector('.shop-filters').classList.toggle('open')">☰ Filter</button>
  </div>

  <div class="shop-container">
    <!-- Sidebar Filter -->
    <aside class="shop-filters">
      <form method="GET" action="shop.php" id="filterForm">
        <!-- Search -->
        <label for="q">Search</label>
        <input 
          type="search" 
          id="q" 
          name="q" 
          placeholder="Search products by name or keywords…" 
          value="<?= htmlspecialchars($q) ?>"
        />

        <!-- Category -->
        <label for="category">Category</label>
        <select name="category" id="category" onchange="document.getElementById('filterForm').submit()">
          <option value="0">All Categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>" <?= $selectedCategory === (int)$cat['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <!-- Price Range -->
        <div class="price-row">
          <div>
            <label for="min_price">Min Price</label>
            <input 
              type="number" step="0.01" min="0" 
              id="min_price" name="min_price"
              placeholder="<?= $hintMin ? number_format($hintMin, 2) : '0.00' ?>"
              value="<?= $minPrice !== null ? htmlspecialchars((string)$minPrice) : '' ?>"
            />
          </div>
          <div>
            <label for="max_price">Max Price</label>
            <input 
              type="number" step="0.01" min="0" 
              id="max_price" name="max_price"
              placeholder="<?= $hintMax ? number_format($hintMax, 2) : '' ?>"
              value="<?= $maxPrice !== null ? htmlspecialchars((string)$maxPrice) : '' ?>"
            />
          </div>
        </div>

        <!-- Seller -->
        <label for="seller">Seller</label>
        <select name="seller" id="seller" onchange="document.getElementById('filterForm').submit()">
          <option value="0">All Sellers</option>
          <?php foreach ($sellers as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= $selectedSeller === (int)$s['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($s['seller_name'] ?? ('Seller #' . (int)$s['id'])) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <!-- Rating (only if reviews table exists) -->
        <?php if ($hasReviews): ?>
          <label for="rating">Minimum Rating</label>
          <select name="rating" id="rating" onchange="document.getElementById('filterForm').submit()">
            <option value="">All Ratings</option>
            <option value="4" <?= $minRating === 4 ? 'selected' : '' ?>>4★ & Above</option>
            <option value="3" <?= $minRating === 3 ? 'selected' : '' ?>>3★ & Above</option>
            <option value="2" <?= $minRating === 2 ? 'selected' : '' ?>>2★ & Above</option>
            <option value="1" <?= $minRating === 1 ? 'selected' : '' ?>>1★ & Above</option>
          </select>
        <?php endif; ?>

        <!-- Sorting -->
        <label for="sort">Sort by</label>
        <select name="sort" id="sort" onchange="document.getElementById('filterForm').submit()">
          <option value="newest"     <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
          <option value="price_asc"  <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
          <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
          <option value="popularity" <?= $sort === 'popularity' ? 'selected' : '' ?>>Popularity</option>
        </select>

        <button type="submit" class="apply-btn">Apply</button>
      </form>
    </aside>

    <!-- Product Grid -->
    <div class="product-list">
      <?php if (empty($products)): ?>
        <p>No products found.</p>
      <?php else: ?>
        <div class="product-grid">
          <?php foreach ($products as $product): ?>
            <article class="product-card shop">
              <img 
                src="/madeit/uploads/<?= htmlspecialchars($product['image_url']) ?>" 
                alt="<?= htmlspecialchars($product['name']) ?>" 
                loading="lazy"
              >
              <div class="product-info shop">
                <h3><?= htmlspecialchars($product['name']) ?></h3>

                <?php if ($hasReviews && (float)$product['avg_rating'] > 0): ?>
                  <div class="rating">
                    <span><?= number_format((float)$product['avg_rating'], 1) ?>★</span>
                    <small>(<?= (int)$product['rating_count'] ?>)</small>
                  </div>
                <?php endif; ?>

                <p class="price">$<?= number_format((float)$product['price'], 2) ?></p>
                <a href="product-details.php?id=<?= (int)$product['id'] ?>" class="view-btn">View Details</a>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<script>
  // Submit on Enter in search field only
  document.getElementById('q')?.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      document.getElementById('filterForm').submit();
    }
  });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
