<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../middleware/roles.php";

$user = requireAuth($pdo);
requireRole($user, ["admin","manager","mechanic"]);

$daysAhead = (int)($_GET["days_ahead"] ?? 7);
if ($daysAhead < 0) $daysAhead = 7;

$sql = "
  SELECT
    p.*,
    v.plate_number,
    v.model,
    v.vehicle_type,
    v.current_km,
    CASE
      WHEN p.interval_type = 'days' AND p.next_due_date IS NOT NULL AND p.next_due_date < CURDATE() THEN 'overdue'
      WHEN p.interval_type = 'days' AND p.next_due_date IS NOT NULL AND p.next_due_date <= DATE_ADD(CURDATE(), INTERVAL :days_ahead DAY) THEN 'upcoming'
      WHEN p.interval_type = 'km' AND p.next_due_km IS NOT NULL AND v.current_km IS NOT NULL AND v.current_km > p.next_due_km THEN 'overdue'
      WHEN p.interval_type = 'km' AND p.next_due_km IS NOT NULL AND v.current_km IS NOT NULL AND v.current_km >= (p.next_due_km - 500) THEN 'upcoming'
      ELSE 'ok'
    END AS due_status
  FROM pm_plans p
  JOIN vehicles v ON v.id = p.vehicle_id
  WHERE p.status = 'active'
  ORDER BY p.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([":days_ahead" => $daysAhead]);
$all = $stmt->fetchAll();

$due = array_values(array_filter($all, fn($x) => in_array($x["due_status"], ["overdue","upcoming"], true)));

jsonResponse([
  "ok" => true,
  "summary" => [
    "total" => count($all),
    "due_count" => count($due),
    "overdue_count" => count(array_filter($all, fn($x) => $x["due_status"] === "overdue")),
    "upcoming_count" => count(array_filter($all, fn($x) => $x["due_status"] === "upcoming")),
  ],
  "data" => $due
]);