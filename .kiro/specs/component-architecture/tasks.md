# Implementation Tasks

## Task 1: Shared backend foundation â€” component loader, common utilities, database layer

- [x] 1.1 Create `backend/components/common/` directory structure
- [x] 1.2 Create `backend/components/common/autoload.php` that maps class name prefixes (`Identity_`, `Catalog_`, `Resources_`, `Approval_`, `Notification_`, `Reporting_`) to their component directories using `spl_autoload_register`
- [x] 1.3 Create `backend/components/common/db.php` exposing `RH_DB::get(): PDO` returning a singleton PDO connection built from `db_config.php`; use `PDO::ERRMODE_EXCEPTION`
- [x] 1.4 Create `backend/components/common/http.php` with `RH_Http::cors()` (emit CORS headers from a configured allowlist; default `http://localhost:3000`), `RH_Http::json(array $payload, int $status = 200)`, `RH_Http::error(int $status, string $message)`, `RH_Http::requireMethod(string $method)`, and `RH_Http::preflight()`
- [x] 1.5 Create `backend/components/common/config.php` returning a merged array from `db_config.php` plus a `jwt_secret` key (read from env var `RH_JWT_SECRET` with a fallback development constant that is never committed)
- [x] 1.6 Verify: run `backend/test_db.php` through XAMPP to confirm PDO connection works and no existing functionality is broken

**Component:** shared infrastructure  
**Requirements:** 1.1, 11.3, 15.1, 15.3  
**Files created:** `backend/components/common/autoload.php`, `db.php`, `http.php`, `config.php`

---

## Task 2: Database schema v1 â€” versioned SQL scripts

- [x] 2.1 Create `db/schema.sql` containing the full DDL: exact `CREATE TABLE` statements for `login`, `books_table`, `handouts_table` matching the current live schema (from inspection), plus `ALTER TABLE login ADD UNIQUE KEY uq_username (username)` guarded by `IF NOT EXISTS`, plus `ALTER TABLE books_table ADD COLUMN status`, `submitted_by`, `download_count` (all guarded), plus `ALTER TABLE handouts_table` same, plus `CREATE TABLE IF NOT EXISTS departments`, `courses`, `submissions`, `approval_decisions`, `notifications`
- [x] 2.2 Create `db/seed.sql` inserting the Software Engineering department and seeding `courses` with the exact display names currently hardcoded in the year-pages components (year 2â€“5, semesters 1â€“2, with the course list from `BooksSecondYear.jsx`â€“`BooksFifthYear.jsx` and the handouts components)
- [x] 2.3 Apply `schema.sql` to the live `resourcehub` database on XAMPP via `mysql -u root resourcehub < db/schema.sql` and confirm zero errors; the existing `login`, `books_table`, `handouts_table` rows must survive
- [x] 2.4 Apply `db/seed.sql` and query `SELECT COUNT(*) FROM courses` to confirm catalog rows are inserted
- [x] 2.5 Add `db/` path to `.gitignore` exclusions for any future `db_config.php` copies but keep `schema.sql` and `seed.sql` tracked

**Component:** schema (shared), Academic Catalog seeding  
**Requirements:** 2.3 (schema), 4.4, 5.1, 6.5, 7.1, 8.1, 9.1, 11.3, 15.3  
**Files created:** `db/schema.sql`, `db/seed.sql`

---

## Task 3: Identity & Access component â€” authentication and authorization

