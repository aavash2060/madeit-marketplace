<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../includes/session.php';
require_once '../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$userName = $_SESSION['name'] ?? 'User';

// Fetch stats
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
    $stmt->execute([$userId]);
    $orderCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
    $stmt->execute([$userId]);
    $wishlistCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT updated_at FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $lastUpdated = $stmt->fetchColumn();
    $profileUpdateCount = 0;
    if ($lastUpdated && (strtotime($lastUpdated) < strtotime('-6 months'))) {
        $profileUpdateCount = 1;
    }

    $stmt = $pdo->prepare("SELECT order_number, status, total_price, created_at FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 3");
    $stmt->execute([$userId]);
    $recentOrders = $stmt->fetchAll();

} catch (PDOException $e) {
    $orderCount = $wishlistCount = $profileUpdateCount = 0;
    $recentOrders = [];
}

// Handle profile update
$updateMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newName = trim($_POST['name']);
    $newContact = trim($_POST['contact']);
    $newAddress = trim($_POST['address']);
    $picturePath = $currentUser['picture'] ?? '';

    // Handle image upload
    if (isset($_FILES['picture']) && $_FILES['picture']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['picture']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','gif'])) {
            $targetDir = '../uploads/profile/';
            if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);
            $newFileName = 'user_' . $userId . '_' . time() . '.' . $ext;
            $targetFile = $targetDir . $newFileName;
            if (move_uploaded_file($_FILES['picture']['tmp_name'], $targetFile)) {
                $picturePath = 'uploads/profile/' . $newFileName;
            }
        }
    }

    // Update DB for current user id from session
    try {
        $stmt = $pdo->prepare("UPDATE users SET name=?, contact=?, address=?, picture=?, updated_at=NOW() WHERE id=?");
        $stmt->execute([$newName, $newContact, $newAddress, $picturePath, $_SESSION['user_id']]);
        $updateMsg = "Profile updated successfully!";
    } catch (PDOException $e) {
        $updateMsg = "Error updating profile: " . $e->getMessage();
    }
}

// Fetch user profile info (always fetch latest before rendering form)
try {
    $stmt = $pdo->prepare("SELECT name, contact, address, picture FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $profile = ['name'=>'','contact'=>'','address'=>'','picture'=>''];
}

// Handle password change
$showPasswordForm = isset($_POST['show_password_form']) || isset($_POST['change_password']);
$passwordMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    // Fetch current password hash (column name is password_hash)
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $hash = $stmt->fetchColumn();
    if (!$current || !$new || !$confirm) {
        $passwordMsg = "All password fields are required.";
    } elseif (!password_verify($current, $hash)) {
        $passwordMsg = "Current password is incorrect.";
    } elseif ($new !== $confirm) {
        $passwordMsg = "New passwords do not match.";
    } elseif (strlen($new) < 6) {
        $passwordMsg = "New password must be at least 6 characters.";
    } else {
        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?");
        $stmt->execute([$newHash, $userId]);
        $passwordMsg = "Password changed successfully!";
    }
}

// Get the current logged in user data
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $currentUser = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<script>console.log(" . json_encode($currentUser) . ");</script>";
} catch (PDOException $e) {
    $currentUser = [];
}

include '../includes/header.php';
?>

