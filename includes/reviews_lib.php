<?php
function isBuyerOfProduct(PDO $pdo, int $userId, int $productId): bool {
  // If your orders table doesn’t have status, remove that clause.
  $sql = "
    SELECT 1
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE o.user_id = ? AND oi.product_id = ?
      AND (o.status IN ('paid','completed') OR o.status IS NULL)
    LIMIT 1
  ";
  $st = $pdo->prepare($sql);
  $st->execute([$userId, $productId]);
  return (bool)$st->fetchColumn();
}

function productBelongsToSeller(PDO $pdo, int $productId, int $sellerId): bool {
  $st = $pdo->prepare("SELECT 1 FROM products WHERE id = ? AND seller_id = ? LIMIT 1");
  $st->execute([$productId, $sellerId]);
  return (bool)$st->fetchColumn();
}

function reviewBelongsToProductOfSeller(PDO $pdo, int $reviewId, int $sellerId): bool {
  $sql = "SELECT 1
          FROM reviews r
          JOIN products p ON p.id = r.product_id
          WHERE r.id = ? AND p.seller_id = ?
          LIMIT 1";
  $st = $pdo->prepare($sql);
  $st->execute([$reviewId, $sellerId]);
  return (bool)$st->fetchColumn();
}

function recalcProductRating(PDO $pdo, int $productId): void {
  // Only if you added products.rating_avg / rating_count
  $sql = "SELECT ROUND(AVG(rating),2) AS avg_rating, COUNT(*) AS cnt
          FROM reviews WHERE product_id = ? AND status = 'approved'";
  $st = $pdo->prepare($sql);
  $st->execute([$productId]);
  $row = $st->fetch(PDO::FETCH_ASSOC) ?: ['avg_rating'=>0, 'cnt'=>0];
  $upd = $pdo->prepare("UPDATE products SET rating_avg = ?, rating_count = ? WHERE id = ?");
  $upd->execute([(float)$row['avg_rating'], (int)$row['cnt'], $productId]);
}
