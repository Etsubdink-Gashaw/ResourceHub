import React, { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import Navigate from "../component/Nav";
import Footer from "../component/Footer";
import { apiClient, API_BASE, authStorage } from "../api/client";
import { fetchCatalog } from "../api/catalog";
import { useAuth } from "../auth/AuthContext";

const YEARS = [2, 3, 4, 5];
const MAX_MB = 50;

/**
 * Resource submission form.
 *
 * Flow (Option A — upload on submit):
 *   1. User fills in the form and chooses a PDF file.
 *   2. On submit: POST the file to api/upload.php (multipart).
 *      The backend validates MIME type, extension, and size; saves the
 *      file to Bookscollection/pending/; returns the stored file name.
 *   3. POST the metadata + stored file name to api/submissions.php.
 *      The backend stages a pending resource record and opens a submission.
 *   4. On approval: the file is moved from pending/ into the collection.
 *      On rejection: the file is deleted from pending/.
 *
 * This component owns no business logic; every permission and file-safety
 * decision is enforced server-side.
 */
function SubmitResource() {
  const { user, isAuthenticated } = useAuth();
  const canSubmit =
    isAuthenticated &&
    (user?.role === "contributor" || user?.role === "admin");

  // ---- Catalog ----------------------------------------------------------
  const [catalogYears, setCatalogYears] = useState({});
  const [catalogLoading, setCatalogLoading] = useState(true);
  const [catalogError, setCatalogError] = useState("");

  useEffect(() => {
    fetchCatalog()
      .then((data) => {
        const map = {};
        (data.departments || []).forEach((dept) => {
          (dept.years || []).forEach((yBlock) => {
            map[yBlock.year] = yBlock.semesters;
          });
        });
        setCatalogYears(map);
      })
      .catch((err) => setCatalogError(err.message || "Could not load catalog"))
      .finally(() => setCatalogLoading(false));
  }, []);

  // ---- Form fields ------------------------------------------------------
  const [resourceType, setResourceType] = useState("book");
  const [year, setYear] = useState("");
  const [courseName, setCourseName] = useState("");
  const [chapter, setChapter] = useState("");
  const [description, setDescription] = useState("");

  // File selection state
  const [selectedFile, setSelectedFile] = useState(null);
  const [fileError, setFileError] = useState("");
  const fileInputRef = useRef(null);

  // ---- Upload / submit state --------------------------------------------
  const [stage, setStage] = useState("idle"); // idle | uploading | submitting | done | error
  const [uploadProgress, setUploadProgress] = useState(0);
  const [submitError, setSubmitError] = useState("");
  const [submitted, setSubmitted] = useState(null); // { submission_id, resource_id, file_name }

  // Courses for the selected year
  const coursesForYear =
    year !== "" && catalogYears[Number(year)]
      ? catalogYears[Number(year)].flatMap((s) =>
          s.courses.map((c) => ({ ...c, semester: s.semester }))
        )
      : [];

  useEffect(() => {
    setCourseName("");
  }, [year, resourceType]);

  // ---- File picker validation -------------------------------------------
  const handleFileChange = (e) => {
    const file = e.target.files?.[0] || null;
    setFileError("");
    setSelectedFile(null);

    if (!file) return;

    if (!file.name.toLowerCase().endsWith(".pdf")) {
      setFileError("Only PDF files are accepted.");
      e.target.value = "";
      return;
    }
    if (file.size > MAX_MB * 1024 * 1024) {
      setFileError(`File exceeds the ${MAX_MB} MB size limit.`);
      e.target.value = "";
      return;
    }
    setSelectedFile(file);
  };

  // ---- Front-end validation ---------------------------------------------
  const validate = () => {
    if (!resourceType) return "Resource type is required.";
    if (!year) return "Academic year is required.";
    if (!courseName.trim()) return "Course is required.";
    if (resourceType === "handout" && chapter !== "" && isNaN(Number(chapter)))
      return "Chapter must be a number.";
    if (!selectedFile) return "Please choose a PDF file to upload.";
    return null;
  };

  // ---- Two-step submit --------------------------------------------------
  const handleSubmit = async (e) => {
    e.preventDefault();
    setSubmitError("");
    setSubmitted(null);
    setUploadProgress(0);

    const validationError = validate();
    if (validationError) {
      setSubmitError(validationError);
      return;
    }

    const token = authStorage.getToken();

    // Step 1 — upload the PDF via XHR so we can show a progress bar.
    setStage("uploading");
    let storedFileName;
    try {
      storedFileName = await uploadFile(selectedFile, token, setUploadProgress);
    } catch (err) {
      setStage("error");
      setSubmitError(err.message || "File upload failed.");
      return;
    }

    // Step 2 — submit metadata referencing the stored file name.
    setStage("submitting");
    try {
      const body = {
        resource_type: resourceType,
        year: Number(year),
        course_name: courseName,
        file_name: storedFileName,
      };
      if (resourceType === "handout" && chapter !== "") {
        body.chapter = Number(chapter);
      }

      const result = await apiClient.post("api/submissions.php", body);
      setSubmitted({ ...result, file_name: storedFileName });
      setStage("done");

      // Reset form
      setYear("");
      setCourseName("");
      setChapter("");
      setDescription("");
      setSelectedFile(null);
      if (fileInputRef.current) fileInputRef.current.value = "";
    } catch (err) {
      setStage("error");
      setSubmitError(err.message || "Submission failed. Please try again.");
    }
  };

  const resetForm = () => {
    setSubmitted(null);
    setStage("idle");
    setSubmitError("");
    setUploadProgress(0);
  };

  const busy = stage === "uploading" || stage === "submitting";

  return (
    <div className="min-h-screen bg-gradient-to-b from-white to-gray-100 dark:from-gray-900 dark:to-gray-800 text-black dark:text-white flex flex-col">
      <Navigate />

      <main className="container mx-auto px-6 py-10 flex-1 max-w-2xl">
        <div className="bg-white dark:bg-gray-800 rounded-2xl p-6 md:p-8 shadow-md border border-gray-100 dark:border-gray-700">
          <h1 className="text-2xl md:text-3xl font-bold mb-2">
            Submit a Resource
          </h1>
          <p className="text-gray-600 dark:text-gray-300 mb-6 text-sm">
            Upload your PDF and fill in the details. An admin will review it;
            you'll be notified in{" "}
            <Link
              to="/notifications"
              className="text-green-500 hover:underline"
            >
              Notifications
            </Link>{" "}
            once a decision is made.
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

          {/* Student — no permission */}
          {isAuthenticated && !canSubmit && (
            <div className="p-4 rounded-xl bg-yellow-50 dark:bg-yellow-900/30 border border-yellow-300 dark:border-yellow-600 text-sm">
              <p className="font-semibold mb-1">Contributor access required</p>
              <p className="text-gray-600 dark:text-gray-300">
                Your account has the <strong>student</strong> role. Only
                contributors and admins can submit resources. Contact a
                platform admin to upgrade your account.
              </p>
            </div>
          )}

          {/* Success banner */}
          {submitted && stage === "done" && (
            <div className="mb-6 p-4 rounded-xl bg-green-50 dark:bg-green-900/30 border border-green-400 text-sm">
              <p className="font-semibold text-green-700 dark:text-green-300 mb-1">
                Submission received!
              </p>
              <p className="text-gray-700 dark:text-gray-200">
                Submission #{submitted.submission_id} is pending review. You'll
                receive a notification once an admin decides.
              </p>
              <button
                onClick={resetForm}
                className="mt-3 text-green-600 dark:text-green-400 underline text-sm"
              >
                Submit another resource
              </button>
            </div>
          )}

          {/* Form */}
          {canSubmit && stage !== "done" && (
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
                        disabled={busy}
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
                  disabled={busy}
                  className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 disabled:opacity-50"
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
                    disabled={busy || !year}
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
                    <span className="text-gray-400 font-normal">(optional)</span>
                  </label>
                  <input
                    id="chapter"
                    type="number"
                    min="1"
                    value={chapter}
                    onChange={(e) => setChapter(e.target.value)}
                    disabled={busy}
                    className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 disabled:opacity-50"
                    placeholder="e.g. 3"
                  />
                </div>
              )}

              {/* PDF file picker */}
              <div>
                <label
                  htmlFor="pdfFile"
                  className="block text-sm font-medium mb-1"
                >
                  PDF file <span className="text-red-500">*</span>
                </label>
                <input
                  id="pdfFile"
                  ref={fileInputRef}
                  type="file"
                  accept=".pdf,application/pdf"
                  onChange={handleFileChange}
                  disabled={busy}
                  className="w-full text-sm text-gray-700 dark:text-gray-200 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-green-400 file:text-white hover:file:bg-green-500 disabled:opacity-50"
                />
                {fileError && (
                  <p className="mt-1 text-xs text-red-500">{fileError}</p>
                )}
                {selectedFile && !fileError && (
                  <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {selectedFile.name} —{" "}
                    {(selectedFile.size / (1024 * 1024)).toFixed(2)} MB
                  </p>
                )}
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                  PDF only · max {MAX_MB} MB
                </p>
              </div>

              {/* Notes */}
              <div>
                <label
                  htmlFor="description"
                  className="block text-sm font-medium mb-1"
                >
                  Notes for the reviewer{" "}
                  <span className="text-gray-400 font-normal">
                    (optional, not stored)
                  </span>
                </label>
                <textarea
                  id="description"
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  rows={3}
                  disabled={busy}
                  className="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 disabled:opacity-50"
                  placeholder="Edition, source, what chapters are covered, etc."
                />
              </div>

              {/* Upload progress bar */}
              {stage === "uploading" && (
                <div>
                  <p className="text-sm mb-1 text-gray-600 dark:text-gray-300">
                    Uploading… {uploadProgress}%
                  </p>
                  <div className="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                    <div
                      className="bg-green-400 h-2 rounded-full transition-all duration-200"
                      style={{ width: `${uploadProgress}%` }}
                    />
                  </div>
                </div>
              )}
              {stage === "submitting" && (
                <p className="text-sm text-gray-600 dark:text-gray-300">
                  Registering submission…
                </p>
              )}

              {submitError && (
                <p className="text-red-500 text-sm">{submitError}</p>
              )}

              <button
                type="submit"
                disabled={busy || !!fileError || !selectedFile}
                className="w-full bg-green-400 hover:bg-green-500 disabled:opacity-60 text-white font-semibold py-2.5 rounded-lg transition-colors"
              >
                {stage === "uploading"
                  ? `Uploading… ${uploadProgress}%`
                  : stage === "submitting"
                  ? "Submitting…"
                  : "Upload and submit for review"}
              </button>
            </form>
          )}
        </div>
      </main>

      <Footer />
    </div>
  );
}

