<?php

$host = 'localhost';
$dbname = 'beach_resort';
$username = 'root';
$password = '';

try {
    // Added charset=utf8mb4 (recommended)
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Helper for logged-in user
function currentUser() {
    return $_SESSION['user_email'] ?? $_SESSION['username'] ?? null;
}
?>
