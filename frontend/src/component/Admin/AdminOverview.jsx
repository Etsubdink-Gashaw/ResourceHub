import React, { useEffect, useMemo, useState } from "react";
import { ArrowRight, BookOpen, FileText, GraduationCap, Search as SearchIcon, Upload, Users } from "lucide-react";
import { API_ENDPOINTS } from "../../config/api";
import { adminFetch } from "./adminApi";

const fallback = {
  admin: { username: "" },
  counts: { courses: 0, handouts: 0, books: 0, users: 0, active_users: 0, admins: 0, pending: 0, rejected: 0, downloads: 0 },
  courses: [],
  recent_users: [],
  recent_uploads: [],
};

const yearName = { "1": "First Year", "2": "Second Year", "3": "Third Year", "4": "Fourth Year", "5": "Fifth Year" };

const formatWhen = (value) => {
  if (!value) return "—";
  const date = new Date(String(value).replace(" ", "T"));
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString(undefined, { month: "short", day: "numeric", hour: "numeric", minute: "2-digit" });
};

const AdminOverview = ({ onSelectSection }) => {
  const [data, setData] = useState(fallback);

  useEffect(() => {
    let active = true;
    adminFetch(API_ENDPOINTS.adminOverview)
      .then((result) => { if (active) setData({ ...fallback, ...result, counts: { ...fallback.counts, ...(result.counts || {}) } }); })
      .catch(() => { /* keep zeros visible so gaps are obvious rather than masked */ });
    return () => { active = false; };
  }, []);

  const uploads = Array.isArray(data.recent_uploads) ? data.recent_uploads : [];

  const coursesByYear = useMemo(() => {
    const source = Array.isArray(data.courses) ? data.courses : [];
    const years = [...new Set([...source.map((course) => String(course.year || "")), "2", "3", "4", "5"])]
      .filter(Boolean)
      .sort();
    return years.map((year) => ({
      year,
      count: source.filter((course) => String(course.year || "") === year).length,
    }));
  }, [data.courses]);

  return (
    <div className="admin-page">
      <div className="admin-page-head">
        <h1>Dashboard Overview</h1>
        <div className="admin-head-actions">
          <label className="admin-search-wrap">
            <SearchIcon size={12} />
            <input className="admin-search" placeholder="Search courses or files..." aria-label="Search courses or files" />
          </label>
          <button type="button" className="admin-button" onClick={() => onSelectSection("resources")}><Upload size={12} /> Upload Resource</button>
        </div>
      </div>

      <div className="admin-stat-grid">
        <Stat label="TOTAL COURSES" value={data.counts?.courses ?? 0} delta="published catalog" icon={<GraduationCap size={13} />} />
        <Stat label="HANDOUTS PUBLISHED" value={data.counts?.handouts ?? 0} delta={`${Number(data.counts?.pending ?? 0)} awaiting review`} icon={<FileText size={13} />} iconClass="blue" />
        <Stat label="BOOKS PUBLISHED" value={data.counts?.books ?? 0} delta={`${Number(data.counts?.downloads ?? 0).toLocaleString()} total downloads`} icon={<BookOpen size={13} />} iconClass="mint" />
        <Stat label="TOTAL USERS" value={data.counts?.users ?? 0} delta={`${Number(data.counts?.active_users ?? 0)} active · ${Number(data.counts?.admins ?? 0)} admin(s)`} icon={<Users size={13} />} />
      </div>

      <div className="admin-overview-lower">
        <section>
          <div className="admin-section-title">
            <h2>Recent Resource Uploads</h2>
            <button type="button" className="admin-link" onClick={() => onSelectSection("resources")}>View all files</button>
          </div>
          <div className="admin-panel admin-table-panel">
            <table className="admin-table">
              <thead><tr><th>Resource title</th><th>Course</th><th>Type</th><th>Status</th><th>Uploaded</th></tr></thead>
              <tbody>
                {uploads.map((item) => (
                  <tr key={`${item.type}-${item.file_name}`}>
                    <td><strong>{item.file_name}</strong></td>
                    <td>{item.course_name || "—"}</td>
                    <td><span className={`admin-badge ${item.type === "Book" ? "green" : ""}`}>{item.type}</span></td>
                    <td><span className={`admin-badge ${item.status === "approved" ? "green" : item.status === "rejected" ? "" : "pending"}`}>{item.status || "—"}</span></td>
                    <td className="nowrap">{formatWhen(item.created_at)}</td>
                  </tr>
                ))}
                {!uploads.length && <tr><td colSpan={5}>No resources uploaded yet.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>

        <section>
          <div className="admin-section-title"><h2>Courses by Year</h2></div>
          <div className="admin-panel admin-curriculum">
            <ul className="admin-curriculum-list">
              {coursesByYear.map(({ year, count }) => <li key={year}>{yearName[year] || `Year ${year}`} <span>{count} course{count === 1 ? "" : "s"}</span></li>)}
            </ul>
            <button type="button" className="admin-button secondary" onClick={() => onSelectSection("courses")}>Manage Curriculum <ArrowRight size={12} /></button>
          </div>
        </section>
      </div>

    </div>
  );
};

function Stat({ label, value, delta, icon, iconClass = "" }) {
  return <div className="admin-panel admin-stat"><span className="admin-stat-label">{label}</span><span className={`admin-stat-icon ${iconClass}`}>{icon}</span><div className="admin-stat-value">{Number(value).toLocaleString()} <span className="admin-stat-delta">{delta}</span></div></div>;
}

export default AdminOverview;