- [x] 3.1 Create `backend/components/identity/TokenService.php` with `TokenService::issue(array $claims, int $ttl = 3600): string` (HS256-compatible base64url header.payload.signature using `hash_hmac('sha256', ...)`) and `TokenService::verify(string $token): ?array` (validate signature and `exp`; return claims or null)
- [x] 3.2 Create `backend/components/identity/PermissionService.php` implementing the `IAuthorization` contract: `checkPermission(int $userId, string $permission): bool` loading role and status from `login` and resolving against the permission map (`admin`: review_submissions, view_reports, download; `contributor`: submit_resource, download; `student`: download); `requirePermission(string $permission)` extracts the Bearer token, calls `TokenService::verify`, resolves the user, checks the permission, and calls `RH_Http::error(401/403)` on failure, returning the uid on success
- [x] 3.3 Create `backend/components/identity/AuthService.php` with `AuthService::login(string $username, string $email, string $password): array` implementing the correct login logic (look up by username; if not found return `['ok'=>false,'error'=>'Invalid username!']`; check email; check `password_verify`; check `status`; on success return `['ok'=>true,'token'=>...,'user'=>[id,username,email,role]]`) â€” fixing the current always-success bug in `login.php`
- [x] 3.4 Create `backend/components/identity/AuthService.php` method `AuthService::signup(string $username, string $email, string $password, string $confirmPassword): array` delegating to the existing insert logic from `signup.php`, enforcing `student` role, returning structured result
- [x] 3.5 Repair `backend/login.php`: replace its body with `require_once` of common autoloader and config, then delegate to `AuthService::login`; remove the unconditional success echo; keep the same JSON response shape for frontend compatibility (`{result, user:{id,username,email,role}}` on success, `{result}` on failure)
- [x] 3.6 Repair `backend/signup.php`: add `require_once` of common autoloader (keeping all existing validation and password_hash logic untouched; AuthService reuses it)
- [x] 3.7 Create `backend/components/identity/UserStatistics.php` implementing `IUserStatistics::getUserStatistics(): array` returning `{total_users, by_role:[{role,count}], by_status:[{status,count}], signups_by_month:[{month,count}]}`
- [x] 3.8 Test: use a REST client (curl or browser fetch) to POST to `login.php` with correct credentials â†’ expect token + user object; with wrong password â†’ expect error result; with inactive account (manually set status in DB) â†’ expect rejection

**Component:** Identity & Access  
**Requirements:** 3.1â€“3.4, 4.1â€“4.4, 10.1, 15.2  
**Files created:** `backend/components/identity/TokenService.php`, `PermissionService.php`, `AuthService.php`, `UserStatistics.php`  
**Files modified:** `backend/login.php`, `backend/signup.php`

---

## Task 4: Frontend API client and auth context

- [x] 4.1 Create `frontend/src/api/client.js` exporting `apiClient.get(path, params)`, `apiClient.post(path, body)` using `fetch`; reads `process.env.REACT_APP_API_BASE` (default `http://localhost/ResourceHub-1/backend`) for the base URL; attaches `Authorization: Bearer <token>` from localStorage when present; throws on `response.ok === false` using `{error}` from JSON body
- [x] 4.2 Create `frontend/.env` (gitignored) and `frontend/.env.example` (tracked) with `REACT_APP_API_BASE=http://localhost/ResourceHub-1/backend`
- [x] 4.3 Create `frontend/src/auth/AuthContext.jsx` with `AuthProvider` storing `{user, token}` in state (hydrated from localStorage), providing `login(credentials)` calling `apiClient.post('login.php', ...)`, storing the token and user, and `logout()` clearing both
- [x] 4.4 Wrap `<App>` in `<AuthProvider>` in `frontend/src/App.js`
- [x] 4.5 Repair `frontend/src/pages/Login.jsx`: replace hardcoded fetch URL with `apiClient.post`; on success store via `AuthContext.login` and `navigate('/')` instead of linking to `/logindestination`; display error messages correctly
- [x] 4.6 Repair `frontend/src/pages/Signup.jsx`: replace hardcoded fetch URL with `apiClient.post`
- [x] 4.7 Repair `frontend/src/App.js`: fix the `HandoutsFourthYear` import (currently imports from `HandoutsFifthYear.jsx`); also import and route `HandoutsFirstYear` if it exists or note it as future work
- [x] 4.8 Test: `npm start` in `frontend/`; sign up a new user â†’ confirm success message; log in â†’ confirm user object appears in React DevTools AuthContext; login with wrong password â†’ confirm error shown

