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

$name = trim($body["name"] ?? "");
$email = strtolower(trim($body["email"] ?? ""));
$password = (string)($body["password"] ?? "");
$role = strtolower(trim($body["role"] ?? "mechanic"));
$status = strtolower(trim($body["status"] ?? "active"));

if ($name === "" || $email === "" || $password === "") {
  jsonResponse(["ok"=>false,"message"=>"name, email, password are required"], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  jsonResponse(["ok"=>false,"message"=>"Invalid email"], 400);
}
if (!in_array($role, ["admin","manager","mechanic"], true)) {
  jsonResponse(["ok"=>false,"message"=>"Invalid role"], 400);
}
if (!in_array($status, ["active","inactive"], true)) {
  jsonResponse(["ok"=>false,"message"=>"Invalid status"], 400);
}

$exists = $pdo->prepare("SELECT id FROM users WHERE email=:e LIMIT 1");
$exists->execute([":e"=>$email]);
if ($exists->fetch()) jsonResponse(["ok"=>false,"message"=>"Email already exists"], 409);

$hash = password_hash($password, PASSWORD_BCRYPT);

$ins = $pdo->prepare("
  INSERT INTO users (name,email,password_hash,role,status)
  VALUES (:n,:e,:p,:r,:s)
");
$ins->execute([":n"=>$name,":e"=>$email,":p"=>$hash,":r"=>$role,":s"=>$status]);

$id = (int)$pdo->lastInsertId();

logAudit($pdo, (int)$user["id"], "CREATE_USER", "users", $id, null, [
  "name"=>$name,"email"=>$email,"role"=>$role,"status"=>$status
]);

jsonResponse(["ok"=>true,"message"=>"User created","id"=>$id], 201);