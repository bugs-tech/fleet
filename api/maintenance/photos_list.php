<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$maintenance_log_id = (int)($_GET["maintenance_log_id"] ?? 0);
if ($maintenance_log_id <= 0) jsonResponse(["ok"=>false,"message"=>"maintenance_log_id required"], 400);

$stmt = $pdo->prepare("
  SELECT id, maintenance_log_id, file_path, caption, uploaded_by, created_at
  FROM maintenance_photos
  WHERE maintenance_log_id = :id
  ORDER BY id DESC
");
$stmt->execute([":id"=>$maintenance_log_id]);

jsonResponse(["ok"=>true, "data"=>$stmt->fetchAll()]);