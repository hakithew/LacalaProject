<?php
// php/create_order.php — private resort, 2D1N packages, pending hold before PayPal (LIVE)

require 'db.php';
header('Content-Type: application/json');

/* ---------------- PayPal LIVE credentials ---------------- */
// NEW LIVE credentials
$clientId = 'AX32RqgaHrLxr7i85moq4IykGCKHJ_9PoiFt9ypLWZwuOQ3c69s_blG6Euq_8ANw8CT_iFB2F-ABh2Me';
$secret   = 'EOVJ1_6vj0GQBt4_PH5-q9bwNU9ro2MWYC_Yo7hTYgovLM2k_eBcesO2noXvwezpJaWphvZdCwooarIA';

/* ---------------- helpers ---------------- */
function is_date($s){ return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s); }

function json_fail($msg,$code=400,$extra = []) {
  http_response_code($code);
  echo json_encode(array_merge(
    [
      'success' => false,
      'error'   => $msg,
      'message' => $msg
    ],
    $extra
  ));
  exit;
}

/* ---------------- read POST ---------------- */
$checkin        = $_POST['checkin']        ?? '';
$checkout       = $_POST['checkout']       ?? '';
$email          = $_POST['email']          ?? '';
$downPaymentPct = isset($_POST['down_payment']) ? (float)$_POST['down_payment'] : 1.0;  // 0.5 / 0.75 / 1.0
$roomLabel      = $_POST['room_type']      ?? ''; // human-friendly package/room name
$guests         = isset($_POST['guests'])  ? (int)$_POST['guests'] : 1;
$pkgCode        = $_POST['package_code']   ?? null; // stable code to price on server

/* ---------------- validate ---------------- */
if (!is_date($checkin) || !is_date($checkout)) json_fail('Invalid dates.');
if ($checkout <= $checkin)                    json_fail('Check-out must be after check-in.');
if (!$email)                                  json_fail('Missing email.');
if (!$roomLabel && !$pkgCode)                 json_fail('Missing package/room selection.');

/* ---------------- 2D1N package pricing map ---------------- */
$packages = [ 'PKG_2_VILLA_AMORE_SERENITY'         => 1, 'PKG_2_KUBO_PAYAPA_SULYAP'           => 1, 'PKG_2_KUBO_PAYAPA_HIRAYA'           => 1, 'PKG_2_KUBO_SULYAP_HIRAYA'           => 1, 'PKG_3_KUBO_ALL'                     => 1, 'PKG_SERENITY_PLUS_PAYAPA_OR_SULYAP' => 1, 'PKG_SERENITY_PLUS_HIRAYA'           => 1, 'PKG_2_VILLA_PLUS_PAYAPA_OR_SULYAP'  => 1, 'PKG_2_VILLA_2_KUBO_PAYAPA_SULYAP'   => 1, 'PKG_SERENITY_HIRAYA_PAYAPA'         => 1, 'PKG_SERENITY_HIRAYA_SULYAP'         => 1, 'PKG_2_VILLA_3_KUBO'                 => 1, ];

/* ---------------- compute full price ---------------- */
$ci_ts  = strtotime($checkin);
$co_ts  = strtotime($checkout);
$nights = max(1, (int)round(($co_ts - $ci_ts) / 86400));

if ($pkgCode && isset($packages[$pkgCode])) {
  // 2D1N package pricing (fixed)
  $fullPrice = (float)$packages[$pkgCode];
  $nights    = 1; // enforce 2D1N
  if (empty($roomLabel)) {
    $roomLabel = $pkgCode;
  }
} else {
  // Fallback legacy per-night rates
  switch ($roomLabel) {
    case 'Villa Amore':    $rate =  8000.00; break;
    case 'Villa Serenity': $rate = 10000.00; break;
    case 'Hiraya':         $rate = 12000.00; break;
    default:               $rate =  8000.00; break;
  }
  $fullPrice = $rate * $nights;
}

$amountNow = number_format($fullPrice * $downPaymentPct, 2, '.', ''); // amount to charge now

/* ---------------- availability check (PRIVATE RESORT) ---------------- */
try {
  $q = $pdo->prepare("
    SELECT id FROM bookings
    WHERE status IN ('approved','pending')
      AND NOT (check_out <= :ci OR check_in >= :co)
    LIMIT 1
  ");
  $q->execute([':ci' => $checkin, ':co' => $checkout]);
  if ($q->fetch()) {
    json_fail('Those dates overlap an existing booking.', 409);
  }
} catch (Exception $e) {
  json_fail('Server error checking availability.', 500, ['detail'=>$e->getMessage()]);
}

/* ---------------- get PayPal LIVE access token ---------------- */
$ch = curl_init("https://api-m.paypal.com/v1/oauth2/token");
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => "grant_type=client_credentials",
  CURLOPT_USERPWD        => "$clientId:$secret",
  CURLOPT_HTTPHEADER     => [
    "Accept: application/json",
    "Accept-Language: en_US"
  ],
]);
$resp = curl_exec($ch);
$curlErr = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($resp === false) {
  json_fail('Auth to PayPal (LIVE) failed: cURL error '.$curlErr, 500);
}
$tokObj = json_decode($resp, true);
if (empty($tokObj['access_token'])) {
  json_fail('Auth to PayPal (LIVE) failed.', 500, [
    'paypal_http_code' => $httpCode,
    'paypal_response'  => $resp
  ]);
}
$token = $tokObj['access_token'];

