import React, { createContext, useContext, useMemo, useState } from "react";
import { apiClient, authStorage } from "../api/client";

// Holds the authenticated user and bearer token for the whole app.
// Presentation-only by design: every permission and publication decision
// is still enforced by the backend endpoints.

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(() => authStorage.getUser());
  const [token, setToken] = useState(() => authStorage.getToken());

  // Calls POST backend/login.php and persists the returned token/user.
  const login = async (username, email, password) => {
    const data = await apiClient.post("login.php", {
      user: username,
      email,
      password,
    });
    authStorage.save(data.token, data.user);
    setToken(data.token);
    setUser(data.user);
    return data;
  };

  const logout = () => {
    authStorage.clear();
    setToken(null);
    setUser(null);
  };

  const value = useMemo(
    () => ({ user, token, login, logout, isAuthenticated: Boolean(user && token) }),
    [user, token]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error("useAuth must be used inside <AuthProvider>");
  }
  return context;
}
