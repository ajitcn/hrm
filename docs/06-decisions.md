# Decision and risk register

## Monthly payroll review tools

The checklist, pending counts, duplicate warnings and reviewer-selected comparison percentage add no new payment, approval, withholding or calculation rules. Imported inputs go through the existing draft writer and require ordinary review. A matching employee, month, category and amount requires individual review instead of a repeated sheet import. Historical branch figures use verified snapshots. Department reporting is explicitly current-assignment reporting. No new irreversible behavior or payment integration is authorized.

## Staff-assisted record updates

Staff leave submissions retain the submitting account separately from the employee. The submitting account cannot review its own submission. Existing entitlement, reviewer selection and approval rules still apply. Attendance batch proposals use the existing per-session decision path in one transaction. The published payslip archive contains printable documents from a single locked, published run and requires settlement access. This update introduces no payroll calculation or statutory rule changes.

## Monthly browser sign-in

Every role must sign in again on the first request from midnight on the first of each month in Asia/Kolkata. Sessions created before this change also require one fresh sign-in. Normal session expiry still applies. Remember me is off by default and restores access on a subsequent GET only until that fixed cutoff. Issue a token only after successful sign-in, including any email challenge. Rotate the validator on restoration without extending the deadline. Sign-out and changes to password or login email revoke remembered access.

For active Organization Admins, retain successful email verification in a separate signed, HttpOnly browser cookie until that same cutoff, regardless of the Remember me choice. It survives explicit sign-out and only satisfies the email step after password authentication. Bind it to the account, current credentials and active organization admin grants. Platform Super Admins are excluded even when they also have an organization grant. A missing or short signing key, missing or invalid cookie, or changed binding requires verification again. Request the next five-minute code during the first sign-in of the month. No scheduled email is sent at midnight.

## Client decisions — 9 December 2026

| ID | Decision | Status |
|---|---|---|
| D01 | India is default; retain multiple companies, branches and future country support. | Decided; company and branch data still needed |
| D02 | Phase one covers the complete application, responsive web on mobile and desktop. | Decided; prioritize delivery increments without removing scope |
| D03 | Latest stable CI4 at bootstrap, pinned and compatibility-checked. | Decided; infrastructure details remain |
| D04 | Users see others' details only through valid role and scoped permission. | Decided; detailed permission matrix remains |
| D05 | No biometric system; authenticated Tap In and Tap Out for attendance. | Decided; account login/logout remains separate |
| D11 | Client delegates standard payroll development choices; see [India payroll baseline](07-india-payroll-baseline.md). | Development defaults chosen; independent statutory and payment validation remains |
| D12 | Employee offboarding uses a recorded notice, a clearance checklist and an explicit finalization. Scheduled last working day and actual exit are separate. Authorized Offboarding Tap Out records an audited checkout directly. Confirming exit deactivates the employee, revokes their grants and cancels pending invitations in the organization. Rehire enables later access restoration. | Direct checkout and automatic organization access removal approved by the client. Validate the checklist during HR acceptance. |
| D13 | Additional work branches record a staff selection within the employee’s company. Home branch drives attendance scope and business date. | Development default for assigned branch visits |
| D14 | Employee document reminders appear in the signed-in workspace. Document sharing is per-record, and retention dates create reviews without automatic deletion. | Development default, with retention approval and scanner configuration before real uploads |
| D15 | Filing a payslip requires a reconciled payroll reference and review by a separate payroll administrator before publication. | Payroll inputs and distribution implemented, statutory and payment release gates remain |

## Offboarding attendance correction

When an employee has left with an open session, an authorized employee administrator with attendance review access can submit the actual end time and reason from Offboarding. A different authorized reviewer decides it through Attendance corrections. Approval closes the open session as a correction, preserving the original punches and locked payroll snapshots. The correction links the submitter, reviewer, and their reasons.

## Attendance location decision

