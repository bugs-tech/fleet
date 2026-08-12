<?php

function getUserPermissions(PDO $pdo, string $role): array {
  $stmt = $pdo->prepare("
    SELECT permission_name
    FROM role_permissions
    WHERE role = :role
    ORDER BY permission_name ASC
  ");
  $stmt->execute([":role" => $role]);
  return array_map(fn($r) => $r["permission_name"], $stmt->fetchAll());
}

function requirePermission(array $user, string $permission): void {
  $permissions = $user["permissions"] ?? [];
  if (!in_array($permission, $permissions, true)) {
    http_response_code(403);
    header("Content-Type: application/json");
    echo json_encode([
      "ok" => false,
      "message" => "Forbidden (missing permission: {$permission})"
    ]);
    exit;
  }
}