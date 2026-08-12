<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

// Params
$status = strtolower(trim($_GET["status"] ?? "active"));
$from = trim($_GET["from"] ?? "");
$to   = trim($_GET["to"] ?? "");
$vehicleId = (int)($_GET["vehicle_id"] ?? 0);
$mechanicId = (int)($_GET["mechanic_id"] ?? 0);
$page  = max(1, (int)($_GET["page"] ?? 1));
$limit = (int)($_GET["limit"] ?? 20);

if ($limit < 1) $limit = 20;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

// ✅ FIX: define BEFORE using
$where = [];
$params = [];

// Date filter
if (!empty($from) && !empty($to)) {
  $where[] = "ml.arrival_time >= :from AND ml.arrival_time <= :to";
  $params[":from"] = $from . " 00:00:00";
  $params[":to"]   = $to . " 23:59:59";
}

// Filters
if ($vehicleId > 0) {
  $where[] = "ml.vehicle_id = :vehicle_id";
  $params[":vehicle_id"] = $vehicleId;
}

if ($mechanicId > 0) {
  $where[] = "ml.mechanic_id = :mechanic_id";
  $params[":mechanic_id"] = $mechanicId;
}

// Status filter
if ($status === "active") {
  $where[] = "ml.status IN ('pending','in_progress','awaiting_approval')";
} elseif (in_array($status, ["pending","in_progress","awaiting_approval","completed","cancelled"], true)) {
  $where[] = "ml.status = :status";
  $params[":status"] = $status;
} elseif ($status === "all") {
  // no filter
} else {
  jsonResponse(["ok"=>false,"message"=>"Invalid status filter"], 400);
}

// Mechanic restriction
if ($user["role"] === "mechanic") {
  $where[] = "(ml.mechanic_id = :me OR (ml.mechanic_id IS NULL AND ml.status='pending'))";
  $params[":me"] = (int)$user["id"];
}

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Count
$countSql = "
  SELECT COUNT(*) AS total
  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id AND v.is_deleted = 0
  LEFT JOIN users mech ON mech.id = ml.mechanic_id
  LEFT JOIN users approver ON approver.id = ml.approved_by
  $whereSql
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total = (int)($countStmt->fetch()["total"] ?? 0);

// ✅ MAIN DATA QUERY (FIXED)
$dataSql = "
  SELECT
    ml.id,
    ml.vehicle_id,
    v.plate_number,
    v.model AS vehicle_model,
    v.vehicle_type,

    ml.mechanic_id,
    mech.name AS mechanic_name,

    -- ✅ APPROVAL DATA
    ml.approval_status,
    ml.approval_comment,
    ml.approved_at,
    ml.approved_by,
    approver.name AS approved_by_name,

    ml.issue_title,
    ml.issue_description,
    ml.priority,
    ml.status,

    ml.arrival_time,
    ml.repair_start_time,
    ml.repair_end_time,
    ml.exit_time,

    ml.idle_minutes,
    ml.repair_minutes,
    ml.downtime_minutes,

    ml.quality_rating,
    ml.quality_comment,

    ml.expected_repair_minutes,
    ml.delay_reason,
    ml.parts_required,
    ml.parts_requested_at,
    ml.parts_received_at,

    ml.created_at,
    ml.updated_at

  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id AND v.is_deleted = 0
  LEFT JOIN users mech ON mech.id = ml.mechanic_id
  LEFT JOIN users approver ON approver.id = ml.approved_by

  $whereSql
  ORDER BY ml.id DESC
  LIMIT $limit OFFSET $offset
";

$dataStmt = $pdo->prepare($dataSql);
$dataStmt->execute($params);
$rows = $dataStmt->fetchAll();

// Response
jsonResponse([
  "ok" => true,
  "filters" => [
    "status" => $status,
    "from" => $from,
    "to" => $to,
    "vehicle_id" => $vehicleId ?: null,
    "mechanic_id" => $mechanicId ?: null,
    "page" => $page,
    "limit" => $limit
  ],
  "pagination" => [
    "total" => $total,
    "page" => $page,
    "limit" => $limit,
    "pages" => $limit > 0 ? (int) ceil($total / $limit) : 0
  ],
  "data" => $rows
]);