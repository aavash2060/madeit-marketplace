<?php
require_once '../includes/db.php';
require_once '../includes/session.php';

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? 'customer';

    // Validation
    if (!$name || !$email || !$password || !$confirm) {
        $errors[] = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Enter a valid email address.";
    } elseif ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    } else {
        // Check if email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = "Email is already registered.";
        } else {
            // Register new user
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $email, $hash, $role]);
            $userId = $pdo->lastInsertId();

            $_SESSION['user_id'] = $userId;
            $_SESSION['role'] = $role;
            $_SESSION['name'] = $name;

            if ($role === 'seller') {
                header('Location: /madeit/sellers/onboard.php');
                exit;
            } else {
                $success = true;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register - Madeit</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="auth-container">
    <h2>Register</h2>

    <?php if ($success): ?>
        <p style="color: green;">Registration successful! <a href="login.php">Login here</a>.</p>
    <?php elseif ($errors): ?>
        <div class="auth-error">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="register.php" novalidate>
        <label for="name">Full Name</label>
        <input type="text" name="name" placeholder="Your name" required value="<?php echo htmlspecialchars($name ?? ''); ?>">

        <label for="email">Email</label>
        <input type="email" name="email" placeholder="Your email" required value="<?php echo htmlspecialchars($email ?? ''); ?>">

        <label for="password">Password</label>
        <input type="password" name="password" placeholder="Create password" required>

        <label for="confirm_password">Confirm Password</label>
        <input type="password" name="confirm_password" placeholder="Confirm password" required>

        <label for="role">Register As</label>
        <select name="role" required>
            <option value="customer" <?php if (($role ?? '') === 'customer') echo 'selected'; ?>>Customer</option>
            <option value="seller" <?php if (($role ?? '') === 'seller') echo 'selected'; ?>>Seller</option>
        </select>

        <button type="submit">Register</button>
    </form>

    <div class="auth-links" style="margin-top: 20px; text-align: center;">
        <p>Already have an account? <a href="login.php">Login here</a></p>
    </div>
</div>

</body>
</html>
