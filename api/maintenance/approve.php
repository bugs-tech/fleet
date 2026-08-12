<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

date_default_timezone_set("Africa/Douala");

$user = requireAuth($pdo);
requireRole($user, ["admin", "manager"]);

$data = json_decode(file_get_contents("php://input"), true) ?? [];

$maintenanceLogId = (int)($data["maintenance_log_id"] ?? 0);
$approvalStatus   = trim($data["approval_status"] ?? "");
$approvalComment  = trim($data["approval_comment"] ?? "");

// ⭐ NEW: rating
$rating = isset($data["quality_rating"]) ? (int)$data["quality_rating"] : null;

if ($maintenanceLogId <= 0) {
  jsonResponse(["ok" => false, "message" => "maintenance_log_id required"], 400);
}

if (!in_array($approvalStatus, ["approved", "rejected"], true)) {
  jsonResponse(["ok" => false, "message" => "approval_status must be approved or rejected"], 400);
}

// ❌ Require comment if rejected
if ($approvalStatus === "rejected" && $approvalComment === "") {
  jsonResponse(["ok" => false, "message" => "Rejection reason is required"], 400);
}

// ⭐ Require rating if approved
if ($approvalStatus === "approved" && ($rating < 1 || $rating > 5)) {
  jsonResponse(["ok" => false, "message" => "Rating (1–5 stars) is required when approving"], 400);
}

$check = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id = :id LIMIT 1");
$check->execute([":id" => $maintenanceLogId]);
$job = $check->fetch();

if (!$job) {
  jsonResponse(["ok" => false, "message" => "Maintenance job not found"], 404);
}

if ($job["status"] !== "awaiting_approval") {
  jsonResponse(["ok" => false, "message" => "Only jobs awaiting approval can be reviewed"], 409);
}

$pdo->beginTransaction();

