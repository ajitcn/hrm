# Pre-production security control review

**Release decision — hold.** This local review covers configuration, authentication controls, route registration, code inventory and synthetic regression tests. It does not certify every data flow or deployment control. No production system or production data was accessed. See the [deployment plan](12-production-deployment.md) for sign-off and recovery.

**31 December 2026 update — hold.** All documented local application suites passed on commit `3b16e9d` with Shield 1.5.0. Both previous Shield findings are resolved locally. Direct Composer network access and the approved staging environment remain unverified. No production system was contacted.

## Release evidence still needed

| Gate | Result of this run | Evidence that closes it |
| --- | --- | --- |
| Live dependency checks | Blocked. Both uncached CLI audits exited 100. Browser advisory comparison and local snapshot checks passed. | Build operator records successful uncached installed and locked audits on the connected candidate build. |
| Deployed HTTPS and sign-in | Local rehearsal passed. No approved staging URL was available. | Operations runs the [HTTPS check](../tests/README.md#approved-staging-https-check) on the deployed host and verifies real staging email challenge delivery, cookie behavior and logout through the proxy. |
| Recovery and continuity | Synthetic SQLite restore and encrypted file round trip passed locally. | IT demonstrates point-in-time recovery of the target database, private storage and separately held keys within approved RPO/RTO. Record rollback, monitoring and incident drill results. |
| Security and UAT | Functional tests passed. Independent review and owner decisions remain outstanding. | Attach access matrix, security assessment, scanner and provider evidence, capacity tests, user acceptance and applicable [owner decisions](06-decisions.md). Payroll and bank releases need separate [acceptance](11-payroll-production-acceptance.md). |

The tested lockfile SHA-256 was `81e9cbc69de23c21eed70033fb9a304c639324dc261c1f4733b83ab362d5fdf8`. Recheck the release artifact after any rebuild.

## Local HTTPS and recovery rehearsal

An isolated production-mode copy ran under XAMPP Apache with PHP 8.2.12, a fresh SQLite database, loopback-only listeners, a short-lived test certificate and an SMTP capture service restricted to a synthetic recipient. No system trust settings or application configuration were changed. PHP initially rejected the rehearsal session directory as unwritable. A private writable session directory configured only in the copy resolved the HTTP 500. Check the actual web service account's session directory before staging sign-in.

The test verified a 301 redirect to HTTPS, the server certificate against the test trust anchor, HSTS, no-store, Secure/HttpOnly/SameSite=Lax session cookies, CSRF form submission, a captured email challenge, successful verification, session ID rotation and authenticated access. Sign-out redirected to login and a subsequent account request also redirected to login. This did not test public certificate trust, real provider delivery or the deployed reverse proxy.

The standalone transport check was tested separately with a loopback fixture. It accepted the explicitly trusted certificate, rejected the untrusted one and failed on missing configuration. Automatic execution policy blocked a combined repeat run against Apache after the standalone check was added.

With the server stopped, SQLite backup restored to a separate file, passed integrity checking and matched all 115 table counts. A 16 KiB synthetic encrypted object was copied and decrypted with the same rehearsal key. Reapplying migrations on the restored database completed without pending changes. This exercise does not establish recovery time, key escrow or target-engine recovery. The disposable TLS key and rehearsal environment file were removed. Synthetic test data remains in ignored temporary storage.

## Composer advisory review

Composer 2.10.3 installed Shield 1.5.0 from the supplied GitHub source ZIP via a project-local cache. Only Shield changed. The archive comment matched the locked commit `070237f73a1f0a584e3c7640b862a4e12b205ff3`. The package name, requirements and autoload configuration matched the lockfile. All 187 installed package files matched the ZIP byte for byte. The recorded ZIP SHA-256 is `0a8347604f8651c08054e17f3d956a65118854e66cf9ff6b1c21ecebde837262`. These are local consistency checks. No independent publisher checksum was available in the lockfile.

The direct `composer audit --locked --no-dev` and `composer audit --no-dev` retries failed to resolve Packagist from the local shell (curl error 6, exit 100). Composer also could not refresh its repository filter list during offline installation. The machine's original cache contained only 29 framework and four Shield advisories and missed both findings. Its clean summary was discarded.

The [Packagist advisory API](https://packagist.org/apidoc#list-security-advisories) was reachable from the browser. After installation, the 48 advisory IDs and affected version ranges for all five packages were checked again against the isolated summary snapshot. Both Composer summary audits exited 0 using that snapshot. Composer Semver independently found zero matching ranges for the installed and locked versions. No advisories were ignored. This check excludes the separate PHPUnit tool installation and does not replace a connected audit of the final build.

| Package | Installed | Locked | Packagist entries | Matches installed / locked |
| --- | --- | --- | ---: | --- |
| [CI4 framework](https://packagist.org/packages/codeigniter4/framework/advisories) | 4.7.7 | 4.7.7 | 42 | 0 / 0 |
| [Shield](https://packagist.org/packages/codeigniter4/shield/advisories) | 1.5.0 | 1.5.0 | 6 | 0 / 0 |
| [Settings](https://packagist.org/packages/codeigniter4/settings/advisories) | 2.4.0 | 2.4.0 | 0 | 0 / 0 |
| [Laminas Escaper](https://packagist.org/packages/laminas/laminas-escaper/advisories) | 2.18.0 | 2.18.0 | 0 | 0 / 0 |
| [PSR Log](https://packagist.org/packages/psr/log/advisories) | 3.0.2 | 3.0.2 | 0 | 0 / 0 |

- **High** [PKSA-pmnx-v6h2-mrx3](https://packagist.org/security-advisories/PKSA-pmnx-v6h2-mrx3) affects Shield before 1.5.0. The application registers its own email challenge routes and retains its per-account, per-challenge and IP limits. Keep the custom filters because upstream route defaults apply to Shield-registered routes.
- **Medium** [PKSA-s8hz-r6kw-t81s](https://packagist.org/security-advisories/PKSA-s8hz-r6kw-t81s) affects Shield from 1.2.0 up to 1.5.0 exclusive. It concerns HMAC token expiry. The application routes use session authentication.

The [Shield 1.5.0 release](https://github.com/codeigniter4/shield/releases/tag/v1.5.0) addresses both findings from 1.4.1. The application retains its existing custom routes and filters. Manifest validation, platform requirements and `php tests/release-dependencies.php` passed. The latter previously detected the 1.4.1 mismatch.

**Release gate.** On a connected build host follow the [deployment checks](12-production-deployment.md#2-prepare-staging-and-production). Install from the committed lockfile, verify the package references with `php tests/release-dependencies.php`, audit both locked and installed dependencies against current data, then repeat the test guide and staging email sign-in over HTTPS. Do not deploy the old vendor directory.

## Evidence and outstanding decisions

| Area | Local evidence | Required before release |
| --- | --- | --- |
| Runtime | PHP CLI 8.5.12. Composer pins CI4 4.7.7 and Shield 1.5.0. Composer reported a missing license declaration and exact version pins. | Close the dependency gate above and verify the actual web runtime and extensions. |
| Environment | Local environment is non-production, uses HTTP and has a blank local database password. An encryption setting exists. No secret values were recorded or changed. Git ignores local environment files, vendor and runtime data. No tracked .env, PEM, key or SQL files appeared in the path check. | Use isolated credentials, review secret provenance and rotation, inspect repository history with approved secret scanning, and verify decryption after recovery. Key strength and absence of embedded secrets remain unverified. |
| Hosting | Production-mode CLI checks pass for HTTPS enforcement, secure HttpOnly cookies, disabled public error display and disabled debug. New log files request mode 0640. Only index.php appeared as a tracked PHP entry point under public. | Serve only public/. Verify HTTPS through the actual proxy, trusted proxy mapping, HSTS, cookie attributes, denied private paths, Windows ACLs or POSIX permissions, log access, redaction and rotation. Existing logs keep their prior permissions. Check CLI and web overrides independently. |
| Identity | Registration remains disabled. Signed-out users can request password recovery through the public forgot-password and reset-password routes. A session-bound code is distinct from the five-minute production sign-in challenge. The application checks the saved login identity and password version, revokes remembered access and requires normal sign-in. | Verify real email delivery in staging, expiry, replay rejection, session revocation, recovery timing and privileged reauthentication. Security must confirm the privileged MFA requirement is met. Email verification alone does not establish that approval. |
| Sessions | File sessions default to 7,200 seconds and a 300-second regeneration interval. Monthly login uses random selectors and validators, stores a digest, rotates on restoration and sets a fixed India month boundary. | Verify idle and absolute expiry, concurrent tabs, logout, password and email changes over HTTPS. Test shared storage before horizontal scaling. |
| Authorization | 18 modules, 131 module controllers, 109 models, 242 services and 288 module views inventoried. Auto-routing is off. The route test checks explicit session filters outside the public list and controller method existence. Synthetic tests cover branch isolation, scoped grants, private downloads, revocation and payroll approvals. | Complete role-by-action sign-off across tenant, company, branch and employee boundaries, including exports, scheduled jobs, payment and administrative changes. Route checks alone cannot confirm record authorization. Resolve any policy conflicts with owners. |
| Database | SQLite and MariaDB smoke tests cover transaction outcomes, approval rules and replay. Inventory found 14 module files containing query or simpleQuery calls and 97 containing orderBy calls. Counts indicate review scope only. | Complete per-query review of bindings, allowlisted identifiers, scope joins, model field protection and error handling. Verify restricted runtime grants, target-engine locking, concurrent writes, rollback and recovery against a disposable schema. Retain exception handling behavior until transaction failure paths have been verified. |
| Rendering | Session CSRF with token regeneration is configured. AJAX requests refresh tokens and use same-origin fetches. The public JS innerHTML template found in the date picker uses fixed weekdays and generated English month names. Existing JS fixtures passed. | Complete context-specific review of every template, URL, inline script and dynamic HTML path. Verify browser behavior, response headers and a compatible CSP in staging. No blanket output rewrites were made. |
| Integration | The Stripe webhook is the explicit CSRF exception. Its service checks signatures and timestamps and records event IDs. Existing map and SMTP controls have distinct budgets. | Verify provider test deliveries, replay handling, body limits, upload scanning and rejection during scanner outage. Agree separate quotas for webhooks, upload sizes and frequency, expensive reports and search using measured traffic and provider retry requirements. These controls are not fully verified. |

## Authentication changes

The Access module routes apply the following limits before controller execution. IP comes from CI4 request handling. Configure only known proxies and ensure the ingress replaces untrusted forwarding headers. The defaults assume one application host.

| Action | Limit and scope |
| --- | --- |
| Sign-in | CI4 burst capacity 10 per IP, refilling over one minute. Reserve up to five submissions per normalized email and IP in a rolling 15 minutes. Successful password authentication clears that pair, including when an email challenge follows. Invalid forms count. |
| Invitation redemption | Separate CI4 burst capacity 10 per IP, refilling over one minute. |
| Password recovery | Ten requests per IP and three per normalized email in 15 minutes. Each session-bound code expires after ten minutes or five incorrect attempts. Reset submissions are limited to 15 per IP in ten minutes. |
| Challenge page and email delivery | Separate rolling budgets of three each per pending account in ten minutes. Shield creates an initial identity at successful password login under the sign-in limits. The challenge page replaces it, so page refreshes count. Page loads have an IP burst capacity of eight per minute. Send and verify share a separate IP burst capacity of eight per minute. |
| Verify login code | Five submissions per identity in five minutes. A new identity has its own counter. After exhaustion request a fresh challenge when permitted. |
| Change password or email | Separate CI4 burst capacities of six per authenticated account per minute. Current-password and service authorization checks remain in place. |

The native throttler replenishes continuously. Strict windows use bounded timestamp lists in CI cache. The response includes HTTP 429, Retry-After in seconds and a generic message. Logs identify the action without the account, address or submitted data. Exceptions in the filter return 503. Windows file-cache support uses CI's write probe when directory metadata alone rejects the path. A dummy cache is rejected for these controls.

File locks serialize counter updates among workers sharing the same local lock files. Cache eviction, clearing or switching release directories can discard state. Monitor disk use, cache writes and 429/503 rates. Verify shared-office IP behavior, avoid clearing counters on release and require a distributed atomic counter design before adding hosts. Shared cache alone does not coordinate host-local locks. See [OWASP authentication guidance](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html) for throttling and generic responses.

## Verification record

The following checks were rerun after installing Shield 1.5.0. All ten application commands, both MySQLi runs and the PHPUnit suite passed. No application code, routes, schema or business rules were changed for the installation.

- `php tests/production-controls.php` passed local production-mode configuration assertions. It does not contact the live service.
- `php tests/route-audit.php` passed 362 route checks and parsed 994 application PHP files. It also asserts the seven authentication filter assignments.
- `php tests/admin-smoke.php` passed using synthetic SQLite records. The focused `--monthly-login` run also passed the expanded authentication budgets, Retry-After, normalized reset and replacement challenge checks.
- Eight concurrent local CLI workers reserved the same synthetic five-slot counter. Five succeeded and three were limited. This exercised the local counter only.
- `php tests/planner-availability.php` and all five JavaScript fixtures in [the test guide](../tests/README.md) passed.

### Database and rendering regression rerun

All ten commands under **New Roots HRM checks** in the test guide passed after extending the SQLite suite. The catalog fixture verifies exact preservation of apostrophes, ampersands and percentage text through scoped creation and repeated updates. Organization and branch change-history views must display the expected HTML encoding of angle brackets and an ampersand without also rendering the raw fixture. Existing branch visibility and private-field assertions remain in place.

The same application fixtures passed through MySQLi. These assertions cover specific behavior. They do not establish application-wide SQL injection or XSS protection.

| Additional run | Environment | Result |
| --- | --- | --- |
| Full application smoke suite with `--mysql` | PHP 8.5.12, MySQLi, MariaDB 10.4.32, fresh prefixed schema | Passed migrations, synthetic workflows and regression checks |
| `--mysql --monthly-login` | Same instance, separate empty schema and account | Passed monthly cutoff, rotation, challenge and throttling checks |
| `tests/run-phpunit.php` | PHP 8.2.12, PHPUnit 10.5.64, in-memory SQLite | Passed all 5 tests and 7 assertions across database, session and unit examples |

The loopback server used a new data directory, a dedicated port and schema-specific grants. Its process identity and data directory were checked before use and shutdown. Shutdown completed and the temporary administrator credential file was removed. The stopped instance's synthetic files remain under ignored `tmp/`. Exclude this directory from artifacts.

The isolated PHPUnit runner used locally available Composer packages with network access, scripts and plugins disabled during installation. The [test guide](../tests/README.md) documents setup and the Windows runner.

The remaining work includes full manual SQL and rendering review, independent security validation, production-like MySQL and HTTPS testing, dependency clearance, recovery evidence and the owner decisions in [the release register](06-decisions.md). Keep real payroll, live billing and external delivery gated separately.
