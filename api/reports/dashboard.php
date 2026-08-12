<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

// ?year=2026&month=3
$year  = (int)($_GET["year"] ?? date("Y"));
$month = (int)($_GET["month"] ?? date("n"));

if ($year < 2000 || $year > 2100) jsonResponse(["ok"=>false,"message"=>"Invalid year"], 400);
if ($month < 1 || $month > 12) jsonResponse(["ok"=>false,"message"=>"Invalid month"], 400);

$monthStart = sprintf("%04d-%02d-01 00:00:00", $year, $month);
$monthEnd   = date("Y-m-d H:i:s", strtotime($monthStart . " +1 month"));
$totalMinutesMonth = (int) round((strtotime($monthEnd) - strtotime($monthStart)) / 60);

// 1) Vehicle counts
$vehCounts = $pdo->query("
  SELECT
    COUNT(*) AS total,
    SUM(CASE WHEN status='available' THEN 1 ELSE 0 END) AS available,
    SUM(CASE WHEN status='under_repair' THEN 1 ELSE 0 END) AS under_repair,
    SUM(CASE WHEN status='waiting_parts' THEN 1 ELSE 0 END) AS waiting_parts
  FROM vehicles
  WHERE is_deleted = 0
")->fetch();

// 2) Active repairs now
$activeRepairs = $pdo->query("
  SELECT
    SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
    SUM(CASE WHEN status='in_progress' THEN 1 ELSE 0 END) AS in_progress
  FROM maintenance_logs
  WHERE status IN ('pending','in_progress')
")->fetch();

// 3) Completed repairs this month (by repair_end_time)
$completedThisMonth = $pdo->prepare("
  SELECT COUNT(*) AS completed
  FROM maintenance_logs
  WHERE status='completed'
    AND repair_end_time >= :start
    AND repair_end_time < :end
");
$completedThisMonth->execute([":start"=>$monthStart, ":end"=>$monthEnd]);
$completed = $completedThisMonth->fetch();

// 4) Fleet availability for month (simple version)
$vehStmt = $pdo->query("SELECT id FROM vehicles WHERE is_deleted=0");
$vehIds = array_map(fn($r)=>(int)$r["id"], $vehStmt->fetchAll());

$fleetDowntime = 0;
$vehiclesCount = count($vehIds);

if ($vehiclesCount > 0) {
  $in = implode(",", array_fill(0, $vehiclesCount, "?"));
  $sql = "
    SELECT vehicle_id, arrival_time, repair_end_time
    FROM maintenance_logs
    WHERE vehicle_id IN ($in)
      AND arrival_time < ?
      AND COALESCE(repair_end_time, NOW()) > ?
  ";
  $params = array_merge($vehIds, [$monthEnd, $monthStart]);
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $logs = $stmt->fetchAll();

  $startTs = strtotime($monthStart);
  $endTs   = strtotime($monthEnd);

  // sum overlap minutes across all vehicles
  foreach ($logs as $l) {
    $s = strtotime($l["arrival_time"]);
    $e = $l["repair_end_time"] ? strtotime($l["repair_end_time"]) : time();

    $ovS = max($s, $startTs);
    $ovE = min($e, $endTs);

    if ($ovE > $ovS) {
      $fleetDowntime += (int) round(($ovE - $ovS) / 60);
    }
  }
}

$fleetTotalMinutes = $totalMinutesMonth * max(1, $vehiclesCount);
$fleetAvailMinutes = max(0, $fleetTotalMinutes - $fleetDowntime);

$fleetAvailability = $fleetTotalMinutes > 0 ? round(($fleetAvailMinutes / $fleetTotalMinutes) * 100, 2) : 0;
$fleetUnavailability = $fleetTotalMinutes > 0 ? round(($fleetDowntime / $fleetTotalMinutes) * 100, 2) : 0;

// 5) Top mechanics (by completed in month)
$topMechStmt = $pdo->prepare("
  SELECT
    u.id, u.name,
    COUNT(ml.id) AS completed_count,
    COALESCE(SUM(ml.repair_minutes),0) AS total_repair_minutes,
    ROUND(AVG(ml.repair_minutes),2) AS avg_repair_minutes
  FROM users u
  LEFT JOIN maintenance_logs ml
    ON ml.mechanic_id = u.id
    AND ml.status='completed'
    AND ml.repair_end_time >= :start
    AND ml.repair_end_time < :end
  WHERE u.role='mechanic' AND u.status='active'
  GROUP BY u.id, u.name
  ORDER BY completed_count DESC, avg_repair_minutes ASC
  LIMIT 5
");
$topMechStmt->execute([":start"=>$monthStart, ":end"=>$monthEnd]);
$topMechanics = $topMechStmt->fetchAll();

jsonResponse([
  "ok" => true,
  "period" => ["year"=>$year,"month"=>$month,"start"=>$monthStart,"end"=>$monthEnd],
  "vehicles" => [
    "total" => (int)$vehCounts["total"],
    "available" => (int)$vehCounts["available"],
    "under_repair" => (int)$vehCounts["under_repair"],
    "waiting_parts" => (int)$vehCounts["waiting_parts"],
  ],
  "repairs" => [
    "active_pending" => (int)$activeRepairs["pending"],
    "active_in_progress" => (int)$activeRepairs["in_progress"],
    "completed_this_month" => (int)$completed["completed"],
  ],
  "availability" => [
    "fleet_availability_percent" => $fleetAvailability,
    "fleet_unavailability_percent" => $fleetUnavailability,
    "fleet_downtime_minutes" => $fleetDowntime,
    "fleet_available_minutes" => $fleetAvailMinutes,
    "fleet_total_minutes" => $fleetTotalMinutes,
  ],
  "top_mechanics" => $topMechanics
]);