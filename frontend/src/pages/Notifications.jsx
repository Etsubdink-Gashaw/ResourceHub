import React, { useCallback, useEffect, useState } from "react";
import Navigate from "../component/Nav";
import Footer from "../component/Footer";
import { apiClient } from "../api/client";
import { useAuth } from "../auth/AuthContext";

function Notifications() {
  const { isAuthenticated } = useAuth();
  const [items, setItems] = useState([]);
  const [unread, setUnread] = useState(0);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const data = await apiClient.get("api/notifications.php");
      setItems(data.notifications || []);
      setUnread(data.unread || 0);
    } catch (err) {
      setError(err.message || "Failed to load notifications");
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (isAuthenticated) {
      load();
    } else {
      setLoading(false);
    }
  }, [isAuthenticated, load]);

  const markRead = async (id) => {
    try {
      await apiClient.post("api/notifications.php", {
        action: "mark_read",
        notification_id: id,
      });
      await load();
    } catch (err) {
      setError(err.message || "Could not mark notification as read");
    }
  };

  return (
    <div className="min-h-screen bg-gradient-to-b from-white to-gray-100 dark:from-gray-900 dark:to-gray-800 text-black dark:text-white flex flex-col">
      <Navigate />
      <main className="container mx-auto px-6 py-10 flex-1 max-w-4xl">
        <div className="bg-white dark:bg-gray-800 rounded-2xl p-6 md:p-8 shadow-md border border-gray-100 dark:border-gray-700">
          <h1 className="text-2xl md:text-3xl font-bold mb-2">Notifications</h1>
          <p className="text-gray-600 dark:text-gray-300 mb-6">
            Approval decisions and platform updates addressed to you.
          </p>

          {!isAuthenticated && (
            <p className="text-red-500">
              Please log in to view your notifications.
            </p>
          )}
          {error && <p className="text-red-500 mb-4">{error}</p>}
          {isAuthenticated && loading && (
            <p className="text-gray-600 dark:text-gray-300">Loading...</p>
          )}
          {isAuthenticated && !loading && items.length === 0 && (
            <p className="text-gray-600 dark:text-gray-300">
              No notifications yet.
            </p>
          )}

          <ul className="space-y-3">
            {items.map((item) => (
              <li
                key={item.id}
                className={`p-4 rounded-xl border ${
                  item.is_read
                    ? "bg-gray-50 dark:bg-gray-700 border-gray-200 dark:border-gray-600"
                    : "bg-green-50 dark:bg-green-900/40 border-green-400"
                }`}
              >
                <div className="flex items-start justify-between gap-4">
                  <div>
                    <p className="font-medium">{item.message}</p>
                    <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                      {item.created_at}
                    </p>
                  </div>
                  {!item.is_read && (
                    <button
                      onClick={() => markRead(item.id)}
                      className="px-3 py-1 rounded-full bg-green-400 hover:bg-green-500 text-white text-sm shrink-0"
                    >
                      Mark read
                    </button>
                  )}
                </div>
              </li>
            ))}
          </ul>
          {items.length > 0 && (
            <p className="text-sm text-gray-500 dark:text-gray-400 mt-4">
              {unread} unread
            </p>
          )}
        </div>
      </main>
      <Footer />
    </div>
  );
}

export default Notifications;
