# Payroll calculations and delivery

Apply the payroll migrations through `2026-12-15-000002`. The configuration starts empty. Use the organization’s approved schemes, employee coverage, inspected bank specifications and independently checked examples. Reports and upload files are derived from locked payroll, with separate permissions for bank files and statutory filings.

## Automatic statutory calculations

Open **Configuration → Settings → Statutory payroll**. Propose a version with an official source, reviewed terms and a formula. A different reviewer approves the version. Capture a fresh draft when approved policy settings change. Per employee, open **Statutory reconciliation** and select **Calculate this amount** for an applicable scheme. The submitted reconciliation shows the calculated amounts and inputs for separate review. Record verified manual amounts for exceptions.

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
