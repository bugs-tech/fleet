<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

$user = requireAuth($pdo);

// TOTAL VEHICLES
$totalVehicles = $pdo->query("SELECT COUNT(*) FROM vehicles WHERE is_deleted=0")->fetchColumn();

// STATUS COUNTS
$status = $pdo->query("
  SELECT status, COUNT(*) as total
  FROM vehicles
  WHERE is_deleted=0
  GROUP BY status
")->fetchAll(PDO::FETCH_KEY_PAIR);

// MAINTENANCE
$pending = $pdo->query("SELECT COUNT(*) FROM maintenance_logs WHERE status='pending'")->fetchColumn();
$inProgress = $pdo->query("SELECT COUNT(*) FROM maintenance_logs WHERE status='in_progress'")->fetchColumn();

$completed = $pdo->query("
  SELECT COUNT(*) FROM maintenance_logs
  WHERE status='completed'
  AND MONTH(repair_end_time)=MONTH(NOW())
")->fetchColumn();

// PARTS WAITING
$waitingParts = $pdo->query("
  SELECT COUNT(*) FROM maintenance_logs
  WHERE parts_required=1 AND parts_received_at IS NULL
")->fetchColumn();

// DELAYED JOBS
$delayed = $pdo->query("
  SELECT m.id, v.plate_number, m.status, u.name as mechanic_name,
         m.idle_minutes, m.repair_minutes, m.expected_repair_minutes
  FROM maintenance_logs m
  LEFT JOIN vehicles v ON v.id=m.vehicle_id
  LEFT JOIN users u ON u.id=m.mechanic_id
  WHERE m.status='in_progress'
  AND m.repair_minutes > m.expected_repair_minutes
  LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

jsonResponse([
  "ok"=>true,
  "data"=>[
    "fleet"=>[
      "total"=>$totalVehicles,
      "available"=>$status["available"] ?? 0,
      "under_repair"=>$status["under_repair"] ?? 0,
      "waiting_parts"=>$status["waiting_parts"] ?? 0
    ],
    "maintenance"=>[
      "pending"=>$pending,
      "in_progress"=>$inProgress,
      "completed"=>$completed,
      "waiting_parts"=>$waitingParts
    ],
    "delayed"=>$delayed
  ]
]);