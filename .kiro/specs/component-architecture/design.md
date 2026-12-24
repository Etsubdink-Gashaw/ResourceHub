# Technical Design Document

## Context

ResourceHub runs today as a React frontend (`frontend/`, CRA dev server on port 3000) calling individual PHP scripts in `backend/` served by XAMPP Apache, backed by the MySQL `resourcehub` database (currently only `login`, `books_table`, `handouts_table`) with PDFs under `backend/Bookscollection/`. Working behavior that must be preserved: signup with `password_hash`, PDF path validation and streaming in `backend/pdf_paths.php`, and the existing frontend routes. Broken behavior being repaired rather than replaced: `login.php`'s always-success response, stale cross-project frontend URLs, the fourth/fifth-year handouts route mixup, and wildcard CORS.

The target is a modular monolith: one PHP deployment, one MySQL database, six backend components with strict ownership boundaries, React as presentation only. Components communicate through the eight internal interfaces (IAuthorization, ICourseLookup, IResourcePublishing, INotification, IUserStatistics, IResourceStatistics, IApprovalStatistics, IAcademicData). No separate servers or databases are introduced. _Requirements: 1.1, 1.3_

## Goals and Non-Goals

Goals:

- Reorganize the PHP backend into six cohesive component modules with thin HTTP endpoint adapters. _Requirements: 1.1, 1.2_
- Repair frontend/backend integration via one configurable API client. _Requirements: 2.1_
- Complete authentication, session tokens, and role-based authorization enforced server-side. _Requirements: 3.x, 4.x_
- Implement Academic Catalog, Resource Management consolidation, Notification, Approval Workflow, and Reporting with their interfaces. _Requirements: 5.x–10.x_
- Deliver OpenAPI documentation, a UML ball-and-socket component diagram, tests, Docker configuration, and refreshed docs. _Requirements: 11.x–15.x_

Non-Goals:

- In-browser PDF uploads with server-side file storage. Submission intake accepts metadata plus a PDF the operator places in a designated pending folder; application-based upload remains future work.
- Separate processes, queues, or per-component databases (no microservices).
- Email delivery for notifications (in-app notifications only).
- Changes to the existing visual design of pages beyond what dynamic data requires.

## Tech Decisions (Fourth Workflow — locked choices)

- **Component implementation style: namespaced PHP classes per component, loaded via one autoloader.** No Composer dependency is assumed available on the XAMPP machines. Each component lives in `backend/components/<name>/` with service classes that own its SQL; endpoints in `backend/api/` and the legacy root scripts become thin adapters over these services. _Requirements: 1.1, 1.4_
- **Session token: stateless signed bearer token (HS256 JWT-like), not PHP sessions.** The React dev origin (`localhost:3000`) and API origin (`localhost`) differ, so cookie sessions would force credentialed CORS with `Access-Control-Allow-Credentials`; a `Authorization: Bearer <token>` header avoids that entirely and needs no server-side session table. The token carries `uid`, `role`, `exp`; it is signed with a secret in `db_config.php` (never committed). Password hashing stays `password_hash`/`password_verify`. _Requirements: 3.1, 3.4, 4.1_
- **Report export format: Excel `.xlsx` built with PHP's `ZipArchive`** (present in XAMPP PHP) emitting a minimal valid worksheet, with a CSV fallback path if `ZipArchive` is unavailable. This satisfies the PDF-or-Excel requirement without vendoring PDF libraries. _Requirements: 10.5_
- **Backend tests: dependency-free PHP test harness** (`tests/php/run_tests.php`, assertions mirroring PHPUnit style) because PHPUnit cannot be assumed installable offline. **Integration tests: Node script** (`tests/integration/api.test.mjs`) hitting live endpoints, extending the existing `tests/smoke-check.mjs` suite. Frontend behavior is covered indirectly through integration tests plus CRA's test runner where practical. _Requirements: 13.1, 13.2, 13.4_
- **Schema management: versioned SQL scripts** in `db/schema.sql` (DDL) and `db/seed.sql` (catalog + sample rows), applied manually on XAMPP and automatically in Docker entrypoints. `backend/test_db.php` remains the quick connectivity check. _Requirements: 11.3, 14.2_
- **Frontend API base: `REACT_APP_API_BASE` environment variable** consumed by a single `src/api/client.js`; default targets the XAMPP URL `http://localhost/ResourceHub-1/backend`. All fetches route through this module. _Requirements: 2.1, 15.4_

