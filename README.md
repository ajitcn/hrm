# New Roots HRM

For the workspace and staff leave update, back up the database and pause writes before switching versions. Run `php spark migrate --all` before serving requests. Confirm that `hr_leave_requests.staff_submitted_by` exists, PHP ZIP is available and `php tools/build-pwa.php --check` passes. See [delivery checks](docs/05-delivery-testing.md) before reopening access.

The application includes the Super Admin workspace and employee self-service sign-in, Tap In/Tap Out, work summaries and recent sessions.

## Install New Roots MyHr

Open [New Roots MyHr](https://myhr.newrootsapps.com/) over HTTPS after deployment. Select **Install app** on the sign-in screen or in the account menu. On iPhone or iPad, open Safari, tap **Share**, then **Add to Home Screen**. The installed app opens at the normal workspace entry point. A separate browser or installed app may require its own sign-in and verification.

The app requires an internet connection. It never queues attendance or other changes for later submission. After a connection failure, check the saved record before trying again. Push notifications are disabled.

The app checks for a new release when opened, when returning to the foreground or reconnecting, and every 15 minutes while visible. Choose **Check for updates** to check manually. Save work before **Update now**. **Later** leaves the current page intact.

Composer install and update scripts generate the release marker. For a manual deployment, run `php tools/build-pwa.php` after editing code and include the updated `public/hrm-release.json` with the same build. See [production deployment](docs/12-production-deployment.md#new-roots-myhr-pwa).

## Monthly payroll

**Process Payroll → Attendance** checks each authorized branch against live attendance and pending leave in its local time zone. After the month ends, a clean branch is **Ready for payroll** without manual sign-off or a scheduled job. Resolve exceptions and reload to see the updated status. A deliberately reopened review stays on hold until recorded again. No recorded activity is flagged separately and never establishes unpaid absence. Payable-day checks and final payroll approvals remain in place.

In **Payroll Settings**, select a month to see the organization defaults in effect. Authorized India payroll users can open **Edit PF, ESI & PT defaults** to set coverage for new salary structures, monthly amounts or rates, and employer contributions. If a newer version is scheduled, the editor opens that version. Check the effective month and enter a reason before saving. Use **Salary structures** for employee exceptions and **Statutory policies** for branch PT slabs. Capture a fresh draft to include changes in payroll.

Open **Payroll Dashboard** and choose the payroll month. Start with attendance or resume the saved run using the main action. **Process Payroll** groups the available steps into **Check inputs**, **Calculate pay** and **Review & pay**. Adjustments are optional. Use **Payroll Settings** for salary and tax defaults, working time, payment files and filing tools. Access depends on your organization permissions.

1. **Salary Management** shows salary components effective for the chosen month. Use employee actions to add a structure, revise fixed pay or check history. Another authorized person must enter your own salary.
2. **Process Payroll** keeps the monthly steps together. Select the month, check branch attendance and salaries, and enter optional adjustments. For an open month, **Save monthly draft** captures the current inputs only. For a completed month with no draft, choose **Prepare payroll** to capture the organization-wide inputs and open payable days together. A blocked worksheet rolls back this capture. Existing drafts can be resumed. Attendance, assigned weekly offs, holidays and configured hours determine payable days automatically. Select paid or unpaid only when that treatment applies to all approved leave in the run. The default leaves pay treatment for individual review. The worksheet opens on **Exceptions**. A different authorized reviewer can use **Approve all eligible** across all pages after inspecting the batch. Self-review, changed calculations and manually adjusted lines are excluded. Older open worksheets can use **Calculate remaining** without replacing previous entries. Submitting or reviewing a line advances to the next eligible record unless you uncheck the option. **Lock attendance & calculate** opens a preview. Save it to continue to statutory review where supported, then submit for separate approval. A branch filter only changes the records displayed. It never limits a payroll run.
3. **Loans & Deductions** links loan schedules, employee plans, advances and one-time recoveries. Approved scheduled deductions are already included in payroll. Do not enter them again as manual adjustments.
4. **Payroll History** contains submitted and locked runs. Open a locked run to check payment reconciliation and payslip publication. These are separate authorized actions.

The employee pay summary uses saved figures. Before submission it shows the balance before statutory deductions. A submitted run shows proposed net pay until separately approved. The guide reports recorded progress and the existing services still check current sources, approvals and permissions on every change. Statutory policies remain under Settings.

For staging, production cutover, recovery and owner sign-off, use the [production deployment plan](docs/12-production-deployment.md).

## Local development

Use Composer and PHP with the MySQLi extension for XAMPP local development. The Composer manifest pins CI4 4.7.7 and Shield 1.5.0. From the repository root:

1. Run `composer install` using the committed lockfile, then `php tests/release-dependencies.php` to check the installed versions and references.
2. Start MySQL in XAMPP and create a dedicated empty database named `newroot_hrm` in phpMyAdmin with the `utf8mb4` character set. Copy `env` to `.env` if it does not already exist, then set the connection fields below to match your local credentials.
3. Run `php spark migrate --all`, then `php spark hrm:demo-employee`. The latter prints a generated login for a synthetic employee and runs only in development.
4. Run `php spark serve --host 127.0.0.1` and open http://127.0.0.1:8080/. Sign in with the generated account, tap in, then tap out with or without a work summary.

```ini
CI_ENVIRONMENT = development
app.baseURL = 'http://127.0.0.1:8080/'
app.indexPage = ''
database.default.hostname = 127.0.0.1
database.default.port = 3306
database.default.database = newroot_hrm
database.default.username = root
database.default.password = ''
database.default.DBDriver = MySQLi
database.default.charset = utf8mb4
```

On the XAMPP installation at `D:\xampp-8.2`, use its PHP executable for both Composer and Spark. From the project folder in Command Prompt, install dependencies, set up `.env` as shown above, then migrate:

```bat
D:\xampp-8.2\php\php.exe C:\ProgramData\ComposerSetup\bin\composer.phar install
D:\xampp-8.2\php\php.exe spark migrate --all
```

Run the migration after Composer completes successfully. If Composer cannot resolve `repo.packagist.org`, retry the install from a terminal with network access. The example assumes an unmodified local XAMPP account with an empty password. Use your actual database credentials if they differ. Leave the table prefix consistent once a database has been migrated.

The optional `hrm:smoke-attendance` command uses a separate disposable SQLite database whose name ends in `-smoke.sqlite` and two freshly generated demo employees. The standard XAMPP setup above uses MySQL. Configure Apache or another production server with `public/` as its document root. HR and branch manager grants currently provide access to assigned branch records. Additional HR and manager workflows, schedules, attendance exceptions, leave and payroll remain in the full application scope.

Run `php spark migrate --all` before opening **People → Attendance & leave → Attendance month-end**. Select a branch and month to reconcile recorded attendance and outstanding requests. Eligible reviewers can record or reopen a review with a reason. See [month-end review verification](docs/05-delivery-testing.md#dashboard-development-backlog).

For **Missing Tap Out**, use **Resolve Tap Out** in month-end or the attendance session list. Check the local Tap In, enter the actual same-day Tap Out and give a reason. **Correct times** adjusts a completed session. HR covering both the recorded and current employee branch can use **Save correction** to apply the change immediately. Other staff submit for independent approval. **View correction** opens an existing request. HR can decide their earlier staff submissions in Attendance corrections. The original punch is retained. Recheck month-end after correction. Deploy the staff submitter migration before the application update and retain the column for audit history.

Run `php spark migrate --all` before opening **People → Employee records → Performance reviews**. HR can rate employees, override the proposed increment, and approve within their assigned scope. Custom roles need Employee View and Submit ratings to rate, and Payroll Inputs and Decide yearly increments to approve. An eligible rater can explicitly select themselves in **Approval by**. Reviewers can approve, return for changes where available, or reject. Rejection closes the review without changing salary. Salary amounts and percentage overrides require Payroll Inputs access. See [annual performance verification](docs/05-delivery-testing.md#annual-performance-and-increments).

## Super Admin

Run `spark migrate --all` against the existing development database to apply the administration migration. Keep your existing database prefix.

```bat
D:\xampp-8.2\php\php.exe spark migrate --all
D:\xampp-8.2\php\php.exe spark hrm:grant-super-admin admin@example.test
```

Replace the example address with an existing active account. To create a separate administrator account on XAMPP, run the following with the intended address. The create command prompts for the password. If the account already exists and is inactive, start at the activation step.

```bat
D:\xampp-8.2\php\php.exe spark shield:user create -n superadmin -e admin@example.test
D:\xampp-8.2\php\php.exe spark shield:user activate -e admin@example.test
D:\xampp-8.2\php\php.exe spark hrm:grant-super-admin admin@example.test
```

Sign in with that email and password to open the platform dashboard. Create the tenant on **Tenants**, then create the organization on **Organization directory**. Under **Organization admins**, create an invitation for that organization.

Share the one-time code and the `/invitation` page address privately. The code expires after 48 hours. Users with existing accounts sign in first and then redeem the code. In **My organizations**, an Organization Admin adds branches and invites HR and branch managers from **Users & access**. For a new employee, save the name, work email and branch under **Employees**, then create the invitation from the saved details. Acceptance links the account and activates the employee record. The workspace also includes departments, designations, the default time zone and custom roles for branch, employee, master and settings permissions. Platform Super Admin appoints Organization Admins separately for each organization. Existing HR and branch manager grants retain their scoped access. Archiving a branch or organization suspends access to the affected workspace and attendance while retaining records.

To email invitations automatically, open **Super Admin → Delivery settings → Configure SMTP** after migrating. Save the sender, send a test to yourself and then enable invitations. [SMTP setup and announcement delivery](docs/10-operations-delivery.md#outgoing-email)

**Remember me on this device** is optional. On a private device, select it to restore access after the browser session expires. Everyone signs in again on the first day of each month at midnight India time. Signing out or changing your password or sign-in email revokes remembered access across devices.

Organization Admins verify their email once per browser each calendar month in production. Signing out ends automatic sign-in but keeps that browser verified. Without **Remember me**, enter your password again when the session ends. A new browser, cleared cookies, or a changed password or sign-in email requires a fresh code. The next monthly code is requested during sign-in on or after the 1st. Platform Super Admins and other roles keep the existing email challenge at each password sign-in.

Verification codes expire after five minutes and can be used once. Configure an HTTPS base URL, working SMTP sender and a stable `encryption.key` of at least 32 random bytes before production sign-in. Local development uses password sign-in. Run `php tests/admin-smoke.php` with SQLite3 enabled to verify the administration workflow in memory. This test is separate from the MySQL development database.

### Forgot password

Select **Forgot password?** on the sign-in page and enter your sign-in email. Use the eight-digit code in the same browser or installed app within ten minutes. If you request another code there, use the newest one. After choosing a new password, sign in normally. Other sessions will require a fresh sign-in, including devices with Remember me enabled.

Recovery uses the server's CodeIgniter SMTP configuration (`email.protocol = smtp`, SMTP host, port, encryption, credentials and sender). The separate invitation and announcement profile does not control password recovery. No new database table or scheduled job is required.

## Project documentation

In the Employee directory, open the employee’s three-dot menu for five shortcuts based on the record and your permissions. The last item, **More actions**, opens the full employee page, as does selecting the employee’s name. The summary shows the home branch, reporting manager, joining date, length of service and status. Tabs cover employment, personal details, attendance assignments, additional work branches and account setup. Authorized staff also see document expiry totals and the effective salary structure. Use the action menu to open the underlying documents, payroll and private records. Onboarding records use the same page for invitations and setup.

The Organization Admin **Employees** page is the UI standard for record screens. It uses the shared page heading, a primary Add action, a record toolbar with counts and view controls, a collapsed Filters panel, and centered record forms. [Record screen conventions](docs/08-product-reference.md#record-screen-standard)

Run `php spark migrate --all` to add branch location details. In **Configuration → Branches → Branch directory**, enter an optional office address and Google Maps link when adding or editing a branch. List and Cards show the address and can open either the shared map link or a Google Maps search for the address. In **Attendance location**, **Use branch map link** loads the pin into the editor when the link identifies a precise point. Confirm the location and radius before saving attendance settings. Keep the additive columns when rolling back the application.

Employee directory List and Cards show the newest records first, using the original creation or import date. Activation and later edits keep that order. Records without a creation event appear last, ordered by descending record ID.

Employee cards use a full-height portrait beside the employee name, number, designation, and work email. A default portrait appears until a photo is saved. Employees can upload or replace their own photo from **My profile → Update photo**. The card also shows the home branch, department, reporting manager, length of service, and account or employment status.

Employee details show the portrait, status, and Edit action above the profile tabs. The action list sits to the left of the tabs on desktop. On phones, use **Employee actions** beside Edit to jump to the list below the profile.

List and Cards use the same status labels and colors. Active is green, ready to invite is blue, pending invitations and notice periods are amber, expired invitations and exits are rose, and inactive records and cancelled invitations are slate.

In **Configuration → Branches → Holiday calendar**, use the month view to select a date and add a holiday or event for the company or one branch. Holidays feed leave and attendance. Events are informational and can be edited or archived by an administrator with leave management permission. Run `php spark migrate --all` to add calendar-event storage.

Run `php spark migrate --all` before using the attendance and leave selectors. Under Configuration, use the dedicated master pages for Shifts, Weekly off patterns, Attendance policies and Leave policies. Assign them in step three of Add employee or Edit. Existing records start unassigned. These assignments identify the current setup. Automatic attendance classification and leave calculations are separate workflows. For rollback retain the additive columns and deploy the earlier code, or use a forward migration.

On a pending employee record, open **Payroll → Add starting salary** or **Edit starting salary**. The same action is available under Compensation. It saves the amount and effective month without changing the employee profile or invitation.

Run `php spark migrate` for the 29 December 2026 employment and login migration. **Complete setup without login** activates a full employee record, counts one active seat and transfers saved setup, including starting salary. No login, grant or invitation is created. HR can then use **Payroll → Salary structure and history** and the other authorized employee menus. **Create invitation** is optional. Acceptance links the verified account without duplicating the employee or salary. A pending invitation can also be accepted directly as before. Preserve nullable employee account IDs on rollback and use a forward migration.

Employee emails and nonblank mobile numbers must be unique across all branches in an organization, including pending hires and inactive employees. Email comparison ignores case. Mobile comparison ignores formatting and recognizes local and international formats for India and Bangladesh. Emergency contacts may be shared. Existing records are not changed automatically.

Under Employees, review the five onboarding steps and save the record before creating an invitation. View profile shows saved details during account setup and after activation. Enter one distinct task per line and tick completed items when editing. Renaming a task starts it as open. Attendance and leave notes record setup instructions. Policy assignment and balance calculations require separate workflows.

Run `php spark migrate --all` for employee numbering and pre-invitation setup. Leave the employee number blank to assign the next available number when saving an unnumbered record. Imports also assign numbers automatically. **Configuration → Settings → General settings** has an optional prefix such as `NR-`. Numbers are unique within an organization across pending and linked employees. Saving a blank field or changing the organization prefix preserves an already assigned number. Use the Employee Directory filters to find records by number, name, branch, department, designation, or status.

In **Configuration → Settings → General settings**, set the default contracted hours per week and manage additional allowed values and employment types with the add and remove controls. The employee form offers these choices. New employees use the default unless HR selects another option, and imports use the default. Existing employees keep their recorded hours until explicitly updated, and changes appear in Employment history. General settings also links to the available branch, organization, work and leave configuration. Run `php spark migrate --all` before saving these settings.

**Length of service** in the Employee Directory shows elapsed calendar years and remaining days from the saved joining date to today in the branch time zone, or to the recorded exit date for an exited employee. Future joining dates show **Not started**.

Under **People → Employee records**, **Future starters** lists upcoming joining dates from active records and saved onboarding. **Leavers** lists employees with a recorded exit who have yet to be rehired. **Probation reviews** shows open and confirmed reviews. Authorized employee administrators can confirm or extend probation after the saved start date. Both decisions require a reason and are recorded in employment history.

Authorized staff can upload private PDFs and schedule dated work assignments before an employee accepts their invitation. Activation transfers the employee number, files, and dated schedule to the linked employee in the same transaction. A live invitation binds the work email and branch. To roll back the application, retain the additive tables and settings column.

Run `php spark migrate --all` for private employee records, document categories and expiry, and bulk assignment changes. Configure a stable `encryption.key` from the environment secret store before adding bank or identity records or uploading new employee PDFs. Only generate a key in a fresh environment without an existing one. See [employee controls and delivery checks](docs/05-delivery-testing.md).

The Employee Directory includes per-record Offboarding, Work branches, Employee photo, Employment letters, and Payroll profile and payslips actions. Use the four additive 12 December migrations before opening these screens. Excel imports use PHP Zip and SimpleXML. Photo uploads use PHP GD. Employees find shared documents, expiry reminders, employment history, and published payslips under Self-service. See the [employee workflows and verification](docs/05-delivery-testing.md#employee-offboarding-documents-and-payroll-inputs).

Use **Configuration → Settings → Leave defaults** to choose which regularly eligible leave types employees can request during probation. An overdue or extended review keeps the restriction in effect until confirmation. Branches can inherit the organization rule or set their own.

Use **General settings → New employee leave balances** or **Leave types → Default opening days** to set optional starting days for active balance-tracked leave types. The **Attendance & Leaves** onboarding step shows these defaults. An employee administrator with organization-wide leave setup access can change them for one employee, including a pending invitation. The saved days are posted once to the joining year when the employee is linked, or to the branch’s current year if the joining date is blank. Existing employee balances and recurring accrual rules are managed separately. Apply migration `2026-12-16-000009` before using these fields.

Under **General settings → Leave renewal and carry-forward**, open a leave type's rule to set an annual grant or monthly accrual. Use **Carry-forward** to turn year closing off, move unused days up to a cap, or expire unused days. Automatic posting and automatic year close are separate opt-ins for these default rules.

After migration `2026-12-28-000001`, use **Leave setup → Policy rules** to configure dated overrides for a leave policy master. Choose the policy and date, select **Show rules**, then **Edit policy rules**. Assign the policy on an employee record or dated work schedule. Work defaults select a policy for new starters. Policy descriptions remain explanatory text. To remove an override, choose the inherited option or clear the numeric limit and save a new revision.

Run `php spark hrm:leave-run <company-id>` daily for future assignments, policy renewals, completed monthly credits and year close. Explicit policy grants and capped or expiry rules opt into this job. A new annual assignment grants the full allowance once if there is no existing opening, annual or monthly credit for that type and year. Use a reviewed balance adjustment for a previously credited year. Policy-specific monthly or disabled grants suppress the default onboarding credit. A policy does not rewrite approved leave or erase balances.

In an employee’s **Offboarding & assets** page, assign company assets by tag and record returns. The asset list is available before notice, and outstanding assignments block clearance and exit. Run `php spark migrate --all` before opening the updated offboarding page.

The Offboarding summary links to outstanding assets and shows clearance progress alongside notice dates. During notice, the page shows remaining date, clearance, asset, and attendance requirements before offering **Record exit**. For an employee who has left with an open session, use **Tap Out** in **Before recording exit** to record the actual end time and reason. Authorized staff close the session and any open break immediately. If a checkout was previously submitted from Offboarding, the form prefills its details and preserves the old request as Superseded when the session closes. Confirming exit deactivates the employee, revokes their grants in the organization, and cancels pending invitations for their account there.

**Offboarding history** shows saved reasons for notice, clearance, Tap Out, asset and exit changes. View assignment and revocation reasons in **Work branches** and open **View details** in **Training history** to see recorded assignment, progress and completion reasons. Use **Audit history → Change reasons** to find administrative reasons by module, actor, branch or date. The view applies the user's organization, branch and module permissions. Confidential case notes and other protected content stay on their authorized records.

Use **People → Employee records → Training & qualifications** to open the course catalog, assign courses and track overdue training or certificates expiring within 30 days. Employee details links to **Training history**, where authorized administrators can manage assignments and record verified completions. Employees see their own records in **My training**. Apply migration `2026-12-13-000005` and configure employee record encryption and the production upload scanner before uploading evidence.

The employee’s Training history includes shortcuts for overdue assignments, certificates expiring within 30 days and expired certificates. Completed assignments with a saved PDF offer a direct evidence download.

Employees use **My confidential cases** to submit a concern, add a PDF, and track its status. **People → Confidential cases** opens **Shared queue** by default for HR in scope and users granted **Review confidential cases** through a custom role. **Assigned to me** and **Case assignment** appear only when the user has older cases in that queue. Search and status filters do not hide these tabs.

Run `php spark migrate --all` and configure the existing encryption key and private upload scanner before collecting real cases or evidence.

From an employee’s details page, open **Employment history** to see a timeline of assignments, promotions, schedules, probation and offboarding. Use **Record promotion** to change the designation effective today and save a reason. Payroll Inputs permission also exposes effective-dated salary changes and deduction drafts. Run `php spark migrate --all` to enable recording advance payments already made outside HRM, with the payment date, amount and reference. A void preserves the original payment record and its correction reason in history.

The employment timeline groups entries by effective month. Use **Filters** to narrow it by event type or show scheduled changes only. Payroll entries and the Payroll filter are visible to users with Payroll Inputs permission.

**Profile requests** compares each requested value with the value saved at submission. The history shows pending requests first. Authorized reviewers can open a pending request to approve or reject it from the review dialog.

**Work branches** shows the home branch separately and lists current and scheduled assignments before past records. The summary counts link to filtered views. The end date is inclusive. A blank end date creates an open-ended assignment.

After statutory reconciliation, open **Final payroll** from the saved calculation. A separate reviewer verifies and locks the run. Authorized staff can release printable payslips, export the payroll register, record a confirmed external settlement and draft an adjustment linked to the original run for a later month. Apply the final payroll and adjustment migrations with `php spark migrate --all`. See [payroll workflow and release gates](docs/07-india-payroll-baseline.md#final-payroll-runs).

Use the [payroll delivery guide](docs/09-payroll-delivery.md) to configure approved automatic calculations, bank upload layouts and statutory filings.

Use [payroll production acceptance](docs/11-payroll-production-acceptance.md) for the independently calculated India test case, owner approvals, and the Bangladesh calculation, bank file and settlement workflow.

Use the [operations and payroll delivery guide](docs/10-operations-delivery.md) for field duties, expenses, scheduling, overtime, operational reports, announcement delivery, Stripe subscriptions, exit settlements, salary loan corrections, arrears, and Bangladesh payroll workpapers. It covers the migrations, provider setup, tests, and release requirements.

Run the attendance location migration, then open **Configuration → Branches → Attendance location**. HR can manage assigned branches. Organization Admins and custom roles with **Manage branch attendance radius** can manage the organization. A branch starts with the check off. You can save a pin while the check is off and reuse it from **Saved branches** in the employee location editor. Set a radius in kilometres when enabling the check. Employees need browser location permission and a secure connection for restricted taps. For phone testing over the LAN, use a trusted HTTPS URL. [Attendance radius verification](docs/05-delivery-testing.md#branch-attendance-radius)

Use **Employee locations** on the same menu, or **Attendance locations** in an employee’s directory actions, to add approved individual locations. Paste the employee’s shared map pin or coordinates. For a short Share link, choose **Set pin**. In local development, **Find address** searches public or test addresses through Photon after you click it. For an **Area match**, move the pin to the exact location. For private addresses, configure the approved provider or use the shared pin. **Map options** has search sources, manual coordinates and radius testing. Enter a location name, radius and reason, then check the red circle. Open **Availability** to disable the location or restrict it to specific dates. Select **Save employee location** when ready.

Paste a full Plus Code in the same field to place its pin. For a short Plus Code, include the locality and postcode and choose **Set pin**. The configured private provider looks up the locality. In local development without a private provider, the app can use the public Indian PIN code as a reference for a short code with at least four characters before the `+`. Confirm the red circle against the intended location before saving.

Set `attendancemaps.geocoderUrl` to an approved Photon endpoint to enable full address suggestions in the editor. Use `http://127.0.0.1:2322/api/` if your private Photon instance is running locally. **Saved branches** shows available branches with their directory addresses and pin status. Filter by name, address or postcode. After selecting a branch, review its address and open the exact draft pin with the Plus Code link below the map. Moving the draft pin clears the branch reference. A branch without a pin shows **No map pin saved**. In development, **Public places anywhere** searches public landmarks with the Photon demo. Use Down Arrow and Enter to select a suggestion by keyboard. Personal centres use the existing employee encryption key. [Employee locations and map verification](docs/05-delivery-testing.md#employee-locations-and-map)

Run `php spark migrate --all` for work location requests and dated employee locations. Employees can use **My attendance → Submit work location** to send a pin. Authorized HR staff open **Employee locations → Work location requests** to review it, choose a radius, and approve or decline. **Test radius** compares a sample position and reported accuracy with the proposed radius before saving. Address search can be refined by city and postcode. Temporary locations apply on both selected dates and expire at the start of the following day in the saved home-branch time zone. HR sees expiries due within 14 days.

The employee’s Attendance locations summary links to enabled and scheduled locations and to requests awaiting review. Saved location filters leave the pending review list visible.

Branch attendance locations and pending employee work location reviews show a clickable Plus Code in List, Cards, and the editor. Select it to open the recorded pin in a new Google Maps tab. Opening the map leaves branch settings and review decisions intact. Branches without a saved pin have no map link.

An address entered in the location editor is encrypted with the pin and displayed in List and Cards. Each visible saved employee location shows a Plus Code calculated from its pin below any entered address. Select the Plus Code or Google Maps address to open the exact saved pin in a new Google Maps tab. When a Google Maps browser key is configured, the page sends the pin coordinates to Google and displays any returned street address or Plus Code in that spot with Google Maps attribution. The calculated Plus Code is available when the lookup is unavailable. The display leaves the saved address, pin and radius intact. For live lookups, enable billing and the Geocoding API in the Google Cloud project and allow the API on the browser key. [Google’s geocoding setup](https://developers.google.com/maps/documentation/javascript/geocoding) and [Geocoding API policies](https://developers.google.com/maps/documentation/geocoding/policies)

**Add employee location** uses Google Maps for its live map. Set `attendancemaps.googleMapsBrowserKey` in the deployment environment to a Maps JavaScript API browser key restricted to the HRM website. For local testing, include the local origin, such as `http://localhost:8080/*`. Set `attendancemaps.googleMapsId` to the approved map ID when available. If Google Maps is unavailable, the modal offers search, pasted pins and manual coordinates. Other location editors can fall back to Leaflet and OpenStreetMap. [Google’s Maps JavaScript API key setup](https://developers.google.com/maps/documentation/javascript/get-api-key)

Read [requirements](docs/01-requirements.md), [architecture and data](docs/02-architecture.md), [business rules](docs/03-business-rules.md), [security and operations](docs/04-security-operations.md), [delivery and tests](docs/05-delivery-testing.md), and [open decisions](docs/06-decisions.md). [AGENTS.md](AGENTS.md) contains repository instructions. The client brief is preserved at [client-brief.txt](docs/client-brief.txt).

Use [product references and workflow blueprint](docs/08-product-reference.md) when designing screens and workflows; it translates patterns from Zoho People and greytHR into this application's requirements.

The [PeopleApps feature inventory](docs/09-peopleapps-feature-inventory.md) maps its dashboard and visible modules to the New Roots development backlog.

## Daily work and tasks

Run `php spark migrate --all` to enable **Team tasks**, **Projects**, and **My tasks**. An Organization Admin or authorized branch manager can assign a task to an active employee, choose a due date, and optionally pick a project in the employee’s assignment branch. Employees record progress, blockers, or completion from **My tasks**. A different authorized manager can mark the outcome reviewed or return it for follow-up. The Planner shows work due on the selected date.

From **My attendance**, employees can link their recorded task updates at Tap Out. The optional summary and any task links save with the checkout. The links preserve the submitted outcome when the task changes later. See the [Daily Work verification](docs/05-delivery-testing.md#daily-work-and-tasks).

Client decisions of 9 December 2026 override conflicting original brief text: phase one covers the complete requested application as a responsive desktop/mobile web application, attendance uses Tap In and Tap Out without biometrics, access is permission-based, and India is the default country. See [payroll baseline](docs/07-india-payroll-baseline.md). The original brief is historical, not authoritative where it conflicts.

Statutory applicability, rates, bank formats and production payroll require independent verification before real use.

### Workforce planner

Open **Work & scheduling → Planner**. Week and Month show expected on-site coverage for the current active workforce, grouped by current home branch and department. A gap is a scheduled shift or half shift lost to approved leave, approved remote work, scheduled field duty or recorded absence. Holidays and weekly offs are excluded. Shift assignments and roster overrides are evaluated by date. Field duties reserve their inclusive dates. This is an estimate against the roster, independent of payroll and minimum staffing targets. Days without shifts are neutral. Access to attendance and field duties is checked separately. Name and status filters apply to the employee list, while the agenda follows the selected date and branch.

Run `php tests/planner-availability.php` for synthetic calendar and coverage checks.

### Changing a linked employee email

An Organization Admin can edit an active employee’s work and sign-in email directly, including an employee with branch or organization-wide HR access. The employee keeps their password and roles. No new invitation is needed.

For shared or protected logins, the account owner signs in and opens **Account → Change email**. Confirm the new address twice and enter the current password. The change applies to the signed-in identity across all linked organizations. Other sessions require a fresh sign-in.

In **Employees → Edit employee → Personal Information**, update **Work and sign-in email**. For an existing difference, select **Use the saved contact address** to use it for both. Save once and sign in with the new email and existing password. Only authorized editors can make this change. The credential session format now includes the login email, so sessions created before this update require a fresh sign-in.
