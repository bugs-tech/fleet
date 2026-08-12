import { useEffect, useMemo, useState } from "react";
import { apiFetch } from "../lib/api";
import { getUser } from "../lib/auth";

export default function Maintenance() {
  const me = getUser();
  const role = me?.role || "mechanic";
  const canManage = role === "admin" || role === "manager";

  const [rows, setRows] = useState([]);
  const [mechanics, setMechanics] = useState([]);
  const [vehicles, setVehicles] = useState([]);

  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState("");

  const [status, setStatus] = useState("active");
  const [search, setSearch] = useState("");
  const [mechanicId, setMechanicId] = useState("all");

  const [detailRow, setDetailRow] = useState(null);

  // parts request modal
  const [partsModalOpen, setPartsModalOpen] = useState(false);
  const [partsRow, setPartsRow] = useState(null);
  const [partName, setPartName] = useState("");
  const [partQty, setPartQty] = useState(1);
  const [partUrgency, setPartUrgency] = useState("normal");
  const [partNote, setPartNote] = useState("");

  // incident modal
  const [incidentOpen, setIncidentOpen] = useState(false);
  const [incidentVehicleId, setIncidentVehicleId] = useState("");
  const [incidentMechanicId, setIncidentMechanicId] = useState("");
  const [issueTitle, setIssueTitle] = useState("");
  const [issueDescription, setIssueDescription] = useState("");
  const [incidentVehicleType, setIncidentVehicleType] = useState("");
  const [incidentPriority, setIncidentPriority] = useState("low");

  // delay an intervention
  const [delayOpen,setDelayOpen]=useState(false)
  const [delayRow,setDelayRow]=useState(null)
  const [delayReason,setDelayReason]=useState("")
  const [delayNote,setDelayNote]=useState("")

  // Filter list
    const incidentVehicles = useMemo(() => {
    if (!incidentVehicleType) return [];
    return vehicles.filter(
      (v) => (v.vehicle_type || "").toLowerCase() === incidentVehicleType.toLowerCase()
    );
  }, [vehicles, incidentVehicleType]);

  async function load() {
    setErr("");
    setLoading(true);
    try {
      const qs = new URLSearchParams({
        status,
        page: "1",
        limit: "200",
      }).toString();

      const [res, veh] = await Promise.all([
        apiFetch(`/maintenance/list.php?${qs}`),
        apiFetch("/vehicles/list.php"),
      ]);

      setRows(res.data || []);
      setVehicles(veh.data || []);

      if (role !== "mechanic") {
        try {
          const users = await apiFetch("/users/list.php");
          setMechanics((users.data || []).filter((u) => u.role === "mechanic"));
        } catch {
          setMechanics([]);
        }
      } else {
        setMechanics([]);
      }
    } catch (e) {
      setErr(e.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    load();
  }, [status]);

  async function startJob(id) {
    try {
      await apiFetch("/maintenance/start.php", {
        method: "POST",
        body: { maintenance_log_id: id },
      });
      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  async function completeJob(id) {
    try {
      await apiFetch("/maintenance/complete.php", {
        method: "POST",
        body: { maintenance_log_id: id },
      });
      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  

  function openPartsModal(row) {
    setPartsRow(row);
    setPartName("");
    setPartQty(1);
    setPartUrgency("normal");
    setPartNote("");
    setPartsModalOpen(true);
  }

  // open delay Modal
  function openDelayModal(row){
  setDelayRow(row)
  setDelayReason("")
  setDelayNote("")
  setDelayOpen(true)
  }
  //submit delay
  async function submitDelay(){
 try{
   await apiFetch("/maintenance/delay.php",{
     method:"POST",
     body:{
       maintenance_log_id:delayRow.id,
       delay_reason:delayReason,
       note:delayNote
     }
   })
   setDelayOpen(false)
   load()
 }catch(e){
   alert(e.message)
 }
}

  async function createIncident() {
    try {
      await apiFetch("/maintenance/arrival.php", {
        method: "POST",
        body: {
          vehicle_id: Number(incidentVehicleId),
          mechanic_id: incidentMechanicId ? Number(incidentMechanicId) : null,
          issue_title: issueTitle.trim(),
          issue_description: issueDescription.trim(),
          priority: incidentPriority,
        },
      });

      setIncidentVehicleType("");
      setIncidentVehicleId("");
      setIncidentMechanicId("");
      setIssueTitle("");
      setIssueDescription("");

      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  async function submitPartsRequest() {
    try {
      await apiFetch("/maintenance/parts.php", {
        method: "POST",
        body: {
          maintenance_log_id: partsRow.id,
          action: "request",
          part_name: partName,
          quantity: partQty,
          urgency: partUrgency,
          note: partNote,
        },
      });

      setPartsModalOpen(false);
      setPartsRow(null);
      setPartName("");
      setPartQty(1);
      setPartUrgency("normal");
      setPartNote("");

      await load();
    } catch (e) {
      alert(e.message);
    }
  }

  const filtered = useMemo(() => {
    return rows.filter((r) => {
      if (
        search &&
        !(
          r.plate_number?.toLowerCase().includes(search.toLowerCase()) ||
          r.issue_title?.toLowerCase().includes(search.toLowerCase())
        )
      ) {
        return false;
      }

      if (mechanicId !== "all" && r.mechanic_id !== Number(mechanicId)) {
        return false;
      }

      return true;
    });
  }, [rows, search, mechanicId]);

  return (
    <>
      <div className="topbar">
        <div className="title">
          <h2>Maintenance</h2>
          <p>Repair lifecycle management</p>
        </div>

        <div style={{ display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center" }}>
          {canManage && (
            <button className="btn btnPrimary" onClick={() => setIncidentOpen(true)}>
              + New Incident
            </button>
          )}

          <input
            className="input"
            placeholder="Search vehicle or issue..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />

          <select className="input" value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="active">🟢 Active</option>
            <option value="pending">🟡 pending</option>
            <option value="in_progress">🔵In Progress</option>
            <option value="awaiting_approval">⏳ Awaiting Approval</option>
            <option value="completed">✅ Completed</option>
            <option value="all">📋 All</option>
          </select>

          {role !== "mechanic" && (
            <select
              className="input"
              value={mechanicId}
              onChange={(e) => setMechanicId(e.target.value)}
            >
              <option value="all">All Mechanics</option>
              {mechanics.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.name}
                </option>
              ))}
            </select>
          )}

          <button className="btn" onClick={load}>
            Refresh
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
                  <th>ID</th>
                  <th>Vehicle</th>
                  <th>Issue</th>
                  <th>Status</th>
                  <th>Priority</th>
                  <th>Approval</th>
                  <th>Mechanic</th>
                  <th>Idle</th>
                  <th>Repair</th>
                  <th>Flags</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {filtered.map((r) => {
                  const idleTooLong = r.status === "pending" && Number(r.idle_minutes || 0) >= 60;

                  const slaBreach =
                    r.status === "in_progress" &&
                    r.expected_repair_minutes &&
                    Number(r.repair_minutes || 0) > Number(r.expected_repair_minutes);

                  const waitingParts = Number(r.parts_required) === 1 && !r.parts_received_at;

                  const rowClass =
                    slaBreach ? "rowDanger" :
                    waitingParts ? "rowDanger" :
                    idleTooLong ? "rowWarn" :
                    "";

                  return (
                    <tr key={r.id} className={rowClass}>
                      <td>{r.id}</td>
                      <td style={{ fontWeight: 800 }}>{r.plate_number}</td>
                      <td>{r.issue_title}</td>
                      <td>
                        <span className="badge">{r.status}</span>
                      </td>
                      <td>
                        <span
                          className={`badge ${
                            r.priority === "critical"
                              ? "danger"
                              : r.priority === "high"
                              ? "warn"
                              : r.priority === "low"
                              ? "good"
                              : ""
                          }`}
                        >
                          {r.priority || "normal"}
                        </span>
                      </td>
                      <td>
                        <span
                          className={`badge ${
                            r.approval_status === "approved"
                              ? "good"
                              : r.approval_status === "rejected"
                              ? "danger"
                              : r.approval_status === "pending"
                              ? "warn"
                              : ""
                          }`}
                        >
                          {r.approval_status || "not_required"}
                        </span>
                      </td>
                      <td>{r.mechanic_name || "Unassigned"}</td>
                      <td>{r.idle_minutes ?? 0}m</td>
                      <td>{r.repair_minutes ?? 0}m</td>

                      <td>
                        {idleTooLong && <span className="badge warn">IDLE</span>}{" "}
                        {slaBreach && <span className="badge danger">SLA</span>}{" "}
                        {waitingParts && (
                          <button
                            className="badge warn"
                            onClick={() => setDetailRow(r)}
                            style={{ cursor: "pointer" }}
                          >
                            PARTS
                          </button>
                        )}
                        {!idleTooLong && !slaBreach && !waitingParts && (
                          <span className="badge good">OK</span>
                        )}
                      </td>

                     <td style={{ display: "flex", gap: 6, flexWrap: "wrap" }}>
                        {/* 🔒 LOCK STATE */}
                        {(() => {
                          const isLocked = ["awaiting_approval", "completed"].includes(r.status);

                          return (
                            <>
                              {/* START */}
                              {r.status === "pending" && !isLocked && (
                                <button className="btn" onClick={() => startJob(r.id)}>
                                  Start
                                </button>
                              )}

                              {/* DELAY */}
                              {r.status === "in_progress" && !isLocked && (
                                <button className="btn" onClick={() => openDelayModal(r)}>
                                  Delay
                                </button>
                              )}

                              {/* SUBMIT */}
                              {r.status === "in_progress" && !isLocked && (
                                <button className="btn btnPrimary" onClick={() => completeJob(r.id)}>
                                  Submit
                                </button>
                              )}

                              {/* REQUEST PARTS */}
                              {!isLocked && (
                                <button className="btn" onClick={() => openPartsModal(r)}>
                                  Req Parts
                                </button>
                              )}

                              {/* RECEIVE PARTS */}
                              {!isLocked && (
                                <button className="btn" onClick={() => setDetailRow(r)}>
                                  Recv
                                </button>
                              )}

                              {/* VIEW (ALWAYS ALLOWED) */}
                              <button className="btn" onClick={() => setDetailRow(r)}>
                                View
                              </button>

                              {/* 🔒 LOCK MESSAGE */}
                              {isLocked && (
                                <span style={{ fontSize: 12, color: "orange" }}>
                                  🔒 Locked 
                                </span>
                              )}
                            </>
                          );
                        })()}
                      </td>
                    </tr>
                  );
                })}

                {filtered.length === 0 && (
                  <tr>
                    <td colSpan="11" style={{ color: "var(--muted)" }}>
                      No maintenance logs found.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {incidentOpen && (
        <div style={overlay}>
          <div className="card" style={{ width: 560, maxWidth: "95vw" }}>
            <div className="cardHead">
              <strong>Declare New Incident</strong>
              <button className="btn" onClick={() => setIncidentOpen(false)}>
                ✕
              </button>
            </div>

            <div className="field">
              <label>Vehicle Type</label>
              <select
                className="input"
                value={incidentVehicleType}
                onChange={(e) => {
                  setIncidentVehicleType(e.target.value);
                  setIncidentVehicleId("");
                }}
              >
                <option value="">Select type...</option>
                <option value="tractor">Tracteur</option>
                <option value="remorque">Remorque</option>
              </select>
            </div>

            <div className="field">
              <label>Vehicle</label>
              <select
                className="input"
                value={incidentVehicleId}
                onChange={(e) => setIncidentVehicleId(e.target.value)}
                disabled={!incidentVehicleType}
              >
                <option value="">
                  {!incidentVehicleType ? "Select vehicle type first..." : "Select vehicle..."}
                </option>
                {incidentVehicles.map((v) => (
                  <option key={v.id} value={v.id}>
                    {v.internal_code ? `${v.internal_code} - ` : ""}
                    {v.plate_number} {v.model ? `(${v.model})` : ""}
                  </option>
                ))}
              </select>
            </div>
            <div className="field">
              <label>Assign Mechanic</label>
              <select
                className="input"
                value={incidentMechanicId}
                onChange={(e) => setIncidentMechanicId(e.target.value)}
              >
                <option value="">Select mechanic...</option>
                {mechanics.map((m) => (
                  <option key={m.id} value={m.id}>
                    {m.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="field">
              <label>Priority</label>
              <select
                className="input"
                value={incidentPriority}
                onChange={(e) => setIncidentPriority(e.target.value)}
              >
                <option value="low">🟢 Low</option>
                <option value="normal">🟡 Normal</option>
                <option value="high">🔴 High</option>
                <option value="critical">🚨Critical</option>
              </select>
            </div>

            <div className="field">
              <label>Issue Title</label>
              <input
                className="input"
                value={issueTitle}
                onChange={(e) => setIssueTitle(e.target.value)}
                placeholder="e.g. Brake problem"
              />
            </div>

            <div className="field">
              <label>Description</label>
              <textarea
                className="input"
                value={issueDescription}
                onChange={(e) => setIssueDescription(e.target.value)}
                placeholder="Describe the problem..."
                style={{ minHeight: 90 }}
              />
            </div>

            <div style={{ display: "flex", justifyContent: "flex-end", gap: 10 }}>
              <button className="btn" onClick={() => setIncidentOpen(false)}>
                Cancel
              </button>
              <button
                className="btn btnPrimary"
                disabled={!incidentVehicleId || !issueTitle.trim()}
                onClick={createIncident}
              >
                Create Incident
              </button>
            </div>
          </div>
        </div>
      )}

      {delayOpen && (
          <div style={overlay}>
          <div className="card" style={{width:450}}>

            <div className="cardHead">
            <strong>Delay Repair</strong>
            <button className="btn" onClick={()=>setDelayOpen(false)}>✕</button>
            </div>

            <div className="field">
            <label>Reason</label>
            <select
              className="input"
              value={delayReason}
              onChange={e=>setDelayReason(e.target.value)}
            >
              <option value="">Select reason...</option>
              <option value="waiting_parts">Waiting Parts</option>
              <option value="external_support">External Support</option>
              <option value="vehicle_unavailable">Vehicle Unavailable</option>
              <option value="workshop_busy">Workshop Busy</option>
              <option value="other">Other</option>
            </select>
            </div>

            <div className="field">
            <label>Note</label>
            <textarea
              className="input"
              value={delayNote}
              onChange={e=>setDelayNote(e.target.value)}
            />
            </div>

            <div style={{display:"flex",justifyContent:"flex-end",gap:10}}>
            <button className="btn" onClick={()=>setDelayOpen(false)}>Cancel</button>
            <button className="btn btnPrimary" onClick={submitDelay}>
              Save Delay
            </button>
            </div>

          </div>
          </div>
          )}

      {partsModalOpen && (
        <div style={overlay}>
          <div className="card" style={{ width: 500, maxWidth: "95vw" }}>
            <div className="cardHead">
              <strong>Request Parts</strong>
              <button className="btn" onClick={() => setPartsModalOpen(false)}>
                ✕
              </button>
            </div>

            <div className="field">
              <label>Part Name</label>
              <input
                className="input"
                value={partName}
                onChange={(e) => setPartName(e.target.value)}
                placeholder="e.g. Brake Pads"
              />
            </div>

            <div className="field">
              <label>Quantity</label>
              <input
                type="number"
                className="input"
                value={partQty}
                onChange={(e) => setPartQty(Number(e.target.value))}
                min="1"
              />
            </div>

            <div className="field">
              <label>Urgency</label>
              <select
                className="input"
                value={partUrgency}
                onChange={(e) => setPartUrgency(e.target.value)}
              >
                <option value="low">Low</option>
                <option value="normal">Normal</option>
                <option value="high">High</option>
                <option value="critical">Critical</option>
              </select>
            </div>

            <div className="field">
              <label>Note</label>
              <textarea
                className="input"
                value={partNote}
                onChange={(e) => setPartNote(e.target.value)}
                placeholder="Reason for requesting this part..."
                style={{ minHeight: 90 }}
              />
            </div>

            <div style={{ display: "flex", justifyContent: "flex-end", gap: 10 }}>
              <button className="btn" onClick={() => setPartsModalOpen(false)}>
                Cancel
              </button>

              <button
                className="btn btnPrimary"
                disabled={!partName.trim()}
                onClick={submitPartsRequest}
              >
                Submit Request
              </button>
            </div>
          </div>
        </div>
      )}

      {detailRow && (
        <DetailModal
          row={detailRow}
          onClose={() => setDetailRow(null)}
          canApprove={canManage}
        />
      )}
    </>
  );
}

function DetailModal({ row, onClose, canApprove }) {
  const [photos, setPhotos] = useState([]);
  const [timeline, setTimeline] = useState([]);
  const [cap, setCap] = useState("");
  const [file, setFile] = useState(null);
  const [busy, setBusy] = useState(false);

  const [approvalStatus, setApprovalStatus] = useState(row.approval_status || "not_required");
  const [approvalComment, setApprovalComment] = useState(row.approval_comment || "");
  const [rating, setRating] = useState(row.quality_rating || 0);
  const [approvalBusy, setApprovalBusy] = useState(false);

  const [noteText, setNoteText] = useState("");
  const [noteBusy, setNoteBusy] = useState(false);

  async function loadPhotos() {
    const res = await apiFetch(`/maintenance/photos_list.php?maintenance_log_id=${row.id}`);
    setPhotos(res.data || []);
  }

  async function loadTimeline() {
    const res = await apiFetch(`/maintenance/timeline_list.php?maintenance_log_id=${row.id}`);
    setTimeline(res.data || []);
  }

  useEffect(() => {
    loadPhotos();
    loadTimeline();
  }, [row.id]);

  async function upload() {
    if (!file) return alert("Choose a photo first");
    setBusy(true);
    try {
      const token = localStorage.getItem("token");
      const fd = new FormData();
      fd.append("maintenance_log_id", row.id);
      fd.append("caption", cap);
      fd.append("photo", file);

      const r = await fetch(`http://localhost:81/fleet/api/maintenance/photos_upload.php`, {
        method: "POST",
        headers: { Authorization: `Bearer ${token}` },
        body: fd,
      });

      const text = await r.text();

      let data;
      try {
        data = JSON.parse(text);
      } catch {
        console.log("UPLOAD RAW RESPONSE:\n", text);
        alert("Upload failed: server returned HTML.");
        return;
      }

      if (!data.ok) {
        alert(data.message || "Upload failed");
        return;
      }

      setCap("");
      setFile(null);
      await loadPhotos();
    } catch (e) {
      alert(e.message);
    } finally {
      setBusy(false);
    }
  }

  async function addNote() {
    if (!noteText.trim()) return;
    setNoteBusy(true);
    try {
      await apiFetch("/maintenance/timeline_add.php", {
        method: "POST",
        body: {
          maintenance_log_id: row.id,
          event_type: "NOTE_ADDED",
          note: noteText.trim(),
        },
      });
      setNoteText("");
      await loadTimeline();
    } catch (e) {
      alert(e.message);
    } finally {
      setNoteBusy(false);
    }
  }

async function saveApproval() {
  if (!approvalStatus) {
    alert("Select approval status");
    return;
  }

  // ❌ Reject → only comment required
  if (approvalStatus === "rejected" && !approvalComment.trim()) {
    alert("Rejection reason is required");
    return;
  }

  // ⭐ Approve → rating required
  if (approvalStatus === "approved" && rating === 0) {
    alert("Star rating is required");
    return;
  }

  try {
    setApprovalBusy(true);

    if (approvalStatus === "rejected") {
      await apiFetch("/maintenance/reject.php", {
        method: "POST",
        body: {
          maintenance_log_id: row.id,
          reason: approvalComment.trim(),
        },
      });
    } else {
      await apiFetch("/maintenance/approve.php", {
        method: "POST",
        body: {
          maintenance_log_id: row.id,
          approval_status: approvalStatus,
          approval_comment: approvalComment,
          quality_rating: rating, // ⭐ send it
        },
      });
    }

    alert("Status updated successfully");
    window.location.reload();

  } catch (e) {
    alert(e.message);
  } finally {
    setApprovalBusy(false);
  }
}

  return (
    <div style={overlay}>
      <div className="card" style={{ width: 980, maxWidth: "95vw", maxHeight: "92vh", overflow: "auto" }}>
        <div className="cardHead">
          <strong>Maintenance Details #{row.id}</strong>
          <button className="btn" onClick={onClose}>
            ✕
          </button>
        </div>

        <div className="grid" style={{ gridTemplateColumns: "1fr 1fr", gap: 14 }}>
          <div className="card" style={{ padding: 14 }}>
            <p><strong>Vehicle:</strong> {row.plate_number}</p>
            <p><strong>Issue:</strong> {row.issue_title}</p>
            <p><strong>Description:</strong> {row.issue_description || "-"}</p>
            <p><strong>Priority:</strong> {row.priority || "normal"}</p>
            <p><strong>Reason Code:</strong> {row.downtime_reason_code || "-"}</p>

            <hr className="soft" />

            <h4 style={{ marginTop: 0 }}>Timeline</h4>
            <ul style={{ lineHeight: 1.8, margin: 0, paddingLeft: 18 }}>
              <li>Arrival: {row.arrival_time}</li>
              <li>Start: {row.repair_start_time || "-"}</li>
              <li>Complete: {row.repair_end_time || "-"}</li>
              <li>Exit: {row.exit_time || "-"}</li>
            </ul>

            <hr className="soft" />

            <h4 style={{ marginTop: 0 }}>Performance</h4>
            <p>Idle Minutes: <strong>{row.idle_minutes ?? 0}</strong></p>
            <p>Repair Minutes: <strong>{row.repair_minutes ?? 0}</strong></p>
            <p>Downtime Minutes: <strong>{row.downtime_minutes ?? 0}</strong></p>
            <p>Expected Repair Minutes: <strong>{row.expected_repair_minutes ?? "-"}</strong></p>
            <p>SLA Status: <strong>{row.sla_status ?? "-"}</strong></p>
            <p>Delay Reason: <strong>{row.delay_reason ?? "-"}</strong></p>

            <hr className="soft" />

            <h4>Requested Parts</h4>
            <PartsSection maintenanceId={row.id} />

            <hr className="soft" />

            <h4>Quality</h4>
            <p>Rating: {row.quality_rating ?? "-"}</p>
            <p>Comment: {row.quality_comment ?? "-"}</p>

            <hr className="soft" />

            <div style={{ display: "flex", justifyContent: "flex-end", gap: 10 }}>
              <a
                className="btn"
                href={`http://localhost:81/fleet/api/maintenance/job_print.php?maintenance_log_id=${row.id}&token=${localStorage.getItem("token")}`}
                target="_blank"
                rel="noreferrer"
              >
                Print / Save PDF
              </a>
              <button className="btn" onClick={onClose}>
                Close
              </button>
            </div>
          </div>

          <div className="card" style={{ padding: 14 }}>
            <h4 style={{ marginTop: 0 }}>Repair Photos</h4>

            <div style={{ display: "flex", gap: 10, flexWrap: "wrap", marginBottom: 12 }}>
              <input
                className="input"
                placeholder="Caption (optional)"
                value={cap}
                onChange={(e) => setCap(e.target.value)}
                style={{ flex: 1, minWidth: 220 }}
              />
              <input
                className="input"
                type="file"
                accept="image/*"
                onChange={(e) => setFile(e.target.files?.[0] || null)}
                style={{ minWidth: 220 }}
              />
              <button className="btn btnPrimary" onClick={upload} disabled={busy}>
                {busy ? "Uploading..." : "Upload"}
              </button>
            </div>

            <div style={{ display: "grid", gridTemplateColumns: "repeat(3, minmax(0, 1fr))", gap: 10 }}>
              {photos.map((p) => (
                <div key={p.id} className="card" style={{ padding: 10 }}>
                  <img
                    src={`http://localhost:81${p.file_path}`}
                    alt=""
                    style={{ width: "100%", height: 120, objectFit: "cover", borderRadius: 12 }}
                  />
                  {p.caption ? (
                    <div style={{ marginTop: 8, color: "var(--muted)", fontSize: 12 }}>
                      {p.caption}
                    </div>
                  ) : null}
                </div>
              ))}
              {photos.length === 0 && (
                <div style={{ color: "var(--muted)" }}>No photos yet.</div>
              )}
            </div>
          </div>
        </div>

        <div style={{ height: 14 }} />

        <div className="grid" style={{ gridTemplateColumns: "1.2fr 1fr", gap: 14 }}>
          <div className="card" style={{ padding: 14 }}>
            <div className="cardHead">
              <div>
                <div style={{ fontWeight: 900 }}>Timeline Events</div>
                <span>Full maintenance event history</span>
              </div>
              <span className="badge">{timeline.length}</span>
            </div>

            <div style={{ display: "flex", gap: 10, marginBottom: 12 }}>
              <input
                className="input"
                value={noteText}
                onChange={(e) => setNoteText(e.target.value)}
                placeholder="Add internal note to timeline..."
                style={{ flex: 1 }}
              />
              <button className="btn btnPrimary" onClick={addNote} disabled={noteBusy || !noteText.trim()}>
                {noteBusy ? "Saving..." : "Add Note"}
              </button>
            </div>

            <div style={{ display: "grid", gap: 10 }}>
              {timeline.map((t) => (
                <div key={t.id} className="card" style={{ padding: 12 }}>
                  <div style={{ display: "flex", justifyContent: "space-between", gap: 10 }}>
                    <div>
                      <div style={{ fontWeight: 900 }}>{t.event_type}</div>
                      {t.note ? <div style={{ marginTop: 4 }}>{t.note}</div> : null}
                    </div>
                    <div style={{ textAlign: "right", fontSize: 12, color: "var(--muted)" }}>
                      <div>{t.created_by_name || "System"}</div>
                      <div>{t.created_at}</div>
                    </div>
                  </div>
                </div>
              ))}

              {timeline.length === 0 && (
                <div style={{ color: "var(--muted)" }}>No timeline events yet.</div>
              )}
            </div>
          </div>

          <div className="card" style={{ padding: 14 }}>
                <div className="cardHead">
                  <div>
                    <div style={{ fontWeight: 900 }}>Approval</div>
                    <span>Manager/Admin workflow</span>
                  </div>

                  <span
                    className={`badge ${
                      row.approval_status === "approved"
                        ? "good"
                        : row.approval_status === "rejected"
                        ? "danger"
                        : row.approval_status === "pending"
                        ? "warn"
                        : ""
                    }`}
                  >
                    {row.approval_status}
                  </span>
                </div>

                {/* ✅ COMPLETED → SHOW ONLY INFO */}
                {row.status === "completed" && (
                  <>
                    <p><strong>Approved By:</strong> {row.approved_by_name || "-"}</p>
                    <p><strong>Approved At:</strong> {row.approved_at || "-"}</p>
                    <p><strong>Comment:</strong> {row.approval_comment || "-"}</p>

                    {row.quality_rating && (
                      <div>
                        <strong>Rating:</strong>{" "}
                        <span style={{ color: "gold", fontSize: 18 }}>
                          {"★".repeat(row.quality_rating)}
                          {"☆".repeat(5 - row.quality_rating)}
                        </span>
                      </div>
                    )}
                  </>
                )}

                {/* ❌ NOT COMPLETED → SHOW FORM */}
                {row.status !== "completed" && (
                  <>
                    <div className="field">
                      <label>Approval Status</label>
                      <select
                        className="input"
                        value={approvalStatus}
                        onChange={(e) => setApprovalStatus(e.target.value)}
                        disabled={!canApprove}
                      >
                        <option value="not_required">not_required</option>
                        <option value="pending">⏳ pending</option>
                        <option value="approved">✅ approved</option>
                        <option value="rejected">❌ rejected</option>
                      </select>
                    </div>

                    <div className="field">
                      <label>Approval Comment</label>
                      <textarea
                        className="input"
                        value={approvalComment}
                        onChange={(e) => setApprovalComment(e.target.value)}
                        disabled={!canApprove}
                      />
                    </div>

                    {approvalStatus === "approved" && (
                      <div className="field">
                        <label>Quality Rating</label>
                        <div style={{ display: "flex", gap: 5 }}>
                          {[1,2,3,4,5].map((star) => (
                            <span
                              key={star}
                              style={{
                                cursor: "pointer",
                                fontSize: 22,
                                color: star <= rating ? "gold" : "#ccc"
                              }}
                              onClick={() => setRating(star)}
                            >
                              ★
                            </span>
                          ))}
                        </div>
                      </div>
                    )}

                    {canApprove && (
                      <button className="btn btnPrimary" onClick={saveApproval}>
                        Save Approval
                      </button>
                    )}
                  </>
                )}
              </div>
        </div>

        <div style={{ display: "flex", justifyContent: "flex-end", marginTop: 14 }}>
          <button className="btn" onClick={onClose}>
            Close
          </button>
        </div>
      </div>
    </div>
  );
}

function PartsSection({ maintenanceId }) {
  const [parts, setParts] = useState([]);

  async function loadParts() {
    try {
      const res = await apiFetch(`/maintenance/parts_list.php?maintenance_log_id=${maintenanceId}`);
      setParts(res.data || []);
    } catch {
      setParts([]);
    }
  }

  useEffect(() => {
    loadParts();
  }, [maintenanceId]);

  async function receivePart(id) {
    try {
      await apiFetch("/maintenance/parts.php", {
        method: "POST",
        body: {
          maintenance_log_id: maintenanceId,
          action: "receive",
          part_request_id: id,
        },
      });
      loadParts();
    } catch (e) {
      alert(e.message);
    }
  }

  if (parts.length === 0) {
    return <div style={{ color: "var(--muted)" }}>No parts requested.</div>;
  }

  return (
    <div className="tableWrap">
      <table>
        <thead>
          <tr>
            <th>Part</th>
            <th>Qty</th>
            <th>Urgency</th>
            <th>Requested By</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>

        <tbody>
          {parts.map((p) => (
            <tr key={p.id}>
              <td>{p.part_name}</td>
              <td>{p.quantity}</td>
              <td>
                <span
                  className={`badge ${
                    p.urgency === "critical"
                      ? "danger"
                      : p.urgency === "high"
                      ? "warn"
                      : "good"
                  }`}
                >
                  {p.urgency}
                </span>
              </td>

              <td>{p.requested_by_name}</td>

              <td>
                <span className={`badge ${p.status === "received" ? "good" : "warn"}`}>
                  {p.status}
                </span>
              </td>

              <td>
                {p.status !== "received" && (
                  <button className="btn" onClick={() => receivePart(p.id)}>
                    Receive
                  </button>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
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