## Architecture — Modular Monolith

### Component inventory and ownership

| Component | Owns (data and logic) | Provides | Requires |
|---|---|---|---|
| React Frontend | presentation, routing, client session state | — | REST endpoints of backend components |
| Identity & Access | `login` table; registration, credential verification, token issue/verification, permission decisions | IUserStatistics, IAuthorization | shared autoloader/config only |
| Academic Catalog | `departments`, `courses` tables; seed data of years/semesters/courses | ICourseLookup, IAcademicData | shared only |
| Resource Management | `books_table`, `handouts_table`, status/submitted_by/download_count columns, registration scanner, listing/search, PDF delivery via `pdf_paths.php` | IResourceStatistics, IResourcePublishing | ICourseLookup |
| Approval Workflow | `submissions`, `approval_decisions` tables; review state machine | IApprovalStatistics | IAuthorization, IResourcePublishing, INotification |
| Notification | `notifications` table; creation and read-state management | INotification | shared only |
| Reporting | no business tables of its own; aggregation and export | REST report endpoints | IUserStatistics, IResourceStatistics, IApprovalStatistics, IAcademicData |

A dependency rule check: Approval Workflow touches `submissions`/`approval_decisions` SQL only; it publishes through IResourcePublishing and notifies through INotification, never writing resource or notification rows itself. Reporting owns no tables and calls the four statistics/academic interfaces only. Resource Management reads course metadata through ICourseLookup, never joining catalog tables from its own queries. _Requirements: 1.2, 1.3, 10.1–10.4_

### Module layout

```
backend/
  components/
    common/            config.php, db.php (PDO factory), http.php (JSON I/O, CORS), autoload.php
    identity/          AuthService.php, PermissionService.php, TokenService.php
    catalog/           CatalogService.php, CourseLookup.php, AcademicData.php
    resources/         ResourceService.php, RegistrationScanner.php, PublishingService.php, ResourceStatistics.php
    approval/          SubmissionService.php, ApprovalService.php, ApprovalStatistics.php
    notification/      NotificationService.php
    reporting/         ReportService.php, Export/ExcelWriter.php, Export/CsvWriter.php
  api/                 catalog.php, resources.php, submissions.php, notifications.php, reports.php, auth.php (thin controllers)
  signup.php, login.php, books.php, handouts.php, pdf_files.php, download.php,
  download_handout.php, download_handouts.php, test_db.php   (retained as adapters)
  pdf_paths.php        (shared PDF delivery internals used by Resource Management)
db/                    schema.sql, seed.sql
docs/                  openapi.yaml, interfaces.md, architecture/component-diagram.pu, README.md
frontend/src/api/      client.js
frontend/src/auth/    AuthContext.jsx
frontend/src/pages/    admin pages (Submissions.jsx, Reports.jsx), Notifications.jsx, revised year pages
tests/php/             component unit tests + run_tests.php
tests/integration/     api.test.mjs
docker/               Dockerfile.app, Dockerfile.frontend
docker-compose.yml
```

Legacy URLs (`/ResourceHub-1/backend/download.php?file_name=...`, `pdf_files.php`, handout endpoints, login/signup) keep working because the root scripts remain, now delegating to component services. New surface lives under `backend/api/`. This preserves compatibility with any existing links while componentizing logic. _Requirements: 1.1, 1.4, 7.4_

## Internal Interface Contracts

