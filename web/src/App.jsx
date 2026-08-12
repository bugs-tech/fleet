import { BrowserRouter, Routes, Route, Navigate } from "react-router-dom";
import Login from "./pages/Login";
import Dashboard from "./pages/Dashboard";
import Vehicles from "./pages/Vehicles";
import Maintenance from "./pages/Maintenance";
import Reports from "./pages/Reports";
import Users from "./pages/Users";
import Audit from "./pages/Audit";
import Alerts from "./pages/Alerts";
import ControlCenter from "./pages/ControlCenter";

import ProtectedRoute from "./components/ProtectedRoute";
import Layout from "./components/Layout";
import PMPlans from "./pages/PMPlans";
import PMDue from "./pages/PMDue";

export default function App() {
  return (
    <BrowserRouter>
      <Routes>
        <Route path="/login" element={<Login />} />

        <Route
          element={
            <ProtectedRoute>
              <Layout />
            </ProtectedRoute>
          }
        >
          <Route path="/" element={<Dashboard />} />
          <Route path="/control-center" element={<ControlCenter />} />
          <Route path="/vehicles" element={<Vehicles />} />
          <Route path="/maintenance" element={<Maintenance />} />
          <Route path="/alerts" element={<Alerts />} />
          <Route path="/reports" element={<Reports />} />
          <Route path="/users" element={<Users />} />
          <Route path="/audit" element={<Audit />} />
          <Route path="/pm-plans" element={<PMPlans />} />
          <Route path="/pm-due" element={<PMDue />} />
        </Route>

        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </BrowserRouter>
  );
}