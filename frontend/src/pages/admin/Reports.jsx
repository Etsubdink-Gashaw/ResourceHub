import React, { useCallback, useEffect, useState } from "react";
import Navigate from "../../component/Nav";
import Footer from "../../component/Footer";
import { apiClient, API_BASE, authStorage } from "../../api/client";
import { useAuth } from "../../auth/AuthContext";

const datasets = ["users", "resources", "approvals", "academic"];

function renderValue(value) {
  if (value === null || value === undefined) return "—";
  if (typeof value === "object") return JSON.stringify(value);
  return String(value);
}

function Reports() {
  const { user } = useAuth();
  const isAdmin = user?.role === "admin";

  const [active, setActive] = useState("users");
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  const load = useCallback(async (dataset) => {
    setLoading(true);
    setError("");
    setData(null);
    try {
      const result = await apiClient.get("api/reports.php", {
        dataset,
      });
      setData(result.data);
    } catch (err) {
      setError(err.message || "Failed to load report");
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (isAdmin) {
      load(active);
    }
  }, [isAdmin, active, load]);

  const download = async (dataset, format) => {
    try {
      const token = authStorage.getToken();
      const response = await fetch(
        `${API_BASE}/api/reports.php?dataset=${dataset}&export=${format}`,
        {
          headers: token ? { Authorization: `Bearer ${token}` } : {},
        }
      );
      if (!response.ok) {
        throw new Error(`Export failed (${response.status})`);
      }
      const blob = await response.blob();
      const url = window.URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `resourcehub-${dataset}.${format}`;
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
    } catch (err) {
      setError(err.message || "Export failed");
    }
  };

  const rows = data && typeof data === "object" ? Object.entries(data) : [];

  return (
    <div className="min-h-screen bg-gradient-to-b from-white to-gray-100 dark:from-gray-900 dark:to-gray-800 text-black dark:text-white flex flex-col">
      <Navigate />
      <main className="container mx-auto px-6 py-10 flex-1 max-w-5xl">
        <div className="bg-white dark:bg-gray-800 rounded-2xl p-6 md:p-8 shadow-md border border-gray-100 dark:border-gray-700">
          <h1 className="text-2xl md:text-3xl font-bold mb-2">Reports</h1>
          <p className="text-gray-600 dark:text-gray-300 mb-6">
            Statistics aggregated by the responsible backend components.
            Exports download as Excel workbooks or CSV.
          </p>

          {!isAdmin && (
            <p className="text-red-500">
              Administrator access is required to view reports.
            </p>
          )}

          {isAdmin && (
            <>
              <div className="flex flex-wrap gap-2 mb-6">
                {datasets.map((dataset) => (
                  <button
                    key={dataset}
                    onClick={() => setActive(dataset)}
                    className={`px-4 py-2 rounded-full text-sm font-medium capitalize ${
                      active === dataset
                        ? "bg-green-400 text-white shadow-sm"
                        : "bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-green-400 hover:text-white"
                    }`}
                  >
                    {dataset}
                  </button>
                ))}
              </div>

              <div className="flex flex-wrap gap-2 mb-6">
                <button
                  onClick={() => download(active, "xlsx")}
                  className="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium"
                >
                  Export Excel
                </button>
                <button
                  onClick={() => download(active, "csv")}
                  className="px-4 py-2 rounded-lg bg-gray-500 hover:bg-gray-600 text-white text-sm font-medium"
                >
                  Export CSV
                </button>
              </div>

              {error && <p className="text-red-500 mb-4">{error}</p>}
              {loading && (
                <p className="text-gray-600 dark:text-gray-300">
                  Loading report...
                </p>
              )}
              {!loading && rows.length === 0 && !error && (
                <p className="text-gray-600 dark:text-gray-300">
                  No data for this dataset.
                </p>
              )}

              {rows.length > 0 && (
                <div className="overflow-x-auto">
                  <table className="w-full text-sm border-collapse">
                    <thead>
                      <tr className="bg-gray-100 dark:bg-gray-700">
                        <th className="text-left p-2 border-b">Field</th>
                        <th className="text-left p-2 border-b">Value</th>
                      </tr>
                    </thead>
                    <tbody>
                      {rows.map(([key, value]) => (
                        <tr key={key} className="align-top">
                          <td className="p-2 border-b font-medium">{key}</td>
                          <td className="p-2 border-b">
                            {renderValue(value)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </>
          )}
        </div>
      </main>
      <Footer />
    </div>
  );
}

export default Reports;
