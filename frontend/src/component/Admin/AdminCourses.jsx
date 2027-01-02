import React, { useCallback, useEffect, useMemo, useState } from "react";
import { Pencil, Search as SearchIcon, Trash2 } from "lucide-react";
import { API_ENDPOINTS } from "../../config/api";
import { adminFetch } from "./adminApi";

const YEAR_OPTIONS = ["1", "2", "3", "4", "5"];
const yearName = { "1": "First Year", "2": "Second Year", "3": "Third Year", "4": "Fourth Year", "5": "Fifth Year" };

const AdminCourses = () => {
  const [courses, setCourses] = useState([]);
  const [books, setBooks] = useState([]);
  const [handouts, setHandouts] = useState([]);
  const [query, setQuery] = useState("");
  const [yearFilter, setYearFilter] = useState("");
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState({ year: "2", course_name: "", semester: "1" });
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    try {
      const [courseData, bookData, handoutData] = await Promise.all([
        adminFetch(API_ENDPOINTS.adminCourses),
        adminFetch(API_ENDPOINTS.adminBooks),
        adminFetch(API_ENDPOINTS.adminHandouts),
      ]);
      setCourses(Array.isArray(courseData.courses) ? courseData.courses : []);
      setBooks(bookData.books || []);
      setHandouts(handoutData.handouts || []);
    } catch (err) { setError(err.message); }
  }, []);

  useEffect(() => { load(); }, [load]);

  const visibleCourses = useMemo(() => {
    const q = query.trim().toLowerCase();
    return courses.filter((course) => (!yearFilter || String(course.year) === yearFilter) && (!q || String(course.course_name).toLowerCase().includes(q)));
  }, [courses, query, yearFilter]);

  const resourceCounts = (course) => {
    const match = (item) => String(item.year || "") === String(course.year || "") && String(item.course_name || "").toLowerCase() === String(course.course_name || "").toLowerCase();
    return { books: books.filter(match).length, handouts: handouts.filter(match).length };
  };

  const openEdit = (course) => {
    setEditing(course);
    setForm({ year: String(course.year || "2"), course_name: course.course_name, semester: String(course.semester || "1") });
    setNotice("");
    setError("");
  };

  const startCreate = () => {
    setEditing(null);
    setForm({ year: "2", course_name: "", semester: "1" });
    setNotice("");
    setError("");
  };

  const saveCourse = async (event) => {
    event.preventDefault();
    if (!form.course_name.trim()) return;
    const body = JSON.stringify({
      id: editing?.id,
      course_name: form.course_name.trim(),
      year: form.year,
      semester: form.semester,
    });
    try {
      if (editing) {
        const result = await adminFetch(API_ENDPOINTS.adminCourses, { method: "PATCH", headers: { "Content-Type": "application/json" }, body });
        setNotice(`Course updated${Number(result.resources_relinked || 0) > 0 ? ` and ${result.resources_relinked} linked resource(s) relinked.` : "."}`);
      } else {
        await adminFetch(API_ENDPOINTS.adminCourses, { method: "POST", headers: { "Content-Type": "application/json" }, body });
        setNotice("Course added to the catalog.");
      }
      setEditing(null);
      setForm({ year: "2", course_name: "", semester: "1" });
      load();
    } catch (err) { setError(err.message); }
  };

  const removeCourse = async (course) => {
    const counts = resourceCounts(course);
    const linked = counts.books + counts.handouts;
    if (!window.confirm(`Remove "${course.course_name}" from the course catalog?${linked ? ` Its ${linked} linked resource record(s) stay in the library.` : ""}`)) return;
    try {
      await adminFetch(`${API_ENDPOINTS.adminCourses}?id=${encodeURIComponent(course.id)}`, { method: "DELETE" });
      setNotice(`Course removed.${linked ? ` ${linked} resource record(s) remain and can be relinked anytime.` : ""}`);
      load();
    } catch (err) { setError(err.message); }
  };

  return (
    <div className="admin-page">
      <div className="admin-page-head">
        <h1>Courses &amp; Curriculum</h1>
        <button type="button" className="admin-button" onClick={startCreate}>
          + &nbsp;Add New Course
        </button>
      </div>

      {(notice || error) && <p className={`admin-notice ${error ? "admin-error" : ""}`}>{error || notice}</p>}

      <div className="admin-course-layout">
        <section>
          <div className="admin-course-tools">
            <label className="admin-search-wrap">
              <SearchIcon size={12} />
              <input className="admin-search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Filter courses..." aria-label="Filter courses" />
            </label>
            {[...new Set(["", ...YEAR_OPTIONS.filter((year) => courses.some((course) => String(course.year) === year))])].map((year) => <button key={year || "all"} type="button" className={`admin-filter ${yearFilter === year ? "is-active" : ""}`} onClick={() => setYearFilter(year)}>{year ? yearName[year] : `All (${courses.length})`}</button>)}
          </div>
          <div className="admin-panel admin-course-table">
            <table className="admin-table">
              <thead><tr><th>Course name</th><th>Year &amp; sem</th><th>Resources</th><th>Actions</th></tr></thead>
              <tbody>
                {visibleCourses.map((course) => {
                  const counts = resourceCounts(course);
                  const managed = Boolean(course.id);
                  return <tr key={`${course.year}-${course.course_name}-${course.id || "label"}`}>
                    <td className="admin-course-name">{course.course_name}{!managed && <small title="Derived from uploaded resource labels; add it as a catalog course to manage it.">resource label</small>}</td>
                    <td>{yearName[course.year] || `Year ${course.year || "—"}`}<small>{course.semester ? `Sem ${course.semester}` : "—"}</small></td>
                    <td>{counts.books + counts.handouts || "—"} <small>{counts.books} books&nbsp; · &nbsp;{counts.handouts} handouts</small></td>
                    <td className="nowrap">
                      {managed
                        ? <><button type="button" className="admin-action" onClick={() => openEdit(course)} aria-label={`Edit ${course.course_name}`}><Pencil size={13} /></button><button type="button" className="admin-action delete" onClick={() => removeCourse(course)} aria-label={`Delete ${course.course_name}`}><Trash2 size={13} /></button></>
                        : <button type="button" className="admin-user-action approve" onClick={() => { setForm({ year: String(course.year || "2"), course_name: course.course_name, semester: "1" }); setEditing(null); }}>Add to catalog</button>}
                    </td>
                  </tr>;
                })}
                {!visibleCourses.length && <tr><td colSpan={4}>No courses match this view.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>

        <form className="admin-panel admin-create" onSubmit={saveCourse}>
          <h2>{editing ? "Edit Course" : "Create Course"}</h2>
          <p>{editing ? "Changes relink matching resource records automatically." : "Adds the subject to the course catalog."}</p>
          <label className="admin-form-field">Course title<input required value={form.course_name} onChange={(event) => setForm({ ...form, course_name: event.target.value })} placeholder="e.g. Compiler Design" /></label>
          <label className="admin-form-field">Academic Year<select value={form.year} onChange={(event) => setForm({ ...form, year: event.target.value })}>{YEAR_OPTIONS.map((year) => <option key={year} value={year}>{yearName[year]}</option>)}</select></label>
          <label className="admin-form-field">Semester<select value={form.semester} onChange={(event) => setForm({ ...form, semester: event.target.value })}><option value="1">First Semester</option><option value="2">Second Semester</option></select></label>
          <button type="submit" className="admin-button">{editing ? "Save Course" : "Create Course"}</button>
        </form>
      </div>
    </div>
  );
};

export default AdminCourses;
