<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

// Filters:
// ?q=search
// ?action=CREATE_USER
// ?user_id=1
// ?entity_type=vehicles
// ?entity_id=2
// ?from=YYYY-MM-DD
// ?to=YYYY-MM-DD
// ?page=1&limit=25

$q = trim($_GET["q"] ?? "");
$action = trim($_GET["action"] ?? "");
$userId = (int)($_GET["user_id"] ?? 0);
$entityType = trim($_GET["entity_type"] ?? "");
$entityId = (int)($_GET["entity_id"] ?? 0);

$from = trim($_GET["from"] ?? "");
$to = trim($_GET["to"] ?? "");

$page  = max(1, (int)($_GET["page"] ?? 1));
$limit = (int)($_GET["limit"] ?? 25);
if ($limit < 1) $limit = 25;
if ($limit > 100) $limit = 100;
$offset = ($page - 1) * $limit;

// Default date range = last 30 days
if (!$from || !$to) {
  $to = $to ?: date("Y-m-d");
  $from = $from ?: date("Y-m-d", strtotime($to . " -30 days"));
}

$where = [];
$params = [];

// date range
$where[] = "al.created_at >= :from_dt AND al.created_at < :to_dt";
$params[":from_dt"] = $from . " 00:00:00";
$params[":to_dt"]   = date("Y-m-d H:i:s", strtotime($to . " 00:00:00 +1 day"));

if ($action !== "") {
  $where[] = "al.action = :action";
  $params[":action"] = $action;
}

if ($userId > 0) {
  $where[] = "al.user_id = :user_id";
  $params[":user_id"] = $userId;
}

if ($entityType !== "") {
  $where[] = "al.entity_type = :entity_type";
  $params[":entity_type"] = $entityType;
}

if ($entityId > 0) {
  $where[] = "al.entity_id = :entity_id";
  $params[":entity_id"] = $entityId;
}

if ($q !== "") {
  $where[] = "(al.action LIKE :q OR al.entity_type LIKE :q OR u.name LIKE :q OR u.email LIKE :q)";
  $params[":q"] = "%" . $q . "%";
}

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Count
$countSql = "
  SELECT COUNT(*) AS total
  FROM audit_logs al
  LEFT JOIN users u ON u.id = al.user_id
  $whereSql
";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = (int)($stmt->fetch()["total"] ?? 0);

// Data
$dataSql = "
  SELECT
    al.id,
    al.user_id,
    u.name AS user_name,
    u.email AS user_email,
    u.role AS user_role,

    al.action,
    al.entity_type,
    al.entity_id,

    al.old_value,
    al.new_value,

    al.ip_address,
    al.user_agent,

    al.created_at
  FROM audit_logs al
  LEFT JOIN users u ON u.id = al.user_id
  $whereSql
  ORDER BY al.id DESC
  LIMIT $limit OFFSET $offset
";
$stmt2 = $pdo->prepare($dataSql);
$stmt2->execute($params);
$rows = $stmt2->fetchAll();

// Decode JSON if it is JSON text
foreach ($rows as &$r) {
  $r["old_value"] = $r["old_value"] ? json_decode($r["old_value"], true) : null;
  $r["new_value"] = $r["new_value"] ? json_decode($r["new_value"], true) : null;
}
unset($r);

jsonResponse([
  "ok" => true,
  "filters" => [
    "q" => $q ?: null,
    "action" => $action ?: null,
    "user_id" => $userId ?: null,
    "entity_type" => $entityType ?: null,
    "entity_id" => $entityId ?: null,
    "from" => $from,
    "to" => $to,
    "page" => $page,
    "limit" => $limit
  ],
  "pagination" => [
    "total" => $total,
    "page" => $page,
    "limit" => $limit,
    "pages" => (int)ceil($total / $limit)
  ],
  "data" => $rows
]);