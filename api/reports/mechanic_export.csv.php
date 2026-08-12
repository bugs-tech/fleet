<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$year  = (int)($_GET["year"] ?? date("Y"));
$month = (int)($_GET["month"] ?? date("n"));
if ($year < 2000 || $year > 2100) { http_response_code(400); exit; }
if ($month < 1 || $month > 12) { http_response_code(400); exit; }

$monthStart = sprintf("%04d-%02d-01 00:00:00", $year, $month);
$monthEnd   = date("Y-m-d H:i:s", strtotime($monthStart . " +1 month"));

$filename = sprintf("mechanic_report_%04d_%02d.csv", $year, $month);

header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");

$out = fopen("php://output", "w");
fputcsv($out, [
  "Mechanic ID","Name","Email",
  "Jobs","Completed",
  "Avg idle minutes","Avg repair minutes",
  "Total idle minutes","Total repair minutes","Total downtime minutes",
  "Avg quality rating","Rated jobs"
]);

$sql = "
SELECT
  u.id AS mechanic_id,
  u.name AS mechanic_name,
  u.email AS mechanic_email,

  COUNT(ml.id) AS jobs_count,
  SUM(CASE WHEN ml.status='completed' THEN 1 ELSE 0 END) AS completed_count,

  ROUND(AVG(NULLIF(ml.idle_minutes, 0)), 2) AS avg_idle_minutes,
  ROUND(AVG(CASE WHEN ml.status='completed' THEN NULLIF(ml.repair_minutes, 0) ELSE NULL END), 2) AS avg_repair_minutes,

  COALESCE(SUM(ml.idle_minutes),0) AS total_idle_minutes,
  COALESCE(SUM(ml.repair_minutes),0) AS total_repair_minutes,
  COALESCE(SUM(ml.downtime_minutes),0) AS total_downtime_minutes,

  ROUND(AVG(ml.quality_rating), 2) AS avg_quality_rating,
  SUM(CASE WHEN ml.quality_rating IS NOT NULL THEN 1 ELSE 0 END) AS rated_jobs_count

FROM users u
LEFT JOIN maintenance_logs ml
  ON ml.mechanic_id = u.id
  AND ml.arrival_time >= :start
  AND ml.arrival_time < :end

WHERE u.role='mechanic' AND u.status='active'
GROUP BY u.id, u.name, u.email
ORDER BY completed_count DESC, avg_repair_minutes ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([":start"=>$monthStart, ":end"=>$monthEnd]);
$rows = $stmt->fetchAll();

foreach ($rows as $r) {
  fputcsv($out, [
    $r["mechanic_id"],
    $r["mechanic_name"],
    $r["mechanic_email"],
    $r["jobs_count"],
    $r["completed_count"],
    $r["avg_idle_minutes"],
    $r["avg_repair_minutes"],
    $r["total_idle_minutes"],
    $r["total_repair_minutes"],
    $r["total_downtime_minutes"],
    $r["avg_quality_rating"],
    $r["rated_jobs_count"]
  ]);
}

fclose($out);