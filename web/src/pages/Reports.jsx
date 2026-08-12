import { useState } from "react";
import { downloadFile } from "../lib/download";
import { apiFetch } from "../lib/api";

export default function Reports() {
  const now = new Date();
  const [year, setYear] = useState(now.getFullYear());
  const [month, setMonth] = useState(now.getMonth() + 1);
  const [tab, setTab] = useState("monthly"); // monthly | mechanic | garage
  const [preview, setPreview] = useState(null);
  const [err, setErr] = useState("");

  async function loadPreview() {
    setErr("");
    setPreview(null);

    try {
      const path =
        tab === "monthly"
          ? `/reports/monthly.php?year=${year}&month=${month}`
          : tab === "mechanic"
          ? `/reports/mechanic.php?year=${year}&month=${month}`
          : `/reports/garage_history.php?year=${year}&month=${month}`;

      const res = await apiFetch(path);
      setPreview(res);
    } catch (e) {
      setErr(e.message);
    }
  }

  function exportCsv() {
    const base = "http://localhost:81/fleet/api";

    if (tab === "monthly") {
      downloadFile(
        `${base}/reports/monthly_export.csv.php?year=${year}&month=${month}`,
        `monthly_report_${year}_${String(month).padStart(2, "0")}.csv`
      );
    } else if (tab === "mechanic") {
      downloadFile(
        `${base}/reports/mechanic_export.csv.php?year=${year}&month=${month}`,
        `mechanic_report_${year}_${String(month).padStart(2, "0")}.csv`
      );
    } else {
      downloadFile(
        `${base}/reports/garage_history_export.csv.php?year=${year}&month=${month}`,
        `garage_history_${year}_${String(month).padStart(2, "0")}.csv`
      );
    }
  }

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Reports</h2>
          <p>Fleet, mechanic and garage incident reporting</p>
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

          <button className="btn" onClick={loadPreview}>
            Load Preview
          </button>
          <button className="btn btnPrimary" onClick={exportCsv}>
            Export Excel (CSV)
          </button>
        </div>
      </div>

      <div className="card" style={{ marginBottom: 14 }}>
        <div style={{ display: "flex", gap: 10, flexWrap: "wrap" }}>
          <button
            className={`btn ${tab === "monthly" ? "btnPrimary" : ""}`}
            onClick={() => setTab("monthly")}
          >
            Monthly Fleet Report
          </button>

          <button
            className={`btn ${tab === "mechanic" ? "btnPrimary" : ""}`}
            onClick={() => setTab("mechanic")}
          >
            Mechanic Performance
          </button>

          <button
            className={`btn ${tab === "garage" ? "btnPrimary" : ""}`}
            onClick={() => setTab("garage")}
          >
            Garage History
          </button>
        </div>

        <p style={{ marginTop: 10, color: "var(--muted)", fontSize: 13 }}>
          Tip: “Export Excel (CSV)” downloads a file that opens in Excel automatically.
        </p>
      </div>

      {err && <div className="error">{err}</div>}

      {!preview && (
        <div className="card">
          Click <b>Load Preview</b> to view summary before exporting.
        </div>
      )}

      {preview && tab === "monthly" && <MonthlyPreview data={preview} />}
      {preview && tab === "mechanic" && <MechanicPreview data={preview} />}
      {preview && tab === "garage" && <GarageHistoryPreview data={preview} />}
    </>
  );
}

