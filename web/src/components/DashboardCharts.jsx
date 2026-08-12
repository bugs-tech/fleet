import {
  ResponsiveContainer,
  LineChart, Line,
  XAxis, YAxis, Tooltip,
  BarChart, Bar,
  PieChart, Pie, Cell,
  Legend,
  CartesianGrid
} from "recharts";

export default function DashboardCharts({
  trend = [],
  top = [],
  status = [],
  alertsTrend = [],
  jobsTrend = [],
  mechanics = []
}) {
  const pieColors = ["#4f8cff", "#22c55e", "#f59e0b", "#ef4444", "#a855f7", "#14b8a6"];

  const hasTrend = Array.isArray(trend) && trend.length > 0;
  const hasTop = Array.isArray(top) && top.length > 0;
  const hasStatus = Array.isArray(status) && status.length > 0;

  const hasAlertsTrend = Array.isArray(alertsTrend) && alertsTrend.length > 0;
  const hasJobsTrend = Array.isArray(jobsTrend) && jobsTrend.length > 0;
  const hasMechanics = Array.isArray(mechanics) && mechanics.length > 0;

  return (
    <div className="grid" style={{ gridTemplateColumns: "2fr 1fr", gap: 14 }}>
      {/* 1) Availability Trend */}
      <div className="card">
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Availability Trend</div>
            <span>Daily availability (%)</span>
          </div>
          <span className="badge">Line</span>
        </div>

        <div style={{ width: "100%", height: 280, minHeight: 280 }}>
          {hasTrend ? (
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={trend}>
                <CartesianGrid strokeDasharray="3 3" opacity={0.25} />
                <XAxis dataKey="day" />
                <YAxis domain={[0, 100]} />
                <Tooltip />
                <Line type="monotone" dataKey="availability" strokeWidth={2} dot={false} />
              </LineChart>
            </ResponsiveContainer>
          ) : (
            <EmptyChart />
          )}
        </div>
      </div>

      {/* 2) Vehicle Status Pie */}
      <div className="card">
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Vehicle Status</div>
            <span>Current distribution</span>
          </div>
          <span className="badge">Pie</span>
        </div>

        <div style={{ width: "100%", height: 280, minHeight: 280 }}>
          {hasStatus ? (
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie data={status} dataKey="count" nameKey="status" outerRadius={95} label>
                  {status.map((_, i) => (
                    <Cell key={i} fill={pieColors[i % pieColors.length]} />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
          ) : (
            <EmptyChart />
          )}
        </div>
      </div>

      {/* 3) Alerts Trend */}
      <div className="card">
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Alerts Trend</div>
            <span>Daily alerts (idle / SLA / parts)</span>
          </div>
          <span className="badge">Line</span>
        </div>

        <div style={{ width: "100%", height: 280, minHeight: 280 }}>
          {hasAlertsTrend ? (
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={alertsTrend}>
                <CartesianGrid strokeDasharray="3 3" opacity={0.25} />
                <XAxis dataKey="day" />
                <YAxis allowDecimals={false} />
                <Tooltip />
                <Legend />
                <Line type="monotone" dataKey="total" strokeWidth={2} dot={false} />
                <Line type="monotone" dataKey="idle_too_long" strokeWidth={2} dot={false} />
                <Line type="monotone" dataKey="sla_breach" strokeWidth={2} dot={false} />
                <Line type="monotone" dataKey="waiting_parts" strokeWidth={2} dot={false} />
              </LineChart>
            </ResponsiveContainer>
          ) : (
            <EmptyChart hint="No alert trend data yet." />
          )}
        </div>
      </div>

      {/* 4) Jobs Trend */}
      <div className="card">
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Jobs Trend</div>
            <span>Daily jobs by status</span>
          </div>
          <span className="badge">Stacked</span>
        </div>

        <div style={{ width: "100%", height: 280, minHeight: 280 }}>
          {hasJobsTrend ? (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={jobsTrend}>
                <CartesianGrid strokeDasharray="3 3" opacity={0.25} />
                <XAxis dataKey="day" />
                <YAxis allowDecimals={false} />
                <Tooltip />
                <Legend />
                <Bar dataKey="pending" stackId="a" fill="#f59e0b" />
                <Bar dataKey="in_progress" stackId="a" fill="#3b82f6"  />
                <Bar dataKey="completed" stackId="a" fill="#10b981" />
              </BarChart>
            </ResponsiveContainer>
          ) : (
            <EmptyChart hint="No jobs trend data yet." />
          )}
        </div>
      </div>

      {/* 5) Top Downtime Vehicles */}
      <div className="card" style={{ gridColumn: "1 / -1" }}>
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Top Downtime Vehicles</div>
            <span>Most downtime minutes in selected month</span>
          </div>
          <span className="badge">Bar</span>
        </div>

        <div style={{ width: "100%", height: 280, minHeight: 280 }}>
          {hasTop ? (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={top}>
                <CartesianGrid strokeDasharray="3 3" opacity={0.25} />
                <XAxis dataKey="plate_number" />
                <YAxis />
                <Tooltip />
                <Bar dataKey="downtime_minutes" fill="#ef4444" />
              </BarChart>
            </ResponsiveContainer>
          ) : (
            <EmptyChart />
          )}
        </div>
      </div>

      
    </div>
  );
}

function EmptyChart({ hint = "No data yet." }) {
  return (
    <div
      style={{
        height: "100%",
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        color: "var(--muted)",
        border: "1px dashed rgba(255,255,255,.15)",
        borderRadius: 14
      }}
    >
      {hint}
    </div>
  );
}