**Component:** React Frontend  
**Requirements:** 2.1, 2.2, 2.4, 3.5, 4.7  
**Files created:** `frontend/src/api/client.js`, `frontend/src/auth/AuthContext.jsx`, `frontend/.env.example`  
**Files modified:** `frontend/src/App.js`, `frontend/src/pages/Login.jsx`, `frontend/src/pages/Signup.jsx`

---

## Task 5: Academic Catalog component and catalog endpoint

- [x] 5.1 Create `backend/components/catalog/CatalogService.php` with `CatalogService::getFullStructure(): array` querying `departments` â†’ `courses` and returning `[{department, years:[{year, semesters:[{semester, courses:[{id,name}]}]}]}]`; and `CatalogService::getCoursesByYear(int $year): array`
- [x] 5.2 Create `backend/components/catalog/CourseLookup.php` implementing `ICourseLookup`: `getCourseDetails(int $courseId): ?array` and `findCourseByName(int $year, string $name): ?array` (fuzzy match to handle scanner-derived names like "DiscreteMaths" resolving to the canonical "Discrete Mathematics")
- [x] 5.3 Create `backend/components/catalog/AcademicData.php` implementing `IAcademicData::getAcademicStructure(): array` delegating to `CatalogService::getFullStructure()` for Reporting to consume
- [x] 5.4 Create `backend/api/catalog.php` as a thin controller: requires common autoloader, calls `RH_Http::cors()` and `RH_Http::preflight()`, then returns `CatalogService::getFullStructure()` as JSON (GET only, no auth required); no business logic in this file
- [x] 5.5 Test: GET `http://localhost/ResourceHub-1/backend/api/catalog.php` â†’ expect JSON with the seeded departments and courses; confirm year-2 first semester shows "Discrete Mathematics" (or equivalent from seed)

**Component:** Academic Catalog  
**Requirements:** 5.1â€“5.4, 11.2  
**Files created:** `backend/components/catalog/CatalogService.php`, `CourseLookup.php`, `AcademicData.php`, `backend/api/catalog.php`

---

## Task 6: Resource Management consolidation and listing endpoint

- [x] 6.1 Create `backend/components/resources/ResourceService.php` with:
  - `ResourceService::listResources(string $type, int $year = null, int $courseId = null): array` â€” queries the appropriate table filtering on `status = 'approved'` plus optional year/course; returns id, file_name, course_name, year, chapter (handouts), file_size, download_count
  - `ResourceService::findByCourse(string $type, string $courseName, int $chapter = null): array` â€” multi-row search replacing the `LIMIT 1` pattern
  - `ResourceService::incrementDownload(string $type, int $id): void`
- [x] 6.2 Create `backend/components/resources/RegistrationScanner.php` with `RegistrationScanner::scan(string $type): void` extracting the shared scanning + deduplication logic from `books.php` and `handouts.php`; uses `CourseLookup::findCourseByName()` to resolve course metadata; sets `status = 'approved'` on operator-registered records (trusted path), leaving `submitted_by = NULL`
- [x] 6.3 Create `backend/components/resources/PublishingService.php` implementing `IResourcePublishing::publishApprovedResource(int $resourceId, string $type): bool` â€” sets `status = 'approved'` on the matching row; idempotent; returns false for missing resource
- [x] 6.4 Create `backend/components/resources/ResourceStatistics.php` implementing `IResourceStatistics::getResourceStatistics(): array` returning `{total_books, total_handouts, by_status:[...], by_year:[...], top_downloads:[...]}`
- [x] 6.5 Create `backend/api/resources.php` controller: GET with `type`, optional `year`, optional `course_id` or `course_name` params â†’ delegates to `ResourceService`; unauthenticated allowed; returns JSON array
- [x] 6.6 Repair `backend/books.php`: replace duplicated scanner body with `require_once` autoloader and `RegistrationScanner::scan('book')`
- [x] 6.7 Repair `backend/handouts.php`: same, `RegistrationScanner::scan('handout')`
- [x] 6.8 Repair `backend/pdf_files.php`: replace `LIMIT 1` search with `ResourceService::findByCourse('book', $course_name)` returning the first result for download URL generation (preserving response shape)
- [x] 6.9 Repair `backend/download_handouts.php`: same delegation to `ResourceService`; add status gate
- [x] 6.10 Repair `backend/download.php`: after resolving path, add status check via `ResourceService`; refuse with 404 if status â‰  `approved`
- [x] 6.11 Repair `backend/download_handout.php`: same status gate; call `ResourceService::incrementDownload` after a successful `readfile` start
- [x] 6.12 Test: GET `api/resources.php?type=book&year=2` â†’ expect empty array (books_table still empty); manually run `books.php` via browser with PDFs in place or insert a test row with `status='approved'` â†’ re-query â†’ expect it in listing; test a `status='pending'` row is excluded

