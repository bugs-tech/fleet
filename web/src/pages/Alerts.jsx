import { useEffect, useState } from "react";
import { apiFetch } from "../lib/api";
import { useNavigate } from "react-router-dom";

export default function Alerts() {
  const [rows, setRows] = useState([]);
  const [err, setErr] = useState("");
  const [loading, setLoading] = useState(true);

  const navigate = useNavigate();

      function goToApproval(id) {
        navigate(`/maintenance?log=${id}`);
      }

  async function load() {
    setErr("");
    setLoading(true);
    try {
      const res = await apiFetch("/maintenance/alerts.php?idle_threshold_minutes=120");
      setRows(res.data || []);
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => { load(); }, []);

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Alerts</h2>
          <p>Idle delays, SLA breaches, and parts waiting</p>
        </div>
        <button className="btn" onClick={load}>Refresh</button>
      </div>

      {err && <div className="error">{err}</div>}
      {loading && <div className="card">Loading alerts...</div>}

      {!loading && (
        <div className="card">
          <div className="cardHead">
            <div>
              <div style={{ fontWeight: 900 }}>Flagged Jobs</div>
              <span>{rows.length} alerts</span>
            </div>
            <span className="badge">Realtime</span>
          </div>

          <div className="tableWrap">
            <table>
              <thead>
                <tr>
                  <th>Job ID</th>
                  <th>Vehicle</th>
                  <th>Status</th>
                  <th>Mechanic</th>
                  <th>Idle (min)</th>
                  <th>Repair (min)</th>
                  <th>Expected</th>
                  <th>Flags</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => (
                  <tr key={r.maintenance_log_id}>
                    <td>{r.maintenance_log_id}</td>
                    <td style={{ fontWeight: 800 }}>{r.vehicle.plate_number} <span style={{color:"var(--muted)"}}>({r.vehicle.model})</span></td>
                    <td><span className="badge">{r.status}</span></td>
                    <td>{r.mechanic || "-"}</td>
                    <td>{r.idle_minutes}</td>
                    <td>{r.repair_minutes}</td>
                    <td>{r.expected_repair_minutes ?? "-"}</td>
                    <td>
                      {(r.flags || []).map((f, i) => (
                        <span key={i} className="badge warn" style={{ marginRight: 6 }}>
                          {f.type}
                        </span>
                      ))}
                      <button
                          className="btn btnPrimary"
                          onClick={() => goToApproval(r.maintenance_log_id)}
                        >
                          View
                        </button>
                    </td>
                  </tr>
                ))}
                {rows.length === 0 && (
                  <tr>
                    <td colSpan="8" style={{ color:"var(--muted)" }}>
                      No alerts right now.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </>
  );
}