<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/session.php';

if (empty($_SESSION['user_id'])) {
  header('Location: /madeit/auth/login.php');
  exit;
}

$user_id = (int)$_SESSION['user_id'];
$errors  = [];

/* -------------------------------------------------
   Load cart & compute subtotal
-------------------------------------------------- */
$stmt = $pdo->prepare("
  SELECT c.id AS cart_id,
         p.id AS product_id,
         p.name,
         p.price,
         c.quantity
  FROM carts c
  JOIN products p ON p.id = c.product_id
  WHERE c.user_id = ?
");
$stmt->execute([$user_id]);
$cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$cart_items) {
  header('Location: /madeit/cart.php');
  exit;
}

$subtotal = 0.0;
foreach ($cart_items as $item) {
  $subtotal += ((float)$item['price']) * ((int)$item['quantity']);
}

/* -------------------------------------------------
   Promo helpers for your schema
   promotions: code, type(flat|percent), value, usage_limit, used_count, expires_at, status
-------------------------------------------------- */
$_SESSION['promo_code']       = $_SESSION['promo_code']       ?? '';
$_SESSION['discount']         = $_SESSION['discount']         ?? 0.0;
$_SESSION['promo_code_error'] = $_SESSION['promo_code_error'] ?? '';

function apply_promo_for_schema(PDO $pdo, string $code, float $subtotal): array {
  $code = strtoupper(trim($code));
  if ($code === '' || $subtotal <= 0) {
    return ['', 0.0, ''];
  }

  // Query by code only (defensive)
  $q = $pdo->prepare("SELECT * FROM promotions WHERE UPPER(code) = ? LIMIT 1");
  $q->execute([$code]);
  $promo = $q->fetch(PDO::FETCH_ASSOC);
  if (!$promo) {
    return ['', 0.0, 'Invalid promo code.'];
  }

  // Status check
  $status = strtolower((string)$promo['status']);
  if ($status !== 'active') {
    return ['', 0.0, 'This promo code is not active.'];
  }

  // Expiry (if set)
  if (!empty($promo['expires_at'])) {
    try {
      $now = new DateTimeImmutable('now');
      $exp = new DateTimeImmutable($promo['expires_at']);
      if ($now > $exp) {
        return ['', 0.0, 'This promo code has expired.'];
      }
    } catch (Throwable $e) { /* ignore parse errors */ }
  }

  // Usage limit (if set)
  $usageLimit = isset($promo['usage_limit']) ? (int)$promo['usage_limit'] : null;
  $usedCount  = isset($promo['used_count'])  ? (int)$promo['used_count']  : 0;
  if ($usageLimit !== null && $usageLimit > 0 && $usedCount >= $usageLimit) {
    return ['', 0.0, 'Usage limit reached for this promo.'];
  }

  // Compute discount
  $type  = strtolower((string)$promo['type']);  // 'flat' or 'percent'
  $value = (float)$promo['value'];
  $discount = 0.0;

  if ($type === 'percent' || $type === 'percentage' || $type === '%') {
    $pct = max(0.0, min(100.0, $value));
    $discount = round($subtotal * ($pct / 100.0), 2);
  } else {
    // default to flat amount off
    $amt = max(0.0, $value);
    $discount = round(min($amt, $subtotal), 2);
  }

  if ($discount <= 0.0) {
    return ['', 0.0, 'This promo does not provide a valid discount.'];
  }

  return [$promo['code'], $discount, ''];
}

/* -------------------------------------------------
   Apply promo (PRG) or recompute from session
-------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_promo'])) {
  [$pc, $disc, $err] = apply_promo_for_schema($pdo, (string)($_POST['promo_code'] ?? ''), $subtotal);
  $_SESSION['promo_code']       = $pc;
  $_SESSION['discount']         = $disc;
  $_SESSION['promo_code_error'] = $err;
  header('Location: /madeit/checkout.php');
  exit;
}

$promo_code       = $_SESSION['promo_code'];
$promo_code_error = '';
$discount         = 0.0;

if ($promo_code !== '') {
  [$pc, $disc, $err] = apply_promo_for_schema($pdo, $promo_code, $subtotal);
  $promo_code       = $pc;
  $discount         = $disc;
  $promo_code_error = $err;

  $_SESSION['promo_code']       = $promo_code;
  $_SESSION['discount']         = $discount;
  $_SESSION['promo_code_error'] = $promo_code_error;
} else {
  $_SESSION['discount'] = 0.0;
}

/* -------------------------------------------------
   CSRF token
-------------------------------------------------- */
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['csrf_token'];

/* -------------------------------------------------
   UI defaults (shipping selection)
-------------------------------------------------- */
$selected_shipping = $_POST['shipping_method'] ?? 'standard';
$shipping_cost_ui  = ($selected_shipping === 'express') ? 10.00 : 0.00;

