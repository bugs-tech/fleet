<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$data = json_decode(file_get_contents("php://input"), true) ?? [];

$pmPlanId = (int)($data["pm_plan_id"] ?? 0);
$performedDate = trim($data["performed_date"] ?? date("Y-m-d"));
$performedKm = isset($data["performed_km"]) && $data["performed_km"] !== "" ? (int)$data["performed_km"] : null;
$notes = trim($data["notes"] ?? "");
$maintenanceLogId = isset($data["maintenance_log_id"]) && $data["maintenance_log_id"] !== "" ? (int)$data["maintenance_log_id"] : null;

if ($pmPlanId <= 0) jsonResponse(["ok"=>false,"message"=>"pm_plan_id required"], 400);

$stmt = $pdo->prepare("
  SELECT p.*, v.current_km
  FROM pm_plans p
  JOIN vehicles v ON v.id = p.vehicle_id
  WHERE p.id = :id
  LIMIT 1
");
$stmt->execute([":id" => $pmPlanId]);
$plan = $stmt->fetch();
if (!$plan) jsonResponse(["ok"=>false,"message"=>"PM plan not found"], 404);

if ($plan["interval_type"] === "km" && $performedKm === null) {
  $performedKm = $plan["current_km"] !== null ? (int)$plan["current_km"] : 0;
}

$nextDueDate = null;
$nextDueKm = null;

if ($plan["interval_type"] === "days") {
  $nextDueDate = date("Y-m-d", strtotime($performedDate . " +{$plan["interval_value"]} days"));
} else {
  $baseKm = $performedKm ?? 0;
  $nextDueKm = $baseKm + (int)$plan["interval_value"];
}

$pdo->beginTransaction();

try {
  $ins = $pdo->prepare("
    INSERT INTO pm_executions (
      pm_plan_id, vehicle_id, performed_by, performed_date,
      performed_km, notes, maintenance_log_id, created_at
    ) VALUES (
      :pm_plan_id, :vehicle_id, :performed_by, :performed_date,
      :performed_km, :notes, :maintenance_log_id, NOW()
    )
  ");
  $ins->execute([
    ":pm_plan_id" => $pmPlanId,
    ":vehicle_id" => (int)$plan["vehicle_id"],
    ":performed_by" => (int)$user["id"],
    ":performed_date" => $performedDate,
    ":performed_km" => $performedKm,
    ":notes" => $notes !== "" ? $notes : null,
    ":maintenance_log_id" => $maintenanceLogId,
  ]);

  $upd = $pdo->prepare("
    UPDATE pm_plans
    SET
      last_service_date = :last_service_date,
      last_service_km = :last_service_km,
      next_due_date = :next_due_date,
      next_due_km = :next_due_km,
      updated_at = NOW()
    WHERE id = :id
  ");
  $upd->execute([
    ":last_service_date" => $performedDate,
    ":last_service_km" => $performedKm,
    ":next_due_date" => $nextDueDate,
    ":next_due_km" => $nextDueKm,
    ":id" => $pmPlanId,
  ]);

  if ($performedKm !== null) {
    $veh = $pdo->prepare("
      UPDATE vehicles
      SET current_km = :current_km, last_km_update_at = NOW()
      WHERE id = :id
    ");
    $veh->execute([
      ":current_km" => $performedKm,
      ":id" => (int)$plan["vehicle_id"],
    ]);
  }

  $pdo->commit();

  jsonResponse([
    "ok" => true,
    "message" => "PM marked as done",
    "next_due_date" => $nextDueDate,
    "next_due_km" => $nextDueKm
  ]);
} catch (Throwable $e) {
  $pdo->rollBack();
  jsonResponse(["ok"=>false,"message"=>$e->getMessage()], 500);
}