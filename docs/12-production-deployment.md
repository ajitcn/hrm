# Production deployment plan

**Status — hold pending evidence.** This is a proposed runbook for New Roots HRM. The production URL is specified below. No launch window, recovery objectives or owner approvals are assumed. Prepare a production-mode staging deployment first. Keep production closed until the release lead records a go decision. Real payroll and external sends require separate authorization.

## New Roots MyHr PWA

- The target is `https://myhr.newrootsapps.com/` with the web root set to `public/`. Set the production `app.baseURL` to that exact URL with the trailing slash. Use a valid certificate and the existing HTTPS redirect. Relative manifest paths keep staging installations on their own origin. Use a dedicated origin for each environment.
- Build in a clean workspace. The Composer install and update hooks run `php tools/build-pwa.php`. Run it explicitly after the last application or asset change if using manual uploads or skipping Composer scripts. Run `php tools/build-pwa.php --check` and `node tests/pwa.mjs` before promotion. The release ID covers application PHP, the dependency lockfile and deployable static assets. No database migration is needed for the PWA. The four generated icons ship with the application. Only rebuilding them from the original wordmark requires PHP GD and `php tools/build-pwa.php --icons`.
- Publish the application, icons, manifest, worker, release JSON and static assets together. Preserve query strings in asset cache keys. Serve `sw.js` as JavaScript, `manifest.webmanifest` as `application/manifest+json`, and `hrm-release.json` as JSON, directly without authentication or redirects. Revalidate those files and `offline.html` on every request. Apache rules are included in `public/.htaccess`. Configure equivalent rules on other servers and proxies. If enforcing a script policy, authorize the generated import map with a matching hash or nonce and allow same-origin scripts, manifest and worker. Check the browser console for blocked imports.
- Only the public connection screen and its icon are stored in the worker cache. Never cache private HTML, API responses or documents at the proxy. Existing tabs may run earlier JavaScript until users refresh. Keep backend changes compatible during rollout and enforce security decisions on the server.
- Verify installation on Android Chrome, iPhone Safari and desktop using the [PWA checks](05-delivery-testing.md#installed-application). Test HTTPS staging and an upgrade before production. Existing launch gates still apply.
- Roll back the application, assets and release marker together. For a rollback to a pre-PWA version, keep a worker available at the same URL that removes only this app's cache prefix and unregisters itself. Removing the worker file alone does not immediately remove prior registrations. Preserve authentication cookies and unrelated site storage.

## 1. Decide who can authorize launch

Review the [security control assessment](13-production-security-review.md) and attach evidence closing its outstanding checks. Run `php tests/production-controls.php` in the isolated build workspace. Keep the authentication cache and lock files shared across workers on the single application host. Confirm the cache retains counters across requests and the service account can lock files in `writable/`.

Use the [decision register](06-decisions.md) and [security and operations requirements](04-security-operations.md). Record the named owner, scope, effective date, evidence link and approval for each applicable item in the controlled release record. Keep personal data and credentials out of Git.

| Owner | Required evidence |
| --- | --- |
| Client and HR | R01, R03, R06. Confirm companies, branch time zones, staff, import mapping, rollout order, workflow acceptance and permission matrix. Resolve any conflicting self-review rules before enabling affected approvals. |
| Technical lead | R02. Pin exact supported runtime and database builds, hosting region, capacity, domain, TLS, storage, scheduler, supported browsers and artifact digest. |
| IT, security and operations | R04, R08. Approve privacy, retention, incident contacts, escalation thresholds, outage procedure, maximum tolerable data loss (RPO) and restoration time (RTO). Attach timed restore and incident drill results. |
| Product and security | R07. Approve providers, data sharing and delivery scope. Keep live billing, bulk messages and optional map services inactive pending approval. |
| Payroll, finance and legal | R05, R06, R09. Approve applicable leave rules before use. Complete [payroll acceptance](11-payroll-production-acceptance.md) per employer and country before live payroll. |

Phase one covers the complete responsive web application with India as default. Check every required workflow against [requirements](01-requirements.md). If a gate remains open, hold the affected release. A limited rollout needs explicit client approval and tested server-side restrictions, including direct routes, exports and jobs. If isolation cannot be demonstrated, stay in staging.

## 2. Prepare staging and production

Proposed starting topology, subject to capacity and recovery testing — one application host behind HTTPS, a private MySQL service, encrypted persistent storage and one scheduler. Use separate databases, credentials, keys, mail destinations and storage for each environment. File sessions default to `writable/session`. Before adding replicas, test shared session locking, private file access and single execution of scheduled work.

- Build from a clean tagged commit and committed `composer.lock`. Exclude local `.env`, writable contents, test data, output and temporary files. Retain the previous artifact and configuration version. Use the same tested build for staging and production.
- The manifest requires PHP `^8.2`, CI4 4.7.7 and Shield 1.5.0. Check CLI and web PHP separately for MySQLi, intl, mbstring, OpenSSL, fileinfo, ZIP, SimpleXML and XMLWriter as well as Composer requirements. Stop on a package mismatch, an unreachable advisory feed or a failed audit. Run the checks in the build workspace before excluding tests from the artifact.

```sh
composer validate --no-check-publish
composer audit --locked --no-dev
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php tests/release-dependencies.php
composer check-platform-reqs --no-dev
composer audit --no-dev
```

- Serve only `public/` with requests routed to `index.php`. Deny directory listings and execution of uploaded content. Keep code read-only. Provision private writable directories for sessions, logs, cache, temporary reports and uploads. Preserve private data across releases. Verify denied access to `/.env`, `/app/`, `/vendor/` and `/writable/`.
- Inject settings securely into both web and CLI processes. Set `CI_ENVIRONMENT=production`, `app.baseURL` to the canonical HTTPS URL with trailing slash, `app.indexPage` empty, `app.forceGlobalSecureRequests=true` and `cookie.secure=true`. Verify proxy trust, redirect behavior, secure HttpOnly cookies, CSRF rejection and generic error responses. Keep clocks synchronized and server instants in UTC.
- Configure `database.default.*` for the approved host, port, database, MySQLi, utf8mb4 and existing prefix. Verify encrypted remote connections. Use a temporary migration identity for schema changes and a restricted runtime identity afterward.
- Supply a stable managed `encryption.key` of at least 32 random bytes. Preserve existing keys on upgrade. Test recovery with keys held separately from backups. Set `employeeDocuments.scanPort` for ClamAV INSTREAM on 127.0.0.1 with current signatures and limits above 2 MB. Verify upload rejection on detection and scanner outage.
- Configure the framework mail sender and SMTP transport before first login. Check `email.fromEmail`, `email.protocol`, host, port, TLS and credentials with a controlled mailbox. Verify Shield challenge delivery independently of invitation settings in the admin UI. Restrict staging mail to test recipients.

## 3. Rehearse and collect evidence

Record the tested commit and lockfile digest. On the connected build host run both Composer audits above with `--no-cache` and archive the results. Set `HRM_STAGING_URL` to the approved staging base URL and run [the login transport check](../tests/README.md#approved-staging-https-check). Retain exit status and timestamp without response bodies or cookies. Require a separate signed-in test through the deployed proxy and actual staging sender.

1. Run [repository checks](../tests/README.md) including `php tests/route-audit.php`, `php tests/admin-smoke.php`, the isolated PHPUnit suite, planner and JavaScript tests. Repeat the full smoke suite on an [empty disposable MySQL schema](05-delivery-testing.md#legacy-pdf-encryption-backfill) matching the target engine and version. The [local rerun](13-production-security-review.md#database-and-rendering-regression-rerun) passed on MariaDB 10.4.32. Never run fixtures or demo commands against production.
2. Rehearse a fresh install and, for upgrades, the actual starting schema with synthetic records and matching prefix. Record pending migrations, elapsed time, locks, row counts, compatibility with the prior artifact and recovery steps for each incompatible change. Re-run migrations to verify no outstanding changes.
3. Follow [delivery tests](05-delivery-testing.md) on desktop and phone over HTTPS. Verify login code expiry and replay, logout, monthly reauthentication, revoked grants, tenant/company/branch isolation, private downloads and export denial. Confirm platform access alone cannot read payroll.
4. Exercise authenticated Tap In/Out without changing login state, duplicate requests, midnight corrections, concurrent leave approvals, reversals and job retries. Verify payroll separation of duties, immutable locks, reconciliation and duplicate payment protection. Test peak shift traffic and payroll processing against approved capacity targets.
5. Restore an encrypted point-in-time database backup and matching private files into isolation with outbound delivery disabled. Recover keys, verify authorized decryption, audit continuity and locked totals. Compare measured recovery time and data loss to approved limits. Rehearse rollback and obtain UAT sign-off.

## 4. Cut over in the approved window

1. Record the release lead, operator, DBA, HR contact, incident channel, artifact digest, previous release, window and latest safe rollback time. Avoid shift changes and payroll close. Notify users of downtime and the approved manual attendance process.
2. Restrict traffic to operators, pause scheduled work and external dispatch, drain writes and confirm the target database and prefix. Capture a recovery point for database and private files, key references and pre-change counts by company. Stop if recovery or target identity is uncertain.
3. Stage the tested artifact with production settings. Run once from its root under the authorized migration identity. Compare output to rehearsal and verify every expected migration is applied.

```sh
php spark migrate:status
php spark migrate --all
php spark migrate:status
```

4. Return to runtime credentials, switch the web root to the new release's `public/` and reload PHP workers. For a fresh install only, use the [Super Admin bootstrap](../README.md#super-admin) for the approved operator. Verify email challenge and create only approved tenants, organizations and scoped invitations. Reconcile authorized imports against signed source counts and exceptions before user access. For upgrades, review [legacy PDF backfill](05-delivery-testing.md#legacy-pdf-encryption-backfill) separately before any apply step.
5. With traffic restricted, check HTTPS, assets, sign-in, dashboard, role boundaries and audit logging using approved accounts. Verify existing record counts and read-only payroll totals with authorized reviewers. Avoid fabricated punches, payments or mass invitations. Stop on any mismatch.
6. Record go/no-go. Open approved traffic, resume jobs once and monitor through the first shift change and daily job cycle. Reconcile manual outage records through authorized corrections, preserving actual evidence and time uncertainty.

## 5. Operate and recover

Schedule from the deployed release with a controlled list of active companies. Replace `COMPANY_ID` with the approved company ID. Prevent overlapping runs per company and job. Alert on failures or missing expected results.

| Invocation | Cadence |
| --- | --- |
| `php spark hrm:leave-run COMPANY_ID` | Daily for applicable policies. Reconcile credits and renewals. |
| `php spark hrm:attendance-followups COMPANY_ID` | Periodically throughout the day to cover each branch's first capture after 11:00 local time. |
| `php spark hrm:deliver-announcement COMPANY_ID ANNOUNCEMENT_ID` | Preview only. Follow [delivery controls](10-operations-delivery.md) before any authorized send. |

Route availability, latency, error rate, login delivery, scanner, storage, database locks, backup age, punch failures and job alerts to operations. Route permission anomalies to security and financial mismatches to payroll. Use approved thresholds and redact sensitive payloads.

**Stop immediately** for scope leakage, failed migrations, unreadable records, incorrect balances or duplicate settlements. For sustained service degradation use the agreed rollback threshold. The release lead closes traffic, stops jobs and dispatch, preserves evidence and calls the incident owners.

- If the previous release was proven compatible with the current schema and writes, switch back to its artifact and compatible settings, reload workers and repeat restricted checks. Leave compatible additive schema changes in place.
- Otherwise keep writes frozen. Inspect actual schema and migration history for partial DDL. Prefer a rehearsed forward fix. Avoid blind migration reversal or reruns. If restoration is necessary, obtain owner approval for the impact, restore to an isolated target and reconcile all post-checkpoint writes and external actions before switching. Never overwrite locked payroll or resend uncertain payments.
- Reopen only after security, operations and affected business owners verify integrity and access. Record downtime, recovery point, outstanding corrections, approval references and the next review. Keep real payment, bank export, statutory filing and payslip publication subject to their own approvals.
