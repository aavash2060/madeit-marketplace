<?php
// /madeit/admin/manage-products.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

include '../includes/header.php';

// Pull product list with seller name and whether it has order history
$stmt = $pdo->query("
  SELECT 
    p.id,
    p.name,
    p.price,
    p.available,               -- stock qty (int)
    p.approved,                -- 0/1 moderation flag
    p.created_at,
    COALESCE(s.shop_name, s.name, CONCAT('Seller #', s.id)) AS seller_name,
    EXISTS(SELECT 1 FROM order_items oi WHERE oi.product_id = p.id) AS has_orders
  FROM products p
  LEFT JOIN sellers s ON s.id = p.seller_id
  ORDER BY p.created_at DESC
");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Manage Products</h1>

  <!-- Flash messages -->
  <?php if (isset($_GET['success']) && $_GET['success'] === 'approved'): ?>
    <p class="success-msg">✅ Product has been approved successfully.</p>
  <?php elseif (isset($_GET['success']) && $_GET['success'] === 'unapproved'): ?>
    <p class="success-msg">✅ Product has been set to pending.</p>
  <?php elseif (isset($_GET['success']) && $_GET['success'] === 'soft_deleted'): ?>
    <p class="success-msg">✅ Product hidden (soft deleted).</p>
  <?php elseif (isset($_GET['success']) && $_GET['success'] === 'hard_deleted'): ?>
    <p class="success-msg">✅ Product permanently deleted.</p>
  <?php elseif (isset($_GET['error']) && $_GET['error'] === 'invalid'): ?>
    <p class="error-msg">❌ Invalid product ID.</p>
  <?php elseif (isset($_GET['error']) && $_GET['error'] === 'no_soft_delete_columns'): ?>
    <p class="error-msg">❌ Couldn’t soft delete: no suitable columns on <code>products</code>.</p>
  <?php elseif (isset($_GET['error']) && $_GET['error'] === 'update_failed'): ?>
    <p class="error-msg">❌ Failed to update product.</p>
  <?php elseif (isset($_GET['error']) && $_GET['error'] === 'has_orders'): ?>
    <p class="error-msg">❌ This product has order history. You can only hide it.</p>
  <?php elseif (isset($_GET['error']) && $_GET['error'] === 'purge_failed'): ?>
    <p class="error-msg">❌ Permanent deletion failed.</p>
  <?php endif; ?>

  <p>All product listings are shown below. You can approve, unapprove, edit, hide, or permanently delete items.</p>

  <table class="admin-table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Name</th>
        <th>Seller</th>
        <th>Price</th>
        <th>Available</th>
        <th>Status</th>
        <th>Added</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($products as $p): ?>
        <?php
          $isApproved   = (int)($p['approved'] ?? 0) === 1;
          $statusLabel  = $isApproved ? 'Approved' : 'Pending';
          $statusClass  = $isApproved ? 'badge green' : 'badge orange';
          $availableQty = (int)($p['available'] ?? 0);
          $hasOrders    = (int)($p['has_orders'] ?? 0) === 1;
        ?>
        <tr>
          <td><?= (int)$p['id'] ?></td>
          <td><?= h($p['name']) ?></td>
          <td><?= h($p['seller_name'] ?? 'Unknown') ?></td>
          <td>$<?= number_format((float)$p['price'], 2) ?></td>
          <td><?= $availableQty ?></td>
          <td><span class="<?= $statusClass ?>"><?= $statusLabel ?></span></td>
          <td><?= !empty($p['created_at']) ? date('Y-m-d', strtotime($p['created_at'])) : '-' ?></td>
          <td>
            <?php if (!$isApproved): ?>
              <a href="approve-product.php?id=<?= (int)$p['id'] ?>" class="btn-sm">Approve</a>
            <?php else: ?>
              <a href="unapprove-product.php?id=<?= (int)$p['id'] ?>" class="btn-sm red">Unapprove</a>
            <?php endif; ?>

            <a href="edit-product.php?id=<?= (int)$p['id'] ?>" class="btn-sm">Edit</a>

            <?php if ($hasOrders): ?>
              <!-- With orders: only soft delete (Hide) -->
              <a href="delete-product.php?id=<?= (int)$p['id'] ?>" class="btn-sm red"
                 onclick="return confirm('This product has orders. Hide it from the shop?');">Hide</a>
            <?php else: ?>
              <!-- No orders: show permanent delete -->
              <a href="purge-product.php?id=<?= (int)$p['id'] ?>" class="btn-sm red"
                 onclick="return confirm('PERMANENTLY delete this product? This cannot be undone.');">Delete Permanently</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($products)): ?>
        <tr><td colspan="8">No products found.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</section>

<?php include '../includes/footer.php'; ?>
