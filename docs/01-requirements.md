# Requirements and scope

## Purpose and actors

One internal group platform supports multiple legal companies and branches, initially India and Bangladesh, with shared or separate HR access. An employee has one primary payroll company at a time and may receive explicit access to other branches or companies. Roles are scoped grants: platform operator, company HR/admin, branch manager, employee and custom roles. Managers and HR also mark their own attendance. No one approves their own request; platform technical access alone does not grant salary or approval authority.

## Capability inventory

| Area | Requested capability | Proposed delivery |
|---|---|---|
| Organization | Tenants, companies, branches, departments, dated assignments and scoped grants | Foundation |
| People | Lifecycle, identifiers, bank/KYC, manager, shifts, imports, profile requests, exit, training and qualification history | Foundation; sensitive fields controlled |
| Attendance | Authenticated web Tap In/Tap Out, optional branch and employee location radii, shifts, breaks, sessions and corrections | Phase one |
| Daily work | Meaningful report at checkout, assigned-task outcomes, emergency exception | Core |
| Leave and WFH | Versioned policy, ledger, half days, approvals, holidays, floating choices, WFH | Core; country rules pending |
| Mobility | Allowed branches, assignments, field and outstation events, multi-day duties | Phase one |
| Payroll | Locked attendance, salary versions, inputs, review, payslips, arrears, loans, expenses and statutory exports | Separate controlled phase |
| Admin | Scoped dashboards, audit, notifications, imports, reports, English interface, reference language tag, feature flags | Incremental |
| Extensions | Roster, assets, grievance, letters, integrations, WhatsApp, AI, subscription billing | Included in complete phase-one scope; external service configuration and production activation subject to readiness |

The client has chosen one responsive web application for every role on desktop and mobile browsers. Native Android/iOS apps are not required. CI4 is the backend. Phase one covers the complete requested application; delivery can still be organized into increments without dropping scope. The original brief describes subscription billing as implemented but switched off, and AI and certain integrations as future vision: include their appropriate configuration and integration-ready foundations in phase one, with activation and detailed implementation dependent on provider and policy decisions. No claim of unlimited scale. India is the default; retain the ability to configure other countries, including Bangladesh.

## Acceptance examples

- A manager assigned to branch A cannot access branch B employee data without an explicit grant. Visiting and home branch visibility are independently authorized.
- A half-day leave approval changes a traceable ledger once. A manager cannot approve their own request.
- An authenticated employee taps In and Out in the web application. The server records receipt times and prevents invalid duplicate transitions. Attendance is separate from account login and logout. Authorized HR can use a map to enable a branch radius or one or more employee locations for both taps. When a location rule applies, the server validates the browser-reported position against the permitted areas and reported accuracy.
- Employees record attendance using Tap In and Tap Out. A work summary is optional during Tap Out. Multiple sessions and historical unpaid breaks produce net minutes without double counting.
- Payroll uses a frozen, versioned input snapshot. Later corrections become linked adjustments, not silent changes to an approved run.

Automatic payments, statutory submissions, live tracking, automated disciplinary decisions and AI profiling require separate approval. Features listed in the brief do not authorize their production activation.
