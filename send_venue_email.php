<?php
// PHP/send_venue_email.php
// Receives JSON: { image: "data:image/png;base64,...", venue: "Hall 1" }
// and emails it to hakithewtv@gmail.com as an attachment.

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new Exception('Invalid request method');
    }

    // Read JSON body from fetch()
    $raw = file_get_contents('php://input');
    if (!$raw) {
        throw new Exception('Empty request body');
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new Exception('Invalid JSON payload');
    }

    $imageDataUrl = $data['image'] ?? '';
    $venueName    = $data['venue'] ?? 'Unknown venue';

    if (!$imageDataUrl) {
        throw new Exception('No image data received');
    }

    // Parse data URL: data:image/png;base64,xxxxx
    if (!preg_match('/^data:image\/(\w+);base64,/', $imageDataUrl, $type)) {
        throw new Exception('Image is not a valid data URL');
    }

    $ext       = strtolower($type[1]);       // png, jpg, jpeg, etc.
    $imageBase = substr($imageDataUrl, strpos($imageDataUrl, ',') + 1);
    $binary    = base64_decode($imageBase);

    if ($binary === false) {
        throw new Exception('Could not decode image data');
    }

    // ---- SEND EMAIL with PHPMailer (same config as sendcode.php) ----
    $mail = new PHPMailer(true);

    // SMTP settings (copied from your working sendcode.php)
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'amidst.ja21@gmail.com';
    $mail->Password   = 'uujnryualyrpuzdv'; // your Gmail app password
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    // From and To
    $mail->setFrom('amidst.ja21@gmail.com', 'La Cala Venue Planner');
    // Send everything to this email:
    $mail->addAddress('hakithewtv@gmail.com', 'Venue Coordinator');

    // (Optional) also CC the Gmail sender so you have a copy:
    // $mail->addCC('amidst.ja21@gmail.com');

    $mail->isHTML(true);
    $mail->Subject = 'New Customized Venue Layout';
    $mail->Body    =
        "<p>Hello!</p>
         <p>A guest has submitted a customized venue layout.</p>
         <p><strong>Venue:</strong> {$venueName}</p>
         <p>The layout image is attached as a file.</p>
         <p>– La Cala System</p>";

    // Attach the image (raw binary, PHPMailer will encode it)
    $filename = 'venue-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower($venueName)) . '.' . $ext;
    $mimeType = 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);

    $mail->addStringAttachment($binary, $filename, 'base64', $mimeType);

    // Send it
    if (!$mail->send()) {
        throw new Exception('Mailer error: ' . $mail->ErrorInfo);
    }

    $response['success'] = true;
    $response['message'] = 'Venue layout sent successfully!';
    echo json_encode($response);
    exit;
} catch (Exception $e) {
    // Any error ends up here
    if (http_response_code() === 200) {
        http_response_code(500);
    }
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    echo json_encode($response);
    exit;
}
