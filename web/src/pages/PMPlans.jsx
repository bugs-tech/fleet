import { useEffect, useState } from "react";
import { apiFetch } from "../lib/api";

export default function PMPlans() {
  const [rows, setRows] = useState([]);
  const [vehicles, setVehicles] = useState([]);
  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState("");

  const [vehicleId, setVehicleId] = useState("");
  const [title, setTitle] = useState("");
  const [description, setDescription] = useState("");
  const [intervalType, setIntervalType] = useState("days");
  const [intervalValue, setIntervalValue] = useState("");
  const [lastServiceDate, setLastServiceDate] = useState("");
  const [lastServiceKm, setLastServiceKm] = useState("");
  const [remindDaysBefore, setRemindDaysBefore] = useState(7);
  const [autoCreateJob, setAutoCreateJob] = useState(false);

  async function load() {
    setErr("");
    setLoading(true);
    try {
      const [plans, veh] = await Promise.all([
        apiFetch("/pm/list.php"),
        apiFetch("/vehicles/list.php"),
      ]);
      setRows(plans.data || []);
      setVehicles(veh.data || []);
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
  }, []);

  async function createPlan() {
    try {
      await apiFetch("/pm/create.php", {
        method: "POST",
        body: {
          vehicle_id: Number(vehicleId),
          title,
          description,
          interval_type: intervalType,
          interval_value: Number(intervalValue),
          last_service_date: intervalType === "days" ? lastServiceDate : "",
          last_service_km: intervalType === "km" ? lastServiceKm : "",
          remind_days_before: Number(remindDaysBefore),
          auto_create_job: autoCreateJob ? 1 : 0,
        },
      });

      setVehicleId("");
      setTitle("");
      setDescription("");
      setIntervalType("days");
      setIntervalValue("");
      setLastServiceDate("");
      setLastServiceKm("");
      setRemindDaysBefore(7);
      setAutoCreateJob(false);

      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Preventive Maintenance Plans</h2>
          <p>Create and manage scheduled service plans</p>
        </div>
      </div>

      <div className="card" style={{ marginBottom: 14 }}>
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Create PM Plan</div>
            <span>Days-based or KM-based maintenance schedule</span>
          </div>
          <span className="badge">PM</span>
        </div>

        <div className="grid" style={{ gridTemplateColumns: "repeat(2, 1fr)", gap: 12 }}>
          <div className="field">
            <label>Vehicle</label>
            <select className="input" value={vehicleId} onChange={(e) => setVehicleId(e.target.value)}>
              <option value="">Select vehicle</option>
              {vehicles.map((v) => (
                <option key={v.id} value={v.id}>
                  {v.plate_number} ({v.model})
                </option>
              ))}
            </select>
          </div>

          <div className="field">
            <label>Plan Title</label>
            <input
              className="input"
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              placeholder="e.g. Oil Change"
            />
          </div>

          <div className="field" style={{ gridColumn: "1 / -1" }}>
            <label>Description</label>
            <textarea
              className="input"
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              placeholder="Optional notes..."
              style={{ minHeight: 90 }}
            />
          </div>

          <div className="field">
            <label>Interval Type</label>
            <select className="input" value={intervalType} onChange={(e) => setIntervalType(e.target.value)}>
              <option value="days">Days</option>
              <option value="km">KM</option>
            </select>
          </div>

          <div className="field">
            <label>Interval Value</label>
            <input
              className="input"
              type="number"
              value={intervalValue}
              onChange={(e) => setIntervalValue(e.target.value)}
              placeholder={intervalType === "days" ? "e.g. 90" : "e.g. 5000"}
            />
          </div>

          {intervalType === "days" ? (
            <div className="field">
              <label>Last Service Date</label>
              <input
                className="input"
                type="date"
                value={lastServiceDate}
                onChange={(e) => setLastServiceDate(e.target.value)}
              />
            </div>
          ) : (
            <div className="field">
              <label>Last Service KM</label>
              <input
                className="input"
                type="number"
                value={lastServiceKm}
                onChange={(e) => setLastServiceKm(e.target.value)}
                placeholder="e.g. 12000"
              />
            </div>
          )}

          <div className="field">
            <label>Remind Days Before</label>
            <input
              className="input"
              type="number"
              value={remindDaysBefore}
              onChange={(e) => setRemindDaysBefore(e.target.value)}
            />
          </div>

          <div className="field" style={{ display: "flex", alignItems: "end" }}>
            <label style={{ display: "flex", gap: 8, alignItems: "center" }}>
              <input
                type="checkbox"
                checked={autoCreateJob}
                onChange={(e) => setAutoCreateJob(e.target.checked)}
              />
              Auto-create job when due
            </label>
          </div>
        </div>

        <div style={{ display: "flex", justifyContent: "flex-end", marginTop: 14 }}>
          <button
            className="btn btnPrimary"
            onClick={createPlan}
            disabled={!vehicleId || !title || !intervalValue}
          >
            Create Plan
          </button>
        </div>
      </div>

      {err && <div className="error">{err}</div>}
      {loading && <div className="card">Loading PM plans...</div>}

      {!loading && (
        <div className="card">
          <div className="cardHead">
            <div>
              <div style={{ fontWeight: 900 }}>Existing Plans</div>
              <span>{rows.length} plans</span>
            </div>
            <span className="badge">List</span>
          </div>

          <div className="tableWrap">
            <table>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Vehicle</th>
                  <th>Title</th>
                  <th>Type</th>
                  <th>Interval</th>
                  <th>Next Due</th>
                  <th>Status</th>
                  <th>Auto Job</th>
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
                    <td>{r.interval_value}</td>
                    <td>
                      {r.interval_type === "days"
                        ? (r.next_due_date || "-")
                        : (r.next_due_km ?? "-")}
                    </td>
                    <td>
                      <span className={`badge ${r.status === "active" ? "good" : "warn"}`}>
                        {r.status}
                      </span>
                    </td>
                    <td>{Number(r.auto_create_job) === 1 ? "Yes" : "No"}</td>
                  </tr>
                ))}
                {rows.length === 0 && (
                  <tr>
                    <td colSpan="8" style={{ color: "var(--muted)" }}>
                      No PM plans found.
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