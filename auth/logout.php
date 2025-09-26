<?php
require_once '../includes/session.php';

// Destroy session
session_unset();
session_destroy();

// Redirect to homepage
header('Location: ../index.php');
exit;
