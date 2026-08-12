<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$vehicleId = (int)($_GET["vehicle_id"] ?? 0);
$status = trim($_GET["status"] ?? "");
$dueOnly = (int)($_GET["due_only"] ?? 0);

$where = [];
$params = [];

if ($vehicleId > 0) {
  $where[] = "p.vehicle_id = :vehicle_id";
  $params[":vehicle_id"] = $vehicleId;
}

if ($status !== "" && in_array($status, ["active","paused"], true)) {
  $where[] = "p.status = :status";
  $params[":status"] = $status;
}

if ($dueOnly === 1) {
  $where[] = "(
    (p.interval_type = 'days' AND p.next_due_date IS NOT NULL AND p.next_due_date <= CURDATE())
    OR
    (p.interval_type = 'km' AND p.next_due_km IS NOT NULL AND v.current_km IS NOT NULL AND v.current_km >= p.next_due_km)
  )";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$sql = "
  SELECT
    p.*,
    v.plate_number,
    v.model,
    v.vehicle_type,
    v.current_km,
    CASE
      WHEN p.interval_type = 'days' AND p.next_due_date IS NOT NULL AND p.next_due_date <= CURDATE() THEN 1
      WHEN p.interval_type = 'km' AND p.next_due_km IS NOT NULL AND v.current_km IS NOT NULL AND v.current_km >= p.next_due_km THEN 1
      ELSE 0
    END AS is_due
  FROM pm_plans p
  JOIN vehicles v ON v.id = p.vehicle_id
  $whereSql
  ORDER BY p.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

jsonResponse([
  "ok" => true,
  "data" => $stmt->fetchAll()
]);