/**
 * Upload a file via XHR so we can track progress.
 * Returns the stored file name on success; throws on error.
 */
function uploadFile(file, token, onProgress) {
  return new Promise((resolve, reject) => {
    const formData = new FormData();
    formData.append("file", file);

    const xhr = new XMLHttpRequest();
    xhr.open("POST", `${API_BASE}/api/upload.php`);

    if (token) {
      xhr.setRequestHeader("Authorization", `Bearer ${token}`);
    }

    xhr.upload.addEventListener("progress", (e) => {
      if (e.lengthComputable) {
        onProgress(Math.round((e.loaded / e.total) * 100));
      }
    });

    xhr.addEventListener("load", () => {
      let json;
      try {
        json = JSON.parse(xhr.responseText);
      } catch {
        reject(new Error("Invalid server response"));
        return;
      }
      if (xhr.status === 201 && json.file_name) {
        onProgress(100);
        resolve(json.file_name);
      } else {
        reject(new Error(json.error || `Upload failed (${xhr.status})`));
      }
    });

    xhr.addEventListener("error", () =>
      reject(new Error("Network error during upload"))
    );
    xhr.addEventListener("abort", () =>
      reject(new Error("Upload was cancelled"))
    );

    xhr.send(formData);
  });
}

export default SubmitResource;
