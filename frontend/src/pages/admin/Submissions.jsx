import React, { useCallback, useEffect, useState } from "react";
import Navigate from "../../component/Nav";
import Footer from "../../component/Footer";
import { apiClient } from "../../api/client";
import { useAuth } from "../../auth/AuthContext";

function Submissions() {
  const { user } = useAuth();
  const isAdmin = user?.role === "admin";

  const [queue, setQueue] = useState([]);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [loading, setLoading] = useState(true);
  const [rejecting, setRejecting] = useState(null);
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await apiClient.get("api/submissions.php", {
        status: "pending",
      });
      setQueue(data.submissions || []);
    } catch (err) {
      setError(err.message || "Failed to load submissions");
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (isAdmin) {
      load();
    } else {
      setLoading(false);
    }
  }, [isAdmin, load]);

  const decide = async (submissionId, decision, rejectionReason) => {
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await apiClient.post("api/submissions.php", {
        action: "decide",
        submission_id: submissionId,
        decision,
        rejection_reason: rejectionReason,
      });
      setNotice(
        decision === "approved"
          ? `Submission #${submissionId} approved and published.`
          : `Submission #${submissionId} rejected.`
      );
      setRejecting(null);
      setReason("");
      await load();
    } catch (err) {
      setError(err.message || "Decision failed");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="min-h-screen bg-gradient-to-b from-white to-gray-100 dark:from-gray-900 dark:to-gray-800 text-black dark:text-white flex flex-col">
      <Navigate />
      <main className="container mx-auto px-6 py-10 flex-1 max-w-5xl">
        <div className="bg-white dark:bg-gray-800 rounded-2xl p-6 md:p-8 shadow-md border border-gray-100 dark:border-gray-700">
          <h1 className="text-2xl md:text-3xl font-bold mb-2">
            Submission Review
          </h1>
          <p className="text-gray-600 dark:text-gray-300 mb-6">
            Approve or reject contributor resource submissions. Approving
            publishes the resource; rejecting requires a reason that is sent
            to the contributor.
          </p>

          {!isAdmin && (
            <p className="text-red-500">
              Administrator access is required to review submissions.
            </p>
          )}
          {error && <p className="text-red-500 mb-4">{error}</p>}
          {notice && <p className="text-green-600 mb-4">{notice}</p>}
          {isAdmin && loading && (
            <p className="text-gray-600 dark:text-gray-300">Loading queue...</p>
          )}
          {isAdmin && !loading && queue.length === 0 && (
            <p className="text-gray-600 dark:text-gray-300">
              No pending submissions.
            </p>
          )}

          <div className="space-y-4">
            {queue.map((submission) => (
              <div
                key={submission.submission_id}
                className="p-4 rounded-xl bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600"
              >
                <div className="flex flex-wrap items-start justify-between gap-4">
                  <div>
                    <p className="font-semibold">
                      {submission.file_name}
                      <span className="ml-2 text-xs uppercase text-gray-500 dark:text-gray-300">
                        {submission.resource_type}
                      </span>
                    </p>
                    <p className="text-sm text-gray-600 dark:text-gray-300">
                      {submission.course_name} — Year {submission.year}
                      {submission.chapter ? `, Chapter ${submission.chapter}` : ""}
                    </p>
                    <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                      Contributor: {submission.contributor} · Submitted{" "}
                      {submission.submitted_at}
                    </p>
                  </div>

                  <div className="flex flex-col gap-2">
                    <button
                      onClick={() => decide(submission.submission_id, "approved")}
                      disabled={busy}
                      className="px-4 py-2 rounded-lg bg-green-400 hover:bg-green-500 disabled:opacity-60 text-white font-medium text-sm"
                    >
                      Approve
                    </button>
                    <button
                      onClick={() =>
                        setRejecting(
                          rejecting === submission.submission_id
                            ? null
                            : submission.submission_id
                        )
                      }
                      disabled={busy}
                      className="px-4 py-2 rounded-lg bg-red-400 hover:bg-red-500 disabled:opacity-60 text-white font-medium text-sm"
                    >
                      Reject
                    </button>
                  </div>
                </div>

                {rejecting === submission.submission_id && (
                  <div className="mt-4">
                    <label className="block text-sm font-medium mb-1">
                      Rejection reason
                    </label>
                    <textarea
                      value={reason}
                      onChange={(e) => setReason(e.target.value)}
                      rows={2}
                      className="w-full rounded-lg p-2 text-black"
                      placeholder="Explain why this submission is rejected"
                    />
                    <button
                      onClick={() =>
                        decide(
                          submission.submission_id,
                          "rejected",
                          reason.trim()
                        )
                      }
                      disabled={busy || !reason.trim()}
                      className="mt-2 px-4 py-2 rounded-lg bg-red-500 hover:bg-red-600 disabled:opacity-60 text-white text-sm"
                    >
                      Confirm rejection
                    </button>
                  </div>
                )}
              </div>
            ))}
          </div>
        </div>
      </main>
      <Footer />
    </div>
  );
}

export default Submissions;
