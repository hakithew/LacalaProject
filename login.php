<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');

// Secure cookie flags
$isHttps = (
  (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
  (($_SERVER['SERVER_PORT'] ?? '') == '443')
);
session_set_cookie_params([
  'lifetime' => 0,
  'path'     => '/',
  'secure'   => $isHttps,
  'httponly' => true,
  'samesite' => 'Lax',
]);

session_start();
require __DIR__ . '/db.php';

$response = ['success' => false, 'message' => ''];

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        throw new RuntimeException('Invalid request method');
    }

    $email    = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Valid email is required');
    }
    if ($password === '') {
        throw new RuntimeException('Password is required');
    }

    // Detect which column exists: password_hash or password
    $colCheck = $pdo->prepare("
        SELECT COUNT(*) 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME   = 'users'
          AND COLUMN_NAME  = 'password_hash'
    ");
    $colCheck->execute();
    $hasPasswordHash = (int)$colCheck->fetchColumn() > 0;

    $pwdColumn = $hasPasswordHash ? 'password_hash' : 'password';

    // Fetch the user
    $sql = "
        SELECT id, email, full_name, role, is_verified, {$pwdColumn} AS pwd
        FROM users
        WHERE email = ?
        LIMIT 1
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        throw new RuntimeException('Invalid email or password.');
    }
    if (isset($user['is_verified']) && (int)$user['is_verified'] !== 1) {
        throw new RuntimeException('Please verify your email first. Check your inbox for the verification code.');
    }

    $stored = (string)($user['pwd'] ?? '');
    $looksHashed = str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2');
    $valid = false;

    if ($looksHashed) {
        $valid = password_verify($password, $stored);
        if ($valid && password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE users SET {$pwdColumn} = ? WHERE id = ?");
            $upd->execute([$newHash, (int)$user['id']]);
        }
    } else {
        // Plain-text legacy
        if (hash_equals($stored, $password)) {
            $valid = true;
            // Upgrade to hash in the same column
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE users SET {$pwdColumn} = ? WHERE id = ?");
            $upd->execute([$newHash, (int)$user['id']]);
        }
    }

    if (!$valid) {
        throw new RuntimeException('Invalid email or password.');
    }

    // Normalize role string
    $role = strtolower(trim((string)($user['role'] ?? 'user')));
    if ($role === '') $role = 'user';

    // Harden session
    session_regenerate_id(true);

    // Session values
    $_SESSION['user_id']    = (int)$user['id'];
    $_SESSION['user_email'] = (string)$user['email'];
    $_SESSION['user_name']  = (string)($user['full_name'] ?? '');
    $_SESSION['role']       = $role;
    $_SESSION['logged_in']  = true;

    // JSON for client
    $response['success']  = true;
    $response['message']  = 'Login successful!';
    $response['username'] = $user['full_name'] ?: $user['email'];
    $response['role']     = $role;
    $response['email']    = $user['email'];   // <-- used by frontend for PayPal/email

    // Redirect mapping:
    // Admin -> PHP/admin_dashboard.php
    // User  -> Unisan2.html (customer dashboard)
    $response['redirect'] = ($role === 'admin')
        ? 'PHP/admin_dashboard.php'
        : 'Unisan2.html';

    http_response_code(200);

} catch (Throwable $e) {
    if (http_response_code() === 200) {
        http_response_code(400);
    }
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
exit;
