//const API_BASE = "http://localhost:81/fleet/api";
const API_BASE = "http://localhost:81/fleet/api";

export function getToken() {
  return localStorage.getItem("token");
}

export async function apiFetch(path, { method = "GET", body, auth = true } = {}) {
  const headers = {};
  if (body) headers["Content-Type"] = "application/json";

  if (auth) {
    const token = getToken();
    if (token) headers["Authorization"] = `Bearer ${token}`;
  }

  const res = await fetch(`${API_BASE}${path}`, {
    method,
    headers,
    body: body ? JSON.stringify(body) : undefined,
  });

  const text = await res.text(); // ✅ read as text first

  let data;
  try {
    data = JSON.parse(text);
  } catch {
    // show helpful error
    throw new Error(`API returned non-JSON (status ${res.status}): ${text.slice(0, 200)}`);
  }

  if (!res.ok || data?.ok === false) {
    throw new Error(data?.message || `Request failed (${res.status})`);
  }

  return data;
}