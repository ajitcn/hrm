# Payroll calculations and delivery

Apply the payroll migrations through `2026-12-15-000002`. The configuration starts empty. Use the organization’s approved schemes, employee coverage, inspected bank specifications and independently checked examples. Reports and upload files are derived from locked payroll, with separate permissions for bank files and statutory filings.

## Employee coverage and organization defaults

In **Salary & Compensation**, select a payroll month to see a full-month estimate for India. The calculation uses fixed pay, basic pay, employee overrides, inherited amounts, applicable branch PT and scheduled approved plan installments. It excludes employer contributions. Unset amounts are flagged. Final payroll can differ after policy review, attendance, loans and variable inputs.

Apply migration 2026-12-29-000003 with php spark migrate to enable **Edit salary structure**. Correct the latest open structure in place with a reason. The same effective month, currency, statutory settings and saved plan amounts remain in force. The private correction log retains both sets of amounts. A pending or approved performance review linked to that salary, a protected payslip or a locked run prevents correction. For later changes use **Add salary structure** and check the new version’s deductions. Capture a fresh draft before payroll review. Roll forward to preserve correction history.

### Salary Deductions

For India payroll, open **Payroll Settings → Salary Deductions**. The same editor is available from **Statutory payroll → PF, ESI & PT defaults**. Choose the effective month, coverage defaults and calculation for each recurring amount. Enter a reason. Use **Employee Salaries → Salary & Compensation → Salary Deductions → Edit deductions** for individual exceptions. Employee choices are effective for the selected salary structure. Check them when creating a new structure. Save a later effective month with a blank value to stop a default or return an employee to inheritance. Entering zero explicitly overrides a default.

Fixed INR amounts apply once per included month. Percentage rules use earned basic pay after attendance proration or gross earnings including variable earnings and excluding reimbursements. Enter a percentage as a number between 0 and 100 with up to two decimals. Payroll rounds each result to the nearest paise, half up. The organization must choose the appropriate basis and validate amounts. These configurable rules do not determine legal liability.

Capture a new draft after changes. The named **Other deduction** appears once in calculation lines before statutory deductions. Do not repeat a loan, deduction plan or existing payroll input here. A negative balance blocks processing. PF, ESI, PT and TDS amounts are calculated for statutory reconciliation under the applicable approved policies. Check the amounts and reference, then follow existing review and final approval steps. Employer contributions are separate from employee deductions. Automatic PT policies take precedence. Optional approved formulas can replace the configured values at reconciliation. Without a configured amount or formula, applicable contributions still require verified input.

Rules are stored in the existing applicability history and captured in fresh drafts. Changes do not rewrite earlier snapshots, locked pay or published payslips. No additional database migration is required if the applicability migration is installed.

For an employee with professional tax set to **Applies**, open **Set PT amount** or **Edit PT amount** in the salary overview. Enter the monthly INR amount, effective month and reason. A blank amount clears the suggestion. Zero explicitly suggests zero. The amount belongs to the employee, branch and salary version. Capture a fresh draft after changes. An approved manual branch policy allows the amount to prefill statutory reconciliation for verification and approval. Automatic policies take precedence and use actual payroll gross. The employee overview estimates automatic PT from fixed pay. Use **View branch PT policy** to inspect the applicable version before proposing any branch-wide change.

Apply the 29 December 2026 payroll applicability migration with `php spark migrate`. It adds an append-only history table. It does not update existing profiles or saved runs. Retain this table during rollback and use a forward migration for corrections.

For India payroll, open **Payroll Settings → PF, ESI & PT defaults** with company-wide employee, payroll input and statutory management permissions. Choose the effective month, enter the default monthly PT amount and give a reason. The amount feeds fresh payroll drafts for existing and new employees marked **Applies** under approved manual PT policies. Leave the default blank to remove it from the chosen month. Changes preserve earlier months, saved snapshots and locked payroll.

The PF, ESI and PT coverage choices prefill new salary structures. They do not change existing employee eligibility. An individual PT amount takes precedence over the default, including an explicit zero. Clearing the individual amount restores inheritance. Approved automatic branch slabs continue to govern automatic calculation.

In **Employee Salaries** or **Process Payroll**, select the month and use **Edit statutory settings**. Employee administration and payroll input permissions must cover the employee’s branch. This includes your own active salary record. Confirm the effective month, coverage and reason. The change applies to that salary structure from the selected month until a later decision or salary version takes effect. The earliest permitted month follows the latest payroll lock or filed payslip and cannot precede the most recent decision for this structure. A same-month correction retains the earlier decision in history. An employee with fixed pay only needs a salary structure first.

Capture a fresh payroll draft to include changes. Prior snapshots stay unchanged and statutory reconciliation, independent approvals and release gates still apply.

