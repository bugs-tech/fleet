<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/audit.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager"]);

$body = json_decode(file_get_contents("php://input"), true);

$logId = (int)($body["maintenance_log_id"] ?? 0);
$rating = $body["quality_rating"] ?? null;
$comment = trim($body["quality_comment"] ?? "");

if ($logId <= 0) jsonResponse(["ok"=>false,"message"=>"maintenance_log_id is required"], 400);
if ($rating === null || $rating === "") jsonResponse(["ok"=>false,"message"=>"quality_rating is required"], 400);

$rating = (int)$rating;
if ($rating < 1 || $rating > 5) jsonResponse(["ok"=>false,"message"=>"quality_rating must be between 1 and 5"], 400);

$stmt = $pdo->prepare("SELECT * FROM maintenance_logs WHERE id = :id LIMIT 1");
$stmt->execute([":id"=>$logId]);
$old = $stmt->fetch();

if (!$old) jsonResponse(["ok"=>false,"message"=>"Maintenance log not found"], 404);
if ($old["status"] !== "completed") {
  jsonResponse(["ok"=>false,"message"=>"You can only rate a completed repair"], 409);
}

// Update rating
$upd = $pdo->prepare("
  UPDATE maintenance_logs
  SET quality_rating = :r,
      quality_comment = :c,
      rated_by = :rb,
      rated_at = NOW()
  WHERE id = :id
");
$upd->execute([
  ":r" => $rating,
  ":c" => $comment ?: null,
  ":rb" => (int)$user["id"],
  ":id" => $logId
]);

logAudit($pdo, (int)$user["id"], "RATE_REPAIR", "maintenance_logs", $logId, $old, [
  "quality_rating" => $rating,
  "quality_comment" => $comment,
  "rated_by" => (int)$user["id"]
]);

jsonResponse(["ok"=>true,"message"=>"Repair rated", "maintenance_log_id"=>$logId, "quality_rating"=>$rating]);