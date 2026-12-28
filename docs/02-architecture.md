# Architecture, data and API

## Proposed shape

CI4 modular monolith serves a responsive web interface for mobile and desktop and may expose a versioned REST API. Use thin controllers, authentication and authorization filters, application services, domain policies and repositories. Modules: access, organization, people, scheduling, attendance, work, leave/calendar, duty, payroll, notifications, audit and reporting. A durable queue handles imports, payroll, alerts and exports with retries, idempotency and dead-letter handling. Provider interfaces isolate storage, messaging and bank exports. No biometric integration is required.

Use the latest stable CI4 available at bootstrap, pin the resolved release in Composer and review upgrades. The official forum identifies 4.7.7 as a release requiring PHP 8.2 or newer as checked 9 December 2026; verify the current stable version and compatibility at installation. PostgreSQL is a proposed choice for the RLS requested in the brief; PHP version, database version, hosting, storage and queue remain to be selected and verified. Defer partitioning and replicas until measured need. Country configuration can cover supported parameters; new legal calculations or file formats may require code and review. Sources: [CI4 release announcements](https://forum.codeigniter.com/portal.php), [server requirements](https://codeigniter.com/user_guide/intro/requirements.html).

## Application modules

Keep feature code in `app/Modules/<Feature>`. Access owns sign-in, invitations and authorized branch access. Organizations owns organization administration and configuration. Employees owns onboarding, profiles, schedules and deduction drafts. Attendance owns Tap In and Tap Out, personal attendance and attendance reporting. Planner owns the roster read model and planner view. Platform owns Super Admin.

Use `Controllers` for HTTP handling, `Models` for scoped persistence, `Services` for workflows and transactions, and `Views` for rendering. Register each module namespace in `app/Config/Autoload.php` and place its routes in `Config/Routes.php` for CI4 discovery. Create folders as features require them. Shared layout, components, framework configuration, public assets and the migration sequence stay at application level. Explain non-obvious scope, concurrency, history and privacy decisions in code comments.

The shared layout loads `public/hrm-forms.js` for same-origin form submissions. Forms keep standard actions, server validation, CSRF, multipart uploads, and browser fallback. The required `AjaxFormResponse` filter translates a write redirect into a destination for one follow-up GET. This preserves session cookies and flash messages. Filter and search forms update the URL and browser history. Use `data-native-submit` for endpoints that require a native submission, such as a form returning a file download. Direct download links remain ordinary links.

## Isolation and time

Local XAMPP development uses MySQL via MySQLi. Enforce tenant, company and branch scope in application queries and enforce the corresponding relationships with foreign keys. The PostgreSQL RLS proposal applies only if PostgreSQL is selected for deployment.

Tenant is the group-level boundary, company the legal/payroll boundary, and branch grants narrow visibility. Resolve authenticated access on every request, job and download. Use composite scoped keys and foreign keys where appropriate, plus application predicates. If PostgreSQL RLS is adopted, use a non-owner, non-BYPASSRLS application role, FORCE RLS where appropriate, transaction-local context and pool reset; test workers, pooled connections, views and reporting. RLS does not replace company/branch authorization. Global reference tables may be explicitly global; tenant-only tables need no fictional company.

Persist UTC instants plus IANA zone, original business date and policy version. New shifts use one branch-local calendar day. Historical reporting handles recorded overnight intervals and daylight-saving transitions explicitly. Online events use server receipt time. Offline events carry untrusted device time and server sync time, evidence, idempotency key and review state; do not pretend the server observed the event at device time. Transactions protect approvals, leave ledger and payroll locks; an outbox ties committed changes to notifications.

## Logical data model

This is a design outline, not a migration. Use immutable IDs, scoped uniqueness, foreign keys, indexes, effective dates and transaction locking as appropriate. Avoid cascade deletion of payroll or audit history.

| Aggregate | Entities and constraints |
|---|---|
| Access | tenant, group, company, branch, user, role, permission, scoped grant |
| People | employee, employment, assignment history, department, designation, allowed branch, document and bank account |
| Schedule | shift version, roster, holiday calendar, holiday, floating selection |
| Attendance | punch event, evidence reference, session, break, day revision, correction, duty, assignment, WFH request; unique employee/event idempotency key |
| Work | assigned task, work report, item, attachment and review |
| Leave | policy version, type, request, approval step, append-only ledger; unique source/action prevents duplicate posting |
| Payroll | salary version, period, attendance lock, run, input snapshot, lines, approval, payslip, adjustment, expense and loan |
| Operations | audit event, outbox, job execution, notification, feature flag and retention records |

Foreign keys prevent cross-company references except expressly modeled and authorized assignments. History records company, home branch, work branch and cost center effective at the time. Payroll snapshots include currency, rounding, policy and source versions. Constraints prevent conflicting active runs and overlapping assignments.

## API outline

Use HTTPS, /api/v1, JSON, pagination and structured errors with correlation IDs. Derive actor and scope server-side. Require idempotency for punches, decisions and payroll commands; reject key reuse with a different payload. Use optimistic concurrency and transactions. Authorize, limit, inspect and scan file uploads; downloads require per-object authorization.

| Group | Candidate endpoints |
|---|---|
| Identity | Authentication, session revocation and admin MFA; exact endpoints to be designed |
| Self service | GET /me/today, /me/leave-balance, /me/duties, /me/payslips |
| Attendance | POST /punches, /punches/offline-sync, /corrections |
| Leave | POST /leave-requests, /wfh-requests, /approvals/{id}/decisions |
| Duty and work | POST /duties, PATCH /duties/{id}, POST /work-reports and review |
| Payroll | POST /payroll-runs, /payroll-runs/{id}/calculate, /approve and /lock |
| Admin | Scoped company, branch, employee, shift, policy, calendar, report and audit operations |

Define OpenAPI schemas, states, permissions, error codes, limits and versioning before clients are built. Separate environments, credentials and data; keep writable storage private and point the web server only at CI4 public/. CI/CD deploys reviewed artifacts with migration and recovery plans.
