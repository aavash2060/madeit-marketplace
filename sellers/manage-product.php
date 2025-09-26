<?php
// /madeit/sellers/manage-product.php  (styled with admin-dashboard.css)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['user_id'])) {
  header('Location: /madeit/index.php'); exit;
}

$userId = (int)$_SESSION['user_id'];

/* ───────── Helpers ───────── */
function tableExists(PDO $pdo, string $table): bool {
  try { $pdo->query("SELECT 1 FROM `$table` LIMIT 1"); return true; }
  catch (Throwable $e) { return false; }
}
function columnExists(PDO $pdo, string $table, string $column): bool {
  $sql = "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c";
  $st = $pdo->prepare($sql);
  $st->execute([':t' => $table, ':c' => $column]);
  return (bool)$st->fetchColumn();
}
function cleanFileName(string $name): string {
  $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
  return trim($name, '_');
}
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/* ───────── Schema checks ───────── */
$hasApproved  = columnExists($pdo, 'products', 'approved');
$hasStatus    = columnExists($pdo, 'products', 'status');
$hasAvailable = columnExists($pdo, 'products', 'available');
$hasStock     = columnExists($pdo, 'products', 'stock');
$stockCol     = $hasAvailable ? 'available' : ($hasStock ? 'stock' : null);
$approvedCol  = $hasApproved ? 'approved' : ($hasStatus ? 'status' : null);
$hasProductImages = tableExists($pdo, 'product_images');

/* ───────── Seller ───────── */
$st = $pdo->prepare("SELECT id, shop_name, name FROM sellers WHERE user_id = ? LIMIT 1");
$st->execute([$userId]);
$seller = $st->fetch(PDO::FETCH_ASSOC);
if (!$seller) {
  header('Location: /madeit/sellers/dashboard.php');
  exit;
}
$sellerId = (int)$seller['id'];

/* ───────── Categories ───────── */
$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

/* ───────── Upload setup ───────── */
$err = '';
$ok  = '';

$uploadsDirFs = realpath(__DIR__ . '/../uploads');
if ($uploadsDirFs === false) {
  @mkdir(__DIR__ . '/../uploads', 0775, true);
  $uploadsDirFs = realpath(__DIR__ . '/../uploads');
}
$uploadsDirUrl = '/madeit/uploads';

function handleImageUpload(?array $file, string $uploadsDirFs): ?string {
  if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
  if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) return null;

  $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
  $finfo = finfo_open(FILEINFO_MIME_TYPE);
  $mime = finfo_file($finfo, $file['tmp_name']); finfo_close($finfo);
  if (!isset($allowed[$mime])) return null;

  $ext   = $allowed[$mime];
  $base  = cleanFileName(pathinfo($file['name'], PATHINFO_FILENAME));
  $final = $base . '_' . uniqid('', true) . '.' . $ext;
  $dest  = rtrim($uploadsDirFs, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $final;

  if (!@move_uploaded_file($file['tmp_name'], $dest)) return null;
  return $final;
}

