<?php
require_once '../includes/db.php';
require_once '../includes/session.php';
// Add PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
// Change to require the correct path for autoload.php
require_once __DIR__ . '/../vendor/autoload.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (!$email) {
        $errors[] = 'Please enter your email address.';
    } else {
        // Check if email exists
        $stmt = $pdo->prepare("SELECT id, name FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Generate a simple token (for demo, use a random string)
            $token = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));
            $createdAt = date('Y-m-d H:i:s');

            // Insert token into password_reset table
            $stmt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at, created_at) VALUES (?, ?, ?, ?)");
            $stmt->execute([$email, $token, $expiresAt, $createdAt]);

            // Send email
            $mail = new PHPMailer(true);
            try {
                // Gmail SMTP settings
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                // $mail->Username = ''; GMAIL Email
                // $mail->Password = ''; GMAIL App Password
                $mail->SMTPSecure = 'tls';
                $mail->Port = 587;

                // $mail->setFrom('', 'Madeit');  SENDER Email
                $mail->addAddress($email, $user['name']);
                $mail->isHTML(true);
                $mail->Subject = 'Password Reset Request';
                $resetUrl = 'http://' . $_SERVER['HTTP_HOST'] . '/madeit/auth/reset_password.php?token=' . $token;
                $mail->Body = "Hello {$user['name']},<br><br>Click the link below to reset your password:<br><a href='$resetUrl'>$resetUrl</a><br><br>This link will expire in 1 hour.";
                $mail->send();
                $errors[] = 'A password reset link has been sent to your email.';
            } catch (Exception $e) {
                $errors[] = 'Could not send email. Please try again later.';
            }
        } else {
            $errors[] = 'If this email exists, a password reset link will be sent.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Forgot Password - Madeit</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="auth-container" style="position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);margin:0;">
    <h2>Forgot Password</h2>

    <?php if ($errors): ?>
        <div class="auth-error" style="<?php
            $success = false;
            foreach ($errors as $error) {
                if (strpos($error, 'A password reset link has been sent to your email.') !== false) $success = true;
            }
            echo $success ? 'color:green;' : '';
        ?>">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="forgot_password.php" novalidate>
        <label for="email">Email</label>
        <input type="email" name="email" placeholder="Enter your email" required value="<?php echo htmlspecialchars($email ?? ''); ?>">

        <button type="submit">Send Reset Link</button>
    </form>

    <div class="register-link" style="margin-top:18px;">
        <a href="login.php">Back to Login</a>
    </div>
</div>

</body>
</html>