**Component:** Resource Management  
**Requirements:** 1.4, 6.1â€“6.5, 7.1â€“7.4  
**Files created:** `backend/components/resources/ResourceService.php`, `RegistrationScanner.php`, `PublishingService.php`, `ResourceStatistics.php`, `backend/api/resources.php`  
**Files modified:** `backend/books.php`, `backend/handouts.php`, `backend/pdf_files.php`, `backend/download.php`, `backend/download_handout.php`, `backend/download_handouts.php`

---

## Task 7: Notification component

- [x] 7.1 Create `backend/components/notification/NotificationService.php` implementing `INotification`: `sendNotification(int $userId, string $message): int` (insert row, return new id); `getNotificationsForUser(int $userId): array` (all rows, newest first); `markRead(int $userId, int $notificationId): bool` (update only own row; return false if not owner)
- [x] 7.2 Create `backend/api/notifications.php` controller:
  - GET with Bearer token â†’ `PermissionService::requirePermission('download')` (any authenticated user), return `NotificationService::getNotificationsForUser($uid)`
  - POST `{action:'mark_read', notification_id:N}` â†’ `NotificationService::markRead($uid, $id)`
- [x] 7.3 Test: send a test notification by directly calling `NotificationService::sendNotification(1, 'test')` from a temporary script; GET `api/notifications.php` with Bearer token â†’ confirm it appears; POST mark_read â†’ confirm `is_read` flips; confirm another user's id cannot mark read (returns false)

**Component:** Notification  
**Requirements:** 8.1â€“8.4  
**Files created:** `backend/components/notification/NotificationService.php`, `backend/api/notifications.php`

---

## Task 8: Approval Workflow component

- [x] 8.1 Create `backend/components/approval/SubmissionService.php` with `SubmissionService::createSubmission(int $contributorId, string $type, int $resourceId): int` â€” verifies resource exists with status `pending`, inserts `submissions` row, returns new submission id; rejects with an exception if an open submission already exists for that resource (unique key)
- [x] 8.2 Create `backend/components/approval/ApprovalService.php` with:
  - `ApprovalService::getPendingQueue(): array` â€” joins `submissions`, `books_table`/`handouts_table`, and `login` to return each pending submission with resource metadata and contributor name
  - `ApprovalService::decide(int $submissionId, int $reviewerId, string $decision, string $rejectionReason = ''): void` â€” calls `IAuthorization::checkPermission($reviewerId, 'review_submissions')`; inserts `approval_decisions` row; on `approved` calls `IResourcePublishing::publishApprovedResource` and `INotification::sendNotification($contributorId, 'Your submission was approved')`; on `rejected` calls `INotification::sendNotification($contributorId, "Your submission was rejected: $rejectionReason")`
