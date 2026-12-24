import React, { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import Navigate from "../component/Nav";
import Footer from "../component/Footer";
import { apiClient } from "../api/client";
import { fetchCatalog } from "../api/catalog";
import { useAuth } from "../auth/AuthContext";

// Year labels, matching the catalog seed data.
const YEARS = [2, 3, 4, 5];

/**
 * Submission form — contributor (or admin) fills in resource metadata and
 * posts to the Approval Workflow via api/submissions.php.
 *
 * The backend handles:
 *   - permission enforcement (submit_resource required)
 *   - course-name canonicalization through ICourseLookup
 *   - staging the pending resource record
 *   - opening the submission
 *
 * This page is presentation-only; it neither writes the database nor
 * bypasses backend permissions.
 */
function SubmitResource() {
  const { user, isAuthenticated } = useAuth();
  const canSubmit =
    isAuthenticated &&
    (user?.role === "contributor" || user?.role === "admin");

  // ---- Catalog state ---------------------------------------------------
  const [catalogYears, setCatalogYears] = useState({});
  const [catalogLoading, setCatalogLoading] = useState(true);
  const [catalogError, setCatalogError] = useState("");

  useEffect(() => {
    fetchCatalog()
      .then((data) => {
        // Build { year: [{semester, courses:[{id,name}]}] } lookup.
        const map = {};
        (data.departments || []).forEach((dept) => {
          (dept.years || []).forEach((yBlock) => {
            map[yBlock.year] = yBlock.semesters;
          });
        });
        setCatalogYears(map);
      })
      .catch((err) =>
        setCatalogError(err.message || "Could not load catalog")
      )
      .finally(() => setCatalogLoading(false));
  }, []);

  // ---- Form state -------------------------------------------------------
  const [resourceType, setResourceType] = useState("book");
  const [year, setYear] = useState("");
  const [courseName, setCourseName] = useState("");
  const [fileName, setFileName] = useState("");
  const [chapter, setChapter] = useState("");
  const [description, setDescription] = useState("");

  // ---- Submission state ------------------------------------------------
  const [submitting, setSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState("");
  const [submitted, setSubmitted] = useState(null); // { submission_id, resource_id }

  // Flatten courses for the selected year across all semesters.
  const coursesForYear =
    year !== "" && catalogYears[Number(year)]
      ? catalogYears[Number(year)].flatMap((s) =>
          s.courses.map((c) => ({ ...c, semester: s.semester }))
        )
      : [];

  // Reset course when year or type changes.
  useEffect(() => {
    setCourseName("");
  }, [year, resourceType]);

  const validate = () => {
    if (!resourceType) return "Resource type is required.";
    if (!year) return "Academic year is required.";
    if (!courseName.trim()) return "Course is required.";
    if (!fileName.trim()) return "File name is required.";
    if (fileName.includes("/") || fileName.includes("\\"))
      return "File name must not contain path separators.";
    if (fileName.length > 255) return "File name is too long.";
    if (!fileName.toLowerCase().endsWith(".pdf"))
      return "File name must end with .pdf";
    if (resourceType === "handout" && chapter !== "" && isNaN(Number(chapter)))
      return "Chapter must be a number.";
    return null;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setSubmitError("");
    setSubmitted(null);

    const validationError = validate();
    if (validationError) {
      setSubmitError(validationError);
      return;
    }

    setSubmitting(true);
    try {
      const body = {
        resource_type: resourceType,
        year: Number(year),
        course_name: courseName,
        file_name: fileName.trim(),
      };
      if (resourceType === "handout" && chapter !== "") {
        body.chapter = Number(chapter);
      }

      const result = await apiClient.post("api/submissions.php", body);
      setSubmitted(result);
      // Reset form on success.
      setYear("");
      setCourseName("");
      setFileName("");
      setChapter("");
      setDescription("");
    } catch (err) {
      setSubmitError(err.message || "Submission failed. Please try again.");
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-gradient-to-b from-white to-gray-100 dark:from-gray-900 dark:to-gray-800 text-black dark:text-white flex flex-col">
      <Navigate />

      <main className="container mx-auto px-6 py-10 flex-1 max-w-2xl">
        <div className="bg-white dark:bg-gray-800 rounded-2xl p-6 md:p-8 shadow-md border border-gray-100 dark:border-gray-700">
          <h1 className="text-2xl md:text-3xl font-bold mb-2">
            Submit a Resource
          </h1>
          <p className="text-gray-600 dark:text-gray-300 mb-6 text-sm">
            Fill in the resource details below. After submission an admin
            will review it; you will be notified of the decision in{" "}
            <Link to="/notifications" className="text-green-500 hover:underline">
              Notifications
            </Link>
            .
          </p>

          {/* Not logged in */}
          {!isAuthenticated && (
            <p className="text-red-500">
              Please{" "}
              <Link to="/login" className="underline">
                log in
              </Link>{" "}
              to submit a resource.
            </p>
          )}

          {/* Logged in as student */}
          {isAuthenticated && !canSubmit && (
            <div className="p-4 rounded-xl bg-yellow-50 dark:bg-yellow-900/30 border border-yellow-300 dark:border-yellow-600 text-sm">
              <p className="font-semibold mb-1">Contributor access required</p>
              <p className="text-gray-600 dark:text-gray-300">
                Your account has the <strong>student</strong> role. Only
                contributors and administrators can submit resources. Contact
                a platform admin to upgrade your account.
              </p>
            </div>
          )}

          {/* Success banner */}
          {submitted && (
            <div className="mb-6 p-4 rounded-xl bg-green-50 dark:bg-green-900/30 border border-green-400 text-sm">
              <p className="font-semibold text-green-700 dark:text-green-300 mb-1">
                Submission received!
              </p>
              <p className="text-gray-700 dark:text-gray-200">
                Submission #{submitted.submission_id} is pending admin
                review. You'll receive a notification once a decision is
                made.
              </p>
              <button
                onClick={() => setSubmitted(null)}
                className="mt-3 text-green-600 dark:text-green-400 underline text-sm"
              >
                Submit another resource
              </button>
            </div>
          )}

          {/* Form */}
          {canSubmit && !submitted && (
            <form onSubmit={handleSubmit} className="space-y-5">
              {/* Resource type */}
              <div>
                <label className="block text-sm font-medium mb-1">
                  Resource type <span className="text-red-500">*</span>
                </label>
                <div className="flex gap-4">
                  {["book", "handout"].map((t) => (
                    <label
                      key={t}
                      className="flex items-center gap-2 cursor-pointer"
                    >
                      <input
                        type="radio"
                        name="resourceType"
                        value={t}
                        checked={resourceType === t}
                        onChange={() => setResourceType(t)}
                        className="accent-green-500"
                      />
                      <span className="capitalize">{t}</span>
                    </label>
                  ))}
                </div>
              </div>

              {/* Year */}
              <div>
                <label
                  htmlFor="year"
                  className="block text-sm font-medium mb-1"
                >
                  Academic year <span className="text-red-500">*</span>
                </label>
                <select
                  id="year"
                  value={year}
                  onChange={(e) => setYear(e.target.value)}
                  className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400"
                >
                  <option value="">— select year —</option>
                  {YEARS.map((y) => (
                    <option key={y} value={y}>
                      Year {y}
                    </option>
                  ))}
                </select>
              </div>

              {/* Course */}
              <div>
                <label
                  htmlFor="course"
                  className="block text-sm font-medium mb-1"
                >
                  Course <span className="text-red-500">*</span>
                </label>
                {catalogLoading && (
                  <p className="text-xs text-gray-500">Loading catalog...</p>
                )}
                {catalogError && (
                  <p className="text-xs text-red-500">{catalogError}</p>
                )}
                {!catalogLoading && !catalogError && (
                  <select
                    id="course"
                    value={courseName}
                    onChange={(e) => setCourseName(e.target.value)}
                    disabled={!year}
                    className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 disabled:opacity-50"
                  >
                    <option value="">
                      {year ? "— select course —" : "Select a year first"}
                    </option>
                    {coursesForYear.map((c) => (
                      <option key={c.id} value={c.name}>
                        Sem {c.semester} — {c.name}
                      </option>
                    ))}
                  </select>
                )}
              </div>

              {/* Chapter (handouts only) */}
              {resourceType === "handout" && (
                <div>
                  <label
                    htmlFor="chapter"
                    className="block text-sm font-medium mb-1"
                  >
                    Chapter number{" "}
                    <span className="text-gray-500 dark:text-gray-400 font-normal">
                      (optional)
                    </span>
                  </label>
                  <input
                    id="chapter"
                    type="number"
                    min="1"
                    value={chapter}
                    onChange={(e) => setChapter(e.target.value)}
                    className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400"
                    placeholder="e.g. 3"
                  />
                </div>
              )}

              {/* File name */}
              <div>
                <label
                  htmlFor="fileName"
                  className="block text-sm font-medium mb-1"
                >
                  File name <span className="text-red-500">*</span>
                </label>
                <input
                  id="fileName"
                  type="text"
                  value={fileName}
                  onChange={(e) => setFileName(e.target.value)}
                  className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400"
                  placeholder="e.g. discrete-maths-ch1.pdf"
                />
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  Must end in .pdf. No path separators. An admin will stage the
                  actual file; this name is used to match it.
                </p>
              </div>

              {/* Description (informational; not sent to the backend) */}
              <div>
                <label
                  htmlFor="description"
                  className="block text-sm font-medium mb-1"
                >
                  Notes for the reviewer{" "}
                  <span className="text-gray-500 dark:text-gray-400 font-normal">
                    (optional, not stored)
                  </span>
                </label>
                <textarea
                  id="description"
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  rows={3}
                  className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400"
                  placeholder="Briefly describe what this resource covers, its source, edition, etc."
                />
              </div>

              {submitError && (
                <p className="text-red-500 text-sm">{submitError}</p>
              )}

              <button
                type="submit"
                disabled={submitting}
                className="w-full bg-green-400 hover:bg-green-500 disabled:opacity-60 text-white font-semibold py-2.5 rounded-lg transition-colors"
              >
                {submitting ? "Submitting..." : "Submit for review"}
              </button>
            </form>
          )}
        </div>
      </main>

      <Footer />
    </div>
  );
}

export default SubmitResource;
