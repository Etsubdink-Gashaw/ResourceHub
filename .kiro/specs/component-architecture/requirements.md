# Requirements Document

## Introduction

ResourceHub is an existing university academic resource platform (React frontend, PHP backend, MySQL, PDF folders under `backend/Bookscollection/`) running locally on XAMPP. This specification defines the work required to evolve the existing codebase into a component-based modular monolith with six backend components (Identity & Access, Academic Catalog, Resource Management, Approval Workflow, Notification, Reporting), a React presentation component, defined internal interfaces, approval-gated publication, reporting with export, tests, Docker deployment, and technical documentation.

The requirements are grounded in a code inspection and live schema inspection of the `resourcehub` database, which currently contains only the `login`, `books_table`, and `handouts_table` tables. Existing working functionality (signup with password hashing, PDF path validation and download delivery, frontend page structure) must be reused, not rewritten. All proposed schema additions (departments, courses, notification, submission/approval records, resource status columns) are new tables or columns that do not exist today and must be applied through a versioned schema script.

## Glossary

- **ResourceHub Platform**: The complete running system, comprising the ResourceHub API, the ResourceHub Frontend, and the MySQL database.
- **ResourceHub API**: The PHP backend serving REST endpoints over HTTP from `backend/`.
- **ResourceHub Frontend**: The React application in `frontend/src/`, responsible for presentation and user interaction only.
- **Backend Component**: A cohesive PHP module inside the ResourceHub API that owns one business area and exposes defined interfaces. The six backend components are Identity & Access, Academic Catalog, Resource Management, Approval Workflow, Notification, and Reporting.
- **Interface**: A documented contract (operations, inputs, outputs, error behavior) that one Backend Component provides and another consumes. Interfaces are named IAuthorization, ICourseLookup, IResourcePublishing, INotification, IUserStatistics, IResourceStatistics, IApprovalStatistics, and IAcademicData.
- **Identity & Access Component**: The Backend Component owning users, registration, authentication, roles, account status, and authorization decisions.
- **Academic Catalog Component**: The Backend Component owning departments, academic years, semesters, and courses, and providing academic data to other Backend Components.
- **Resource Management Component**: The Backend Component owning resource records for books and handouts, resource registration, search, listing, and PDF delivery.
- **Approval Workflow Component**: The Backend Component owning resource submissions and approval decisions, coordinating publication and notifications.
- **Notification Component**: The Backend Component owning user notifications and delivering approval and publication notices.
- **Reporting Component**: The Backend Component aggregating statistics from other Backend Components and producing exported reports.
- **Student / Contributor / Admin**: User roles stored in the `login` table `role` column. A Student browses and downloads. A Contributor submits resources. An Admin reviews and approves or rejects submissions and views reports.
- **Session Token**: A server-issued credential (PHP session identifier or signed token) representing an authenticated user for subsequent requests.
- **Resource Record**: A row in `books_table` or `handouts_table` describing one PDF resource.
- **Resource Status**: The publication state of a Resource Record: `pending`, `approved`, or `rejected`.
- **Approved Resource**: A Resource Record whose Resource Status is `approved`; only such records are publicly retrievable.
- **Submission**: A request by a Contributor to register a new Resource Record, reviewed by an Admin through the Approval Workflow Component.
- **Academic Structure**: The department, year, semester, and course data owned by the Academic Catalog Component.
- **Schema Script**: A versioned SQL file in the repository that creates or alters database tables, kept as the source of truth for the `resourcehub` database.

## Requirements

### Requirement 1: Component-Based Backend Structure

**User Story:** As a developer, I want the PHP backend organized into six cohesive Backend Components that communicate only through documented Interfaces, so that each business area has a single owner and future changes stay isolated.

#### Acceptance Criteria

- **1.1** THE ResourceHub API SHALL organize its PHP source into one module directory per Backend Component (Identity & Access, Academic Catalog, Resource Management, Approval Workflow, Notification, Reporting) plus a shared HTTP-facing endpoint layer.
- **1.2** THE ResourceHub API SHALL allow one Backend Component to depend on another Backend Component only through a documented Interface, and not by reading or writing another component's database tables directly.
- **1.3** THE ResourceHub API SHALL keep books and handouts as resource types owned by the Resource Management Component rather than as separate Backend Components.
- **1.4** THE ResourceHub API SHALL reuse the existing PDF path validation and delivery logic in `backend/pdf_paths.php` inside the Resource Management Component instead of duplicating it.

