# Product references and workflow blueprint

## Everyday workflows

In Employees, open the three-dot menu in List or Cards and choose **Change home branch**. Select an active destination, give a reason, review the employee and both branches, then apply. The transfer takes effect today under the existing branch transfer rules. The list keeps its filters, so an employee moved out of a filtered branch may disappear. Additional work branches and attendance locations are separate settings.

### Salary review

Open Payroll Dashboard and choose the business month. The monthly checklist links to authorized steps and reflects saved progress. Company-wide pending leave and attendance counts use the affected work dates. Unapproved inputs and possible duplicate groups are advisory. Review each reference. Counts can overlap. A saved amount before statutory deductions is not a final payment instruction.

Use One-time inputs → Monthly worksheet for keyboard entry. Filter by current branch, department, designation or employee. Review up to 25 employees per page before changing filters. Alternatively, use Import monthly adjustments and the Excel template for up to 250 rows. Each employee number appears once. Enter positive incentives, bonuses and authorized deductions with a reason. Overtime and recoveries still require the approved source. Only the latest preview in a session is available, for 15 minutes. Discard incorrect previews and correct errors before retrying. Saving creates individual drafts. Follow the existing submission and independent review workflow.

The saved summary separates unpaid leave from absence. Branch totals use the branch recorded with payroll. Compare runs by net increase, decrease or an optional minimum percentage for continuing employees with positive prior pay. The comparison identifies changes in recorded amounts. Verify reasons against the original entries.

Payslips & Payments lists employee counts, saved run net, payment and publication separately. Open a locked run for authorized exports. Department totals use the employee’s current assignment at export because the saved run does not contain department history. Decision history covers preparation, lock, payment recording and publication. Treat every downloaded report as confidential.

Choose a month in Employee Salaries or Process Payroll. Adjacent months keep the branch, employee search and status. Needs review combines missing salaries and other setup checks for linked employees matching the branch and search. Login not linked has its own filter. A branch selection limits the displayed records only. Payroll preparation still covers all branches.

The list distinguishes full-month estimates from saved payroll. Use the employee name for history and the row menu for corrections or revisions. The editor compares basic pay, housing and other fixed earnings with monthly fixed pay in minor units. Annual CTC is separate. This check is informational and the server validates every save.

### Other shortcuts

The organization dashboard shows pending attendance corrections in the signed-in user's approval scope. The employee dashboard shows personal pending requests and flags a missed Tap Out separately until a request exists. Counts refresh when the dashboard loads. Open the alert to follow up. Pause blinking keeps the number visible, and reduced-motion settings disable animation.

- Attendance by branch shows Tapped in, Tapped out and Clocked in first. Open More details on a branch to see additional statuses, leave and follow-up information.
- On the Organization Overview, use the section links below the counts to jump down the page. Attendance follow-up shows saved snapshots. Branch counts use the current register for each local work date. Select a nonzero count to see that branch and status across all employees in scope. Clear search and status keeps the branch and chart period.
- In Employees, use Filters → Order by to sort both List and Cards by employee number, name or creation date. Newest first is the default. Missing numbers and unknown creation dates appear last for their respective sorts.
- Open Search or press Ctrl+K to find pages and search the employee directory. Star frequently used pages. Recent pages and layout preferences are local to the browser.
- Under Employees, start a draft and optionally reuse a colleague's branch, department and designation. Use the profile's field links for job changes. For a shared bulk update, supply an XLSX with Employee Number in A1 and one employee number per row. Review the selection and proposed change before applying.
- In the attendance register, open the monthly grid. Select up to 20 eligible sessions for one branch and date when the same verified times apply. Give a reason and submit. Individual review rules still apply.
- Eligible staff can request leave from a linked employee's profile. Use the team leave calendar to check branch coverage. Employees can see balances when requesting leave.
- Payroll staff with settlement access can download a ZIP of printable HTML payslips after publication. Handle the archive as confidential payroll data.

