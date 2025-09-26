<?php
$host = 'localhost';
$dbname = 'handmade_marketplace';   // <-- updated database name
$username = 'root';                  // your MySQL username
$password = '';                      // your MySQL password (often empty for XAMPP)

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    // Set error mode to exceptions
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