On 12 December 2026 the client authorized an optional radius for Tap In and Tap Out. **D16** records the per-branch defaults: HR can manage assigned branches, and Organization Admins and explicitly authorized custom roles can manage the organization. Rules start off. A successful location check uses the recorded work branch and the current rule at each tap, with browser accuracy included in the radius check. This decision authorizes only location checks at the tap action.

**D17** extends the same decision to multiple named locations per employee and adds a map editor for branch and employee rules. An enabled employee rule makes location checks compulsory for that employee. A tap may match an enabled personal location or the enabled rule for the relevant work branch. Branches with their rule off do not satisfy an employee-specific check. A different authorized administrator must manage an administrator’s own personal location rules.

## Training decision

**D18** uses administrator-recorded completion with an evidence note or a PDF. Certificates with an expiry date require a PDF. Courses can set default certificate validity in calendar months, captured on each new assignment. An employee can see their own record, and a separate authorized administrator records any change. HR manages assignments and evidence for employees in scope. The shared course catalog is managed with company-wide training administration or the applicable custom course permissions.

## Confidential case decision

**D19** separates case intake from content access. New cases are available to HR assigned to the case branch or organization and custom roles with confidential review permission. Older assigned cases remain restricted to the active reporter and the current eligible assignee. Organization Admins can route legacy cases without reading their contents. Intake actors cannot assign cases to themselves or route cases they submitted. Closure is explicit and makes the case read-only. Organization owners define retention before collecting real cases.

## Employee opening leave defaults

Each active balance-tracked leave type can define optional starting days in half-day increments. A new onboarding record or import captures the configured values. HR in scope and an employee administrator with organization-wide leave setup permission can adjust the choices before an account is linked. A linked employee receives at most one opening credit per type in the joining year, or the branch's current year if the joining date is blank. Archived types are excluded at posting. Opening credits do not recur and are independent of accruals and request eligibility.

## Performance rating approval decision

An authorized submitter may approve a rating for another employee when they explicitly select their own account in **Approval by**. This requires employee access, **Decide yearly increments**, and **Payroll Inputs** for the employee's branch. The normal rating version and salary checks apply, and the approval audit records that the submitter approved it. The shared queue still requires a different reviewer. This exception applies only to the performance rating workflow. It does not authorize employees to rate themselves or change payroll run, statutory, or payment approvals.

An eligible reviewer may reject a pending yearly increment. Rejection requires a reason, closes the review for that year, retains the rating and proposed values in history, and produces no salary change. Use **Return for changes** when a revised rating is needed.

## Statutory payroll configuration decision

Under **D11**, the India configuration stage records company-wide PF, ESI and income-tax withholding policies and branch-specific professional tax policies. Separate preparers and reviewers record effective months and adjudicate replacements. Draft payroll preserves the selected policy versions as review evidence. The payroll and legal owners supply verified parameters and approve reconciled examples before they can affect final pay.

The statutory reconciliation stage records independently verified external amounts against a saved calculation and its policy versions. A separate reviewer approves each employee reconciliation. Employee deductions reduce the draft balance and employer contributions are tracked separately. Final approval and payment remain separate release decisions.

Final payroll uses one approved lock per company month, a separate payslip release, and whole-run confirmation of externally reconciled payments. Later financial corrections use source-linked inputs in open months. The client’s payroll and finance owners still approve production statutory calculation examples, bank upload formats, and the payment and filing process.

## Same-day shifts

The client requires same-day shifts across the application. New or edited shift hours must end after they start on the same branch-local date. New assignments and defaults must use same-day shift options. An older overnight shift remains visible for review. Replace existing assignments with a same-day shift if they still apply. Historical attendance, pending reviews and payroll snapshots retain their original evidence.

Employee Tap Out closes at midnight in the timezone saved on the session. A blocked attempt leaves the original session open and records an audit event. On My Attendance, the dated **Tap Out** action keeps the recorded Tap In and asks only for the actual finishing time and reason. The server combines the time with the original session’s work date and timezone. The general correction form still accepts both actual times. The system matches the request to the employee’s open session on the original local work date. After submitting a correction for the open checkout, the employee can Tap In on a later work date while HR reviews the request. A successful new Tap In releases the earlier active session slot and preserves its raw punches. HR approval assigns the effective checkout to the original date. Audit events identify the actor, session, work date and outcome. The employee’s reason and HR’s review note stay on the scoped request.

