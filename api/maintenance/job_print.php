<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

// Allow token via query string for print only
if (empty($_SERVER["HTTP_AUTHORIZATION"]) && !empty($_GET["token"])) {
  $_SERVER["HTTP_AUTHORIZATION"] = "Bearer " . $_GET["token"];
}



$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$id = (int)($_GET["maintenance_log_id"] ?? 0);
if ($id <= 0) { http_response_code(400); echo "maintenance_log_id required"; exit; }

$stmt = $pdo->prepare("
  SELECT
    ml.*,
    v.plate_number, v.model, v.vehicle_type,
    u.name AS mechanic_name
  FROM maintenance_logs ml
  JOIN vehicles v ON v.id = ml.vehicle_id
  LEFT JOIN users u ON u.id = ml.mechanic_id
  WHERE ml.id = :id
  LIMIT 1
");
$stmt->execute([":id"=>$id]);
$row = $stmt->fetch();
if (!$row) { http_response_code(404); echo "Job not found"; exit; }

$photosStmt = $pdo->prepare("
  SELECT file_path, caption, created_at
  FROM maintenance_photos
  WHERE maintenance_log_id = :id
  ORDER BY id DESC
");
$photosStmt->execute([":id"=>$id]);
$photos = $photosStmt->fetchAll();

?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <title>Maintenance Job #<?php echo (int)$row["id"]; ?></title>
  <style>
    .footer {
  margin-top: 30px;
  padding-top: 10px;
  border-top: 1px solid #ddd;
  text-align: center;
  font-size: 12px;
  color: #555;
}

/* Make sure it stays at bottom when printing */
@media print {
  .footer {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
  }
}
    body{font-family:Arial, sans-serif; margin:24px; color:#111;}
    .top{display:flex; justify-content:space-between; align-items:flex-start;}
    h1{margin:0; font-size:20px;}
    .muted{color:#555; font-size:12px;}
    .box{border:1px solid #ddd; padding:12px; border-radius:10px; margin-top:12px;}
    table{width:100%; border-collapse:collapse;}
    td{padding:6px 8px; border-bottom:1px solid #eee; vertical-align:top;}
    .photos{display:grid; grid-template-columns: repeat(3, 1fr); gap:10px; margin-top:10px;}
    .ph{border:1px solid #eee; padding:8px; border-radius:10px;}
    .ph img{width:100%; height:140px; object-fit:cover; border-radius:8px;}
    @media print { button{display:none;} }
  </style>
</head>
<body>
  <div class="top">
    <div>
      <h1>Maintenance Job Report #<?php echo (int)$row["id"]; ?></h1>
      <div class="muted">Generated: <?php echo date("Y-m-d H:i:s"); ?></div>
    </div>
    <button onclick="window.print()">Print / Save PDF</button>
  </div>

  <div class="box">
    <h3 style="margin:0 0 8px;">Vehicle</h3>
    <table>
      <tr><td><b>Plate</b></td><td><?php echo htmlspecialchars($row["plate_number"]); ?></td></tr>
      <tr><td><b>Model</b></td><td><?php echo htmlspecialchars($row["model"]); ?></td></tr>
      <tr><td><b>Type</b></td><td><?php echo htmlspecialchars($row["vehicle_type"]); ?></td></tr>
    </table>
  </div>

  <div class="box">
    <h3 style="margin:0 0 8px;">Job</h3>
    <table>
      <tr><td><b>Status</b></td><td><?php echo htmlspecialchars($row["status"]); ?></td></tr>
      <tr><td><b>Mechanic</b></td><td><?php echo htmlspecialchars($row["mechanic_name"] ?? "-"); ?></td></tr>
      <tr><td><b>Issue</b></td><td><?php echo htmlspecialchars($row["issue_title"]); ?></td></tr>
      <tr><td><b>Description</b></td><td><?php echo nl2br(htmlspecialchars($row["issue_description"] ?? "-")); ?></td></tr>
    </table>
  </div>

  <div class="box">
    <h3 style="margin:0 0 8px;">Timeline & Metrics</h3>
    <table>
      <tr><td><b>Arrival</b></td><td><?php echo htmlspecialchars($row["arrival_time"]); ?></td></tr>
      <tr><td><b>Start</b></td><td><?php echo htmlspecialchars($row["repair_start_time"] ?? "-"); ?></td></tr>
      <tr><td><b>Complete</b></td><td><?php echo htmlspecialchars($row["repair_end_time"] ?? "-"); ?></td></tr>
      <tr><td><b>Exit</b></td><td><?php echo htmlspecialchars($row["exit_time"] ?? "-"); ?></td></tr>
      <tr><td><b>Idle Minutes</b></td><td><?php echo (int)($row["idle_minutes"] ?? 0); ?></td></tr>
      <tr><td><b>Repair Minutes</b></td><td><?php echo (int)($row["repair_minutes"] ?? 0); ?></td></tr>
      <tr><td><b>Downtime Minutes</b></td><td><?php echo (int)($row["downtime_minutes"] ?? 0); ?></td></tr>
      <tr><td><b>Quality Rating</b></td><td><?php echo htmlspecialchars($row["quality_rating"] ?? "-"); ?></td></tr>
      <tr><td><b>Quality Comment</b></td><td><?php echo nl2br(htmlspecialchars($row["quality_comment"] ?? "-")); ?></td></tr>
    </table>
  </div>

  <div class="box">
    <h3 style="margin:0 0 8px;">Photos</h3>
    <?php if (count($photos) === 0): ?>
      <div class="muted">No photos uploaded.</div>
    <?php else: ?>
      <div class="photos">
        <?php foreach ($photos as $p): ?>
          <div class="ph">
            <img src="<?php echo htmlspecialchars('http://localhost:81' . $p["file_path"]); ?>" alt="">
            <div class="muted"><?php echo htmlspecialchars($p["caption"] ?? ""); ?></div>
            <div class="muted"><?php echo htmlspecialchars($p["created_at"]); ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="footer">
  © <?php echo date("Y"); ?> Copyright Ngoulla Morel +237653871607
</div>
</body>
</html>