/* ───────── POST actions ───────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  // CREATE / UPDATE
  if ($action === 'create' || $action === 'update') {
    $pid         = (int)($_POST['product_id'] ?? 0);
    $name        = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price       = (float)($_POST['price'] ?? 0);
    $categoryId  = (int)($_POST['category_id'] ?? 0);
    $stockQty    = (int)($_POST['stock'] ?? 0);

    if ($name === '' || $price <= 0 || $categoryId <= 0) {
      $err = 'Name, price (>0), and category are required.';
    } else {
      $newMainImg = handleImageUpload($_FILES['image'] ?? null, $uploadsDirFs);

      if ($action === 'create') {
        $cols = "name, description, price, category_id, seller_id";
        $vals = [ $name, $description, $price, $categoryId, $sellerId ];
        if ($stockCol)   { $cols .= ", {$stockCol}"; $vals[] = $stockQty; }
        if ($newMainImg) { $cols .= ", image_url";  $vals[] = $newMainImg; }
        if ($hasApproved){ $cols .= ", approved";   $vals[] = 0; }
        if ($hasStatus)  { $cols .= ", status";     $vals[] = 'pending'; }

        $ph = rtrim(str_repeat('?,', count($vals)), ',');
        $sql = "INSERT INTO products ($cols) VALUES ($ph)";
        $ins = $pdo->prepare($sql);
        $ins->execute($vals);
        $newProductId = (int)$pdo->lastInsertId();

        if ($hasProductImages && isset($_FILES['images']) && is_array($_FILES['images']['name'])) {
          $imgs = $_FILES['images'];
          $imgIns = $pdo->prepare("INSERT INTO product_images (product_id, image_url) VALUES (?, ?)");
          for ($i=0; $i<count($imgs['name']); $i++) {
            $file = [
              'name'     => $imgs['name'][$i],
              'type'     => $imgs['type'][$i],
              'tmp_name' => $imgs['tmp_name'][$i],
              'error'    => $imgs['error'][$i],
              'size'     => $imgs['size'][$i],
            ];
            $fname = handleImageUpload($file, $uploadsDirFs);
            if ($fname) $imgIns->execute([$newProductId, $fname]);
          }
        }
        $ok = 'Product created. Awaiting admin approval.';
      }

      if ($action === 'update') {
        $own = $pdo->prepare("SELECT id, image_url FROM products WHERE id = ? AND seller_id = ? LIMIT 1");
        $own->execute([$pid, $sellerId]);
        $exists = $own->fetch(PDO::FETCH_ASSOC);
        if (!$exists) {
          $err = 'Product not found or not yours.';
        } else {
          $set  = "name = ?, description = ?, price = ?, category_id = ?";
          $vals = [ $name, $description, $price, $categoryId ];
          if ($stockCol)   { $set .= ", {$stockCol} = ?"; $vals[] = $stockQty; }
          if ($newMainImg) { $set .= ", image_url = ?";   $vals[] = $newMainImg; }
          $vals[] = $pid;
          $upd = $pdo->prepare("UPDATE products SET $set WHERE id = ?");
          $upd->execute($vals);

          if ($hasProductImages && isset($_FILES['images']) && is_array($_FILES['images']['name'])) {
            $imgs = $_FILES['images'];
            $imgIns = $pdo->prepare("INSERT INTO product_images (product_id, image_url) VALUES (?, ?)");
            for ($i=0; $i<count($imgs['name']); $i++) {
              $file = [
                'name'     => $imgs['name'][$i],
                'type'     => $imgs['type'][$i],
                'tmp_name' => $imgs['tmp_name'][$i],
                'error'    => $imgs['error'][$i],
                'size'     => $imgs['size'][$i],
              ];
              $fname = handleImageUpload($file, $uploadsDirFs);
              if ($fname) $imgIns->execute([$pid, $fname]);
            }
          }
          $ok = 'Product updated.';
        }
      }
    }
  }

  // TOGGLE availability (stock 0/1)
  if ($action === 'toggle' && $stockCol) {
    $pid = (int)($_POST['product_id'] ?? 0);
    $own = $pdo->prepare("SELECT id, {$stockCol} AS stock_now FROM products WHERE id = ? AND seller_id = ? LIMIT 1");
    $own->execute([$pid, $sellerId]);
    $row = $own->fetch(PDO::FETCH_ASSOC);
    if ($row) {
      $newStock = ((int)$row['stock_now'] > 0) ? 0 : 1;
      $pdo->prepare("UPDATE products SET {$stockCol} = ? WHERE id = ?")->execute([$newStock, $pid]);
      $ok = $newStock > 0 ? 'Product marked Available.' : 'Product marked Unavailable.';
    } else {
      $err = 'Product not found or not yours.';
    }
  }

  // DELETE
  if ($action === 'delete') {
    $pid = (int)($_POST['product_id'] ?? 0);
    $own = $pdo->prepare("SELECT id FROM products WHERE id = ? AND seller_id = ? LIMIT 1");
    $own->execute([$pid, $sellerId]);
    if ($own->fetchColumn()) {
      if ($hasProductImages) {
        $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$pid]);
      }
      $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$pid]);
      $ok = 'Product deleted.';
    } else {
      $err = 'Product not found or not yours.';
    }
  }
}

/* ───────── Fetch products ───────── */
$sql = "
  SELECT p.id, p.name, p.price, p.image_url, p.category_id,
         " . ($stockCol ? "p.{$stockCol} AS stock_qty," : "0 AS stock_qty,") . "
         " . ($hasApproved ? "p.approved AS approved_flag," : ($hasStatus ? "p.status AS status_str," : "NULL AS status_str,")) . "
         c.name AS category_name
  FROM products p
  LEFT JOIN categories c ON c.id = p.category_id
  WHERE p.seller_id = ?
  ORDER BY p.created_at DESC, p.id DESC
