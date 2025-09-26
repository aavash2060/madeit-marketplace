<?php
require_once 'includes/db.php';
require_once 'includes/session.php';

?>

<link rel="stylesheet" href="/madeit/assets/css/style.css">
<script defer src="assets/js/main.js"></script>

<!-- Slick CSS -->
<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.css"/>
<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick-theme.css"/>

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<!-- Slick JS -->
<script type="text/javascript" src="https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.min.js"></script>

<!-- ========== HEADER ========== -->
<!-- ========== HEADER ========== -->
<header class="main-header">


  <div class="header-content">

    <!-- Left: Logo -->
    <div class="logo">
      <a href="/madeit/">
        <img src="assets/images/logo.png" alt="MadeIt Logo" />
      </a>
    </div>

   <!-- Center: Search -->
   <form action="shop.php" method="GET" class="search-form">
      <input type="search" name="q" placeholder="Search..." aria-label="Search products" />
      <button type="submit" aria-label="Search">🔍</button>
    </form>

  <!-- Right: Sign In + Icons -->
<div class="header-icons">
  <?php if (!isset($_SESSION['user_id'])): ?>
    <!-- Guest user -->
    <a href="/madeit/auth/login.php" class="icon-btn">Sign In</a>
    <a href="/madeit/cart.php" class="icon-btn" aria-label="Cart">🛒</a>

  <?php else: ?>
    <?php
      $userRole = $_SESSION['role'] ?? '';
      $userName = htmlspecialchars($_SESSION['name'] ?? 'User');

      // Role-based dashboard
      if ($userRole === 'admin') {
        $dashboardLink = '/madeit/admin/dashboard.php';
      } elseif ($userRole === 'seller') {
        $dashboardLink = '/madeit/sellers/dashboard.php';
      } else {
        $dashboardLink = '/madeit/users/dashboard.php';
      }
    ?>

    <!-- Greeting and dashboard -->
    <a href="<?= $dashboardLink ?>" class="icon-btn">
      Hello, <?= $userName ?>
    </a>

    <?php if ($userRole === 'customer'): ?>
      <!-- Show only for customers -->
      <a href="/madeit/favorites.php" class="icon-btn" aria-label="Favorites">🤍</a>
      <a href="/madeit/cart.php" class="icon-btn" aria-label="Cart">🛒</a>
    <?php endif; ?>

    <!-- Logout always shown -->
    <a href="/madeit/auth/logout.php" class="icon-btn">Logout</a>

    <?php if ($userRole === 'admin' || $userRole === 'seller'): ?>
      <!-- Help link for admin/seller -->
      <a href="/madeit/help.php" class="icon-btn">Need Help?</a>
    <?php endif; ?>
    
  <?php endif; ?>
</div>

</div>

  <!-- ========== CATEGORIES TOGGLE ========== -->
  <div class="header-categories">
    <button id="categoryToggle" class="category-toggle">☰ Categories</button>
    <nav id="categoryNav" class="category-nav hidden">
      <ul>
        <li><a href="shop.php?category=all">All</a></li>
        <li><a href="shop.php?category=free-shipping">Free Shipping</a></li>
        <li><a href="shop.php?category=new">New Arrivals</a></li>
        <li><a href="artisans.php">Artisan Meetups</a></li>
        <li><a href="aboutus.php">About Us</a></li>
      
      </ul>
    </nav>
  </div>
</header>


  

