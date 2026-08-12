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

$daysInMonth = (int)date("t", strtotime($start));
$totalMinutesDay = 24 * 60;

/**
 * =========================================================
 * 1) CURRENT VEHICLE STATUS DISTRIBUTION
 * =========================================================
 */
$statusRows = $pdo->query("
  SELECT status, COUNT(*) AS count
  FROM vehicles
  WHERE is_deleted = 0
  GROUP BY status
")->fetchAll();

/**
 * =========================================================
 * 2) TOP DOWNTIME VEHICLES (MONTH)
 * =========================================================
 */
$topStmt = $pdo->prepare("
  SELECT
    v.id AS vehicle_id,
    v.plate_number,
    v.model,
    COALESCE(SUM(ml.downtime_minutes), 0) AS downtime_minutes
  FROM vehicles v
  LEFT JOIN maintenance_logs ml
    ON ml.vehicle_id = v.id
   AND ml.arrival_time >= :start
   AND ml.arrival_time < :end
  WHERE v.is_deleted = 0
  GROUP BY v.id, v.plate_number, v.model
  ORDER BY downtime_minutes DESC, v.plate_number ASC
  LIMIT 10
");
$topStmt->execute([
  ":start" => $start,
  ":end" => $end
]);
$topRows = $topStmt->fetchAll();

/**
 * =========================================================
 * 3) DAILY AVAILABILITY TREND
 * =========================================================
 */
$dailyStmt = $pdo->prepare("
  SELECT
    DATE(arrival_time) AS day,
    COALESCE(SUM(downtime_minutes), 0) AS downtime_minutes
  FROM maintenance_logs
  WHERE arrival_time >= :start
    AND arrival_time < :end
  GROUP BY DATE(arrival_time)
  ORDER BY day ASC
");
$dailyStmt->execute([
  ":start" => $start,
  ":end" => $end
]);

$dailyMap = [];
foreach ($dailyStmt->fetchAll() as $r) {
  $dailyMap[$r["day"]] = (int)$r["downtime_minutes"];
}

$fleetCountStmt = $pdo->query("SELECT COUNT(*) AS c FROM vehicles WHERE is_deleted = 0");
$fleetCountRow = $fleetCountStmt->fetch();
$fleetCount = (int)($fleetCountRow["c"] ?? 0);

$totalFleetMinutesPerDay = $fleetCount * $totalMinutesDay;

$trend = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
  $dayStr = sprintf("%04d-%02d-%02d", $year, $month, $d);
  $down = (int)($dailyMap[$dayStr] ?? 0);

  $avail = $totalFleetMinutesPerDay > 0
    ? round((($totalFleetMinutesPerDay - $down) / $totalFleetMinutesPerDay) * 100, 2)
    : 0;

  $trend[] = [
    "day" => $dayStr,
    "availability" => $avail,
    "downtime_minutes" => $down,
  ];
}

/**
 * =========================================================
 * 4) ALERTS TREND
 * =========================================================
 */
$idleThreshold = (int)($_GET["idle_threshold_minutes"] ?? 60);

$alertsStmt = $pdo->prepare("
  SELECT
    DATE(arrival_time) AS day,
    SUM(
      CASE
        WHEN status = 'pending' AND COALESCE(idle_minutes, 0) >= :idle_threshold
        THEN 1 ELSE 0
      END
    ) AS idle_too_long,
    SUM(
      CASE
        WHEN status = 'in_progress'
         AND expected_repair_minutes IS NOT NULL
         AND COALESCE(repair_minutes, 0) > expected_repair_minutes
        THEN 1 ELSE 0
      END
    ) AS sla_breach,
    SUM(
      CASE
        WHEN COALESCE(parts_required, 0) = 1
         AND parts_requested_at IS NOT NULL
         AND parts_received_at IS NULL
        THEN 1 ELSE 0
      END
    ) AS waiting_parts
  FROM maintenance_logs
  WHERE arrival_time >= :start
    AND arrival_time < :end
  GROUP BY DATE(arrival_time)
  ORDER BY day ASC
");
$alertsStmt->execute([
  ":start" => $start,
  ":end" => $end,
  ":idle_threshold" => $idleThreshold
]);

$alertsMap = [];
foreach ($alertsStmt->fetchAll() as $r) {
  $idle = (int)($r["idle_too_long"] ?? 0);
  $sla  = (int)($r["sla_breach"] ?? 0);
  $wp   = (int)($r["waiting_parts"] ?? 0);

  $alertsMap[$r["day"]] = [
    "idle_too_long" => $idle,
    "sla_breach" => $sla,
    "waiting_parts" => $wp,
    "total" => $idle + $sla + $wp,
  ];
}

$alertsTrend = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
  $dayStr = sprintf("%04d-%02d-%02d", $year, $month, $d);
  $row = $alertsMap[$dayStr] ?? [
    "idle_too_long" => 0,
    "sla_breach" => 0,
    "waiting_parts" => 0,
    "total" => 0,
  ];

  $alertsTrend[] = array_merge(["day" => $dayStr], $row);
}

/**
 * =========================================================
 * 5) JOBS TREND
 * =========================================================
 */
$jobsStmt = $pdo->prepare("
  SELECT
    DATE(arrival_time) AS day,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
    SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed
  FROM maintenance_logs
  WHERE arrival_time >= :start
    AND arrival_time < :end
  GROUP BY DATE(arrival_time)
  ORDER BY day ASC
");
$jobsStmt->execute([
  ":start" => $start,
  ":end" => $end
]);

$jobsMap = [];
foreach ($jobsStmt->fetchAll() as $r) {
  $jobsMap[$r["day"]] = [
    "pending" => (int)($r["pending"] ?? 0),
    "in_progress" => (int)($r["in_progress"] ?? 0),
    "completed" => (int)($r["completed"] ?? 0),
  ];
}

$jobsTrend = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
  $dayStr = sprintf("%04d-%02d-%02d", $year, $month, $d);
  $row = $jobsMap[$dayStr] ?? [
    "pending" => 0,
    "in_progress" => 0,
    "completed" => 0,
  ];

  $jobsTrend[] = array_merge(["day" => $dayStr], $row);
}

jsonResponse([
  "ok" => true,
  "period" => [
    "year" => $year,
    "month" => $month,
    "start" => $start,
    "end" => $end
  ],
  "status" => $statusRows,
  "top_downtime_vehicles" => $topRows,
  "trend" => $trend,
  "alerts_trend" => $alertsTrend,
  "jobs_trend" => $jobsTrend
]);