<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["mechanic"]);

$body = json_decode(file_get_contents("php://input"), true);
$logId = (int)($body["maintenance_log_id"] ?? 0);

if ($logId <= 0) {
  jsonResponse(["ok" => false, "message" => "maintenance_log_id is required"], 400);
}

$stmt = $pdo->prepare("
  SELECT ml.*, v.plate_number
  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id
  WHERE ml.id = :id
  LIMIT 1
");
$stmt->execute([":id" => $logId]);
$log = $stmt->fetch();

if (!$log) {
  jsonResponse(["ok" => false, "message" => "Maintenance log not found"], 404);
}

if ($log["status"] !== "pending") {
  jsonResponse(["ok" => false, "message" => "Only pending repairs can be started"], 409);
}

$currentUserId = (int)$user["id"];
$currentRole = $user["role"];
$assignedMechanicId = $log["mechanic_id"] !== null ? (int)$log["mechanic_id"] : null;

try {
  // If mechanic starts an unassigned job, auto-assign it to them
  if ($currentRole === "mechanic" && $assignedMechanicId === null) {
    $assign = $pdo->prepare("
      UPDATE maintenance_logs
      SET mechanic_id = :mechanic_id
      WHERE id = :id
    ");
    $assign->execute([
      ":mechanic_id" => $currentUserId,
      ":id" => $logId
    ]);

    $assignedMechanicId = $currentUserId;
  }

  // If mechanic starts an assigned job, it must be assigned to them
  if ($currentRole === "mechanic" && $assignedMechanicId !== $currentUserId) {
    jsonResponse(["ok" => false, "message" => "You are not assigned to this repair"], 403);
  }

  
  $start = $pdo->prepare("
    UPDATE maintenance_logs
    SET
      status = 'in_progress',
      repair_start_time = NOW(),
      updated_at = NOW()
    WHERE id = :id
  ");
  $start->execute([":id" => $logId]);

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
      'REPAIR_STARTED',
      :note,
      :created_by,
      NOW()
    )
  ");
  $timeline->execute([
    ":maintenance_log_id" => $logId,
    ":note" => $currentRole === "mechanic" && $log["mechanic_id"] === null
      ? "Repair started and auto-assigned to mechanic."
      : "Repair started.",
    ":created_by" => $currentUserId,
  ]);

  logAudit($pdo, $currentUserId, "START_REPAIR", "maintenance_logs", $logId, null, [
    "vehicle_id" => (int)$log["vehicle_id"],
    "plate_number" => $log["plate_number"],
    "mechanic_id" => $assignedMechanicId,
  ]);

  jsonResponse([
    "ok" => true,
    "message" => "Repair started successfully",
    "maintenance_log_id" => $logId,
    "mechanic_id" => $assignedMechanicId,
  ]);

} catch (Throwable $e) {
  jsonResponse([
    "ok" => false,
    "message" => "Server error",
    "error" => $e->getMessage()
  ], 500);
}