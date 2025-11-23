<?php
// PHP/sendcode.php

require 'db.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Invalid request method");
    }

    $email = trim($_POST['email'] ?? '');
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception("Invalid email");
    }

    // Generate 6-digit code
    $verification_code = strval(random_int(100000, 999999));

    // Save or update the code in email_verifications table
    $stmt = $pdo->prepare(
        "INSERT INTO email_verifications (email, verification_code)
         VALUES (?, ?)
         ON DUPLICATE KEY UPDATE verification_code = VALUES(verification_code)"
    );
    $stmt->execute([$email, $verification_code]);

    // Send email
    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'amidst.ja21@gmail.com';
    // 🔐 Use your real app password here (DON'T commit it to GitHub)
    $mail->Password   = 'uujnryualyrpuzdv';
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    $mail->setFrom('amidst.ja21@gmail.com', 'Lacala System');
    $mail->addAddress($email);

    $mail->isHTML(true);
    $mail->Subject = 'Your Verification Code';
    $mail->Body    = "Your verification code is: <strong>$verification_code</strong>";

    $mail->send();

    $response['success'] = true;
    $response['message'] = 'Verification code sent to your email!';
} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
exit;