$summary_subtotal = $subtotal;
$summary_discount = $discount;
$summary_shipping = $shipping_cost_ui;
$summary_total    = max(0, $summary_subtotal - $summary_discount + $summary_shipping);

/* -------------------------------------------------
   Final submit → Create order
-------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['apply_promo'])) {
  if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    $errors[] = 'Security token mismatch. Please refresh and try again.';
  }

  $shipping_name    = trim($_POST['shipping_name'] ?? '');
  $shipping_address = trim($_POST['shipping_address'] ?? '');
  $email            = trim($_POST['email'] ?? '');
  $shipping_method  = $_POST['shipping_method'] ?? 'standard';
  $payment_method   = $_POST['payment_method'] ?? '';

  if ($shipping_name === '' || $shipping_address === '' || $email === '' || $payment_method === '') {
    $errors[] = 'Please fill all required fields.';
  }

  $shipping_cost = ($shipping_method === 'express') ? 10.00 : 0.00;

  // Recompute discount at submission time for consistency
  if (!empty($_SESSION['promo_code'])) {
    [$promo_code, $discount, $promo_code_error] = apply_promo_for_schema($pdo, $_SESSION['promo_code'], $subtotal);
  } else {
    $promo_code = '';
    $discount   = 0.0;
  }

  $total = max(0, round($subtotal - $discount + $shipping_cost, 2));

  if (!$errors) {
    try {
      $pdo->beginTransaction();

      // Create order
      $ins = $pdo->prepare("
        INSERT INTO orders
          (user_id, total_amount, shipping_name, shipping_address, shipping_method, payment_method, status, promo_code, discount_amount, shipping_cost, created_at)
        VALUES
          (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, NOW())
      ");
      $ins->execute([
        $user_id,
        $total,
        $shipping_name,
        $shipping_address,
        $shipping_method,
        $payment_method,
        $promo_code ?: null,
        $discount,
        $shipping_cost
      ]);
      $order_id = (int)$pdo->lastInsertId();

      // Order items (capture price_at_purchase)
      $insItem = $pdo->prepare("
        INSERT INTO order_items (order_id, product_id, quantity, price_at_purchase)
        VALUES (?, ?, ?, ?)
      ");
      foreach ($cart_items as $it) {
        $insItem->execute([
          $order_id,
          (int)$it['product_id'],
          (int)$it['quantity'],
          (float)$it['price']
        ]);
      }

      // Clear cart
      $pdo->prepare("DELETE FROM carts WHERE user_id = ?")->execute([$user_id]);

      $pdo->commit();

      // Reset promo + CSRF
      unset($_SESSION['promo_code'], $_SESSION['discount'], $_SESSION['promo_code_error'], $_SESSION['csrf_token']);

      // Payment redirect
      if ($payment_method === 'paypal') {
        header("Location: /madeit/payments/paypal_redirect.php?order_id={$order_id}");
      } elseif ($payment_method === 'stripe_card' || $payment_method === 'apple_pay') {
        header("Location: /madeit/payments/stripe_redirect.php?order_id={$order_id}");
      } elseif ($payment_method === 'cod') {
        header("Location: /madeit/payments/payment_success.php?order_id={$order_id}");
      } else {
        header("Location: /madeit/index.php");
      }
      exit;

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $errors[] = 'Order failed: '.$e->getMessage();
    }
  }
}

include __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="/madeit/assets/css/checkout.css">

<section class="section-container checkout-section">
  <h2 class="checkout-heading">Secure Checkout</h2>

  <div class="checkout-wrapper">
    <!-- LEFT: Form -->
    <div class="checkout-left">
      <?php if (!empty($errors)): ?>
        <div class="checkout-errors">
          <?php foreach ($errors as $err): ?>
            <p class="error"><?= htmlspecialchars($err) ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form action="" method="POST" class="checkout-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

        <h3>Shipping Information</h3>
        <div class="field-row">
          <input type="text"   name="shipping_name"    placeholder="Full Name" required>
          <input type="email"  name="email"            placeholder="Email Address" required>
        </div>
        <textarea name="shipping_address" placeholder="Shipping Address" required></textarea>

        <h3>Shipping Method</h3>
        <div class="shipping-table-wrap">
          <table class="shipping-table">
            <thead>
              <tr>
                <th>Select</th>
                <th>Method</th>
                <th>ETA</th>
                <th>Cost</th>
              </tr>
            </thead>
            <tbody>
              <tr class="<?= $selected_shipping==='standard' ? 'selected' : '' ?>">
                <td>
                  <label class="sr-only" for="ship-standard">Standard</label>
                  <input id="ship-standard" type="radio" name="shipping_method" value="standard" data-cost="0" <?= $selected_shipping==='standard'?'checked':'' ?>>
                </td>
                <td>Standard</td>
                <td>3–5 business days</td>
                <td>$0.00</td>
              </tr>
              <tr class="<?= $selected_shipping==='express' ? 'selected' : '' ?>">
                <td>
                  <label class="sr-only" for="ship-express">Express</label>
                  <input id="ship-express" type="radio" name="shipping_method" value="express" data-cost="10" <?= $selected_shipping==='express'?'checked':'' ?>>
                </td>
                <td>Express</td>
                <td>1–2 business days</td>
                <td>$10.00</td>
              </tr>
            </tbody>
          </table>
        </div>

        <h3>Payment Method</h3>
        <label class="radio"><input type="radio" name="payment_method" value="cod" required> <span>Cash on Delivery</span></label>
        <label class="radio"><input type="radio" name="payment_method" value="stripe_card"> <span>Credit / Debit Card (Stripe)</span></label>
        <label class="radio"><input type="radio" name="payment_method" value="apple_pay"> <span>Apple Pay</span></label>
        <label class="radio"><input type="radio" name="payment_method" value="paypal"> <span>PayPal</span></label>

        <button type="submit" class="btn-primary checkout-button">Place Order</button>
      </form>
    </div>

    <!-- RIGHT: Summary -->
    <aside class="checkout-right">
      <div class="promo-code-box">
        <h3>Have a Promo Code?</h3>
        <form method="POST" class="promo-form" action="">
          <input type="text" name="promo_code" placeholder="Enter code" value="<?= htmlspecialchars($promo_code) ?>" style="text-transform:uppercase;">
          <button type="submit" name="apply_promo" class="btn-secondary">Apply</button>
        </form>
        <?php if (!empty($_SESSION['promo_code_error'])): ?>
          <p class="text-red"><?= htmlspecialchars($_SESSION['promo_code_error']) ?></p>
        <?php elseif (!empty($promo_code)): ?>
          <p class="text-green">
            Code “<?= htmlspecialchars($promo_code) ?>” applied.
            You saved $<?= number_format($discount, 2) ?>.
          </p>
        <?php endif; ?>
      </div>

      <div class="order-summary">
        <h3>Order Summary</h3>
        <ul class="summary-list">
          <?php foreach ($cart_items as $it): ?>
            <li>
              <span><?= htmlspecialchars($it['name']) ?> × <?= (int)$it['quantity'] ?></span>
              <span>$<?= number_format(((float)$it['price']) * ((int)$it['quantity']), 2) ?></span>
            </li>
          <?php endforeach; ?>
          <li class="summary-line">
            <span>Subtotal</span>
            <span>$<?= number_format($summary_subtotal, 2) ?></span>
          </li>
          <li class="summary-line">
            <span>Promo Discount</span>
            <span class="text-green">− $<span id="sum-discount"><?= number_format($summary_discount, 2) ?></span></span>
          </li>
          <li class="summary-line">
            <span>Shipping</span>
            <span>+ $<span id="sum-shipping"><?= number_format($summary_shipping, 2) ?></span></span>
          </li>
          <li class="total">
            <strong>Total</strong>
            <strong>$<span id="sum-total"><?= number_format($summary_total, 2) ?></span></strong>
          </li>
        </ul>
        <p class="note">Promotions apply to items subtotal. Shipping reflects your current selection.</p>
      </div>
    </aside>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>

<style>
/* Light, professional shipping table styling (or move to assets/css/checkout.css) */
.shipping-table-wrap { margin: 8px 0 16px; overflow-x:auto; }
.shipping-table { width: 100%; border-collapse: collapse; }
.shipping-table th, .shipping-table td { padding: 10px 12px; border-bottom: 1px solid #eee; text-align: left; }
.shipping-table tr.selected { background: #fafafa; }
.shipping-table input[type="radio"] { transform: scale(1.1); }
.sr-only { position:absolute; left:-9999px; }
</style>

<script>
// Highlight selected shipping row + live total
(function(){
  const rows  = document.querySelectorAll('.shipping-table tbody tr');
  const radios= document.querySelectorAll('input[name="shipping_method"]');
  const $ship = document.getElementById('sum-shipping');
  const $total= document.getElementById('sum-total');
  const subtotal = parseFloat(<?= json_encode(number_format($summary_subtotal, 2, '.', '')) ?>);
  const discount = parseFloat(<?= json_encode(number_format($summary_discount, 2, '.', '')) ?>);

  function updateUI() {
    rows.forEach(r => r.classList.remove('selected'));
    const chosen = document.querySelector('input[name="shipping_method"]:checked');
    if (!chosen) return;
    const tr = chosen.closest('tr');
    if (tr) tr.classList.add('selected');

    const ship = parseFloat(chosen.dataset.cost || '0');
    const total = Math.max(0, subtotal - discount + ship);
    if ($ship)  $ship.textContent  = ship.toFixed(2);
    if ($total) $total.textContent = total.toFixed(2);
  }

  radios.forEach(r => r.addEventListener('change', updateUI));
  updateUI();
})();
</script>