Each interface is a PHP class implementing the operations below; consumers type-hint the interface class (e.g., `interface ICourseLookup` bound to `CatalogService`'s lookup implementation) so component coupling stops at the contract. Contracts are mirrored in prose in `docs/interfaces.md` and in `docs/openapi.yaml` for the REST surface. _Requirements: 11.1, 11.2_

- **IAuthorization (Identity & Access provides; Approval Workflow, Reporting consume).** `checkPermission(int $userId, string $permission): bool` — resolves role→permission map (`admin`: review submissions, view reports; `contributor`: submit resources; `student`: browse/download). Returns false for unknown users, inactive accounts, or unknown permissions; never throws. `TokenService.verify(string $token): ?array` returns the claims or null; `requireRole(string $permission)` emits HTTP 401/403 per section "Error handling". _Requirements: 4.1, 4.2, 9.5, 10.6_
- **ICourseLookup (Academic Catalog provides; Resource Management consumes).** `getCourseDetails(int $courseId): ?array` returning `{id, name, department_id, year, semester}` or null; `findCourseByName(int $year, string $name): ?array` used by the registration scanner to resolve folder-derived course names to canonical catalog rows. _Requirements: 5.3, 6.4_
- **IResourcePublishing (Resource Management provides; Approval Workflow consumes).** `publishApprovedResource(int $resourceId, string $type): bool` — validates the referenced record exists with status `approved`, flips its public availability (approved records are the only publicly listable/downloadable ones), and is idempotent. Returns false when the resource is missing or still pending. _Requirements: 7.2, 9.3_
- **INotification (Notification provides; Approval Workflow consumes, reusable by any component later).** `sendNotification(int $userId, string $message): int` returning the new notification id; message text is composed by the calling component (Notification owns delivery and read state only). _Requirements: 8.2, 9.3, 9.4_
- **IUserStatistics (Identity & Access provides; Reporting consumes).** `getUserStatistics(): array` — totals by role, active/inactive counts, signup counts by month. _Requirements: 10.1_
- **IResourceStatistics (Resource Management provides; Reporting consumes).** `getResourceStatistics(): array` — totals by type and status, per-year resource counts, top downloaded resources from `download_count`. _Requirements: 10.2_
- **IApprovalStatistics (Approval Workflow provides; Reporting consumes).** `getApprovalStatistics(): array` — counts of pending/approved/rejected submissions, decisions per admin, average time-to-decision. _Requirements: 10.3_
- **IAcademicData (Academic Catalog provides; Reporting consumes).** `getAcademicStructure(): array` — departments with years, semesters, course counts, used to label report breakdowns. _Requirements: 5.4, 10.4_

## Data Storage Design

### Relational schema (adds only what these requirements need)

```sql
-- db/schema.sql additions (existing tables kept; ALTERs applied idempotently)
ALTER TABLE login ADD UNIQUE KEY uq_username (username);            -- AC 4.4

CREATE TABLE departments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL UNIQUE
);

CREATE TABLE courses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  department_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  year TINYINT NOT NULL,               -- 1..5
  semester TINYINT NOT NULL,           -- 1..2
  UNIQUE KEY uq_course (department_id, year, semester, name),
  FOREIGN KEY (department_id) REFERENCES departments(id)
);

ALTER TABLE books_table
  ADD COLUMN status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  ADD COLUMN submitted_by INT NULL,
  ADD COLUMN download_count INT NOT NULL DEFAULT 0,
  ADD INDEX idx_status_year (status, year);

ALTER TABLE handouts_table
  ADD COLUMN status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  ADD COLUMN submitted_by INT NULL,
  ADD COLUMN download_count INT NOT NULL DEFAULT 0,
  ADD INDEX idx_status_year (status, year);

CREATE TABLE submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  resource_type ENUM('book','handout') NOT NULL,
  resource_id INT NOT NULL,             -- row in books_table/handouts_table, status 'pending'
  contributor_id INT NOT NULL,
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_open_submission (resource_type, resource_id)
);

CREATE TABLE approval_decisions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  submission_id INT NOT NULL,
  reviewer_id INT NOT NULL,
  decision ENUM('approved','rejected') NOT NULL,
  rejection_reason VARCHAR(500) NULL,
  decided_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (submission_id) REFERENCES submissions(id)
);

CREATE TABLE notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  message VARCHAR(500) NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_read (user_id, is_read)
);
```

Ownership mapping mirrors the component table above: Identity & Access is the only writer of `login`; Resource Management the only writer of the resource tables; Approval Workflow of `submissions`/`approval_decisions`; Notification of `notifications`. No foreign keys are added toward `login` to avoid cross-component schema coupling; user references are plain integers validated at the interface boundary (a deliberate trade-off: weaker referential strictness in exchange for table ownership boundaries). `file_size` columns change type to `DOUBLE` (fractional MB as produced by the existing scanner) via schema alteration. Seeding: `db/seed.sql` inserts the Software Engineering department plus years 2–5 semester course lists currently hardcoded in the year pages, keeping the exact display names used there as canonical `courses.name`. _Requirements: 5.1, 6.5, 7.1, 8.1, 9.1, 11.3, 15.3_

### File storage

PDFs remain under `backend/Bookscollection/` with the current two collections (`bigBooks`, `handouts`). A third directory `backend/Bookscollection/pending/` is introduced for PDFs staged for contributor submissions (manually placed today, the future upload target); the Approval Workflow references them by resource record, and Resource Management resolves and streams them through the unchanged `pdf_paths.php` containment checks. Downloads increment `download_count` after a successful stream begins. _Requirements: 6.4, 7.4, 10.2_

## REST API Surface (documented fully in docs/openapi.yaml)

| Method & path (under `backend/`) | Auth | Purpose | Traces |
|---|---|---|---|
| POST `login.php`, `signup.php` | none | credential issue/registration (repaired semantics) | 3.1–3.3, 4.3, 4.4, 15.2 |
| POST `api/auth.php` (action=me/logout semantics via token verify) | Bearer | token verification for client session bootstrap | 3.4, 3.5 |
| GET `api/catalog.php` | none | full academic structure JSON | 5.2, 5.5 |
| GET `api/resources.php?type=book|handout&year=&course_id=` | none | approved-resource listing/search (all matches, approved only) | 6.1–6.3 |
| GET `download.php?file_name=`, `download_handout.php?id=` | none | PDF delivery, now gated on status `approved`, counts downloads | 7.3, 7.4 |
| POST `pdf_files.php`, `download_handouts.php` | none | legacy adapters delegating to the listing/search service | 6.2 |
| POST `api/submissions.php` | Bearer, contributor | create pending resource record + submission from staged PDF metadata | 9.2 |
| GET `api/submissions.php?status=pending` | Bearer, admin | review queue with resource + contributor metadata | 9.6 |
| POST `api/submissions.php` (action=approve/reject, submission_id, rejection_reason) | Bearer, admin | decision; triggers publish + notification | 9.3–9.5 |
| GET `api/notifications.php`, POST (action=mark_read) | Bearer | list own notifications, mark read | 8.3, 8.4 |
| GET `api/reports.php?dataset=users|resources|approvals|academic` | Bearer, admin | JSON statistics via interfaces | 10.1–10.4, 10.6 |
| GET `api/reports.php?...&export=xlsx|csv` | Bearer, admin | downloadable workbook | 10.5 |
| GET `books.php`, `handouts.php` (CLI/browser registration) | none, operator-run | scanner adapters writing through Resource Management, registering rows as `approved` (trusted operator) with dedupe | 6.4, 7.1 |

Request/response convention: JSON bodies in, JSON `{ ... }` payloads out; successes return 200/201 and errors return `{ "error": "message" }` with appropriate status (400 validation, 401 missing/invalid token, 403 role denied, 404 absent resource, 409 duplicate, 500 internal with no SQL detail leaked). This unifies the existing mixed `{result}`/`{error}` shapes: auth endpoints keep a `result` field for frontend message display, all errors standardize on `error`. CORS headers are emitted centrally by `components/common/http.php` from a configured allowlist (`http://localhost:3000` in development). _Requirements: 15.1, 15.2, 11.1_

## Frontend Component Design

- `src/api/client.js` — single fetch wrapper reading `REACT_APP_API_BASE`; attaches `Authorization: Bearer <token>` when the auth context holds one; parses `{error}` uniformly. _Requirements: 2.1, 3.5_
- `src/auth/AuthContext.jsx` — React context persisting `{id, username, role}` plus token in `localStorage`; provides login/logout; guards admin/contributor UI affordances (display only; backend remains the enforcement point). _Requirements: 3.5, 15.4_
- Revised year pages: `BooksYearLayout.jsx` and a new shared `HandoutsYearLayout.jsx` fetch course lists from `api/catalog.php` per year and resource downloads via the client; per-year JSX files become thin wrappers passing `year`. Fixes the App.js import mixup and removes the dead `/logindestination` link. _Requirements: 2.3, 2.4, 5.5, 6.1_
- New pages: `Notifications.jsx` (list/mark read), `pages/admin/Submissions.jsx` (queue, approve/reject with reason prompt), `pages/admin/Reports.jsx` (statistics tables with export buttons). Routes added for authenticated/admin views; unauthenticated users see these as hidden links only. _Requirements: 8.3, 8.4, 9.6, 10.5_

## Testing Strategy

- **Unit (tests/php/):** `IdentityAuthTest` (hash round-trip, login verdicts incl. inactive account and missing-row path, permission matrix), `ResourcesPathTest` (pdf_paths validation and duplicate prevention), `NotificationTest` (delivery sets rows), `ReportingExportTest` (xlsx/csv bytes begin with expected signatures). These run against a disposable `resourcehub_test` database created from `db/schema.sql` by the harness bootstrap. _Requirements: 13.1_
- **Integration (tests/integration/api.test.mjs):** scripted HTTP sequence — signup → login (token) → catalog fetch → resources listing excludes pending → contributor submission → admin queue → approve → download succeeds and increments → reject path leaves resource undownloadable and notification delivered → report datasets and export download. Asserts status codes and payload shapes against `docs/openapi.yaml`. _Requirements: 13.2, 13.3_
- **Existing smoke check** keeps running unchanged as the first gate. _Requirements: 13.4_
- Manual verification steps per phase accompany each task in tasks.md so you can test incrementally on XAMPP.

## Docker Configuration

`docker-compose.yml` defines `db` (mysql:8, initialized by mounting `db/schema.sql` and `db/seed.sql` into the entrypoint directory), `frontend` (multi-stage node build producing static assets served by nginx with `REACT_APP_API_BASE` baked at build time), and `api` (php:8-apache with the backend mounted and Apache rewrites in place), with a shared network; `docker/Dockerfile.app` additionally serves the built frontend assets alongside the API so a single-origin deployment mode exists. Clean `docker compose up` yields a working site with schema and seed applied. _Requirements: 14.1, 14.2_

## Deployment and Documentation

XAMPP remains the primary local environment; Docker is additive. `docs/interfaces.md` records the eight contracts with signatures and error behavior; `docs/architecture/component-diagram.pu` holds the PlantUML ball-and-socket component diagram (each component exposing `()` provided-interface sockets and `--()` required-interface lollipops exactly per the provider/consumer table); `docs/openapi.yaml` is the machine-readable REST contract kept in lockstep with endpoint changes. `docs/README.md` is regenerated to describe the real architecture, schema, endpoints, and test commands, replacing the stale iteration notes. _Requirements: 11.1–11.3, 12.1, 12.2, 14.1, 15.3_
