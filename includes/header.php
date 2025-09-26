<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <title>Madeit - Handmade Marketplace</title>

  <!-- Fonts -->
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet" />

  <!-- Main CSS -->
  <link rel="stylesheet" href="/madeit/assets/css/header.css" />

  <!-- Favicon -->
  <link rel="icon" href="/madeit/assets/images/favicon.png" type="image/png" />
</head>

<body>
<?php
// header.php
?>

<header class="main-header">
  <div class="header-content">

    <!-- Left: Logo -->
    <div class="logo">
      <a href="/madeit/">
        <img src="/madeit/assets/images/logo.png" alt="MadeIt Logo" />
      </a>
    </div>

    <!-- Right: User links and icons -->
    <div class="header-icons">
  <?php if (!isset($_SESSION['user_id'])): ?>
    <!-- Not logged in -->
    <a href="/madeit/auth/login.php" class="icon-btn">Sign In</a>
    <a href="/madeit/auth/register.php" class="icon-btn">Register</a>
    <a href="/madeit/favorites.php" aria-label="Favorites" class="icon-btn">🤍</a>
    <a href="/madeit/cart.php" aria-label="Cart" class="icon-btn">🛒</a>

  <?php else: 
    $role = $_SESSION['role'] ?? 'customer';
    $name = htmlspecialchars($_SESSION['name'] ?? 'User');
    
    // Route to correct dashboard
    if ($role === 'admin') {
      $dashboardLink = '/madeit/admin/dashboard.php';
    } elseif ($role === 'seller') {
      $dashboardLink = '/madeit/sellers/dashboard.php';
    } else {
      $dashboardLink = '/madeit/users/dashboard.php';
    }
  ?>
    <a href="<?= $dashboardLink ?>" class="icon-btn">Hello, <?= $name ?></a>

    <?php if ($role === 'customer'): ?>
      <!-- Show to customers only -->
      <a href="/madeit/favorites.php" aria-label="Favorites" class="icon-btn">🤍</a>
      <a href="/madeit/cart.php" aria-label="Cart" class="icon-btn">🛒</a>
    <?php else: ?>
      <!-- Extra link for admins/sellers -->
      <a href="/madeit/help.php" class="icon-btn"> Need Help ❓ </a>
    <?php endif; ?>

    <a href="/madeit/auth/logout.php" class="icon-btn">Logout</a>
  <?php endif; ?>
</div>


  </div>
</header>



  <script src="/madeit/assets/js/main.js"></script>
</body>
</html>
