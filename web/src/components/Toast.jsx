import { createContext, useContext, useCallback, useState } from "react";

const ToastCtx = createContext(null);

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);

  const push = useCallback((msg, type = "info") => {
    const id = Math.random().toString(16).slice(2);
    setToasts((t) => [...t, { id, msg, type }]);
    setTimeout(() => setToasts((t) => t.filter((x) => x.id !== id)), 3500);
  }, []);

  return (
    <ToastCtx.Provider value={{ push }}>
      {children}
      <div style={wrap}>
        {toasts.map((t) => (
          <div
            key={t.id}
            style={{
              ...toast,
              ...(t.type === "danger" ? danger : t.type === "warn" ? warn : {}),
            }}
          >
            {t.msg}
          </div>
        ))}
      </div>
    </ToastCtx.Provider>
  );
}

export function useToast() {
  return useContext(ToastCtx);
}

const wrap = {
  position: "fixed",
  right: 18,
  bottom: 18,
  display: "flex",
  flexDirection: "column",
  gap: 10,
  zIndex: 9999,
};

const toast = {
  padding: "12px 14px",
  borderRadius: 14,
  border: "1px solid rgba(255,255,255,.12)",
  background: "rgba(0,0,0,.55)",
  color: "white",
  boxShadow: "0 10px 30px rgba(0,0,0,.35)",
};

const danger = { border: "1px solid rgba(239,68,68,.35)", background: "rgba(239,68,68,.18)" };
const warn = { border: "1px solid rgba(245,158,11,.35)", background: "rgba(245,158,11,.18)" };