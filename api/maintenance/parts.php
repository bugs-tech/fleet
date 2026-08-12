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

$id = (int)($body["maintenance_log_id"] ?? 0);
$action = strtolower(trim($body["action"] ?? "")); // request | receive | clear

$partRequestId = (int)($body["part_request_id"] ?? 0);
$partName = trim($body["part_name"] ?? "");
$quantity = (int)($body["quantity"] ?? 1);
$urgency = strtolower(trim($body["urgency"] ?? "normal"));
$note = trim($body["note"] ?? "");

if ($id <= 0) {
  jsonResponse(["ok" => false, "message" => "maintenance_log_id required"], 400);
}

if (!in_array($action, ["request", "receive", "clear"], true)) {
  jsonResponse(["ok" => false, "message" => "action must be request/receive/clear"], 400);
}

$stmt = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id = :id LIMIT 1");
$stmt->execute([":id" => $id]);
$old = $stmt->fetch();

if (!$old) {
  jsonResponse(["ok" => false, "message" => "Maintenance log not found"], 404);
}

try {
  if ($action === "request") {
    if ($partName === "") {
      jsonResponse(["ok" => false, "message" => "part_name is required"], 400);
    }

    if ($quantity <= 0) {
      jsonResponse(["ok" => false, "message" => "quantity must be at least 1"], 400);
    }

    if (!in_array($urgency, ["low", "normal", "high", "critical"], true)) {
      $urgency = "normal";
    }

    $ins = $pdo->prepare("
      INSERT INTO maintenance_parts_requests (
        maintenance_log_id,
        requested_by,
        part_name,
        quantity,
        urgency,
        note,
        status,
        requested_at
      ) VALUES (
        :maintenance_log_id,
        :requested_by,
        :part_name,
        :quantity,
        :urgency,
        :note,
        'requested',
        NOW()
      )
    ");
    $ins->execute([
      ":maintenance_log_id" => $id,
      ":requested_by" => (int)$user["id"],
      ":part_name" => $partName,
      ":quantity" => $quantity,
      ":urgency" => $urgency,
      ":note" => $note ?: null,
    ]);

    $newPartRequestId = (int)$pdo->lastInsertId();
    
    // notification for database 

    require_once __DIR__ . "/../helpers/notify.php";

        $message = "⚠️ *MOREL FLEET MAINTENANCE*\n\n"
          . "🔩 *Parts Request Submitted*\n\n"
          . "🛠 Job ID: #{$id}\n"
          . "📦 Part: {$partName}\n"
          . "🔢 Quantity: {$quantity}\n"
          . "⚡ Urgency: {$urgency}\n"
          . "📅 Date: " . date("d/m/Y H:i") . "\n\n"
          . "👉 Manager action required.";

        // notify all managers
        notifyByRole($pdo, "manager", "PARTS_REQUEST", $message);

        

    $pdo->prepare("
      UPDATE maintenance_logs
      SET parts_required = 1, parts_requested_at = NOW()
      WHERE id = :id
    ")->execute([":id" => $id]);

    $timeline = $pdo->prepare("
      INSERT INTO maintenance_timeline (
        maintenance_log_id,
        event_type,
        note,
        created_by,
        created_at
      ) VALUES (
        :maintenance_log_id,
        'PARTS_REQUESTED',
        :note,
        :created_by,
        NOW()
      )
    ");
    $timeline->execute([
      ":maintenance_log_id" => $id,
      ":note" => "Requested part: {$partName} x{$quantity} ({$urgency})" . ($note ? " - {$note}" : ""),
      ":created_by" => (int)$user["id"],
    ]);

    logAudit($pdo, (int)$user["id"], "PARTS_REQUESTED", "maintenance_logs", $id, $old, [
      "part_request_id" => $newPartRequestId,
      "part_name" => $partName,
      "quantity" => $quantity,
      "urgency" => $urgency,
      "note" => $note,
    ]);

    jsonResponse([
      "ok" => true,
      "message" => "Parts requested successfully",
      "part_request_id" => $newPartRequestId
    ]);
  }

  if ($action === "receive") {
    if ($partRequestId <= 0) {
      jsonResponse(["ok" => false, "message" => "part_request_id is required for receive"], 400);
    }

    $req = $pdo->prepare("
      SELECT *
      FROM maintenance_parts_requests
      WHERE id = :id AND maintenance_log_id = :maintenance_log_id
      LIMIT 1
    ");
    $req->execute([
      ":id" => $partRequestId,
      ":maintenance_log_id" => $id
    ]);
    $partReq = $req->fetch();

    if (!$partReq) {
      jsonResponse(["ok" => false, "message" => "Part request not found"], 404);
    }

    $pdo->prepare("
      UPDATE maintenance_parts_requests
      SET
        status = 'received',
        received_at = NOW(),
        received_by = :received_by
      WHERE id = :id
    ")->execute([
      ":received_by" => (int)$user["id"],
      ":id" => $partRequestId
    ]);

    $checkPending = $pdo->prepare("
      SELECT COUNT(*) AS c
      FROM maintenance_parts_requests
      WHERE maintenance_log_id = :maintenance_log_id
        AND status = 'requested'
    ");
    $checkPending->execute([":maintenance_log_id" => $id]);
    $pendingCount = (int)($checkPending->fetch()["c"] ?? 0);

    if ($pendingCount === 0) {
      $pdo->prepare("
        UPDATE maintenance_logs
        SET parts_received_at = NOW()
        WHERE id = :id
      ")->execute([":id" => $id]);
    }

    $timeline = $pdo->prepare("
      INSERT INTO maintenance_timeline (
        maintenance_log_id,
        event_type,
        note,
        created_by,
        created_at
      ) VALUES (
        :maintenance_log_id,
        'PARTS_RECEIVED',
        :note,
        :created_by,
        NOW()
      )
    ");
    $timeline->execute([
      ":maintenance_log_id" => $id,
      ":note" => "Received part: {$partReq['part_name']} x{$partReq['quantity']}",
      ":created_by" => (int)$user["id"],
    ]);

    logAudit($pdo, (int)$user["id"], "PARTS_RECEIVED", "maintenance_logs", $id, $old, [
      "part_request_id" => $partRequestId,
      "part_name" => $partReq["part_name"],
      "quantity" => (int)$partReq["quantity"],
    ]);

    jsonResponse(["ok" => true, "message" => "Part marked as received"]);
  }

  // clear
  $pdo->prepare("
    UPDATE maintenance_logs
    SET parts_required = 0, parts_requested_at = NULL, parts_received_at = NULL
    WHERE id = :id
  ")->execute([":id" => $id]);

  $timeline = $pdo->prepare("
    INSERT INTO maintenance_timeline (
      maintenance_log_id,
      event_type,
      note,
      created_by,
      created_at
    ) VALUES (
      :maintenance_log_id,
      'PARTS_CLEARED',
      NULL,
      :created_by,
      NOW()
    )
  ");
  $timeline->execute([
    ":maintenance_log_id" => $id,
    ":created_by" => (int)$user["id"],
  ]);

  logAudit($pdo, (int)$user["id"], "PARTS_CLEARED", "maintenance_logs", $id, $old, [
    "parts_required" => 0
  ]);

  // 🔥 auto-send
        file_get_contents("http://localhost:81/fleet/api/maintenance/process_notifications.php");

  jsonResponse(["ok" => true, "message" => "Parts tracking cleared"]);

} catch (Throwable $e) {
  jsonResponse([
    "ok" => false,
    "message" => "Server error",
    "error" => $e->getMessage()
  ], 500);
}