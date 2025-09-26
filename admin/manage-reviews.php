<?php
require_once '../includes/session.php';
require_once '../includes/db.php';
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: ../index.php'); exit; }

include '../includes/header.php';

// Filters
$filterStatus = $_GET['status'] ?? 'pending'; // pending|approved|rejected|hidden|all
$productId    = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

// Build WHERE for reviews
$revWhere = [];
$revParams = [];
if ($filterStatus !== 'all') { $revWhere[] = 'r.status = ?'; $revParams[] = $filterStatus; }
if ($productId > 0)         { $revWhere[] = 'r.product_id = ?'; $revParams[] = $productId; }
$revWhereSql = $revWhere ? ('WHERE ' . implode(' AND ', $revWhere)) : '';

// Reviews query
$revSql = "
  SELECT r.id, r.product_id, r.user_id, r.rating, r.comment, r.status, r.created_at,
         p.name AS product_name,
         COALESCE(u.name, u.email) AS reviewer
  FROM reviews r
  JOIN products p ON p.id = r.product_id
  JOIN users u    ON u.id = r.user_id
  $revWhereSql
  ORDER BY r.created_at DESC
  LIMIT 200
";
$st = $pdo->prepare($revSql);
$st->execute($revParams);
$reviews = $st->fetchAll(PDO::FETCH_ASSOC);

// Build WHERE for replies
$repWhere = [];
$repParams = [];
if ($filterStatus !== 'all') { $repWhere[] = 'rr.status = ?'; $repParams[] = $filterStatus; }
if ($productId > 0)         { $repWhere[] = 'r.product_id = ?'; $repParams[] = $productId; }
$repWhereSql = $repWhere ? ('WHERE ' . implode(' AND ', $repWhere)) : '';

// Replies query
$repSql = "
  SELECT rr.id, rr.review_id, rr.status, rr.created_at, rr.reply,
         p.id AS product_id, p.name AS product_name,
         COALESCE(s.shop_name, s.name, CONCAT('Seller #', s.id)) AS seller_name
  FROM review_replies rr
  JOIN reviews r ON r.id = rr.review_id
  JOIN products p ON p.id = r.product_id
  JOIN sellers s  ON s.id = rr.seller_id
  $repWhereSql
  ORDER BY rr.created_at DESC
  LIMIT 200
";
$st2 = $pdo->prepare($repSql);
$st2->execute($repParams);
$replies = $st2->fetchAll(PDO::FETCH_ASSOC);
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Moderate Reviews & Replies</h1>

  <form method="GET" style="display:flex; gap:10px; align-items:center; margin:10px 0;">
    <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
    <label>Product ID:</label>
    <input type="number" name="product_id" value="<?= $productId ?: '' ?>" placeholder="e.g. 42" style="width:120px;">
    <button class="btn-sm" type="submit">Apply</button>
    <a class="btn-sm" href="?status=<?= urlencode($filterStatus) ?>">Clear</a>
    <span class="muted" style="margin-left:auto;">
      Status:
      <a class="btn-sm" href="?status=pending<?= $productId ? '&product_id='.$productId : '' ?>">Pending</a>
      <a class="btn-sm" href="?status=approved<?= $productId ? '&product_id='.$productId : '' ?>">Approved</a>
      <a class="btn-sm" href="?status=rejected<?= $productId ? '&product_id='.$productId : '' ?>">Rejected</a>
      <a class="btn-sm" href="?status=hidden<?= $productId ? '&product_id='.$productId : '' ?>">Hidden</a>
      <a class="btn-sm" href="?status=all<?= $productId ? '&product_id='.$productId : '' ?>">All</a>
    </span>
  </form>

  <h2>Reviews</h2>
  <table class="admin-table">
    <thead><tr><th>ID</th><th>Product</th><th>Reviewer</th><th>Rating</th><th>Comment</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($reviews as $r): ?>
      <tr>
        <td><?= (int)$r['id'] ?></td>
        <td>
          <a href="/madeit/product-details.php?id=<?= (int)$r['product_id'] ?>" target="_blank">
            #<?= (int)$r['product_id'] ?> — <?= htmlspecialchars($r['product_name']) ?>
          </a>
        </td>
        <td><?= htmlspecialchars($r['reviewer']) ?></td>
        <td><?= (int)$r['rating'] ?>★</td>
        <td><?= nl2br(htmlspecialchars($r['comment'])) ?></td>
        <td><?= htmlspecialchars(ucfirst($r['status'])) ?></td>
        <td style="white-space:nowrap;">
          <a class="btn-sm" href="review-approve.php?id=<?= (int)$r['id'] ?>">Approve</a>
          <a class="btn-sm red" href="review-reject.php?id=<?= (int)$r['id'] ?>">Reject</a>
          <a class="btn-sm" href="review-hide.php?id=<?= (int)$r['id'] ?>">Hide</a>
          <a class="btn-sm red" href="review-delete.php?id=<?= (int)$r['id'] ?>" onclick="return confirm('Delete review?')">Delete</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <h2>Seller Replies</h2>
  <table class="admin-table">
    <thead><tr><th>ID</th><th>Product</th><th>Seller</th><th>Reply</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($replies as $rr): ?>
      <tr>
        <td><?= (int)$rr['id'] ?></td>
        <td>
          <a href="/madeit/product-details.php?id=<?= (int)$rr['product_id'] ?>" target="_blank">
            #<?= (int)$rr['product_id'] ?> — <?= htmlspecialchars($rr['product_name']) ?>
          </a>
        </td>
        <td><?= htmlspecialchars($rr['seller_name']) ?></td>
        <td><?= nl2br(htmlspecialchars($rr['reply'])) ?></td>
        <td><?= htmlspecialchars(ucfirst($rr['status'])) ?></td>
        <td style="white-space:nowrap;">
          <a class="btn-sm" href="reply-approve.php?id=<?= (int)$rr['id'] ?>">Approve</a>
          <a class="btn-sm red" href="reply-reject.php?id=<?= (int)$rr['id'] ?>">Reject</a>
          <a class="btn-sm" href="reply-hide.php?id=<?= (int)$rr['id'] ?>">Hide</a>
          <a class="btn-sm red" href="reply-delete.php?id=<?= (int)$rr['id'] ?>" onclick="return confirm('Delete reply?')">Delete</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php include '../includes/footer.php'; ?>
