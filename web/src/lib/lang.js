export function setLang(lang) {
  localStorage.setItem("lang", lang);
  window.location.reload();
}

export function getLang() {
  return localStorage.getItem("lang") || "en";
}