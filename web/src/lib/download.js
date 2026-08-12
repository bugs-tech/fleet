import { getToken } from "./api";

export async function downloadFile(url, filename) {
  const res = await fetch(url, {
    headers: { Authorization: `Bearer ${getToken()}` },
  });

  const blob = await res.blob();
  const a = document.createElement("a");
  a.href = URL.createObjectURL(blob);
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(a.href);
}