<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$stmt = $pdo->query("
  SELECT id, name, email, role, status, created_at, updated_at
  FROM users
  ORDER BY id DESC
");
$rows = $stmt->fetchAll();

jsonResponse(["ok"=>true, "data"=>$rows]);