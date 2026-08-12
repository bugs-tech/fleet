<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$data = json_decode(file_get_contents("php://input"), true) ?? [];

$maintenanceLogId = (int)($data["maintenance_log_id"] ?? 0);
$eventType = trim($data["event_type"] ?? "");
$note = trim($data["note"] ?? "");

if ($maintenanceLogId <= 0) jsonResponse(["ok"=>false,"message"=>"maintenance_log_id required"], 400);
if ($eventType === "") jsonResponse(["ok"=>false,"message"=>"event_type required"], 400);

$check = $pdo->prepare("SELECT id FROM maintenance_logs WHERE id = :id LIMIT 1");
$check->execute([":id" => $maintenanceLogId]);
if (!$check->fetch()) {
  jsonResponse(["ok"=>false,"message"=>"Maintenance job not found"], 404);
}

$stmt = $pdo->prepare("
  INSERT INTO maintenance_timeline (maintenance_log_id, event_type, note, created_by, created_at)
  VALUES (:maintenance_log_id, :event_type, :note, :created_by, NOW())
");
$stmt->execute([
  ":maintenance_log_id" => $maintenanceLogId,
  ":event_type" => $eventType,
  ":note" => $note !== "" ? $note : null,
  ":created_by" => (int)$user["id"],
]);

jsonResponse([
  "ok" => true,
  "message" => "Timeline event added",
  "id" => (int)$pdo->lastInsertId()
]);