- [x] 8.3 Create `backend/components/approval/ApprovalStatistics.php` implementing `IApprovalStatistics::getApprovalStatistics(): array` with counts by decision state and reviewer, plus average time-to-decision
- [x] 8.4 Create `backend/api/submissions.php` controller:
  - POST `{resource_type, resource_id}` with Bearer, requires `submit_resource` permission â†’ `SubmissionService::createSubmission`; return 201 `{submission_id}`
  - GET `?status=pending` with Bearer, requires `review_submissions` â†’ `ApprovalService::getPendingQueue`
  - POST `{action:'decide', submission_id, decision, rejection_reason?}` with Bearer, requires `review_submissions` â†’ `ApprovalService::decide`; return 200
- [x] 8.5 Test: log in as contributor â†’ POST a submission for a manually inserted pending resource â†’ GET queue as admin â†’ approve â†’ verify resource `status` flipped to `approved` in DB â†’ verify notification row in `notifications` â†’ verify download now succeeds; run the reject path and confirm resource stays pending and notification contains rejection reason

**Component:** Approval Workflow  
**Requirements:** 9.1â€“9.6  
**Files created:** `backend/components/approval/SubmissionService.php`, `ApprovalService.php`, `ApprovalStatistics.php`, `backend/api/submissions.php`

---

## Task 9: Reporting component

- [x] 9.1 Create `backend/components/reporting/ReportService.php` with four methods each delegating strictly to its interface:
  - `userReport(): array` â†’ `UserStatistics::getUserStatistics()`
  - `resourceReport(): array` â†’ `ResourceStatistics::getResourceStatistics()`
  - `approvalReport(): array` â†’ `ApprovalStatistics::getApprovalStatistics()`
  - `academicReport(): array` â†’ `AcademicData::getAcademicStructure()` with per-course resource counts merged in from `resourceReport()`
- [x] 9.2 Create `backend/components/reporting/Export/ExcelWriter.php` accepting an array of `{sheet_name, headers:[], rows:[[]]}` datasets; produces a minimal valid `.xlsx` via `ZipArchive` and inline XML templates; falls back to CSV if `ZipArchive` is unavailable; returns binary content and the appropriate MIME type
- [x] 9.3 Create `backend/components/reporting/Export/CsvWriter.php` accepting same input, producing CSV bytes for a single sheet (first sheet if multiple)
- [x] 9.4 Create `backend/api/reports.php` controller: GET with Bearer requires `view_reports`; param `dataset` = `users|resources|approvals|academic` selects the report method; param `export=xlsx|csv` triggers download headers and Excel/CSV writer; without export, returns JSON; rejects unauthorized with 403
- [x] 9.5 Test: GET `api/reports.php?dataset=users` as admin token â†’ confirm JSON structure matches `IUserStatistics` contract; GET same with `&export=xlsx` â†’ confirm browser downloads a `.xlsx` file; test without admin token â†’ expect 403

**Component:** Reporting  
**Requirements:** 10.1â€“10.6  
**Files created:** `backend/components/reporting/ReportService.php`, `Export/ExcelWriter.php`, `Export/CsvWriter.php`, `backend/api/reports.php`

---

## Task 10: Frontend catalog integration and dynamic year pages

- [x] 10.1 Create `frontend/src/api/catalog.js` with `fetchCatalog()` calling `apiClient.get('api/catalog.php')` and `fetchCoursesByYear(year)` filtering the result
- [x] 10.2 Refactor `frontend/src/component/Books/BooksYearLayout.jsx`: replace hardcoded course arrays with a `useEffect` calling `fetchCoursesByYear(year)` and storing in state; show a loading state while fetching; render course cards from API data; replace the hardcoded `download.php` URL in `handleDownload` with `apiClient.post('pdf_files.php', {course_name})`
- [x] 10.3 Create `frontend/src/component/Handouts/HandoutsYearLayout.jsx` on the same pattern as `BooksYearLayout`, fetching courses and downloading via `download_handouts.php`; update `HandoutsSecondYear`â€“`HandoutsFifthYear` to use it, passing `year` prop
- [x] 10.4 Repair `frontend/src/App.js` HandoutsFourthYear import: change to `import HandoutsFourthYear from "./component/Handouts/HandoutsFourthYear"` (not FifthYear)
- [x] 10.5 Test: start the dev server; navigate to `/BooksSecondYear` â†’ confirm course cards load from API (not hardcoded); open Network tab â†’ confirm call to `api/catalog.php`; navigate to `/HandoutsFourthYear` â†’ confirm fourth-year courses shown, not fifth-year

