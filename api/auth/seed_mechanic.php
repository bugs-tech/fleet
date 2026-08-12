<?php
require_once __DIR__ . "/../config/cors.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../helpers/response.php";

$name = "Mechanic One";
$email = "mech1@company.com";
$password = "Mech@12345";

$hash = password_hash($password, PASSWORD_BCRYPT);

$stmt = $pdo->prepare("SELECT id FROM users WHERE email = :e LIMIT 1");
$stmt->execute([":e" => $email]);
if ($stmt->fetch()) {
  jsonResponse(["ok"=>true,"message"=>"Mechanic already exists","email"=>$email]);
}

$pdo->prepare("
  INSERT INTO users (name,email,password_hash,role,status)
  VALUES (:n,:e,:p,'mechanic','active')
")->execute([":n"=>$name,":e"=>$email,":p"=>$hash]);

jsonResponse(["ok"=>true,"message"=>"Mechanic created","email"=>$email,"password"=>$password]);