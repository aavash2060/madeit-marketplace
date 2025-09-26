<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db.php';
require_once '../includes/auth_guard.php';

if ($_SESSION['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

include '../includes/header.php';

// Fetch paid orders only
$stmt = $pdo->query("
  SELECT o.id, o.user_id, o.total_amount, o.payment_method, o.status, o.created_at, u.name AS customer_name
  FROM orders o
  LEFT JOIN users u ON o.user_id = u.id
  WHERE o.status = 'paid'
  ORDER BY o.created_at DESC
");
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Manage Payments</h1>
  <p>View all completed payments processed on the platform.</p>

  <table class="admin-table">
    <thead>
      <tr>
        <th>Payment ID</th>
        <th>Customer</th>
        <th>Amount</th>
        <th>Method</th>
        <th>Status</th>
        <th>Date</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($payments as $payment): ?>
        <tr>
          <td>#<?= $payment['id'] ?></td>
          <td><?= htmlspecialchars($payment['customer_name']) ?></td>
          <td>$<?= number_format($payment['total_amount'], 2) ?></td>
          <td><?= ucfirst($payment['payment_method']) ?></td>
          <td><span class="badge green"><?= ucfirst($payment['status']) ?></span></td>
          <td><?= date('Y-m-d', strtotime($payment['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php include '../includes/footer.php'; ?>