Use the shared application layout and design tokens for new modules. The current interface also adapts the directory card and list patterns from [Odoo Employees](https://www.odoo.com/documentation/19.0/applications/hr/employees/departments.html) and the separation of attendance actions from record history found in [Odoo Attendances](https://www.odoo.com/documentation/saas-18.2/applications/hr/attendances.html). The Organization Overview uses compact links to scoped counts, grouped shortcuts, and a direct onboarding action for users with employee management access. Keep navigation labels and page controls consistent across devices.

Reviewed 9 December 2026. Use **Zoho People as the primary workflow reference** for attendance, self-service, leave and approvals, and **greytHR as a secondary reference** for employee self-service and the relationship between attendance and Indian payroll. These references describe public product documentation, not an inspection of private accounts or a claim of identical functionality. Build original screens and terminology, and follow New Roots decisions when behavior differs.

## Record screen standard

Use **Dark mode** in the topbar or on sign-in to switch the shared appearance. The browser remembers the last selection across the platform, organization, and self-service workspaces. Payslips, letters, and reports use that appearance on screen and retain their original print formatting.

The organization sidebar groups People pages under Employee records, Attendance & leave, Payroll, Work & scheduling, and HR services. Approvals stays directly visible for authorized users. Open Branch directory to add a branch. Employees can open My attendance directly from self-service and find related requests under Attendance & leave.

Work & scheduling pages share shortcuts based on the same access as the sidebar. Work Planner has a week strip, day navigation, and a shortcut to the authorized Shift Roster. Its schedule totals filter scheduled shifts, weekly offs, and unassigned shifts within the selected day, branch, and employee search. Tasks and field duties follow the day and branch. Shift Roster provides previous and next week links, with edits available on eligible future dates. Team Timesheets shows time worked and review status in List and Cards. Operations Reports keeps the selected report when filters are reset and exports the filtered data.

HR services groups HR Helpdesk, Announcements, and Expense Claims. Each register has List and Cards, status shortcuts, and closed-by-default filters. In HR Helpdesk, search by employee, branch, or a request reference such as HR-123. The status totals reflect the current search, category, and branch. Open a request by its subject to see the HR and employee messages, then return to the same queue filters. In Announcements, filter by title, target branch, department, type, or status. Open the title to preview the message and audience. Policy acknowledgments shows the recorded total and a searchable list of employees who acknowledged. In Expense Claims, search by title, employee, or claim reference such as EXP-123, and filter by branch, status, or the dates of current expense items. Claim details show itemized amounts and expose receipt downloads, review, and settlement actions according to the viewer’s permissions.

Approvals shows pending counts by request type across the reviewer’s authorized scope. Choosing a type keeps the current search and submitted-date filters. On mobile, the List view stacks the fields under each employee and keeps the Review action visible.

Confidential cases uses the same queue links for status counts within the selected queue. Selecting a status keeps the case-number or branch search. All queues show case metadata. Eligible reviewers open private case content and evidence from the case page.

New submissions enter **Shared queue** without an assignee. Access comes from an active HR grant for the case branch or organization, or a custom role with **Review confidential cases**. Organization Admin status alone does not confer shared access. An eligible reviewer can request information or record a resolution directly from Submitted, and cannot review their own submission. Existing submissions remain in **Assigned to me** and **Case assignment**, with their original assignment and access requirements. Permission changes are recorded in the organization audit. Review actions, evidence activity and legacy assignments are recorded in private case history.

Employees use **My work locations** under **Attendance & leave** to send a regular or temporary work location to HR for approval. Approved locations can be used for Tap In and Tap Out under the configured attendance rules. Daily WFH requests are hidden from the employee sidebar.

My work locations shows pending approvals beside approved locations on desktop and stacks those sections on mobile. Approved entries distinguish available, scheduled, expired, and disabled locations. Past requests and HR decisions are available in a separate disclosure. My Leave shows balance cards above request history and branch holidays, with a year filter for balances and holidays.

Use **Organization Admin → People → Employee records → Employees** as the reference in organization administration, platform administration, and employee self-service. Render collection headings and counts with the shared record toolbar. Place view controls and Filters on the right, with Filters closed on entry. Use the active count and keep server-side filter selections in bookmarkable URLs. Existing client-only filters apply to the records loaded on the page.

Platform Audit supports action search and an inclusive UTC date range. My Payslips supports filters for payroll year and document type, with effective months in MM-YYYY format. Both filters show the number of applied selections.

The Employees toolbar keeps keyword search visible and shows removable chips for applied filters. The Probation filter works in List and Cards and combines with employment status and branch. Status shortcuts retain the current search and filters, and their counts reflect those filters. On narrow screens, List rows label their stacked details, and Cards place the photo or placeholder beside the name above the full-width team and status information.

**Probation reviews** opens on **Under probation** and includes onboarding records once their probation starts. Records show probation start, review due date and calendar days remaining using the branch's local date. A review is overdue after its due date, and a confirmation stops the countdown. The **Under probation**, **Due today**, **Overdue** and **Confirmed** counts switch the records in List and Cards, keeping branch, employee search and date filters. **Open reviews** shows all pending stages and offers a separate probation status filter. The Confirmed view uses confirmation dates for its default date range.

**Future starters** includes every scoped employee or onboarding record with a joining date of today or later in the branch's time zone. Invitation and employment status are shown for context. Its date-window counts filter List and Cards and retain employee search, branch and joining-date filters. Pending onboarding records open directly from the directory row.

**Leavers** shows last working days for open notices and recorded exit dates for completed exits. **All leavers**, **Notice period** and **Exited** counts filter List and Cards while keeping the employee search, branch and date range. Each employee links to their offboarding record.

**Reporting Lines** shows active employees in reporting order in List and in employee cards. The employee's manager, designation, branch and active direct reports are visible in both views. Use the **Assigned** and **Unassigned** counts or filter by employee search, branch and reporting manager. Authorized editors can assign, change, or remove a manager directly from the three-dot menu. Removal requires confirmation. The reason is audited, the change appears in employment history, and the list retains its filters after saving.

Lists using the shared record search show a Reset shortcut beside Filters when a filter is active. A save that returns to the same list through the shared AJAX handler keeps the applied search and status.

**Access holders** lists current grants for linked employees. List and Cards show the employee number, account email, role, and grant scope. Search by employee name, number, or account email and filter by role or scope. The scope shortcuts count grants and preserve the search and role filters. Use the three-dot menu to change the role within its current scope or revoke the grant. Both actions require a reason. A role change records the previous grant as revoked and activates the replacement without an invitation. Platform Super Admin retains control of Organization Admin grants.

The **Revoked** tab shows when grants ended. Use **Restore access** to reinstate the original role and scope for an eligible employee. Restoration requires an audited reason and leaves other grants in effect. Grants that are no longer eligible show the reason in the list.

**Expiring documents** separates the Document expiry and Retention review queues. Expiry shows overdue documents and records due in the next 30 days, with a branch-local countdown. Both queues support saved List and Cards views, status shortcuts, and filters for employee or document, branch, and category. **Open documents** opens the employee’s private document page using the existing document permissions.

Use **Update expiry date** from the three-dot menu to change only the date. **Upload replacement** requires document upload and archive permissions. It keeps the title and category, saves a new private PDF, and archives the old record in the same transaction. Documents on legal hold cannot be replaced. Both actions require an audited reason and return to the selected queue and filters.

In **Bulk actions**, set the change details and select employees in List or Cards. Search by name or employee number and filter by home branch. The selection count follows the current page and switching between List and Cards keeps the selection. Preview compares current and proposed assignments with the effective date for each employee. **Back to selection** restores the previewed choices and reason. **Apply changes** confirms the batch through the shared AJAX form.

**Training & qualifications** has dedicated Assignments and Course catalog tabs. The organization queue shows overdue training and certificates expiring within 30 days or already expired. Search by course, employee name, or employee number and filter by branch, course, or status. The shortcuts use the current search, branch, and course. List and Cards show branch, due date, completion and certificate expiry, and open the employee’s Training history.

For open assignments, the three-dot menu offers **Update progress** and **Record completion**. The dialogs use the same reason, date, and evidence requirements as Training history. Both return to the filtered assignments queue after saving. Employees cannot manage their own training records.

On phones, expanded toolbar filters sit above the records. Selecting a date keeps the filters open until the user applies or dismisses them. After a same-page AJAX filter submission, focus moves to the refreshed results heading.

Pages opened from Employee Details use the same employee summary, record toolbars and centered editors as Training and Profile Requests. Summary links retain the selected employee, and the active page is highlighted. Use the shared three-dot menu for multiple actions on the same record, including probation decisions, notice and exit, and photo management. Shared collections provide List and Cards for record history, while Employment History retains its dated timeline.

New employees use the guided onboarding form. When editing a saved employee or onboarding record, jump to Personal, Job, Attendance & Leave, or Tasks and save directly from the selected section. Validation can take the editor to a field in another section.

Use a primary Add, Request, Invite, or Upload action next to the page heading, or in the relevant toolbar on a multi-record page. Link the action to an existing form via the shared centered editor. Keep normal routes, permission checks, CSRF, and the shared AJAX form behavior. Use tables or cards appropriate to the information and honor the stored view preference on pages that offer both. Dashboards, reports, and settings use the same workspace typography and spacing and show the actions applicable to their workflows.

Use the Branch directory’s three-dot popup for records with multiple actions in List and Cards. A record with one action shows it directly. Page headings and record toolbars show the primary action and group secondary actions in the same popup. Mark standalone action groups with `data-page-action-group` to use the same behavior. Keep Filters, view switches and form confirmation controls in their usual positions.

Use inputs with persistent labels and the shared field styles. Show full calendar dates as DD-MM-YYYY and month-only fields as MM-YYYY. Use the shared calendar picker and keep ISO values for form submissions, URLs, and storage. Keep checkboxes and radio buttons beside their labels, group related fields, and stack paired fields on narrow screens. Align table headers, row labels, values, and actions to the left. Put wide tables in a named, keyboard-focusable scroll region. Use the shared dialog for record edits, reviews and actions that need confirmation. Place long settings forms directly on their own page.

My profile starts with the employee photo, designation, employee number, home branch, joining date, and weekly hours. In-page links lead to employment, contact details, shared documents, and profile requests. The destination card is highlighted when the employee follows a section link. Employment shows the department, reporting manager, employment type, current schedule, and an expandable employment history. Personal and contact details show the employee’s saved work email, phone, address, date of birth, gender, blood group, and emergency contact. Profile requests show the fields involved and the review status. The section link displays the number awaiting review when a request is pending.

Self-service editors stay hidden until an employee opens them. The same editor opens as a centered dialog with JavaScript and as an inline form through its URL fragment without JavaScript. Leave and attendance correction history pair status text with consistent approval colors. Ordinary sidebar links continue to load full pages.

Master record pages, including Shifts, Weekly off patterns, and Attendance policies, use a table and cards backed by the same search, record count, and saved layout choice. Work defaults, Leave defaults, and Leave rules show the settings for the selected scope and date above their List and Cards revision history. The primary action opens a centered editor when the selected date can be changed.

General settings links to the work, leave, and payroll pages available to the current role. Define shifts, weekly off patterns, and policy records before choosing Work defaults. Define leave types and their opening allowances before setting eligibility in Leave defaults or renewal and approval routing in Leave rules. Post leave credits and Reviewer assignments handle individual balances and open requests. On dated settings pages, check the selected branch, date, and value source before saving a new revision.

Branches, Users & access, Roles, Holiday calendar, attendance locations, Access history, Leave types and Reviewer assignments use the same record toolbar. Invitations and Access grants have bookmarkable tabs. Holiday calendar includes a month grid with date-based creation and an annual list filtered by year, name, and scope. Branch and employee location directories, saved employee locations, and pending work location reviews use responsive List and Cards. The employee location directory links directly to pending and expiring records. Location actions open the shared map editor for the selected record. Overtime and Work from home use the same responsive record layout, with reasons visible when opening the request.

Floating holidays supports inclusive **From year** and **To year** filters in organization administration and employee self-service. By default, both fields show the current year in the applicable time zone. Clearing both fields and applying the filters restores that default. A single year boundary searches from or through that year. My Floating Holidays shows the employee’s active selections per displayed year and checks availability against the allowance effective on each holiday date. Leave defaults shows the allowance and its source for the selected branch and date. Use the centered defaults editor to set the allowance and **Manage floating holiday options** to open the list of published dates.

In **My Floating Holidays**, List and Cards show **Choose holiday** for eligible options and **Withdraw** for future selections. List keeps the Actions column visible and narrows it when the displayed page has no available actions. Both actions open a centered confirmation that identifies the holiday and the year of the allowance. The shared AJAX form keeps the year range and search after saving.

Post leave credits uses the shared List and Cards layout for its three posting actions. Each action opens the centered editor with the relevant period field and posting instructions.

Leave types and Employee balances have separate tabs. Both use the shared record layout and Filters control, and balance history uses the same List and Cards preference.

## Patterns to adapt

| Product reference | Observed pattern | New Roots implementation direction |
|---|---|---|
| [Zoho People attendance](https://help.zoho.com/portal/en/kb/people/employee-handbook-5-0/attendance/articles/attendance) | Check-in/out, attendance history, shifts and correction requests are grouped together. | A responsive Attendance page with Tap In/Out, today's shift and hours, history and correction request. A branch can enable a location radius under the client's attendance rules. |
| [Zoho People approvals](https://help.zoho.com/portal/en/kb/people/mobile/mobile-app-guide/articles/zoho-people-mobile-application-help-guide) | Approvers see categories of requests in one place and inspect details before deciding. | One scoped approvals inbox for leave, corrections, WFH, expenses and other requests, with clear status, reason and decision history. |
| [Zoho People self-service](https://www.zoho.com/people/welcome-guide.html) | Employees access their profile, leave, attendance, files and timesheets from a personal workspace. | A single employee home with relevant actions, work report, leave balances, requests and payslips, governed by permissions. |
| [greytHR employee home](https://www.greythr.com/help-ess-web/get-started-greythr-ess-portal/ess-home-page-guide/) | The home page surfaces attendance, request tracking, holidays and payroll information. | Put today's next action and status first; show pending requests and upcoming holidays without exposing other employees' private data. |
| [greytHR attendance and loss of pay](https://www.greythr.com/help-admin/payroll/manage-employee-lop-days/) | Attendance-linked loss-of-pay data appears in payroll, with a warning if attendance changes after calculation. | Show payable-day sources and flag stale draft payroll. For this project, approved locked runs remain immutable and later corrections become linked adjustments. |

## Screen and workflow blueprint

1. **Employee home:** lead with the current attendance state, Tap In or Tap Out, today's shift, tap times, and work totals. Put reminders and activity next, followed by leave, profile, and shortcuts. Tap Out records checkout directly and offers an optional work summary. Confirm successful server recording and make retries safe.
2. **Attendance:** show daily/monthly timeline with actual taps, breaks, calculated hours, status and pending exceptions. A correction request captures the proposed change and reason; the employee can track the outcome. Managers see only authorized branches.
3. **Leave and WFH:** show balances, policy and calendar before application; collect dates, half/full-day and reason; preview and submit; display approval steps and history. Prevent overlaps and duplicate ledger posting.
4. **Manager workspace:** present team attendance and branch coverage, pending reports and a unified approvals inbox. Every request displays employee, dates, reason, relevant context and prior decisions; enforce no self-approval on the server.
5. **HR workspace:** company/branch selector, employee lifecycle, shifts, policies, calendars, exceptions, reports and audit. Apply scope and field-level authorization consistently, including export and drill-down.
6. **Payroll workspace:** choose company and period, review locked attendance and missing inputs, enter approved adjustments, calculate a draft, inspect employee lines and changes, approve and lock, then generate authorized payslips and bank files. Show a stale-input warning before locking; post-lock corrections use adjustments. Do not show a payment as completed without evidence.
7. **Work and duties:** employees record task outcomes and pending reasons; authorized managers review work and assignments. Record home and work branch for cross-branch reporting without implying location verification.

Tap In uses green and Tap Out uses muted red on the clock button and recorded times in both themes. Show the label with the color and keep pending checkout and other review statuses distinct.

## PeopleApps workflow reference

Reviewed on 10 December 2026 in the existing browser session. The review covered [Settings](https://newrootshairclinic.peopleapps.in/Pages/LeftSegment/System.aspx), [Planner](https://newrootshairclinic.peopleapps.in/Pages/LeftSegment/CompanyPlanner.aspx), [Authorizations](https://newrootshairclinic.peopleapps.in/Pages/LeftSegment/Authorization.aspx), [Reports](https://newrootshairclinic.peopleapps.in/Pages/LeftSegment/Report.aspx) and [Employees](https://newrootshairclinic.peopleapps.in/Pages/LeftSegment/Employee.aspx). The employee dashboard was reviewed from the supplied screenshot. This records visible screens, field types and relationships. Calculation behavior and access enforcement in the reference app were outside the review.

| Screen | Observed structure | New Roots development direction |
|---|---|---|
| Earned Leave & Absence Settings | Location selector with a company-wide view. Separate inputs for daily hours, weekly work pattern, full-time hours, leave year, public holiday template, consecutive-leave limits, carryover in days or hours, comments and comp-off. | Extend the existing shift, weekly-off and policy masters with effective-dated work patterns and leave rules. Define company defaults and branch overrides. Validate units and show which policy applies to each employee. |
| Accruals | A dedicated rule list with an enable control and an empty state. | Add versioned accrual rules, period-based runs and a ledger showing grants, expiry, usage, adjustments and reversals. Review policy inputs before applying balances to real employees. |
| Authorization settings and inbox | Rules show company, location, department and job role. A separate inbox groups leave and other events, timesheets, logbook and expenses. The leave queue shows a request count, a date-range filter and an empty state. | Add scoped routing with named approvers, precedence and escalation. Show requests awaiting my approval separately from my own requests. Include reason, status and decision history. Enforce permission checks and prohibit self-approval. |
| Company and employee settings | Company settings group localization, planner visibility and organization-chart options. Employee settings group profile and documents, salary and bank details, shifts and absence, and timesheets and tasks. | Separate company defaults from access permissions. Enforce field-level privacy for profile, documents and finance. Give employees their own planner view and authorized managers a scoped team view. Keep authenticated Tap In and Tap Out under the current project rules. |
| Timesheet settings | Separate controls for recording time, assignments, required task and notes, and overtime. Related lists organize projects, tasks and task details. | Build work assignments and time reporting around existing daily work summaries. Use approved, effective overtime rules before passing overtime to payroll. |
| Planner | Shared date-based view for events and tasks with office, department and person filters and a clear-filters action. | Build a mobile agenda and desktop calendar for approved leave, public holidays, shifts and tasks. Limit team entries to the authorized scope and hide private leave reasons from general planner views. |
| Reports | Catalog separates monthly attendance summary and detail, employee leave opening and closing balances, shift detail, and assignment reports. | Prioritize attendance summary and detail, then the leave reconciliation report. Reuse date and branch filters across rows, totals and exports. Document each metric and its calculation inputs. Keep financial reports under separate permissions. |
| Employees and dashboard | Directory offers quick and advanced filters. The supplied dashboard shows the employee’s profile summary, Tap In and Tap Out, team attendance, approvals and balances by leave type. | Keep the shared New Roots workspace and extend the current employee directory and dashboard as source modules are delivered. Show status and relevant actions alongside each widget. |

Delivery order follows the existing [development backlog](05-delivery-testing.md#dashboard-development-backlog). Build dated schedules and leave policy data first, then requests, routing and ledger entries, followed by planner and reports. Use approved settings for New Roots and synthetic examples for verification.

See the [PeopleApps feature inventory](09-peopleapps-feature-inventory.md) for the dashboard review, coverage of all 19 visible modules, and the corresponding New Roots development work.

### Organization dashboard analytics

The 7, 14 and 30 day charts include today and compare each work date with the corresponding date in the preceding period of equal length. Attendance counts each person with a Tap In once per date. Approved leave counts each person once per date, including partial leave. Daily averages include dates with zero records. The percentage compares unrounded averages and is omitted when the previous average was zero. Today's counts can still change.

Department shares use all active employees in the selected employee scope, including unassigned staff. Attendance and leave use their own authorized branches. The branch table uses each branch's local date. Approvals cover the viewer's full review scope and final payroll is organization-wide.

The Payroll landing pages provide shortcuts to preparation, final runs, one-time inputs, and salary loans within the viewer’s grants. Payroll directories support responsive List and Cards, and quick status tabs on the final-run and one-time input queues retain the selected month. Draft calculation, attendance reconciliation, and final runs put the available next action in the heading and secondary actions in **More actions**.

Period shortcuts retain the selected branch. Attendance follow-up totals come from recorded snapshots for each branch's local day, so they can lag behind live Tap Ins. The dashboard shows how many branches have snapshots, puts branches with the most exceptions first and marks missing snapshots separately. Open a branch to check its latest daily records.

The calendar covers today and the next 29 dates in the selected branch or organization time zone. A branch holiday takes precedence over a company holiday on the same date when viewing one branch. Calendar links open the relevant month and scope. This panel requires leave access.

On 11 December 2026, the Settings menu was revisited to refine the configuration order.

| Settings area | New Roots status |
|---|---|
| Company, Localization, Employee, Earned Leaves & Absence | Organization time zone, branch time zones, work defaults, leave type eligibility, request limits, opening balances, and company or branch holidays are available. Branch overrides and dated revisions are in Configuration → Settings. |
| Administrators, Authorizations, Documents | Organization roles, scoped reviewer permissions, employee reporting managers and private employee documents are available. Custom approval sequences, escalation and document templates need separate workflows. |
| Accruals, Logbook, Timesheets, Expenses, Payroll | Leave supports dated accrual, carry-forward and comp-off rules with administrator-posted credits. The attendance and work summaries are available. Timesheet and expense policies and statutory payroll configuration need separate workflows and approved rules. |
| Thanks, Ripple, News, Notification, Email | Recognition, automation, news and delivery preferences depend on their respective workflows and approved delivery channels. |
| Licences, API, Mobile, Access To PeopleHR | Workspace access is controlled by New Roots grants. Provider-specific settings require an integration decision. The application uses the responsive web workspace for desktop and mobile. |

## Design and verification principles

Signed-in pages extend `workspace_shell` and provide the page title, optional description and actions, and workspace content. The shared layout owns the sidebar, mobile navigation, account menu and workspace styling. Select navigation by access scope. Guest authentication uses `auth_shell`.

Give each sidebar link its own bookmarkable page and use normal browser navigation for page links. Use collapsible sidebar groups for related pages and query parameters for filters within a page. Keep desktop and mobile destinations identical. Use the shared AJAX handler for form submissions and update the URL when a form returns a different page or filter.

Pages that offer List and Cards share one layout preference per signed-in account in the current browser. Keep the selected layout across navigation and reloads until the user changes it.

Filter panels start collapsed and show the number of applied criteria. The count excludes default selections, pagination and layout choices. Keep the current date, year or editing scope visible when that context matters.

- Use accessible labels, keyboard navigation, clear errors, readable contrast and layouts that work on narrow mobile screens and desktop. Do not depend solely on color to convey status.
- Keep employees' own details separate from team and company views, with the server enforcing the underlying permissions. Never expose salary, identity or work details merely because a user can see a colleague's name.
- Display event timestamps, business timezone, request status and the next responsible approver. Distinguish actual tap times from corrections or estimated closures.
- Test the workflows above across supported browser sizes, role scopes, retries and error states, in addition to the existing security and payroll test matrix. Product references do not replace requirements or local legal verification.

## Quick edits and approvals

Open **Employees → ⋮ → Quick edit** or open the employee profile. Choose one change and enter the reason. Department, designation and manager save directly. Home branch, shift and weekly off show a preview before confirmation. Transfers take effect today and require closed attendance, no blocking leave and no schedule starting today or later. Choose a future date after the latest schedule for a shift or weekly off. Use **Work branches** to assign additional locations together for the same dates. Use **Edit employee** to change other fields. Existing employees can save from any step.

Use **Bulk actions** to apply one change to up to 50 selected employees. Review the current assignment, destination and date before applying. A changed assignment requires a fresh preview.

In **Approvals → Quick review**, select eligible leave, leave cancellation, WFH, overtime or timesheet requests on the current page. Give a shared decision reason and approve together, or reject one. Open **Review** for full details or actions needing extra information. Reviewed leave and attendance corrections have history shortcuts. **Approval settings** opens leave routing for administrators with organization-wide leave setup permission. Use **Roles & permissions** for other reviewer access.
