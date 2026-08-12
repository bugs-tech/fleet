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

$id = (int)($body["id"] ?? 0);
if ($id <= 0) {
  jsonResponse(["ok" => false, "message" => "id is required"], 400);
}

$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id AND is_deleted = 0 LIMIT 1");
$stmt->execute([":id" => $id]);
$old = $stmt->fetch();

if (!$old) {
  jsonResponse(["ok" => false, "message" => "Vehicle not found"], 404);
}

$internalCode = array_key_exists("internal_code", $body)
  ? strtoupper(trim($body["internal_code"]))
  : $old["internal_code"];

$plate = array_key_exists("plate_number", $body)
  ? strtoupper(trim($body["plate_number"]))
  : $old["plate_number"];

$brand = array_key_exists("brand", $body)
  ? trim($body["brand"])
  : $old["brand"];

$model = array_key_exists("model", $body)
  ? trim($body["model"])
  : $old["model"];

$chassisNumber = array_key_exists("chassis_number", $body)
  ? strtoupper(trim($body["chassis_number"]))
  : $old["chassis_number"];

$color = array_key_exists("color", $body)
  ? trim($body["color"])
  : $old["color"];

$type = array_key_exists("vehicle_type", $body)
  ? trim($body["vehicle_type"])
  : $old["vehicle_type"];

$status = $body["status"] ?? $old["status"];

$allowedStatus = ["available", "under_repair", "waiting_parts"];
if (!in_array($status, $allowedStatus, true)) {
  jsonResponse(["ok" => false, "message" => "Invalid status"], 400);
}

$allowedTypes = ["tractor", "remorque"];
if ($type && !in_array($type, $allowedTypes, true)) {
  jsonResponse(["ok" => false, "message" => "Invalid vehicle_type"], 400);
}

try {
  $upd = $pdo->prepare("
    UPDATE vehicles
    SET
      internal_code = :internal_code,
      plate_number = :plate_number,
      brand = :brand,
      model = :model,
      chassis_number = :chassis_number,
      color = :color,
      vehicle_type = :vehicle_type,
      status = :status
    WHERE id = :id
  ");

  $upd->execute([
    ":internal_code" => $internalCode ?: null,
    ":plate_number" => $plate,
    ":brand" => $brand ?: null,
    ":model" => $model ?: null,
    ":chassis_number" => $chassisNumber ?: null,
    ":color" => $color ?: null,
    ":vehicle_type" => $type ?: null,
    ":status" => $status,
    ":id" => $id
  ]);

  logAudit($pdo, (int)$user["id"], "UPDATE_VEHICLE", "vehicles", $id, $old, [
    "internal_code" => $internalCode,
    "plate_number" => $plate,
    "brand" => $brand,
    "model" => $model,
    "chassis_number" => $chassisNumber,
    "color" => $color,
    "vehicle_type" => $type,
    "status" => $status
  ]);

  jsonResponse(["ok" => true, "message" => "Vehicle updated"]);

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