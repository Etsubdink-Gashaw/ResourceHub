import React, { useCallback, useEffect, useMemo, useState } from "react";
import { Pencil, Search as SearchIcon, Trash2 } from "lucide-react";
import { API_ENDPOINTS } from "../../config/api";
import { adminFetch } from "./adminApi";

const YEAR_OPTIONS = ["1", "2", "3", "4", "5"];
const yearName = { "1": "First Year", "2": "Second Year", "3": "Third Year", "4": "Fourth Year", "5": "Fifth Year" };
const fallbackCourses = [
  { year: "2", course_name: "DiscreteMaths" },
  { year: "3", course_name: "Object Oriented Programming" },
  { year: "4", course_name: "Distributed Systems" },
  { year: "5", course_name: "Software Evolution and Maintenance" },
];

const AdminCourses = () => {
  const [courses, setCourses] = useState(fallbackCourses);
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
      const [overviewData, bookData, handoutData] = await Promise.all([
        adminFetch(API_ENDPOINTS.adminOverview),
        adminFetch(API_ENDPOINTS.adminBooks),
        adminFetch(API_ENDPOINTS.adminHandouts),
      ]);
      setCourses(overviewData.courses?.length ? overviewData.courses : fallbackCourses);
      setBooks(bookData.books || []);
      setHandouts(handoutData.handouts || []);
    } catch (err) {
      setError(err.message);
    }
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

  const matchingResources = (course) => {
    const match = (item) => String(item.year || "") === String(course.year || "") && String(item.course_name || "").toLowerCase() === String(course.course_name || "").toLowerCase();
    return [
      ...books.filter(match).map((item) => ({ ...item, endpoint: API_ENDPOINTS.adminBooks })),
      ...handouts.filter(match).map((item) => ({ ...item, endpoint: API_ENDPOINTS.adminHandouts })),
    ];
  };

  const openEdit = (course) => {
    setEditing(course);
    setForm({ year: String(course.year || "2"), course_name: course.course_name, semester: "1" });
    setNotice("");
    setError("");
  };

  const saveCourse = async (event) => {
    event.preventDefault();
    if (!form.course_name.trim()) return;
    const targets = editing ? matchingResources(editing) : [];
    if (!editing || !targets.length) {
      setNotice(editing ? "This course has no linked resources to update yet." : "Add a book or handout with this course title to publish it in the catalog.");
      return;
    }
    try {
      await Promise.all(targets.map((item) => adminFetch(item.endpoint, { method: "PATCH", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ id: item.id, year: form.year, course_name: form.course_name.trim() }) })));
      setNotice(`Course updated across ${targets.length} resource(s).`);
      setEditing(null);
      load();
    } catch (err) { setError(err.message); }
  };

  const removeCourse = async (course) => {
    const targets = matchingResources(course);
    if (!window.confirm(`Remove course "${course.course_name}" and its ${targets.length} resource(s)?`)) return;
    try {
      await Promise.all(targets.map((item) => adminFetch(`${item.endpoint}?id=${encodeURIComponent(item.id)}`, { method: "DELETE" })));
      setNotice("Course and its resources removed.");
      load();
    } catch (err) { setError(err.message); }
  };

  return (
    <div className="admin-page">
      <div className="admin-page-head">
        <h1>Courses &amp; Curriculum</h1>
        <button type="button" className="admin-button" onClick={() => { setEditing(null); setForm({ year: "2", course_name: "", semester: "1" }); document.querySelector(".admin-create input")?.focus(); }}>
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
            {["", "2", "3", "4", "5"].map((year) => <button key={year || "all"} type="button" className={`admin-filter ${yearFilter === year ? "is-active" : ""}`} onClick={() => setYearFilter(year)}>{year ? yearName[year] : `All (${courses.length})`}</button>)}
          </div>
          <div className="admin-panel admin-course-table">
            <table className="admin-table">
              <thead><tr><th>Course name</th><th>Year &amp; sem</th><th>Resources</th><th>Actions</th></tr></thead>
              <tbody>
                {visibleCourses.map((course) => {
                  const counts = resourceCounts(course);
                  return <tr key={`${course.year}-${course.course_name}`}>
                    <td className="admin-course-name">{course.course_name}</td>
                    <td>{yearName[course.year] || `Year ${course.year || "—"}`}<small>{course.semester ? `Sem ${course.semester}` : "—"}</small></td>
                    <td>{counts.books + counts.handouts || "—"} <small>{counts.books} books&nbsp; · &nbsp;{counts.handouts} handouts</small></td>
                    <td className="nowrap"><button type="button" className="admin-action" onClick={() => openEdit(course)} aria-label={`Edit ${course.course_name}`}><Pencil size={13} /></button><button type="button" className="admin-action delete" onClick={() => removeCourse(course)} aria-label={`Delete ${course.course_name}`}><Trash2 size={13} /></button></td>
                  </tr>;
                })}
                {!visibleCourses.length && <tr><td colSpan="4">No courses found.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>

        <form className="admin-panel admin-create" onSubmit={saveCourse}>
          <h2>{editing ? "Edit Course" : "Create Course"}</h2>
          <p>Add a subject to the public course directory.</p>
          <label className="admin-form-field">Course title<input required value={form.course_name} onChange={(event) => setForm({ ...form, course_name: event.target.value })} placeholder="e.g. Compiler Design" /></label>
          <label className="admin-form-field">Academic Year<select value={form.year} onChange={(event) => setForm({ ...form, year: event.target.value })}>{YEAR_OPTIONS.map((year) => <option key={year} value={year}>{yearName[year]}</option>)}</select></label>
          <label className="admin-form-field">Semester<select value={form.semester} onChange={(event) => setForm({ ...form, semester: event.target.value })}><option value="1">First Semester</option><option value="2">Second Semester</option></select></label>
          <button type="submit" className="admin-button">{editing ? "Save Course" : "Save Course"}</button>
        </form>
      </div>
    </div>
  );
};

export default AdminCourses;
