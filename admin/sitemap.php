<?php
// /admin/sitemap.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/auth_guard.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
  header('Location: /madeit/index.php');
  exit;
}

// ---- CONFIGURE YOUR ROADMAP HERE ----
// status: done | in_progress | todo | blocked
$modules = [

  // 1. User Management
  [
    'section' => 'User Management',
    'items' => [
      ['title' => 'Register (Customer / Seller pre-choice)', 'path' => '/madeit/auth/register.php', 'status' => 'done'],
      ['title' => 'Login (role-aware redirect)',           'path' => '/madeit/auth/login.php',    'status' => 'done'],
      ['title' => 'Logout',                                 'path' => '/madeit/auth/logout.php',   'status' => 'done'],
      ['title' => 'Password Recovery (Forgot)',             'path' => '/madeit/auth/forgot-password.php', 'status' => 'done'],
      ['title' => 'Password Reset (Token)',                 'path' => '/madeit/auth/reset-password.php',  'status' => 'done'],
      ['title' => 'User Profile (name/contact/address/avatar)', 'path' => '/madeit/users/profile.php', 'status' => 'in_progress'],
      ['title' => 'Role management (Customer/Seller/Admin)', 'path' => '/madeit/admin/manage-users.php', 'status' => 'done'],
    ],
  ],

  // 2. Seller Management
  [
    'section' => 'Seller Management',
    'items' => [
      ['title' => 'Onboarding (Shop + Policies + Logo, admin approval)', 'path' => '/madeit/sellers/onboard.php', 'status' => 'done'],
      ['title' => 'Seller Dashboard',                                     'path' => '/madeit/sellers/dashboard.php', 'status' => 'done'],
      ['title' => 'View Sales & Order History',                           'path' => '/madeit/sellers/dashboard.php', 'status' => 'in_progress'],
    ],
  ],

  // 3. Product Catalogue
  [
    'section' => 'Product Catalogue',
    'items' => [
      ['title' => 'Add Product (image/price/stock/category)', 'path' => '/madeit/sellers/add-product.php', 'status' => 'done'],
      ['title' => 'Manage Products (Admin approve/unapprove/delete)', 'path' => '/madeit/admin/manage-products.php', 'status' => 'done'],
      ['title' => 'Categories (DB + filter in shop)',         'path' => '/madeit/shop.php', 'status' => 'done'],
      ['title' => 'Multiple Images / Gallery',                 'path' => '/madeit/sellers/add-product.php', 'status' => 'done'],
      ['title' => 'Tags',                                      'path' => '#', 'status' => 'todo'],
    ],
  ],

  // 4. Search & Filtering
  [
    'section' => 'Search & Filtering',
    'items' => [
      ['title' => 'Search by name/description', 'path' => '/madeit/shop.php', 'status' => 'done'],
      ['title' => 'Filter by category',         'path' => '/madeit/shop.php', 'status' => 'done'],
      ['title' => 'Sort (Newest/Price/Popularity)', 'path' => '/madeit/shop.php', 'status' => 'done'],
      ['title' => 'Filter by price range / seller / rating', 'path' => '/madeit/shop.php', 'status' => 'done'],
    ],
  ],

  // 5. Product Page
  [
    'section' => 'Product Page',
    'items' => [
      ['title' => 'Product Details',      'path' => '/madeit/product-details.php', 'status' => 'done'],
      ['title' => 'Seller Information',   'path' => '/madeit/product-details.php', 'status' => 'done'],
      ['title' => 'Ratings & Reviews',    'path' => '/madeit/product-details.php', 'status' => 'done'],
      ['title' => 'Related Products',     'path' => '/madeit/product-details.php', 'status' => 'done'],
    ],
  ],

  // 6. Shopping Cart
  [
    'section' => 'Shopping Cart',
    'items' => [
      ['title' => 'Cart (add/update/remove)', 'path' => '/madeit/cart.php', 'status' => 'done'],
      ['title' => 'Cart summary & totals',    'path' => '/madeit/cart.php', 'status' => 'done'],
      ['title' => 'Favorites/Wishlist',       'path' => '/madeit/favorites.php', 'status' => 'in_progess'],
    ],
  ],

  // 7. Checkout & Payments
  [
    'section' => 'Checkout & Payment',
    'items' => [
      ['title' => 'Checkout (address, shipping method, payment method)', 'path' => '/madeit/checkout.php', 'status' => 'done'],
      ['title' => 'Promo Codes (DB-backed)',                              'path' => '/madeit/checkout.php', 'status' => 'done'],
      ['title' => 'Stripe (Card/Apple Pay) – Sandbox',                    'path' => '/madeit/payments/stripe_redirect.php', 'status' => 'in_progress'],
      ['title' => 'PayPal – Sandbox',                                     'path' => '/madeit/payments/paypal_redirect.php', 'status' => 'in_progress'],
      ['title' => 'Payment success/cancel handlers + emails',             'path' => '/madeit/payments/payment_success.php', 'status' => 'done'],
    ],
  ],

  // 8–9. Orders (Customer & Seller)
  [
    'section' => 'Orders',
    'items' => [
      ['title' => 'Customer Orders (history + status)', 'path' => '/madeit/users/orders.php', 'status' => 'in_progress'],
      ['title' => 'Seller Orders (incoming + update status + packing slips)', 'path' => '/madeit/sellers/dashboard.php', 'status' => 'in_progress'],
    ],
  ],

  // 10. Admin Panel
  [
    'section' => 'Admin Panel',
    'items' => [
      ['title' => 'Dashboard (KPIs + approvals)',      'path' => '/madeit/admin/dashboard.php', 'status' => 'done'],
      ['title' => 'Manage Users',                       'path' => '/madeit/admin/manage-users.php', 'status' => 'done'],
      ['title' => 'Manage Products',                    'path' => '/madeit/admin/manage-products.php', 'status' => 'done'],
      ['title' => 'Manage Orders',                      'path' => '/madeit/admin/manage-orders.php', 'status' => 'done'],
      ['title' => 'Manage Payments/Commissions',        'path' => '/madeit/admin/manage-payments.php', 'status' => 'in_progress'],
      ['title' => 'Manage Promotions',                  'path' => '/madeit/admin/manage-promotions.php', 'status' => 'done'],
      ['title' => 'Reports & Analytics',                'path' => '/madeit/admin/reports.php', 'status' => 'in_progress'],
      ['title' => 'Notifications (Email/SMS)',          'path' => '/madeit/admin/notifications.php', 'status' => 'in_progress'],
      ['title' => 'Categories (Admin CRUD)',            'path' => '#', 'status' => 'todo'],
      ['title' => 'Settings (Site-wide)',               'path' => '/madeit/admin/settings.php', 'status' => 'in_progress'],
    ],
  ],

  // 11. Ratings & Reviews
  [
    'section' => 'Ratings & Reviews',
    'items' => [
      ['title' => 'Customer ratings + text reviews', 'path' => '#', 'status' => 'done'],
      ['title' => 'Seller replies',                  'path' => '#', 'status' => 'done'],
      ['title' => 'Admin moderation',                'path' => '#', 'status' => 'done'],
    ],
  ],

  // 12. Notifications
  [
    'section' => 'Notifications',
    'items' => [
      ['title' => 'Order confirmations (email)',   'path' => '/madeit/payments/payment_success.php', 'status' => 'done'],
      ['title' => 'Order status updates (email)',  'path' => '/madeit/admin/manage-orders.php', 'status' => 'in_progress'],
      ['title' => 'Promotional campaigns',         'path' => '/madeit/admin/notifications.php', 'status' => 'in_progress'],
      ['title' => 'SMS provider integration',      'path' => '#', 'status' => 'todo'],
    ],
  ],

  // 13. Discounts & Promotions
  [
    'section' => 'Discounts & Promotions',
    'items' => [
      ['title' => 'Marketplace coupons (admin)',      'path' => '/madeit/admin/manage-promotions.php', 'status' => 'done'],
      ['title' => 'Seller-specific coupons',          'path' => '#', 'status' => 'todo'],
      ['title' => 'Usage tracking + limits',          'path' => '/madeit/admin/manage-promotions.php', 'status' => 'in_progress'],
    ],
  ],

  // 14. Shipping Management
  [
    'section' => 'Shipping',
    'items' => [
      ['title' => 'Shipping methods (standard/express)', 'path' => '/madeit/checkout.php', 'status' => 'done'],
      ['title' => 'Zones & rates (per seller)',          'path' => '#', 'status' => 'todo'],
      ['title' => 'Tracking & updates',                  'path' => '#', 'status' => 'todo'],
    ],
  ],

  // 15. Reporting & Analytics
  [
    'section' => 'Reporting & Analytics',
    'items' => [
      ['title' => 'Sales reports (admin/seller)', 'path' => '/madeit/admin/reports.php', 'status' => 'done'],
      ['title' => 'Top products / seller performance', 'path' => '/madeit/admin/reports.php', 'status' => 'done'],
      ['title' => 'CSV/PDF export',                    'path' => '/madeit/admin/reports.php', 'status' => 'done'],
    ],
  ],

  // 16. Security & Non-Functional
  [
    'section' => 'Security & NFR',
    'items' => [
      ['title' => 'Password hashing (bcrypt)',                 'path' => '/madeit/auth/register.php', 'status' => 'done'],
      ['title' => 'Role-based access control',                  'path' => '/madeit/includes/auth_guard.php', 'status' => 'done'],
      ['title' => 'Input validation & sanitisation',            'path' => '#', 'status' => 'in_progress'],
      ['title' => 'CSRF tokens for forms',                      'path' => '#', 'status' => 'todo'],
      ['title' => 'HTTPS (production)',                         'path' => '#', 'status' => 'todo'],
      ['title' => 'Logs & monitoring (admin view)',             'path' => '#', 'status' => 'todo'],
      ['title' => 'Backups & restore procedures',               'path' => '#', 'status' => 'todo'],
      ['title' => 'PHPMailer SMTP via Composer',                'path' => '/madeit/includes/send_email.php', 'status' => 'done'],
      ['title' => 'File upload hardening (MIME/size/scan)',     'path' => '/madeit/sellers/add-product.php', 'status' => 'in_progress'],
    ],
  ],

  // Content / Pages
  [
    'section' => 'Content & Marketing',
    'items' => [
      ['title' => 'Home',                'path' => '/madeit/index.php', 'status' => 'done'],
      ['title' => 'About (long story + media)', 'path' => '/madeit/about.php', 'status' => 'done'],
      ['title' => 'Help / FAQ',          'path' => '/madeit/help.php', 'status' => 'done'],
      ['title' => 'Privacy Policy',      'path' => '/madeit/privacy-policy.php', 'status' => 'done'],
      ['title' => 'Terms of Service',    'path' => '/madeit/terms.php', 'status' => 'todo'],
      ['title' => 'Refund Policy',       'path' => '/madeit/refund-policy.php', 'status' => 'todo'],
      ['title' => 'Team',                'path' => '/madeit/team.php', 'status' => 'in_progress'],
    ],
  ],
];