**Component:** React Frontend (consuming Academic Catalog)  
**Requirements:** 2.3, 5.5, 6.1  
**Files modified:** `frontend/src/component/Books/BooksYearLayout.jsx`, `frontend/src/App.js`  
**Files created:** `frontend/src/api/catalog.js`, `frontend/src/component/Handouts/HandoutsYearLayout.jsx`

---

## Task 11: Notifications and admin pages (Frontend)

- [x] 11.1 Create `frontend/src/pages/Notifications.jsx`: fetches `api/notifications.php` with auth token; lists notifications; button per notification calls mark_read; show unread count in nav badge
- [x] 11.2 Add a notification badge to `frontend/src/component/Nav.jsx` for authenticated users
- [x] 11.3 Create `frontend/src/pages/admin/Submissions.jsx`: fetches `api/submissions.php?status=pending` (admin only); renders each submission with Approve and Reject buttons; Reject shows an inline text input for rejection reason before submitting; calls `api/submissions.php` POST with the decision
- [x] 11.4 Create `frontend/src/pages/admin/Reports.jsx`: four tabs (Users, Resources, Approvals, Academic); each loads the corresponding `api/reports.php?dataset=...` JSON; renders simple tables; Export button for each calls `?...&export=xlsx` and triggers a download via `window.location`
- [x] 11.5 Add routes to `frontend/src/App.js`: `/notifications` (authenticated), `/admin/submissions` and `/admin/reports` (admin role check; show 403 message if wrong role)
- [x] 11.6 Test: log in as admin; navigate to `/admin/submissions`; approve a pending submission from task 8; switch to contributor login; check `/notifications` for the approval message; go to `/admin/reports`; click export for Resources and confirm `.xlsx` downloads

**Component:** React Frontend (consuming Notification, Approval, Reporting)  
**Requirements:** 8.3, 8.4, 9.6, 10.5  
**Files created:** `frontend/src/pages/Notifications.jsx`, `frontend/src/pages/admin/Submissions.jsx`, `frontend/src/pages/admin/Reports.jsx`  
**Files modified:** `frontend/src/App.js`, `frontend/src/component/Nav.jsx`

---

## Task 12: Automated tests

- [x] 12.1 Create `tests/php/run_tests.php` bootstrap: requires common autoloader, creates a fresh `resourcehub_test` MySQL database from `db/schema.sql`, inserts minimum rows needed per test, provides `assert_equal`, `assert_true`, `assert_false`, `describe`, `it` helpers, and runs all test files in `tests/php/`
- [x] 12.2 Create `tests/php/IdentityAuthTest.php`:
  - password hash round-trip (hash then verify = true; wrong password = false)
  - `AuthService::login` correct credentials â†’ token + user; wrong password â†’ error; inactive status â†’ error; missing username â†’ error without undefined variable
  - `PermissionService::checkPermission` for all three roles and all three permission strings