## Remaining implementation details and release risks

The [operations and payroll delivery guide](10-operations-delivery.md) records the development defaults. Field duties require independent approval. WFH allowance is measured in half-days, and floating holidays use calendar-year selections. Emergency work reports are due at noon on the next local date. Arrears use the locked payable allocation. Loan and exit workpapers use approved terms provided by the organization. Company-specific statutory terms and payment approval remain with their designated owners.

Tenant delivery profiles record subscription terms and requested channels. The platform operator controls plan enforcement. Live subscription charging and outbound messaging require the provider and release decisions in R07.

| ID | Item | Owner / timing |
|---|---|---|
| R01 | Identify actual legal companies, branches, staff and rollout sequence; no pilot sites were specified. | Client/HR before data import |
| R02 | Choose supported PHP/database versions, infrastructure, queue, storage, browser support and service providers. | Technical lead before bootstrap/integration |
| R03 | Define detailed role/permission and approval matrix, including shared HR and self-approval escalation. | HR/security during design |
| R04 | Define offline attendance or use manual correction during outages; browser offline timestamps are untrusted. | Operations before offline implementation |
| R05 | Verify India leave and payroll policy, effective statutory provisions, employer coverage, state rules and bank formats. | Payroll/legal before real payroll |
| R06 | Specify outstation, travel, costs, holiday work, overtime and additional country packs. | Operations/payroll during design |
| R07 | Define notifications, external integrations, future AI features and subscription billing boundaries and credentials. | Product/security before activation |
| R08 | Establish retention, access controls, backup RPO/RTO, incident owners, import mapping and recovery. | IT/security before production |
| R09 | Independently reconcile payroll examples and actual company data; complete UAT and release checks. | Payroll/finance before payment |

Record further decisions with wording, scope, effective date, owner and evidence. Delegated development defaults do not establish current legal rates or independently validate actual payments.

The implementation for R06 adds approved BDT policy calculation and workpapers, final review and lock, bank-file generation, external settlement recording, and filing evidence. Bangladesh payroll and legal approval is required before production use. For R05 and R09, the checked India fixture establishes arithmetic and file behavior; legal jurisdiction, employer policy, bank specification and actual employer sign-off are still required. [Payroll production acceptance](11-payroll-production-acceptance.md)

The implementation for R07 adds opt-in announcement notifications and Stripe-hosted subscription setup and status tracking. Production configuration requires provider approval, verified contacts and sender setup, and approved billing terms. [Operations and payroll delivery](10-operations-delivery.md)

The 16 December completion work adds signed-in workflow reminders, an 11:00 branch-local attendance follow-up, opt-in milestone visibility, private preset recognition, timesheet review, and policy acknowledgment. Official tax certificates are supplied by payroll owners and published by a separate reviewer. Tenant plan enforcement is voluntary and starts off. The seat count covers active employee records. The platform operator selects access to work, duties, expenses and training. Stripe status is informational for this access decision. [Operations and payroll delivery](10-operations-delivery.md)

## Implemented organization access

| Role | Workspace access |
|---|---|
| Platform Super Admin | Platform organization administration and appointment of Organization Admins. Organization data access requires a separate organization grant. |
| Organization Admin | Organization-wide configuration, employee administration, access grants, and access history. Platform Super Admin manages appointments and manual revocations. A recorded employment exit revokes the employee's grants in that organization, including Organization Admin. |
| HR, entire organization | Organization-wide HR operations, approval queues, access, and configuration. Company payroll and releases continue to enforce the applicable approval, audit, and payroll policy rules. |
| HR, assigned branch | HR operations and approvals for assigned branches, including employee records, invitations tied to onboarding, attendance, leave, confidential review, work, training, performance, expenses, helpdesk, employee payroll and private records, holiday calendars, and branch defaults. |
| Branch manager | Attendance review, CSV export, and Planner for explicitly assigned active branches. |
| Custom role | Explicit company-wide permissions. Managing organization grants, custom roles and access history requires Organization Admin or company-wide HR. |
| Employee | Own attendance and profile summary through their linked active employee record. Revoking their employee grant suspends self-service attendance. |

