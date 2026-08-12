const MAX_IDLE_TIME = 10 * 60 * 1000; // 1 hour
const WARNING_TIME = 1 * 60 * 1000; // 55 min

let idleTimer;
let warningTimer;

function logoutUser() {
  alert("Session expired due to inactivity");
  localStorage.removeItem("token");
  localStorage.removeItem("user");

  window.location.href = "/login";
}

function showWarning() {
  //alert("No activity detected. You will be logged out in 5 minutes.");
}

function resetTimer() {
  clearTimeout(idleTimer);
  clearTimeout(warningTimer);

  warningTimer = setTimeout(showWarning, WARNING_TIME);

  idleTimer = setTimeout(() => {
    logoutUser();
  }, MAX_IDLE_TIME);
}

export function startAutoLogout() {
  const events = [
    "mousemove",
    "mousedown",
    "click",
    "scroll",
    "keypress",
    "touchstart"
  ];

  events.forEach(event => {
    window.addEventListener(event, resetTimer);
  });

  resetTimer();
}