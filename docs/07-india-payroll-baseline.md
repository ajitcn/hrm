# India payroll: development baseline

Client delegated selection of practical defaults on 9 December 2026. These defaults support implementation and synthetic tests; they are not a determination of legal compliance or independently reconciled payroll. India is the default country, INR the currency and Asia/Kolkata the business timezone; company and country settings remain configurable and effective-dated.

## Payroll preparation

Open **People → Payroll → Payroll preparation** with organization employee and payroll-input permissions. The selected calendar month uses the company time zone. Employee filters use current home branches. The report includes recorded hires and exits relevant to the month, pending account setup, and out-of-window records with a draft deduction or recorded advance that needs review. Unknown joining dates remain visible for follow-up.

The fixed salary is the latest saved version effective by the selected month. Check for a matching salary structure on that version and review unset applicability flags. Deduction drafts show stored installment amounts for active drafts covering the selected month. Advances show non-voided payments dated in the selected month. Amounts are kept in their recorded currencies. Use the source record to make changes through its existing permissions and audit trail.

The Branch attendance tab requires attendance access. It shows the latest operational review per visible branch. For a selected branch, a user with leave access can also see whether its inputs have changed since review. Payroll calculation requires the approved attendance lock and other release gates below.

## One-time payroll inputs

Run `php spark migrate --all`, then open **People → Payroll → One-time payroll inputs** or follow the link from Payroll Preparation. A preparer with company-wide employee and payroll-input permissions can record a bonus, incentive, arrears amount, reimbursement, or authorized deduction for a linked employee. Enter the payroll month, positive amount in the organization’s supported currency, reason, and supporting authorization or source reference. Each employee can use a source reference once across payroll months. Drafts keep their original employee and branch. The preparer may revise the month, amount, and reason before submission or after a return. Drafts without an advance link can also change type within the unlinked input categories.

For an advance already paid, open the employee’s **Employment history** and choose **Schedule recovery** on the payment. A recovery keeps its payment link throughout review and history. Choose the payment month or a later payroll month and enter the installment amount. Approval checks the cumulative approved amount across all months under the employee lock. Pending drafts reserve no balance. Voiding an approved installment releases its reservation when allowed by the payslip guard. The payment can be voided after all approvals against it are resolved.

Submission moves the input to **Awaiting review**. An administrator with **Review one-time payroll inputs** and the two underlying permissions can approve it or return it with a reason. The preparer and beneficiary cannot approve the entry. The preparer can withdraw an unresolved input, and a separate reviewer can void an approved entry before a payslip is filed for its month. A pending or published payslip blocks new drafts, changes to terms, submission, approval, and voiding for that employee and month. Returning and withdrawing unresolved entries are still available. Every action appends a restricted history revision. The general audit stores the actor, scope, action, and state changes.

## Recurring deduction plans

When the employee has no salary, choose **Set up salary** on Deduction Plans. Saving the salary structure opens the new deduction plan editor for the same employee. If the only available salary starts in a later month, the new plan defaults to the earliest available month.

In **Employee Details → Deduction Plans**, save a plan as **Draft** or **Approved**. Drafts stay in planning. In each scheduled open payroll month, calculation automatically uses the approved plan’s saved installment amount for an included employee. The amount stays fixed after a salary change. Approval covers the whole schedule. An existing one-time payroll input already linked to that plan and month retains responsibility for the installment, including if it was withdrawn or voided. Cancellation stops scheduled installments from the company’s cancellation month onward. A month excluded from payroll creates no catch-up deduction.

Starting with the first company payroll month after its final month, an approved plan appears on the organization dashboard under **Deduction plans ready to close**. Use **Review and close** to retain the closed plan in employee history. Closing preserves the schedule for earlier open payroll months. Locked payroll preserves its original amounts.

Payroll Preparation shows counts of draft or returned, awaiting-review, and approved inputs for the chosen month and recorded branch. Input approval records an amount for future payroll use. Payroll calculation, tax treatment, payment, and payslip filing follow their own workflows and release gates.

## Draft payroll runs

Run `php spark migrate --all`, then open **People → Payroll → Payroll preparation → Draft payroll runs**. The workspace requires company-wide employee, payroll-input and attendance access. Select a company payroll month and inspect employee inputs, one-time inputs, and branch review references. Display filters affect the screen only. A capture includes the whole company’s candidate records for the month.

Capture a draft with a reason to preserve the effective salary and structure versions, employment evidence, approved one-time input versions and amounts, approved deduction plan installments, unresolved input references, recorded advances, deduction drafts, and branch attendance review references. Pending account setup stays visible as a separate candidate type. Amounts remain in their stored currencies and are displayed separately. Drafts may be captured while records still need review. Later changes can produce a new numbered version. Use **Changes from prior draft** to see which inputs or branch review references changed. Replaying a capture or recapturing unchanged current inputs retains the same version.

A captured draft supports reconciliation. Branch review references record operational review status at capture. Finalized payroll attendance, calculation, approval and payment use separate release gates. Capture reasons and financial values stay in the restricted draft record.