### Requirement 2: Frontend API Integration Repair

**User Story:** As a student, I want the frontend to call the correct backend endpoints, so that login, signup, and downloads actually work against this repository.

#### Acceptance Criteria

- **2.1** WHEN the ResourceHub Frontend calls any ResourceHub API endpoint, THE ResourceHub Frontend SHALL use a single configurable API base URL shared by all requests instead of hardcoded `http://localhost/loginphp/...` or `http://localhost/GROUP4_IPII_PROJECT/...` URLs.
- **2.2** WHEN a login request fails because of an invalid username, email, or password, THE ResourceHub Frontend SHALL display the failure reason returned by the ResourceHub API.
- **2.3** WHEN a user navigates to `/HandoutsFourthYear`, THE ResourceHub Frontend SHALL render the fourth-year handouts page component and not the fifth-year component.
- **2.4** WHEN a user completes a successful login, THE ResourceHub Frontend SHALL keep the user on an existing route and shall not link to the nonexistent `/logindestination` route.

### Requirement 3: Authentication and Session Management

**User Story:** As a registered student, I want to log in once and have my identity carried on subsequent requests, so that secured features know who I am.

#### Acceptance Criteria

- **3.1** WHEN valid credentials (username, email, and password matching the `login` table) are submitted to the login endpoint, THE Identity & Access Component SHALL verify the password with `password_verify` and return a success response containing a Session Token, the user id, username, email, and role.
- **3.2** WHEN invalid credentials are submitted to the login endpoint, THE Identity & Access Component SHALL return an error response naming the failure (invalid username, invalid email, or invalid password) and SHALL NOT issue a Session Token.
- **3.3** WHEN an account has `status` `inactive`, THE Identity & Access Component SHALL reject its login attempt with an error response and SHALL NOT issue a Session Token.
- **3.4** WHEN an unauthenticated request accesses an endpoint that requires authentication, THE ResourceHub API SHALL reject it with an HTTP 401 response.
- **3.5** THE ResourceHub Frontend SHALL store the authenticated user's identity and Session Token client-side for the duration of the session and include the Session Token on requests to endpoints that require authentication.

### Requirement 4: Role-Based Authorization (IAuthorization)

**User Story:** As an admin, I want permissions enforced by the backend based on my role, so that restricted operations cannot be performed through direct API calls even if the UI is bypassed.

#### Acceptance Criteria

- **4.1** THE Identity & Access Component SHALL provide the IAuthorization Interface including the operation `checkPermission(userId, permission)` that resolves a permission decision from the user's role and status.
- **4.2** WHEN a request without a role permitted for the operation calls an admin-only or contributor-only endpoint, THE ResourceHub API SHALL reject it with an HTTP 403 response.
- **4.3** WHEN a new user registers through the signup endpoint, THE Identity & Access Component SHALL create the account with the `student` role and `active` status without accepting a client-supplied role.
- **4.4** WHEN a username that already exists is submitted to the signup endpoint, THE Identity & Access Component SHALL reject the registration with a duplicate-username error, backed by a unique constraint on the `login` username column defined in the Schema Script.

### Requirement 5: Academic Catalog Component

**User Story:** As a student, I want course and year information served by the backend, so that the pages I browse reflect one consistent Academic Structure instead of hardcoded frontend lists.

#### Acceptance Criteria

- **5.1** THE Academic Catalog Component SHALL own schema objects for departments, academic years, semesters, and courses, created through the Schema Script, seeded with the departments, years, semesters, and courses currently hardcoded in the frontend year pages.
- **5.2** THE Academic Catalog Component SHALL expose a REST endpoint returning the full Academic Structure (years, semesters, and their courses) as JSON.
- **5.3** THE Academic Catalog Component SHALL provide the ICourseLookup Interface including the operation `getCourseDetails(courseId)` returning the course's department, year, semester, and display name.
- **5.4** THE Academic Catalog Component SHALL provide the IAcademicData Interface including the operation `getAcademicStructure()` for consumption by the Reporting Component.
- **5.5** WHEN the ResourceHub Frontend loads a year page, THE ResourceHub Frontend SHALL render its semester course lists from Academic Catalog data instead of hardcoded arrays.

### Requirement 6: Resource Listing and Search

**User Story:** As a student, I want to list and search available resources by year, course, and type, so that I can find the material I need without the frontend hardcoding it.

