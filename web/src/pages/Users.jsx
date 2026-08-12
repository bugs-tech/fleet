import { useEffect, useMemo, useState } from "react";
import { apiFetch } from "../lib/api";

export default function Users() {
  const [rows, setRows] = useState([]);
  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState("");

  const [q, setQ] = useState("");
  const [showCreate, setShowCreate] = useState(false);
  const [showReset, setShowReset] = useState(false);
  const [resetUser, setResetUser] = useState(null);

  async function load() {
    setErr("");
    setLoading(true);
    try {
      const res = await apiFetch("/users/list.php");
      setRows(res.data || []);
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => { load(); }, []);

  const filtered = useMemo(() => {
    const s = q.trim().toLowerCase();
    if (!s) return rows;
    return rows.filter(u =>
      String(u.name || "").toLowerCase().includes(s) ||
      String(u.email || "").toLowerCase().includes(s) ||
      String(u.role || "").toLowerCase().includes(s) ||
      String(u.status || "").toLowerCase().includes(s)
    );
  }, [rows, q]);

  async function toggleStatus(u) {
    const next = u.status === "active" ? "inactive" : "active";
    if (!confirm(`Set ${u.email} to ${next}?`)) return;
    try {
      await apiFetch("/users/status.php", { method: "POST", body: { id: u.id, status: next } });
      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  function openReset(u) {
    setResetUser(u);
    setShowReset(true);
  }

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Users</h2>
          <p>Admin-only user management (roles, access, passwords)</p>
        </div>

        <div style={{ display: "flex", gap: 10 }}>
          <input
            className="input"
            style={{ width: 280 }}
            placeholder="Search name/email/role..."
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
          <button className="btn btnPrimary" onClick={() => setShowCreate(true)}>
            + New User
          </button>
        </div>
      </div>

      {err && <div className="error">{err}</div>}
      {loading && <div className="card">Loading users...</div>}

      {!loading && (
        <div className="card">
          <div className="cardHead">
            <div>
              <div style={{ fontWeight: 800 }}>User List</div>
              <span>{filtered.length} users</span>
            </div>
            <span className="badge">Admin</span>
          </div>

          <div className="tableWrap">
            <table>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Name</th>
                  <th>Email</th>
                  <th>Role</th>
                  <th>Status</th>
                  <th>Created</th>
                  <th style={{ width: 260 }}>Actions</th>
                </tr>
              </thead>
              <tbody>
                {filtered.map((u) => (
                  <tr key={u.id}>
                    <td>{u.id}</td>
                    <td style={{ fontWeight: 700 }}>{u.name}</td>
                    <td>{u.email}</td>
                    <td><span className="badge">{u.role}</span></td>
                    <td>
                      <span className={`badge ${u.status === "active" ? "good" : ""}`}>
                        {u.status}
                      </span>
                    </td>
                    <td>{u.created_at || "-"}</td>
                    <td>
                      <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                        <button className="btn" onClick={() => toggleStatus(u)}>
                          {u.status === "active" ? "Deactivate" : "Activate"}
                        </button>
                        <button className="btn btnDanger" onClick={() => openReset(u)}>
                          Reset Password
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}

                {filtered.length === 0 && (
                  <tr>
                    <td colSpan="7" style={{ color: "var(--muted)" }}>
                      No users found.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {showCreate && (
        <CreateUserModal
          onClose={() => setShowCreate(false)}
          onSaved={async () => {
            setShowCreate(false);
            await load();
          }}
        />
      )}

      {showReset && resetUser && (
        <ResetPasswordModal
          user={resetUser}
          onClose={() => {
            setShowReset(false);
            setResetUser(null);
          }}
        />
      )}
    </>
  );
}

function CreateUserModal({ onClose, onSaved }) {
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [role, setRole] = useState("mechanic");
  const [status, setStatus] = useState("active");
  const [password, setPassword] = useState("");

  const [err, setErr] = useState("");
  const [loading, setLoading] = useState(false);

  async function save() {
    setErr("");
    setLoading(true);
    try {
      await apiFetch("/users/create.php", {
        method: "POST",
        body: { name, email, role, status, password },
      });
      await onSaved();
    } catch (e) {
      setErr(e.message);
      setLoading(false);
    }
  }

  return (
    <div style={overlay}>
      <div className="card" style={{ width: 560, maxWidth: "95vw" }}>
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Create User</div>
            <span>Assign role and initial password</span>
          </div>
          <button className="btn" onClick={onClose}>✕</button>
        </div>

        {err && <div className="error">{err}</div>}

        <div className="grid" style={{ gridTemplateColumns: "1fr 1fr" }}>
          <div className="field">
            <label>Full Name *</label>
            <input className="input" value={name} onChange={(e)=>setName(e.target.value)} />
          </div>

          <div className="field">
            <label>Email *</label>
            <input className="input" value={email} onChange={(e)=>setEmail(e.target.value)} />
          </div>

          <div className="field">
            <label>Role</label>
            <select className="input" value={role} onChange={(e)=>setRole(e.target.value)}>
              <option value="admin">admin</option>
              <option value="manager">manager</option>
              <option value="mechanic">mechanic</option>
            </select>
          </div>

          <div className="field">
            <label>Status</label>
            <select className="input" value={status} onChange={(e)=>setStatus(e.target.value)}>
              <option value="active">active</option>
              <option value="inactive">inactive</option>
            </select>
          </div>

          <div className="field" style={{ gridColumn: "1 / -1" }}>
            <label>Initial Password *</label>
            <input className="input" type="password" value={password} onChange={(e)=>setPassword(e.target.value)} />
          </div>
        </div>

        <div style={{ display: "flex", justifyContent: "flex-end", gap: 10, marginTop: 16 }}>
          <button className="btn" onClick={onClose}>Cancel</button>
          <button className="btn btnPrimary" onClick={save} disabled={loading}>
            {loading ? "Creating..." : "Create User"}
          </button>
        </div>
      </div>
    </div>
  );
}

function ResetPasswordModal({ user, onClose }) {
  const [newPass, setNewPass] = useState("");
  const [done, setDone] = useState(false);
  const [err, setErr] = useState("");
  const [loading, setLoading] = useState(false);

  async function reset() {
    setErr("");
    if (!newPass) return setErr("Enter a new password");
    if (!confirm(`Reset password for ${user.email}?`)) return;

    setLoading(true);
    try {
      await apiFetch("/users/reset_password.php", {
        method: "POST",
        body: { id: user.id, new_password: newPass },
      });
      setDone(true);
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  return (
    <div style={overlay}>
      <div className="card" style={{ width: 520, maxWidth: "95vw" }}>
        <div className="cardHead">
          <div>
            <div style={{ fontWeight: 900 }}>Reset Password</div>
            <span>{user.name} • {user.email}</span>
          </div>
          <button className="btn" onClick={onClose}>✕</button>
        </div>

        {err && <div className="error">{err}</div>}

        {!done ? (
          <>
            <div className="field">
              <label>New Password</label>
              <input className="input" type="password" value={newPass} onChange={(e)=>setNewPass(e.target.value)} />
            </div>

            <p style={{ marginTop: 10, color: "var(--muted)", fontSize: 13 }}>
              Only admins can reset passwords. This action is recorded in the audit logs.
            </p>

            <div style={{ display: "flex", justifyContent: "flex-end", gap: 10, marginTop: 16 }}>
              <button className="btn" onClick={onClose}>Cancel</button>
              <button className="btn btnDanger" onClick={reset} disabled={loading}>
                {loading ? "Resetting..." : "Reset Password"}
              </button>
            </div>
          </>
        ) : (
          <>
            <div className="badge good" style={{ display: "inline-block" }}>
              Password reset successfully
            </div>

            <p style={{ marginTop: 10, color: "var(--muted)", fontSize: 13 }}>
              Send the new password securely to the user.
            </p>

            <div style={{ display: "flex", justifyContent: "flex-end", marginTop: 16 }}>
              <button className="btn btnPrimary" onClick={onClose}>
                Done
              </button>
            </div>
          </>
        )}
      </div>
    </div>
  );
}

const overlay = {
  position: "fixed",
  inset: 0,
  background: "rgba(0,0,0,.55)",
  display: "flex",
  alignItems: "center",
  justifyContent: "center",
  padding: 16,
};