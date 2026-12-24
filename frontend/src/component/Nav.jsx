import React, { useCallback, useEffect, useState } from "react";
import Search from "./Search";
import { Link } from "react-router-dom";
import ThemeToggle from "./ThemeToggle";
import { apiClient } from "../api/client";
import { useAuth } from "../auth/AuthContext";

function Navigate() {
  const { isAuthenticated, user, logout } = useAuth();
  const [unread, setUnread] = useState(0);

  const refreshUnread = useCallback(async () => {
    if (!isAuthenticated) {
      setUnread(0);
      return;
    }
    try {
      const data = await apiClient.get("api/notifications.php");
      setUnread(data.unread || 0);
    } catch {
      // Badge is best-effort; the page itself surfaces errors.
    }
  }, [isAuthenticated]);

  useEffect(() => {
    refreshUnread();
    const timer = window.setInterval(refreshUnread, 30000);
    return () => window.clearInterval(timer);
  }, [refreshUnread]);

  return (
    <div className="flex justify-between items-center p-2 bg-gradient-to-r from-green-200 to-blue-900">
      <div className="flex items-center space-x-2">
        <img
          src="/images/logoo.webp"
          alt="Logo"
          className="w-12 h-12 rounded-full"
        />
        <span className="text-m font-semibold">
          <Link to="/">SE-RESOURCE</Link>
        </span>
      </div>

      <div className="flex items-center space-x-6 text-lg">
        <Link to="/" className="hover:text-white">
          Home
        </Link>
        <Link to="/about" className="hover:text-white">
          About
        </Link>
        <Link to="/courses" className="hover:text-white">
          Courses
        </Link>

        {isAuthenticated ? (
          <>
            <Link to="/notifications" className="hover:text-white relative">
              Notifications
              {unread > 0 && (
                <span className="absolute -top-2 -right-4 bg-red-500 text-white text-xs font-bold rounded-full px-1.5">
                  {unread}
                </span>
              )}
            </Link>
            {(user?.role === "contributor" || user?.role === "admin") && (
              <Link to="/submit" className="hover:text-white">
                Submit
              </Link>
            )}
            {user?.role === "admin" && (
              <>
                <Link to="/admin/submissions" className="hover:text-white">
                  Review
                </Link>
                <Link to="/admin/reports" className="hover:text-white">
                  Reports
                </Link>
              </>
            )}
            <button
              onClick={logout}
              className="bg-green-400 hover:bg-green-500 text-white text-sm font-semibold px-3 py-1 rounded-full"
            >
              Logout{user?.username ? ` (${user.username})` : ""}
            </button>
          </>
        ) : (
          <Link to="/login" className="hover:text-white">
            Login
          </Link>
        )}

        <Search />
        <ThemeToggle />
      </div>
    </div>
  );
}

export default Navigate;