<!-- Inline CSS just for categories toggle -->
<style>
  .category-toggle {
    background-color: transparent;
    border: none;
    font-size: 1.1rem;
    font-weight: 600;
    cursor: pointer;
    padding: 8px 16px;
    border-radius: 5px;
    transition: background 0.3s;
    font-variant: small-caps;
  }

  .category-toggle:hover {
    background-color: #f1f1f1;
  }

  .hidden {
    display: none !important;
  }

  .category-nav {
    background-color: #fff;
    border: 1px solid #ddd;
    margin-top: 8px;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    padding: 10px 15px;
    width: fit-content;
  }

  .category-nav ul {
    list-style: none;
    margin: 0;
    padding: 0;
  }

  .category-nav li {
    margin: 6px 0;
  }

  .category-nav a {
    color: #333;
    text-decoration: none;
    font-weight: 500;
  }

  @media (max-width: 768px) {
    .header-content {
      flex-direction: column;
      align-items: center;
      gap: 15px;
    }

    .search-form {
      width: 100%;
      max-width: 90%;
    }

    .header-icons {
      flex-wrap: wrap;
      justify-content: center;
    }

    .logo img {
      height: 65px;
    }
  }
</style>

<!-- JavaScript for toggle -->
<script>
  document.addEventListener("DOMContentLoaded", function () {
    const toggle = document.getElementById("categoryToggle");
    const nav = document.getElementById("categoryNav");

    toggle.addEventListener("click", function () {
      nav.classList.toggle("hidden");

      if (toggle.textContent.trim().startsWith("☰")) {
        toggle.textContent = "✕ Categories";
      } else {
        toggle.textContent = "☰ Categories";
      }
    });
  });
</script>



<!-- ========== HERO SECTION ========== -->
<section class="hero" style="position: relative; min-height: 400px; margin: 20px 0;">
  <div style="display: flex; gap: 10px; height: 400px; padding: 10px; box-sizing: border-box;">
    <div style="flex: 1; background: url('assets/images/p1.png') center/cover no-repeat; border: 4px solid #fff; border-radius: 8px;"></div>
    <div style="flex: 1; background: url('assets/images/p2.png') center/cover no-repeat; border: 4px solid #fff; border-radius: 8px;"></div>
    <div style="flex: 1; background: url('assets/images/p3.png') center/cover no-repeat; border: 4px solid #fff; border-radius: 8px;"></div>
  </div>
  <div style="position: absolute; top: 20px; left: 0; width: 100%; height: 80px; display: flex; flex-direction: column; justify-content: center; align-items: center; color: #222; text-align: center; pointer-events: none;">
    <h1 style="margin: 0; font-size: 2.2rem; font-weight: 700;">Discover Unique Handcrafted Products</h1>
    <p style="margin: 4px 0 0; font-size: 1.1rem;">Support independent artists. Find items that tell a story.</p>
  </div>
  <div style="position: absolute; bottom: 20px; left: 50%; transform: translateX(-50%); pointer-events: auto;">
    <a href="/madeit/shop.php" class="btn-primary" style="padding: 10px 24px; font-weight: 700;">Explore the Shop</a>
  </div>
</section>




<!-- ========== FEATURED PRODUCTS ========== -->
<section class="section-container featured-products">
  <h2>Featured Products</h2>
  <div class="product-grid">
    <?php
    $stmt = $pdo->query("SELECT id, name, price, image_url FROM products WHERE is_featured = 1 LIMIT 6");
    while ($row = $stmt->fetch()):
    ?>
      <div class="product-card">
        <img src="uploads/<?php echo htmlspecialchars($row['image_url']); ?>" alt="Product">
        <div class="product-info">
          <h3><?php echo htmlspecialchars($row['name']); ?></h3>
          <p class="price">$<?php echo number_format($row['price'], 2); ?></p>
          <a href="product-details.php?id=<?php echo $row['id']; ?>" class="view-btn">View</a>
        </div>
      </div>
    <?php endwhile; ?>
  </div>
</section>