- [x] 12.3 Create `tests/php/ResourcesPathTest.php`: `rh_validate_pdf_name` with valid, path-traversal, null-byte, and too-long inputs; `RegistrationScanner` duplicate prevention (insert same filename twice â†’ second is skipped)
- [x] 12.4 Create `tests/php/NotificationTest.php`: `sendNotification` inserts a row; `getNotificationsForUser` returns it; `markRead` by owner changes `is_read`; `markRead` by non-owner returns false
- [x] 12.5 Create `tests/php/ReportingExportTest.php`: instantiate `ExcelWriter` with a minimal dataset; call produce; assert returned bytes start with `PK` (zip signature) or CSV fallback string; `CsvWriter` returns comma-separated first line matching headers
- [x] 12.6 Create `tests/integration/api.test.mjs` as a Node ESM script: full HTTP sequence (signup â†’ login â†’ catalog â†’ list resources (empty, all filtered as pending) â†’ contributor submit â†’ admin approve â†’ list resources (now one item) â†’ download â†’ 404 on pending resource â†’ notifications check â†’ report JSON â†’ report xlsx download). Use `fetch` (Node 18+), `assert/strict`, and report pass/fail to stdout
- [x] 12.7 Confirm `tests/smoke-check.mjs` still passes unchanged after all file additions
- [x] 12.8 Add a `test` script to the top-level `package.json` (or create one) that runs `node tests/smoke-check.mjs` and `node tests/integration/api.test.mjs` sequentially; add a `test:php` script: `php tests/php/run_tests.php`

**Component:** Tests (all components)  
**Requirements:** 13.1â€“13.4  
**Files created:** `tests/php/run_tests.php`, `IdentityAuthTest.php`, `ResourcesPathTest.php`, `NotificationTest.php`, `ReportingExportTest.php`, `tests/integration/api.test.mjs`  
**Files modified:** root `package.json` or created if absent

---

## Task 13: OpenAPI documentation and interface contract document

- [x] 13.1 Create `docs/openapi.yaml` as an OpenAPI 3.0 document: `info` section (title, version, description); `servers` with XAMPP dev URL and Docker URL; `paths` for every endpoint defined in design tasks 3â€“9 (`login.php`, `signup.php`, `api/auth.php`, `api/catalog.php`, `api/resources.php`, `api/submissions.php`, `api/notifications.php`, `api/reports.php`, `download.php`, `download_handout.php`); each path includes request/response schemas and all error codes; `securitySchemes` defining `BearerAuth`
- [x] 13.2 Create `docs/interfaces.md` with one H2 section per interface (IAuthorization, ICourseLookup, IResourcePublishing, INotification, IUserStatistics, IResourceStatistics, IApprovalStatistics, IAcademicData); each section states: provider component, consuming components, PHP class and method signature, parameter types, return type, error/false conditions; cross-reference to the implementing PHP class filename
- [x] 13.3 Regenerate `docs/README.md` to describe the real project: architecture overview, directory layout, database schema (linking to `db/schema.sql`), running locally on XAMPP, running tests, running with Docker, linking to `docs/openapi.yaml` and `docs/interfaces.md`
- [x] 13.4 Validate `docs/openapi.yaml` using `npx @redocly/cli lint docs/openapi.yaml` and fix any reported errors

**Component:** Documentation  
**Requirements:** 11.1, 11.2, 11.3, 15.3  
**Files created:** `docs/openapi.yaml`, `docs/interfaces.md`  
**Files modified:** `docs/README.md`

---

## Task 14: UML component diagram

- [x] 14.1 Create `docs/architecture/component-diagram.pu` as a PlantUML source file using `@startuml ... @enduml` with `component` and `interface` declarations; show the ResourceHub Frontend, six PHP Backend Components, and MySQL database as `[ComponentName]` blocks; for each of the eight interfaces draw a provided-interface lollipop `()` on the provider component and a required-interface socket `--()` on each consumer component; use short labels matching the interface names in the design; add an arrow from the Frontend block to each REST endpoint surface; add a database icon or component for MySQL with arrows from the components that own tables
- [x] 14.2 Add a note block in the diagram footer listing the architectural rules (1â€“10 from the spec) as a legend reference
- [x] 14.3 Render the diagram to `docs/architecture/component-diagram.png` by running `java -jar plantuml.jar docs/architecture/component-diagram.pu` if PlantUML is available locally, or note the render command in `docs/README.md` for the reviewer
- [x] 14.4 Verify the diagram visually: each of the eight interfaces must appear exactly once as a provided socket on its provider and once or more as a required ball on its consumers per the provider/consumer table in `design.md`

