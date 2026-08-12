<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin", "manager", "mechanic"]);

$body = json_decode(file_get_contents("php://input"), true);

$vehicleId   = (int)($body["vehicle_id"] ?? 0);
$mechanicId  = isset($body["mechanic_id"]) && $body["mechanic_id"] !== ""
  ? (int)$body["mechanic_id"]
  : null;

$issueTitle  = trim($body["issue_title"] ?? "");
$issueDesc   = trim($body["issue_description"] ?? "");
$arrivalTime = null; // we won't use PHP time anymore

// ✅ Get priority from frontend (default = normal)
$priority = strtolower(trim($body["priority"] ?? "normal"));

// ✅ Validate allowed values
$allowedPriorities = ["low", "normal", "high", "critical"];

if (!in_array($priority, $allowedPriorities, true)) {
  $priority = "normal"; // fallback if invalid
}

if ($vehicleId <= 0) {
  jsonResponse(["ok" => false, "message" => "vehicle_id is required"], 400);
}

$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id AND is_deleted = 0 LIMIT 1");
$stmt->execute([":id" => $vehicleId]);
$veh = $stmt->fetch();

if (!$veh) {
  jsonResponse(["ok" => false, "message" => "Vehicle not found"], 404);
}

// Validate mechanic
if ($mechanicId !== null) {
  $m = $pdo->prepare("SELECT id, role, status FROM users WHERE id = :id LIMIT 1");
  $m->execute([":id" => $mechanicId]);
  $mech = $m->fetch();

  if (!$mech || $mech["role"] !== "mechanic" || $mech["status"] !== "active") {
    jsonResponse(["ok" => false, "message" => "Selected mechanic is invalid"], 400);
  }
}

try {
  $ins = $pdo->prepare("
    INSERT INTO maintenance_logs (
      vehicle_id,
      mechanic_id,
      issue_title,
      issue_description,
      priority,
      status,
      arrival_time
    )
    VALUES (
      :vehicle_id,
      :mechanic_id,
      :issue_title,
      :issue_description,
      :priority,
      'pending',
      NOW()
    )
  ");

  $ins->execute([
    ":vehicle_id" => $vehicleId,
    ":mechanic_id" => $mechanicId,
    ":issue_title" => $issueTitle ?: null,
    ":issue_description" => $issueDesc ?: null,
    ":priority" => $priority, // ✅ FIXED
    
  ]);

  $logId = (int)$pdo->lastInsertId();

  //notification system for database
  require_once __DIR__ . "/../helpers/notify.php";

      // build message
      $message = "🚨 *MOREL FLEET MAINTENANCE*\n\n"
          . "🔧 *New Incident Created*\n\n"
          . "🚗 Vehicle: {$veh['plate_number']} ({$veh['model']})\n"
          . "📝 Issue: {$issueTitle}\n"
          . "⚡ Priority: {$priority}\n"
          . "👤 Assigned: " . ($mechanicId ? "Assigned Mechanic" : "Not assigned") . "\n"
          . "📅 Date: " . date("d/m/Y H:i") . "\n\n"
          . "👉 Please check the system for details.";

      // if assigned → notify that mechanic
      if ($mechanicId) {
        $stmt = $pdo->prepare("SELECT id, phone FROM users WHERE id=?");
        $stmt->execute([$mechanicId]);
        $m = $stmt->fetch();

        if ($m && $m["phone"]) {
          createNotification($pdo, $m["id"], "INCIDENT", $message, $m["phone"]);
        }

      } else {
        // no mechanic → notify all mechanics
        notifyByRole($pdo, "mechanic", "INCIDENT", $message);
      }

      


  // Timeline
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
      'ARRIVAL',
      :note,
      :created_by,
      NOW()
    )
  ");

  $timeline->execute([
    ":maintenance_log_id" => $logId,
    ":note" => $issueDesc ?: null,
    ":created_by" => (int)$user["id"],
  ]);

  // Vehicle status
  $pdo->prepare("
    UPDATE vehicles
    SET status = 'under_repair'
    WHERE id = :id
  ")->execute([":id" => $vehicleId]);

  // Audit
  logAudit($pdo, (int)$user["id"], "LOG_ARRIVAL", "maintenance_logs", $logId, null, [
    "vehicle_id" => $vehicleId,
    "mechanic_id" => $mechanicId,
    "arrival_time" => $arrivalTime,
    "priority" => $priority
  ]);

    // 🔥 auto-send immediately
      file_get_contents("http://localhost:81/fleet/api/maintenance/process_notifications.php");

  jsonResponse([
    "ok" => true,
    "message" => "Arrival logged",
    "maintenance_log_id" => $logId
  ], 201);

} catch (Throwable $e) {
  if (str_contains(strtolower($e->getMessage()), "duplicate")) {
    jsonResponse([
      "ok" => false,
      "message" => "This vehicle already has an active repair."
    ], 409);
  }

  
  jsonResponse([
    "ok" => false,
    "message" => "Server error",
    "error" => $e->getMessage()
  ], 500);
}