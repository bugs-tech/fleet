<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$from = trim($_GET["from"] ?? date("Y-m-d", strtotime("-30 days")));
$to   = trim($_GET["to"] ?? date("Y-m-d"));

header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"audit_logs.csv\"");

$out = fopen("php://output", "w");
fputcsv($out, [
  "ID","Time","User ID","User Name","Email","Role",
  "Action","Entity Type","Entity ID","IP","User Agent",
  "Old Value","New Value"
]);

$stmt = $pdo->prepare("
  SELECT
    al.*,
    u.name AS user_name,
    u.email AS user_email,
    u.role AS user_role
  FROM audit_logs al
  LEFT JOIN users u ON u.id = al.user_id
  WHERE al.created_at >= :from_dt AND al.created_at < :to_dt
  ORDER BY al.id DESC
");
$stmt->execute([
  ":from_dt" => $from . " 00:00:00",
  ":to_dt"   => date("Y-m-d H:i:s", strtotime($to . " 00:00:00 +1 day"))
]);

while ($r = $stmt->fetch()) {
  fputcsv($out, [
    $r["id"],
    $r["created_at"],
    $r["user_id"],
    $r["user_name"],
    $r["user_email"],
    $r["user_role"],
    $r["action"],
    $r["entity_type"],
    $r["entity_id"],
    $r["ip_address"],
    $r["user_agent"],
    $r["old_value"],
    $r["new_value"],
  ]);
}

fclose($out);