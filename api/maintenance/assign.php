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
$logId = (int)($body["maintenance_log_id"] ?? 0);
$mechanicId = (int)($body["mechanic_id"] ?? 0);

if ($logId<=0 || $mechanicId<=0) jsonResponse(["ok"=>false,"message"=>"maintenance_log_id and mechanic_id required"], 400);

$logStmt = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id=:id LIMIT 1");
$logStmt->execute([":id"=>$logId]);
$old = $logStmt->fetch();
if (!$old) jsonResponse(["ok"=>false,"message"=>"Maintenance log not found"], 404);
if (!in_array($old["status"], ["pending","in_progress"], true)) {
  jsonResponse(["ok"=>false,"message"=>"Cannot assign: log is not active"], 409);
}

$mechStmt = $pdo->prepare("SELECT id, role, status FROM users WHERE id=:id LIMIT 1");
$mechStmt->execute([":id"=>$mechanicId]);
$mech = $mechStmt->fetch();
if (!$mech || $mech["role"] !== "mechanic" || $mech["status"] !== "active") {
  jsonResponse(["ok"=>false,"message"=>"Invalid mechanic"], 400);
}

$upd = $pdo->prepare("UPDATE maintenance_logs SET mechanic_id=:m WHERE id=:id");
$upd->execute([":m"=>$mechanicId, ":id"=>$logId]);

logAudit($pdo, (int)$user["id"], "ASSIGN_MECHANIC", "maintenance_logs", $logId, $old, ["mechanic_id"=>$mechanicId]);

jsonResponse(["ok"=>true,"message"=>"Mechanic assigned"]);