<?php include('../includes/header.php'); ?>


<section class="support-page">
  <div class="support-container">
    <h1>Support Center</h1>
    <p class="intro">
      Need help or want to get in touch? You’re in the right place. Browse our FAQs or reach out directly using the contact form below.
    </p>

    <!-- Help / FAQ Section -->
    <div class="faq-section">
      <h2>Frequently Asked Questions</h2>

      <div class="faq-item">
        <h3>🛒 How do I place an order?</h3>
        <p>Browse our handmade items, add your favorites to the cart, and proceed to checkout. You'll receive a confirmation email after payment.</p>
      </div>

      <div class="faq-item">
        <h3>🚚 When will my order arrive?</h3>
        <p>Shipping time depends on the seller's location. Most orders are processed within 3–7 business days.</p>
      </div>

      <div class="faq-item">
        <h3>🔁 Can I return a product?</h3>
        <p>Return policies vary by seller. You can check the product page or contact the seller for specific return info.</p>
      </div>

      <div class="faq-item">
        <h3>💼 How do I sell my handmade items?</h3>
        <p>Create a seller account <a href="/pages/register.php">here</a>, set up your shop, and start listing your creations!</p>
      </div>
    </div>

    <!-- Contact Info Section -->
    <div class="contact-details">
      <h2>Need More Help?</h2>
      <p><strong>Email:</strong> <a href="mailto:support@madeit.com">support@madeit.com</a></p>
      <p><strong>Phone:</strong> +61 400 000 000</p>
      <p><strong>Address:</strong> 123 Handmade Lane, Sydney, NSW, Australia</p>
    </div>

    <!-- Contact Form -->
    <div class="contact-form-section">
      <h2>Send Us a Message</h2>
      <form class="contact-form" action="#" method="post">
        <div class="form-group">
          <label for="name">Your Name *</label>
          <input type="text" id="name" name="name" required>
        </div>

        <div class="form-group">
          <label for="email">Your Email *</label>
          <input type="email" id="email" name="email" required>
        </div>

        <div class="form-group">
          <label for="message">Your Message *</label>
          <textarea id="message" name="message" rows="5" required></textarea>
        </div>

        <button type="submit" class="submit-btn">Submit</button>
      </form>
    </div>
  </div>
</section>

<?php include('../includes/footer.php'); ?>
<link rel="stylesheet" href="assets/css/help.css">