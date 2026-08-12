<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin", "manager", "mechanic"]);

$maintenanceLogId = (int)($_GET["maintenance_log_id"] ?? 0);

if ($maintenanceLogId <= 0) {
  jsonResponse(["ok" => false, "message" => "maintenance_log_id required"], 400);
}

$stmt = $pdo->prepare("
  SELECT
    pr.*,
    u.name AS requested_by_name,
    ru.name AS received_by_name
  FROM maintenance_parts_requests pr
  LEFT JOIN users u ON u.id = pr.requested_by
  LEFT JOIN users ru ON ru.id = pr.received_by
  WHERE pr.maintenance_log_id = :maintenance_log_id
  ORDER BY pr.id DESC
");
$stmt->execute([":maintenance_log_id" => $maintenanceLogId]);

jsonResponse([
  "ok" => true,
  "data" => $stmt->fetchAll()
]);