";
$st = $pdo->prepare($sql);
$st->execute([$sellerId]);
$products = $st->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <div class="dashboard-header" style="text-align:left;">
    <h1>Manage My Products</h1>
    <p>Shop: <strong><?= h($seller['shop_name'] ?? '') ?></strong></p>
  </div>

  <?php if ($ok): ?><p class="success-msg"><?= h($ok) ?></p><?php endif; ?>
  <?php if ($err): ?><p class="error-msg"><?= h($err) ?></p><?php endif; ?>

  <!-- Create / Edit -->
  <div class="admin-form" style="margin: 10px 0 18px;">
    <form method="POST" enctype="multipart/form-data" style="width:100%;">
      <input type="hidden" name="action" value="create" id="form-action">
      <input type="hidden" name="product_id" id="product_id" value="">

      <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;">
        <label>Name
          <input type="text" name="name" id="name" required>
        </label>
        <label>Price
          <input type="number" step="0.01" name="price" id="price" required>
        </label>

        <label>Category
          <select name="category_id" id="category_id" required>
            <option value="">Select…</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= (int)$cat['id'] ?>"><?= h($cat['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <?php if ($stockCol): ?>
          <label>Stock
            <input type="number" name="stock" id="stock" min="0" value="0">
          </label>
        <?php endif; ?>

        <label style="grid-column:1 / -1;">Description
          <textarea name="description" id="description" rows="4" placeholder="Describe the handmade item…"></textarea>
        </label>

        <label>Main Image
          <input type="file" name="image" accept="image/*">
        </label>

        <?php if ($hasProductImages): ?>
          <label>Extra Images (multiple)
            <input type="file" name="images[]" accept="image/*" multiple>
          </label>
        <?php endif; ?>
      </div>

      <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;">
        <button type="submit" class="btn-sm">Save Product</button>
        <button type="button" class="btn-sm" id="form-reset" style="background:#6c757d;">Reset</button>
      </div>
    </form>
  </div>

  <!-- Listing -->
  <div style="overflow:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Item</th>
          <th>Category</th>
          <th>Price</th>
          <?php if ($stockCol): ?><th>Stock</th><?php endif; ?>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($products)): ?>
        <tr><td colspan="<?= $stockCol?7:6 ?>">No products yet. Use the form above to add your first product.</td></tr>
      <?php else: foreach ($products as $p):
        $img = $p['image_url'] ? $uploadsDirUrl . '/' . h($p['image_url']) : '/madeit/assets/images/placeholder.png';
        $approvedLabel = $hasApproved
          ? ((int)$p['approved_flag'] === 1 ? 'Approved' : 'Pending')
          : ($hasStatus ? ucfirst((string)$p['status_str']) : '—');
        $availableLabel = ($stockCol && (int)$p['stock_qty'] > 0) ? 'Available' : 'Unavailable';
      ?>
        <tr>
          <td><?= (int)$p['id'] ?></td>
          <td style="display:flex;align-items:center;gap:10px;">
            <img src="<?= $img ?>" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:6px;border:1px solid #eee;">
            <div>
              <div><?= h($p['name']) ?></div>
              <div class="small"><?= h($availableLabel) ?></div>
            </div>
          </td>
          <td><?= h($p['category_name'] ?? '—') ?></td>
          <td>$<?= number_format((float)$p['price'], 2) ?></td>
          <?php if ($stockCol): ?><td><?= (int)$p['stock_qty'] ?></td><?php endif; ?>
          <td><?= h($approvedLabel) ?></td>
          <td style="white-space:nowrap;">
            <?php if ($stockCol): ?>
              <form method="POST" class="actions" style="display:inline;">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                <button class="btn-sm" type="submit">
                  <?= ((int)$p['stock_qty'] > 0) ? 'Mark Unavailable' : 'Mark Available' ?>
                </button>
              </form>
            <?php endif; ?>

            <button class="btn-sm" type="button"
              onclick="fillEditForm(<?= (int)$p['id'] ?>, <?= (int)$p['category_id'] ?>, '<?= h($p['name']) ?>', <?= json_encode((float)$p['price']) ?>, <?= json_encode((int)($p['stock_qty'] ?? 0)) ?>)">
              Edit
            </button>

            <form method="POST" class="actions" style="display:inline;" onsubmit="return confirm('Delete this product?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
              <button class="btn-sm red" type="submit">Delete</button>
            </form>

            <a class="btn-sm" href="/madeit/product-details.php?id=<?= (int)$p['id'] ?>" target="_blank">View</a>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>
<!-- Page scripts -->
<script defer src="/madeit/assets/js/main.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>


