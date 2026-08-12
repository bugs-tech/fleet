<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../helpers/time.php";
require_once __DIR__ . "/../middleware/auth.php";

// ✅ FORCE TIMEZONE (VERY IMPORTANT)
date_default_timezone_set("Africa/Douala");
$pdo->exec("SET time_zone = '+01:00'");

$user = requireAuth($pdo);

$body = json_decode(file_get_contents("php://input"), true);
$logId = (int)($body["maintenance_log_id"] ?? 0);

if ($logId <= 0) {
  jsonResponse(["ok" => false, "message" => "maintenance_log_id required"], 400);
}

// 🔍 Get maintenance log
$stmt = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id = :id LIMIT 1");
$stmt->execute([":id" => $logId]);
$old = $stmt->fetch();

if (!$old) {
  jsonResponse(["ok" => false, "message" => "Maintenance log not found"], 404);
}

// ❌ Must be in progress
if ($old["status"] !== "in_progress") {
  jsonResponse(["ok" => false, "message" => "Repair can only be submitted when status is in_progress"], 409);
}

// ❌ Only assigned mechanic can submit
if ($user["role"] === "mechanic" && (int)$old["mechanic_id"] !== (int)$user["id"]) {
  jsonResponse(["ok" => false, "message" => "You are not assigned to this repair"], 403);
}

// ❌ Only mechanic allowed
if (!in_array($user["role"], ["mechanic"], true)) {
  jsonResponse(["ok" => false, "message" => "Forbidden"], 403);
}

// 🚫 BLOCK IF PARTS STILL PENDING
$partsCheck = $pdo->prepare("
  SELECT COUNT(*) as c
  FROM maintenance_parts_requests
  WHERE maintenance_log_id = :id
    AND status != 'received'
");
$partsCheck->execute([":id" => $logId]);
$pendingParts = (int)$partsCheck->fetch()["c"];

if ($pendingParts > 0) {
  jsonResponse([
    "ok" => false,
    "message" => "Cannot submit job: there are pending parts requests",
    "pending_parts" => $pendingParts
  ], 409);
}

// ⏱ Use ONE consistent time source
$now = date("Y-m-d H:i:s");

// ⏱ Calculate durations
$repair = minutesBetween($old["repair_start_time"], $now);
$downtime = minutesBetween($old["arrival_time"], $now);

// 🔄 Update log
$upd = $pdo->prepare("
  UPDATE maintenance_logs
  SET
    status = 'awaiting_approval',
    approval_status = 'pending',
    repair_end_time = :et,
    repair_minutes = :rm,
    downtime_minutes = :dm,
    updated_at = :et
  WHERE id = :id
");
$upd->execute([
  ":et" => $now,
  ":rm" => $repair,
  ":dm" => $downtime,
  ":id" => $logId
]);

// 🕒 Timeline
$timeline = $pdo->prepare("
  INSERT INTO maintenance_timeline (
    maintenance_log_id,
    event_type,
    note,
    created_by,
    created_at
  )
  VALUES (
    :maintenance_log_id,
    'REPAIR_SUBMITTED_FOR_APPROVAL',
    NULL,
    :created_by,
    :created_at
  )
");
$timeline->execute([
  ":maintenance_log_id" => $logId,
  ":created_by" => (int)$user["id"],
  ":created_at" => $now
]);

// 🧾 Audit
logAudit($pdo, (int)$user["id"], "SUBMIT_REPAIR_FOR_APPROVAL", "maintenance_logs", $logId, $old, [
  "status" => "awaiting_approval",
  "approval_status" => "pending",
  "repair_end_time" => $now,
  "repair_minutes" => $repair,
  "downtime_minutes" => $downtime
]);

//notification for database

    require_once __DIR__ . "/../helpers/notify.php";

    $stmt = $pdo->prepare("
          SELECT plate_number, model
          FROM vehicles
          WHERE id = ?
        ");
        $stmt->execute([$old["vehicle_id"]]);
        $veh = $stmt->fetch();

    $message = "📩 *MOREL FLEET MAINTENANCE*\n\n"
      . "🛠 *Repair Completed – Approval Required*\n\n"
      . "📌 Job ID: #{$logId}\n"
      . "🚗 Vehicle: {{$veh['plate_number']} ({$veh['model']})\n"
      . "👨‍🔧 Mechanic: {$user['name']}\n"
      . "📅 Submitted: " . date("d/m/Y H:i") . "\n\n"
      . "👉 Please review and approve or reject this repair.";

    // notify all managers
    notifyByRole($pdo, "manager", "JOB_APPROVAL", $message);

    // 🔥 auto-send
    file_get_contents("http://localhost:81/fleet/api/maintenance/process_notifications.php");

// ✅ Response
jsonResponse([
  "ok" => true,
  "message" => "Repair submitted for approval",
  "repair_minutes" => $repair,
  "downtime_minutes" => $downtime
]);