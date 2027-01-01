# Running Application Tests

## Release dependency check

Run `composer audit --locked --no-dev` against a current advisory feed. After `composer install`, run `php tests/release-dependencies.php` and `composer audit --no-dev` in the same build workspace. The PHP check compares versions and commit references in installed Composer metadata with the production lockfile. It is separate from the functional checks below. Re-run the functional suites against the matching installation before promotion.

## Approved staging HTTPS check

Set `HRM_STAGING_URL` to the approved HTTPS application base URL with a trailing slash. Omit credentials, query parameters and fragments. From a host with access to that environment, run `node tests/staging-https.cjs` using Node.js 24. Only set `HRM_STAGING_HTTP_PORT` if the redirect listener uses a port other than 80.

The check sends two unauthenticated GET requests to the login page, verifies the direct HTTP redirect and HTTPS certificate, and requires TLS 1.2 or newer, HSTS, no-store and Secure, HttpOnly session cookies with SameSite Lax or Strict. It never submits a form or logs cookie values. A nonzero exit blocks promotion pending review. For isolated tests only, `HRM_LOOPBACK_CERT` can point to a test certificate for 127.0.0.1. External hosts always use normal certificate validation. Separately verify email delivery, authenticated access, session rotation and logout with a synthetic staging account.

## New Roots HRM checks

Run these from the repository root with the Composer dependencies installed.

```sh
php tests/route-audit.php
php tests/production-controls.php
php tests/admin-smoke.php
php tests/admin-smoke.php --monthly-login
php tests/admin-smoke.php --password-recovery
php tests/planner-availability.php
node tests/employee-form.mjs
node tests/employee-location-address-smoke.mjs
node tests/payroll-editor.mjs
node tests/smtp-presets.mjs
node tests/statutory-presets.mjs
php tools/build-pwa.php --check
node tests/pwa.mjs
```

Use `--monthly-login` for just the monthly sign-in checks. The full suite includes these checks too.

The admin smoke suite uses synthetic records in an in-memory SQLite database by default. It loads the attendance, approvals and payroll fixtures in order. Run the suite to exercise the included files such as `payroll-automatic-days.php`, which depend on earlier fixtures. Never point smoke tests at a live HR database.

For a responsive check, open Attendance Corrections, Daily Status, Attendance Register, Employee Verification and Statutory Reconciliation with the sidebar expanded at 1024 pixels. Verify that List shows labelled values without horizontal scrolling, Cards hides List, and filters and review dialogs still open. Repeat at phone and desktop widths.

## Disposable MySQLi run

Use a separate loopback MySQL or MariaDB test instance with an empty utf8mb4 schema named `hrm_employee_smoke_<suffix>`. Choose a unique lowercase alphanumeric suffix of up to 30 characters. Grant a temporary account migration and data privileges on that schema only. Supply `HRM_SMOKE_MYSQL_DATABASE`, `HRM_SMOKE_MYSQL_PORT`, `HRM_SMOKE_MYSQL_USER` and `HRM_SMOKE_MYSQL_PASSWORD` in the test process environment. Keep credentials out of command history and the application environment file.

Run `php tests/admin-smoke.php --mysql` with MySQLi enabled. On the Windows PHP 8.5 CLI here use `php -d extension=mysqli tests/admin-smoke.php --mysql`. The suite verifies the database name and rejects populated schemas before migration. It includes the monthly login checks. Start with another fresh schema for a separate `--mysql --monthly-login` run.

For a disposable XAMPP MariaDB 10.4.32 instance, initialize a new data directory with `mysql_install_db.exe` and a temporary administrator credential. Run `mysqld.exe` with `--no-defaults` first, a dedicated data directory, PID file, temporary directory, unused port, `--bind-address=127.0.0.1`, `--skip-name-resolve` and `--console`. Keep the process and test in the same terminal session. Verify its PID and `SELECT @@datadir` before provisioning or shutting down. Use the matching `mysqladmin.exe` on the isolated port to shut it down and discard only the temporary directory after exit.

## Framework unit tests

Use PHP 8.2 with SQLite3, DOM, XML, XMLWriter and mbstring. Install PHPUnit 10.5.64 in an isolated tools directory on a connected build machine. The project Composer manifest contains application dependencies only. From a fresh checkout in PowerShell after installing the application dependencies, run

```powershell
New-Item -ItemType Directory -Force -Path tmp/hrm-phpunit-10 | Out-Null
composer --working-dir=tmp/hrm-phpunit-10 --no-plugins --no-scripts require --dev phpunit/phpunit:10.5.64
& D:\xampp-8.2\php\php.exe -d extension=sqlite3 tests/run-phpunit.php
```

If SQLite3 is already enabled use `php tests/run-phpunit.php`. The runner loads the CI4 test bootstrap directly because the Windows sandbox can report a false negative for PHP's file readability check. It includes database, session and unit examples and fails on an empty suite. On conventional hosts a compatible PHPUnit CLI can use `phpunit -c phpunit.xml.dist` with the same test groups. Both entry points check for the in-memory SQLite test group before running migrations. Keep test tooling outside release artifacts.
