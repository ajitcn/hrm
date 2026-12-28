# Payroll production acceptance

## Reconciled India test case

These figures are synthetic test inputs. The expected result below is calculated independently from the application output, using the attendance allocation, component values, and deductions defined in the test fixture. The amounts establish that the workflow reconciles. The payroll owner supplies and verifies the actual statutory rates, eligibility, rounding, and effective dates for each organization.

| Item | Independent calculation | Expected INR |
| --- | --- | ---: |
| Fixed pay | Three components of 10,000.01 × 53 payable half-days ÷ 60 calendar half-days. Each rounds to 8,833.34. | 26,500.02 |
| Gross | Fixed pay 26,500.02 + approved bonus 700.75 | 27,200.77 |
| Draft balance | Gross 27,200.77 + reimbursement 200.55 − advance recovery 350.25 | 27,051.07 |
| Employee PF, ESI, and withholding | 125.08 + 22.17 + 100.13 | 247.38 |
| Locked net pay | Draft balance 27,051.07 − statutory deductions 247.38 | 26,803.69 |
| Employer contributions | Employer PF 180.11 + employer ESI 41.22 | 221.33 |
| Employer cost | Gross 27,200.77 + reimbursed expense 200.55 + employer contributions 221.33 | 27,622.65 |

The sample bank file contains one payment of 26,803.69, a synthetic account with leading zeroes, and the run and employee references. The automated check compares the exported bytes, including separators and CRLF, with an independently written expected line. A replacement file requires a void and a new generation. Confirming the same external payment again keeps one recorded settlement and the original locked snapshot.

### Evidence required from the India payroll and finance owners

| Review | Record the following evidence before approval |
| --- | --- |
| Organization and branch coverage | Legal employer and establishment, covered branches and registrations, effective dates, and verified employee eligibility for each scheme. |
| PF and ESI | Current operative provisions, wage basis, rate and cap decisions, exempt and ineligible cases, separate employer amounts, rounding, and the independently checked expected results. Verify the EPFO file in the establishment’s portal. [EPFO revamped ECR announcement](https://www.pib.gov.in/PressReleasePage.aspx?PRID=2209767&lang=1&reg=3) |
| Professional tax | State or union territory, registration, approved bands and exceptions, and any month-specific amounts. Validate each relevant branch with the applicable authority. |
| Salary withholding | Applicable tax year and treatment, payment-date boundary, prior withholding, declarations, and adjustments. Compare the quarter’s settled payroll with the authority’s filing workflow. [Income Tax Department Form 138 user manual](https://www.incometax.gov.in/iec/foportal/newformpage/forms/form138-um) |
| Bank layout | Bank and product, specification revision, dummy input and expected output, approved sample or test-import result, file-level totals, rejected-row checks, and the separate bank portal authorization process. |
| Release sign-off | Name and role of the preparer and independent payroll reviewer, the runs and examples checked, the bank test result, dates, exceptions and approval references. Keep the approval evidence with the organization’s controlled payroll records. |

In HRM, the preparer submits each effective-dated statutory policy and bank layout. A different authorized reviewer compares it with the evidence and records approval or returns it. The independent run approval and external payment confirmation follow afterward. Real rules and the bank format stay pending until the owner supplies and signs the evidence.

## Bangladesh payroll walkthrough

1. Configure the organization for Bangladesh and BDT, and apply migration **2026-12-15-000021**. Under **Statutory payroll**, propose an employment withholding policy with its source, effective month, and verified applicability. A separate reviewer approves it. For an automatic policy, set the approved tax-year start month and schedule, enter independently calculated test examples, and use manual reconciliation for exceptions outside the schedule. [Bangladesh Income Tax Act, 2023, employment withholding provisions](https://nbr.gov.bd/uploads/acts/Income_tax_act_2023.pdf#page=75) [Current NBR withholding rules and amendments](https://nbr.gov.bd/regulations/rules/income-tax-rules/eng)
2. Save a current payroll gross calculation to capture that policy version. In the Bangladesh workpaper, supply monthly taxable pay and a reconciliation reference. For automatic withholding, supply independently verified projected annual taxable income, withholding already recorded, the expected salary payment date, and the number of scheduled payments including this one. Review the calculated amount before final payroll.
3. In **Final payroll**, a designated preparer submits the run. A different reviewer checks the current calculation and withholding revisions and locks it. Authorized staff can publish payslips and download the payroll register.
4. Propose a BDT bank file layout against the bank’s approved specification and have a separate reviewer approve it. Its columns include the account number, BDT amount and `routing_code`. Save employee bank details in the encrypted private record. Validate the file using the bank’s test process, then release it through the bank’s authorization workflow. [Bangladesh Bank BEFTN operating rules](https://www.bb.org.bd/aboutus/regulationguideline/beftn_operatingrules_v2.pdf)
5. Record the actual external payment date, reference, and exact locked net total. Under **Statutory filings**, choose the salary payment month. HRM produces a BDT withholding workpaper using settled runs and authorized e-TIN fields. Reconcile it against the applicable NBR portal return, file through the approved portal process, then record the acknowledgement and authority response. HRM retains an encrypted copy of the workpaper submitted for reconciliation.

A synthetic acceptance case uses BDT 30,000 monthly taxable pay, a fixture annual calculation of BDT 2,000, BDT 400 previously withheld, and four remaining payments. The current withholding is BDT 400 and the monthly net is BDT 29,600. Tests verify the independent policy and run approvals, an exact bank row, the payment reference, and a settled-month workpaper with BDT 400 withheld. These figures are for testing, with actual rates and returns supplied by the owners.

The policy editor accepts the existing withholding JSON fields `tax_year`, `bands`, `supported_through`, `rounding`, `cess_percent` and `examples`. Bangladesh also requires `tax_year_start_month` as a number from 1 to 12. For a policy with no approved additional levy, use an explicit zero for `cess_percent`. The format token `paise` rounds to one minor unit, which means one poisha for BDT. Examples provide `taxable_income`, `prior_withholding`, `payment_date`, `remaining_payments`, and the independently reconciled employee and employer amounts. [Calculation settings](09-payroll-delivery.md#automatic-statutory-calculations)