For a hire marked **Ready to invite**, open **Employee actions → Payroll → Deduction plans**. A pending draft prompts for activation first. **Activate and continue** transfers saved records and opens the selected page without granting login access. An already active employee opens directly. A deduction plan needs an effective salary.

1. In **Statutory payroll**, choose **Propose statutory policy → Professional tax**. Set the effective month, branch and state. The dated reference schedules in `app/Modules/Payroll/Config/india-pt-presets.json` link to their sources. Verify amendments, exemptions, fractional wage treatment and local authority coverage before use. The first suggested month excludes partial transition months.
2. Check the inclusive limits and monthly amounts. A blank February field inherits the monthly charge. Enter a separately checked gross and expected PT for each schedule. For Maharashtra, confirm the employee profile classification. Missing or unsupported classifications block automatic reconciliation. Other states can use verified custom monthly slabs. Use manual reconciliation for annual, half-yearly, local or non-gross calculations.
3. Submit and open **Approve policy** with a reason. Organization-wide HR and Organization Admin can approve their own policy. To change an approved schedule, open it and choose **Propose a new version**.
4. Choose **PT → Applies** in the employee's statutory settings. Capture a fresh draft and check **Professional tax** in statutory reconciliation. Gross excludes reimbursements. The employee deduction is included once in the reviewed balance. Keep PT out of discretionary deduction plans. Existing manual and optional formulas retain their treatment.

## Payroll & Salary

Start on **Payroll Dashboard**. Choose the payroll month and use the counts to filter **Employee Salaries**. Select a name to open **Salary & Compensation**. Pending starters open onboarding. Monthly fixed pay reflects the live salary version. Deductions and balances reflect the saved payroll calculation. A blank balance means no verified figure is available. A draft balance excludes statutory deductions. Net pay comes from a final run.

Use **Process Payroll** for attendance, inputs, calculation, reconciliation and approval. Open **Payslips & Payments** for payroll history and delivery. Use **Payroll Settings** for statutory policies, defaults and available configuration tools.

On new manual inputs, statutory proposals and India statutory reconciliations, authorized HR can choose **Send for review** or **Approved**. Provide an approval reason when approving immediately. One-time inputs also offer **Draft**. Choosing Approved records the normal submission and decision together. This does not publish payslips, release payments or authorize changes to personal pay.

## Automatic statutory calculations

Open **Payroll & Salary → Payroll Settings → Statutory payroll**. Propose a version with an official source, reviewed terms and a formula. Capture a fresh draft after approval. In **Statutory reconciliation**, select **Calculate this amount** for optional formulas. Automatic PT needs no checkbox. Organization-wide HR and Organization Admin can approve India entries they prepared for other employees. The decision requires a reason. Final payroll release controls still apply.

In the settings JSON, write INR and percentages as decimal strings. Choose `paise`, `rupee_half_up` or `rupee_up` for `rounding`. Include an `examples` array with at least one checked example for each available TDS regime. Each example has a `month`, `inputs`, and expected `employee` and `employer` amounts. In a checked example with a gross basis, provide `inputs.gross`.

| Scheme | Formula inputs |
| --- | --- |
| PF | Use `basis` of `gross` or `verified_wage`. Enter the employee and employer percentages on the policy form. An optional wage limit on the policy caps the contribution basis. A verified wage example uses `inputs.wage`. |
| ESI | Use the same wage-basis and rate fields. Coverage is decided in the employee profile. If the approved rule exempts the employee share for a daily wage threshold, set `employee_exempt_at_or_below` and supply the verified `daily_wage`. |
| Professional tax | Use a wage basis and ordered `bands` with inclusive `to` limits, a flat `charge` and optional calendar `months` overrides. Set the last limit to `null`. The captured home branch selects the jurisdiction. |
| TDS | Set the starting `tax_year`, ordered progressive `bands` with `to` and `percent` entries, the upper validated `supported_through` limit and `cess_percent`. Optional settings include `rebate_through`, `rebate_limit`, `rebate_marginal_relief` and `annual_rounding`. Place these fields under each named `regimes` entry when using multiple regimes. Verify projected taxable income, earlier withholding, expected payment date and remaining payments including this run. Use manual reconciliation for cases requiring surcharge, special rates, or other treatments outside the approved formula. |

Synthetic format example for a branch policy

```json
{
  "basis": "gross",
  "rounding": "paise",
  "bands": [
    {"to": "300.00", "charge": "0.00"},
    {"to": null, "charge": "3.00", "months": {"12": "4.00"}}
  ],
  "examples": [
    {"month": "2026-12", "inputs": {"gross": "333.33"}, "employee": "4.00", "employer": "0.00"}
  ]
}
```

