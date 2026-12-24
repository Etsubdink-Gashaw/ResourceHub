# ResourceHub Internal Interface Contracts

The PHP backend is a modular monolith with six components. Components never
read or write another component's tables; they call the interfaces below.
Each interface is implemented by the listed class in
`backend/components/<component>/`. Operations marked **(extension)** were
added during implementation to keep table ownership intact; they belong to
the same provider component and are part of the same contract surface.

| Interface | Provider | Consumers | Operations |
|---|---|---|---|
| IAuthorization | Identity & Access | Approval Workflow, Reporting | checkPermission, requirePermission (extension), getUserSummary (extension) |
| ICourseLookup | Academic Catalog | Resource Management, Approval Workflow adapters | getCourseDetails, findCourseByName (extension) |
| IResourcePublishing | Resource Management | Approval Workflow | publishApprovedResource, createPendingResource (extension), getResourceSummary (extension) |
| INotification | Notification | Approval Workflow (reusable by any component) | sendNotification, getNotificationsForUser (extension), unreadCount (extension), markRead (extension) |
| IUserStatistics | Identity & Access | Reporting | getUserStatistics |
| IResourceStatistics | Resource Management | Reporting | getResourceStatistics (includes approved_by_course extension) |
| IApprovalStatistics | Approval Workflow | Reporting | getApprovalStatistics |
| IAcademicData | Academic Catalog | Reporting | getAcademicStructure |

## IAuthorization

Provider: `backend/components/identity/PermissionService.php`
(and `AuthService.php` for the user-summary extension).

- `checkPermission(int $userId, string $permission): bool` — loads the user's
  role and status from the `login` table and resolves the permission name.
  Permission map: `admin` → download, submit_resource, review_submissions,
  view_reports; `contributor` → download, submit_resource; `student` →
  download. Returns false for unknown users, inactive accounts, or unknown
  permission names. Never throws.
- `requirePermission(string $permission): int` **(extension)** — extracts the
  `Authorization: Bearer` header, verifies the token, checks the permission,
  and emits HTTP 401 (missing/invalid token) or 403 (permission denied)
  before returning the authenticated user id. This is the single guard used
  by every secured endpoint.
- `getUserSummary(int $userId): ?array` **(extension, AuthService)** — public
  account summary `{id, username, email, role, status}` without password
  material, or null for unknown users. Consumed by the Approval Workflow to
  render contributor names in the review queue.

## ICourseLookup

Provider: `backend/components/catalog/CourseLookup.php`.

- `getCourseDetails(int $courseId): ?array` — returns
  `{id, name, department_id, department, year, semester}` for a catalog
  course, or null when the id does not exist.
- `findCourseByName(int $year, string $name): ?array` **(extension)** —
  resolves a raw, scanner- or frontend-derived label (for example
  "DiscreteMaths", "FundamentalC", "OperatingSystem", "IPII", "Compiler
  Design") to that year's canonical course row, or null. Matching uses
  normalized equality, containment, similarity, initials, shared prefixes,
  and Roman-numeral suffixes ("IPII" → the "... 2" course), with a 0.5
  acceptance floor so probes against the wrong year resolve to null instead
  of an unrelated course.

## IResourcePublishing

Provider: `backend/components/resources/PublishingService.php`
(with `ResourceService.php` for the summary extension).

- `publishApprovedResource(int $resourceId, string $type): bool` — moves an
  existing resource record into public availability by setting
  `status = 'approved'`. Idempotent; returns false when the resource does
  not exist or the type is invalid. Books and handouts are the two accepted
  `type` values inside this one component.
- `createPendingResource(string $type, int $year, string $courseName,
  string $fileName, ?int $chapter, int $submittedBy): ?int`
  **(extension)** — registers contributor submission metadata as a `pending`
  row and returns the new resource id, or null for invalid input. The PDF
  itself is operator-staged under `backend/Bookscollection/pending/`; the
  operator moves it into the books/handouts collection for delivery.
- `getResourceSummary(string $type, int $id): ?array` **(extension,
  ResourceService)** — review-facing summary `{id, file_name, year,
  course_name, chapter, status, submitted_by}` without filesystem path
  exposure. Consumed by the Approval Workflow for queue rendering and for
  submission validation (existence, pending status, ownership).

## INotification

Provider: `backend/components/notification/NotificationService.php`.

- `sendNotification(int $userId, string $message): int` — records one
  notification for the recipient and returns its id. Message text longer
  than 500 characters is truncated; empty text becomes a placeholder.
  Composing the message is the calling component's job; this component owns
  delivery and read state only.
- `getNotificationsForUser(int $userId): array` **(extension)** — all of the
  user's notifications, newest first, shaped
  `{id, message, is_read, created_at}`.
- `unreadCount(int $userId): int` **(extension)** — unread notification count.
- `markRead(int $userId, int $notificationId): bool` **(extension)** — marks
  one notification read only when it belongs to the given user; returns
  false for other users or missing ids.

## IUserStatistics

Provider: `backend/components/identity/UserStatistics.php`.

- `getUserStatistics(): array` — `{total_users, by_role: [{role, count}],
  by_status: [{status, count}], signups_by_month: [{month, count}]}` covering
  the last twelve months of signups.

## IResourceStatistics

Provider: `backend/components/resources/ResourceStatistics.php`.

- `getResourceStatistics(): array` — per-type blocks
  `{total, approved, pending, rejected, downloads}` for books and handouts,
  `approved_by_year: [{year, books, handouts}]`, `approved_by_course`
  **(extension)** mapping catalog course names to approved resource counts
  across both types, and `top_downloads` (up to ten rows of type, file,
  course, year, and download count).

## IApprovalStatistics

Provider: `backend/components/approval/ApprovalStatistics.php`.

- `getApprovalStatistics(): array` —
  `{total_submissions, by_status: {pending, approved, rejected},
  decisions_by_reviewer: [{reviewer_id, reviewer, decision, count}],
  avg_seconds_to_decision}`.

## IAcademicData

Provider: `backend/components/catalog/AcademicData.php`.

- `getAcademicStructure(): array` — the full catalog structure
  `{department, years: [{year, semesters: [{semester, course_count,
  courses: [{id, name}]}]}]}`. Reporting additionally merges
  `approved_resources` counts from IResourceStatistics into each course when
  composing the academic dataset.

## Ownership boundary summary

- `login` — Identity & Access only.
- `departments`, `courses` — Academic Catalog only.
- `books_table`, `handouts_table` — Resource Management only.
- `submissions`, `approval_decisions` — Approval Workflow only.
- `notifications` — Notification only.
- Reporting owns no tables and aggregates exclusively through
  IUserStatistics, IResourceStatistics, IApprovalStatistics, and
  IAcademicData.
