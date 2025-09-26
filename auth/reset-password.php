<?php
require_once '../includes/db.php';
require_once '../includes/session.php';
// Add PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once __DIR__ . '/../vendor/autoload.php';

$errors = [];
$success = false;

// Get token from URL
$token = $_GET['token'] ?? '';

// Find password reset request
if ($token) {
    $stmt = $pdo->prepare("SELECT email, expires_at FROM password_resets WHERE token = ?");
    $stmt->execute([$token]);
    $reset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$reset) {
        $errors[] = "Invalid or expired reset link.";
    } elseif (strtotime($reset['expires_at']) < time()) {
        $errors[] = "This reset link has expired.";
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        if (!$newPassword || !$confirmPassword) {
            $errors[] = "Please fill in all password fields.";
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = "Passwords do not match.";
        } elseif (strlen($newPassword) < 6) {
            $errors[] = "Password must be at least 6 characters.";
        } else {
            // Update user password
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password_hash=? WHERE email=?");
            $stmt->execute([$hash, $reset['email']]);
            // Delete the reset token
            $stmt = $pdo->prepare("DELETE FROM password_resets WHERE token=?");
            $stmt->execute([$token]);
            $success = true;
        }
    }
} else {
    $errors[] = "Invalid reset link.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reset Password - Madeit</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="auth-container" style="position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);margin:0;">
    <h2>Reset Password</h2>

    <?php if ($errors): ?>
        <div class="auth-error" style="margin-top:15px; color:red;">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="auth-error" style="margin-top:15px; color:green;">
            <p>Your password has been reset successfully. <a href="login.php">Login</a></p>
        </div>
    <?php elseif ($token && isset($reset)): ?>
        <form method="POST" action="reset_password.php?token=<?php echo htmlspecialchars($token); ?>" novalidate>
            <label for="new_password">New Password</label>
            <input type="password" name="new_password" id="new_password" required placeholder="Enter new password" style="padding:10px; font-size:1rem;">

            <label for="confirm_password">Confirm New Password</label>
            <input type="password" name="confirm_password" id="confirm_password" required placeholder="Confirm new password" style="padding:10px; font-size:1rem;">

            <button type="submit" style="margin-top:10px;">Update Password</button>
        </form>
    <?php endif; ?>

    <div class="register-link" style="margin-top:18px;">
        <a href="login.php">Back to Login</a>
    </div>
</div>

</body>
</html>