// compute totals
$total = 0; $done = 0;
foreach ($modules as $m) {
  foreach ($m['items'] as $it) {
    $total++;
    if ($it['status'] === 'done') $done++;
  }
}
$percent = $total ? round(($done / $total) * 100) : 0;

include __DIR__ . '/../includes/header.php';
?>
<style>
  :root{
    --brand:#e07a5f;
    --brand-dark:#c46149;
    --ink:#333;
    --muted:#777;
    --bg:#fff;
    --chip-done:#e6f6ed;
    --chip-progress:#fff7e6;
    --chip-todo:#f3f4f6;
    --chip-blocked:#fde8e8;
  }
  .sitemap-wrap{max-width:1100px;margin:30px auto;padding:0 20px;font-family:'Poppins',sans-serif;color:var(--ink)}
  .sitemap-head{display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between;margin-bottom:18px}
  .sitemap-head h1{margin:0;font-size:1.8rem}
  .progress{display:flex;align-items:center;gap:10px}
  .bar{width:240px;height:10px;background:#eee;border-radius:999px;overflow:hidden}
  .bar > span{display:block;height:100%;background:var(--brand);width:<?= $percent ?>%}
  .pct{font-weight:700;color:var(--brand)}
  .filters{display:flex;gap:10px;flex-wrap:wrap}
  .filters select,.filters input{padding:10px 12px;border:1px solid #ddd;border-radius:10px}
  .section{background:#fff;border:1px solid #eee;border-radius:14px;margin:14px 0;overflow:hidden}
  .section summary{cursor:pointer;padding:14px 16px;font-weight:700;background:#fffdf9;color:#4b3b32}
  .items{padding:10px 12px}
  .item{display:grid;grid-template-columns:1.2fr .8fr .3fr;gap:10px;align-items:center;border-top:1px dashed #eee;padding:10px 6px}
  .item:first-child{border-top:none}
  .item a{color:#222;text-decoration:none}
  .item a:hover{color:var(--brand-dark)}
  .status{justify-self:start}
  .chip{font-size:.8rem;padding:6px 10px;border-radius:999px;display:inline-block;border:1px solid transparent}
  .chip.done{background:var(--chip-done);color:#166534;border-color:#bbf7d0}
  .chip.in_progress{background:var(--chip-progress);color:#92400e;border-color:#fed7aa}
  .chip.todo{background:var(--chip-todo);color:#374151;border-color:#e5e7eb}
  .chip.blocked{background:var(--chip-blocked);color:#991b1b;border-color:#fecaca}
  .pill{padding:4px 8px;border-radius:999px;background:#f5f5f5;color:#666;font-size:.75rem}
  .muted{color:var(--muted);font-size:.9rem}
  @media (max-width:800px){
    .item{grid-template-columns:1fr;gap:6px}
    .status{justify-self:start}
  }
  .legend{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
</style>

<section class="sitemap-wrap">
  <div class="sitemap-head">
    <h1>Madeit Project Tracker</h1>
    <div class="progress">
      <div class="bar"><span></span></div>
      <div class="pct"><?= $percent ?>% complete</div>
    </div>
  </div>

  <div class="filters">
    <div class="legend">
      <span class="chip done">Done</span>
      <span class="chip in_progress">In Progress</span>
      <span class="chip todo">To Do</span>
      <span class="chip blocked">Blocked</span>
    </div>
    <select id="statusFilter" aria-label="Filter by status">
      <option value="">All statuses</option>
      <option value="done">Done</option>
      <option value="in_progress">In Progress</option>
      <option value="todo">To Do</option>
      <option value="blocked">Blocked</option>
    </select>
    <input type="search" id="searchBox" placeholder="Search modules or pages…">
  </div>

  <?php foreach ($modules as $modIndex => $mod): ?>
    <details class="section" open>
      <summary><?= htmlspecialchars($mod['section']) ?> <span class="muted">(<?= count($mod['items']) ?> items)</span></summary>
      <div class="items">
        <?php foreach ($mod['items'] as $idx => $it): ?>
          <div class="item" data-title="<?= htmlspecialchars(strtolower($mod['section'].' '.$it['title'])) ?>" data-status="<?= $it['status'] ?>">
            <div>
              <a href="<?= htmlspecialchars($it['path']) ?>" target="_blank" rel="noopener">
                <?= htmlspecialchars($it['title']) ?>
              </a>
              <div class="muted"><?= htmlspecialchars($it['path']) ?></div>
            </div>
            <div class="status">
              <span class="chip <?= $it['status'] ?>"><?= ucwords(str_replace('_',' ', $it['status'])) ?></span>
            </div>
            <div style="text-align:right;">
              <?php if ($it['status'] !== 'done'): ?>
                <span class="pill">Next step</span>
              <?php else: ?>
                <span class="pill">✅</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </details>
  <?php endforeach; ?>
</section>

<script>
  (function(){
    const statusFilter = document.getElementById('statusFilter');
    const searchBox = document.getElementById('searchBox');
    const items = Array.from(document.querySelectorAll('.item'));

    function applyFilters(){
      const s = (statusFilter.value || '').trim();
      const q = (searchBox.value || '').toLowerCase().trim();

      items.forEach(el=>{
        const matchStatus = !s || el.dataset.status === s;
        const matchText = !q || el.dataset.title.includes(q);
        el.style.display = (matchStatus && matchText) ? '' : 'none';
      });
    }

    statusFilter.addEventListener('change', applyFilters);
    searchBox.addEventListener('input', applyFilters);
  })();
</script>

?>
