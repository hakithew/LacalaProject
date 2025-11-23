<?php
// PHP/admin_dashboard.php — range-based dashboard (uses check_in/check_out)
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
  header('Location: /index.html');
  exit;
}

require __DIR__ . '/db.php';
header('Content-Type: text/html; charset=UTF-8');

// Optional filters via GET: ?status=approved&payment=paid&from=2025-09-01&to=2025-09-30
$status   = isset($_GET['status'])  && $_GET['status']  !== '' ? $_GET['status']  : null;
$payment  = isset($_GET['payment']) && $_GET['payment'] !== '' ? $_GET['payment'] : null;
$from     = isset($_GET['from'])    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : null;
$to       = isset($_GET['to'])      && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'])   ? $_GET['to']   : null;

$where = [];
$args  = [];

if ($status) { $where[] = 'b.status = :status'; $args[':status'] = $status; }
if ($payment){ $where[] = 'b.payment_status = :payment'; $args[':payment'] = $payment; }
// Show bookings that TOUCH a window [from, to) using range logic
if ($from && $to) {
  $where[] = 'NOT (b.check_out <= :from OR b.check_in >= :to)';
  $args[':from'] = $from;
  $args[':to']   = $to;
} elseif ($from) {
  $where[] = 'b.check_out > :from';
  $args[':from'] = $from;
} elseif ($to) {
  $where[] = 'b.check_in < :to';
  $args[':to'] = $to;
}

$sql = "
  SELECT
      b.id,
      b.user_email,
      b.room_type,
      b.guests,
      b.down_payment,
      b.payment_method,
      b.amount_paid,
      b.payment_status,
      b.status,
      b.check_in,
      b.check_out,
      b.paypal_order_id,
      b.created_at
  FROM bookings b
  " . (count($where) ? "WHERE " . implode(" AND ", $where) : "") . "
  ORDER BY b.check_in DESC, b.id DESC
";

try {
  $stmt = $pdo->prepare($sql);
  $stmt->execute($args);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  die("<p style='color:red'>DB error: ".htmlspecialchars($e->getMessage())."</p>");
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Admin Dashboard — Bookings</title>
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif; padding: 16px; color:#111827; }
    h1 { margin: 0 0 12px; }
    form.filters { display:flex; gap:8px; align-items:end; margin: 10px 0 16px; flex-wrap: wrap; }
    label { display:flex; flex-direction:column; font-size:.9rem; color:#374151; }
    input, select { padding:6px 8px; border:1px solid #d1d5db; border-radius:4px; }
    button { padding:7px 12px; border:0; background:#0ea5e9; color:#fff; border-radius:4px; cursor:pointer; }
    table { width:100%; border-collapse: collapse; }
    th, td { padding:8px 10px; border-bottom:1px solid #e5e7eb; text-align:left; vertical-align:top; }
    th { background:#f9fafb; font-weight:600; font-size:.92rem; }
    .pill { padding:2px 8px; border-radius:999px; font-size:.8rem; }
    .ok { background:#dcfce7; color:#166534; }
    .warn { background:#fef9c3; color:#854d0e; }
    .bad { background:#fee2e2; color:#991b1b; }
    .muted { color:#6b7280; font-size:.9rem; }
  </style>
</head>
<body>
  <h1>Bookings</h1>

  <form class="filters" method="get">
    <label>Status
      <select name="status">
        <option value="">Any</option>
        <option value="approved" <?= $status==='approved'?'selected':''; ?>>approved</option>
        <option value="pending"  <?= $status==='pending' ?'selected':''; ?>>pending</option>
        <option value="cancelled"<?= $status==='cancelled'?'selected':''; ?>>cancelled</option>
      </select>
    </label>

    <label>Payment
      <select name="payment">
        <option value="">Any</option>
        <option value="paid"            <?= $payment==='paid'?'selected':''; ?>>paid</option>
        <option value="partially_paid"  <?= $payment==='partially_paid'?'selected':''; ?>>partially_paid</option>
        <option value="pending"         <?= $payment==='pending'?'selected':''; ?>>pending</option>
      </select>
    </label>

    <label>From
      <input type="date" name="from" value="<?= htmlspecialchars($from ?? '') ?>">
    </label>
    <label>To
      <input type="date" name="to" value="<?= htmlspecialchars($to ?? '') ?>">
    </label>

    <button type="submit">Apply</button>
    <a class="muted" href="?">Clear</a>
  </form>

  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Guest Email</th>
        <th>Package / Room</th>
        <th>Guests</th>
        <th>Check-in</th>
        <th>Check-out</th>
        <th>Status</th>
        <th>Payment</th>
        <th>Method</th>
        <th>Down</th>
        <th>PP Order</th>
        <th>Created</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="12" class="muted">No bookings found.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td><?= htmlspecialchars($r['user_email']) ?></td>
          <td><?= htmlspecialchars($r['room_type']) ?></td>
          <td><?= (int)$r['guests'] ?></td>
          <td><?= htmlspecialchars($r['check_in']) ?></td>
          <td><?= htmlspecialchars($r['check_out']) ?></td>
          <td>
            <?php
              $s = $r['status'];
              $cls = $s==='approved' ? 'ok' : ($s==='pending' ? 'warn' : 'bad');
            ?>
            <span class="pill <?= $cls ?>"><?= htmlspecialchars($s) ?></span>
          </td>
          <td>
            <?php
              $ps = $r['payment_status'] ?? '';
              $cls = $ps==='paid' ? 'ok' : ($ps==='partially_paid' ? 'warn' : 'bad');
            ?>
            <span class="pill <?= $cls ?>"><?= htmlspecialchars($ps ?: 'pending') ?></span>
          </td>
          <td><?= htmlspecialchars($r['payment_method'] ?? '') ?></td>
          <td><?= htmlspecialchars((string)$r['down_payment']) ?></td>
          <td class="muted"><?= htmlspecialchars($r['paypal_order_id'] ?? '') ?></td>
          <td class="muted"><?= htmlspecialchars($r['created_at']) ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</body>
</html>
