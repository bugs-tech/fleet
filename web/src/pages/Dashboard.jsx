import { useEffect, useState } from "react";
import { apiFetch } from "../lib/api";
import { getUser } from "../lib/auth";
import DashboardCharts from "../components/DashboardCharts";

export default function Dashboard() {
  const me = getUser();
  const role = me?.role || "mechanic";
  const canViewExecutive = role === "admin" || role === "manager";

  const now = new Date();
  const [year, setYear] = useState(now.getFullYear());
  const [month, setMonth] = useState(now.getMonth() + 1);

  const [exec, setExec] = useState(null);
  const [trends, setTrends] = useState(null);
  const [predictive, setPredictive] = useState(null);
  const [err, setErr] = useState("");
  const [loading, setLoading] = useState(true);

  async function load() {
    setErr("");
    setLoading(true);

    try {
      if (canViewExecutive) {
        const [e, t, p] = await Promise.all([
          apiFetch(`/reports/executive.php?year=${year}&month=${month}&idle_threshold_minutes=60`),
          apiFetch(`/reports/trends.php?year=${year}&month=${month}`),
          apiFetch(`/reports/predictive.php?year=${year}&month=${month}`),
        ]);

        setExec(e);
        setTrends(t);
        setPredictive(p);
      } else {
        // Safe mechanic view: no forbidden report calls
        setExec({
          ok: true,
          period: { year, month },
          fleet: {
            total: "-",
            available: "-",
            under_repair: "-",
            waiting_parts: "-",
          },
          monthly: {
            availability_percent: 0,
            idle_minutes: "-",
            repair_minutes: "-",
            downtime_minutes: "-",
            avg_quality_rating: "-",
          },
          jobs: {
            active_total: "-",
            pending: "-",
            in_progress: "-",
            completed_month: "-",
          },
          alerts: {
            idle_too_long: 0,
            sla_breach: 0,
            waiting_parts: 0,
            total: 0,
          },
          top_delayed_jobs: [],
          top_mechanics: [],
        });

        setTrends({
          trend: [],
          top_downtime_vehicles: [],
          status: [],
          alerts_trend: [],
          jobs_trend: [],
        });

        setPredictive({ ok: true, data: [] });
      }
    } catch (e) {
      setErr(e.message || "Failed to load dashboard");
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
  }, [year, month]);

  if (loading) {
    return <div className="card">Loading dashboard...</div>;
  }

  if (err) {
    return (
      <div className="card">
        <div className="error">{err}</div>
      </div>
    );
  }

  const A = exec?.alerts || {};
  const M = exec?.monthly || {};
  const F = exec?.fleet || {};
  const J = exec?.jobs || {};

  const availability = Number(M.availability_percent ?? 0);
  const availBadge = availability >= 90 ? "good" : availability >= 75 ? "warn" : "danger";
  const alertBadge =
    (A.total || 0) === 0 ? "good" : (A.total || 0) <= 2 ? "warn" : "danger";

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>{canViewExecutive ? "Executive Dashboard" : "Dashboard"}</h2>
          <p>
            {canViewExecutive ? "Management overview" : "Operational overview"} •{" "}
            {year}-{String(month).padStart(2, "0")}
          </p>
        </div>

        <div style={{ display: "flex", gap: 10, alignItems: "end", flexWrap: "wrap" }}>
          <div className="field" style={{ marginTop: 0 }}>
            <label>Year</label>
            <input
              className="input"
              type="number"
              value={year}
              onChange={(e) => setYear(parseInt(e.target.value || "0", 10))}
              style={{ width: 120 }}
            />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Month</label>
            <select
              className="input"
              value={month}
              onChange={(e) => setMonth(parseInt(e.target.value, 10))}
              style={{ width: 140 }}
            >
              {Array.from({ length: 12 }, (_, i) => i + 1).map((m) => (
                <option key={m} value={m}>
                  {String(m).padStart(2, "0")}
                </option>
              ))}
            </select>
          </div>

          <button className="btn" onClick={load}>
            Refresh
          </button>

          <span className={`badge ${availBadge}`}>Availability: {availability}%</span>
          <span className={`badge ${alertBadge}`}>Alerts: {A.total ?? 0}</span>
        </div>
      </div>

      {/* ============ FLEET OVERVIEW ============ */}
      <div className="sectionTitle">
        <h3>Fleet Overview</h3>
      </div>
      <div className="grid cols4">
        <Metric title="Total Vehicles" value={F.total ?? "-"} />
        <Metric title="Available" value={F.available ?? "-"} />
        <Metric title="Under Repair" value={F.under_repair ?? "-"} />
        <Metric title="Waiting Parts" value={F.waiting_parts ?? "-"} />
      </div>

      <hr className="soft" />

      {/* ============ MAINTENANCE OPS ============ */}
      <div className="sectionTitle">
        <h3>Maintenance Operations</h3>
      </div>
      <div className="grid cols4">
        <Metric title="Garage Visits" value={J.active_total ?? "-"} />
        <Metric title="Pending" value={J.pending ?? "-"} />
        <Metric title="In Progress" value={J.in_progress ?? "-"} />
        <Metric title="Completed (Month)" value={J.completed_month ?? "-"} />
      </div>

      <hr className="soft" />

      {/* ============ MONTHLY TOTALS ============ */}
      <div className="sectionTitle">
        <h3>Monthly Totals</h3>
      </div>
      <div className="grid cols4">
        <Metric title="Idle Minutes" value={M.idle_minutes ?? "-"} />
        <Metric title="Repair Minutes" value={M.repair_minutes ?? "-"} />
        <Metric title="Downtime Minutes" value={M.downtime_minutes ?? "-"} />
        <Metric title="Avg Quality Rating" value={M.avg_quality_rating ?? "-"} />
      </div>

      <hr className="soft" />

      {/* ============ HIGH RISK VEHICLES ============ */}
      {canViewExecutive && predictive && (
        <>
          <div className="sectionTitle">
            <h3>High Risk Vehicles</h3>
          </div>

          <div className="card">
            <div className="cardHead">
              <div>
                <div style={{ fontWeight: 900 }}>Top Risk (Month)</div>
                <span>Based on downtime, frequency, active jobs</span>
              </div>
              <span className="badge">Top 10</span>
            </div>

            <div className="tableWrap">
              <table>
                <thead>
                  <tr>
                    <th>Vehicle</th>
                    <th>Garage Visits</th>
                    <th>Downtime (min)</th>
                    <th>Active</th>
                    <th>Top Issue</th>
                    <th>Risk</th>
                  </tr>
                </thead>
                <tbody>
                  {(predictive.data || []).map((v) => (
                    <tr key={v.vehicle_id}>
                      <td style={{ fontWeight: 800 }}>
                        {v.plate_number}{" "}
                        <span style={{ color: "var(--muted)" }}>({v.model})</span>
                      </td>
                      <td>{v.jobs_in_month}</td>
                      <td>{v.downtime_minutes}</td>
                      <td>{v.active_jobs}</td>
                      <td>{v.top_issue || "-"}</td>
                      <td>
                        <span
                          className={`badge ${
                            v.risk_score >= 75 ? "danger" : v.risk_score >= 45 ? "warn" : "good"
                          }`}
                        >
                          {v.risk_score}/100
                        </span>
                      </td>
                    </tr>
                  ))}
                  {(predictive.data || []).length === 0 && (
                    <tr>
                      <td colSpan="6" style={{ color: "var(--muted)" }}>
                        No risk data yet.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>

          <hr className="soft" />
        </>
      )}

      {/* ============ RISKS & DELAYS ============ */}
      <div className="sectionTitle">
        <h3>Risks & Delays</h3>
      </div>

      <div className="grid" style={{ gridTemplateColumns: "1fr 2fr", gap: 14 }}>
        <div className="card">
          <div className="cardHead">
            <div>
              <div style={{ fontWeight: 900 }}>Alerts Breakdown</div>
              <span>Operational risks</span>
            </div>
            <span className={`badge ${alertBadge}`}>{A.total ?? 0}</span>
          </div>

          <div className="grid" style={{ gridTemplateColumns: "1fr 1fr", gap: 10 }}>
            <MiniMetric label="Idle Too Long" value={A.idle_too_long ?? 0} badge="warn" />
            <MiniMetric label="SLA Breach" value={A.sla_breach ?? 0} badge="danger" />
            <MiniMetric label="Waiting Parts" value={A.waiting_parts ?? 0} badge="warn" />
            <MiniMetric label="Total Alerts" value={A.total ?? 0} badge={alertBadge} />
          </div>

          <p style={{ marginTop: 10, color: "var(--muted)", fontSize: 13 }}>
            Alerts are computed from active jobs (pending/in_progress).
          </p>
        </div>

        <div className="card">
          <div className="cardHead">
            <div>
              <div style={{ fontWeight: 900 }}>Top Delayed Jobs</div>
              <span>Worst 5 jobs needing attention</span>
            </div>
            <span className="badge">Top 5</span>
          </div>

          <div className="tableWrap">
            <table>
              <thead>
                <tr>
                  <th>Job</th>
                  <th>Vehicle</th>
                  <th>Status</th>
                  <th>Mechanic</th>
                  <th>Idle</th>
                  <th>Repair</th>
                  <th>Expected</th>
                  <th>Flags</th>
                </tr>
              </thead>
              <tbody>
                {(exec.top_delayed_jobs || []).map((r) => (
                  <tr key={r.maintenance_log_id}>
                    <td>{r.maintenance_log_id}</td>
                    <td style={{ fontWeight: 800 }}>
                      {r.plate_number}{" "}
                      <span style={{ color: "var(--muted)" }}>({r.model})</span>
                    </td>
                    <td>
                      <span className="badge">{r.status}</span>
                    </td>
                    <td>{r.mechanic_name || "-"}</td>
                    <td>{r.idle_minutes}m</td>
                    <td>{r.repair_minutes}m</td>
                    <td>{r.expected_repair_minutes ?? "-"}</td>
                    <td>
                      {(r.flags || []).map((f) => (
                        <span
                          key={f}
                          className={`badge ${f === "SLA_BREACH" ? "danger" : "warn"}`}
                          style={{ marginRight: 6 }}
                        >
                          {f}
                        </span>
                      ))}
                    </td>
                  </tr>
                ))}
                {(exec.top_delayed_jobs || []).length === 0 && (
                  <tr>
                    <td colSpan="8" style={{ color: "var(--muted)" }}>
                      No delayed jobs right now.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <hr className="soft" />

      {/* ============ TRENDS ============ */}
      <div className="sectionTitle">
        <h3>Trends</h3>
      </div>
      {trends && (
        <DashboardCharts
          trend={trends.trend || []}
          top={trends.top_downtime_vehicles || []}
          status={trends.status || []}
          alertsTrend={trends.alerts_trend || []}
          jobsTrend={trends.jobs_trend || []}
        />
      )}

      <hr className="soft" />

      {/* ============ PERFORMANCE ============ */}
      


      

      
    </>
  );
}

function Metric({ title, value }) {
  return (
    <div className="card">
      <div className="cardHead">
        <span>{title}</span>
        <span className="badge">KPI</span>
      </div>
      <div className="metric">{value ?? "-"}</div>
    </div>
  );
}

function MiniMetric({ label, value, badge }) {
  return (
    <div className="card" style={{ padding: 12 }}>
      <div className="cardHead" style={{ marginBottom: 6 }}>
        <span>{label}</span>
        <span className={`badge ${badge || ""}`}>•</span>
      </div>
      <div className="metric" style={{ fontSize: 22 }}>
        {value ?? "-"}
      </div>
    </div>
  );
}