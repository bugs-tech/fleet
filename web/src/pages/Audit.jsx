import { downloadFile } from "../lib/download";
import { Fragment,useEffect, useMemo, useState } from "react";
import { apiFetch } from "../lib/api";



export default function Audit() {
  const [rows, setRows] = useState([]);
  const [err, setErr] = useState("");
  const [loading, setLoading] = useState(true);

  const [q, setQ] = useState("");
  const [action, setAction] = useState("");
  const [entity, setEntity] = useState("");
  const [from, setFrom] = useState(() => {
    const d = new Date(); d.setDate(d.getDate() - 30);
    return d.toISOString().slice(0, 10);
  });
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10));

  const [page, setPage] = useState(1);
  const [pages, setPages] = useState(1);

  const [expandedId, setExpandedId] = useState(null);

  const queryString = useMemo(() => {
    const p = new URLSearchParams();
    p.set("page", String(page));
    p.set("limit", "25");
    if (q.trim()) p.set("q", q.trim());
    if (action) p.set("action", action);
    if (entity) p.set("entity", entity);
    if (from) p.set("from", from);
    if (to) p.set("to", to);
    return p.toString();
  }, [q, action, entity, from, to, page]);

  async function load() {
    setErr("");
    setLoading(true);
    try {
      const res = await apiFetch(`/audit/list.php?${queryString}`);
      setRows(res.data || []);
      setPages(res.pagination?.pages || 1);
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => { load(); }, [queryString]);

  function toggleRow(id) {
    setExpandedId(prev => (prev === id ? null : id));
  }

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Audit Logs</h2>
          <p>Track all activity: who did what, when, and what changed</p>
        </div>
      </div>

      <div className="card" style={{ marginBottom: 14 }}>
        <div className="grid" style={{ gridTemplateColumns: "2fr 1fr 1fr 1fr 1fr", gap: 10 }}>
          <div className="field" style={{ marginTop: 0 }}>
            <label>Search</label>
            <input className="input" value={q} onChange={(e)=>{ setQ(e.target.value); setPage(1); }} placeholder="user, email, action, entity..." />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Action</label>
            <input className="input" value={action} onChange={(e)=>{ setAction(e.target.value); setPage(1); }} placeholder="e.g. CREATE_USER" />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Entity</label>
            <input className="input" value={entity} onChange={(e)=>{ setEntity(e.target.value); setPage(1); }} placeholder="e.g. vehicles" />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>From</label>
            <input className="input" type="date" value={from} onChange={(e)=>{ setFrom(e.target.value); setPage(1); }} />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>To</label>
            <input className="input" type="date" value={to} onChange={(e)=>{ setTo(e.target.value); setPage(1); }} />
          </div>
        </div>

        <div style={{ display:"flex", justifyContent:"space-between", alignItems:"center", marginTop: 12 }}>
            <span className="badge">Page {page} / {pages}</span>

            <div style={{ display:"flex", gap: 10 }}>
                <button
                className="btn btnPrimary"
                onClick={() =>
                    downloadFile(
                    `http://localhost:81/fleet/api/audit/export.csv.php?from=${from}&to=${to}`,
                    `audit_${from}_to_${to}.csv`
                    )
                }
                >
                Export Audit (CSV)
                </button>

                <button className="btn" disabled={page<=1} onClick={()=>setPage(p=>p-1)}>
                Prev
                </button>

                <button className="btn" disabled={page>=pages} onClick={()=>setPage(p=>p+1)}>
                Next
                </button>
            </div>
            </div>
      </div>

      {err && <div className="error">{err}</div>}
      {loading && <div className="card">Loading audit logs...</div>}

      {!loading && (
        <div className="card">
          <div className="cardHead">
            <div>
              <div style={{ fontWeight: 800 }}>Activity</div>
              <span>Click a row to see changes</span>
            </div>
            <span className="badge">Audit</span>
          </div>

          <div className="tableWrap">
            <table>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Time</th>
                  <th>User</th>
                  <th>Role</th>
                  <th>Action</th>
                  <th>Entity</th>
                  <th>Entity ID</th>
                  <th>IP</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => (
                  <Fragment key={r.id}>
                    <tr  onClick={()=>toggleRow(r.id)} style={{ cursor:"pointer" }}>
                      <td>{r.id}</td>
                      <td>{r.created_at}</td>
                      <td>{r.user_name || "System"} <span style={{ color:"var(--muted)" }}>({r.user_email || "-"})</span></td>
                      <td><span className="badge">{r.user_role || "-"}</span></td>
                      <td style={{ fontWeight: 800 }}>{r.action}</td>
                      <td>{r.entity}</td>
                      <td>{r.entity_id}</td>
                      <td>{r.ip_address || "-"}</td>
                    </tr>

                    {expandedId === r.id && (
                      <tr >
                        <td colSpan="8" style={{ background:"rgba(255,255,255,.02)" }}>
                          <div className="grid" style={{ gridTemplateColumns:"1fr 1fr", gap: 12 }}>
                            <div>
                              <div style={{ fontWeight: 800, marginBottom: 6 }}>Old Values</div>
                              <pre style={pre}>{JSON.stringify(r.old_values, null, 2) || "null"}</pre>
                            </div>
                            <div>
                              <div style={{ fontWeight: 800, marginBottom: 6 }}>New Values</div>
                              <pre style={pre}>{JSON.stringify(r.new_values, null, 2) || "null"}</pre>
                            </div>
                          </div>

                          <div style={{ marginTop: 10, color:"var(--muted)", fontSize: 12 }}>
                            User-Agent: {r.user_agent || "-"}
                          </div>
                        </td>
                      </tr>
                    )}
                  </Fragment>
                ))}

                {rows.length === 0 && (
                  <tr>
                    <td colSpan="8" style={{ color:"var(--muted)" }}>
                      No audit logs found for selected filters.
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

const pre = {
  margin: 0,
  padding: 12,
  borderRadius: 12,
  border: "1px solid var(--line)",
  background: "rgba(0,0,0,.25)",
  overflow: "auto",
  maxHeight: 260,
  fontSize: 12
};