Organization Admins and company-wide HR can revoke and restore non-admin grants from Users & access. Access history records invitation, role and grant events for the selected organization. Branch permissions are evaluated per action, so an unrelated role in another branch cannot extend the HR grant. Company-wide configuration and access management, shared master edits, company payroll runs and platform management retain their scope and approval boundaries. Private record reveals still require an audited reason.

## Statutory policy and reconciliation approval

Organization-wide HR and Organization Admin with review rights may select Approved while creating a manual one-time payroll input for a different employee. The service records creation, submission and approval together, including an approval reason. Imported inputs and linked run adjustments retain their source workflow. A pending input sent for separate review still needs an independent reviewer.

Organization-wide HR and Organization Admin with preparation and review access may approve their own statutory policy proposals and India statutory reconciliations for other employees. The decision remains explicit and records the actor, reason, timestamp and self-approval audit flag. This exception does not grant branch staff company-wide rights, authorize editing personal pay, unlock prior payroll or release funds. Templates are editable reference data. The payroll owner must verify coverage and the current rules before live use.

## HR self-review of attendance corrections

For staff-entered attendance corrections on another employee, the client now authorizes direct application by HR. An active HR grant must cover both the employee’s current branch and the recorded work branch. Save the request and decision atomically, including the actual actor and reason. HR can decide earlier pending staff submissions within that scope. Do not automatically approve the backlog. Other staff continue to require an independent reviewer. This decision does not change locked payroll, month-end sign-off or unrelated approval workflows.

The organization dashboard and Approvals inbox share one Attendance correction count. Include pending corrections from the signed-in employee in the same organization once, even if another reviewer is required. In that case show View request with the employee's own self-service link. Visibility in this list alone never grants decision rights.

The client approved an additional self-review exception for active employees with an active HR grant. They can approve or reject corrections submitted through their own attendance self-service. A branch HR grant must cover both the request's recorded branch and the employee's current branch. Company-wide HR covers both within the same organization. Other grants cannot extend HR self-review scope. The decision requires a reason and is flagged as self-review in the attendance audit.

Authorized HR can also finish their own pending staff corrections and legacy Offboarding Tap Out requests for another employee without a second reviewer. The same HR coverage of both branches is required at decision time. Record the reason and flag the decision as `hr_staff_decision`. New HR attendance corrections and Offboarding Tap Out apply directly. Opening an older request never changes attendance.

## Automatic branch payroll readiness

At the first instant of the next branch-local month, a full report with no unresolved exceptions is ready without an attendance review receipt. Evaluate the status on access and during payroll reconciliation. Do not create an approval or attribute one to a user. Preserve explicit reopen holds and historical review receipts. Re-evaluate changed evidence and invalidate stale worksheets without rewriting locked payroll. An empty branch has no branch exceptions but cannot supply verified absence evidence. Employee payable-day checks and final approvals remain separate.

## Assigned leave policies

An effective policy uses active Leave Setup types. Its explicit eligibility, probation, request limits and floating quota take precedence over inherited leave defaults. General ineligibility blocks probation access too. Requests retain the submission-date rule and floating holidays use the event date. Existing requests and approved leave are preserved. The most recent effective leave assignment wins, with a dated schedule taking priority on the same day.

For a tracked type, an explicit annual allowance replaces the onboarding default, monthly accrual starts after a complete month, and exclusion blocks new credits. Existing opening, monthly or annual credits prevent a second annual grant in that year. Changes to an already funded allowance require a reviewed adjustment. A midyear assignment with no such credit grants the full configured annual amount. Scheduled carry and expiry retain the year-close protections and cannot retroactively activate for a midyear change. No statutory or example allowances are seeded. Existing policies without configured rules continue to inherit their previous behavior.

## Minimum working hours

