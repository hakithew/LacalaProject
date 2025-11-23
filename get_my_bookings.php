<?php
// PHP/get_my_bookings.php
// Returns the current user's bookings. Accepts ?email= or ?name=
// Falls back to session/cookie, and also supports when bookings.user_email stores a NAME.

header('Content-Type: application/json');
session_start();

require __DIR__ . '/db.php';  // adjust if db.php is elsewhere

// --- read inputs / fallbacks ---
$paramEmail = isset($_GET['email']) ? trim($_GET['email']) : '';
$paramName  = isset($_GET['name'])  ? trim($_GET['name'])  : '';

$keyEmail = '';
if ($paramEmail !== '') {
  $keyEmail = strtolower($paramEmail);
} elseif (!empty($_SESSION['email'])) {
  $keyEmail = strtolower($_SESSION['email']);
} elseif (!empty($_COOKIE['email'])) {
  $keyEmail = strtolower($_COOKIE['email']);
}

// If only a name is available, try to resolve an email from users table
if ($keyEmail === '' && $paramName !== '') {
  try {
    $stmt = $pdo->prepare("SELECT email FROM users WHERE LOWER(full_name)=LOWER(:n) ORDER BY id DESC LIMIT 1");
    $stmt->execute([':n' => $paramName]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $keyEmail = strtolower($row['email']);
    }
  } catch (Throwable $e) {
    // ignore; we'll still try by name below
  }
}

try {
  $rows = [];

  if ($keyEmail !== '') {
    // Match either exact email, OR a name stored in bookings.user_email,
    // OR the local-part of the email (before @) if you saved just that.
    $stmt = $pdo->prepare("
      SELECT id, room_type, status, payment_status, check_in, check_out
      FROM bookings
      WHERE status IN ('approved','pending')
        AND (
              LOWER(user_email) = :k
           OR LOWER(user_email) = LOWER(SUBSTRING_INDEX(:k,'@',1))
          )
      ORDER BY check_in DESC
    ");
    $stmt->execute([':k' => $keyEmail]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  // If no matches yet but a name was provided, try by name directly
  if (!$rows && $paramName !== '') {
    $stmt = $pdo->prepare("
      SELECT id, room_type, status, payment_status, check_in, check_out
      FROM bookings
      WHERE status IN ('approved','pending')
        AND LOWER(user_email) = LOWER(:n)
      ORDER BY check_in DESC
    ");
    $stmt->execute([':n' => $paramName]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  // (Optional) last-resort for local testing: return latest 10 so you can see data
  // Remove this block if you only want per-user data.
  if (!$rows && $keyEmail === '' && $paramName === '') {
    $stmt = $pdo->query("
      SELECT id, room_type, guests, down_payment, payment_method, amount_paid, status, payment_status, check_in, check_out
      FROM bookings
      WHERE status IN ('approved','pending')
      ORDER BY check_in DESC
      LIMIT 10
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  echo json_encode(['bookings' => $rows], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['bookings' => [], 'error' => 'db', 'message' => $e->getMessage()]);
}
