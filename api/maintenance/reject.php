<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin", "manager"]);

$body = json_decode(file_get_contents("php://input"), true);

$logId = (int)($body["maintenance_log_id"] ?? 0);
$reason = trim($body["reason"] ?? "");

if ($logId <= 0) {
  jsonResponse(["ok" => false, "message" => "maintenance_log_id required"], 400);
}

if ($reason === "") {
  jsonResponse(["ok" => false, "message" => "Rejection reason is required"], 400);
}

// Fetch job
$stmt = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id = :id LIMIT 1");
$stmt->execute([":id" => $logId]);
$old = $stmt->fetch();

if (!$old) {
  jsonResponse(["ok" => false, "message" => "Maintenance job not found"], 404);
}

// Only reject if awaiting approval
if ($old["status"] !== "awaiting_approval") {
  jsonResponse([
    "ok" => false,
    "message" => "Only jobs awaiting approval can be rejected"
  ], 409);
}

$pdo->beginTransaction();

try {
  // 1. Update maintenance log → back to mechanic
  $upd = $pdo->prepare("
    UPDATE maintenance_logs
    SET
      status = 'in_progress',
      approval_status = 'rejected',
      approval_comment = :reason,
      approved_by = :approved_by,
      approved_at = NOW(),
      updated_at = NOW()
    WHERE id = :id
  ");
  $upd->execute([
    ":reason" => $reason,
    ":approved_by" => (int)$user["id"],
    ":id" => $logId
  ]);

  // 2. Timeline log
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
      'REPAIR_REJECTED',
      :note,
      :created_by,
      NOW()
    )
  ");
  $timeline->execute([
    ":maintenance_log_id" => $logId,
    ":note" => $reason,
    ":created_by" => (int)$user["id"]
  ]);

  // 3. Keep vehicle UNDER REPAIR
  $pdo->prepare("
    UPDATE vehicles
    SET status = 'under_repair'
    WHERE id = :v
  ")->execute([":v" => $old["vehicle_id"]]);

  // 4. Audit log
  logAudit($pdo, (int)$user["id"], "REJECT_REPAIR", "maintenance_logs", $logId, $old, [
    "status" => "in_progress",
    "approval_status" => "rejected",
    "reason" => $reason
  ]);

  $pdo->commit();

  jsonResponse([
    "ok" => true,
    "message" => "Repair rejected and sent back to mechanic"
  ]);

} catch (Throwable $e) {
  $pdo->rollBack();
  jsonResponse(["ok" => false, "message" => $e->getMessage()], 500);
}