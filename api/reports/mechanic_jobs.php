<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$from = $_GET["from"] ?? null;
$to = $_GET["to"] ?? null;
$mechanicId = isset($_GET["mechanic_id"]) && $_GET["mechanic_id"] !== ""
  ? (int)$_GET["mechanic_id"]
  : null;

if (!$from || !$to) {
  jsonResponse(["ok"=>false,"message"=>"from and to dates required"],400);
}

// Normalize
$start = date("Y-m-d 00:00:00", strtotime($from));
$end   = date("Y-m-d 23:59:59", strtotime($to));

$sql = "
  SELECT
    ml.id,
    ml.vehicle_id,
    ml.issue_title,
    ml.status,
    ml.arrival_time,
    ml.repair_start_time,
    ml.repair_end_time,
    ml.repair_minutes,
    ml.quality_rating,
    v.plate_number,
    v.model,
    u.name AS mechanic_name
  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id
  LEFT JOIN users u ON u.id = ml.mechanic_id
  WHERE ml.arrival_time BETWEEN :start AND :end
";

$params = [
  ":start" => $start,
  ":end" => $end
];

if ($mechanicId !== null) {
  $sql .= " AND ml.mechanic_id = :mechanic_id";
  $params[":mechanic_id"] = $mechanicId;
}

$sql .= " ORDER BY ml.arrival_time DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll();

jsonResponse([
  "ok" => true,
  "period" => [
    "from" => $start,
    "to" => $end
  ],
  "count" => count($data),
  "data" => $data
]);