import { useEffect, useMemo, useState } from "react";
import { apiFetch } from "../lib/api";
import { getUser } from "../lib/auth";

export default function ControlCenter() {
  const me = getUser();
  const role = me?.role || "mechanic";
  const canManage = role === "admin" || role === "manager";

  const [idleThreshold, setIdleThreshold] = useState(60);
  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState("");

  const [alerts, setAlerts] = useState([]);
  const [jobs, setJobs] = useState([]);
  const [summary, setSummary] = useState({
    active_total: 0,
    pending: 0,
    in_progress: 0,
    waiting_parts: 0,
  });

  const [detailRow, setDetailRow] = useState(null);

  async function load() {
    setErr("");
    setLoading(true);
    try {
      // 1) Alerts
      const a = await apiFetch(`/maintenance/alerts.php?idle_threshold_minutes=${idleThreshold}`);
      setAlerts(Array.isArray(a.data) ? a.data : []);

      // 2) Active jobs list (pending + in_progress)
      const list = await apiFetch(`/maintenance/list.php?status=active&page=1&limit=300`);
      const rows = Array.isArray(list.data) ? list.data : [];
      setJobs(rows);

      // 3) Quick summary
      const pending = rows.filter(r => r.status === "pending").length;
      const inprog = rows.filter(r => r.status === "in_progress").length;

      const waitingParts = rows.filter(r => Number(r.parts_required) === 1 && !r.parts_received_at).length;

      setSummary({
        active_total: rows.length,
        pending,
        in_progress: inprog,
        waiting_parts: waitingParts,
      });
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    let alive = true;

    async function initial() {
      if (!alive) return;
      await load();
    }

    initial();

    const t = setInterval(() => {
      if (alive) load();
    }, 30000); // refresh every 30s

    return () => {
      alive = false;
      clearInterval(t);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [idleThreshold]);

  async function startJob(id) {
    try {
      await apiFetch("/maintenance/start.php", { method: "POST", body: { maintenance_log_id: id } });
      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  async function completeJob(id) {
    try {
      await apiFetch("/maintenance/complete.php", { method: "POST", body: { maintenance_log_id: id } });
      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  async function partsAction(id, action) {
    try {
      await apiFetch("/maintenance/parts.php", { method: "POST", body: { maintenance_log_id: id, action } });
      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  const waitingPartsJobs = useMemo(() => {
    return jobs.filter(r => Number(r.parts_required) === 1 && !r.parts_received_at);
  }, [jobs]);

  const slaBreaches = useMemo(() => {
    return jobs.filter(r =>
      r.status === "in_progress" &&
      r.expected_repair_minutes !== null &&
      r.expected_repair_minutes !== undefined &&
      Number(r.repair_minutes || 0) > Number(r.expected_repair_minutes || 0)
    );
  }, [jobs]);

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Control Center</h2>
          <p>Live operations monitor • refreshes every 30s</p>
        </div>

        <div style={{ display: "flex", gap: 10, flexWrap: "wrap", alignItems: "end" }}>
          <div className="field" style={{ marginTop: 0 }}>
            <label>Idle Threshold (minutes)</label>
            <input
              className="input"
              type="number"
              value={idleThreshold}
              onChange={(e) => setIdleThreshold(Number(e.target.value || 0))}
              style={{ width: 190 }}
            />
          </div>

          <button className="btn" onClick={load}>Refresh now</button>

          <span className="badge">Active: {summary.active_total}</span>
          <span className="badge warn">Pending: {summary.pending}</span>
          <span className="badge">In Progress: {summary.in_progress}</span>
          <span className="badge warn">Waiting Parts: {summary.waiting_parts}</span>

          <span className={`badge ${alerts.length === 0 ? "good" : alerts.length <= 2 ? "warn" : "danger"}`}>
            Alerts: {alerts.length}
          </span>
        </div>
      </div>

      {err && <div className="card"><div className="error">{err}</div></div>}
      {loading && <div className="card">Loading Control Center...</div>}

      {!loading && (
        <>
          {/* ALERTS + SLA */}
          <div className="grid" style={{ gridTemplateColumns: "1.2fr 1fr", gap: 14 }}>
            <div className="card">
              <div className="cardHead">
                <div>
                  <div style={{ fontWeight: 900 }}>Active Alerts</div>
                  <span>Idle too long • waiting parts • SLA breach</span>
                </div>
                <span className={`badge ${alerts.length === 0 ? "good" : alerts.length <= 2 ? "warn" : "danger"}`}>
                  {alerts.length}
                </span>
              </div>

              <div className="tableWrap">
                <table>
                  <thead>
                    <tr>
                      <th>Job</th>
                      <th>Vehicle</th>
                      <th>Type</th>
                      <th>Minutes</th>
                      <th>Status</th>
                      <th>Mechanic</th>
                      <th style={{ width: 240 }}>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {alerts.map((a) => (
                      <tr key={`${a.maintenance_log_id}-${a.type}`}>
                        <td>{a.maintenance_log_id}</td>
                        <td style={{ fontWeight: 800 }}>{a.plate_number}</td>
                        <td>
                          <span className={`badge ${a.type === "SLA_BREACH" ? "danger" : "warn"}`}>
                            {a.type}
                          </span>
                        </td>
                        <td>{a.minutes ?? "-"}</td>
                        <td><span className="badge">{a.status}</span></td>
                        <td>{a.mechanic_name || "-"}</td>
                        <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                          <button className="btn" onClick={() => setDetailRow(a)}>View</button>

                          {canManage && a.status === "pending" && (
                            <button className="btn" onClick={() => startJob(a.maintenance_log_id)}>
                              Start
                            </button>
                          )}

                          {canManage && a.status === "in_progress" && (
                            <button className="btn btnPrimary" onClick={() => completeJob(a.maintenance_log_id)}>
                              Complete
                            </button>
                          )}

                          {canManage && (
                            <>
                              <button className="btn" onClick={() => partsAction(a.maintenance_log_id, "request")}>
                                Req Parts
                              </button>
                              <button className="btn" onClick={() => partsAction(a.maintenance_log_id, "receive")}>
                                Recv
                              </button>
                            </>
                          )}
                        </td>
                      </tr>
                    ))}
                    {alerts.length === 0 && (
                      <tr>
                        <td colSpan="7" style={{ color: "var(--muted)" }}>
                          No alerts right now.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>

            <div className="card">
              <div className="cardHead">
                <div>
                  <div style={{ fontWeight: 900 }}>SLA Breaches</div>
                  <span>In-progress jobs exceeding expected repair time</span>
                </div>
                <span className={`badge ${slaBreaches.length === 0 ? "good" : "danger"}`}>
                  {slaBreaches.length}
                </span>
              </div>

              <div className="tableWrap">
                <table>
                  <thead>
                    <tr>
                      <th>Job</th>
                      <th>Vehicle</th>
                      <th>Repair</th>
                      <th>Expected</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    {slaBreaches.map((r) => (
                      <tr key={r.id}>
                        <td>{r.id}</td>
                        <td style={{ fontWeight: 800 }}>{r.plate_number}</td>
                        <td>{r.repair_minutes}m</td>
                        <td>{r.expected_repair_minutes}m</td>
                        <td>
                          <button className="btn" onClick={() => setDetailRow(r)}>View</button>
                        </td>
                      </tr>
                    ))}
                    {slaBreaches.length === 0 && (
                      <tr>
                        <td colSpan="5" style={{ color: "var(--muted)" }}>
                          No SLA breaches.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>

              <p style={{ marginTop: 10, color: "var(--muted)", fontSize: 13 }}>
                Tip: Set expected repair minutes (SLA) on each job to get accurate breach detection.
              </p>
            </div>
          </div>

          <div style={{ height: 14 }} />

          {/* WAITING PARTS + ACTIVE JOBS */}
          <div className="grid" style={{ gridTemplateColumns: "1fr", gap: 14 }}>
            <div className="card">
              <div className="cardHead">
                <div>
                  <div style={{ fontWeight: 900 }}>Waiting Parts</div>
                  <span>Jobs blocked by spare parts</span>
                </div>
                <span className={`badge ${waitingPartsJobs.length === 0 ? "good" : "warn"}`}>
                  {waitingPartsJobs.length}
                </span>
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
                      <th style={{ width: 260 }}>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {waitingPartsJobs.map((r) => (
                      <tr key={r.id} className="rowWarn">
                        <td>{r.id}</td>
                        <td style={{ fontWeight: 800 }}>
                          {r.plate_number} <span style={{ color: "var(--muted)" }}>({r.vehicle_model})</span>
                        </td>
                        <td><span className="badge">{r.status}</span></td>
                        <td>{r.mechanic_name || "-"}</td>
                        <td>{r.idle_minutes}m</td>
                        <td>{r.repair_minutes}m</td>
                        <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                          <button className="btn" onClick={() => setDetailRow(r)}>View</button>

                          {canManage && (
                            <>
                              <button className="btn" onClick={() => partsAction(r.id, "request")}>
                                Req Parts
                              </button>
                              <button className="btn btnPrimary" onClick={() => partsAction(r.id, "receive")}>
                                Mark Received
                              </button>
                            </>
                          )}

                          <a
                            className="btn"
                            href={`http://localhost:81/fleet/api/maintenance/job_print.php?maintenance_log_id=${r.id}`}
                            target="_blank"
                            rel="noreferrer"
                          >
                            Print/PDF
                          </a>
                        </td>
                      </tr>
                    ))}
                    {waitingPartsJobs.length === 0 && (
                      <tr>
                        <td colSpan="7" style={{ color: "var(--muted)" }}>
                          No jobs waiting for parts.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>

            <div className="card">
              <div className="cardHead">
                <div>
                  <div style={{ fontWeight: 900 }}>Active Jobs</div>
                  <span>Pending + In Progress (live)</span>
                </div>
                <span className="badge">{jobs.length}</span>
              </div>

              <div className="tableWrap">
                <table>
                  <thead>
                    <tr>
                      <th>Job</th>
                      <th>Vehicle</th>
                      <th>Issue</th>
                      <th>Status</th>
                      <th>Mechanic</th>
                      <th>Idle</th>
                      <th>Repair</th>
                      <th style={{ width: 340 }}>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {jobs.map((r) => (
                      <tr key={r.id}>
                        <td>{r.id}</td>
                        <td style={{ fontWeight: 800 }}>
                          {r.plate_number} <span style={{ color: "var(--muted)" }}>({r.vehicle_model})</span>
                        </td>
                        <td>{r.issue_title}</td>
                        <td><span className="badge">{r.status}</span></td>
                        <td>{r.mechanic_name || "-"}</td>
                        <td>{r.idle_minutes}m</td>
                        <td>{r.repair_minutes}m</td>
                        <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                          <button className="btn" onClick={() => setDetailRow(r)}>View</button>

                          {canManage && r.status === "pending" && (
                            <button className="btn" onClick={() => startJob(r.id)}>Start</button>
                          )}

                          {canManage && r.status === "in_progress" && (
                            <button className="btn btnPrimary" onClick={() => completeJob(r.id)}>Complete</button>
                          )}

                          {canManage && (
                            <>
                              <button className="btn" onClick={() => partsAction(r.id, "request")}>Req Parts</button>
                              <button className="btn" onClick={() => partsAction(r.id, "receive")}>Recv</button>
                            </>
                          )}

                          <a
                            className="btn"
                            href={`http://localhost:81/fleet/api/maintenance/job_print.php?maintenance_log_id=${r.id}`}
                            target="_blank"
                            rel="noreferrer"
                          >
                            Print/PDF
                          </a>
                        </td>
                      </tr>
                    ))}
                    {jobs.length === 0 && (
                      <tr>
                        <td colSpan="8" style={{ color: "var(--muted)" }}>
                          No active jobs.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </>
      )}

      {detailRow && (
        <DetailModal row={detailRow} onClose={() => setDetailRow(null)} />
      )}
    </>
  );
}

function DetailModal({ row, onClose }) {
  return (
    <div style={overlay}>
      <div className="card" style={{ width: 780, maxWidth: "95vw" }}>
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Job Details</div>
            <span>
              Job #{row.id || row.maintenance_log_id} • {row.plate_number || "-"}
            </span>
          </div>
          <button className="btn" onClick={onClose}>✕</button>
        </div>

        <div className="grid" style={{ gridTemplateColumns: "1fr 1fr", gap: 12 }}>
          <div className="card" style={{ padding: 12 }}>
            <div style={{ fontWeight: 900, marginBottom: 6 }}>Issue</div>
            <div style={{ color: "var(--muted)", fontSize: 13 }}>Title</div>
            <div style={{ fontWeight: 800 }}>{row.issue_title || "-"}</div>
            <div style={{ height: 10 }} />
            <div style={{ color: "var(--muted)", fontSize: 13 }}>Description</div>
            <div>{row.issue_description || "-"}</div>
          </div>

          <div className="card" style={{ padding: 12 }}>
            <div style={{ fontWeight: 900, marginBottom: 6 }}>Timeline</div>
            <div style={{ display: "grid", gap: 6 }}>
              <LineItem k="Arrival" v={row.arrival_time || "-"} />
              <LineItem k="Start" v={row.repair_start_time || "-"} />
              <LineItem k="End" v={row.repair_end_time || "-"} />
              <LineItem k="Exit" v={row.exit_time || "-"} />
            </div>
          </div>
        </div>

        <div style={{ height: 12 }} />

        <div className="grid" style={{ gridTemplateColumns: "repeat(4, 1fr)", gap: 12 }}>
          <MiniKPI title="Status" value={row.status || "-"} />
          <MiniKPI title="Idle (min)" value={row.idle_minutes ?? "-"} />
          <MiniKPI title="Repair (min)" value={row.repair_minutes ?? "-"} />
          <MiniKPI title="Downtime (min)" value={row.downtime_minutes ?? "-"} />
        </div>

        <div style={{ height: 12 }} />

        <div className="grid" style={{ gridTemplateColumns: "1fr 1fr", gap: 12 }}>
          <div className="card" style={{ padding: 12 }}>
            <div style={{ fontWeight: 900, marginBottom: 6 }}>Mechanic</div>
            <LineItem k="Assigned" v={row.mechanic_name || "-"} />
            <LineItem k="Expected Repair (SLA)" v={row.expected_repair_minutes ?? "-"} />
            <LineItem k="Delay Reason" v={row.delay_reason || "-"} />
          </div>

          <div className="card" style={{ padding: 12 }}>
            <div style={{ fontWeight: 900, marginBottom: 6 }}>Quality</div>
            <LineItem k="Rating" v={row.quality_rating ?? "-"} />
            <LineItem k="Comment" v={row.quality_comment || "-"} />
          </div>
        </div>
      </div>
    </div>
  );
}

function MiniKPI({ title, value }) {
  return (
    <div className="card" style={{ padding: 12 }}>
      <div style={{ color: "var(--muted)", fontSize: 12 }}>{title}</div>
      <div style={{ fontWeight: 900, fontSize: 18 }}>{value}</div>
    </div>
  );
}

function LineItem({ k, v }) {
  return (
    <div style={{ display: "flex", justifyContent: "space-between", gap: 10 }}>
      <span style={{ color: "var(--muted)" }}>{k}</span>
      <span style={{ fontWeight: 800, textAlign: "right" }}>{v}</span>
    </div>
  );
}

const overlay = {
  position: "fixed",
  inset: 0,
  background: "rgba(0,0,0,.6)",
  display: "flex",
  alignItems: "center",
  justifyContent: "center",
  padding: 16,
};