function MonthlyPreview({ data }) {
  return (
    <div className="card">
      <div className="cardHead">
        <div>
          <div style={{ fontWeight: 900 }}>Monthly Summary</div>
          <span>
            {data.period?.start} → {data.period?.end}
          </span>
        </div>
        <span className="badge">Fleet</span>
      </div>

      <div className="grid cols4">
        <Metric title="Fleet Availability %" value={data.fleet?.availability_percent} />
        <Metric title="Fleet Downtime (min)" value={data.fleet?.downtime_minutes} />
        <Metric title="Fleet Repair (min)" value={data.fleet?.repair_minutes} />
        <Metric title="Fleet Idle (min)" value={data.fleet?.idle_minutes} />
      </div>

      <div style={{ height: 12 }} />

      <div className="tableWrap">
        <table>
          <thead>
            <tr>
              <th>Plate</th>
              <th>Model</th>
              <th>Availability %</th>
              <th>Downtime (min)</th>
              <th>Repair (min)</th>
              <th>Idle (min)</th>
            </tr>
          </thead>
          <tbody>
            {(data.per_vehicle || []).map((v) => (
              <tr key={v.vehicle_id}>
                <td style={{ fontWeight: 800 }}>{v.plate_number}</td>
                <td>{v.model}</td>
                <td>{v.availability_percent}</td>
                <td>{v.downtime_minutes}</td>
                <td>{v.repair_minutes}</td>
                <td>{v.idle_minutes}</td>
              </tr>
            ))}
            {(data.per_vehicle || []).length === 0 && (
              <tr>
                <td colSpan="6" style={{ color: "var(--muted)" }}>
                  No data
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function MechanicPreview({ data }) {
  return (
    <div className="card">
      <div className="cardHead">
        <div>
          <div style={{ fontWeight: 900 }}>Mechanic Summary</div>
          <span>
            {data.period?.start} → {data.period?.end}
          </span>
        </div>
        <span className="badge">Mechanics</span>
      </div>

      <div className="grid cols4">
        <Metric title="Mechanics Count" value={data.summary?.mechanics_count} />
        <Metric title="Total Jobs" value={data.summary?.total_jobs} />
        <Metric title="Total Completed" value={data.summary?.total_completed} />
        <Metric title="Avg Quality Rating" value={data.summary?.avg_quality_rating ?? "-"} />
      </div>

      <div style={{ height: 12 }} />

      <div className="tableWrap">
        <table>
          <thead>
            <tr>
              <th>Name</th>
              <th>Jobs</th>
              <th>Completed</th>
              <th>Avg Repair (min)</th>
              <th>Avg Idle (min)</th>
              <th>Avg Quality</th>
            </tr>
          </thead>
          <tbody>
            {(data.data || []).map((m) => (
              <tr key={m.mechanic_id}>
                <td style={{ fontWeight: 800 }}>{m.mechanic_name}</td>
                <td>{m.jobs_count}</td>
                <td>{m.completed_count}</td>
                <td>{m.avg_repair_minutes ?? "-"}</td>
                <td>{m.avg_idle_minutes ?? "-"}</td>
                <td>{m.avg_quality_rating ?? "-"}</td>
              </tr>
            ))}
            {(data.data || []).length === 0 && (
              <tr>
                <td colSpan="6" style={{ color: "var(--muted)" }}>
                  No data
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function GarageHistoryPreview({ data }) {
  return (
    <div className="card">
      <div className="cardHead">
        <div>
          <div style={{ fontWeight: 900 }}>Garage History</div>
          <span>
            {data.period?.start} → {data.period?.end}
          </span>
        </div>
        <span className="badge">Garage</span>
      </div>

      <div className="grid cols4">
        <Metric title="Incidents" value={data.summary?.total_incidents} />
        <Metric title="Completed" value={data.summary?.completed_count} />
        <Metric title="Still Active" value={data.summary?.active_count} />
        <Metric title="Parts Requests" value={data.summary?.parts_requests_count} />
      </div>

      <div style={{ height: 12 }} />

      <div className="tableWrap">
        <table>
          <thead>
            <tr>
              <th>Plate</th>
              <th>Model</th>
              <th>Entered Garage</th>
              <th>Issue Declared</th>
              <th>Declared By</th>
              <th>Mechanic</th>
              <th>Idle (min)</th>
              <th>Repair (min)</th>
              <th>Exit Time</th>
              <th>Parts Changed / Requested</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {(data.data || []).map((r) => (
              <tr key={r.maintenance_log_id}>
                <td style={{ fontWeight: 800 }}>{r.plate_number}</td>
                <td>{r.model}</td>
                <td>{r.arrival_time || "-"}</td>
                <td>{r.issue_title || "-"}</td>
                <td>{r.created_by_name || "-"}</td>
                <td>{r.mechanic_name || "Unassigned"}</td>
                <td>{r.idle_minutes ?? 0}</td>
                <td>{r.repair_minutes ?? 0}</td>
                <td>{r.exit_time || "-"}</td>
                <td>{r.parts_summary || "-"}</td>
                <td>
                  <span className="badge">{r.status}</span>
                </td>
              </tr>
            ))}
            {(data.data || []).length === 0 && (
              <tr>
                <td colSpan="11" style={{ color: "var(--muted)" }}>
                  No garage history found.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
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