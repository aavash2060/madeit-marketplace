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

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $recipientType = $_POST['recipient_type'] ?? '';
    $customEmail = trim($_POST['custom_email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!$subject || !$message) {
        $error = "Subject and message are required.";
    } else {
        $emails = [];

        if ($recipientType === 'all_users') {
            $stmt = $pdo->query("SELECT email FROM users WHERE role = 'customer'");
            $emails = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($recipientType === 'all_sellers') {
            $stmt = $pdo->query("SELECT email FROM users WHERE role = 'seller'");
            $emails = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($recipientType === 'custom' && filter_var($customEmail, FILTER_VALIDATE_EMAIL)) {
            $emails[] = $customEmail;
        } else {
            $error = "Invalid recipient type or email.";
        }

        if (!$error) {
            $headers = "From: no-reply@madeit.com\r\n";
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

            $sentCount = 0;
            foreach ($emails as $email) {
                if (mail($email, $subject, $message, $headers)) {
                    $sentCount++;
                }
            }

            $success = "Notification sent to $sentCount recipient(s).";
        }
    }
}
?>

<link rel="stylesheet" href="/madeit/assets/css/admin-dashboard.css">

<section class="admin-section">
  <h1>Send Notification</h1>

  <?php if ($success): ?>
    <p class="success"><?= $success ?></p>
  <?php elseif ($error): ?>
    <p class="error"><?= $error ?></p>
  <?php endif; ?>

  <form method="POST" class="admin-form" style="flex-direction: column; gap: 20px; max-width: 600px;">
    <label>
      Recipient:
      <select name="recipient_type" required>
        <option value="all_users">All Users</option>
        <option value="all_sellers">All Sellers</option>
        <option value="custom">Custom Email</option>
      </select>
    </label>

    <label>
      Custom Email:
      <input type="email" name="custom_email" placeholder="Optional if custom selected">
    </label>

    <label>
      Subject:
      <input type="text" name="subject" required>
    </label>

    <label>
      Message:
      <textarea name="message" rows="5" required></textarea>
    </label>

    <button type="submit" class="btn">Send Notification</button>
  </form>
</section>

<?php include '../includes/footer.php'; ?>
