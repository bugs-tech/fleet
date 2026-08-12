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
    v.plate_number,
    v.model,
    ml.arrival_time,
    ml.issue_title,
    ml.issue_description,
    creator.name AS declared_by,
    mech.name AS mechanic_name,
    ml.idle_minutes,
    ml.repair_minutes,
    ml.downtime_minutes,
    ml.repair_start_time,
    ml.repair_end_time,
    ml.exit_time,
    ml.delay_reason,
    ml.sla_status,
    ml.parts_required,
    ml.parts_requested_at,
    ml.parts_received_at,
    ml.status,
    (
      SELECT GROUP_CONCAT(
        CONCAT(
          pr.part_name,
          ' x', pr.quantity,
          ' [', pr.urgency, ']',
          CASE
            WHEN pr.note IS NOT NULL AND pr.note <> '' THEN CONCAT(' - ', pr.note)
            ELSE ''
          END
        )
        SEPARATOR ' | '
      )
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
  ORDER BY ml.arrival_time DESC, ml.id DESC
");
$stmt->execute([
  ":start" => $start,
  ":end" => $end
]);

$rows = $stmt->fetchAll();

$filename = "garage_history_" . $year . "_" . str_pad((string)$month, 2, "0", STR_PAD_LEFT) . ".csv";

header("Content-Type: text/csv; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

$out = fopen("php://output", "w");

fputcsv($out, [
  "Maintenance Log ID",
  "Plate Number",
  "Model",
  "Arrival Time",
  "Issue Title",
  "Issue Description",
  "Declared By",
  "Assigned Mechanic",
  "Idle Minutes",
  "Repair Minutes",
  "Downtime Minutes",
  "Repair Start Time",
  "Repair End Time",
  "Exit Time",
  "Delay Reason",
  "SLA Status",
  "Parts Required",
  "Parts Requested At",
  "Parts Received At",
  "Parts Summary",
  "Status"
]);

foreach ($rows as $r) {
  fputcsv($out, [
    $r["maintenance_log_id"],
    $r["plate_number"],
    $r["model"],
    $r["arrival_time"],
    $r["issue_title"],
    $r["issue_description"],
    $r["declared_by"] ?: "",
    $r["mechanic_name"] ?: "Unassigned",
    $r["idle_minutes"] ?? 0,
    $r["repair_minutes"] ?? 0,
    $r["downtime_minutes"] ?? 0,
    $r["repair_start_time"],
    $r["repair_end_time"],
    $r["exit_time"],
    $r["delay_reason"],
    $r["sla_status"],
    ((int)($r["parts_required"] ?? 0) === 1 ? "Yes" : "No"),
    $r["parts_requested_at"],
    $r["parts_received_at"],
    $r["parts_summary"] ?: "",
    $r["status"]
  ]);
}

fclose($out);
exit;