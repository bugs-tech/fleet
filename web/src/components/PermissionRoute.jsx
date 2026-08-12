import { Navigate } from "react-router-dom";
import { hasPermission } from "../lib/rbac";

export default function PermissionRoute({ permission, children }) {
  if (!hasPermission(permission)) {
    return <Navigate to="/" replace />;
  }
  return children;
}