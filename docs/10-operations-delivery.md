# Operations and payroll delivery

Back up the database, then apply all pending migrations with the existing database prefix. Verify migration status includes the annual performance review migration, `2026-12-16-000007`, and any newer migrations bundled with the release. If you roll back the application, retain the schema and recorded history.

~~~powershell
Set-Location 'D:\xampp-8.2\htdocs\newroots-hrm'
& D:\xampp-8.2\php\php.exe spark migrate --all
& D:\xampp-8.2\php\php.exe spark migrate:status
~~~

If migration `2026-12-16-000001` stopped at the tax certificate index on MySQL, rerun the migration with the corrected code and the existing prefix. The migration reuses tables already created by the first attempt.

## Field duties and expenses

- Go to **People → Field duties** to propose a branch visit, field assignment, or outstation duty. Employees use **My field duties**. A separate reviewer confirms the dates and actual branch. Employees record travel start, arrival, completion, and return. The Planner shows approved duties on their scheduled dates and Tap In links eligible sessions to the duty. The home branch retains payroll scope. Enter a cost-centre code and internal case reference where applicable. Keep patient information out of the record.
- Branch-scoped reviewers need access to the current and recorded home branches and the saved destination branch. For an unlisted work branch, enter the destination and have the reviewer map it to a saved branch. An approved duty gives dated access to the work branch for taps while the duty is active. Existing location policies still apply.
- Use **My expenses** to start a claim, optionally link a completed duty, and enter itemized expenses. PDF, JPEG and PNG receipts are private and encrypted. Configure the employee encryption key and production upload scanner before use. Reviewers use **People → Expense claims**. A different finance actor can record an external payment or create a linked reimbursement draft. The payroll draft follows the one-time input review. Reconcile any returned, withdrawn, or voided input before issuing a replacement.

## Scheduling, attendance and leave

In **Work defaults → Edit defaults → Minimum working hours**, choose the scope and effective date. Select **Fixed working hours** for HH:MM cutoffs or **Employee contracted hours** for percentages. Check the employee’s weekly hours and weekly-off pattern first. For example, 40 hours over five workdays gives an 8-hour target. At 100% and 50%, two completed sessions of 2 hours each give a Half-day and a 4-hour shortfall. At 03:59 the result is Absent. A 9-hour day shows 1 hour extra. Short intervals remain provisional during the shift.

Compare Daily status, Attendance Register and monthly employee verification before payroll reconciliation. Resolve missing contract or schedule warnings and verify the branch. Review each included employee’s daily breakdown in the payroll attendance worksheet. Extra hours require the existing overtime process for payment. Existing settings and archived locks remain unchanged.

- In **People → Shift roster**, select a week and future date to assign a temporary shift or restore the regular schedule. Roster revisions affect the Planner and attendance. The retired shift-swap workflow’s records and audit history are retained, including roster revisions already applied by an approved swap.
- Set the monthly WFH allowance in half-days in **Work defaults**. Branches can inherit or override it. **My work-from-home requests** accepts a date and portion. Pending and approved requests reserve quota. An authorized attendance reviewer approves or declines. Approved WFH appears alongside attendance. Existing clocking and location rules apply. Use the existing work location workflow to obtain a remote pin.
- Set the annual quota in **Leave defaults**. Publish date and branch options in **Floating holidays**. Employees choose or withdraw future options in **My floating holidays**. Selections count against the calendar year of the holiday and affect attendance and leave allocation for the employee at the recorded branch.
- **My overtime** checks completed attendance and the dated shift. A separate approver reviews the requested minutes. An authorized payroll user enters the approved hourly rate and drafts a linked earning, rounded to the nearest minor unit. The organization must verify eligibility and rates for holidays, travel, shift exceptions, and statutory overtime.
- **Tap Out** closes a legacy open break at the recorded checkout time. Outstanding reports from historical emergency checkouts can still be submitted from **My attendance** so HR can resolve existing attendance exceptions.

## Reports and communications

