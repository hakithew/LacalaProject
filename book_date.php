<?php
// php/book_date.php
require 'db.php';
header('Content-Type: application/json');
session_start();

/**
 * Expect POST fields (already coming from your form):
 *  - checkin (YYYY-MM-DD)
 *  - checkout (YYYY-MM-DD)
 *  - room_type
 *  - guests
 *  - down_payment
 *  - payment_method
 *  - email  (you already append this from sessionStorage)
 */

function valid_date($s) {
  return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s);
}

$checkin  = $_POST['checkin']  ?? '';
$checkout = $_POST['checkout'] ?? '';
$room     = $_POST['room_type'] ?? 'Villa Amore';
$guests   = isset($_POST['guests']) ? (int)$_POST['guests'] : 1;
$down     = isset($_POST['down_payment']) ? (float)$_POST['down_payment'] : 0.5;
$method   = $_POST['payment_method'] ?? null;

// prefer POST email, fallback to session, then to guest
$email = $_POST['email'] ?? ($_SESSION['user_email'] ?? 'guest@example.com');

// ---- Validation ----
if (!valid_date($checkin) || !valid_date($checkout)) {
  echo json_encode(['success'=>false, 'message'=>'Invalid dates. Use YYYY-MM-DD.']);
  exit;
}

$ci = new DateTime($checkin);
$co = new DateTime($checkout);
$today = new DateTime(date('Y-m-d'));

if ($ci < $today) {
  echo json_encode(['success'=>false, 'message'=>'Check-in cannot be in the past.']);
  exit;
}
if ($co <= $ci) {
  echo json_encode(['success'=>false, 'message'=>'Check-out must be after check-in.']);
  exit;
}

try {
  // Atomic overlap check + insert
  $pdo->beginTransaction();

  // If your resort is truly private (one booking blocks *everything*),
  // drop the "room_type = :room" condition below.
  $overlap = $pdo->prepare("
    SELECT id
    FROM bookings   
    WHERE status IN ('approved','pending')
      AND room_type = :room
      AND NOT (check_out <= :ci OR check_in >= :co)
    FOR UPDATE
  ");
  $overlap->execute([
    ':room' => $room,
    ':ci'   => $ci->format('Y-m-d'),
    ':co'   => $co->format('Y-m-d'),
  ]);

  if ($overlap->fetch()) {
    $pdo->rollBack();
    echo json_encode(['success'=>false, 'message'=>'Those dates overlap an existing booking.']);
    exit;
  }

  // Insert booking (checkout is stored as exclusive)
  $ins = $pdo->prepare("
    INSERT INTO bookings
      (user_email, room_type, guests, down_payment, payment_method,
       amount_paid, payment_status, status, check_in, check_out, created_at)
    VALUES
      (:email, :room, :guests, :downp, :pmethod,
       0, 'pending', 'approved', :ci, :co, NOW())
  ");
  $ins->execute([
    ':email'   => $email,
    ':room'    => $room,
    ':guests'  => $guests,
    ':downp'   => $down,
    ':pmethod' => $method,
    ':ci'      => $ci->format('Y-m-d'),
    ':co'      => $co->format('Y-m-d'),
  ]);

  $pdo->commit();

  echo json_encode([
    'success' => true,
    'message' => "Booking confirmed: {$ci->format('Y-m-d')} to {$co->format('Y-m-d')}."
  ]);
} catch (Exception $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log("book_date error: ".$e->getMessage());
  echo json_encode(['success'=>false, 'message'=>'Server error processing booking.']);
}
