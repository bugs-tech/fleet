import { useEffect, useState } from "react";
import { apiFetch } from "../lib/api";

export default function PMDue() {
  const [rows, setRows] = useState([]);
  const [summary, setSummary] = useState({
    total: 0,
    due_count: 0,
    overdue_count: 0,
    upcoming_count: 0,
  });
  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState("");

  const [daysAhead, setDaysAhead] = useState(7);

  const [donePlan, setDonePlan] = useState(null);
  const [performedDate, setPerformedDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [performedKm, setPerformedKm] = useState("");
  const [notes, setNotes] = useState("");

  async function load() {
    setErr("");
    setLoading(true);
    try {
      const res = await apiFetch(`/pm/due.php?days_ahead=${daysAhead}`);
      setRows(res.data || []);
      setSummary(res.summary || {});
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
  }, [daysAhead]);

  async function markDone() {
    try {
      await apiFetch("/pm/mark_done.php", {
        method: "POST",
        body: {
          pm_plan_id: donePlan.id,
          performed_date: performedDate,
          performed_km: donePlan.interval_type === "km" ? performedKm : "",
          notes,
        },
      });

      setDonePlan(null);
      setPerformedDate(new Date().toISOString().slice(0, 10));
      setPerformedKm("");
      setNotes("");

      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>PM Due List</h2>
          <p>Upcoming and overdue preventive maintenance</p>
        </div>

        <div style={{ display: "flex", gap: 10, alignItems: "end" }}>
          <div className="field" style={{ marginTop: 0 }}>
            <label>Days Ahead</label>
            <input
              className="input"
              type="number"
              value={daysAhead}
              onChange={(e) => setDaysAhead(e.target.value)}
              style={{ width: 120 }}
            />
          </div>

          <button className="btn" onClick={load}>Refresh</button>
        </div>
      </div>

      <div className="grid cols4" style={{ marginBottom: 14 }}>
        <MiniCard title="Total Plans" value={summary.total} badge="" />
        <MiniCard title="Due" value={summary.due_count} badge="warn" />
        <MiniCard title="Overdue" value={summary.overdue_count} badge="danger" />
        <MiniCard title="Upcoming" value={summary.upcoming_count} badge="good" />
      </div>

      {err && <div className="error">{err}</div>}
      {loading && <div className="card">Loading PM due list...</div>}

      {!loading && (
        <div className="card">
          <div className="cardHead">
            <div>
              <div style={{ fontWeight: 900 }}>Due Plans</div>
              <span>{rows.length} records</span>
            </div>
            <span className="badge">Due</span>
          </div>

          <div className="tableWrap">
            <table>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Vehicle</th>
                  <th>Plan</th>
                  <th>Type</th>
                  <th>Next Due</th>
                  <th>Current KM</th>
                  <th>Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => (
                  <tr key={r.id}>
                    <td>{r.id}</td>
                    <td style={{ fontWeight: 800 }}>
                      {r.plate_number} <span style={{ color: "var(--muted)" }}>({r.model})</span>
                    </td>
                    <td>{r.title}</td>
                    <td><span className="badge">{r.interval_type}</span></td>
                    <td>
                      {r.interval_type === "days"
                        ? (r.next_due_date || "-")
                        : (r.next_due_km ?? "-")}
                    </td>
                    <td>{r.current_km ?? "-"}</td>
                    <td>
                      <span className={`badge ${r.due_status === "overdue" ? "danger" : "warn"}`}>
                        {r.due_status}
                      </span>
                    </td>
                    <td>
                      <button className="btn btnPrimary" onClick={() => setDonePlan(r)}>
                        Mark Done
                      </button>
                      
                    </td>
                  </tr>
                ))}
                {rows.length === 0 && (
                  <tr>
                    <td colSpan="8" style={{ color: "var(--muted)" }}>
                      No due PM plans right now.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {donePlan && (
        <div style={overlay}>
          <div className="card" style={{ width: 520, maxWidth: "95vw" }}>
            <div className="cardHead">
              <strong>Mark PM Done</strong>
              <button className="btn" onClick={() => setDonePlan(null)}>✕</button>
            </div>

            <div className="field">
              <label>Plan</label>
              <input
                className="input"
                value={`${donePlan.title} - ${donePlan.plate_number}`}
                disabled
              />
            </div>

            <div className="field">
              <label>Performed Date</label>
              <input
                className="input"
                type="date"
                value={performedDate}
                onChange={(e) => setPerformedDate(e.target.value)}
              />
            </div>

            {donePlan.interval_type === "km" && (
              <div className="field">
                <label>Performed KM</label>
                <input
                  className="input"
                  type="number"
                  value={performedKm}
                  onChange={(e) => setPerformedKm(e.target.value)}
                  placeholder="Enter current odometer"
                />
              </div>
            )}

            <div className="field">
              <label>Notes</label>
              <textarea
                className="input"
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                style={{ minHeight: 90 }}
                placeholder="Optional notes..."
              />
            </div>

            <div style={{ display: "flex", justifyContent: "flex-end", gap: 10 }}>
              <button className="btn" onClick={() => setDonePlan(null)}>Cancel</button>
              <button className="btn btnPrimary" onClick={markDone}>
                Save
              </button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}

function MiniCard({ title, value, badge }) {
  return (
    <div className="card">
      <div className="cardHead">
        <span>{title}</span>
        <span className={`badge ${badge || ""}`}>PM</span>
      </div>
      <div className="metric">{value ?? 0}</div>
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
  padding: 20,
};