Contracted hours are an optional alternative to fixed durations. For each date, use the weekly hours and weekly-off pattern in force that day. Divide the rounded weekly minutes over scheduled days in that Monday–Sunday week. Allocate leftover minutes to the earliest workdays. Holidays and leave do not increase other days' targets. Round percentage cutoffs up to whole minutes. The suggested Present and Half-day percentages are 100 and 50. On approved half-day leave, halve both the contract target and the Present requirement, rounding up.

Report shortfall and excess separately against each finalized eligible day's target. Never net one against the other. Missing or unusable contract data requires verification before including those days in payroll. Existing day allocations determine absence deductions. Extra hours do not authorize overtime pay and shortfalls do not trigger an additional hourly deduction. New attendance locks retain daily comparisons. Do not backfill previous locks.

Work defaults store an optional effective-dated pair of minimum durations in minutes. Existing settings stay disabled until enabled. Branches inherit the pair together or set their own pair or disable it. The suggested 04:00 and 08:00 cutoffs are configurable. Compare completed work against inclusive cutoffs after shift end, or after local day end for punches without a known shift. Sum intervals after approved corrections and recorded breaks, excluding gaps. Pending corrections and open or invalid sessions cannot cause a short-hours deduction.

For eligible workdays, Present, Half-day and Absent correspond to zero, one and two unpaid absence half-units before payroll review. On approved half-day leave, meeting the Half-day minimum satisfies the remaining work requirement. Otherwise only the uncovered half is absent. Payroll determines whether the leave itself is unpaid. Full leave, holidays and weekly offs are exempt. Preserve outside-employment dates, independent worksheet approval and locked snapshots.

### Employee work and sign-in email

An active Organization Admin grant in the employee’s tenant and company permits a direct email change through Edit employee, including for branch HR and organization-wide HR. An HR grant on the target account does not require owner action. A login shared across organizations or carrying an administrator role retains its owner-only protection.

The owner can change their own global Shield login under **Account → Change email** after confirming their existing password. This operation never accepts a target user ID. The existing employee editor restrictions remain in effect. The transaction verifies the new identity mapping, unchanged password hash and removal of the previous login before committing. The audit excludes both addresses and credentials.

## Employment without a login

HR with full employee administration in the branch can complete the HR record before sending an invitation. This is an explicit activation because it counts against active seats, posts opening leave and transfers the starting salary. Login remains optional. Only verified invitation acceptance can link the account through this flow. Never issue grants or create credentials on activation. Existing permission, branch, approval and payroll lock rules continue to apply.

Linked employees use the Shield email identity for work contact and login. Employee editors with invitation access may change the address for an active employee within scope. Branch-only editors cannot modify broader access. Shared, Organization Admin and platform administrator identities are protected. Keep invitation acceptance history intact. An existing contact override can be explicitly selected in the editor. Never automatically transfer a login to a previously stored contact. A change retains the password and invalidates credential sessions and remember tokens.

### Salary structure maintenance

Users with both employee administration and payroll input rights for their own branch may add and correct their own active salary structure and maintain its deduction settings. Record the actor and flag personal salary changes. This separate decision grants no new approval, payment, loan or bank access. Existing protected months and review restrictions remain in force.

## Single-level review and employee record updates

The owner approved one eligible reviewer for routine requests, direct HR changes within existing permissions and previewed bulk assignments. New leave submissions use one decision. The standard route permits the reporting manager with leave access or a reviewer authorized for both branches. A manager-only rule without an eligible manager falls back to standard review. Named reviewers remain exclusive. Existing two-stage rules use the standard route for new submissions. Saved requests, including their cancellation and escalation paths, retain their snapshots. The deployment setting `approvals.singleLevel` defaults to true. Restoring the previous routing model for future submissions requires setting it to false. No request history is rewritten.

Employee assignments keep their branch scope, audit reason and history. A branch transfer requires employee, user and branch administration across both branches. Schedule changes remain effective-dated. Approval and financial posting remain separate. There is no new self-approval exception or automatic payroll approval.
