import { apiFetch, setToken, clearToken, getToken } from "./api";

export async function login(email, password) {
  const data = await apiFetch("/auth/login.php", {
    method: "POST",
    auth: false,
    body: { email, password },
  });
  setToken(data.token);
  return data.user;
}

export async function me() {
  return apiFetch("/auth/me.php", { method: "GET", auth: true });
}

export function logout() {
  clearToken();
}

export function isLoggedIn() {
  return !!getToken();
}