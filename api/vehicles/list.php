<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin", "manager", "mechanic"]);

$stmt = $pdo->query("
  SELECT
    id,
    internal_code,
    plate_number,
    brand,
    model,
    chassis_number,
    color,
    vehicle_type,
    status,
    current_km,
    last_km_update_at,
    created_at,
    updated_at
  FROM vehicles
  WHERE is_deleted = 0
  ORDER BY id DESC
");

$rows = $stmt->fetchAll();

jsonResponse(["ok" => true, "data" => $rows]);