<!-- ========== WHY CHOOSE MADEIT ========== -->
<section class="section-container">
  <h2>Why Choose Madeit?</h2>
  <div id="whySlider">
    <div class="why-card active">
      <p>🎨 <strong>Authentic Artistry</strong><br>Every item is handmade with love and care.</p>
    </div>
    <div class="why-card">
      <p>🛒 <strong>Secure Shopping</strong><br>Safe checkout and buyer protection guaranteed.</p>
    </div>
    <div class="why-card">
      <p>🌍 <strong>Global Creators</strong><br>Support artisans from around the world.</p>
    </div>
    <div class="why-card">
      <p>🎨 <strong>Authentic Artistry</strong><br>Every item is handmade with love and care.</p>
    </div>
    <div class="why-card">
      <p>🛒 <strong>Secure Shopping</strong><br>Safe checkout and buyer protection guaranteed.</p>
    </div>
    <div class="why-card">
      <p>🌍 <strong>Global Creators</strong><br>Support artisans from around the world.</p>
    </div>
  </div>
</section>




<!-- ========== CTA TO DASHBOARD OR LOGIN ========== -->
<section class="cta-dashboard">
  <?php if (isset($_SESSION['role'])): ?>
    <?php
      $role = $_SESSION['role'];
      $dashboardLink = ($role === 'seller') ? 'sellers/dashboard.php' : (($role === 'admin') ? 'admin/dashboard.php' : 'users/dashboard.php');
    ?>
    <a href="<?php echo $dashboardLink; ?>" class="btn-dashboard">Go to Dashboard</a>
  <?php else: ?>
    <a href="auth/login.php" class="btn-primary">Login to Continue</a>
  <?php endif; ?>
</section>

<!-- ========== MEET OUR TEAM CTA ========== -->
<section class="team-cta" style="text-align:center; padding: 30px 0;">
  <a href="team.php" class="btn-primary" style="padding: 12px 30px; font-size: 1.1rem;">Meet Our Teams</a>
</section>




