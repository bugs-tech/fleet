<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$body = json_decode(file_get_contents("php://input"), true);

$id = (int)($body["maintenance_log_id"] ?? 0);
$reason = trim($body["delay_reason"] ?? "");
$note = trim($body["note"] ?? "");

if ($id <= 0) {
  jsonResponse(["ok"=>false,"message"=>"maintenance_log_id required"],400);
}

$stmt = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id=:id LIMIT 1");
$stmt->execute([":id"=>$id]);
$log = $stmt->fetch();

if (!$log) {
  jsonResponse(["ok"=>false,"message"=>"Maintenance log not found"],404);
}

$pdo->prepare("
  UPDATE maintenance_logs
  SET delay_reason=:r
  WHERE id=:id
")->execute([
  ":r"=>$reason,
  ":id"=>$id
]);

// timeline
$timeline = $pdo->prepare("
INSERT INTO maintenance_timeline
(maintenance_log_id,event_type,note,created_by,created_at)
VALUES(:id,'DELAY_REPORTED',:note,:u,NOW())
");

$timeline->execute([
  ":id"=>$id,
  ":note"=>$reason . ($note ? " - ".$note : ""),
  ":u"=>$user["id"]
]);

logAudit($pdo,$user["id"],"REPAIR_DELAY","maintenance_logs",$id,null,[
  "delay_reason"=>$reason
]);

jsonResponse(["ok"=>true,"message"=>"Delay recorded"]);