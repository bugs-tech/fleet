<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$year  = (int)($_GET["year"] ?? date("Y"));
$month = (int)($_GET["month"] ?? date("n"));

$periodStart = sprintf("%04d-%02d-01 00:00:00", $year, $month);
$periodEnd   = date("Y-m-d H:i:s", strtotime($periodStart . " +1 month"));

$sql = "
SELECT
  v.id AS vehicle_id,
  v.plate_number,
  v.model,
  v.vehicle_type,

  COUNT(ml.id) AS jobs_in_month,
  COALESCE(SUM(ml.downtime_minutes),0) AS downtime_minutes,

  -- repeat issue signal (simple): most common issue_title
  (
    SELECT ml2.issue_title
    FROM maintenance_logs ml2
    WHERE ml2.vehicle_id = v.id
      AND ml2.arrival_time >= :start
      AND ml2.arrival_time < :end
    GROUP BY ml2.issue_title
    ORDER BY COUNT(*) DESC
    LIMIT 1
  ) AS top_issue,

  (
    SELECT COUNT(*)
    FROM maintenance_logs ml3
    WHERE ml3.vehicle_id = v.id
      AND ml3.arrival_time >= :start
      AND ml3.arrival_time < :end
      AND ml3.status IN ('pending','in_progress')
  ) AS active_jobs

FROM vehicles v
LEFT JOIN maintenance_logs ml
  ON ml.vehicle_id = v.id
  AND ml.arrival_time >= :start
  AND ml.arrival_time < :end
WHERE v.is_deleted = 0
GROUP BY v.id, v.plate_number, v.model, v.vehicle_type
ORDER BY downtime_minutes DESC, jobs_in_month DESC
LIMIT 10
";

$stmt = $pdo->prepare($sql);
$stmt->execute([":start"=>$periodStart, ":end"=>$periodEnd]);
$rows = $stmt->fetchAll();

// risk score (0-100) simple model
foreach ($rows as &$r) {
  $jobs = (int)($r["jobs_in_month"] ?? 0);
  $down = (int)($r["downtime_minutes"] ?? 0);
  $active = (int)($r["active_jobs"] ?? 0);

  // score parts:
  // jobs weight + downtime weight + active penalty
  $score = ($jobs * 12) + min(60, ($down / 60) * 6) + ($active * 10);
  if ($score > 100) $score = 100;

  $r["risk_score"] = (int)round($score);
}
unset($r);

jsonResponse([
  "ok" => true,
  "period" => ["year"=>$year,"month"=>$month,"start"=>$periodStart,"end"=>$periodEnd],
  "data" => $rows
]);