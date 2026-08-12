<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . "/config/cors.php";
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/helpers/response.php";

jsonResponse([
  "ok" => true,
  "message" => "Fleet Maintenance API is running",
  "time" => date("Y-m-d H:i:s")
]);