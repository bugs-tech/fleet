<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

// params: ?year=2026&month=3   (optional: &mechanic_id=2)
$year  = (int)($_GET["year"] ?? date("Y"));
$month = (int)($_GET["month"] ?? date("n"));
$mechanicId = (int)($_GET["mechanic_id"] ?? 0);

if ($year < 2000 || $year > 2100) jsonResponse(["ok"=>false,"message"=>"Invalid year"], 400);
if ($month < 1 || $month > 12) jsonResponse(["ok"=>false,"message"=>"Invalid month"], 400);

$monthStart = sprintf("%04d-%02d-01 00:00:00", $year, $month);
$monthEnd   = date("Y-m-d H:i:s", strtotime($monthStart . " +1 month"));

$params = [":start"=>$monthStart, ":end"=>$monthEnd];

$mechFilter = "";
if ($mechanicId > 0) {
  $mechFilter = " AND u.id = :mid ";
  $params[":mid"] = $mechanicId;
}

$sql = "
SELECT
  u.id AS mechanic_id,
  u.name AS mechanic_name,
  u.email AS mechanic_email,

  COUNT(ml.id) AS jobs_count,
  SUM(CASE WHEN ml.status='completed' THEN 1 ELSE 0 END) AS completed_count,

  -- SLA breaches: in_progress OR completed where expected exists and repair_minutes exceeded expected
  SUM(
    CASE
      WHEN ml.expected_repair_minutes IS NOT NULL
       AND ml.repair_minutes IS NOT NULL
       AND ml.repair_minutes > ml.expected_repair_minutes
      THEN 1 ELSE 0
    END
  ) AS sla_breaches,

  -- Averages
  ROUND(AVG(NULLIF(ml.idle_minutes, 0)), 2) AS avg_idle_minutes,
  ROUND(AVG(CASE WHEN ml.status='completed' THEN NULLIF(ml.repair_minutes, 0) ELSE NULL END), 2) AS avg_repair_minutes,

  -- Totals
  COALESCE(SUM(ml.idle_minutes),0) AS total_idle_minutes,
  COALESCE(SUM(ml.repair_minutes),0) AS total_repair_minutes,
  COALESCE(SUM(ml.downtime_minutes),0) AS total_downtime_minutes,

  -- Quality
  ROUND(AVG(ml.quality_rating), 2) AS avg_quality_rating,
  SUM(CASE WHEN ml.quality_rating IS NOT NULL THEN 1 ELSE 0 END) AS rated_jobs_count

FROM users u
LEFT JOIN maintenance_logs ml
  ON ml.mechanic_id = u.id
  AND ml.arrival_time >= :start
  AND ml.arrival_time < :end

WHERE u.role = 'mechanic'
  AND u.status = 'active'
  $mechFilter

GROUP BY u.id, u.name, u.email
ORDER BY completed_count DESC, avg_repair_minutes ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Add "score" in PHP (easiest + stable)
foreach ($rows as &$r) {
  $completed = (int)($r["completed_count"] ?? 0);
  $avgQuality = (float)($r["avg_quality_rating"] ?? 0);
  $avgRepair = (float)($r["avg_repair_minutes"] ?? 0);
  $slaBreaches = (int)($r["sla_breaches"] ?? 0);

  // Score formula:
  // score = (completed_jobs * 20) + (avg_quality * 15) - (avg_repair_minutes / 10) - (sla_breaches * 10)
  $score = ($completed * 20) + ($avgQuality * 15) - ($avgRepair / 10.0) - ($slaBreaches * 10);

  // keep nice number
  $r["score"] = round($score, 2);
}
unset($r);

// Summary
$summary = [
  "mechanics_count" => count($rows),
  "total_jobs" => 0,
  "total_completed" => 0,
  "total_idle_minutes" => 0,
  "total_repair_minutes" => 0,
  "total_downtime_minutes" => 0,
  "total_sla_breaches" => 0,
];

foreach ($rows as $r) {
  $summary["total_jobs"] += (int)$r["jobs_count"];
  $summary["total_completed"] += (int)$r["completed_count"];
  $summary["total_idle_minutes"] += (int)$r["total_idle_minutes"];
  $summary["total_repair_minutes"] += (int)$r["total_repair_minutes"];
  $summary["total_downtime_minutes"] += (int)$r["total_downtime_minutes"];
  $summary["total_sla_breaches"] += (int)($r["sla_breaches"] ?? 0);
}

jsonResponse([
  "ok" => true,
  "period" => ["year"=>$year,"month"=>$month,"start"=>$monthStart,"end"=>$monthEnd],
  "summary" => $summary,
  "data" => $rows
]);