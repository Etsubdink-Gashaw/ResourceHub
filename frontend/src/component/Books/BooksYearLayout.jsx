import React, { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { ArrowLeft, Download } from "lucide-react";
import Navigate from "../Nav";
import Footer from "../Footer";
import { API_BASE } from "../../api/client";
import { fetchCoursesByYear } from "../../api/catalog";

const yearTabs = [
  { label: "Second Year", path: "/BooksSecondYear", year: 2 },
  { label: "Third Year", path: "/BooksThirdYear", year: 3 },
  { label: "Fourth Year", path: "/BooksFourthYear", year: 4 },
  { label: "Fifth Year", path: "/BooksFifthYear", year: 5 },
];

const icons = ["📚", "📘", "📗", "📕", "🧾", "🗂️"];

/**
 * Shared layout for year-specific Books pages. Semester course lists are
 * fetched from the backend Academic Catalog instead of being hardcoded,
 * and downloads go through the configured API base.
 */
const BooksYearLayout = ({ yearLabel, year, currentPath, handoutsPath }) => {
  const [semesters, setSemesters] = useState(null);
  const [error, setError] = useState("");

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
                <ArrowLeft size={16} />
                Back to Courses
              </Link>
              <h1 className="text-2xl md:text-4xl font-bold text-gray-900 dark:text-white">
                {yearLabel} — Books &amp; Resources
              </h1>
              <p className="text-gray-600 dark:text-gray-300 mt-1">
                Browse and download semester-wise books and study materials.
              </p>
            </div>

            {handoutsPath && (
              <Link
                to={handoutsPath}
                className="bg-green-400 hover:bg-green-500 text-white font-semibold px-6 py-2.5 rounded-full text-sm transition-colors text-center shrink-0"
              >
                View {yearLabel} Handouts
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
            <SemesterSection
              key={block.semester}
              title={`Semester ${block.semester}`}
              courses={block.courses.map((course, index) => ({
                title: course.name,
                icon: icons[index % icons.length],
              }))}
            />
          ))}
      </main>

      <Footer />
    </div>
  );
};

const SemesterSection = ({ title, courses }) => (
  <section className="mb-12">
    <div className="flex items-center justify-between mb-6">
      <h2 className="text-2xl md:text-3xl font-bold border-l-4 border-green-400 pl-4">
        {title}
      </h2>
      <span className="text-sm font-medium px-3 py-1 rounded-full bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200">
        {courses.length} Courses
      </span>
    </div>

    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
      {courses.map((course, index) => (
        <CourseCard key={index} course={course} />
      ))}
    </div>
  </section>
);

const CourseCard = ({ course }) => {
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState("");

  const handleDownload = async () => {
    setIsLoading(true);
    setError("");

    try {
      const result = await fetch(`${API_BASE}/pdf_files.php`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({ course_name: course.title.trim() }),
      }).then((response) => response.json());

      if (!result.download_url) {
        throw new Error(result.error || "No resources found for this course");
      }

      window.location.href = result.download_url;
    } catch (err) {
      setError(err.message || "Download failed");
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <div className="p-6 bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-xl border border-gray-100 dark:border-gray-700 transition-all duration-300 flex flex-col justify-between">
      <div>
        <div className="flex items-start gap-3 mb-3">
          <span className="text-2xl leading-none">{course.icon}</span>
          <h3 className="text-lg font-semibold text-gray-900 dark:text-white leading-snug">
            {course.title.trim()}
          </h3>
        </div>
        <p className="text-sm text-gray-600 dark:text-gray-300 mb-6">
          Course materials and resources
        </p>
      </div>

      <div>
        <button
          onClick={handleDownload}
          disabled={isLoading}
          className="w-full inline-flex items-center justify-center gap-2 bg-green-400 hover:bg-green-500 disabled:opacity-60 text-white font-medium px-4 py-2.5 rounded-lg transition-colors"
        >
          <Download size={16} />
          {isLoading ? "Loading..." : "Download"}
        </button>
        {error && <p className="text-red-500 text-sm mt-2">{error}</p>}
      </div>
    </div>
  );
};

export default BooksYearLayout;
