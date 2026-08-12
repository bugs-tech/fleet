<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$maintenance_log_id = (int)($_POST["maintenance_log_id"] ?? 0);
$caption = trim($_POST["caption"] ?? "");

if ($maintenance_log_id <= 0) jsonResponse(["ok"=>false,"message"=>"maintenance_log_id required"], 400);
if (!isset($_FILES["photo"])) jsonResponse(["ok"=>false,"message"=>"photo file required"], 400);

$uploadDir = __DIR__ . "/../uploads/maintenance";
if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

$f = $_FILES["photo"];
if ($f["error"] !== UPLOAD_ERR_OK) jsonResponse(["ok"=>false,"message"=>"Upload error"], 400);

$ext = strtolower(pathinfo($f["name"], PATHINFO_EXTENSION));
$allowed = ["jpg","jpeg","png","webp"];
if (!in_array($ext, $allowed, true)) jsonResponse(["ok"=>false,"message"=>"Only jpg/jpeg/png/webp allowed"], 400);

$filename = "ml{$maintenance_log_id}_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
$dest = $uploadDir . "/" . $filename;

if (!move_uploaded_file($f["tmp_name"], $dest)) {
  jsonResponse(["ok"=>false,"message"=>"Failed to save file"], 500);
}

$publicPath = "/fleet/api/uploads/maintenance/" . $filename;

$stmt = $pdo->prepare("
  INSERT INTO maintenance_photos (maintenance_log_id, file_path, caption, uploaded_by, created_at)
  VALUES (:ml, :path, :cap, :by, NOW())
");
$stmt->execute([
  ":ml" => $maintenance_log_id,
  ":path" => $publicPath,
  ":cap" => $caption,
  ":by" => (int)$user["id"],
]);

jsonResponse([
  "ok"=>true,
  "message"=>"Photo uploaded",
  "file_path"=>$publicPath
]);