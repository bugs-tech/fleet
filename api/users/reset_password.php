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
$newPass = (string)($body["new_password"] ?? "");

if ($id <= 0 || $newPass === "") jsonResponse(["ok"=>false,"message"=>"id and new_password required"], 400);

$hash = password_hash($newPass, PASSWORD_BCRYPT);

$stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE id=:id LIMIT 1");
$stmt->execute([":id"=>$id]);
$old = $stmt->fetch();
if (!$old) jsonResponse(["ok"=>false,"message"=>"User not found"], 404);

$pdo->prepare("UPDATE users SET password_hash=:p WHERE id=:id")->execute([":p"=>$hash,":id"=>$id]);

logAudit($pdo, (int)$user["id"], "RESET_PASSWORD", "users", $id, $old, ["reset"=>true]);

jsonResponse(["ok"=>true,"message"=>"Password reset"]);