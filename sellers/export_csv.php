<?php
// /madeit/sellers/export_csv.php
ini_set('display_errors', 0);  // avoid HTML in CSV
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

// Must be logged in
if (empty($_SESSION['user_id'])) {
  http_response_code(403);
  exit('Forbidden');
}

// Find seller_id for this user
$st = $pdo->prepare("SELECT id FROM sellers WHERE user_id = ? LIMIT 1");
$st->execute([(int)$_SESSION['user_id']]);
$sellerId = (int)$st->fetchColumn();
if ($sellerId <= 0) {
  http_response_code(403);
  exit('Seller profile not found');
}

// Params
$allowedTypes  = ['sales','order_status','popular'];
$type          = $_GET['type']  ?? 'sales';
if (!in_array($type, $allowedTypes, true)) $type = 'sales';

$group = $_GET['group'] ?? 'daily'; // (sales only)
$allowedGroups = ['daily','weekly','monthly'];
if (!in_array($group, $allowedGroups, true)) $group = 'daily';

$from  = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to    = $_GET['to']   ?? date('Y-m-d');

// Validate dates
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d', strtotime('-30 days'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = date('Y-m-d');

// Grouping (for sales)
switch ($group) {
  case 'weekly':
    $bucketExpr  = "DATE_FORMAT(o.created_at, '%x-W%v')";
    $bucketLabel = 'Week';
    break;
  case 'monthly':
    $bucketExpr  = "DATE_FORMAT(o.created_at, '%Y-%m')";
    $bucketLabel = 'Month';
    break;
  case 'daily':
  default:
    $bucketExpr  = "DATE(o.created_at)";
    $bucketLabel = 'Date';
    break;
}

// ---------- Build a SAFE price expression ----------
function db_has_column(PDO $pdo, string $table, string $column): bool {
  $sql = "SELECT 1
            FROM INFORMATION_SCHEMA.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = ?
             AND COLUMN_NAME = ?
           LIMIT 1";
  $q = $pdo->prepare($sql);
  $q->execute([$table, $column]);
  return (bool)$q->fetchColumn();
}

$priceParts = [];
// Prefer price_at_purchase first, then common alternates
if (db_has_column($pdo, 'order_items', 'price_at_purchase')) $priceParts[] = 'oi.price_at_purchase';
if (db_has_column($pdo, 'order_items', 'unit_price'))        $priceParts[] = 'oi.unit_price';
if (db_has_column($pdo, 'order_items', 'price'))             $priceParts[] = 'oi.price';
if (db_has_column($pdo, 'order_items', 'item_price'))        $priceParts[] = 'oi.item_price';

$priceExpr = $priceParts
  ? ('COALESCE(' . implode(', ', $priceParts) . ', p.price, 0)')
  : 'COALESCE(p.price, 0)';
// ---------------------------------------------------

// CSV helpers
function csv_safe_text(string $s): string {
  // Prevent Excel formula injection
  if ($s !== '' && in_array($s[0], ['=','+','-','@'])) {
    return "'".$s;
  }
  return $s;
}
function as_money($n): string { return number_format((float)$n, 2, '.', ''); }

// Prepare filename & headers
$fname = "seller-{$type}-{$group}-".date('Ymd-His').".csv";

if (function_exists('ob_get_level') && ob_get_level() > 0) {
  while (ob_get_level() > 0) { @ob_end_clean(); }
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="'.$fname.'"');

// UTF-8 BOM for Excel
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

try {
  if ($type === 'sales') {
    // Sales by bucket (paid/completed)
    $sql = "
      SELECT {$bucketExpr} AS bucket,
             SUM(oi.quantity * {$priceExpr}) AS revenue,
             SUM(oi.quantity)                AS units,
             COUNT(DISTINCT o.id)            AS orders
      FROM order_items oi
      JOIN orders o   ON o.id = oi.order_id
      JOIN products p ON p.id = oi.product_id
      WHERE p.seller_id = ?
        AND o.status IN ('paid','completed')
        AND o.created_at BETWEEN ? AND ?
      GROUP BY bucket
      ORDER BY bucket
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$sellerId, $from.' 00:00:00', $to.' 23:59:59']);
    fputcsv($out, [$bucketLabel, 'Revenue', 'Units', 'Orders']);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
      fputcsv($out, [
        $r['bucket'],
        as_money($r['revenue'] ?? 0),
        (int)($r['units'] ?? 0),
        (int)($r['orders'] ?? 0),
      ]);
    }
    exit;
  }

  if ($type === 'order_status') {
    // Orders by status (all statuses)
    $sql = "
      SELECT o.status,
             COUNT(DISTINCT o.id)            AS orders,
             SUM(oi.quantity * {$priceExpr}) AS revenue
      FROM order_items oi
      JOIN orders o   ON o.id = oi.order_id
      JOIN products p ON p.id = oi.product_id
      WHERE p.seller_id = ?
        AND o.created_at BETWEEN ? AND ?
      GROUP BY o.status
      ORDER BY orders DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$sellerId, $from.' 00:00:00', $to.' 23:59:59']);
    fputcsv($out, ['Status', 'Orders', 'Revenue']);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
      fputcsv($out, [
        $r['status'],
        (int)($r['orders'] ?? 0),
        as_money($r['revenue'] ?? 0),
      ]);
    }
    exit;
  }

  if ($type === 'popular') {
    // Top products (paid/completed)
    $sql = "
      SELECT p.id, p.name,
             SUM(oi.quantity)                AS units,
             SUM(oi.quantity * {$priceExpr}) AS revenue
      FROM order_items oi
      JOIN orders o   ON o.id = oi.order_id
      JOIN products p ON p.id = oi.product_id
      WHERE p.seller_id = ?
        AND o.status IN ('paid','completed')
        AND o.created_at BETWEEN ? AND ?
      GROUP BY p.id, p.name
      ORDER BY units DESC
      LIMIT 100
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$sellerId, $from.' 00:00:00', $to.' 23:59:59']);
    fputcsv($out, ['Product ID', 'Product Name', 'Units', 'Revenue']);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
      fputcsv($out, [
        (int)$r['id'],
        csv_safe_text((string)$r['name']),
        (int)($r['units'] ?? 0),
        as_money($r['revenue'] ?? 0),
      ]);
    }
    exit;
  }

  // Unknown
  fputcsv($out, ['error', 'Unknown type']);
} catch (Throwable $e) {
  fputcsv($out, ['error', $e->getMessage()]);
}
