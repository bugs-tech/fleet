import { useEffect, useState } from "react";
import { apiFetch } from "../lib/api";

export default function Dashboard() {
  const [data, setData] = useState(null);
  const [err, setErr] = useState("");

  useEffect(() => {
    (async () => {
      try {
        const res = await apiFetch("/reports/dashboard.php?year=2026&month=3");
        setData(res);
      } catch (e) {
        setErr(e.message);
      }
    })();
  }, []);

  if (err) return <div style={{ padding: 20, color: "crimson" }}>{err}</div>;
  if (!data) return <div style={{ padding: 20 }}>Loading dashboard...</div>;

  return (
    <div style={{ padding: 20 }}>
      <h2>Dashboard</h2>

      <div style={{ display:"grid", gap:12, gridTemplateColumns:"repeat(auto-fit, minmax(220px, 1fr))" }}>
        <Card title="Vehicles Total" value={data.vehicles.total} />
        <Card title="Available" value={data.vehicles.available} />
        <Card title="Under Repair" value={data.vehicles.under_repair} />
        <Card title="Waiting Parts" value={data.vehicles.waiting_parts} />
        <Card title="Active Pending" value={data.repairs.active_pending} />
        <Card title="In Progress" value={data.repairs.active_in_progress} />
        <Card title="Completed This Month" value={data.repairs.completed_this_month} />
        <Card title="Fleet Availability %" value={data.availability.fleet_availability_percent} />
      </div>

      <h3 style={{ marginTop: 24 }}>Top Mechanics</h3>
      <div style={{ overflowX: "auto" }}>
        <table border="1" cellPadding="8" style={{ borderCollapse:"collapse", width:"100%" }}>
          <thead>
            <tr>
              <th>Name</th>
              <th>Completed</th>
              <th>Total Repair (mins)</th>
              <th>Avg Repair (mins)</th>
            </tr>
          </thead>
          <tbody>
            {data.top_mechanics.map(m => (
              <tr key={m.id}>
                <td>{m.name}</td>
                <td>{m.completed_count}</td>
                <td>{m.total_repair_minutes}</td>
                <td>{m.avg_repair_minutes ?? "-"}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function Card({ title, value }) {
  return (
    <div style={{ border:"1px solid #ddd", borderRadius: 10, padding: 14 }}>
      <div style={{ fontSize: 12, opacity: 0.7 }}>{title}</div>
      <div style={{ fontSize: 28, fontWeight: 700 }}>{value}</div>
    </div>
  );
}