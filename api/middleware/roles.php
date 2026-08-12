<?php
// api/middleware/roles.php
require_once __DIR__ . "/../helpers/response.php";

function requireRole(array $user, array $allowedRoles): void {
  if (!in_array($user["role"], $allowedRoles, true)) {
    jsonResponse(["ok" => false, "message" => "Forbidden (role not allowed)"], 403);
  }
}