import React from "react";
import ReactDOM from "react-dom/client";
import App from "./App";
import "./styles.css";   // ← IMPORTANT

import { ToastProvider } from "./components/Toast";

import { initTheme } from "./lib/theme";

initTheme();

ReactDOM.createRoot(document.getElementById("root")).render(
  <React.StrictMode>
    <ToastProvider>
      <App />
    </ToastProvider>
  </React.StrictMode>
);