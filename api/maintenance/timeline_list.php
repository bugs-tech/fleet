<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$maintenanceLogId = (int)($_GET["maintenance_log_id"] ?? 0);
if ($maintenanceLogId <= 0) jsonResponse(["ok"=>false,"message"=>"maintenance_log_id required"], 400);

$stmt = $pdo->prepare("
  SELECT
    t.id,
    t.maintenance_log_id,
    t.event_type,
    t.note,
    t.created_by,
    t.created_at,
    u.name AS created_by_name,
    u.role AS created_by_role
  FROM maintenance_timeline t
  LEFT JOIN users u ON u.id = t.created_by
  WHERE t.maintenance_log_id = :id
  ORDER BY t.created_at ASC, t.id ASC
");
$stmt->execute([":id" => $maintenanceLogId]);

jsonResponse([
  "ok" => true,
  "data" => $stmt->fetchAll()
]);