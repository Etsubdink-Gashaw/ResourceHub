import React, { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import Navigate from "../Nav";
import Footer from "../Footer";
import { API_BASE } from "../../api/client";
import { fetchCoursesByYear } from "../../api/catalog";

const yearTabs = [
  { label: "Second Year", path: "/HandoutsSecondYear", year: 2 },
  { label: "Third Year", path: "/HandoutsThirdYear", year: 3 },
  { label: "Fourth Year", path: "/HandoutsFourthYear", year: 4 },
  { label: "Fifth Year", path: "/HandoutsFifthYear", year: 5 },
];

const icons = ["📄", "📑", "🗒️", "📘", "🗂️", "🧾"];

const chapterChoices = [
  { label: "Chapter 1", chapter: 1 },
  { label: "Chapter 2", chapter: 2 },
  { label: "Chapter 3", chapter: 3 },
  { label: "Chapter 4", chapter: 4 },
];

/**
 * Shared layout for year-specific Handouts pages, mirroring
 * BooksYearLayout: courses come from the backend Academic Catalog and
 * downloads go through the configured API base.
 */
const HandoutsYearLayout = ({ yearLabel, year, currentPath, booksPath }) => {
  const [semesters, setSemesters] = useState(null);
  const [error, setError] = useState("");
  const [expanded, setExpanded] = useState("");

  useEffect(() => {
    let active = true;
    setSemesters(null);
    setError("");
    fetchCoursesByYear(year)
      .then((blocks) => {
        if (active) setSemesters(blocks);
      })
      .catch((err) => {
        if (active) setError(err.message || "Failed to load courses");
      });
    return () => {
      active = false;
    };
  }, [year]);

  const handleDownload = async (courseTitle, chapter) => {
    try {
      const result = await fetch(`${API_BASE}/download_handouts.php`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({ course_name: courseTitle.trim(), chapter }),
      }).then((response) => response.json());

      if (!result.download_url) {
        throw new Error(result.error || "No matching handout found");
      }

      window.location.href = result.download_url;
    } catch (err) {
      alert(`Download failed: ${err.message}`);
    }
  };

  const toggleCourse = (title) => {
    setExpanded(expanded === title ? "" : title);
  };

  return (
    <div className="min-h-screen bg-gradient-to-b from-white to-gray-100 dark:from-gray-900 dark:to-gray-800 text-black dark:text-white transition-colors duration-300 flex flex-col">
      <Navigate />

      <main className="container mx-auto px-6 py-10 flex-1 max-w-6xl">
        <div className="mb-10 bg-white dark:bg-gray-800 rounded-2xl p-6 md:p-8 shadow-md border border-gray-100 dark:border-gray-700">
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
            <div>
              <Link
                to="/courses"
                className="inline-flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300 hover:text-green-500 dark:hover:text-green-400 transition-colors mb-2"
              >
                ← Back to Courses
              </Link>
              <h1 className="text-2xl md:text-4xl font-bold text-gray-900 dark:text-white">
                {yearLabel} — Handouts
              </h1>
              <p className="text-gray-600 dark:text-gray-300 mt-1">
                Expand a course and download chapter-wise lecture handouts.
              </p>
            </div>

            {booksPath && (
              <Link
                to={booksPath}
                className="bg-green-400 hover:bg-green-500 text-white font-semibold px-6 py-2.5 rounded-full text-sm transition-colors text-center shrink-0"
              >
                View {yearLabel} Books
              </Link>
            )}
          </div>

          <div className="flex flex-wrap gap-2 pt-4 border-t border-gray-100 dark:border-gray-700">
            {yearTabs.map((tab) => {
              const isActive = tab.path === currentPath;
              return (
                <Link
                  key={tab.path}
                  to={tab.path}
                  className={`px-4 py-2 rounded-full text-sm font-medium transition-colors ${
                    isActive
                      ? "bg-green-400 text-white shadow-sm"
                      : "bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-green-400 hover:text-white"
                  }`}
                >
                  {tab.label}
                </Link>
              );
            })}
          </div>
        </div>

        {error && (
          <p className="mb-8 text-red-500" role="alert">
            {error}
          </p>
        )}
        {!error && semesters === null && (
          <p className="mb-8 text-gray-600 dark:text-gray-300">
            Loading courses from the catalog...
          </p>
        )}

        {semesters !== null &&
          semesters.map((block) => (
            <section key={block.semester} className="mb-12">
              <div className="flex items-center justify-between mb-6">
                <h2 className="text-2xl md:text-3xl font-bold border-l-4 border-green-400 pl-4">
                  Semester {block.semester}
                </h2>
                <span className="text-sm font-medium px-3 py-1 rounded-full bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200">
                  {block.courses.length} Courses
                </span>
              </div>

              {block.courses.map((course, index) => {
                const title = course.name;
                const icon = icons[index % icons.length];
                const isExpanded = expanded === title;
                return (
                  <div key={course.id} className="mb-4">
                    <div className="p-6 bg-white dark:bg-gray-800 rounded-xl shadow-md border border-gray-100 dark:border-gray-700">
                      <div className="flex items-center gap-3 mb-2">
                        <span className="text-2xl">{icon}</span>
                        <h3 className="text-xl font-semibold text-gray-900 dark:text-white">
                          {title}
                        </h3>
                      </div>
                      <p className="text-sm text-gray-600 dark:text-gray-300 mb-4">
                        Chapter-wise lecture handouts
                      </p>
                      <button
                        onClick={() => toggleCourse(title)}
                        className="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300"
                      >
                        {isExpanded ? "Hide chapters" : "View chapters"}
                      </button>
                    </div>

                    {isExpanded && (
                      <div className="mt-2 ml-8 p-4 bg-gray-50 dark:bg-gray-700 rounded-lg">
                        <h4 className="text-lg font-medium mb-4">
                          Select a chapter:
                        </h4>
                        <div className="space-y-3">
                          {chapterChoices.map((choice) => (
                            <div
                              key={choice.chapter}
                              className="p-3 bg-white dark:bg-gray-800 rounded shadow-sm flex items-center justify-between"
                            >
                              <span className="font-medium">{choice.label}</span>
                              <button
                                onClick={() => handleDownload(title, choice.chapter)}
                                className="px-3 py-1 bg-gradient-to-r from-blue-700 to-green-300 text-white text-sm rounded hover:bg-blue-600"
                              >
                                📥 Download
                              </button>
                            </div>
                          ))}
                        </div>
                      </div>
                    )}
                  </div>
                );
              })}
            </section>
          ))}
      </main>

      <Footer />
    </div>
  );
};

export default HandoutsYearLayout;
