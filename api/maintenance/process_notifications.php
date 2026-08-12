<?php
require_once "../config/db.php";

echo "<pre>";

$rows = $pdo->query("
  SELECT * FROM notifications
  WHERE status='pending' AND channel='whatsapp'
  LIMIT 10
")->fetchAll();

echo "Found rows: " . count($rows) . "\n\n";

if (!$rows) {
  echo "❌ No pending notifications\n";
  exit;
}

foreach ($rows as $n) {
  echo "➡️ Sending ID {$n['id']} to {$n['phone']}...\n";

  $payload = json_encode([
    "to" => $n["phone"],
    "message" => $n["message"]
  ]);

  // ✅ USE CURL (more reliable than file_get_contents)
  $ch = curl_init("http://localhost:3001/notify");

  curl_setopt($ch, CURLOPT_POST, true);
  curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json"
  ]);

  $res = curl_exec($ch);

  if (curl_errno($ch)) {
    echo "❌ CURL ERROR: " . curl_error($ch) . "\n";

    $pdo->prepare("UPDATE notifications SET status='failed' WHERE id=?")
        ->execute([$n["id"]]);

  } else {
    echo "✅ Response: $res\n";

    $pdo->prepare("UPDATE notifications SET status='sent', sent_at=NOW() WHERE id=?")
        ->execute([$n["id"]]);
  }

  curl_close($ch);

  echo "------------------------\n";
}