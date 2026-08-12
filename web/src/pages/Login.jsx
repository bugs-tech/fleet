import { useEffect, useMemo, useState } from "react";
import { useNavigate } from "react-router-dom";
import { login } from "../lib/auth";

const MESSAGE =
  "Bienvenue sur Morel Fleet Maintenance  ";

export default function Login() {
  const nav = useNavigate();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [err, setErr] = useState("");
  const [loading, setLoading] = useState(false);
  const [successAnim, setSuccessAnim] = useState(false);
  const [progress, setProgress] = useState(0);
  const [typedText, setTypedText] = useState("");

  const durationMs = 50;
  const intervalMs = 15;

  const targetSteps = useMemo(
    () => Math.ceil(durationMs / intervalMs),
    [durationMs, intervalMs]
  );

  async function handleSubmit(e) {
    e.preventDefault();
    setErr("");
    setLoading(true);

    try {
      await login(email, password);
      setSuccessAnim(true);
      setProgress(0);
      setTypedText("");
    } catch (e) {
      setErr(e.message);
      setLoading(false);
    }
  }

 useEffect(() => {
  if (!successAnim) return;

  let i = 0;
  const total = MESSAGE.length;

  function typeNext() {
    if (i <= total) {
      const currentText = MESSAGE.slice(0, i);
      setTypedText(currentText);

      // progress sync
      const pct = Math.round((i / total) * 100);
      setProgress(pct);

      // 👇 realistic typing speed
      let delay = 35 + Math.random() * 40; // base random speed

      // pause on punctuation
      const char = MESSAGE[i];
      if (char === "." || char === "," || char === ":") {
        delay += 200;
      }

      i++;

      setTimeout(typeNext, delay);
    } else {
      setProgress(100);

      setTimeout(() => {
        nav("/");
      }, 400);
    }
  }

  typeNext();
}, [successAnim, nav]);

  return (
    <div className="authBg">
      <div className="authCard">
        <div style={{ marginBottom: 10 }}>
          <div className="brand" style={{ marginBottom: 10 }}>
            <div className="dot" />
            <div>
              <h1>Morel Fleet Maintenance</h1>
              <p>Sign in to continue</p>
            </div>
          </div>
        </div>

        <form onSubmit={handleSubmit}>
          <div className="field">
            <label>Email</label>
            <input
              className="input"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              autoComplete="username"
            />
          </div>

          <div className="field">
            <label>Password</label>
            <input
              className="input"
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              autoComplete="current-password"
            />
          </div>

          {err && <div className="error">{err}</div>}

          <button
            className="btn btnPrimary"
            disabled={loading || successAnim}
            style={{ width: "100%", marginTop: 14 }}
          >
            {loading || successAnim ? "Signing in..." : "Login"}
          </button>
        </form>

        <p style={{ marginTop: 12, color: "var(--muted)", fontSize: 12 }}>
          Local deployment • MySQL (XAMPP) • Role-based access
        </p>
      </div>

      {successAnim && (
        <div className="loginSuccessOverlay">
          <div className="loginSuccessBox">
            <div className="truckScene">
              <div className="road" />
              <div className="truckWrap">
                <div className="truckBody">
                  <div className="truckCab" />
                  <div className="truckTrailer" />
                  <div className="truckWheel wheel1" />
                  <div className="truckWheel wheel2" />
                  <div className="truckWheel wheel3" />
                </div>
              </div>
            </div>

            <div className="loginAnimatedTitle">Starting system</div>

            <div className="typewriterBox">
              <span>{typedText}</span>
              <span className="typeCursor">|</span>
            </div>

            <div className="loginProgressWrap">
              <div
                className="loginProgressBar"
                style={{ width: `${progress}%` }}
              />
            </div>

            <div className="loginProgressText">{progress}%</div>
          </div>
        </div>
      )}
    </div>
  );
}