export function setTheme(theme) {
  document.documentElement.setAttribute("data-theme", theme);
  localStorage.setItem("theme", theme);
}

export function getTheme() {
  return localStorage.getItem("theme") || "dark";
}

export function initTheme() {
  const saved = getTheme();
  document.documentElement.setAttribute("data-theme", saved);
}

export function toggleTheme() {
  const current = getTheme();
  const next = current === "dark" ? "light" : "dark";
  setTheme(next);
}