<section class="user-dashboard">
  <nav class="user-actions">
    <a href="wishlist.php" class="btn btn-primary">❤️ Wishlist</a>
    <a href="orders.php" class="btn btn-primary">📦 My Orders</a>
  </nav>
  <header class="dashboard-header">
    <h1>Edit Profile</h1>
    <p>Update your account information below.</p>
  </header>
  <form class="auth-container" method="post" enctype="multipart/form-data" style="margin-bottom:40px; margin-top:20px;">
    <div style="text-align:center;">
      <div style="width:100px;height:100px;margin:0 auto; border-radius:50%; overflow:hidden; background:#f3f3f3; display:flex; align-items:center; justify-content:center;">
        <?php if ($profile['picture']): ?>
          <img src="/madeit/<?= htmlspecialchars($profile['picture']) ?>" alt="Profile Picture" style="width:100px;height:100px;object-fit:cover;">
        <?php else: ?>
          <!-- Placeholder SVG avatar icon -->
          <svg width="60" height="60" viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="30" cy="30" r="30" fill="#e07a5f"/>
            <circle cx="30" cy="24" r="12" fill="#fff"/>
            <ellipse cx="30" cy="44" rx="16" ry="10" fill="#fff"/>
          </svg>
        <?php endif; ?>
      </div>
    </div>
    <div style="display:flex; flex-direction:column; gap:18px;">
      <div style="display:flex; flex-direction:column; align-items:stretch;">
        <label for="name" style="margin-bottom:6px;">Name</label>
        <input type="text" name="name" id="name" required
          value="<?= isset($currentUser['name']) ? htmlspecialchars($currentUser['name']) : '' ?>"
          style="padding:10px; font-size:1rem;">
      </div>
      <div style="display:flex; flex-direction:column; align-items:stretch;">
        <label for="contact" style="margin-bottom:6px;">Contact</label>
        <input type="text" name="contact" id="contact" required
          value="<?= isset($currentUser['contact']) ? htmlspecialchars($currentUser['contact']) : '' ?>"
          style="padding:10px; font-size:1rem;">
      </div>
      <div style="display:flex; flex-direction:column; align-items:stretch;">
        <label for="address" style="margin-bottom:6px;">Address</label>
        <input type="text" name="address" id="address" required
          value="<?= isset($currentUser['address']) ? htmlspecialchars($currentUser['address']) : '' ?>"
          style="padding:10px; font-size:1rem;">
      </div>
      <div style="display:flex; flex-direction:column; align-items:stretch;">
        <label for="picture" style="margin-bottom:6px;">Profile Picture</label>
        <input type="file" name="picture" id="picture" accept="image/*" style="padding:6px;">
      </div>
      <button type="submit" name="update_profile" class="btn btn-primary" style="margin-top:10px;">Save Changes</button>
    </div>
    <?php if ($updateMsg): ?>
      <div class="auth-error" style="margin-top:15px; color:<?= strpos($updateMsg,'success')!==false?'green':'red' ?>"><?= htmlspecialchars($updateMsg) ?></div>
    <?php endif; ?>
  </form>

  <div style="text-align:center; margin-bottom:20px;">
    <?php if (!$showPasswordForm): ?>
      <form method="post" style="display:inline;">
        <button type="submit" name="show_password_form" class="btn btn-secondary">Change Password</button>
      </form>
    <?php endif; ?>
  </div>

  <?php if ($showPasswordForm): ?>
    <form class="auth-container" method="post" style="margin-top:10px; max-width:400px;">
      <h2 style="margin-bottom:18px;">Change Password</h2>
      <div style="display:flex; flex-direction:column; gap:14px;">
        <div style="display:flex; flex-direction:column; align-items:stretch;">
          <label for="current_password" style="margin-bottom:6px;">Current Password</label>
          <input type="password" name="current_password" id="current_password" required style="padding:10px; font-size:1rem;">
        </div>
        <div style="display:flex; flex-direction:column; align-items:stretch;">
          <label for="new_password" style="margin-bottom:6px;">New Password</label>
          <input type="password" name="new_password" id="new_password" required style="padding:10px; font-size:1rem;">
        </div>
        <div style="display:flex; flex-direction:column; align-items:stretch;">
          <label for="confirm_password" style="margin-bottom:6px;">Confirm New Password</label>
          <input type="password" name="confirm_password" id="confirm_password" required style="padding:10px; font-size:1rem;">
        </div>
        <button type="submit" name="change_password" class="btn btn-primary" style="margin-top:10px;">Update Password</button>
      </div>
      <?php if ($passwordMsg): ?>
        <div class="auth-error" style="margin-top:15px; color:<?= strpos($passwordMsg,'success')!==false?'green':'red' ?>;">
          <?= htmlspecialchars($passwordMsg) ?>
        </div>
      <?php endif; ?>
    </form>
  <?php endif; ?>

</section>

<?php include '../includes/footer.php'; ?>
