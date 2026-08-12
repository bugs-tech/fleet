<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$body = json_decode(file_get_contents("php://input"), true);

$id = (int)($body["maintenance_log_id"] ?? 0);
$expected = isset($body["expected_repair_minutes"]) ? (int)$body["expected_repair_minutes"] : null;
$reason = trim($body["delay_reason"] ?? "");

if ($id <= 0) jsonResponse(["ok"=>false,"message"=>"maintenance_log_id required"], 400);
if ($expected !== null && $expected < 0) jsonResponse(["ok"=>false,"message"=>"expected_repair_minutes invalid"], 400);

$stmt = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id=:id LIMIT 1");
$stmt->execute([":id"=>$id]);
$old = $stmt->fetch();
if (!$old) jsonResponse(["ok"=>false,"message"=>"Maintenance log not found"], 404);

$pdo->prepare("
  UPDATE maintenance_logs
  SET expected_repair_minutes = :exp,
      delay_reason = :reason
  WHERE id=:id
")->execute([
  ":exp" => $expected,
  ":reason" => ($reason !== "" ? $reason : null),
  ":id" => $id
]);

logAudit($pdo, (int)$user["id"], "UPDATE_SLA", "maintenance_logs", $id, $old, [
  "expected_repair_minutes"=>$expected,
  "delay_reason"=>($reason !== "" ? $reason : null),
]);

jsonResponse(["ok"=>true,"message"=>"SLA updated"]);