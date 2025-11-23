<?php
// PHP/register.php

require 'db.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    // Validate input
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($full_name === '') {
        throw new Exception('Full name is required');
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Valid email is required');
    }

    if ($password === '' || strlen($password) < 8) {
        throw new Exception('Password must be at least 8 characters');
    }

    // Check if email already exists
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        throw new Exception('Email is already used');
    }

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // Insert user; mark as verified because code check already happened in verify.php
    $stmt = $pdo->prepare("
        INSERT INTO users (full_name, email, password, is_verified)
        VALUES (?, ?, ?, 1)
    ");
    $stmt->execute([$full_name, $email, $hashedPassword]);

    $response['success'] = true;
    $response['message'] = 'Registration successful! You can now log in.';
} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
exit;