- The Organization dashboard shows Tap Ins and open sessions using each branch's local date. Its attendance and approved-leave trends count distinct employees per recorded work date. The branch filter and 7, 14, and 30-day periods are bookmarkable. Employees on part-day leave can appear in both trends. Department headcount uses active employee records in active branches. The approval chart covers the viewer's current review scope. Final payroll status requires company-wide employee, payroll, attendance and leave access.
- **Operations reports** covers attendance exceptions, working minutes, headcount, joiners and exits, attrition, branch movement, approved leave, leave balances, overtime, field duties, and approved expense items. Each report checks its own permissions. Branch movement requires visibility of both recorded branches. Excel treats entered text as text. The print layout supports Save as PDF. Narrow larger reports by branch, department, or date.
- Attrition divides recorded exits by average opening and closing headcount for each current home-branch cohort. Cohorts with incomplete dates or an empty denominator have no rate. Leave balance snapshots show current ledger values for the year of the selected end date.
- **Announcements** publishes immediately or by schedule to an organization, branch, department, or combined audience. **My notifications** shows read status and reminders about outstanding actions. Audience access is checked again when marking a notice as read.
- Mark an announcement as a policy when employees need to confirm they read it. Publish each revised policy as a new notice and archive the prior notice when appropriate. Select the acknowledgment count to see who confirmed and when. An acknowledgment records receipt of that version.
- **My notifications** shows shift reminders and recent leave decisions and payslip releases. Attendance reminders use the effective shift, leave, holidays, and recorded attendance. Outcome reminders are visible for seven days. They are available in the signed-in workspace.
- **Team milestones & thanks** shows a personal birthday or work anniversary on the Attendance dashboard. Employees choose whether colleagues at their home branch see each milestone. Birthday years stay private. February 29 milestones appear on February 28 in non-leap years. Staff can send private wishes or preset thanks to active colleagues in their branch.
- **HR helpdesk** handles routine questions under separate permissions from Confidential HR Cases. Requesters see their own encrypted tickets and replies. HR can reply, request information, resolve, or close them.

### Scheduled attendance follow-up

Run the following command periodically for each active organization. The first successful run after 11:00 in each active branch's time zone records that day's follow-up counts and the actual capture time. The **Organization overview** shows the snapshot to authorized attendance reviewers with a link to live daily attendance. A retry leaves the original snapshot intact.

~~~powershell
& D:\xampp-8.2\php\php.exe spark hrm:attendance-followups COMPANY_ID
~~~

### Timesheets

Employees use **My timesheets** to submit a date, duration, work summary and optional home-branch project. They can withdraw a pending entry and resubmit corrected work. Authorized reviewers use **Team timesheets** to approve or reject entries with a reason. Review requires access to both the recorded and current home branches and a reviewer other than the submitter. Pending and approved entries are limited to a combined 24 hours per day. Timesheet approvals are independent of attendance punches and payroll.

## Payroll extensions and delivery controls

- **Final payroll** shows locked gross, reimbursements, employer contributions, net pay, and employer payroll cost by recorded home branch.
- From a locked employee row, choose **Record adjustment → Calculate salary arrears**. Enter the approved corrected monthly components and their approval reference. The calculation uses the original payable half-days and component rounding. A positive difference creates a source-linked draft in a later open month for separate review.
- Open an employee's **Payslips → Tax certificates** to upload a verified year-end certificate PDF with its period and reference. A different payroll administrator reviews and publishes it. Employees download their published PDFs from **My tax certificates**. The workflow uses scanned encrypted records and retains prior versions and review history. Payroll owners obtain the official certificate through their approved process before upload.
- **Salary loans** records existing disbursements and approved terms. Enter principal, total recovery, and the regular monthly installment. The last installment adjusts to the remaining amount. Use **Draft monthly recoveries** to prepare deductions for separate payroll review. Open a loan and choose **Propose correction** for a confirmed early payoff, an approved write-off, or a revised schedule. Resolve linked payroll drafts and confirm settlement of prior deductions first. While the correction awaits review, the original schedule stops creating recoveries. Approval closes the original schedule and links a replacement schedule for a reschedule. Payoff and write-off retain the original contract and correction history.
- Open **Offboarding & assets → Full and final settlement** after recording an exit. Finance can enter approved component amounts or let the workpaper multiply approved units by their rates for unpaid wages, leave encashment, gratuity, and notice shortfalls. The evidence records the rate, units, and exact rounded amount. Exclude amounts covered by regular payroll. A separate reviewer approves, and authorized finance records the independently confirmed external result.
- **Workpaper history** shows each version's submission, approval or return, and external settlement reasons. If the settlement status was recorded directly from Offboarding, the settlement page shows that saved reason with the status and any external reference.
- Staff can choose an English, Hindi, or Bengali reference tag in the account menu. The interface, forms, and validation messages use English. User-entered descriptions and policy terms display as entered.

