<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";

$raw = file_get_contents("php://input");
$body = json_decode($raw, true);

$email = trim($body["email"] ?? "");
$password = $body["password"] ?? "";

if (!$email || !$password) {
  jsonResponse(["ok" => false, "message" => "Email and password are required"], 400);
}

$stmt = $pdo->prepare("SELECT id, name, email, password_hash, role, status FROM users WHERE email = :e LIMIT 1");
$stmt->execute([":e" => $email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user["password_hash"])) {
  // audit failed login without user_id
  logAudit($pdo, null, "LOGIN_FAILED", "users", 0, null, ["email" => $email]);
  jsonResponse(["ok" => false, "message" => "Invalid credentials"], 401);
}

if ($user["status"] !== "active") {
  jsonResponse(["ok" => false, "message" => "User inactive"], 403);
}

// Create session token (store hash)
$token = makeToken();
$hash = tokenHash($token);
$expires = date("Y-m-d H:i:s", time() + (7 * 24 * 60 * 60)); // 7 days

$ins = $pdo->prepare("INSERT INTO sessions (user_id, token_hash, expires_at) VALUES (:u, :h, :x)");
$ins->execute([":u" => $user["id"], ":h" => $hash, ":x" => $expires]);

// update last login
$pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE id = :id")->execute([":id" => $user["id"]]);

// audit login success
logAudit($pdo, (int)$user["id"], "LOGIN_SUCCESS", "users", (int)$user["id"], null, ["role" => $user["role"]]);

jsonResponse([
  "ok" => true,
  "token" => $token,
  "user" => [
    "id" => (int)$user["id"],
    "name" => $user["name"],
    "email" => $user["email"],
    "role" => $user["role"],
  ],
]);