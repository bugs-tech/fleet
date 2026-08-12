import { useEffect, useState } from "react";
import { apiFetch } from "../lib/api";

export default function Vehicles() {
  const [rows, setRows] = useState([]);
  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState("");

  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");
  const [type, setType] = useState("all");

  const [showModal, setShowModal] = useState(false);
  const [editRow, setEditRow] = useState(null);

  async function load() {
    setLoading(true);
    setErr("");
    try {
      const res = await apiFetch("/vehicles/list.php");
      setRows(res.data || []);
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
  }, []);

  async function remove(id) {
    if (!confirm("Soft delete this vehicle?")) return;

    try {
      await apiFetch("/vehicles/delete.php", {
        method: "POST",
        body: { id },
      });
      load();
    } catch (e) {
      alert(e.message);
    }
  }

  const filtered = rows.filter((v) => {
    const q = search.toLowerCase();

    if (
      search &&
      !(
        (v.plate_number || "").toLowerCase().includes(q) ||
        (v.model || "").toLowerCase().includes(q) ||
        (v.brand || "").toLowerCase().includes(q) ||
        (v.internal_code || "").toLowerCase().includes(q) ||
        (v.chassis_number || "").toLowerCase().includes(q)
      )
    ) {
      return false;
    }

    if (status !== "all" && v.status !== status) return false;
    if (type !== "all" && v.vehicle_type !== type) return false;

    return true;
  });

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Vehicles</h2>
          <p>Manage fleet inventory</p>
        </div>

        <div style={{ display: "flex", gap: 10, flexWrap: "wrap" }}>
          <input
            className="input"
            placeholder="Search code, plate, model, brand, chassis..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />

          <select className="input" value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="all">All Status</option>
            <option value="available">available</option>
            <option value="under_repair">under_repair</option>
            <option value="waiting_parts">waiting_parts</option>
          </select>

          <select className="input" value={type} onChange={(e) => setType(e.target.value)}>
            <option value="all">All Types</option>
            <option value="tractor">tractor</option>
            <option value="remorque">remorque</option>
          </select>

          <button
            className="btn btnPrimary"
            onClick={() => {
              setEditRow(null);
              setShowModal(true);
            }}
          >
            + Add Vehicle
          </button>
        </div>
      </div>

      {loading && <div className="card">Loading...</div>}
      {err && <div className="error">{err}</div>}

      {!loading && (
        <div className="card">
          <div className="tableWrap">
            <table>
              <thead>
                <tr>
                  <th>Code</th>
                  <th>Plate</th>
                  <th>Brand</th>
                  <th>Model</th>
                  <th>Chassis</th>
                  <th>Color</th>
                  <th>Type</th>
                  <th>Status</th>
                  <th style={{ width: 200 }}>Actions</th>
                </tr>
              </thead>
              <tbody>
                {filtered.map((v) => (
                  <tr key={v.id}>
                    <td style={{ fontWeight: 800 }}>{v.internal_code || "-"}</td>
                    <td style={{ fontWeight: 800 }}>{v.plate_number}</td>
                    <td>{v.brand || "-"}</td>
                    <td>{v.model || "-"}</td>
                    <td>{v.chassis_number || "-"}</td>
                    <td>{v.color || "-"}</td>
                    <td>{v.vehicle_type || "-"}</td>
                    <td>
                      <span
                        className={`badge ${
                          v.status === "available"
                            ? "good"
                            : v.status === "under_repair"
                            ? "warn"
                            : "danger"
                        }`}
                      >
                        {v.status}
                      </span>
                    </td>
                    <td style={{ display: "flex", gap: 8 }}>
                      <button
                        className="btn"
                        onClick={() => {
                          setEditRow(v);
                          setShowModal(true);
                        }}
                      >
                        Edit
                      </button>
                      <button className="btn btnDanger" onClick={() => remove(v.id)}>
                        Delete
                      </button>
                    </td>
                  </tr>
                ))}

                {filtered.length === 0 && (
                  <tr>
                    <td colSpan="9" style={{ color: "var(--muted)" }}>
                      No vehicles found.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {showModal && (
        <VehicleModal
          row={editRow}
          onClose={() => setShowModal(false)}
          onSaved={() => {
            setShowModal(false);
            load();
          }}
        />
      )}
    </>
  );
}

function VehicleModal({ row, onClose, onSaved }) {
  const [internalCode, setInternalCode] = useState(row?.internal_code || "");
  const [plate, setPlate] = useState(row?.plate_number || "");
  const [brand, setBrand] = useState(row?.brand || "");
  const [model, setModel] = useState(row?.model || "");
  const [chassisNumber, setChassisNumber] = useState(row?.chassis_number || "");
  const [color, setColor] = useState(row?.color || "");
  const [type, setType] = useState(row?.vehicle_type || "tractor");
  const [status, setStatus] = useState(row?.status || "available");

  async function save() {
    const payload = {
      internal_code: internalCode.trim(),
      plate_number: plate.trim(),
      brand: brand.trim(),
      model: model.trim(),
      chassis_number: chassisNumber.trim(),
      color: color.trim(),
      vehicle_type: type,
      status,
    };

    try {
      if (row) {
        await apiFetch("/vehicles/update.php", {
          method: "POST",
          body: { id: row.id, ...payload },
        });
      } else {
        await apiFetch("/vehicles/create.php", {
          method: "POST",
          body: payload,
        });
      }

      onSaved();
    } catch (e) {
      alert(e.message);
    }
  }

  return (
    <div style={overlay}>
      <div className="card" style={{ width: 600, maxWidth: "95vw" }}>
        <div className="cardHead">
          <strong>{row ? "Edit Vehicle" : "Add Vehicle"}</strong>
          <button className="btn" onClick={onClose}>
            ✕
          </button>
        </div>

        <div className="grid" style={{ gridTemplateColumns: "1fr 1fr", gap: 12 }}>
          <div className="field" style={{ marginTop: 0 }}>
            <label>Internal Code</label>
            <input
              className="input"
              placeholder="e.g. GM 001"
              value={internalCode}
              onChange={(e) => setInternalCode(e.target.value)}
            />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Plate Number</label>
            <input
              className="input"
              placeholder="e.g. LTTR 781 AC"
              value={plate}
              onChange={(e) => setPlate(e.target.value)}
            />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Brand</label>
            <input
              className="input"
              placeholder="e.g. Mercedes"
              value={brand}
              onChange={(e) => setBrand(e.target.value)}
            />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Model</label>
            <input
              className="input"
              placeholder="e.g. Actros / Howo / Shacman"
              value={model}
              onChange={(e) => setModel(e.target.value)}
            />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Chassis Number</label>
            <input
              className="input"
              placeholder="Enter chassis number"
              value={chassisNumber}
              onChange={(e) => setChassisNumber(e.target.value)}
            />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Color</label>
            <input
              className="input"
              placeholder="e.g. White, Red, Blue"
              value={color}
              onChange={(e) => setColor(e.target.value)}
            />
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Vehicle Type</label>
            <select className="input" value={type} onChange={(e) => setType(e.target.value)}>
              <option value="tractor">tractor</option>
              <option value="remorque">remorque</option>
            </select>
          </div>

          <div className="field" style={{ marginTop: 0 }}>
            <label>Status</label>
            <select className="input" value={status} onChange={(e) => setStatus(e.target.value)}>
              <option value="available">available</option>
              <option value="under_repair">under_repair</option>
              <option value="waiting_parts">waiting_parts</option>
            </select>
          </div>
        </div>

        <div style={{ marginTop: 16, display: "flex", justifyContent: "flex-end", gap: 10 }}>
          <button className="btn" onClick={onClose}>
            Cancel
          </button>
          <button className="btn btnPrimary" onClick={save}>
            Save
          </button>
        </div>
      </div>
    </div>
  );
}

const overlay = {
  position: "fixed",
  inset: 0,
  background: "rgba(0,0,0,.6)",
  display: "flex",
  alignItems: "center",
  justifyContent: "center",
  padding: 20,
};