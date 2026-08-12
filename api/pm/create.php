<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$data = json_decode(file_get_contents("php://input"), true) ?? [];

$vehicleId = (int)($data["vehicle_id"] ?? 0);
$title = trim($data["title"] ?? "");
$description = trim($data["description"] ?? "");
$intervalType = trim($data["interval_type"] ?? "");
$intervalValue = (int)($data["interval_value"] ?? 0);

$lastServiceDate = trim($data["last_service_date"] ?? "");
$lastServiceKm = isset($data["last_service_km"]) && $data["last_service_km"] !== "" ? (int)$data["last_service_km"] : null;

$remindDaysBefore = (int)($data["remind_days_before"] ?? 7);
$autoCreateJob = !empty($data["auto_create_job"]) ? 1 : 0;

if ($vehicleId <= 0) jsonResponse(["ok"=>false,"message"=>"vehicle_id required"], 400);
if ($title === "") jsonResponse(["ok"=>false,"message"=>"title required"], 400);
if (!in_array($intervalType, ["days","km"], true)) jsonResponse(["ok"=>false,"message"=>"interval_type must be days or km"], 400);
if ($intervalValue <= 0) jsonResponse(["ok"=>false,"message"=>"interval_value must be > 0"], 400);

$stmt = $pdo->prepare("SELECT id, current_km FROM vehicles WHERE id = :id AND is_deleted = 0 LIMIT 1");
$stmt->execute([":id"=>$vehicleId]);
$vehicle = $stmt->fetch();
if (!$vehicle) jsonResponse(["ok"=>false,"message"=>"Vehicle not found"], 404);

$nextDueDate = null;
$nextDueKm = null;

if ($intervalType === "days") {
  if ($lastServiceDate === "") {
    $lastServiceDate = date("Y-m-d");
  }
  $nextDueDate = date("Y-m-d", strtotime($lastServiceDate . " +{$intervalValue} days"));
} else {
  if ($lastServiceKm === null) {
    $lastServiceKm = $vehicle["current_km"] !== null ? (int)$vehicle["current_km"] : 0;
  }
  $nextDueKm = $lastServiceKm + $intervalValue;
}

$insert = $pdo->prepare("
  INSERT INTO pm_plans (
    vehicle_id, title, description,
    interval_type, interval_value,
    last_service_date, last_service_km,
    next_due_date, next_due_km,
    remind_days_before, auto_create_job,
    status, created_by, created_at, updated_at
  ) VALUES (
    :vehicle_id, :title, :description,
    :interval_type, :interval_value,
    :last_service_date, :last_service_km,
    :next_due_date, :next_due_km,
    :remind_days_before, :auto_create_job,
    'active', :created_by, NOW(), NOW()
  )
");
$insert->execute([
  ":vehicle_id" => $vehicleId,
  ":title" => $title,
  ":description" => $description !== "" ? $description : null,
  ":interval_type" => $intervalType,
  ":interval_value" => $intervalValue,
  ":last_service_date" => $lastServiceDate !== "" ? $lastServiceDate : null,
  ":last_service_km" => $lastServiceKm,
  ":next_due_date" => $nextDueDate,
  ":next_due_km" => $nextDueKm,
  ":remind_days_before" => $remindDaysBefore,
  ":auto_create_job" => $autoCreateJob,
  ":created_by" => (int)$user["id"],
]);

jsonResponse([
  "ok" => true,
  "message" => "PM plan created",
  "id" => (int)$pdo->lastInsertId(),
  "next_due_date" => $nextDueDate,
  "next_due_km" => $nextDueKm
]);