For a TDS example, use the keys `taxable_income`, `prior_withholding`, `payment_date`, `remaining_payments` and `regime` in `inputs`. Select a tax year and regime based on the expected payment date and the approved employee tax inputs. Reconcile changes to the payment date or employee declarations before release. [Income Tax Department guidance on the transition and salary TDS](https://www.incometax.gov.in/iec/foportal/help/all-topics/e-filing-services/%20tds%20compliance-faq)

## Bank upload files

From **Final payroll → Bank layouts**, enter the bank's specification reference and propose the layout. A separate reviewer approves it. On a locked run, **Bank upload file** generates the payment file for the positive net payments. The separately granted bank-file permission permits generation and download. The encrypted file captures the account details and payment amounts used at generation. Repeat downloads return the original bytes. An independent reviewer can void an unused or rejected file before settlement and authorize a new generation. The bank portal handles upload and payment authorization.

The layout accepts these properties

- `filename` with optional `{period}`, `{run}`, `{version}` and `{payment_date}` substitutions. End the name in `.csv`, `.txt` or `.dat`.
- `delimiter` of `comma`, `pipe`, `tab`, `semicolon` or `fixed`. Use `line_ending` of `LF` or `CRLF`, `encoding` of `ASCII`, `UTF-8` or `UTF-8-BOM`, and `quoting` of `csv` or `none`.
- `header` as a boolean for column labels and `date_format` as one of `Y-m-d`, `dmY`, `d/m/Y`, `d-m-Y` or `Ymd`.
- `columns` as an ordered array of objects with a `field`, optional `label` and `value` for constants. Available fields are `account_number`, `ifsc`, `beneficiary`, `bank_name`, `employee_number`, `amount`, `amount_minor`, `payment_date`, `period`, `currency`, `transaction_reference`, `debit_account` and `constant`. Include the beneficiary account and one amount type.
- Optional `prefix` and `trailer` control records have one array of columns each. Their fields are `row_count`, `total`, `total_minor`, `period`, `run_id`, `currency`, `debit_account`, `payment_date` and `constant`.
- For fixed-width layouts use ASCII and `none` quoting. Every column needs a `width` in bytes. Optional `align` is `left` or `right`, and `pad` is a space or `0`.

## Filing workpapers and submission history

Open **Final payroll → Statutory filings** with the statutory filing permission. PF, ESI and professional tax workpapers use the locked wage month. Select a branch where the registration scope requires it. TDS groups settled salary by the actual payment-date quarter and identifies the applicable Form 138 or Form 24Q workflow. Reconcile sources paid outside this workspace with the workpaper before submitting. [Income Tax Department Form 138 manual](https://www.incometax.gov.in/iec/foportal/newformpage/forms/form138-um)

For a regular monthly EPFO ECR from September 2025, select the establishment scope and download the supplement template. Enter verified whole-rupee wages, the EPS allocation, full NCP days and refunds. Upload the completed supplement to generate the ECR text. The employee share comes from locked payroll and the EPS and employer PF shares must add up to the locked employer contribution. Validate the file and complete any establishment-level details in EPFO. Arrears and exceptional ECR variants use the portal’s corresponding workflow. [EPFO file structure](https://www.epfindia.nic.in/site_docs/PDFs/EPFOUnifiedPortal/Introduction_ECR2.0.pdf) [Government announcement on the revamped ECR format](https://www.pib.gov.in/PressReleasePage.aspx?PRID=2209767&lang=1&reg=3)

Use the ESI and professional tax workpapers to enter the local registration and period details in the relevant portal. Use the quarterly TDS workpaper to prepare and validate the official file in the applicable utility. After external submission, record its reference and subsequent acceptance or rejection in HRM. Each submission retains an encrypted copy of the workpaper and its fingerprint. [ESIC contribution guidance](https://esic.gov.in/Publications/RevenueManual.pdf#page=148) [Income Tax Department filing steps](https://www.incometax.gov.in/iec/foportal/newformpage/forms/form138-um)


### Monthly salary review

1. Under Payroll Settings open Salary Deductions. Authorized organization users can also open Salary defaults from Process Payroll. Coverage uses the starting salary month. Recurring rules resolve each payroll month unless overridden.
2. Under Add employee → Job Information, enter the monthly amount, month and fixed components to create a full Indian salary structure. Enter basic pay explicitly, including zero where applicable. The components must sum to the monthly amount. Amount and month alone retain the salary-only workflow. Apply migration 2026-12-29-000004 before enabling staged structures. The nullable column on the restricted onboarding salary table is retained on rollback.
3. In Process Payroll select the month and open an employee menu to edit pay, coverage, deductions or add an adjustment. The full-month estimate excludes attendance adjustments and one-time inputs. Check incomplete rates and compare with the saved calculation. Capture a fresh draft after edits, reconcile attendance, calculate and complete applicable statutory reviews.
4. Under Review & lock submit the final run. The eligible independent reviewer checks the entire roster and net total, selects all employees and records a reason. The selection binds to the submitted snapshot across all branches, pages and filters. Changed sources block the lock. Payment reconciliation and payslip publication remain separate.
