<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if ($_SESSION['role'] !== 'admin') {
  header("Location: ../index.php");
  exit;
}

include '../includes/header.php';

// Insert new promotion
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $code = strtoupper(trim($_POST['code']));
  $type = $_POST['type'];
  $value = (float)$_POST['value'];
  $usage_limit = !empty($_POST['usage_limit']) ? (int)$_POST['usage_limit'] : null;
  $expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;

  $stmt = $pdo->prepare("INSERT INTO promotions (code, type, value, usage_limit, expires_at, status) VALUES (?, ?, ?, ?, ?, 'active')");
  $stmt->execute([$code, $type, $value, $usage_limit, $expires_at]);
}

// Fetch all promotions
$promos = $pdo->query("SELECT * FROM promotions ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Manage Promotions</h1>
  <p>Create and monitor marketplace discount codes.</p>

  <form method="POST" class="admin-form" style="margin-bottom: 30px;">
    <h3>Create New Promotion</h3>
    <input type="text" name="code" placeholder="PROMO2025" required>
    <select name="type">
      <option value="flat">Flat ($)</option>
      <option value="percent">Percent (%)</option>
    </select>
    <input type="number" step="0.01" name="value" placeholder="Value" required>
    <input type="number" name="usage_limit" placeholder="Usage Limit (optional)">
    <input type="datetime-local" name="expires_at" placeholder="Expires At (optional)">
    <button type="submit" class="btn-sm">Add Promotion</button>
  </form>

  <table class="admin-table">
    <thead>
      <tr>
        <th>Code</th>
        <th>Type</th>
        <th>Value</th>
        <th>Used</th>
        <th>Limit</th>
        <th>Expires</th>
        <th>Status</th>
        <th>Created</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($promos as $promo): ?>
        <tr>
          <td><?= htmlspecialchars($promo['code']) ?></td>
          <td><?= ucfirst($promo['type']) ?></td>
          <td><?= $promo['type'] === 'flat' ? '$' : '' ?><?= $promo['value'] ?><?= $promo['type'] === 'percent' ? '%' : '' ?></td>
          <td><?= $promo['used_count'] ?></td>
          <td><?= $promo['usage_limit'] ?? '∞' ?></td>
          <td><?= $promo['expires_at'] ? date('Y-m-d', strtotime($promo['expires_at'])) : '—' ?></td>
          <td>
            <span class="badge <?= $promo['status'] === 'active' ? 'green' : 'red' ?>">
              <?= ucfirst($promo['status']) ?>
            </span>
          </td>
          <td><?= date('Y-m-d', strtotime($promo['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php include '../includes/footer.php'; ?>
