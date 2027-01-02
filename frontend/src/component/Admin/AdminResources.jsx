import React, { useCallback, useEffect, useMemo, useState } from "react";
import { CloudUpload } from "lucide-react";
import { API_ENDPOINTS } from "../../config/api";
import { adminFetch } from "./adminApi";

const AdminResources = () => {
  const [resources, setResources] = useState([]);
  const [file, setFile] = useState(null);
  const [title, setTitle] = useState("");
  const [course, setCourse] = useState("OperatingSystem (Third Year)");
  const [category, setCategory] = useState("Handout");
  const [filter, setFilter] = useState("All");
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    try {
      const [bookData, handoutData] = await Promise.all([adminFetch(API_ENDPOINTS.adminBooks), adminFetch(API_ENDPOINTS.adminHandouts)]);
      const books = (bookData.books || []).map((item) => ({ ...item, type: "Book", downloads: item.downloads ?? item.download_count ?? 0 }));
      const handouts = (handoutData.handouts || []).map((item) => ({ ...item, type: "Handout", downloads: item.downloads ?? item.download_count ?? 0 }));
      setResources([...books, ...handouts]);
    } catch (err) { setError(err.message); }
  }, []);

  useEffect(() => { load(); }, [load]);

  const visibleResources = useMemo(() => resources.filter((item) => filter === "All" || item.type === filter), [resources, filter]);
  const published = resources.filter((item) => item.status === "approved").length;

  const publish = async (event) => {
    event.preventDefault();
    if (!file) { setError("Choose a PDF file before publishing."); return; }
    setSaving(true); setError(""); setNotice("");
    const endpoint = category === "Book" ? API_ENDPOINTS.adminBooks : API_ENDPOINTS.adminHandouts;
    const body = new FormData();
    body.append("pdf", file);
    body.append("year", "3");
    body.append("course_name", course.replace(/ \(.*\)$/, ""));
    if (category !== "Book") body.append("chapter", "1");
    try {
      await adminFetch(endpoint, { method: "POST", body });
      setNotice("Resource published successfully.");
      setFile(null); setTitle("");
      event.target.reset();
      await load();
    } catch (err) { setError(err.message); }
    finally { setSaving(false); }
  };

  const setStatus = async (item, status) => {
    const endpoint = item.type === "Book" ? API_ENDPOINTS.adminBooks : API_ENDPOINTS.adminHandouts;
    try {
      await adminFetch(endpoint, { method: "PATCH", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ id: item.id, status }) });
      setNotice(`${item.file_name} marked ${status}.`);
      await load();
    } catch (err) { setError(err.message); }
  };

  return (
    <div className="admin-page">
      <div className="admin-page-head">
        <h1>Resources &amp; Uploads</h1>
        <span className="admin-badge green">{resources.length} file{resources.length === 1 ? "" : "s"} · {published} published</span>
      </div>

      {(notice || error) && <p className={`admin-notice ${error ? "admin-error" : ""}`}>{error || notice}</p>}

      <form className="admin-panel admin-resource-upload" onSubmit={publish}>
        <label className="admin-dropzone">
          <input type="file" accept="application/pdf,.pdf" onChange={(event) => setFile(event.target.files?.[0] || null)} />
          <span><CloudUpload size={17} /><strong>{file ? file.name : "Drop PDF, PPTX, or ZIP here"}</strong><small>Max file size 50 MB · Or paste a study link</small><small style={{ color: "#00833f", fontWeight: 800 }}>{file ? "Ready to publish" : "Browse Files"}</small></span>
        </label>
        <div className="admin-resource-fields">
          <label className="admin-form-field wide">Resource Title<input required value={title} onChange={(event) => setTitle(event.target.value)} placeholder="e.g. Chapter 5: Concurrency & Threads" /></label>
          <label className="admin-form-field">Target Course<select value={course} onChange={(event) => setCourse(event.target.value)}><option>OperatingSystem (Third Year)</option><option>Data Structure and Algorithms</option><option>Software Component Design</option></select></label>
          <label className="admin-form-field">Category<select value={category} onChange={(event) => setCategory(event.target.value)}><option>Handout</option><option>Book</option></select></label>
          <button type="submit" className="admin-button" disabled={saving}><CloudUpload size={12} /> {saving ? "Publishing..." : "Publish Resource"}</button>
        </div>
      </form>

      <div className="admin-published-heading">
        <h2>Published Materials</h2>
        <div className="admin-published-filters">{["All", "Handout", "Book"].map((item) => <button key={item} type="button" className={`admin-filter ${filter === item ? "is-active" : ""}`} onClick={() => setFilter(item)}>{item}{item === "All" ? "" : "s"}</button>)}</div>
      </div>
      <div className="admin-panel admin-resource-table">
        <table className="admin-table">
          <thead><tr><th>File name</th><th>Course</th><th>Type</th><th>Status</th><th>Size</th><th>Downloads</th><th>Action</th></tr></thead>
          <tbody>
            {visibleResources.map((item) => <tr key={`${item.type}-${item.id}`}>
              <td><strong>{item.file_name}</strong></td>
              <td>{item.course_name || "—"}</td>
              <td><span className={`admin-badge ${item.type === "Book" ? "green" : ""}`}>{item.type}</span></td>
              <td><span className={`admin-badge ${item.status === "approved" ? "green" : item.status === "rejected" ? "" : "pending"}`}>{item.status || "—"}</span></td>
              <td className="nowrap">{Number(item.file_size || 0).toFixed(1)} MB</td>
              <td className="nowrap">{Number(item.downloads || 0).toLocaleString()}</td>
              <td className="nowrap">
                {item.status !== "approved" && <button type="button" className="admin-user-action approve" onClick={() => setStatus(item, "approved")}>Approve</button>}
                {item.status !== "rejected" && <button type="button" className="admin-user-action" onClick={() => setStatus(item, "rejected")}>Reject</button>}
              </td>
            </tr>)}
            {!visibleResources.length && <tr><td colSpan={7}>No resources match this filter.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  );
};

export default AdminResources;
