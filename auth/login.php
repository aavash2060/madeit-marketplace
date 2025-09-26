<?php
require_once '../includes/db.php';
require_once '../includes/session.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $selectedRole = $_POST['role'] ?? '';

    if (!$email || !$password || !$selectedRole) {
        $errors[] = 'Please fill in all fields including role.';
    } else {
        $stmt = $pdo->prepare("SELECT id, password_hash, role, name FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if ($user['role'] !== $selectedRole) {
                $errors[] = 'Incorrect role selected.';
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['name'] = $user['name'];

                if ($user['role'] === 'seller') {
                    header('Location: ../sellers/dashboard.php');
                } elseif ($user['role'] === 'admin') {
                    header('Location: ../admin/dashboard.php');
                } else {
                    header('Location: ../users/dashboard.php');
                }
                exit;
            }
        } else {
            $errors[] = 'Invalid email or password.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - Madeit</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="auth-container">
    <h2>Login</h2>

    <?php if ($errors): ?>
        <div class="auth-error">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="login.php" novalidate>
        <label for="email">Email</label>
        <input type="email" name="email" placeholder="Enter your email" required value="<?php echo htmlspecialchars($email ?? ''); ?>">

        <label for="password">Password</label>
        <input type="password" name="password" placeholder="Enter your password" required>
        <div style="margin-top: 5px; font-size: 0.9rem;">
  <a href="forgot-password.php" style="color: #007BFF; text-decoration: underline;">Forgot Password?</a>
</div>

        <label for="role">Select Role</label>
        <select name="role" required>
            <option value="">-- Select Role --</option>
            <option value="customer" <?php if (($selectedRole ?? '') === 'customer') echo 'selected'; ?>>Customer</option>
            <option value="seller" <?php if (($selectedRole ?? '') === 'seller') echo 'selected'; ?>>Seller</option>
            <option value="admin" <?php if (($selectedRole ?? '') === 'admin') echo 'selected'; ?>>Admin</option>
        </select>

        <button type="submit">Login</button>
    </form>



    
    <div class="register-link">
        Are you new? <a href="register.php">Register here</a>
    </div>
</div>

</body>
</html>