#### Acceptance Criteria

- **6.1** THE Resource Management Component SHALL provide a REST endpoint that lists resource metadata filtered by resource type (book or handout), academic year, and course, returning file name, chapter where applicable, and file size.
- **6.2** WHEN a search request contains a course name, THE Resource Management Component SHALL return all matching resources for that course rather than a single arbitrary match.
- **6.3** WHEN a listing or search request is served, THE Resource Management Component SHALL return only Approved Resources.
- **6.4** THE Resource Management Component SHALL provide a single shared registration routine used for both books and handouts that scans `backend/Bookscollection/`, extracts year and course metadata through the ICourseLookup Interface rather than duplicated folder-parsing logic, and prevents duplicate Resource Records.
- **6.5** THE Resource Management Component SHALL store file sizes in a unit consistent with the `file_size` column type defined in the Schema Script.

### Requirement 7: Publication State and Download Gating (IResourcePublishing)

**User Story:** As an admin, I want only approved resources to be downloadable, so that unpublished material is never publicly accessible.

#### Acceptance Criteria

- **7.1** THE Resource Management Component SHALL assign each Resource Record a Resource Status of `pending`, `approved`, or `rejected`, added through the Schema Script together with a `submitted_by` user reference.
- **7.2** THE Resource Management Component SHALL provide the IResourcePublishing Interface including the operation `publishApprovedResource(resourceId)` that transitions an approved Resource Record into public availability.
- **7.3** WHEN a download request names a Resource Record whose Resource Status is not `approved`, THE Resource Management Component SHALL refuse the download with an HTTP 404 response and SHALL NOT stream the file.
- **7.4** WHEN a download request names an Approved Resource, THE Resource Management Component SHALL deliver the PDF through the existing path-validation and streaming logic without exposing filesystem paths outside `backend/Bookscollection/`.

### Requirement 8: Notification Component (INotification)

**User Story:** As a contributor, I want to be notified when my submission is approved or rejected, so that I know the outcome without asking an admin.

#### Acceptance Criteria

- **8.1** THE Notification Component SHALL store notifications in a table created through the Schema Script, recording recipient user, message text, creation time, and read state.
- **8.2** THE Notification Component SHALL provide the INotification Interface including the operation `sendNotification(userId, message)` usable by any other Backend Component.
- **8.3** WHEN an authenticated user requests their notifications, THE Notification Component SHALL return the user's unread notifications and previously delivered notifications.
- **8.4** WHEN an authenticated user marks a notification as read, THE Notification Component SHALL update that notification's read state only for the owning user.

### Requirement 9: Approval Workflow Component

**User Story:** As an admin, I want to review contributor submissions and approve or reject them with a reason, so that published content is curated.

#### Acceptance Criteria

- **9.1** THE Approval Workflow Component SHALL record submissions and approval decisions in tables created through the Schema Script, including reviewer, decision, rejection reason, and decision time.
- **9.2** WHEN a Contributor submits a resource, THE Approval Workflow Component SHALL create a Submission in `pending` state without making the resource publicly retrievable.
- **9.3** WHEN an Admin approves a Submission, THE Approval Workflow Component SHALL call IResourcePublishing `publishApprovedResource(resourceId)` to publish the resource and SHALL call INotification `sendNotification(userId, message)` to inform the submitting Contributor.
- **9.4** WHEN an Admin rejects a Submission, THE Approval Workflow Component SHALL record the rejection reason and SHALL call INotification to deliver the reason to the submitting Contributor.
- **9.5** WHEN a user without the Admin role calls a submission-review endpoint, THE Approval Workflow Component SHALL authorize through IAuthorization and reject the request with an HTTP 403 response.
- **9.6** WHEN an Admin lists pending submissions, THE Approval Workflow Component SHALL return each submission's resource metadata and submitting Contributor.

### Requirement 10: Reporting Component with Export

**User Story:** As an admin, I want reports on users, resources, downloads, and approval activity that I can export, so that I can understand platform usage without admins hand-writing SQL.

#### Acceptance Criteria

