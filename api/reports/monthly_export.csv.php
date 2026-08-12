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

$filename = sprintf("monthly_report_%04d_%02d.csv", $year, $month);

header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");

$out = fopen("php://output", "w");

// Header row
fputcsv($out, [
  "Vehicle ID","Plate","Model","Type",
  "Total days available","Total days in repair",
  "Total idle minutes","Total repair minutes","Total downtime minutes",
  "Availability %","Unavailability %"
]);

// Reuse your existing monthly endpoint by calling its SQL logic directly is best,
// but here we read from the same tables to keep it independent.
// IMPORTANT: This assumes your reports/monthly.php already calculates correctly.
// If you want, I can refactor to share code (cleaner).

$monthStart = sprintf("%04d-%02d-01 00:00:00", $year, $month);
$monthEnd   = date("Y-m-d H:i:s", strtotime($monthStart . " +1 month"));
$totalMinutesMonth = (int) round((strtotime($monthEnd) - strtotime($monthStart)) / 60);

$vehicles = $pdo->query("SELECT id, plate_number, model, vehicle_type FROM vehicles WHERE is_deleted=0")->fetchAll();

foreach ($vehicles as $v) {
  $vehicleId = (int)$v["id"];

  // downtime overlap in minutes for this vehicle in month
  $stmt = $pdo->prepare("
    SELECT arrival_time, COALESCE(repair_end_time, NOW()) AS end_time,
           idle_minutes, repair_minutes, downtime_minutes
    FROM maintenance_logs
    WHERE vehicle_id = :vid
      AND arrival_time < :end
      AND COALESCE(repair_end_time, NOW()) > :start
  ");
  $stmt->execute([":vid"=>$vehicleId,":start"=>$monthStart,":end"=>$monthEnd]);
  $logs = $stmt->fetchAll();

  $startTs = strtotime($monthStart);
  $endTs   = strtotime($monthEnd);

  $downtime = 0;
  $idle = 0;
  $repair = 0;

  foreach ($logs as $l) {
    $s = strtotime($l["arrival_time"]);
    $e = strtotime($l["end_time"]);
    $ovS = max($s, $startTs);
    $ovE = min($e, $endTs);
    if ($ovE > $ovS) $downtime += (int) round(($ovE - $ovS) / 60);

    $idle += (int)($l["idle_minutes"] ?? 0);
    $repair += (int)($l["repair_minutes"] ?? 0);
  }

  $availableMinutes = max(0, $totalMinutesMonth - $downtime);
  $availabilityPct = $totalMinutesMonth > 0 ? round(($availableMinutes / $totalMinutesMonth) * 100, 2) : 0;
  $unavailabilityPct = $totalMinutesMonth > 0 ? round(($downtime / $totalMinutesMonth) * 100, 2) : 0;

  // days
  $daysInMonth = (int) round(($endTs - $startTs) / 86400);
  $daysInRepair = $totalMinutesMonth > 0 ? round(($downtime / $totalMinutesMonth) * $daysInMonth, 2) : 0;
  $daysAvailable = round($daysInMonth - $daysInRepair, 2);

  fputcsv($out, [
    $vehicleId,
    $v["plate_number"],
    $v["model"],
    $v["vehicle_type"],
    $daysAvailable,
    $daysInRepair,
    $idle,
    $repair,
    $downtime,
    $availabilityPct,
    $unavailabilityPct
  ]);
}

fclose($out);