## Bangladesh payroll

For a Bangladesh organization with BDT payroll, open **Payroll preparation → Draft payroll calculation → Bangladesh payroll workpaper** from a saved gross calculation. Enter the verified taxable pay, withholding amount, approved policy version, and separate calculation reference for each included employee. The workpaper calculates the projected balance. An authorized reviewer checks a current source, approves or returns it, and can void the approval so the preparer can submit a new revision.

Finance users with company-wide payroll export access can download the reconciliation CSV after all included employees have current approved workpapers. It records the month, employee, taxable amount, withholding, projected balance, and review references for independent reconciliation.

Migration **2026-12-15-000021** stores the approved policy and calculation evidence on the workpaper. Bangladesh payroll supports policy-based withholding, a separately reviewed final payroll lock, bank files generated from a reviewed BDT layout, external payment confirmation, and a payment-month filing workpaper and history. Earlier workpapers remain readable and exportable. Capture an approved policy and re-review those amounts before final payroll. [Payroll production acceptance](11-payroll-production-acceptance.md)

## Outgoing email

The provider dropdown fills Gmail or Outlook (Microsoft 365) with port 587 and STARTTLS, and Zoho or Hostinger Email with port 465 and implicit TLS. Custom SMTP starts with port 587 and requires an approved server. Saved port overrides are retained on opening the form. Personal Outlook.com requires OAuth, which this password-based SMTP client does not support.

Type an approved hostname in **SMTP server** or select a suggestion. For Hostinger Email, select **Hostinger Email** or type `smtp.hostinger.com`. Use your full mailbox address as the SMTP username and enter the mailbox password. Changing the server requires a fresh password.

1. Apply `php spark migrate --all` for migration `2026-12-28-000002`. Use the existing application encryption key (at least 32 bytes). Keep it backed up separately and do not replace it during setup. Set `app.baseURL` to the public HTTPS address before inviting external users. A localhost link only works on the host machine.
2. Open **Super Admin → Delivery settings → Configure SMTP**. This sender is shared across organizations. For a custom server the deployment operator can add trusted DNS names with `notifications.smtpAllowedHosts = 'smtp.example.org,relay.example.org'` in the private environment.
3. Choose 587 with STARTTLS or 465 with implicit TLS. Enter the provider username, SMTP credential or app password and verified sender. Use a provider that supports password authentication. Leave the two switches off, save, then select **Send test email**. Check the signed-in administrator's inbox. Server acceptance alone cannot confirm arrival.
4. Enable invitations for new employee, user and organization administrator invites. Each new invitation sends one email after the database commit. The separate one-time code expires in 48 hours. If delivery is off or unconfirmed, share the original code privately. Existing invitations are not resent.
5. Enable announcement notifications to override the existing CI4 email transport for the announcement command below. The switch does not start the command or grant consent. Shield sign-in verification keeps using the original CI4 email configuration.

Edit the sender with a blank password to retain its encrypted credential. Supply a new credential when changing username or server. To roll back, disable both switches and retain the profile table. Revoke the provider credential if retiring the sender.

## External announcement delivery

