// Single API entry point for the whole frontend.
//
// Every backend call goes through this module so the backend base URL is
// configured in exactly one place (REACT_APP_API_BASE in frontend/.env)
// instead of being hardcoded per component, as it was previously.

export const API_BASE =
  process.env.REACT_APP_API_BASE || "http://localhost/ResourceHub-1/backend";

const TOKEN_KEY = "rh_token";
const USER_KEY = "rh_user";

export const authStorage = {
  getToken() {
    try {
      return window.localStorage.getItem(TOKEN_KEY);
    } catch {
      return null;
    }
  },
  getUser() {
    try {
      const raw = window.localStorage.getItem(USER_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  },
  save(token, user) {
    try {
      window.localStorage.setItem(TOKEN_KEY, token);
      window.localStorage.setItem(USER_KEY, JSON.stringify(user));
    } catch {
      // Storage unavailable (private mode); session stays in memory only.
    }
  },
  clear() {
    try {
      window.localStorage.removeItem(TOKEN_KEY);
      window.localStorage.removeItem(USER_KEY);
    } catch {
      // Ignore.
    }
  },
};

function buildUrl(path, params) {
  const cleanPath = String(path).replace(/^\/+/, "");
  let url = `${API_BASE}/${cleanPath}`;
  if (params && Object.keys(params).length > 0) {
    const query = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== "") {
        query.append(key, value);
      }
    });
    const qs = query.toString();
    if (qs) url += `?${qs}`;
  }
  return url;
}

function authHeaders() {
  const token = authStorage.getToken();
  return token ? { Authorization: `Bearer ${token}` } : {};
}

async function parseResponse(response) {
  let data = null;
  try {
    data = await response.json();
  } catch {
    data = null;
  }
  if (!response.ok) {
    const message =
      (data && (data.error || data.result)) || `Request failed (${response.status})`;
    throw new Error(message);
  }
  return data;
}

export const apiClient = {
  async get(path, params) {
    const response = await fetch(buildUrl(path, params), {
      method: "GET",
      headers: { Accept: "application/json", ...authHeaders() },
    });
    return parseResponse(response);
  },

  async post(path, body) {
    const response = await fetch(buildUrl(path), {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        ...authHeaders(),
      },
      body: JSON.stringify(body || {}),
    });
    return parseResponse(response);
  },
};
