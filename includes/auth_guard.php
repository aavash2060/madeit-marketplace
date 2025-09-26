<?php
// Protect pages for logged-in users only
require_once 'session.php';

if (!isLoggedIn()) {
    header('Location: ../auth/login.php');
    exit;
}
