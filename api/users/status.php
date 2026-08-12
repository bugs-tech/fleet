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
$status = strtolower(trim($body["status"] ?? ""));

if ($id <= 0) jsonResponse(["ok"=>false,"message"=>"id required"], 400);
if (!in_array($status, ["active","inactive"], true)) jsonResponse(["ok"=>false,"message"=>"status must be active/inactive"], 400);

$stmt = $pdo->prepare("SELECT id, name, email, role, status FROM users WHERE id=:id LIMIT 1");
$stmt->execute([":id"=>$id]);
$old = $stmt->fetch();
if (!$old) jsonResponse(["ok"=>false,"message"=>"User not found"], 404);

// prevent deactivating yourself
if ((int)$old["id"] === (int)$user["id"] && $status === "inactive") {
  jsonResponse(["ok"=>false,"message"=>"You cannot deactivate yourself"], 409);
}

$pdo->prepare("UPDATE users SET status=:s WHERE id=:id")->execute([":s"=>$status,":id"=>$id]);

logAudit($pdo, (int)$user["id"], "UPDATE_USER_STATUS", "users", $id, $old, ["status"=>$status]);

jsonResponse(["ok"=>true,"message"=>"Status updated"]);