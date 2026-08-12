<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$idleThreshold = (int)($_GET["idle_threshold_minutes"] ?? 120);

$stmt = $pdo->prepare("
  SELECT
    ml.*,
    v.plate_number,
    v.model,
    u.name AS mechanic_name
  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id
  LEFT JOIN users u ON u.id = ml.mechanic_id
  WHERE ml.status IN ('pending','in_progress')
  ORDER BY ml.id DESC
");
$stmt->execute();
$rows = $stmt->fetchAll();


$partsMap = [];

$partsStmt = $pdo->query("
  SELECT 
    maintenance_log_id,
    part_name,
    quantity,
    urgency
  FROM maintenance_parts_requests
  WHERE status = 'requested'
");

foreach ($partsStmt->fetchAll() as $p) {
  $logId = $p["maintenance_log_id"];

  if (!isset($partsMap[$logId])) {
    $partsMap[$logId] = [];
  }

  $partsMap[$logId][] = [
    "part_name" => $p["part_name"],
    "quantity" => (int)$p["quantity"],
    "urgency" => $p["urgency"]
  ];
}


$alerts = [];
foreach ($rows as $r) {
  $idle = (int)($r["idle_minutes"] ?? 0);
  $repair = (int)($r["repair_minutes"] ?? 0);
  $expected = $r["expected_repair_minutes"] !== null ? (int)$r["expected_repair_minutes"] : null;
  
  if ($r["status"] === "awaiting_approval") {

  $submittedAt = $r["repair_end_time"] ?? $r["updated_at"];
  $waitingMinutes = 0;

  if ($submittedAt) {
    $waitingMinutes = (int) round((time() - strtotime($submittedAt)) / 60);
  }

  $flags[] = [
    "type" => "AWAITING_APPROVAL",
    "message" => "Waiting manager approval ({$waitingMinutes} min)",
    "waiting_minutes" => $waitingMinutes
  ];
}

  $flags = [];

  if ($idle >= $idleThreshold && $r["status"] === "pending") {
    $flags[] = ["type"=>"IDLE_TOO_LONG","message"=>"Vehicle waiting too long before repair"];
  }

  if ($expected !== null && $r["status"] === "in_progress" && $repair > $expected) {
    $flags[] = ["type"=>"SLA_BREACH","message"=>"Repair time exceeded expected minutes"];
  }

  $pendingParts = $partsMap[$r["id"]] ?? [];

if (count($pendingParts) > 0) {
  $flags[] = [
    "type" => "WAITING_PARTS",
    "message" => count($pendingParts) . " part(s) pending",
    "parts" => $pendingParts // 🔥 THIS IS THE KEY
  ];
}

  if ($flags) {
    $alerts[] = [
      "maintenance_log_id" => (int)$r["id"],
      "vehicle" => [
        "id" => (int)$r["vehicle_id"],
        "plate_number" => $r["plate_number"],
        "model" => $r["model"]
      ],
      "status" => $r["status"],
      "mechanic" => $r["mechanic_name"],
      "idle_minutes" => $idle,
      "repair_minutes" => $repair,
      "expected_repair_minutes" => $expected,
      "flags" => $flags
    ];
  }
}

jsonResponse(["ok"=>true, "idle_threshold_minutes"=>$idleThreshold, "data"=>$alerts]);