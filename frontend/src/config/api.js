const API_BASE_URL = "https://resourcehub.ethiodeploy.app";

export const API_ENDPOINTS = {
  login: `${API_BASE_URL}/login.php`,
  signup: `${API_BASE_URL}/signup.php`,
  profile: `${API_BASE_URL}/profile.php`,
  logout: `${API_BASE_URL}/logout.php`,
  books: `${API_BASE_URL}/pdf_files.php`,
  download: `${API_BASE_URL}/download.php`,
  handouts: `${API_BASE_URL}/download_handouts.php`,
  downloadHandout: `${API_BASE_URL}/download_handout.php`,
  adminOverview: `${API_BASE_URL}/admin_overview.php`,
  adminUsers: `${API_BASE_URL}/admin_users.php`,
  adminBooks: `${API_BASE_URL}/admin_books.php`,
  adminHandouts: `${API_BASE_URL}/admin_handouts.php`,
  adminCourses: `${API_BASE_URL}/admin_courses.php`,
  notifications: `${API_BASE_URL}/notifications.php`,
  notificationsUnreadCount: `${API_BASE_URL}/notifications_unread_count.php`,
  notificationsMarkRead: `${API_BASE_URL}/notifications_mark_read.php`,
  notificationsMarkAllRead: `${API_BASE_URL}/notifications_mark_all_read.php`,
};

export default API_BASE_URL;
