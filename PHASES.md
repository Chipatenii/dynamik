# Dynamik Loan Web App: Build Phases

> This file says **what gets built, and when**. Claude must only build items in the current phase marked as unlocked below. Anything in a later phase, or not listed at all, is out of scope until Innocent says otherwise in the conversation.
>
> Related files:
> - `CLAUDE.md`: guardrails, security, money and workflow rules
> - `SYSTEM_DESIGN.md`: architecture, modules, data model, loan engine, lifecycle, jobs, infrastructure
> - `BRAND_UI.md`: colours, typography, logo, components, copy and punctuation rules
> - `CONTENT.md`: all company, product and contact text, from the company profile
> - `SECURITY.md`: the security checklist every phase must pass

---

## 0. Current status

Innocent updates this table as the project moves. Claude reads it before every task.

| Item | Status |
| --- | --- |
| Current phase | **Phase 1** |
| Phase 1 core | Paid (K10,000). Unlocked. |
| Phase 1 extras (employer setup, employer portal, employer-specific rates) | **Locked.** Awaiting payment of K4,500. |
| Company profile and brand identity | Delivered. Not part of the app build. |
| Phase 2 core | **Locked.** Starts after Phase 1 approval and payment of K10,000. |
| Phase 2 extras (employer verification, loan extensions) | **Locked.** Payable with Phase 2 (K4,000). |
| Phase 3 (collateral-backed loans) | **Not quoted.** Do not build. |
| Open loan rules (`SYSTEM_DESIGN.md` section 10) | Awaiting client answers. Needed before Phase 2. |

### Rules for Claude

1. **Build only unlocked items.** If a task needs a locked or out-of-scope item, stop and say which item and which phase it belongs to.
2. **Do not pre-build later phases** "to save time later". No hidden routes, half-built pages, unused tables or feature-flagged stubs for locked work.
3. **Foundations are allowed only when a current item needs them.** For example, the `ledger_entries` table is created in Phase 1 because the audit foundation is a Phase 1 item, but no money-moving actions are written until Phase 2.
4. **Never mark a phase complete.** Only Innocent decides that after the client approves it.
5. When a task is done, state which phase item it delivers, using the IDs below (e.g. `P1-04`).

---

## 1. Phase 1: Brand, foundation and borrower onboarding

**Goal:** a live, branded website and a working borrower and staff account system on the Infratel server. No lending yet.

**Review:** delivered on `staging.dynamik.co.zm` for client testing, target week of 14 December 2026 (moves if the extras payment is late).

### 1A. Core (unlocked)

| ID | Item | Design reference |
| --- | --- | --- |
| P1-01 | Server setup: Nginx, PHP 8.3, PostgreSQL 16, Supervisor, cron, HTTPS, firewall, backups, staging site | `SYSTEM_DESIGN.md` section 9, `SECURITY.md` items 1, 4, 10, 12, 14 |
| P1-02 | Laravel 12 + Inertia + React + TypeScript + Tailwind project with brand theme, Open Sans and Lucide; copy the root logo masters into `public/brand/` | `SYSTEM_DESIGN.md` section 1, `BRAND_UI.md` sections 2 and 3 |
| P1-03 | Public website: home, about, salary advances, collateral-backed loans (information only), how to apply, employers, responsible lending, contact, footer, placeholder terms and privacy pages | `CONTENT.md` sections 1 to 10, `BRAND_UI.md` |
| P1-04 | Loan estimator on the public site, using the shared `LoanCalculator` (display only, nothing stored) | `SYSTEM_DESIGN.md` section 5.2, `CONTENT.md` |
| P1-05 | Borrower registration with NRC and phone OTP, login, password reset, rate limits | `SYSTEM_DESIGN.md` sections 3 and 8 (Identity), `SECURITY.md` items 2, 7, 9, 11 |
| P1-06 | KYC capture and document uploads (NRC, payslips, bank statements, proof of residence) on the private disk | `SYSTEM_DESIGN.md` sections 4 and 8 (KYC) |
| P1-07 | Borrower dashboard showing account and KYC status | `BRAND_UI.md` section 5, `CONTENT.md` section 11 |
| P1-08 | Staff admin login with 2FA; KYC review, approval and rejection | `SYSTEM_DESIGN.md` sections 3 and 8, `SECURITY.md` items 2, 5, 13 |
| P1-09 | Staff accounts and roles (Admin, Loan officer, Accounts, Viewer) and activity log | `SYSTEM_DESIGN.md` section 8 (Access, Audit) |
| P1-10 | Audit foundation: activity log on all models, `ledger_entries` table with its no-update/no-delete triggers (no money actions yet) | `SYSTEM_DESIGN.md` section 4 |
| P1-11 | SMS gateway interface and OTP sending on the high-priority queue | `SYSTEM_DESIGN.md` sections 1 and 7 |
| P1-12 | Monitoring: `/health` endpoint, log rotation, disk alert | `SYSTEM_DESIGN.md` section 9 |

