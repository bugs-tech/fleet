import { apiFetch, setToken, clearToken, getToken } from "./api";

const USER_KEY = "auth_user";

export async function login(email, password) {
  const data = await apiFetch("/auth/login.php", {
    method: "POST",
    auth: false,
    body: { email, password },
  });

  setToken(data.token);
  localStorage.setItem(USER_KEY, JSON.stringify(data.user));
  return data.user;
}

export function logout() {
  clearToken();
  localStorage.removeItem(USER_KEY);
}

export function isLoggedIn() {
  return !!getToken();
}

export function getUser() {
  try {
    return JSON.parse(localStorage.getItem(USER_KEY) || "null");
  } catch {
    return null;
  }
}