1. The platform operator selects requested channels under **Super Admin → Delivery settings**. The employee opts in or out under **My notifications → Delivery preferences**. Verify the sender and receiving mobile number with the delivery owner before enabling a phone channel. Email consent is tied to the employee’s current account email and employees must opt in again after changing it.
2. Configure the existing CI4 SMTP sender for email and enable TLS as required by the approved server. For Twilio, use the secrets `notifications.twilioAccountSid` and `notifications.twilioAuthToken`. Set `notifications.twilioSmsFrom` and `notifications.twilioWhatsAppFrom` to approved international sender numbers. Set `notifications.twilioWhatsAppContentSid` to the approved generic WhatsApp template. The external message directs the recipient to **My notifications** without sending the title or body. [Twilio Messages API](https://www.twilio.com/docs/messaging/api/message-resource)
3. For each verified mobile number, create an HMAC-SHA256 of `tenant_id:company_id:employee_id:+international-number` with the deployment secret `notifications.phoneVerificationKey` of at least 32 characters. Set `notifications.verifiedPhoneDigests` to the comma-separated list of verified hexadecimal digests. Keep the verification inputs and rotation procedure in the secret store. Remove the digest when phone ownership changes.
4. The command checks one published announcement. Verify a synthetic recipient and review the dry run before enabling `notifications.outboundEnabled = true` and using `--send`.

~~~powershell
& D:\xampp-8.2\php\php.exe spark hrm:deliver-announcement COMPANY_ID ANNOUNCEMENT_ID
& D:\xampp-8.2\php\php.exe spark hrm:deliver-announcement COMPANY_ID ANNOUNCEMENT_ID --send
~~~

Delivery checks the current audience, active account, tenant channels, and consent before reserving each attempt. An accepted attempt records provider acceptance. The command reports channels that still need provider setup and counts outstanding attempts on repeat runs. Review any `review` or interrupted `reserved` attempt with the provider before sending a replacement. Repeating the command skips prior attempts. Authentication email continues to use Shield’s existing configuration.

## Stripe subscription tracking

In an approved Stripe test account, create a hosted Payment Link for the subscription price. Configure `billing.stripeEnabled = true`, `billing.stripeMode = test`, and `billing.stripeWebhookSecret` in the environment. Optionally set `billing.stripeCheckoutLinks` to a JSON object mapping tenant IDs to their approved Stripe Payment Links. Keep the test and live configuration separate. [Stripe hosted Payment Links](https://docs.stripe.com/payment-links/share)

Register `POST /billing/webhooks/stripe` at the application's HTTPS URL. Select **Your account** and use snapshot events `customer.subscription.created`, `updated`, `deleted`, `paused`, and `resumed`. Include the configured CI4 index page in the address if the deployment requires it. Complete checkout in Stripe and link the resulting subscription ID to the correct tenant in **Super Admin → Delivery settings**. If a status event arrived before linking, resend it from Stripe. The webhook validates the signature and mode, matches the exact subscription ID, ignores duplicate events, and preserves the latest known state. Conflicting states with the same provider timestamp require reconciliation. [Stripe webhook setup](https://docs.stripe.com/webhooks)

Stripe handles checkout, payment details, invoices, and renewals. HRM shows the linked status. The platform operator can enable plan enforcement per tenant under **Delivery settings**. It starts off. A positive limit caps active employee records across the tenant's companies. Zero allows unlimited seats. Onboarding activation, direct active creation, and reactivation or rehire check capacity. The plan controls access to Tasks, Projects and Timesheets, Field duties, Expense claims, and Training. The ordinary role and branch checks still apply. The configured plan governs access independently of the Stripe webhook. The billing owner must approve the recurring price, account and live links before switching to live mode.

## Verification

Run the full suite from the project root with the SQLite extension enabled.

~~~powershell
& D:\xampp-8.2\php\php.exe -d extension=sqlite3 tests/admin-smoke.php
~~~

The SQLite suite uses synthetic accounts, a fresh in-memory database, and a table prefix. It verifies loan and exit calculations, payroll approvals, BDT statutory calculations and settlement, exact bank output, filing evidence, reference language tags, timesheet approval, milestone privacy, private tax certificates, policy receipts, and delivery controls. Repeat the suite with an [empty, disposable local MySQL schema](05-delivery-testing.md#legacy-pdf-encryption-backfill), verify any newly added migrations in the target environment, and test signed-in forms on desktop and mobile. Independently validate each country's payroll and complete its approval gates before real payment.