> **Note on P1-04:** the estimator needs final rates. Until the open questions in `SYSTEM_DESIGN.md` section 10 are answered, show estimates labelled "Indicative only" using the confirmed fee (10%) and daily rate (0.83%).

### 1B. Extras (locked until K4,500 is paid)

| ID | Item | Design reference |
| --- | --- | --- |
| P1-X1 | Employer setup: employer records, MOU details, fixed payday, repayment method (payroll deduction or direct settlement), contract-expiry rule | `SYSTEM_DESIGN.md` sections 3 and 4 (Employers) |
| P1-X2 | Employer portal: two users per employer with 2FA, access only to their own staff, advance schedules view | `SYSTEM_DESIGN.md` sections 3 and 8 (Employer portal, EmployerScope) |
| P1-X3 | Employer-specific rates and terms: per-employer fee, daily rate, limit share and maximum term, versioned by effective date | `SYSTEM_DESIGN.md` sections 3 and 4 (Pricing) |

### Phase 1 is ready for client review when

- [ ] All unlocked items are built and pass the tests required in `CLAUDE.md` section 10.
- [ ] Every page passes the `BRAND_UI.md` section 8 checklist.
- [ ] All public text matches `CONTENT.md`.
- [ ] Staging is deployed and reachable, with test accounts for each role.
- [ ] A restore from backup has been tested once.
- [ ] The `SECURITY.md` section 15 sign-off table shows every item passing on staging.

---

## 2. Phase 2: Payday advances, repayments and reporting

**Goal:** borrowers can apply for and receive payday salary advances, and Dynamik can approve, disburse, collect and report on them. At the end of Phase 2 the system is ready to launch and lend.

