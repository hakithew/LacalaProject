<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

function sendVerificationEmail($email, $full_name, $verification_code) {
    // Create a new PHPMailer instance
    $mail = new PHPMailer(true);
    try {
        
        return true;
    } catch (Exception $e) {
        // Optionally log the error: error_log("Mail error: " . $mail->ErrorInfo);
        return false;
    }
}
?>