/* ---------------- build PayPal LIVE order ---------------- */
/*
  IMPORTANT:
  For real deployment, set this to your HTTPS domain.
*/
$baseUrl   = "http://localhost/LacalaProject";

$returnUrl = $baseUrl . "/php/paypal_success.php"
           . "?checkin="       . urlencode($checkin)
           . "&checkout="      . urlencode($checkout)
           . "&down_payment="  . urlencode($downPaymentPct)
           . "&room_type="     . urlencode($roomLabel)
           . "&package_code="  . urlencode($pkgCode ?? '');
$cancelUrl = $baseUrl . "/Unisan2.html";

$orderData = [
  'intent' => 'CAPTURE',
  'purchase_units' => [[
    'amount' => [
      'currency_code' => 'PHP',
      'value'         => $amountNow
    ],
    'description' => "Reservation {$roomLabel}, {$nights} night(s), down payment " . (int)round($downPaymentPct*100) . "%"
  ]],
  'application_context' => [
    'return_url' => $returnUrl,
    'cancel_url' => $cancelUrl
  ]
];

$ch = curl_init("https://api-m.paypal.com/v2/checkout/orders");
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => json_encode($orderData),
  CURLOPT_HTTPHEADER     => [
    "Content-Type: application/json",
    "Authorization: Bearer $token"
  ]
]);
$resp = curl_exec($ch);
$curlErr = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($resp === false) {
  json_fail('Could not create PayPal order (LIVE): cURL error '.$curlErr, 500);
}

$order = json_decode($resp, true);

/* ---- better error message if PayPal doesn't return an order id ---- */
if (empty($order['id'])) {
    $paypalName   = $order['name']   ?? 'UNKNOWN_PAYPAL_ERROR';
    $paypalIssue  = '';
    $paypalMsgTxt = '';

    if (!empty($order['details'][0]['issue'])) {
        $paypalIssue = $order['details'][0]['issue'];
    }
    if (!empty($order['details'][0]['description'])) {
        $paypalMsgTxt = $order['details'][0]['description'];
    } elseif (!empty($order['message'])) {
        $paypalMsgTxt = $order['message'];
    }

    $summary = "PayPal error: {$paypalName}";
    if ($paypalIssue)  $summary .= " ({$paypalIssue})";
    if ($paypalMsgTxt) $summary .= " — {$paypalMsgTxt}";

    json_fail($summary, 500, [
        'paypal_http_code' => $httpCode,
        'paypal_response'  => $resp
    ]);
}

$orderId = $order['id'];

/* ---------------- upsert a local pending booking (hold) ---------------- */
try {
  // Try to find an existing pending row for the same user + range
  $sel = $pdo->prepare("
    SELECT id FROM bookings
    WHERE user_email = :email AND check_in = :ci AND check_out = :co
    LIMIT 1
  ");
  $sel->execute([':email'=>$email, ':ci'=>$checkin, ':co'=>$checkout]);
  $row = $sel->fetch(PDO::FETCH_ASSOC);

  if ($row) {
    $upd = $pdo->prepare("
      UPDATE bookings
         SET room_type       = :room,
             guests          = :guests,
             down_payment    = :downp,
             payment_method  = 'paypal',
             status          = 'pending',
             payment_status  = 'pending',
             amount_paid     = 0,
             paypal_order_id = :oid
       WHERE id = :id
    ");
    $upd->execute([
      ':room'   => $roomLabel,
      ':guests' => $guests,
      ':downp'  => $downPaymentPct,
      ':oid'    => $orderId,
      ':id'     => $row['id']
    ]);
  } else {
    $ins = $pdo->prepare("
      INSERT INTO bookings
        (user_email, room_type, guests, down_payment, payment_method,
         amount_paid, payment_status, status, check_in, check_out, created_at, paypal_order_id)
      VALUES
        (:email, :room, :guests, :downp, 'paypal',
         0, 'pending', 'pending', :ci, :co, NOW(), :oid)
    ");
    $ins->execute([
      ':email'  => $email,
      ':room'   => $roomLabel,
      ':guests' => $guests,
      ':downp'  => $downPaymentPct,
      ':ci'     => $checkin,
      ':co'     => $checkout,
      ':oid'    => $orderId
    ]);
  }
} catch (Exception $e) {
  // Optionally log $e->getMessage()
}

/* ---------------- return approval link ---------------- */
if (!empty($order['links'])) {
  foreach ($order['links'] as $link) {
    if (!empty($link['rel']) && $link['rel'] === 'approve') {
      echo json_encode([
        'success'      => true,
        'redirect_url' => $link['href'],
        'paypal_id'    => $orderId
      ]);
      exit;
    }
  }
}

json_fail('No approval link returned by PayPal (LIVE).', 500, [
  'paypal_http_code' => $httpCode,
  'paypal_response'  => $resp
]);