**Starts:** after Phase 1 approval and payment of K10,000. **Requires** written answers to the open rules in `SYSTEM_DESIGN.md` section 10 (or Innocent's confirmation of the listed defaults).

### 2A. Core (locked)

| ID | Item | Design reference |
| --- | --- | --- |
| P2-01 | Payday Salary Advance product setup: K500 minimum, up to 40% of available net pay | `SYSTEM_DESIGN.md` section 5.1 |
| P2-02 | Net pay assessment: borrower declares net pay and other loans; loan officer confirms | `SYSTEM_DESIGN.md` sections 3 and 4 (Affordability) |
| P2-03 | Multiple active advances while the borrower stays within the limit | `SYSTEM_DESIGN.md` section 5.1 |
| P2-04 | Advance applications: select employer, payday locked automatically, latest payslip only | `SYSTEM_DESIGN.md` section 3 (Applications), `CONTENT.md` section 6 |
| P2-05 | Repayment method shown per employer setup (payroll deduction locked, or a choice of mobile money or bank) | `SYSTEM_DESIGN.md` section 3 |
| P2-06 | Repayment calendar (1st to 20th: up to the 10th of next month; 21st to month end: up to the last day of next month), capped by employer max term and contract end | `SYSTEM_DESIGN.md` section 5.3 |
| P2-07 | Loan engine: 10% flat fee deducted upfront, daily interest at 0.83%, rounding rules, pricing snapshot | `SYSTEM_DESIGN.md` section 5.2 |
| P2-08 | Advance state machine and action classes | `SYSTEM_DESIGN.md` section 6 |
| P2-09 | Staff review, approval and disbursement recording (mobile money or bank), 24-hour target tracking, approver cannot disburse | `SYSTEM_DESIGN.md` sections 6 and 7 |
| P2-10 | Repayment recording and allocation, arrears and overdue status, penalties as confirmed by the client | `SYSTEM_DESIGN.md` sections 6 and 7 |
| P2-11 | Monthly deduction list per payroll employer | `SYSTEM_DESIGN.md` section 7 (`BuildDeductionSchedules`) |
| P2-12 | Borrower dashboard: active advances, amounts due, repayment dates, statements (PDF) | `BRAND_UI.md` section 5, `CONTENT.md` section 11 |
| P2-13 | SMS and email notifications: approval, disbursement, reminders 7, 3 and 1 day before and on the due date | `SYSTEM_DESIGN.md` section 7, `BRAND_UI.md` section 7 |
| P2-14 | Reports: disbursements, collections, arrears, per-employer summaries, Excel and PDF export | `SYSTEM_DESIGN.md` section 3 (Reporting) |
| P2-15 | Daily ledger reconciliation job | `SYSTEM_DESIGN.md` section 7 (`ReconcileLedger`) |

### 2B. Extras (locked, payable with Phase 2: K4,000)

| ID | Item | Design reference |
| --- | --- | --- |
| P2-X1 | Employer verification: confirm employment, amend net pay, accept the employer undertaking, approve or reject applications in the employer portal | `SYSTEM_DESIGN.md` sections 3 and 6 (Employer check) |
| P2-X2 | Loan extensions for non-payroll advances, with interest for the extra days posted to the ledger | `SYSTEM_DESIGN.md` sections 5.4 and 6 (Extended) |

### Phase 2 is ready for client review when

- [ ] `LoanCalculator` has the full test set in `CLAUDE.md` section 10, including month ends, February and leap years.
- [ ] Every money action has ledger tests and the reconciliation job reports zero mismatches on test data.
- [ ] Authorisation tests prove borrower, employer and staff isolation.
- [ ] A full advance has been run end to end on staging: apply, verify, approve, disburse, remind, repay.
- [ ] Every screen passes the `BRAND_UI.md` checklist.
- [ ] The `SECURITY.md` section 15 sign-off table is re-run and every item passes on staging.

---

## 3. Phase 3: Collateral-backed loans (separate quotation, not yet quoted)

**Status:** not quoted, not approved. **Do not build any part of Phase 3**, including tables, routes, enums, menu items or form fields, until Innocent confirms it has been quoted and paid.

Expected scope, for planning only (details come from `CONTENT.md` section 5 and a future quotation):

| ID | Item |
| --- | --- |
| P3-01 | Individual collateral loans: insured motor vehicles, landed property or title deeds, household goods; 1 to 3 months |
| P3-02 | SME and business collateral loans: titled property, movable business assets or hypothecation; 1 to 12 months |
| P3-03 | Asset capture: photos, proof of ownership, estimated value, inspection booking |
| P3-04 | Assessed value and the "up to 50% of assessed value" limit |
| P3-05 | Business requirements: PACRA registration, ZRA tax clearance certificate, 6 months' bank statements, financial projections |
| P3-06 | Collateral register, release and repossession records |
| P3-07 | 2 to 5 business day evaluation and disbursement tracking |

Until Phase 3, the website shows collateral loans as **information only**, with a "Contact our team" button (`CONTENT.md` section 5).

---

## 4. Not in any phase (separate quotations if requested)

Do not build any of these. If a task seems to need one, stop and say so.

| Item | Note |
| --- | --- |
| Payroll-deducted advances over multiple months (up to 365 days) with monthly instalments | Raised by the client; needs confirmation and a quotation. Phase 2 builds single-payday advances only. |
| Automatic mobile money and bank collections or disbursements | Needs a payment aggregator account in Dynamik's name. Phase 2 records payments manually. |
| Bank direct debit integration | Quoted once the client's bank is confirmed. |
| Credit bureau integration | Not quoted. |
| Native Android or iOS apps | The PWA covers the app experience. |
| Business email setup (info@dynamik.co.zm) | Parked by Innocent; handled separately. |
| Data Protection Commission registration | Dynamik's responsibility; Ostento may facilitate under a separate fee. Never the DPO role or legal review. |
| Terms and conditions, privacy notice and loan agreement text | Supplied by Dynamik. Claude never writes legal text. |

---

## 5. How phase work is reviewed

Applies to every phase (from the service agreement):

1. At the end of a phase, a working version goes to the client on staging.
2. The client has 5 working days to review and send feedback by email.
3. Each phase includes up to 2 rounds of corrections within the agreed scope.
4. Requests outside the listed items are change requests: Claude flags them, Innocent quotes them, and nothing is built until the client approves the quote in writing.
