import React, { useCallback, useEffect, useMemo, useState } from "react";
import { Search as SearchIcon } from "lucide-react";
import { API_ENDPOINTS } from "../../config/api";
import { adminFetch } from "./adminApi";

const roleLabel = { student: "Student", contributor: "Contributor", admin: "Admin", instructor: "Instructor" };

const AdminUsers = () => {
  const [users, setUsers] = useState([]);
  const [query, setQuery] = useState("");
  const [tab, setTab] = useState("all");
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");

  const loadUsers = useCallback(async (search = "") => {
    try {
      const url = search.trim() ? `${API_ENDPOINTS.adminUsers}?q=${encodeURIComponent(search.trim())}` : API_ENDPOINTS.adminUsers;
      const data = await adminFetch(url);
      setUsers(Array.isArray(data.users) ? data.users : []);
    } catch (err) { setError(err.message); }
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => loadUsers(query), 250);
    return () => clearTimeout(timer);
  }, [query, loadUsers]);

  const counts = useMemo(() => ({
    all: users.length,
    students: users.filter((user) => user.role === "student").length,
    contributors: users.filter((user) => user.role === "contributor").length,
    admins: users.filter((user) => user.role === "admin").length,
    inactive: users.filter((user) => user.status === "inactive").length,
  }), [users]);

  const visibleUsers = users.filter((user) => {
    const matchesTab = tab === "all"
      || (tab === "students" && user.role === "student")
      || (tab === "contributors" && user.role === "contributor")
      || (tab === "admins" && user.role === "admin");
    const term = query.trim().toLowerCase();
    return matchesTab && (!term || `${user.username} ${user.email}`.toLowerCase().includes(term));
  });

  const changeRole = async (user) => {
    const nextRole = user.role === "admin" ? "student" : "admin";
    try {
      await adminFetch(API_ENDPOINTS.adminUsers, { method: "PATCH", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ id: user.id, role: nextRole }) });
      setNotice(`Updated ${user.username}'s role to ${nextRole}.`);
      loadUsers(query);
    } catch (err) { setError(err.message); }
  };

  return (
    <div className="admin-page">
      <div className="admin-page-head">
        <h1>Users &amp; Roles</h1>
        <label className="admin-search-wrap">
          <SearchIcon size={12} />
          <input className="admin-search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search students or admins..." aria-label="Search students or admins" />
        </label>
      </div>

      {(notice || error) && <p className={`admin-notice ${error ? "admin-error" : ""}`}>{error || notice}</p>}
      <div className="admin-users-head"><div className="admin-users-tabs">
        {[['all', `All Users (${counts.all})`], ['students', `Students (${counts.students})`], ['contributors', `Contributors (${counts.contributors})`], ['admins', `Admins (${counts.admins})`]].map(([key, label]) => <button key={key} type="button" className={`admin-filter ${tab === key ? "is-active" : ""}`} onClick={() => setTab(key)}>{label}</button>)}
      </div><span className="admin-users-awaiting">{counts.inactive} inactive account{counts.inactive === 1 ? "" : "s"}</span></div>

      <div className="admin-panel admin-user-table">
        <table className="admin-table">
          <thead><tr><th>User</th><th>Joined</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>
            {visibleUsers.map((user) => {
              const inactive = user.status === "inactive";
              return <tr key={user.id}>
              <td><strong>{user.username}</strong><small>{user.email}</small></td>
              <td className="nowrap">{user.created_at ? String(user.created_at).slice(0, 10) : "—"}</td>
              <td><span className={`admin-badge ${user.role === "student" ? "" : "green"}`}>{roleLabel[user.role] || user.role}</span></td>
              <td><span className={`admin-badge ${inactive ? "" : "green"}`}>{inactive ? "Inactive" : "Active"}</span></td>
              <td><button type="button" className="admin-user-action" onClick={() => changeRole(user)}>{user.role === "admin" ? "Revoke Admin" : "Make Admin"}</button></td>
            </tr>;
            })}
            {!visibleUsers.length && <tr><td colSpan={5}>No users match this view.</td></tr>}
          </tbody>
        </table>
      </div>
    </div>
  );
};

export default AdminUsers;
