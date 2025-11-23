<?php
require 'db.php';
header('Content-Type: application/json');

$stmt = $pdo->prepare("
  SELECT check_in, check_out
  FROM bookings
  WHERE status = 'approved'
    AND payment_status IN ('paid','partially_paid')
");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$out = [];
foreach ($rows as $r) {
  $ci = new DateTime($r['check_in']);
  $co = new DateTime($r['check_out']); // exclusive
  for ($d = clone $ci; $d < $co; $d->modify('+1 day')) {
    $out[] = $d->format('Y-m-d');
  }
}
echo json_encode($out);
