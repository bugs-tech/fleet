
<?php
// api/helpers/audit.php

require_once __DIR__ . "/response.php";

function logAudit(PDO $pdo, ?int $userId, string $action, string $entityType, int $entityId, $oldValue = null, $newValue = null): void {
  $ip = $_SERVER["REMOTE_ADDR"] ?? null;
  $ua = $_SERVER["HTTP_USER_AGENT"] ?? null;

  $stmt = $pdo->prepare("
    INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_value, new_value, ip_address, user_agent)
    VALUES (:user_id, :action, :entity_type, :entity_id, :old_value, :new_value, :ip_address, :user_agent)
  ");

  $stmt->execute([
    ":user_id" => $userId,
    ":action" => $action,
    ":entity_type" => $entityType,
    ":entity_id" => $entityId,
    ":old_value" => $oldValue ? json_encode($oldValue) : null,
    ":new_value" => $newValue ? json_encode($newValue) : null,
    ":ip_address" => $ip,
    ":user_agent" => $ua ? mb_substr($ua, 0, 255) : null,
  ]);
}