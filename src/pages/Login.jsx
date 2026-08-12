import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { login } from "../lib/auth";

export default function Login() {
  const nav = useNavigate();
  const [email, setEmail] = useState("admin@gm.com");
  const [password, setPassword] = useState("12345");
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState("");

  async function onSubmit(e) {
    e.preventDefault();
    setErr("");
    setLoading(true);
    try {
      await login(email, password);
      nav("/");
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  return (
    <div style={{ maxWidth: 420, margin: "80px auto", padding: 20 }}>
      <h2>Fleet Maintenance Admin</h2>
      <p>Sign in to continue</p>

      <form onSubmit={onSubmit}>
        <label>Email</label>
        <input value={email} onChange={(e)=>setEmail(e.target.value)} style={{ width:"100%", padding:10, margin:"6px 0 12px" }} />

        <label>Password</label>
        <input type="password" value={password} onChange={(e)=>setPassword(e.target.value)} style={{ width:"100%", padding:10, margin:"6px 0 12px" }} />

        {err && <div style={{ color:"crimson", marginBottom: 12 }}>{err}</div>}

        <button disabled={loading} style={{ width:"100%", padding:10 }}>
          {loading ? "Signing in..." : "Login"}
        </button>
      </form>
    </div>
  );
}