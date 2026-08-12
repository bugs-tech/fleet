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

$internalCode  = strtoupper(trim($body["internal_code"] ?? ""));
$plate         = strtoupper(trim($body["plate_number"] ?? ""));
$brand         = trim($body["brand"] ?? "");
$model         = trim($body["model"] ?? "");
$chassisNumber = strtoupper(trim($body["chassis_number"] ?? ""));
$color         = trim($body["color"] ?? "");
$type          = trim($body["vehicle_type"] ?? "");
$status        = $body["status"] ?? "available";

if (!$plate) {
  jsonResponse(["ok" => false, "message" => "plate_number is required"], 400);
}

$allowedStatus = ["available", "under_repair", "waiting_parts"];
if (!in_array($status, $allowedStatus, true)) {
  jsonResponse(["ok" => false, "message" => "Invalid status"], 400);
}

$allowedTypes = ["tractor", "remorque"];
if ($type && !in_array($type, $allowedTypes, true)) {
  jsonResponse(["ok" => false, "message" => "Invalid vehicle_type"], 400);
}

try {
  $stmt = $pdo->prepare("
    INSERT INTO vehicles (
      internal_code,
      plate_number,
      brand,
      model,
      chassis_number,
      color,
      vehicle_type,
      status
    )
    VALUES (
      :internal_code,
      :plate_number,
      :brand,
      :model,
      :chassis_number,
      :color,
      :vehicle_type,
      :status
    )
  ");

  $stmt->execute([
    ":internal_code" => $internalCode ?: null,
    ":plate_number" => $plate,
    ":brand" => $brand ?: null,
    ":model" => $model ?: null,
    ":chassis_number" => $chassisNumber ?: null,
    ":color" => $color ?: null,
    ":vehicle_type" => $type ?: null,
    ":status" => $status
  ]);

  $id = (int)$pdo->lastInsertId();

  logAudit($pdo, (int)$user["id"], "CREATE_VEHICLE", "vehicles", $id, null, [
    "internal_code" => $internalCode,
    "plate_number" => $plate,
    "brand" => $brand,
    "model" => $model,
    "chassis_number" => $chassisNumber,
    "color" => $color,
    "vehicle_type" => $type,
    "status" => $status
  ]);

  jsonResponse(["ok" => true, "message" => "Vehicle created", "id" => $id], 201);

} catch (Throwable $e) {
  if (str_contains(strtolower($e->getMessage()), "duplicate")) {
    jsonResponse(["ok" => false, "message" => "plate_number or chassis_number already exists"], 409);
  }

  jsonResponse([
    "ok" => false,
    "message" => "Server error",
    "error" => $e->getMessage()
  ], 500);
}