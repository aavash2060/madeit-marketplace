<?php
// /madeit/api/subscribe.php
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/db.php'; // adjust if your db.php path differs

$first = trim($_POST['first_name'] ?? '');
$email = trim($_POST['email'] ?? '');

if ($first === '' || $email === '') {
  http_response_code(422);
  echo json_encode(['success' => false, 'message' => 'Please fill in both fields.']);
  exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  http_response_code(422);
  echo json_encode(['success' => false, 'message' => 'Please enter a valid email.']);
  exit;
}

try {
  // Create table if not exists (safe to keep; runs fast)
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS newsletter_subscribers (
      id INT AUTO_INCREMENT PRIMARY KEY,
      first_name VARCHAR(100) NOT NULL,
      email VARCHAR(255) NOT NULL UNIQUE,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
  ");

  $stmt = $pdo->prepare("INSERT INTO newsletter_subscribers (first_name, email) VALUES (?, ?)");
  $stmt->execute([$first, $email]);

  echo json_encode(['success' => true]);
} catch (PDOException $e) {
  // Duplicate email
  if ($e->getCode() === '23000') {
    echo json_encode(['success' => true]); // treat as success to avoid nagging
    exit;
  }
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => 'Server error.']);
}
