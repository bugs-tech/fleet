<?php

function createNotification($pdo, $userId, $type, $message, $phone) {
  $stmt = $pdo->prepare("
    INSERT INTO notifications (user_id, phone, type, message, channel, status)
    VALUES (:user_id, :phone, :type, :message, 'whatsapp', 'pending')
  ");

  $stmt->execute([
    ":user_id" => $userId,
    ":phone" => $phone,
    ":type" => $type,
    ":message" => $message
  ]);
}


function notifyByRole($pdo, $role, $type, $message) {
  file_put_contents(__DIR__."/debug_notify.txt", "ROLE: $role\n", FILE_APPEND);

  $stmt = $pdo->prepare("SELECT id, phone FROM users WHERE role=? AND status='active'");
  $stmt->execute([$role]);

  $users = $stmt->fetchAll();

  file_put_contents(__DIR__."/debug_notify.txt", "FOUND USERS: ".count($users)."\n", FILE_APPEND);

  foreach ($users as $u) {
    file_put_contents(__DIR__."/debug_notify.txt", "USER: ".$u["id"]." PHONE: ".$u["phone"]."\n", FILE_APPEND);

    if (!empty($u["phone"])) {
      createNotification($pdo, $u["id"], $type, $message, $u["phone"]);
    }
  }
}