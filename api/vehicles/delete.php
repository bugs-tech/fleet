<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin"]);

$body = json_decode(file_get_contents("php://input"), true);
$id = (int)($body["id"] ?? 0);
if ($id <= 0) jsonResponse(["ok" => false, "message" => "id is required"], 400);

$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id AND is_deleted = 0 LIMIT 1");
$stmt->execute([":id" => $id]);
$old = $stmt->fetch();

if (!$old) jsonResponse(["ok" => false, "message" => "Vehicle not found"], 404);

// Optional safety: prevent delete if vehicle has active maintenance
$check = $pdo->prepare("
  SELECT id FROM maintenance_logs
  WHERE vehicle_id = :v AND status IN ('pending','in_progress')
  LIMIT 1
");
$check->execute([":v" => $id]);
if ($check->fetch()) {
  jsonResponse(["ok" => false, "message" => "Cannot delete: vehicle has an active repair"], 409);
}

$pdo->prepare("UPDATE vehicles SET is_deleted = 1 WHERE id = :id")->execute([":id" => $id]);

logAudit($pdo, (int)$user["id"], "DELETE_VEHICLE", "vehicles", $id, $old, ["is_deleted" => 1]);

jsonResponse(["ok" => true, "message" => "Vehicle deleted (soft)"]);