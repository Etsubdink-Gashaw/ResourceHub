# ResourceHub Documentation

**SE-RESOURCE (University Handout and Resource Management)** is a web platform for Software Engineering students to browse, download, submit, and review course books, lecture handouts, and study materials organized by academic year and semester.

## Architecture

ResourceHub is a **component-based modular monolith**. One PHP deployment, one MySQL database, and a React presentation component. The backend contains six logical components that communicate only through documented interfaces — never by reading each other's tables:

| Component | Owns | Provides (interfaces) |
|---|---|---|
| Identity & Access | users, authentication, roles, permissions (`login`) | IAuthorization, IUserStatistics |
| Academic Catalog | departments, years, semesters, courses (`departments`, `courses`) | ICourseLookup, IAcademicData |
| Resource Management | resource records for books and handouts, registration, listing, PDF delivery (`books_table`, `handouts_table`, `Bookscollection/`) | IResourcePublishing, IResourceStatistics |
| Approval Workflow | submissions and decisions (`submissions`, `approval_decisions`) | IApprovalStatistics; consumes IAuthorization, IResourcePublishing, INotification |
| Notification | user notifications (`notifications`) | INotification |
| Reporting | no business tables; aggregates through the statistics interfaces | REST report endpoints and exports |

The React frontend in `frontend/` is presentation-only: it calls the REST endpoints below and displays results, while every authentication, permission, and publication decision is enforced server-side. Interface contracts are specified in [interfaces.md](interfaces.md), the REST surface in [openapi.yaml](openapi.yaml), and the component diagram in [architecture/component-diagram.pu](architecture/component-diagram.pu) (ball-and-socket notation).

## Directory layout

```
backend/
  components/            # six component modules + shared common layer
    common/              # autoloader, config, PDO factory, HTTP helpers
    identity/ catalog/ resources/ approval/ notification/ reporting/
  api/                   # thin REST controllers for new endpoints
  signup.php login.php  # legacy auth adapters (kept for compatibility)
  pdf_files.php download.php download_handouts.php download_handouts.php
  books.php handouts.php # operator-run registration scripts
  pdf_paths.php         # PDF path validation and delivery internals
  Bookscollection/       # PDF storage (bigBooks/, handouts/, pending/)
db/
  schema.sql seed.sql fixtures.sql
docs/
frontend/
  src/api/ src/auth/     # shared API client and auth context
  src/pages/ src/component/
tests/
  php/                   # unit tests + dependency-free harness
  integration/           # full-stack HTTP test script
  smoke-check.mjs        # file-existence gate (kept)
```

## REST endpoints (summary)

Full request/response schemas: [openapi.yaml](openapi.yaml).

| Method and path (under `backend/`) | Auth | Purpose |
|---|---|---|
| POST `signup.php`, `login.php` | none | register; authenticate and receive a bearer token |
| GET `api/auth.php` | bearer | verify token, return current user |
| GET `api/catalog.php[?year=N]` | none | academic structure (departments, years, semesters, courses) |
| GET `api/resources.php?type=book|handout&year=&course_id=&course_name=` | none | list approved resources |
| POST `pdf_files.php`, `download_handouts.php` | none | legacy search endpoints returning download URLs |
| GET `download.php?file_name=`, `download_handout.php?id=` | none | stream approved PDFs; counts downloads |
| GET `api/submissions.php?status=pending` | admin | review queue |
| POST `api/submissions.php` | contributor / admin | open a submission (metadata or staged resource id) or record a decision |
| GET / POST `api/notifications.php` | any authenticated user | list own notifications; mark read |
| GET `api/reports.php?dataset=users|resources|approvals|academic[&export=xlsx|csv]` | admin | JSON statistics or downloadable exports |

Operator scripts (browser or CLI, not REST): `books.php` and `handouts.php`
scan `backend/Bookscollection/{bigBooks,handouts}` and register PDFs as
approved resources, resolving course names through the Academic Catalog.

## Local setup (XAMPP)

1. Copy `backend/db_config.example.php` to `backend/db_config.php` and adjust credentials (`dbname` is `resourcehub`).
2. Apply the versioned schema, catalog seed, and local fixtures:
   ```powershell
   & C:\xampp\mysql\bin\mysql.exe -u root --skip-password < db\schema.sql   # or pipe the file contents
   # repeat for db\seed.sql and db\fixtures.sql against the resourcehub database
   ```
3. Start Apache and MySQL; the API is served at
   `http://localhost/ResourceHub-1/backend`.
4. Frontend: create `frontend/.env` from `frontend/.env.example`
   (`REACT_APP_API_BASE`), then `npm install` and `npm start` inside
   `frontend/`.
5. Production builds: `$env:DISABLE_ESLINT_PLUGIN='true'; npm run build`.
   The CRA eslint plugin is bypassed because this toolchain rejects the
   `react-app/jest` environment key.

Fixture accounts (local development only): `admin_test1` / `AdminPass123`,
`contrib_test1` / `ContribPass123`, and any student created through
`signup.php`.

## Registration and submission flow

- Operator path: place PDFs under `backend/Bookscollection/{bigBooks,handouts}`
  and run `books.php` / `handouts.php`; scanned files register directly as
  approved (trusted operator), with duplicate file names skipped.
- Contributor path: `POST api/submissions.php` stages a `pending` resource
  row and opens a submission. The PDF itself is operator-placed under
  `backend/Bookscollection/pending/` and moved into its collection for
  delivery. Only after an admin approves does the resource become publicly
  listable and downloadable; rejection stores and delivers the reason.
  Application-based upload remains future work.

## Tests

From the repository root:

```powershell
npm test            # smoke check, then full-stack integration suite
npm run test:php    # unit suite on a disposable resourcehub_test database
```

- `tests/php/run_tests.php` rebuilds `resourcehub_test` from
  `db/schema.sql` + `db/seed.sql` and runs all `tests/php/*Test.php`.
- `tests/integration/api.test.mjs` exercises signup, login, catalog,
  listing, submission, approval, publication gating, rejection, delivery,
  notifications, reports, and exports over live HTTP, then removes its probe
  rows when the MySQL CLI is reachable.
- `tests/smoke-check.mjs` remains the first gate and verifies required
  files exist.

## Deployment

XAMPP is the primary local environment. Docker configuration
(`docker-compose.yml`, `docker/Dockerfile.app`, `docker/Dockerfile.frontend`)
that stands up MySQL (initialized from `db/`), the PHP API, and the built
frontend from a clean environment is provided alongside this documentation.
