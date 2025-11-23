<?php
// paypal_success.php — LIVE ONLY VERSION (no sandbox)

session_start();
require __DIR__ . '/db.php';
require __DIR__ . '/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';
require __DIR__ . '/dompdf/autoload.inc.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use Dompdf\Dompdf;

header('Content-Type: text/html; charset=UTF-8');

/* ==========================================================
   USER AUTH CHECK
   ========================================================== */
if (empty($_SESSION['user_id'])) {
  die("<p style='color:red'>You must be logged in to complete this booking.</p>");
}
$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT email, full_name FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
  die("<p style='color:red'>User not found.</p>");
}

$email    = $user['email'];
$fullName = $user['full_name'];

/* ==========================================================
   INPUT VALIDATION
   ========================================================== */
function is_date($s){
  return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s);
}

if (
  empty($_GET['token']) ||
  empty($_GET['checkin']) ||
  empty($_GET['checkout']) ||
  !isset($_GET['down_payment']) ||
  empty($_GET['room_type'])
) {
  die("<p style='color:red'>Missing PayPal or booking data.</p>");
}

$orderToken  = $_GET['token'];
$checkin     = $_GET['checkin'];
$checkout    = $_GET['checkout'];
$downPayment = (float)$_GET['down_payment'];
$roomType    = $_GET['room_type'];

if (!is_date($checkin) || !is_date($checkout) || $checkout <= $checkin) {
  die("<p style='color:red'>Invalid dates.</p>");
}

/* ==========================================================
   PAYPAL LIVE CONFIG (NO SANDBOX)
   ========================================================== */

$paypalApiBase = 'https://api-m.paypal.com';

// SAME LIVE credentials as create_order.php
$clientId      = 'AX32RqgaHrLxr7i85moq4IykGCKHJ_9PoiFt9ypLWZwuOQ3c69s_blG6Euq_8ANw8CT_iFB2F-ABh2Me';
$secret        = 'EOVJ1_6vj0GQBt4_PH5-q9bwNU9ro2MWYC_Yo7hTYgovLM2k_eBcesO2noXvwezpJaWphvZdCwooarIA';

/* ==========================================================
   PAYPAL: GET ACCESS TOKEN
   ========================================================== */

$ch = curl_init("{$paypalApiBase}/v1/oauth2/token");
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => "grant_type=client_credentials",
  CURLOPT_USERPWD        => "$clientId:$secret",
]);
$auth = curl_exec($ch);
curl_close($ch);

$authData = json_decode($auth, true);

if (empty($authData['access_token'])) {
  die("<p style='color:red'>Failed to authenticate with PayPal LIVE API.</p><pre>".htmlspecialchars($auth)."</pre>");
}

$accessToken = $authData['access_token'];

/* ==========================================================
   PAYPAL: CAPTURE LIVE ORDER
   ========================================================== */

$ch = curl_init("{$paypalApiBase}/v2/checkout/orders/{$orderToken}/capture");
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => "{}",
  CURLOPT_HTTPHEADER     => [
    "Content-Type: application/json",
    "Authorization: Bearer {$accessToken}"
  ],
]);
$capture = curl_exec($ch);
curl_close($ch);

$result = json_decode($capture, true);

if (empty($result['status']) || $result['status'] !== 'COMPLETED') {
  echo "<h2 style='color:red'>❌ LIVE payment failed.</h2>";
  echo "<pre>" . htmlspecialchars($capture) . "</pre>";
  exit;
}

/* ==========================================================
   UPSERT BOOKING
   ========================================================== */

$paymentStatus = ($downPayment >= 1.0) ? 'paid' : 'partially_paid';
$amountPaid    = $downPayment;

