<?php
require_once __DIR__ . "/../helpers/response.php";

function makeToken(): string {
  return bin2hex(random_bytes(32));
}

function tokenHash(string $token): string {
  return hash('sha256', $token);
}

function getAuthorizationHeader(): ?string {
  if (isset($_SERVER['Authorization'])) return trim($_SERVER["Authorization"]);
  if (isset($_SERVER['HTTP_AUTHORIZATION'])) return trim($_SERVER["HTTP_AUTHORIZATION"]);

  if (function_exists('apache_request_headers')) {
    $headers = apache_request_headers();
    foreach ($headers as $k => $v) {
      if (strtolower($k) === 'authorization') return trim($v);
    }
  }
  return null;
}

function requireAuth(PDO $pdo): array {
  $authHeader = getAuthorizationHeader();

  if (!$authHeader || !preg_match('/Bearer\s+(\S+)/', $authHeader, $m)) {
    jsonResponse(["ok" => false, "message" => "Missing Authorization Bearer token"], 401);
  }

  $token = $m[1];
  $hash = tokenHash($token);

  $stmt = $pdo->prepare("
    SELECT s.user_id, s.expires_at, u.id, u.name, u.email, u.role, u.status
    FROM sessions s
    JOIN users u ON u.id = s.user_id
    WHERE s.token_hash = :h
    LIMIT 1
  ");
  $stmt->execute([":h" => $hash]);
  $row = $stmt->fetch();

  if (!$row) jsonResponse(["ok" => false, "message" => "Invalid token"], 401);
  if ($row["status"] !== "active") jsonResponse(["ok" => false, "message" => "User inactive"], 403);
  if (strtotime($row["expires_at"]) < time()) jsonResponse(["ok" => false, "message" => "Token expired"], 401);

  return [
    "id" => (int)$row["id"],
    "name" => $row["name"],
    "email" => $row["email"],
    "role" => $row["role"],
  ];
}