<!-- ========== TESTIMONIALS ========== -->
<?php
// === Fetch summary + reviews from DB ===
if (isset($pdo) && $pdo instanceof PDO) {
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

function madeit_time_ago($ts){
  $t = is_numeric($ts) ? (int)$ts : strtotime((string)$ts);
  if(!$t) return '';
  $d = time() - $t;
  if ($d < 60) return $d." sec ago";
  $map = [31536000=>'year',2592000=>'month',604800=>'week',86400=>'day',3600=>'hour',60=>'minute'];
  foreach($map as $s=>$name){ if($d >= $s){ $v=floor($d/$s); return $v.' '.$name.($v>1?'s':'').' ago'; } }
  return 'just now';
}

// Summary
$summary = ['total_reviews'=>0,'avg_rating'=>0];
try {
  $sumStmt = $pdo->query("
    SELECT COUNT(*) AS total_reviews,
           ROUND(AVG(rating), 2) AS avg_rating
    FROM reviews
    WHERE status = 'approved'
  ");
  $summary = $sumStmt->fetch(PDO::FETCH_ASSOC) ?: $summary;
} catch (Throwable $e) {
  // optional debug
}

// Reviews
$reviews = [];
try {
  $revStmt = $pdo->query("
    SELECT r.rating,
           r.comment,
           r.created_at,
           COALESCE(u.name, 'Verified Customer') AS user_name
    FROM reviews r
    LEFT JOIN users u ON u.id = r.user_id
    WHERE r.status = 'approved'
    ORDER BY r.created_at DESC
    LIMIT 24
  ");
  $reviews = $revStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  // optional debug
}
?>

<!-- ========== REVIEWS SECTION ========== -->
<section class="reviews-wrap">
  <aside class="reviews-summary-card">
    <div class="summary-inner">
      <h3>Excellent</h3>
      <div class="stars" style="--rating: <?= (float)$summary['avg_rating'] ?>;"></div>
      <div class="avg-line"><?= number_format((float)$summary['avg_rating'], 2) ?> average</div>
      <div class="count-line"><?= (int)$summary['total_reviews'] ?> reviews</div>
    </div>
  </aside>

  <div class="reviews-carousel" id="reviewsSlider">
    <?php foreach ($reviews as $r): ?>
      <div class="review-card">
        <div class="review-card__inner">
          <div class="review-card__head">
            <strong><?= htmlspecialchars($r['user_name']) ?></strong>
            <span class="stars small" style="--rating: <?= (float)$r['rating'] ?>"></span>
          </div>
          <div class="review-card__badge">✔ Verified Customer</div>
          <p class="review-card__text"><?= nl2br(htmlspecialchars($r['comment'])) ?></p>
          <div class="review-card__meta">
            <span><?= madeit_time_ago($r['created_at']) ?></span>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>



<!-- Popup-->
<?php if (!isset($_SESSION['user_id'])): ?>
  <!-- Newsletter Popup -->
  <div id="nl-modal" class="nl-modal" aria-hidden="true" role="dialog" aria-labelledby="nl-title">
    <div class="nl-modal__backdrop" data-nl-close></div>
    <div class="nl-modal__panel" role="document">
      <button class="nl-modal__close" aria-label="Close" data-nl-close>×</button>

      <h2 id="nl-title" class="nl-title">💖 LOVE HANDMADE?</h2>
      <p class="nl-subtitle">
        Get exclusive updates on Australian-made treasures, curated gift guides, and special offers — be the FIRST to know!!
      </p>

      <form id="nl-form" class="nl-form" novalidate>
        <div class="nl-field">
          <input type="text" name="first_name" placeholder="First Name" aria-label="First Name" required>
        </div>
        <div class="nl-field">
          <input type="email" name="email" placeholder="Email" aria-label="Email" required>
        </div>
        <button type="submit" class="nl-btn">COUNT ME IN 👉🏼</button>
        <p id="nl-message" class="nl-message" role="status" aria-live="polite"></p>
      </form>

      <div class="nl-note">No spam. Unsubscribe anytime.</div>
    </div>
  </div>
<?php endif; ?>

<style>
  /* ===== Newsletter Modal ===== */
.nl-modal { position: fixed; inset: 0; display:none; z-index: 1000; }
.nl-modal.is-open { display:block; }
.nl-modal__backdrop { position:absolute; inset:0; background:rgba(0,0,0,.45); backdrop-filter: blur(2px); }
.nl-modal__panel {
  position:relative; max-width: 560px; margin: 6vh auto; background:#fff; border-radius:18px;
  padding:28px 24px; box-shadow: 0 20px 60px rgba(0,0,0,.25); animation: nl-pop .18s ease-out;
}
@keyframes nl-pop { from { transform: translateY(10px); opacity:.6 } to { transform:none; opacity:1 } }
.nl-modal__close { position:absolute; right:10px; top:10px; border:none; background:transparent; font-size:26px; cursor:pointer; line-height:1; }
.nl-title { text-align:center; font-size: clamp(1.6rem, 2.4vw, 2rem); margin: 0 0 6px; color:#111; }
.nl-subtitle { text-align:center; color:#444; margin:0 0 18px; }
.nl-form { display:grid; gap:10px; }
.nl-field input {
  width:100%; padding:13px 14px; border:1px solid #ddd; border-radius:12px; font-size:16px; outline:none;
}
.nl-field input:focus { border-color:#1d3557; box-shadow: 0 0 0 3px rgba(29,53,87,.12); }
.nl-btn {
  width:100%; padding:14px 16px; border:none; border-radius:12px; font-weight:700; font-size:16px;
  cursor:pointer; background:#1d3557; color:#fff; transition: transform .04s ease, opacity .2s ease;
}
.nl-btn:hover { opacity:.95; }
.nl-btn:active { transform: translateY(1px); }
.nl-message { text-align:center; margin:6px 0 0; min-height:20px; font-size:14px; }
.nl-note { text-align:center; font-size:12px; color:#666; margin-top:10px; }
@media (max-width: 520px) {
  .nl-modal__panel { margin: 10vh 14px; padding:22px 16px; }
}
</style>


<?php include 'includes/footer.php'; ?>