<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

// params: ?year=2026&month=3
$year  = (int)($_GET["year"] ?? date("Y"));
$month = (int)($_GET["month"] ?? date("n"));

if ($year < 2000 || $year > 2100) jsonResponse(["ok"=>false,"message"=>"Invalid year"], 400);
if ($month < 1 || $month > 12) jsonResponse(["ok"=>false,"message"=>"Invalid month"], 400);

// month window
$monthStart = sprintf("%04d-%02d-01 00:00:00", $year, $month);
$monthEnd = date("Y-m-d H:i:s", strtotime($monthStart . " +1 month")); // exclusive end

// total minutes in month
$totalMinutes = (int) round((strtotime($monthEnd) - strtotime($monthStart)) / 60);

// Vehicles (not deleted)
$vehStmt = $pdo->query("
  SELECT id, plate_number, model, vehicle_type
  FROM vehicles
  WHERE is_deleted = 0
  ORDER BY plate_number ASC
");
$vehicles = $vehStmt->fetchAll();

if (!$vehicles) {
  jsonResponse([
    "ok"=>true,
    "period"=>["year"=>$year,"month"=>$month,"start"=>$monthStart,"end"=>$monthEnd],
    "fleet"=>[
      "vehicles_count"=>0,
      "total_minutes"=>$totalMinutes,
      "downtime_minutes"=>0,
      "available_minutes"=>0,
      "availability_percent"=>0,
      "unavailability_percent"=>0,
      "idle_minutes"=>0,
      "repair_minutes"=>0
    ],
    "per_vehicle"=>[]
  ]);
}

$vehicleIds = array_map(fn($v)=>(int)$v["id"], $vehicles);
$in = implode(",", array_fill(0, count($vehicleIds), "?"));

// Pull all repairs that overlap month window (including active ones)
$sql = "
  SELECT
    id,
    vehicle_id,
    status,
    arrival_time,
    repair_end_time,
    idle_minutes,
    repair_minutes
  FROM maintenance_logs
  WHERE vehicle_id IN ($in)
    AND arrival_time < ?
    AND COALESCE(repair_end_time, NOW()) > ?
";

$params = array_merge($vehicleIds, [$monthEnd, $monthStart]);

$logsStmt = $pdo->prepare($sql);
$logsStmt->execute($params);
$logs = $logsStmt->fetchAll();

// compute per vehicle
$per = [];
foreach ($vehicles as $v) {
  $vid = (int)$v["id"];
  $per[$vid] = [
    "vehicle_id" => $vid,
    "plate_number" => $v["plate_number"],
    "model" => $v["model"],
    "vehicle_type" => $v["vehicle_type"],
    "total_minutes" => $totalMinutes,
    "downtime_minutes" => 0,
    "available_minutes" => 0,
    "availability_percent" => 0,
    "unavailability_percent" => 0,
    "idle_minutes" => 0,
    "repair_minutes" => 0,
    "repairs_count" => 0,
  ];
}

$monthStartTs = strtotime($monthStart);
$monthEndTs   = strtotime($monthEnd);

foreach ($logs as $l) {
  $vid = (int)$l["vehicle_id"];
  if (!isset($per[$vid])) continue;

  $startTs = strtotime($l["arrival_time"]);
  $endTs = $l["repair_end_time"] ? strtotime($l["repair_end_time"]) : time(); // active => now

  // overlap with month window
  $ovStart = max($startTs, $monthStartTs);
  $ovEnd   = min($endTs, $monthEndTs);

  if ($ovEnd > $ovStart) {
    $mins = (int) round(($ovEnd - $ovStart) / 60);
    $per[$vid]["downtime_minutes"] += $mins;
  }

  $per[$vid]["idle_minutes"] += (int)($l["idle_minutes"] ?? 0);
  $per[$vid]["repair_minutes"] += (int)($l["repair_minutes"] ?? 0);
  $per[$vid]["repairs_count"] += 1;
}

// finalize per vehicle
$fleetDowntime = 0;
$fleetIdle = 0;
$fleetRepair = 0;

foreach ($per as &$pv) {
  $pv["downtime_minutes"] = max(0, min($pv["downtime_minutes"], $totalMinutes));
  $pv["available_minutes"] = max(0, $totalMinutes - $pv["downtime_minutes"]);

  $pv["availability_percent"] = $totalMinutes > 0 ? round(($pv["available_minutes"] / $totalMinutes) * 100, 2) : 0;
  $pv["unavailability_percent"] = $totalMinutes > 0 ? round(($pv["downtime_minutes"] / $totalMinutes) * 100, 2) : 0;

  // days (approx using 1440 minutes/day)
  $pv["total_days_available"] = round($pv["available_minutes"] / 1440, 2);
  $pv["total_days_in_repair"] = round($pv["downtime_minutes"] / 1440, 2);

  $fleetDowntime += $pv["downtime_minutes"];
  $fleetIdle += $pv["idle_minutes"];
  $fleetRepair += $pv["repair_minutes"];
}
unset($pv);

// fleet summary = average availability across vehicles (weighted by time since all equal length)
$vehiclesCount = count($vehicles);
$fleetTotalMinutes = $totalMinutes * $vehiclesCount;
$fleetAvailMinutes = max(0, $fleetTotalMinutes - $fleetDowntime);

$fleetAvailability = $fleetTotalMinutes > 0 ? round(($fleetAvailMinutes / $fleetTotalMinutes) * 100, 2) : 0;
$fleetUnavailability = $fleetTotalMinutes > 0 ? round(($fleetDowntime / $fleetTotalMinutes) * 100, 2) : 0;

jsonResponse([
  "ok" => true,
  "period" => ["year"=>$year,"month"=>$month,"start"=>$monthStart,"end"=>$monthEnd],
  "fleet" => [
    "vehicles_count" => $vehiclesCount,
    "total_minutes" => $fleetTotalMinutes,
    "downtime_minutes" => $fleetDowntime,
    "available_minutes" => $fleetAvailMinutes,
    "availability_percent" => $fleetAvailability,
    "unavailability_percent" => $fleetUnavailability,
    "idle_minutes" => $fleetIdle,
    "repair_minutes" => $fleetRepair,
    "total_days_available" => round($fleetAvailMinutes / 1440, 2),
    "total_days_in_repair" => round($fleetDowntime / 1440, 2),
  ],
  "per_vehicle" => array_values($per)
]);