Use the action in the saved draft heading to continue. It leads to **Reconcile attendance** before a compatible month lock, **Draft calculation** once the captured employee roster is covered by the lock, or **Open final payroll** once final payroll is locked. Use **More actions** to return to live inputs or open the related worksheet.

## Payroll attendance reconciliation

Apply the migrations and open a saved draft payroll run, then choose **Reconcile attendance**. Company-wide Employees, Payroll Inputs, Attendance and Leave access is required. Complete the operational Attendance Month-End review for each branch with recorded activity. A branch with no activity supplies no assumed absence or payable status. If the captured employee roster changes, capture a new payroll draft.

Classify each eligible employee’s calendar days using the recorded work and leave evidence. Use Payable for paid workdays, holidays, weekly offs and paid leave within employment, Outside employment for days outside the applicable employment period, and the explicit half-day or full-day unpaid leave and unpaid absence options for verified unpaid time. The same day can contain one unpaid half in each category. The worksheet stores integer half-day units and calculates payable days by subtracting the two unpaid categories from eligible days. Blanks require classification or an explicit fill choice. Exclusions require a reason. A pending onboarding record must be linked and recaptured before it can be included.

A separate user with **Review and finalize payroll attendance** must approve each line. The reviewer cannot be its preparer or beneficiary. Locking assembles the approved lines and verified branch evidence into an immutable period record. A changed source review requires a new review cycle. Reopening starts a fresh cycle and preserves prior locks. A filed or published payslip blocks opening, changing or reopening the affected company month. Calculation and payslip release remain separate workflows.

## Draft payroll calculation

Apply the migrations and choose **Draft calculation** from a captured payroll draft. A current attendance lock must cover the same employee roster and unchanged branch evidence. You can use a newer payroll draft against an existing lock when the roster and attendance evidence match. If salary, one-time inputs, or approved deduction plan installments change after capture, capture the current inputs before calculating again.

The gross calculation uses the locked payable half-days divided by calendar days, rounds each fixed component in minor units, and adds approved bonuses, incentives, and arrears at their recorded amounts. Approved reimbursements, one-time deductions, recurring plan installments and advance recoveries appear as separate lines. The draft balance before statutory deductions equals gross earnings plus reimbursements minus approved deductions and recoveries. A negative balance blocks saving the calculation until it is resolved. Unresolved one-time inputs, approved one-time inputs on excluded employees, currency mismatches, and missing or inconsistent fixed salary structures for employees with payable days also require review. Saved calculations preserve the amount lines, formula version, payroll draft, and attendance lock. Statutory treatment, net pay, final approval and payments use their own release gates.

## Statutory policy configuration

Apply `php spark migrate --all` and open **Configuration → Settings → Statutory payroll** for an organization configured for India and INR. Record PF, ESI and income-tax withholding policies for the company. Record professional tax by branch with its verified state or union territory. Confirm the employee home-branch mapping and the applicable registration jurisdiction before using a policy for money. Each proposal records its start month, applicability decision, official source reference and policy terms. Optional PF and ESI percentage fields preserve up to four decimal places and the optional INR wage limit uses minor units. The terms field records the reviewed wage basis, schedules, eligibility, exceptions and rounding.

The preparer needs **Propose statutory payroll policies** with company-wide Employees and Payroll Inputs. A different account with **Review statutory payroll policies** and the same base access can approve or return a proposal with a reason. The preparer can withdraw an undecided proposal. To correct or revise terms, propose a new version from the policy detail. The approved version with the latest start month on or before the payroll month supplies policy evidence. An approved replacement for the same start month retains the original version and decision. Approval rejects a proposal if its same-month predecessor changed after submission.

The payroll draft captures the effective approved versions. **Draft calculation** shows captured sources, missing approvals, and unresolved or conflicting PF, ESI and professional tax applicability in the captured salary profiles. Pending proposals may appear as review reminders on the live preview. Saved calculations display captured evidence. Capture a fresh draft if an applicable approved version changes. Policies start empty and this workflow records configuration only. The existing calculation stops at the balance before statutory deductions. Applying statutory amounts requires verified parameters and independently reconciled examples, including employee tax inputs and any relevant prior-period earnings or withholding.

## Statutory amount reconciliation

Apply `2026-12-14-000011_CreatePayrollStatutoryReconciliation`. Open a current saved draft calculation and choose **Statutory reconciliation**. Resolve missing approved policies and PF, ESI and professional tax applicability in the source records, then capture and calculate a fresh draft. Each calculated employee requires explicit policy coverage for all four schemes. Professional tax takes its captured policy from the employee’s home branch.

A preparer with **Record statutory payroll amounts** and company-wide Employees, Payroll Inputs, Attendance and Leave can enter verified employee deductions and PF and ESI employer contributions in INR. Use zero where an applicable scheme yields zero. Provide a reference to the independently checked external calculation. A separate authorized **Review statutory payroll amounts** reviewer checks the supporting calculation and approves or returns the submission. The employee cannot prepare or decide their own reconciliation. Approved amounts retain the saved calculation ID and scheme policy IDs. A void requires a reason and preserves the approval and its amounts in history. A stale draft or a filed payslip blocks changes to approved effects.