- **10.1** THE Reporting Component SHALL provide a REST endpoint returning user statistics obtained through the IUserStatistics Interface provided by the Identity & Access Component, and SHALL NOT read the `login` tables directly.
- **10.2** THE Reporting Component SHALL provide a REST endpoint returning resource statistics obtained through the IResourceStatistics Interface provided by the Resource Management Component, including per-year resource counts and download counts.
- **10.3** THE Reporting Component SHALL provide a REST endpoint returning approval statistics obtained through the IApprovalStatistics Interface provided by the Approval Workflow Component, including counts of pending, approved, and rejected submissions.
- **10.4** THE Reporting Component SHALL include academic breakdowns obtained through the IAcademicData Interface provided by the Academic Catalog Component.
- **10.5** WHEN an Admin requests a report export, THE Reporting Component SHALL generate the report as a PDF or Excel file and return it as a downloadable response.
- **10.6** WHEN a user without the Admin role calls a reporting endpoint, THE Reporting Component SHALL authorize through IAuthorization and reject the request with an HTTP 403 response.

### Requirement 11: Interface Contracts and OpenAPI Documentation

**User Story:** As a developer, I want every REST endpoint and internal Interface documented, so that frontend work and contract tests can be built against a stable specification.

#### Acceptance Criteria

- **11.1** THE ResourceHub Platform SHALL maintain an OpenAPI document describing every ResourceHub API endpoint, its request schema, response schema, and error responses, kept current as endpoints change.
- **11.2** THE ResourceHub Platform SHALL document each Interface (IAuthorization, ICourseLookup, IResourcePublishing, INotification, IUserStatistics, IResourceStatistics, IApprovalStatistics, IAcademicData) with its operations, inputs, outputs, and error behavior in the technical documentation.
- **11.3** THE ResourceHub Platform SHALL maintain a versioned Schema Script in the repository that reproduces the `resourcehub` database schema including all tables added by these requirements.

### Requirement 12: UML Component Diagram

**User Story:** As a software engineering student, I want a UML component diagram of the platform, so that the provided and required Interfaces of every component are visible for coursework and review.

#### Acceptance Criteria

- **12.1** THE ResourceHub Platform SHALL maintain a UML component diagram using ball-and-socket notation showing the ResourceHub Frontend, the six Backend Components, and the MySQL database as parts.
- **12.2** THE ResourceHub Platform SHALL show each Interface in the diagram as a provided socket on its provider component and a required ball on each consuming component, matching the provider/consumer table in this specification's design documentation.

### Requirement 13: Testing

**User Story:** As a developer, I want automated tests around the components and their contracts, so that changes do not silently break authentication, publication gating, or interface behavior.

#### Acceptance Criteria

- **13.1** THE ResourceHub Platform SHALL include unit tests for Identity & Access password verification and permission decisions, Resource Management path validation and duplicate prevention, and Notification delivery.
- **13.2** THE ResourceHub Platform SHALL include integration tests covering login, authenticated listing and search, submission, approval, publication, notification delivery, and report export.
- **13.3** WHEN an approval or publication step would expose a non-approved resource publicly, THE ResourceHub Platform test suite SHALL contain a regression test asserting that the download is refused.
- **13.4** WHEN the repository's test suite runs, THE ResourceHub Platform SHALL execute the existing smoke check without removing it.

### Requirement 14: Docker Deployment Configuration

**User Story:** As a reviewer, I want to run the whole platform from Docker, so that deployment does not depend on a manually configured XAMPP machine.

#### Acceptance Criteria

- **14.1** THE ResourceHub Platform SHALL provide Docker configuration that serves the ResourceHub API with PHP, the MySQL database initialized from the Schema Script, and the built ResourceHub Frontend.
- **14.2** WHEN the Docker configuration starts from a clean environment, THE ResourceHub Platform SHALL bring up the API, database, and frontend without manual schema or seeding steps.

### Requirement 15: Security and Data Integrity Hardening

**User Story:** As a maintainer, I want known weaknesses in the current endpoints corrected, so that the platform does not ship obvious vulnerabilities.

#### Acceptance Criteria

- **15.1** THE ResourceHub API SHALL restrict cross-origin response headers to the configured frontend origin instead of the wildcard `*` used today, with a documented configuration for local development.
- **15.2** WHEN the login endpoint cannot find the submitted user, THE Identity & Access Component SHALL return a structured JSON error response without dereferencing a missing database row.
- **15.3** THE ResourceHub API SHALL keep database credentials in the excluded `db_config.php` file, SHALL keep a `db_config.example.php` template in the repository, and SHALL NOT commit real credentials.
- **15.4** THE ResourceHub Frontend SHALL remain presentation-only, with every permission and publication decision enforced by the ResourceHub API rather than in React code.