try {
  $now = date("Y-m-d H:i:s");

  if ($approvalStatus === "approved") {

    // ✅ APPROVE FLOW
    $upd = $pdo->prepare("
      UPDATE maintenance_logs
      SET
        status = 'completed',
        approval_status = 'approved',
        approved_by = :approved_by,
        approved_at = :approved_at,
        approval_comment = :approval_comment,

        -- 🔥 FIXED: exact approval time
        exit_time = :exit_time,

        -- ⭐ NEW RATING
        quality_rating = :rating,
        rated_by = :rated_by,
        rated_at = :rated_at,

        updated_at = :updated_at
      WHERE id = :id
    ");

    $upd->execute([
      ":approved_by" => (int)$user["id"],
      ":approved_at" => $now,
      ":approval_comment" => $approvalComment !== "" ? $approvalComment : null,
      ":exit_time" => $now,

      ":rating" => $rating,
      ":rated_by" => (int)$user["id"],
      ":rated_at" => $now,

      ":updated_at" => $now,
      ":id" => $maintenanceLogId,
    ]);

    // ✅ Vehicle becomes available
    $veh = $pdo->prepare("
      UPDATE vehicles
      SET status = 'available'
      WHERE id = :vehicle_id
    ");
    $veh->execute([
      ":vehicle_id" => (int)$job["vehicle_id"]
    ]);

    $eventType = "REPAIR_APPROVED";

  } else {

    // ❌ REJECT FLOW
    $upd = $pdo->prepare("
      UPDATE maintenance_logs
      SET
        status = 'in_progress',
        approval_status = 'rejected',
        approved_by = :approved_by,
        approved_at = :approved_at,
        approval_comment = :approval_comment,
        updated_at = :updated_at
      WHERE id = :id
    ");

    $upd->execute([
      ":approved_by" => (int)$user["id"],
      ":approved_at" => $now,
      ":approval_comment" => $approvalComment,
      ":updated_at" => $now,
      ":id" => $maintenanceLogId,
    ]);

    // Keep vehicle under repair
    $veh = $pdo->prepare("
      UPDATE vehicles
      SET status = 'under_repair'
      WHERE id = :vehicle_id
    ");
    $veh->execute([
      ":vehicle_id" => (int)$job["vehicle_id"]
    ]);

    $eventType = "REPAIR_REJECTED";
  }

  // Timeline
  $ins = $pdo->prepare("
    INSERT INTO maintenance_timeline (maintenance_log_id, event_type, note, created_by, created_at)
    VALUES (:maintenance_log_id, :event_type, :note, :created_by, :created_at)
  ");
  $ins->execute([
    ":maintenance_log_id" => $maintenanceLogId,
    ":event_type" => $eventType,
    ":note" => $approvalComment !== "" ? $approvalComment : null,
    ":created_by" => (int)$user["id"],
    ":created_at" => $now,
  ]);

  // Audit
  logAudit($pdo, (int)$user["id"], strtoupper($eventType), "maintenance_logs", $maintenanceLogId, $job, [
    "approval_status" => $approvalStatus,
    "approval_comment" => $approvalComment !== "" ? $approvalComment : null,
    "rating" => $rating,
    "final_status" => $approvalStatus === "approved" ? "completed" : "in_progress"
  ]);

  $pdo->commit();

  //notification for database

  require_once __DIR__ . "/../helpers/notify.php";

            // 🔍 Get mechanic + vehicle info
            $stmt = $pdo->prepare("
              SELECT m.mechanic_id, u.phone, u.name
              FROM maintenance_logs m
              LEFT JOIN users u ON m.mechanic_id = u.id
              WHERE m.id = ?
            ");
            $stmt->execute([$maintenanceLogId]);
            $row = $stmt->fetch();

            if ($approvalStatus === "approved") {

              if ($row && $row["phone"]) {
                createNotification(
                  $pdo,
                  $row["mechanic_id"],
                  "JOB_APPROVED",
                  "✅ *MOREL FLEET MAINTENANCE*\n\n"
                  . "✔️ *Repair Approved & Closed*\n\n"
                  . "📌 Job ID: #{$maintenanceLogId}\n"
                  . "📅 Approved: " . date("d/m/Y H:i") . "\n"
                  . "⭐ Rating: {$rating}/5\n\n"
                  . "🎉 Excellent work! The job has been successfully completed.",
                  $row["phone"]
                );
              }

            } else {

              // ❌ REJECTED → notify assigned mechanic OR all mechanics if none assigned

              if ($row && $row["phone"]) {

                createNotification(
                  $pdo,
                  $row["mechanic_id"],
                  "JOB_REJECTED",
                  "❌ *MOREL FLEET MAINTENANCE*\n\n"
                  . "⚠️ *Repair Rejected*\n\n"
                  . "📌 Job ID: #{$maintenanceLogId}\n"
                  . "📅 Reviewed: " . date("d/m/Y H:i") . "\n"
                  . "📝 Reason:\n{$approvalComment}\n\n"
                  . "🔧 Please review the issue and continue the repair process.",
                  $row["phone"]
                );

              } else {
                // 🔥 NO MECHANIC → notify ALL mechanics
                notifyByRole(
                  $pdo,
                  "mechanic",
                  "JOB_REJECTED",
                  "❌ *MOREL FLEET MAINTENANCE*\n\n"
                  . "⚠️ *Repair Rejected*\n\n"
                  . "📌 Job ID: #{$maintenanceLogId}\n"
                  . "📅 Reviewed: " . date("d/m/Y H:i") . "\n"
                  . "📝 Reason:\n{$approvalComment}\n\n"
                  . "🔧 A mechanic needs to take over this job."
                );
              }
            }

            // 🔥 send immediately
            file_get_contents("http://localhost:81/fleet/api/maintenance/process_notifications.php");

  jsonResponse([
    "ok" => true,
    "message" => $approvalStatus === "approved"
      ? "Repair approved, rated and closed"
      : "Repair rejected and returned to mechanic",
    "approval_status" => $approvalStatus
  ]);

} catch (Throwable $e) {
  $pdo->rollBack();
  jsonResponse(["ok" => false, "message" => $e->getMessage()], 500);
}