The draft balance after statutory deductions subtracts the approved employee amounts from the balance before statutory deductions. Employer contributions appear separately. A negative balance blocks submission, and company totals become available once all calculated employees are approved against current sources. The worksheet can calculate amounts from approved formulas or record external deductions and contributions as draft evidence. [Automatic statutory calculations](09-payroll-delivery.md#automatic-statutory-calculations)

## Final payroll runs

Apply `2026-12-14-000012_CreateFinalPayrollRuns` and `2026-12-14-000013_LinkPayrollAdjustments`. Open a current saved calculation and choose **Statutory reconciliation → Final payroll**. A preparer with **Prepare final payroll runs** submits the run with a reason once every included employee has an approved statutory reconciliation. An account with **Approve and lock payroll runs** can return the submission or verify and lock it. The reviewer must differ from the preparer, and included employees cannot act on their own run. These grants also require company-wide Employees, Payroll Inputs, Attendance and Leave access.

Approval rechecks the calculation, attendance lock and employee statutory revisions under the company and employee locks. A changed source requires a fresh submission. A company has one pending or locked run for a payroll month. A locked run retains its source versions, roster, earnings, deductions, statutory amounts, employer contributions and net pay. New salary versions for an included employee start after their latest final lock. Record later corrections as linked arrears or authorized deductions from the locked employee row. Each correction must be in a later open payroll month and follows the existing one-time input review.

**Publish generated payslips** releases the individual statements from the locked figures. Employees open them through **My payslips** and can print or save as PDF using the browser. The separately authorized **Export payroll registers and record settlements** grant provides a reconciliation CSV and records an already confirmed whole-run payment against the exact locked net amount. The register excludes bank account details. The organization approves its bank upload format, separate transfer process and statutory filing before a production release.

Final payroll includes separate bank upload files and statutory workpapers. Bank files use a reviewed layout and freeze the encrypted file at generation. Filing workpapers, regular monthly PF ECR generation and authority status records use locked payroll data. [Payroll delivery](09-payroll-delivery.md)

## Default calculation

- Use calendar-month periods and calendar-day proration. Denominator = actual calendar days in that month; payable days = eligible employed calendar days minus approved unpaid leave and finalized unpaid absence, including half-day fractions. Paid holidays, weekly offs and paid leave remain payable within employment dates. Do not double-deduct overlapping categories.
- Prorate fixed monthly earning components individually by payable days / calendar days. Add approved variable earnings, overtime and reimbursable expenses as separate lines. Reimbursements are not automatically treated as taxable or exempt; configure after review.
- Deduct applicable employee contributions, tax, approved loan installments and other approved deductions as separate lines. Employer contributions are separate employer costs, not employee deductions. Negative net pay is flagged for review.
- Use exact decimal arithmetic. Round each displayed component to two decimal places using half-up; sum rounded lines for the payslip. Statutory rounding overrides this only when verified for the scheme. Snapshot inputs, effective policy versions, formulas and rounding.
- Approve overtime explicitly; rate and legal minimum require verified configuration. Lock attendance before calculation, compare changes, require an authorized approver distinct from the preparer, and lock the run. Later changes are linked adjustments; bank-file creation is not payment confirmation.

## Synthetic examples, not statutory calculations

1. A 30-day month, monthly fixed earnings ₹30,000, employed all month, 2 unpaid days: payable 28; earned fixed pay = ₹30,000 × 28 / 30 = ₹28,000. With ₹1,000 approved bonus and ₹500 independently configured deduction, net = ₹28,500. Holidays and paid leave are included in the 28 payable days.
2. A 31-day month, employee joins on day 16, no unpaid leave: 16 eligible calendar days; ₹31,000 fixed pay × 16 / 31 = ₹16,000 before other lines.
3. A 30-day month, ₹30,000 fixed pay, half-day unpaid leave: 29.5 payable days; earned fixed pay ₹29,500 before other lines. Do not also deduct the same half day as absence.

These examples test arithmetic only. A separate payroll specialist must independently reconcile representative real cases, salary structures, payslips, bank files and statutory calculations before payment. Test mid-period changes, exits, rounding, leave reversals and locked-period adjustments.

## Statutory and production gates

PF, ESI, professional tax, income tax/TDS, gratuity and leave encashment vary with employee, employer, jurisdiction and effective date. Use versioned, authorized configuration and explicit applicability; do not assume a rate, ceiling or exemption from examples. A government announcement describes a change to the EPF coverage ceiling, illustrating why the operative notification, effective date and employee circumstances must be checked. Sources: [PIB announcement](https://www.pib.gov.in/PressReleasePage.aspx?PRID=2311548&lang=2&reg=48), [EPFO scheme text](https://pdunass.epfo.gov.in/wp-content/uploads/pdunass-documents/research/e-resources/labour-codes/schemes-2026/epf-scheme-2026.pdf), [Ministry of Labour FAQs](https://www.labour.gov.in/static/uploads/2026/11/da640b1558a315e81e22ce5ac12f463f.pdf). Verify current primary sources and professional advice at production time.