**Component:** Documentation  
**Requirements:** 12.1, 12.2  
**Files created:** `docs/architecture/component-diagram.pu`, `docs/architecture/component-diagram.png` (if renderable)

---

## Task 15: Docker deployment configuration

- [x] 15.1 Create `docker/Dockerfile.app` based on `php:8.2-apache`: copy `backend/` to `/var/www/html/`; enable `mod_rewrite`; install `pdo_mysql` extension; create an `apache2.conf` or `.htaccess` enabling CORS from the frontend container origin; entrypoint waits for MySQL readiness via a simple TCP check then initializes schema
- [x] 15.2 Create `docker/Dockerfile.frontend` using multi-stage build: `node:20` stage runs `npm ci && npm run build` with `REACT_APP_API_BASE=http://localhost/backend` (single-origin); `nginx:alpine` stage serves the `build/` directory; include an `nginx.conf` proxying `/backend/` to the api service
- [x] 15.3 Create `docker-compose.yml` at repo root with services: `db` (image `mysql:8.0`, environment for root password and database name, volume mount of `db/schema.sql` and `db/seed.sql` to `/docker-entrypoint-initdb.d/`), `api` (built from `docker/Dockerfile.app`, depends on `db`, environment for `RH_JWT_SECRET`), `frontend` (built from `docker/Dockerfile.frontend`, depends on `api`, published port 80); shared network `rh_net`
- [x] 15.4 Add a `.dockerignore` at repo root excluding `frontend/node_modules`, `frontend/build`, `backend/Bookscollection/bigBooks/**/*.pdf`, `backend/Bookscollection/handouts/**/*.pdf`, `backend/db_config.php`
- [x] 15.5 Test: run `docker compose up --build` from a clean environment; visit `http://localhost/`; confirm the frontend loads, signup works, catalog endpoint responds, and the smoke-check passes when run from inside the `api` container: `docker exec <api> php /var/www/html/../tests/smoke-check.mjs` (or equivalent)

**Component:** Infrastructure / Docker  
**Requirements:** 14.1, 14.2  
**Files created:** `docker/Dockerfile.app`, `docker/Dockerfile.frontend`, `docker-compose.yml`, `.dockerignore`

---

## Task 16: Security hardening and final CORS fix

- [x] 16.1 Update `backend/components/common/http.php` `cors()` method: read the allowed origins list from `config.php` (default `['http://localhost:3000','http://localhost']`); emit `Access-Control-Allow-Origin` only for origins present in the list; for preflight, also set `Access-Control-Allow-Methods`, `Access-Control-Allow-Headers: Content-Type, Authorization`, and `Access-Control-Max-Age`
- [x] 16.2 Remove the `header("Access-Control-Allow-Origin: *")` lines from `login.php`, `signup.php`, `download.php`, `download_handout.php`, `download_handouts.php`, `pdf_files.php` (they now call `RH_Http::cors()` from the common layer)
- [x] 16.3 Verify `db_config.php` is listed in `.gitignore` and that `db_config.example.php` is tracked; confirm no credentials exist in any tracked file by running `git grep -i password -- '*.php' ':!db_config.example.php'`
- [x] 16.4 Confirm `PermissionService::requirePermission` on a request without an `Authorization` header returns HTTP 401 (not 500 or a PHP warning)
- [x] 16.5 Test the full CORS behavior: from `http://localhost:3000` (React dev server) fetch `api/catalog.php` â†’ confirm response arrives without CORS error in browser console; from an unlisted origin â†’ confirm the browser blocks the response

**Component:** shared infrastructure / Identity & Access  
**Requirements:** 15.1, 15.3, 15.4  
**Files modified:** `backend/components/common/http.php`, `backend/login.php`, `backend/signup.php`, `backend/download.php`, `backend/download_handout.php`, `backend/download_handouts.php`, `backend/pdf_files.php`
