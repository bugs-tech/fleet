import { NavLink, Outlet, useNavigate } from "react-router-dom";
import { useEffect, useState } from "react";
import { logout, getUser } from "../lib/auth";
import { apiFetch } from "../lib/api";
import { toggleTheme, getTheme } from "../lib/theme";
import { setLang, getLang } from "../lib/lang";
import { t } from "../lib/i18n";
import { startAutoLogout } from "../lib/autoLogout";

export default function Layout() {
  const nav = useNavigate();
  const me = getUser();
  const role = me?.role || "mechanic";

  const [alertCount, setAlertCount] = useState(0);
  const [theme, setTheme] = useState(getTheme());
  const [approvalCount, setApprovalCount] = useState(0);

  async function loadApprovalCount() {
      try {
        const res = await apiFetch("/maintenance/approval_count.php");
        setApprovalCount(res.count || 0);
      } catch (e) {
        console.error("Approval count error:", e);
        setApprovalCount(0);
      }
    }

  useEffect(() => {
      loadApprovalCount();

      const interval = setInterval(loadApprovalCount, 10000); // every 10s
      console.log("APPROVAL COUNT UI:", approvalCount);
      return () => clearInterval(interval);
    }, []);

  useEffect(() => {
      const stop = startAutoLogout(() => {
        logout();
        nav("/login");
      });

      return () => {
        if (typeof stop === "function") stop();
      };
    }, [nav]);

  useEffect(() => {
    let alive = true;

    async function loadAlerts() {
      try {
        const res = await apiFetch("/maintenance/alerts.php?idle_threshold_minutes=60");
        const count = Array.isArray(res.data) ? res.data.length : 0;
        if (alive) setAlertCount(count);
      } catch {
        if (alive) setAlertCount(0);
      }
    }

    loadAlerts();
    const timer = setInterval(loadAlerts, 30000);

    return () => {
      alive = false;
      clearInterval(timer);
    };
  }, []);

  

  function handleLogout() {
    logout();
    nav("/login");
  }

  return (
    <div className="container">
      <aside className="sidebar">
        <div className="brand">
          <div className="dot" />
          <div>
            <h1>Fleet Maintenance</h1>
            <p>Admin Panel</p>
          </div>
        </div>

        <nav className="nav">
          {(role === "admin" || role === "manager") && (
            <NavLink to="/dashboard" end className={({ isActive }) => (isActive ? "active" : "")}>
              {t("dashboard")}
            </NavLink>
          )}

          {(role === "admin" || role === "manager") && (
            <NavLink to="/vehicles" className={({ isActive }) => (isActive ? "active" : "")}>
              {t("vehicles")}
            </NavLink>
          )}

          <NavLink
              to="/maintenance"
              className={({ isActive }) => (isActive ? "active" : "")}
              style={{ display: "flex", alignItems: "center", justifyContent: "space-between" }}
            >
              <span>{t("maintenance")}</span>

              {(role === "admin" || role === "manager") && approvalCount > 0 && (
                <span
                  className={`badge ${
                    approvalCount <= 2 ? "warn" : "danger"
                  }`}
                >
                  {approvalCount}
                </span>
              )}
            </NavLink>

          {(role === "admin" || role === "manager") && (
            <NavLink to="/reports" className={({ isActive }) => (isActive ? "active" : "")}>
              {t("reports")}
            </NavLink>
          )}

          <NavLink
            to="/alerts"
            className={({ isActive }) => (isActive ? "active" : "")}
            style={{ display: "flex", alignItems: "center", justifyContent: "space-between" }}
          >
            <span>{t("alerts")}</span>
            <span
              className={`badge ${
                alertCount === 0 ? "good" : alertCount <= 2 ? "warn" : "danger"
              }`}
            >
              {alertCount}
            </span>
          </NavLink>

          {role === "admin" && (
            <NavLink to="/users" className={({ isActive }) => (isActive ? "active" : "")}>
              {t("users")}
            </NavLink>
          )}

          {(role === "admin" || role === "manager") && (
            <>
              <NavLink to="/pm-plans" className={({ isActive }) => (isActive ? "active" : "")}>
                {t("pm_plans")}
              </NavLink>

              <NavLink to="/pm-due" className={({ isActive }) => (isActive ? "active" : "")}>
                {t("pm_due")}
              </NavLink>
            </>
          )}

          {(role === "admin" || role === "manager") && (
            <NavLink to="/audit" className={({ isActive }) => (isActive ? "active" : "")}>
              {t("audit")}
            </NavLink>
          )}
        </nav>

        <div className="sidebarFooter" style={{ marginTop: 14 }}>
          <div className="card" style={{ padding: 12, marginBottom: 10 }}>
            <div style={{ fontSize: 13, color: "var(--muted)" }}>Logged in as</div>
            <div style={{ fontWeight: 800 }}>{me?.name || "User"}</div>
            <div style={{ fontSize: 13, color: "var(--muted)" }}>
              Role: {role}
            </div>
            <div style={{ fontSize: 13, color: "var(--muted)" }}>
              Status: {me?.status || "active"}
            </div>
          </div>

          <button className="btn btnDanger" onClick={handleLogout} style={{ width: "100%" }}>
            Logout
          </button>

          <div style={{ marginTop: 12, display: "flex", gap: 8, flexWrap: "wrap" }}>
            <button
                className="btn"
                onClick={() => {
                  toggleTheme();
                  setTheme(getTheme());
                }}
              >
                {theme === "dark" ? "☀️ Light Mode" : "🌙 Dark Mode"}
              </button>

            <button
              className="btn"
              onClick={() => setLang(getLang() === "en" ? "fr" : "en")}
            >
              🌍 {getLang() === "en" ? "FR" : "EN"}
            </button>
          </div>

          <div
            style={{
              marginTop: 20,
              fontSize: 12,
              color: "var(--muted)",
              textAlign: "center",
            }}
          >
            © Morel Maintenance System
            <br />
            Ngoulla Morel • +237653871607
          </div>
        </div>
      </aside>

      <main className="main">
        <Outlet />
      </main>
    </div>
  );
}