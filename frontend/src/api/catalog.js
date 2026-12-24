import { apiClient } from "./client";

// Academic Catalog access for the year pages. Course lists come from the
// backend catalog endpoint instead of hardcoded arrays per component.

export async function fetchCatalog() {
  return apiClient.get("api/catalog.php");
}

/**
 * Semester blocks for one year:
 * [{ semester, course_count, courses: [{id, name}] }]
 */
export async function fetchCoursesByYear(year) {
  const data = await apiClient.get("api/catalog.php", { year });
  return Array.isArray(data.semesters) ? data.semesters : [];
}
