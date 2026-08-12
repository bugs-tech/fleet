<?php
$env = require __DIR__ . "/env.php";

try {
  $dsn = "mysql:host={$env['DB_HOST']};dbname={$env['DB_NAME']};charset=utf8mb4";
  $pdo = new PDO($dsn, $env["DB_USER"], $env["DB_PASS"], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (Throwable $e) {
  http_response_code(500);
  header("Content-Type: application/json; charset=utf-8");
  echo json_encode(["ok" => false, "message" => "Database connection failed", "error" => $e->getMessage()]);
  exit;
}