<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if ($_SESSION['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

include '../includes/header.php';

// Handle form submission
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $settingsToUpdate = [
            'commission_rate',
            'shipping_fee_standard',
            'shipping_fee_express',
            'support_email',
            'maintenance_mode'
        ];

        $stmt = $pdo->prepare("UPDATE settings SET value = ? WHERE name = ?");
        foreach ($settingsToUpdate as $name) {
            $value = $_POST[$name] ?? '';
            $stmt->execute([$value, $name]);
        }

        $success = "Settings updated successfully.";
    } catch (Exception $e) {
        $error = "Update failed: " . $e->getMessage();
    }
}

// Fetch settings
$stmt = $pdo->query("SELECT name, value FROM settings");
$settings = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['name']] = $row['value'];
}
?>

<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Platform Settings</h1>

  <?php if ($success): ?>
    <p class="success"><?= $success ?></p>
  <?php elseif ($error): ?>
    <p class="error"><?= $error ?></p>
  <?php endif; ?>

  <form method="POST" class="admin-form" style="flex-direction: column; gap: 20px; max-width: 600px;">
    <label>
      Commission Rate (%):
      <input type="number" name="commission_rate" value="<?= htmlspecialchars($settings['commission_rate'] ?? '10') ?>" required>
    </label>

    <label>
      Standard Shipping Fee ($):
      <input type="number" name="shipping_fee_standard" value="<?= htmlspecialchars($settings['shipping_fee_standard'] ?? '5') ?>" required>
    </label>

    <label>
      Express Shipping Fee ($):
      <input type="number" name="shipping_fee_express" value="<?= htmlspecialchars($settings['shipping_fee_express'] ?? '10') ?>" required>
    </label>

    <label>
      Support Email:
      <input type="email" name="support_email" value="<?= htmlspecialchars($settings['support_email'] ?? '') ?>" required>
    </label>

    <label>
      Maintenance Mode:
      <select name="maintenance_mode">
        <option value="off" <?= ($settings['maintenance_mode'] ?? '') === 'off' ? 'selected' : '' ?>>Off</option>
        <option value="on" <?= ($settings['maintenance_mode'] ?? '') === 'on' ? 'selected' : '' ?>>On</option>
      </select>
    </label>

    <button type="submit" class="btn">Save Settings</button>
  </form>
</section>

<?php include '../includes/footer.php'; ?>
