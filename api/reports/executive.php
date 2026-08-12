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

/**
 * =========================================================
 * FLEET COUNTS
 * =========================================================
 */
$fleetStmt = $pdo->query("
  SELECT
    COUNT(*) AS total,
    SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available,
    SUM(CASE WHEN status = 'under_repair' THEN 1 ELSE 0 END) AS under_repair,
    SUM(
        CASE 
          WHEN EXISTS (
            SELECT 1
            FROM maintenance_parts_requests pr
            JOIN maintenance_logs ml2 ON ml2.id = pr.maintenance_log_id
            WHERE ml2.vehicle_id = vehicles.id
              AND pr.status != 'received'
          )
          THEN 1 ELSE 0 
        END
      ) AS waiting_parts
  FROM vehicles
  WHERE is_deleted = 0
");
$fleet = $fleetStmt->fetch();

$fleet = [
  "total" => (int)($fleet["total"] ?? 0),
  "available" => (int)($fleet["available"] ?? 0),
  "under_repair" => (int)($fleet["under_repair"] ?? 0),
  "waiting_parts" => (int)($fleet["waiting_parts"] ?? 0),
];

/**
 * =========================================================
 * JOBS THIS MONTH
 * =========================================================
 */
$jobsStmt = $pdo->prepare("
  SELECT
    SUM(CASE WHEN status IN ('pending', 'in_progress') THEN 1 ELSE 0 END) AS active_total,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
    SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_month
  FROM maintenance_logs
  WHERE arrival_time >= :start
    AND arrival_time < :end
");
$jobsStmt->execute([
  ":start" => $start,
  ":end" => $end
]);
$jobsRow = $jobsStmt->fetch();

$jobs = [
  "active_total" => (int)($jobsRow["active_total"] ?? 0),
  "pending" => (int)($jobsRow["pending"] ?? 0),
  "in_progress" => (int)($jobsRow["in_progress"] ?? 0),
  "completed_month" => (int)($jobsRow["completed_month"] ?? 0),
];

/**
 * =========================================================
 * MONTHLY TOTALS
 * =========================================================
 */
$totalsStmt = $pdo->prepare("
  SELECT
    COALESCE(SUM(idle_minutes), 0) AS idle_minutes,
    COALESCE(SUM(repair_minutes), 0) AS repair_minutes,
    COALESCE(SUM(downtime_minutes), 0) AS downtime_minutes,
    COALESCE(ROUND(AVG(quality_rating), 2), NULL) AS avg_quality_rating
  FROM maintenance_logs
  WHERE arrival_time >= :start
    AND arrival_time < :end
");
$totalsStmt->execute([
  ":start" => $start,
  ":end" => $end
]);
$tot = $totalsStmt->fetch();

$idleMinutes = (int)($tot["idle_minutes"] ?? 0);
$repairMinutes = (int)($tot["repair_minutes"] ?? 0);
$downtimeMinutes = (int)($tot["downtime_minutes"] ?? 0);
$avgQualityRating = $tot["avg_quality_rating"] !== null ? (float)$tot["avg_quality_rating"] : null;

/**
 * =========================================================
 * AVAILABILITY %
 * =========================================================
 */
$fleetCount = $fleet["total"];
$startTs = strtotime($start);
$endTs = strtotime($end);

$totalFleetMinutes = 0;

if ($fleetCount > 0) {
  $minutesInMonth = (int)round(($endTs - $startTs) / 60);
  $totalFleetMinutes = $minutesInMonth * $fleetCount;
}

$availabilityPct = $totalFleetMinutes > 0
  ? round((($totalFleetMinutes - $downtimeMinutes) / $totalFleetMinutes) * 100, 2)
  : 0;

/**
 * =========================================================
 * 🔥 WAITING PARTS (FIXED)
 * =========================================================
 */

// Get jobs that have pending parts
$partsStmt = $pdo->query("
  SELECT DISTINCT maintenance_log_id
  FROM maintenance_parts_requests
  WHERE status != 'received'
");

$waitingPartsMap = [];
foreach ($partsStmt->fetchAll() as $p) {
  $waitingPartsMap[(int)$p["maintenance_log_id"]] = true;
}

// Count total part requests
$partsCountStmt = $pdo->query("
  SELECT COUNT(*) as total
  FROM maintenance_parts_requests
  WHERE status != 'received'
");
$totalPartsRequests = (int)$partsCountStmt->fetch()["total"];

/**
 * =========================================================
 * ACTIVE ALERTS
 * =========================================================
 */
$idleThreshold = (int)($_GET["idle_threshold_minutes"] ?? 60);

$activeStmt = $pdo->query("
  SELECT
    ml.id,
    ml.vehicle_id,
    ml.status,
    ml.mechanic_id,
    ml.idle_minutes,
    ml.repair_minutes,
    ml.expected_repair_minutes,
    v.plate_number,
    v.model,
    u.name AS mechanic_name
  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id
  LEFT JOIN users u ON u.id = ml.mechanic_id
  WHERE ml.status IN ('pending', 'in_progress')
  ORDER BY ml.id DESC
");
$active = $activeStmt->fetchAll();

$alerts = [
  "total" => 0,
  "idle_too_long" => 0,
  "sla_breach" => 0,
  "waiting_parts" => 0,
];

$topDelayed = [];

foreach ($active as $r) {
  $idle = (int)($r["idle_minutes"] ?? 0);
  $repair = (int)($r["repair_minutes"] ?? 0);
  $expected = $r["expected_repair_minutes"] !== null ? (int)$r["expected_repair_minutes"] : null;

  $flags = [];

  if ($r["status"] === "pending" && $idle >= $idleThreshold) {
    $flags[] = "IDLE_TOO_LONG";
    $alerts["idle_too_long"]++;
  }

  if ($r["status"] === "in_progress" && $expected !== null && $repair > $expected) {
    $flags[] = "SLA_BREACH";
    $alerts["sla_breach"]++;
  }

  // ✅ FIXED WAITING PARTS CHECK
  $partsCheck = $pdo->prepare("
        SELECT COUNT(*) as c
        FROM maintenance_parts_requests
        WHERE maintenance_log_id = :id
          AND status != 'received'
      ");
      $partsCheck->execute([":id" => $r["id"]]);
      $pendingParts = (int)$partsCheck->fetch()["c"];

      if ($pendingParts > 0) {
        $flags[] = "WAITING_PARTS";
        $alerts["waiting_parts"]++;
      }

  if (!empty($flags)) {
    $alerts["total"]++;

    $topDelayed[] = [
      "maintenance_log_id" => (int)$r["id"],
      "plate_number" => $r["plate_number"],
      "model" => $r["model"],
      "status" => $r["status"],
      "mechanic_name" => $r["mechanic_name"],
      "idle_minutes" => $idle,
      "repair_minutes" => $repair,
      "expected_repair_minutes" => $expected,
      "flags" => $flags,
    ];
  }
}

jsonResponse([
  "ok" => true,
  "period" => [
    "year" => $year,
    "month" => $month,
    "start" => $start,
    "end" => $end
  ],
  "fleet" => $fleet,
  "monthly" => [
    "idle_minutes" => $idleMinutes,
    "repair_minutes" => $repairMinutes,
    "downtime_minutes" => $downtimeMinutes,
    "availability_percent" => $availabilityPct,
    "avg_quality_rating" => $avgQualityRating,
  ],
  "jobs" => $jobs,
  "alerts" => [
    "total" => $alerts["total"],
    "idle_too_long" => $alerts["idle_too_long"],
    "sla_breach" => $alerts["sla_breach"],
    "waiting_parts" => $alerts["waiting_parts"],
    "waiting_parts_requests" => $totalPartsRequests
  ],
  "top_delayed_jobs" => $topDelayed
]);