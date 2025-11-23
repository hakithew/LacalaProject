<?php
require 'db.php';
header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $email = trim($_POST['email'] ?? '');
    $code = trim($_POST['code'] ?? '');

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Valid email is required');
    }

    if (empty($code)) {
        throw new Exception('Verification code is required');
    }

    // Match email and code in email_verifications table
    $stmt = $pdo->prepare("SELECT * FROM email_verifications WHERE email = ? AND verification_code = ?");
    $stmt->execute([$email, $code]);
    $row = $stmt->fetch();

    if (!$row) {
        throw new Exception('Invalid or expired verification code');
    }

    // ✅ Set user as verified in users table
    $update = $pdo->prepare("UPDATE users SET is_verified = 1 WHERE email = ?");
    $update->execute([$email]);

    // ❌ Prevent code reuse
    $delete = $pdo->prepare("DELETE FROM email_verifications WHERE email = ?");
    $delete->execute([$email]);

    $response['success'] = true;
    $response['message'] = 'Verification successful! You can now log in.';

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
