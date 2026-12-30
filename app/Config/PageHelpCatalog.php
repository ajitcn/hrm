<?php

namespace Config;

final class PageHelpCatalog
{
    public const GENERAL = ['Using this page', [
        'Find the information you need' => 'Check the page heading. Where Filters is available, open it and apply the criteria you need.',
        'Open a record' => 'Select its name or use the three-dot menu to see the actions available for that record.',
        'Check the result' => 'After submitting a form, read the confirmation or validation message and check the updated record.',
    ], 'The actions you see depend on your access and the status of the record.'];

    // Paths use :id for records and org for an organization workspace.
    public const GUIDES = [
        'account/email' => ['Change email', [
            'Check the account' => 'Confirm that the current address belongs to the account you want to update. The change affects every organization using this login.',
            'Confirm the new address' => 'Enter the new email twice and provide your current password.',
            'Check sign-in' => 'Save the change, then use your new email and existing password on other devices.',
        ]],
        'account/password' => ['Change password', [
            'Verify your account' => 'Enter your current password.',
            'Choose a new password' => 'Use at least 12 characters and repeat it in the confirmation field.',
            'Save your change' => 'Select Change password. Use your new password to sign in on other devices.',
        ]],
        'login' => ['Sign in', [
            'Enter your account details' => 'Use the email address and password for your HRM account.',
            'Confirm your sign-in' => 'If prompted for a verification code, follow the instructions on the confirmation screen.',
            'Open your workspace' => 'Once signed in, use the sidebar to open the pages available to your account.',
        ], 'If you were invited and have not set up your account, open the invitation link from your email.'],
        'auth/a/show|auth/a/handle|auth/a/verify' => ['Verify your sign-in', [
            'Check your email' => 'Open the message sent for this sign-in and find the verification code.',
            'Enter the code' => 'Submit the code before it expires. Follow the prompt to request a fresh code if needed.',
        ]],
        'invitation' => ['Accept an invitation', [
            'Open your invitation link' => 'Use the link sent to your email so the application can identify your invitation.',
            'Complete account setup' => 'Follow the steps on the page to create an account or accept the invitation with your existing account.',
            'Open your workspace' => 'After accepting, sign in and check which organization and pages are available to you.',
        ]],
        'organization|workspace/branches|workspace/branches/:id' => ['Choose a workspace', [
            'Find your organization or branch' => 'The page lists the organizations or branches assigned to your account.',
            'Open the workspace' => 'Select the relevant organization or branch to view its available pages and records.',
        ]],
        'admin' => ['Platform overview', [
            'Review the platform totals' => 'Scan the overview for organization, tenant and access activity.',
            'Open the relevant section' => 'Use Organizations for customer records, Access for administrators and Delivery for tenant service settings.',
        ]],
        'admin/organization|admin/tenants' => ['Organizations and tenants', [
            'Find the customer' => 'Search the list and open the existing organization or tenant before creating a new one.',
            'Set up the organization' => 'Create the organization under the intended tenant and confirm its name, country and other base settings.',
            'Grant initial access' => 'Use Access to invite or authorize the organization administrator so they can configure branches and employee records.',
        ]],
        'admin/access' => ['Platform access', [
            'Choose the intended account' => 'Review administrators and pending invitations before adding another grant.',
            'Set the access scope' => 'Choose the organization and role when granting organization access. Confirm the email before sending an invitation.',
            'Review existing access' => 'Use the record actions to maintain grants and invitations. Check Audit history for changes.',
        ]],
        'admin/delivery/smtp' => ['Email & SMTP', [
            'Set up your sender' => 'Enter your provider credentials and verified sender. Leave both delivery options off for the first test.',
            'Test delivery' => 'Save, then send a test email to your account. Check your inbox before enabling invitations.',
            'Choose messages' => 'Edit SMTP to enable invitations or announcement notifications. Announcements also require tenant email delivery, employee consent and the delivery command.',
        ]],
        'admin/delivery' => ['Tenant delivery', [
            'Select the tenant' => 'Open the record and review current delivery settings, enabled capabilities and any issues shown.',
            'Save and verify' => 'Use the available action for the intended tenant only. Review the updated status before proceeding.',
        ]],
        'org/audit|admin/audit' => ['Audit history', [
            'Narrow the results' => 'Use the available date, action or record filters to find the event.',
            'Read the event' => 'Check who acted, when it happened and which record changed. Review any reason or change details shown.',
            'Follow related activity' => 'Compare nearby events when investigating a grant, change or approval.',
        ]],
        'org|org/overview' => ['Organization dashboard', [
            'Check today’s attendance' => 'Choose a count such as Tapped out or Late arrival to see the matching employee cards. Use Filters for a branch, attendance status or employee, then check the Tap In and Tap Out times on each card.',
            'Open Awaiting my review' => 'Follow a pending item to its source record. Check the details before taking an action.',
            'Investigate a count' => 'Use the linked summary or sidebar to open the underlying records.',
        ]],
        'org/approvals' => ['Approvals inbox', [
            'Choose a request type or scope' => 'Narrow the queue to the requests you need to review.',
            'Open the source request' => 'Check employee, dates, reason, evidence and policy details presented on the request.',
            'Record a decision' => 'Use the available review action and enter a note when prompted. Confirm the resulting status.',
        ]],
        'org/branches|org/branches/new' => ['Branch directory', [
            'Add or choose a branch' => 'Check the directory to avoid duplicates. Open Add branch or the existing record’s Edit action.',
            'Enter branch details' => 'Confirm the branch name, time zone, address and Google Maps link where available.',
            'Configure the attendance pin' => 'Open Attendance location to select the exact pin and radius when location checks apply.',
        ]],
        'org/users' => ['Users and access', [
            'Start with the employee record' => 'Create the employee first, then select the employee in Invite a user when setting up their account.',
            'Choose a role and scope' => 'Set the organization or branch scope available for the role, confirm the email and send the invitation.',
            'Maintain existing grants' => 'Use the three-dot menu to manage invitations and change or revoke access where permitted.',
        ]],
        'org/roles' => ['Roles and permissions', [
            'Open Add role or Edit' => 'Give the role a name that identifies its purpose.',
            'Choose actions by module' => 'Select View, Create, Update or other actions required for the job. Review the scope and save.',
            'Verify the role' => 'Review the permission groups shown in the list before assigning the role in Users & access.',
        ]],
        'org/settings' => ['General settings', [
            'Review the organization values' => 'Open the relevant section for the employee number prefix, contracted hours or another general default.',
            'Save the intended value' => 'Confirm the units and scope shown by the form before saving.',
            'Set up policy defaults separately' => 'Use Work defaults for scheduling and Leave defaults for leave policies and opening allowances.',
        ]],
        'org/settings/defaults|org/settings/defaults/work' => ['Work defaults', [
            'Choose the scope and date' => 'Select the organization baseline or a specific branch and examine the defaults effective on the chosen date.',
            'Choose the work settings' => 'Set the applicable shift, weekly off pattern and attendance policy using the configured masters.',
            'Set minimum working hours' => 'Choose fixed Present and Half-day durations in HH:MM or percentages of each employee’s daily contract target. Check weekly hours and weekly offs before enabling contracted hours. Time below the Half-day minimum is Absent. Gaps and recorded breaks are excluded.',
            'Review payroll impact' => 'After the shift, check the Attendance Register. Payroll preselects payable and unpaid time for review. Branches can inherit, override or disable the organization rule.',
            'Verify before onboarding' => 'Check the effective values for the target branch before using them on an employee record.',
        ]],
        'org/settings/defaults/leave' => ['Leave defaults', [
            'Select branch and effective date' => 'Compare the organization baseline and any override for the branch.',
            'Set the default leave policy' => 'Choose the policy from your configured masters. Set default days per leave type in Leave types & balances.',
            'Check onboarding' => 'Review the suggested opening allowances when creating an employee and adjust individual values where necessary.',
        ]],
        'org/masters|org/masters/departments|org/masters/designations|org/masters/document-categories' => ['Organization master records', [
            'Open the correct master' => 'Use Departments for teams, Designations for job titles or Document categories for classifying files.',
            'Add or update a record' => 'Enter a recognizable name and review its status before saving.',
            'Use the master in a record' => 'Return to employee setup or document upload to select the saved option.',
        ]],
        'org/masters/shifts' => ['Shifts', [
            'Create or edit a shift' => 'Enter a recognizable name and the expected start and end time on the same work date.',
            'Review the saved schedule' => 'Confirm that the shift’s working times and status are correct.',
            'Assign the shift' => 'Select it in Work defaults, employee setup or the roster, as appropriate.',
        ]],
        'org/masters/weekly-off' => ['Weekly off patterns', [
            'Add a pattern' => 'Choose the same days each week, or select Every Sunday + 2nd and 4th Saturdays.',
            'Assign the Saturday and Sunday pattern' => 'In Add or Edit employee, choose Attendance & Leaves → Weekly off. When changing an existing employee’s pattern, select an effective date after the latest scheduled change.',
            'Check the schedule' => 'The first, third, and any fifth Saturday remain working days under this pattern. Check the employee’s dated assignment and the Attendance Register.',
        ]],
        'org/masters/attendance-policies|org/masters/leave-policies' => ['Attendance and leave policies', [
            'Create or edit a policy' => 'Choose the relevant policy master and enter the applicable rules and status.',
            'Assign the policy' => 'Use Work defaults or Leave defaults for the relevant branch, or choose a policy during employee setup.',
            'Check related settings' => 'For leave, review leave types, balances and approval routing separately.',
        ]],
        'org/employees' => ['Employee directory', [
            'Search or filter the directory' => 'Use Search employees for a name, employee number or email. Open Filters to narrow by branch or status, then choose Apply filters. Use List or Cards to change the layout.',
            'Create an employee' => 'If Add employee is available, open it and complete Personal Information, Job Information, Attendance & Leaves, Tasks and Review. Choose Save employee on the Review step.',
            'Open the right employee action' => 'Select the employee name for a quick view. To open the full employee record, choose More actions or View profile in the three-dot menu. Use the available account setup action for employees who still need an invitation.',
        ]],
        'org/employees/onboarding/:id' => ['Employee onboarding', [
            'Complete the employee record' => 'Use Edit to check personal and joining details. Select a shift, weekly off pattern and policies under Attendance & Leaves.',
            'Set starting pay' => 'Under Payroll, choose Add starting salary or Edit starting salary. Save the monthly amount and effective month.',
            'Work without an invitation' => 'Select an action such as Deduction plans directly under Payroll. If the employee is still a draft, choose Activate and continue to transfer the saved records and open that page. No invitation is sent.',
            'Review opening leave and tasks' => 'Adjust suggested opening days where needed, check the onboarding tasks and save after reviewing the steps.',
            'Set up access' => 'Use the available invitation action once the record is ready. Watch the status for acceptance or other setup still needed.',
        ]],
        'org/employees/:id' => ['Employee details', [
            'Check the employee summary' => 'Confirm the employee number, branch, reporting manager, joining date and current status.',
            'Open the relevant employee section' => 'Use the employee menu for Employment, Attendance & Leave, Documents, Payroll or another available section.',
            'Update and verify' => 'Use Edit or the section’s record actions. Verify the change in the employee record or history where it applies.',
        ]],
        'org/employees/probation|org/employees/:id/probation' => ['Probation reviews', [
            'Find employees due for review' => 'Use the status counts or filters to see employees under probation, due today, overdue or confirmed.',
            'Check the dates' => 'Review the probation start, review due date and remaining days.',
            'Confirm or extend probation' => 'Open the three-dot menu, choose the available review action and enter the effective date or extension details and reason.',
        ]],
        'org/employees/future-starters|org/employees/leavers' => ['Upcoming starters and leavers', [
            'Choose the relevant date range' => 'Use the filters for the branch and joining or leaving dates you need to track.',
            'Open the employee record' => 'Use the record link to check the timeline and account or employment status.',
            'Complete outstanding actions' => 'For starters, review onboarding and invitations. For leavers, open Offboarding to review the exit and access changes.',
        ]],
        'org/employees/reporting-lines' => ['Reporting lines', [
            'Find the employee' => 'Filter the list and check the current manager.',
            'Change or remove the manager' => 'Use the three-dot menu, choose an eligible manager or confirm removal, and enter a reason where required.',
            'Verify the reporting line' => 'Confirm the revised manager in the employee record and check the change history when available.',
        ]],
        'org/employees/access-holders' => ['Employee access holders', [
            'Find the grant' => 'Confirm the employee, current role and organization or branch scope.',
            'Change or revoke access' => 'Use the three-dot menu and confirm the intended grant before saving.',
            'Restore a revoked grant' => 'Open Revoked, check the original role and scope, then use Restore access if appropriate.',
        ]],
        'org/employees/import|org/employees/bulk' => ['Employee import and bulk actions', [
            'Prepare the change' => 'For an import, use the provided template and check employee numbers. For a bulk action, filter and select the intended employees.',
            'Review the proposed records' => 'Check validation feedback and confirm the count and scope before applying the changes.',
            'Verify the result' => 'Open Employees and spot-check the affected records.',
        ]],
        'org/employees/expiring-documents' => ['Expiring documents', [
            'Filter by the expiry window' => 'Narrow the list to the records that need attention and confirm the employee and document type.',
            'Update or replace the document' => 'Use the three-dot menu to update expiry or upload a replacement, if available.',
            'Verify the new date' => 'Check the employee’s Documents section and confirm the file and expiry shown.',
        ]],
        'org/employees/:id/documents|org/employees/onboarding/:id/documents' => ['Employee documents', [
            'Open the correct employee' => 'Confirm the employee name and number before uploading or replacing a private file.',
            'Set the document information' => 'Select a category, choose the file and add an expiry date when applicable.',
            'Check the saved record' => 'Review the category, expiry and the available download or replacement actions.',
        ]],
        'org/employees/:id/private/bank|org/employees/:id/private/identity|org/employees/:id/private/statutory|org/employees/onboarding/:id/private/bank|org/employees/onboarding/:id/private/identity|org/employees/onboarding/:id/private/statutory' => ['Private employee records', [
            'Confirm the employee and record type' => 'Open the applicable Bank details, Identity records or Statutory IDs section.',
            'Add or update details' => 'Use the permitted form and verify the record against the source provided for that employee.',
            'Reveal only for an authorized task' => 'Use View full details from the three-dot menu and enter a reason. The application audits each reveal.',
        ], 'Values are masked in the list. Avoid copying them into notes, messages or screenshots.'],
        'org/employees/:id/employment' => ['Employment history', [
            'Review the current assignment' => 'Check employment type, role, branch, manager and effective dates.',
            'Record changes in the appropriate section' => 'Use the permitted employment, payroll or performance action for a promotion, salary change or other event.',
            'Read the timeline' => 'Check the effective date, reason and details shown against the event.',
        ]],
        'org/employees/:id/photo|org/employees/onboarding/:id/photo' => ['Employee photo', [
            'Check the record' => 'Confirm the employee shown, then choose a suitable profile image.',
            'Upload and verify' => 'Save the photo through the form and confirm that it appears on the record.',
        ]],
        'org/employees/:id/work-branches|org/employees/onboarding/:id/work-branches' => ['Employee work branches', [
            'Review the current assignment' => 'Check the employee’s home branch and any additional work branch records.',
            'Set the branch and dates' => 'Choose an eligible branch and enter the availability or effective dates shown on the form.',
            'Check location requirements' => 'If the employee needs a remote attendance pin, configure it under Employee locations.',
        ]],
        'org/employees/:id/letters|org/employees/onboarding/:id/letters' => ['Employee letters', [
            'Choose the letter type' => 'Select the offer, experience or salary letter available for this employee.',
            'Verify the source details' => 'Check the employee name, dates and any salary details used in the letter.',
            'Preview before issuing' => 'Open the print view and review the letter before saving or printing.',
        ]],
        'org/employees/:id/profile-requests' => ['Employee profile requests', [
            'Open the pending request' => 'Compare the employee’s submitted values with the current profile details.',
            'Check the reason and evidence' => 'Review supporting details presented on the request before recording your decision.',
            'Verify the result' => 'Check the request status and the updated employee profile after approval.',
        ]],
        'org/employees/:id/offboarding' => ['Employee offboarding', [
            'Review the exit checklist' => 'Check attendance, assigned assets and pending items. Use Tap Out if available to close an open session with the actual end time and reason.',
            'Record asset returns' => 'Confirm which assets were returned and record the result on the asset entry.',
            'Record the exit' => 'Verify the exit date and reason before confirming. Exit disables the employee and revokes their organization access.',
            'Review outstanding pay' => 'Use the related exit settlement page when an authorized payroll action is required.',
        ]],
        'org/performance|org/performance/employee|org/employees/:id/performance' => ['Performance reviews and increments', [
            'Choose the employee and review year' => 'Open the employee’s performance page. Start a review or edit the existing review when available.',
            'Enter the ratings' => 'Score each of the five criteria out of ten. Check the calculated performance percentage, proposed increment and revised salary.',
            'Submit for approval' => 'Choose an eligible reviewer, which may include your own account if you hold approval permission. Enter a reason for an override when required.',
            'Record the decision' => 'Review the increment and salary components before approving or rejecting. Check the yearly review and salary history afterward.',
        ]],
        'org/training/courses' => ['Training courses', [
            'Create or update a course' => 'Enter the course details and applicable qualification or certificate information.',
            'Use the course in an assignment' => 'Open Training & qualifications and select the saved course for the intended employee.',
        ]],
        'org/training|org/employees/:id/training' => ['Training and qualifications', [
            'Find or assign training' => 'Filter the list or open the employee’s training section. Choose an employee, course and due date for a new assignment.',
            'Update the assignment' => 'Use Update progress or Record completion in the three-dot menu.',
            'Check completion evidence' => 'Add the completion date, PDF evidence and certificate expiry where applicable. Verify the updated status and history.',
        ]],
        'org/cases|org/cases/:id|org/cases/:id/routing' => ['Confidential cases', [
            'Open your authorized queue' => 'Filter by status or branch where available and open the case you are permitted to review.',
            'Review the case privately' => 'Check the submission, evidence and timeline inside the case. Keep confidential details in the case record.',
            'Update or close the case' => 'Use the available status and resolution actions. New shared-queue cases are visible to eligible reviewers in scope.',
        ]],
        'org/attendance' => ['Attendance and work reports', [
            'Choose the records to inspect' => 'Filter by date, branch, employee or report status where available.',
            'Review the work session' => 'Check Tap In, Tap Out, worked time and the employee’s work report.',
            'Correct a session' => 'Use Resolve Tap Out or Correct times. Enter the actual times and a reason. Save correction applies the change immediately for authorized HR. Submit for approval sends it to another reviewer.',
            'Follow up on exceptions' => 'Use Daily status for a date, Attendance register for a range, or Attendance corrections for requested changes.',
        ]],
        'org/attendance/daily' => ['Daily attendance status', [
            'Select a work date' => 'Filter by branch and attendance status to locate the employees you need.',
            'Check each employee’s day' => 'Compare Tap In, Tap Out and working hours with the status and expected shift.',
            'Follow up on exceptions' => 'Use the available record action or open Attendance corrections if an employee submitted a correction.',
        ]],
        'org/attendance/register' => ['Attendance register', [
            'Set the reporting scope' => 'Choose the dates, branch and employee as needed. The summary reflects the selected records.',
            'Check the calendar or list' => 'Select a status badge on a calendar day to view matching records while retaining your branch and employee filters.',
            'Export when needed' => 'Use the available Excel export after confirming the dates and scope.',
        ]],
        'org/attendance/corrections' => ['Review attendance corrections', [
            'Find pending requests' => 'Search by employee or filter by request type. HR can also open their own self-service corrections when their HR grant covers the request and current branch.',
            'Compare recorded and requested times' => 'Check the work date, Tap In and Tap Out, request type and employee’s reason.',
            'Decide the request' => 'Enter the review reason, then choose Approve correction or Reject. Check the updated request status and attendance.',
        ]],
        'org/attendance/verification' => ['Monthly attendance verification', [
            'Choose the month and branch' => 'Apply the filters to get an employee-wise monthly summary.',
            'Check each employee’s totals' => 'Review their worked time, exceptions and verification status. Follow through to the register or corrections as needed.',
            'Export the selected results' => 'Use Excel export to download all employees matching the selected month and branch.',
        ]],
        'org/attendance/month-end' => ['Attendance month-end', [
            'Select the branch and payroll month' => 'Check that the review covers the intended period and all relevant employees.',
            'Identify the employee' => 'Check the number below the name. Open source shows only that employee’s sessions for the branch and work date. Use Show all employees in Filters to remove the employee selection.',
            'Resolve missing Tap Out' => 'Choose Resolve Tap Out, check both actual times and enter a reason. Authorized HR can save directly. Use View correction to decide an earlier request.',
            'Review leave' => 'Open pending leave or cancellation requests. Leave and holidays do not close a recorded Tap In.',
            'Check readiness' => 'After local month-end a branch with zero exceptions is ready automatically. Manual sign-off is optional. Explicitly reopening a review puts payroll on hold until the review is recorded again.',
        ]],
        'org/attendance/location' => ['Branch attendance locations', [
            'Choose the branch' => 'Open the branch location editor and check its existing pin and radius.',
            'Set the exact point' => 'Search the map, select a point or use the available location controls. Compare the pin with the address or Plus Code.',
            'Set the allowed radius' => 'Enter the distance in kilometres and check the red preview circle before enabling and saving.',
        ]],
        'org/attendance/location/employees|org/attendance/location/employees/:id' => ['Employee attendance locations', [
            'Open the employee’s locations' => 'Confirm the employee then open Add location, Edit location or the available request review.',
            'Confirm the point and radius' => 'Choose a saved branch or set a home or remote pin on the map. Use the address or Plus Code to check the exact point and review the red radius circle.',
            'Set when the location can be used' => 'Review the availability and enabled status. For an employee request, record the available decision after checking the location.',
        ]],
        'org/attendance/overtime|org/attendance/overtime/:id' => ['Review overtime', [
            'Open the overtime request' => 'Confirm the employee, work date and requested start and end times.',
            'Check supporting records' => 'Compare the reason and period with attendance and any other recorded overtime.',
            'Record the decision' => 'Use the available review action, then confirm the status and approved time shown.',
        ]],
        'org/attendance/wfh' => ['Work-from-home requests', [
            'Check the request history' => 'Filter by employee, branch or status and review the dates and reason on the request.',
            'Use the available review action' => 'Record a decision for a pending request if it is still actionable.',
            'Manage the attendance pin separately' => 'Use Employee locations for remote places an employee needs to use for Tap In and Tap Out.',
        ]],
        'org/leave' => ['Review leave requests', [
            'Find the request' => 'Use branch, employee, date or status filters where available.',
            'Check the dates and balance' => 'Review the leave type, duration, available days and the employee’s reason.',
            'Record the decision' => 'Approve or reject through the available review action. Check the result against the request and attendance as applicable.',
        ]],
        'org/leave/policies' => ['Assigned leave policies', [
            'Choose the policy and date' => 'Create the policy in Leave policies and the active types in Leave setup. Choose a date and select Show rules.',
            'Edit policy rules' => 'Override only the rules that differ from your defaults. Enter days per grant or month, and a cap when carrying days forward. Save with a reason.',
            'Assign and verify' => 'Choose the policy in Attendance & Leaves or a dated work schedule. Check Employee balances after the scheduled leave job. Existing credits are preserved.',
        ]],
        'org/leave/setup' => ['Leave types and balances', [
            'Configure the leave type' => 'Set the leave type, applicable settings and the default amount to suggest on a new employee’s record.',
            'Check employee balances' => 'Select the applicable year and employee to review allowance and usage.',
            'Use the correct adjustment workflow' => 'Use the available balance or credit action for existing employees and verify the updated balance.',
        ]],
        'org/leave/holidays' => ['Holiday calendar', [
            'Open the correct month' => 'Use the calendar navigation and check the organization or branch scope.',
            'Create a holiday or event' => 'Select the date and type, then enter the name and applicable details.',
            'Verify the calendar' => 'Check that the entry appears on the intended date and in the intended branch scope.',
        ]],
        'org/leave/floating-holidays' => ['Floating holiday setup', [
            'Choose the year range' => 'Filter the list by the years you need to maintain.',
            'Set holiday dates and eligibility' => 'Enter the holiday details and review the applicable allowance setup so eligible employees can choose a holiday.',
            'Review selections' => 'Check the status shown for each option and review employee selections where available.',
        ]],
        'org/leave/rules' => ['Leave rules', [
            'Choose the applicable scope' => 'Confirm the policy and period before changing accrual, renewal, carry forward or comp-off rules.',
            'Review the effective settings' => 'Check eligibility, limits and expiry fields in the rule you are editing.',
            'Verify the balance impact' => 'Check the saved rule and review the credit history after scheduled posting.',
        ]],
        'org/leave/credits' => ['Post leave credits', [
            'Choose the credit scope' => 'Confirm the period, leave type and employees covered by the credit.',
            'Review before posting' => 'Check the proposed amount against the applicable rules and previous credits.',
            'Check the ledger' => 'Verify the recorded credit and updated employee balances.',
        ]],
        'org/leave/routing' => ['Leave reviewer assignments', [
            'Select the applicable scope' => 'Check the organization or branch and the current reviewer configuration.',
            'Set the routing' => 'Choose the eligible reviewer and any escalation settings displayed by the form.',
            'Confirm the expected queue' => 'Verify that a new request appears for the reviewer who should receive it.',
        ]],
        'org/payroll/dashboard' => ['Payroll Dashboard', [
            'Select the month' => 'Apply the payroll month to see input checks and the current processing stage.',
            'Resolve issues' => 'Open a count to see matching employee records. Salary missing is part of Needs review.',
            'Continue processing' => 'Use the primary action to resume payroll or open Payslips & Payments for previous runs.',
        ]],
        'org/payroll/settings' => ['Payroll Settings', [
            'Choose a month' => 'Check the rates in effect. If a later version exists, the editor opens that version.',
            'Edit PF, ESI & PT defaults' => 'Select coverage and enter fixed amounts or percentages. Check the effective month, give a reason and save. Capture a fresh draft before processing payroll.',
            'Check exceptions' => 'Use Salary structures for individual pay and Statutory policies for branch PT slabs. Employer contributions do not reduce take-home pay.',
            'Review coverage' => 'PF, ESI and PT defaults apply to new structures. Review existing employees separately.',
            'Check payment setup' => 'Use Bank layouts to review approved file formats when available.',
        ]],
        'org/payroll/salaries' => ['Employee Salaries', [
            'Open compensation' => 'Select a name to see effective pay, salary history, deductions and the available employee tools. Pending starters open onboarding.',
            'Check saved totals' => 'Before statutory excludes taxes and contributions. Net pay is available only from a final run. A dash means no saved figure is available.',
            'Choose a month' => 'Choose when the salary takes effect. Use Filters to find an employee by name, number, branch or status.',
            'Set or revise pay' => 'Select Add salary structure or Revise salary from the employee actions. Enter the effective month and fixed components and save a reason. The components must total the monthly fixed pay.',
            'Resolve a statutory warning' => 'Choose Edit statutory settings for the employee. Review PF, ESI and PT and save the decision with a reason. Capture a fresh payroll draft.',
            'Process the month' => 'Return to Process Payroll. You only need a new salary version when pay changes.',
        ]],
        'org/payroll/preparation@summary' => ['Employee pay summary', [
            'Check the period' => 'Use Filters to narrow the saved figures by employee or home branch. The total follows the filter.',
            'Check payable time' => 'Payable days include paid time off. Unpaid days combine unpaid leave and absence.',
            'Check the balance' => 'A draft shows the balance before statutory deductions. Net pay appears on submitted and locked runs. Check the status before using any amount.',
        ]],
        'org/payroll/preparation' => ['Process Payroll · Salaries', [
            'Set the period and branch' => 'Choose Payroll month and select Apply month. To narrow down the employee list, open Filters, choose a branch or input status, and select Apply filters.',
            'Link an employee login' => 'If Employee login not linked appears, choose View onboarding and check Account setup. An authorized user can create or manage the invitation. The employee must accept it to link their login. Saving salary or bank details does not link a login.',
            'Resolve items that need attention' => 'Select an employee to check pay. Expand Components or Deduction breakdown for individual amounts. Use the three-dot menu to edit the salary structure where available.',
            'Review attendance and adjustments' => 'Use Attendance for branch reviews. Use Adjustments for optional bonuses and deductions. Draft captures all branches together.',
            'Calculate and approve' => 'For a completed month, choose Prepare payroll or resume the saved run. Choose how approved leave affects pay, resolve Exceptions and have another reviewer approve all eligible days. Then select Lock attendance & calculate. Save the preview, complete statutory checks and submit for separate approval before payment and payslip publication.',
        ]],
        'org/payroll/preparation@attendance' => ['Process Payroll · Attendance', [
            'Set the period and branch' => 'Choose Payroll month and select Apply month. Use Filters to select a single branch when you need to check whether its review is up to date.',
            'Resolve exceptions' => 'Clean branches become ready after local month-end. Select Resolve exceptions for outstanding issues. Complete any explicitly reopened review.',
            'Review salaries' => 'Recheck the branch status here, then select Salaries to confirm salary readiness for the same month.',
        ]],
        'org/payroll/inputs|org/payroll/inputs/:id' => ['One-time payroll inputs', [
            'Select the month and employee' => 'Use this page for a one-time earning, deduction or recovery for the intended payroll period.',
            'Enter or inspect the input' => 'Check the amount, category and reason. Review an existing item before creating another for the same event.',
            'Choose the status' => 'Save a draft, send for review or choose Approved if available. Immediate approval requires a reason and records the decision in history.',
        ]],
        'org/payroll/loans|org/payroll/loans/:id' => ['Loans & Deductions', [
            'Open the employee loan record' => 'Check the principal, disbursement details and balance.',
            'Review the repayment schedule' => 'Confirm the start month, planned instalments and recoveries already recorded.',
            'Use the available action' => 'Record or review a change with its reason, then verify the outstanding balance.',
        ]],
        'org/employees/:id/deductions' => ['Scheduled deductions', [
            'Create or inspect the deduction plan' => 'Check the employee’s salary, percentage, first payroll month and number of months.',
            'Review the amounts' => 'Verify the saved monthly amount and total. Choose Draft or Approved when saving a plan.',
            'Review at the end of the schedule' => 'Approved plans apply to scheduled payroll months. Use Review and close when the completed plan appears on the dashboard.',
        ]],
        'org/employees/:id/payroll' => ['Salary & Compensation', [
            'Review the selected month' => 'Check the effective salary, fixed components and coverage in Overview. Use the employee links for deduction plans, advances, bank details and payslips.',
            'Open the salary editor' => 'Choose Add salary structure for new pay or Edit salary structure to correct the latest open version. Authorized payroll staff can also manage their own active record.',
            'Record the salary details' => 'Enter the monthly pay and applicable fixed components. Check the effective month and the totals before saving.',
            'Change employee coverage' => 'Open Edit statutory settings from a salary row. Confirm the effective month, select coverage and enter a reason. Only open periods can change.',
            'Verify payroll readiness' => 'Check Process Payroll for the selected month and resolve any remaining employee input issues.',
        ]],
        'org/payroll/drafts|org/payroll/drafts/:id' => ['Draft payroll runs', [
            'Choose the payroll month' => 'Choose Apply month to refresh the live inputs. Open Saved drafts to inspect a previous version.',
            'Review the draft scope' => 'Select a summary count to see matching records across all branches. Use Filters to narrow the list. Capturing a draft always includes all branches.',
            'Continue to calculation' => 'Reconcile attendance before opening the calculation workflow.',
            'Remove a saved draft' => 'Open the draft and choose More actions → Remove draft. Enter a reason. Only company-wide payroll attendance reviewers can remove eligible drafts. A new draft starts a fresh review.',
        ]],
        'org/payroll/drafts/:id/attendance|org/payroll/drafts/:id/attendance/people/:id' => ['Payroll attendance reconciliation', [
            'Review the captured period' => 'Check employee work dates and branch review status against the attendance sources.',
            'Investigate exceptions' => 'Select Exceptions to see unresolved employees. Open Review to check their dates. All employees shows the complete worksheet.',
            'Complete reconciliation' => 'Use Approve all eligible when available. Check the employees and payable days before confirming. Lock payroll attendance after every line is approved.',
            'Start over' => 'On the worksheet, authorized reviewers can choose More actions → Remove draft and enter a reason. Previously locked drafts and protected payroll months cannot be removed. Source records and audit history are retained.',
        ]],
        'org/payroll/drafts/:id/calculation|org/payroll/drafts/:id/calculation/:id' => ['Payroll calculation', [
            'Open the reconciled draft' => 'Confirm the payroll month and check that the attendance review is complete.',
            'Inspect the calculation' => 'Check employee pay, approved inputs, deductions and net totals. Resolve any issues reported by the application.',
            'Save and move to review' => 'Use the available calculation action, then open the relevant statutory and final review steps.',
        ]],
        'org/payroll/statutory|org/payroll/statutory/:id|org/payroll/drafts/:id/calculation/:id/statutory|org/payroll/drafts/:id/calculation/:id/statutory/:id|org/payroll/drafts/:id/calculation/:id/bangladesh|org/payroll/drafts/:id/calculation/:id/bangladesh/:id' => ['Statutory payroll review', [
            'Check the country and period' => 'Identify the applicable configuration or calculation review before entering or deciding anything.',
            'Set India defaults' => 'On Statutory payroll, authorized administrators can use PF, ESI & PT defaults to prefill new salary structures. Existing employees keep their saved settings.',
            'Apply professional tax' => 'Choose Professional tax, a branch and its state. Check the slabs against an example and approve the policy. Set employee PT to Applies, capture a fresh draft and check Auto PT in reconciliation.',
            'Approve your proposal' => 'Organization-wide HR and Organization Admin can approve policies and India reconciliation entries they prepared for other employees. Open the pending record and provide a decision reason.',
            'Reconcile the amounts' => 'Compare the available details and reconciliation output with independently approved sources for the period.',
            'Check for outstanding issues' => 'Review any blockers or statuses before proceeding to final payroll.',
        ]],
        'org/payroll/drafts/:id/calculation/:id/final|org/payroll/final|org/payroll/final/:id|org/payroll/final/:id/register' => ['Final payroll', [
            'Confirm the payroll period' => 'Open the calculation for review or an existing final run. Check employee count and gross, deduction and net totals.',
            'Review and lock when authorized' => 'Resolve open issues and complete any applicable separate approval before locking a run.',
            'Find outstanding tasks' => 'Select Payment not recorded or Payslips unpublished. Both filters show locked runs only. Select a payment or payslip badge to open that task.',
            'Record payment' => 'After paying through your bank, select Record reconciled payment. Enter the confirmed date, total, bank reference and reason. The total must match the locked net pay.',
            'Publish payslips' => 'Select Publish payslips and enter a reason. Publishing releases individual payslips for the entire run, independently of payment recording.',
            'Export files' => 'Open More actions on a locked run for available register, bank file and comparison options.',
        ]],
        'org/payroll/final/:id/compare' => ['Compare payroll months', [
            'Confirm the two runs' => 'Check the current run and previous locked month shown on the comparison.',
            'Review joiners, leavers and pay changes' => 'Inspect changes in gross pay, deductions and net pay for the affected employees.',
            'Reconcile differences' => 'Open the relevant run, employee or payroll inputs to explain changes before recording any follow-up.',
        ]],
        'org/payroll/bank-layouts|org/payroll/bank-layouts/:id|org/payroll/final/:id/bank-file' => ['Payroll bank files', [
            'Check the bank layout' => 'Confirm the configured layout is the approved one for the organization and intended bank.',
            'Verify the run and file' => 'Confirm the locked period, employee count and total before using the available export actions.',
            'Reconcile payment separately' => 'Check the bank’s acceptance or reconciliation record before marking a payment outcome in the application.',
        ]],
        'org/payroll/filings' => ['Payroll filings', [
            'Find the relevant filing period' => 'Check the organization, country and calendar period for the filing.',
            'Review the working papers' => 'Open the available workpaper and reconcile the amounts against approved records.',
            'Update the filing record' => 'Use the permitted status or reference actions and verify the resulting entry.',
        ]],
        'org/payroll/final/:id/adjustment/:id|org/payroll/exit-settlement/:id' => ['Payroll adjustments and exit settlement', [
            'Review the original records' => 'Check the employee, payroll period and related pay or exit information.',
            'Enter the adjustment or settlement details' => 'Verify the amounts and reason, then follow the review actions presented on the page.',
            'Check the outcome' => 'Confirm the updated adjustment or settlement status and reconcile against the original locked records.',
        ]],
        'org/employees/:id/payslips|org/employees/:id/tax-certificates' => ['Employee payroll documents', [
            'Select the correct employee and period' => 'Check the employee record and document date before choosing a file.',
            'Use the available file action' => 'Review or download the authorized PDF. When uploading an eligible document, select the right period first.',
            'Verify the saved entry' => 'Check the document list after a change and confirm the correct file is shown for the period.',
        ]],
        'org/planner|org/planner/roster' => ['Work planner and shift roster', [
            'Choose a period' => 'Select Week or Month, then a date. Each day shows expected on-site staff divided by scheduled staff.',
            'Find shortages' => 'Amber means reduced cover, red means no cover and grey means no scheduled shifts. Select a branch and department to narrow the calendar. Clear team filters to see all teams.',
            'Check the people' => 'Choose View employees on a shortage or select a status count. Name and status filters affect the list only. Tasks and field duties follow the date and branch.',
            'Record the scheduling change' => 'In the roster, open the available shift assignment action and confirm the employee, shift and effective dates.',
            'Check the calendar' => 'Refresh the same period and verify the planned shift and related entries.',
        ]],
        'org/tasks|org/tasks/:id|my-tasks|my-tasks/:id' => ['Tasks', [
            'Find or open a task' => 'Check the assigned employee, due date, priority and current status.',
            'Update the work' => 'Use the available action to assign a task or update progress, and include the details needed by the next person.',
            'Verify the status' => 'Check the updated task and its history after saving.',
        ]],
        'org/projects' => ['Projects', [
            'Open or add a project' => 'Check whether the project already exists. Enter its work scope and relevant dates when adding it.',
            'Connect the work' => 'Select the project in team tasks or timesheets where applicable.',
            'Check active projects' => 'Review the saved project status before assigning new work.',
        ]],
        'org/timesheets' => ['Team timesheets', [
            'Find entries to review' => 'Use the employee, period and status controls shown on the page.',
            'Check recorded work' => 'Review the dates, time, project and work description on the submission.',
            'Record a decision' => 'Use the available review action and check the resulting status.',
        ]],
        'org/duties|org/duties/:id' => ['Field duties', [
            'Open the duty request' => 'Review the employee, location, date and purpose.',
            'Decide the request' => 'Use the available review action and record a decision note where required.',
            'Check the result' => 'Confirm the updated status and check related work or attendance records when applicable.',
        ]],
        'org/reports' => ['Operations reports', [
            'Select the reporting period' => 'Choose the dates and branch scope for the report you need.',
            'Review the totals' => 'Check the report heading, date range and underlying records before using the figures.',
            'Export if available' => 'Use the report’s download action with the desired filters applied.',
        ]],
        'org/helpdesk|org/helpdesk/:id' => ['HR helpdesk', [
            'Find a request' => 'Use filters to find the employee’s ticket, then open it to see the conversation.',
            'Respond with context' => 'Read previous messages and use the reply form to request information or explain the next step.',
            'Update the status' => 'Use the available ticket action once the request is handled. Check the timeline for the reply and change.',
        ]],
        'org/announcements' => ['Announcements', [
            'Choose the audience' => 'Add or edit the announcement and confirm the organization or branch scope.',
            'Review the message' => 'Use Preview to check the content and whether an acknowledgment is required.',
            'Publish and follow up' => 'Use the available publishing action and open acknowledgments to review responses when applicable.',
        ]],
        'org/announcements/:id/acknowledgments' => ['Policy acknowledgments', [
            'Confirm the announcement' => 'Check the heading and intended audience.',
            'Review responses' => 'Check which employees have acknowledged the announcement and who is still outstanding.',
        ]],
        'org/expenses|org/expenses/:id' => ['Expense claim review', [
            'Find the claim' => 'Filter by branch, status or employee as needed, then open the claim.',
            'Check each expense item' => 'Review dates, categories, amounts and authorized receipt links. Compare the items with the claim total.',
            'Record the decision' => 'Use the available review action and enter any required reason. Check the resulting approval status.',
        ]],
        'my-attendance' => ['My attendance', [
            'Check Work session and Today’s shift' => 'Confirm the work date and scheduled hours. If Work branch is shown, select where you are working.',
            'Tap In when work starts' => 'If a location check is required, allow location access and tap from the permitted area. Confirm the time under First Tap In.',
            'Tap Out when work ends' => 'If you want to leave a work summary, add it before tapping out. Check Last Tap Out and Worked today afterward.',
            'Check leave balances' => 'See your allowance, taken, pending and available days. Expand Balances by leave type for the breakdown, or open My Leave to manage your requests.',
            'Correct a missing or incorrect time' => 'If Tap Out shows an earlier date, open that action and enter the actual finish time for that date for HR review. Use Attendance corrections for other changes, or Attendance history to see past records.',
        ]],
        'my-attendance/history' => ['My attendance history', [
            'Choose a month' => 'Use the filters to load the attendance period you want to check.',
            'Read the records' => 'Compare each work date, Tap In, Tap Out, working time and status. Open the available details for exceptions.',
            'Follow up on an issue' => 'Use Attendance corrections for times that are missing or wrong. Use export if you need an available copy of the period.',
        ]],
        'my-attendance/corrections' => ['Request an attendance correction', [
            'Choose a request type' => 'Select the option that best describes the issue, such as a missed Tap Out or a missing day.',
            'Enter actual times for the original work date' => 'Enter the actual start and end date and time. Keep both on the same work date. For a missed Tap Out, use the actual end time after the original Tap In.',
            'Explain and submit' => 'Enter the reason and submit once. Check the requested times and review status in your list.',
            'Read the result' => 'Open any HR note from the record. After approval, check that the times appear in attendance history.',
        ]],
        'my-attendance/locations' => ['My work locations', [
            'Check existing locations' => 'Approved locations are eligible for attendance during their configured availability. Pending requests are awaiting HR review.',
            'Request a location' => 'Move the map pin to the exact work location, check the address, complete the details and submit the request.',
            'Track the decision' => 'Open the request from the list and read any HR note before using the location for Tap In or Tap Out.',
        ]],
        'my-profile' => ['My profile', [
            'Check your employee details' => 'Use the section links to review personal, work and account information.',
            'Request a correction' => 'Open the available update form and enter the correct details and reason. Track the request when review is required.',
            'Find documents and balances' => 'Use the sections available to your account. Review leave allowance, taken, pending and available days where shown.',
        ]],
        'my-requests' => ['My requests', [
            'Find the request' => 'Use the type or status filters to see items you submitted.',
            'Open the source record' => 'Follow the record link to check submitted details, the reviewer’s outcome or any note.',
            'Check the latest status' => 'Use the relevant self-service page to create a new request or act on an existing one.',
        ]],
        'my-leave' => ['Request leave', [
            'Check your balance' => 'Choose the relevant leave type and review allowance, used days and pending requests.',
            'Enter the leave dates' => 'Open the request form, enter dates and any required reason, then check the request before submitting.',
            'Track the result' => 'Check the status and any reviewer note. Compare the updated balance after a decision.',
        ]],
        'my-floating-holidays' => ['Choose a floating holiday', [
            'Choose the relevant year' => 'Apply the available year filters and check the listed holidays.',
            'Check your eligibility and allowance' => 'Use the selection action when it is available on the holiday. An allowance status indicates when you cannot select it.',
            'Confirm the selection' => 'Check the saved status and the remaining allowance after choosing a date.',
        ]],
        'my-overtime|my-overtime/:id' => ['Request overtime', [
            'Open the request form' => 'Choose the actual work date and the overtime start and end times.',
            'Add the reason and submit' => 'Explain the overtime and confirm the time range before sending it for review.',
            'Check the decision' => 'Open your request to see its status and any review note.',
        ]],
        'my-wfh' => ['Work-from-home request history', [
            'Check earlier requests' => 'Open an existing request to check its dates, reason and status.',
            'Set up a remote attendance location' => 'Use My work locations to request a pin for HR review and future Tap In and Tap Out.',
        ]],
        'my-training' => ['My training', [
            'Check your assignments' => 'Open the course assignment and review the due date, progress and completion details.',
            'Follow the course instructions' => 'Use the available evidence action to review your recorded completion document where provided.',
            'Check expiry dates' => 'Review any certificate expiry shown and contact the training owner if the record needs updating.',
        ]],
        'my-cases|my-cases/:id' => ['My confidential cases', [
            'Submit or open a case' => 'Use the confidential case form and choose the category that best fits the issue.',
            'Provide relevant details securely' => 'Enter the facts and attach evidence through the authorized case form.',
            'Track your case' => 'Check the status and correspondence in the same record. Keep case details in this confidential channel.',
        ]],
        'my-helpdesk|my-helpdesk/:id' => ['My HR helpdesk requests', [
            'Create or open a request' => 'Choose the appropriate category and clearly describe what you need from HR.',
            'Follow the conversation' => 'Use the reply form on the same request to provide any additional details.',
            'Check the resolution' => 'Read the latest response and the request status in your list.',
        ]],
        'my-expenses|my-expenses/:id' => ['My expense claims', [
            'Create or open a claim' => 'Enter a clear description and check the claim’s currency and applicable dates.',
            'Add the expense items' => 'Enter each item and upload the applicable receipt. Check the totals before submitting the claim.',
            'Track approval' => 'Open the submitted claim for its status, items and any reviewer feedback.',
        ]],
        'my-duties|my-duties/:id' => ['My field duties', [
            'Enter the planned duty' => 'Open the request form and enter the date, location and purpose.',
            'Check and submit' => 'Review the details and send the request.',
            'Check the review result' => 'Open your request to see its status and any decision details.',
        ]],
        'my-timesheets' => ['My timesheets', [
            'Choose the work date and project' => 'Use the form to enter the work and time you want to record.',
            'Review the entry' => 'Confirm the hours and description before saving or submitting through the available action.',
            'Track approval' => 'Check the entry in your timesheet list for review status.',
        ]],
        'my-payslips|my-tax-certificates' => ['My payroll documents', [
            'Find the relevant period' => 'Check the document date or payroll month in your list.',
            'Open the published document' => 'Use the available viewing or download action for your payslip or tax certificate.',
            'Check a missing document' => 'Contact HR or payroll if an expected document is not published or its period looks wrong.',
        ]],
        'my-notifications' => ['My notifications', [
            'Read updates' => 'Open the relevant announcement, policy or reminder from the list.',
            'Complete required actions' => 'If an acknowledgment or an action link is available, review what it covers before continuing.',
        ]],
        'my-recognition' => ['Employee recognition', [
            'Review the recognition records' => 'Check the recent messages or recognitions shown to your account.',
            'Use the available recognition form' => 'If you can send recognition, choose the intended colleague and write the message before submitting.',
        ]],
    ];
}
