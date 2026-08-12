import { getUser } from "./auth";

export function hasPermission(permission) {
  const user = getUser();
  const permissions = user?.permissions || [];
  return permissions.includes(permission);
}