try {
  $pdo->beginTransaction();

  // Try to match existing booking by PayPal order ID
  $sel = $pdo->prepare("SELECT id FROM bookings WHERE paypal_order_id = :oid LIMIT 1");
  $sel->execute([':oid' => $orderToken]);
  $row = $sel->fetch(PDO::FETCH_ASSOC);

  if (!$row) {
    // fallback by user+dates
    $sel2 = $pdo->prepare("
      SELECT id FROM bookings
      WHERE user_email = :email AND check_in = :ci AND check_out = :co
      LIMIT 1
    ");
    $sel2->execute([':email'=>$email, ':ci'=>$checkin, ':co'=>$checkout]);
    $row = $sel2->fetch(PDO::FETCH_ASSOC);
  }

  if ($row) {
    // Update confirmed booking
    $upd = $pdo->prepare("
      UPDATE bookings
         SET payment_method='paypal',
             down_payment=:downp,
             amount_paid=:amt,
             payment_status=:pstat,
             status='approved',
             room_type=:room
       WHERE id=:id
    ");
    $upd->execute([
      ':downp'=>$downPayment,
      ':amt'=>$amountPaid,
      ':pstat'=>$paymentStatus,
      ':room'=>$roomType,
      ':id'=>$row['id']
    ]);

  } else {
    // No booking exists → insert new
    $ins = $pdo->prepare("
      INSERT INTO bookings
        (user_email, room_type, guests, down_payment, payment_method,
         amount_paid, payment_status, status, check_in, check_out, created_at, paypal_order_id)
      VALUES
        (:email, :room, 1, :downp, 'paypal',
         :amt, :pstat, 'approved', :ci, :co, NOW(), :oid)
    ");
    $ins->execute([
      ':email'=>$email,
      ':room'=>$roomType,
      ':downp'=>$downPayment,
      ':amt'=>$amountPaid,
      ':pstat'=>$paymentStatus,
      ':ci'=>$checkin,
      ':co'=>$checkout,
      ':oid'=>$orderToken
    ]);
  }

  $pdo->commit();

} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  die("<p style='color:red'>Database error: " . htmlspecialchars($e->getMessage()) . "</p>");
}

/* ==========================================================
   GENERATE PDF RECEIPT
   ========================================================== */

$amenitiesMap = [
  'Villa Amore'    => ['Sea-view balcony','King bed','Mini-bar','Complimentary breakfast'],
  'Villa Serenity' => ['Private plunge pool','King bed','Living area','Butler service'],
  'Hiraya'         => ['Garden view','Queen bed','Open-air shower','Complimentary lunch'],
];

$amenitiesList = implode(', ', $amenitiesMap[$roomType] ?? []);

$html = "
<h1>La Cala Beach Resort</h1>
<h2>Booking Receipt</h2>
<p><strong>Guest:</strong> ".htmlspecialchars($fullName)."</p>
<p><strong>Check-in:</strong> $checkin</p>
<p><strong>Check-out:</strong> $checkout</p>
<p><strong>Room:</strong> $roomType</p>
<p><strong>Down-payment:</strong> ".round($downPayment*100)."%</p>
<p><strong>Payment status:</strong> $paymentStatus</p>
<p><strong>Amenities:</strong> ".htmlspecialchars($amenitiesList)."</p>
";

$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->render();
$pdf = $dompdf->output();

/* ==========================================================
   EMAIL RECEIPT
   ========================================================== */

try {
  $mail = new PHPMailer(true);
  $mail->isSMTP();
  $mail->Host       = 'smtp.gmail.com';
  $mail->SMTPAuth   = true;
  $mail->Username   = 'amidst.ja21@gmail.com';
  $mail->Password   = 'YOUR_GMAIL_APP_PASSWORD';   // replace with your real app password
  $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
  $mail->Port       = 587;

  $mail->setFrom('amidst.ja21@gmail.com', 'La Cala Beach Resort');
  $mail->addAddress($email, $fullName);

  $mail->isHTML(true);
  $mail->Subject = "Your La Cala Booking Receipt";
  $mail->Body    = "Thank you for your booking. Your receipt is attached.";

  $mail->addStringAttachment(
    $pdf,
    "LaCala_Receipt_{$checkin}_to_{$checkout}.pdf",
    'base64',
    'application/pdf'
  );

  $mail->send();

} catch (PHPMailerException $e) {
  echo "<p style='color:red'>Mailer Error: ".htmlspecialchars($e->getMessage())."</p>";
}

/* ==========================================================
   FINAL OUTPUT
   ========================================================== */

echo "<h2 style='color:green'>✅ LIVE Payment Successful!</h2>";
echo "<p>Down-payment recorded: <strong>".round($downPayment*100)."%</strong></p>";
echo "<p>A receipt has been emailed to <strong>$email</strong>.</p>";
echo "<script>setTimeout(()=>window.location='../Unisan2.html',3000);</script>";
exit;
