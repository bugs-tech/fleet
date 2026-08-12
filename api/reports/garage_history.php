<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin", "manager"]);

$year  = (int)($_GET["year"] ?? date("Y"));
$month = (int)($_GET["month"] ?? date("n"));

if ($year < 2000 || $year > 2100) {
  jsonResponse(["ok" => false, "message" => "Invalid year"], 400);
}
if ($month < 1 || $month > 12) {
  jsonResponse(["ok" => false, "message" => "Invalid month"], 400);
}

$start = sprintf("%04d-%02d-01 00:00:00", $year, $month);
$end   = date("Y-m-d H:i:s", strtotime($start . " +1 month"));

$stmt = $pdo->prepare("
  SELECT
    ml.id AS maintenance_log_id,
    ml.vehicle_id,
    v.plate_number,
    v.model,
    ml.arrival_time,
    ml.issue_title,
    ml.issue_description,
    ml.status,
    ml.idle_minutes,
    ml.repair_minutes,
    ml.downtime_minutes,
    ml.exit_time,
    ml.parts_required,
    creator.name AS created_by_name,
    mech.name AS mechanic_name,
    (
      SELECT GROUP_CONCAT(CONCAT(pr.part_name, ' x', pr.quantity) SEPARATOR ', ')
      FROM maintenance_parts_requests pr
      WHERE pr.maintenance_log_id = ml.id
    ) AS parts_summary
  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id
  LEFT JOIN users mech ON mech.id = ml.mechanic_id
  LEFT JOIN maintenance_timeline mt
    ON mt.maintenance_log_id = ml.id
   AND mt.event_type = 'ARRIVAL'
  LEFT JOIN users creator ON creator.id = mt.created_by
  WHERE ml.arrival_time >= :start
    AND ml.arrival_time < :end
  ORDER BY ml.arrival_time DESC
");
$stmt->execute([
  ":start" => $start,
  ":end" => $end
]);

$data = $stmt->fetchAll();

$summary = [
  "total_incidents" => count($data),
  "completed_count" => count(array_filter($data, fn($r) => $r["status"] === "completed")),
  "active_count" => count(array_filter($data, fn($r) => in_array($r["status"], ["pending", "in_progress"], true))),
  "parts_requests_count" => count(array_filter($data, fn($r) => !empty($r["parts_summary"]))),
];

jsonResponse([
  "ok" => true,
  "period" => [
    "year" => $year,
    "month" => $month,
    "start" => $start,
    "end" => $end,
  ],
  "summary" => $summary,
  "data" => $data
]);