<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php"; // 🔥 THIS loads $pdo
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

requireAuth($pdo); // optional but good

$stmt = $pdo->query("
  SELECT COUNT(*) AS c
  FROM maintenance_logs
  WHERE status = 'awaiting_approval'
");

$row = $stmt->fetch();

jsonResponse([
  "ok" => true,
  "count" => (int)($row["c"] ?? 0)
]);