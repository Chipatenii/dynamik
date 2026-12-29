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
| Current phase | **Phase 2.** Started on 24 Dec 2026 on Innocent's instruction. The client paid K10,000 that day to start the work. The remaining Phase 1 items (sections 1C and 1E) continue alongside. |
| Phase 1 acceptance | **Accepted by the client** (Innocent, 18 Dec 2026). All Phase 1 payments made, K24,000 in total including the additions (Innocent, 18 Dec 2026). The client asked for one combined review after Phase 2 (16 Dec 2026); other wording changes are kept for that review. |
| Phase 1 core | Paid (K10,000). Unlocked. |
| Phase 1 extras (employer setup, employer portal, employer-specific rates) | Paid (K4,500). **Unlocked.** |
| Company profile and brand identity | Delivered. Not part of the app build. |
| Phase 2 price | **K18,000 for all of Phase 2** (Innocent, 30 Dec 2026): K15,000 for the core (2A), the extras (2B) and DYN-CR-003 (2C), approved by the client (Innocent, 18 Dec 2026), plus a K3,000 express delivery fee agreed on 24 Dec 2026. **Paid:** K10,000 on 24 Dec 2026. **Balance:** K8,000, now due (Innocent, 30 Dec 2026). Nothing else is payable for Phase 2. |
| Phase 2 core | **Unlocked** (Innocent, 24 Dec 2026). |
| Phase 2 extras (employer verification, repayment options) | **Unlocked** (Innocent, 24 Dec 2026). Included in the Phase 2 price. Loan extensions were replaced by interest-only and early repayment at no extra cost (11 Dec 2026). |
| Change request DYN-CR-001: Phase 1 additions (K5,500) | Approved 27 Nov 2026. **Paid in full:** K3,000 on 2 Dec 2026 and the K2,500 balance on 11 Dec 2026 (confirmed by Innocent on 12 Dec 2026). **Items C1 to C4 and C7 unlocked.** Items C5 and C6 started on Innocent's go-ahead on 8 Dec 2026 and are built, with the advance model and state machine they need (P2-07, P2-08). See section 1C. |
| DYN-CR-002: employer self-registration (no charge) | Agreed 9 Dec 2026; fields, documents and approvals confirmed 10 Dec 2026. **Unlocked, priority.** See section 1D. |
| DYN-CR-003: employer payments | Approved 11 Dec 2026 (quoted at K5,000). **Unlocked** (Innocent, 24 Dec 2026), included in the Phase 2 price. See section 2C. |
| Client review points (16 Dec 2026) | Points 4, 5 and 9 are Phase 1 corrections, **unlocked** (Innocent, 18 Dec 2026). The client answered points 3, 7 and 8 on 19 Dec 2026: point 7 is P1-R4, **unlocked**; points 3 and 8 are Phase 2 items at no charge (P2-X2 and P2-18), unlocked with Phase 2 (Innocent, 24 Dec 2026). Point 1 (email login codes) was added to Phase 1 at no charge as P1-R5, **unlocked** (Innocent, 22 Dec 2026). See section 1E. |
| Phase 3 (collateral-backed loans) | **Not quoted.** Do not build. |
| Loan rules (`SYSTEM_DESIGN.md` section 5) | All confirmed by 11 Dec 2026, including penalties, repayment options and allocation order. Three small points remain in `SYSTEM_DESIGN.md` section 10. |

### Rules for Claude

1. **Build only unlocked items.** If a task needs a locked or out-of-scope item, stop and say which item and which phase it belongs to.
2. **Do not pre-build later phases** "to save time later". No hidden routes, half-built pages, unused tables or feature-flagged stubs for locked work.
3. **Foundations are allowed only when a current item needs them.** For example, the `ledger_entries` table is created in Phase 1 because the audit foundation is a Phase 1 item, but no money-moving actions are written until Phase 2.
4. **Never mark a phase complete.** Only Innocent decides that after the client approves it.
5. When a task is done, state which phase item it delivers, using the IDs below (e.g. `P1-04`).

---

## 1. Phase 1: Brand, foundation and borrower onboarding

**Goal:** a live, branded website and a working borrower and staff account system on the Infratel server. No lending yet.

**Review:** delivered on `staging.dynamik.co.zm` for client testing on 14 December 2026. The client sent his points on 16 December 2026 and Phase 1 was accepted (Innocent, 18 Dec 2026). His points are handled in section 1E; a combined review of Phase 1 and Phase 2 follows Phase 2.

### 1A. Core (unlocked)

| ID | Item | Design reference |
| --- | --- | --- |
| P1-01 | Server setup: Nginx, PHP 8.3, PostgreSQL 16, Supervisor, cron, HTTPS, firewall, backups, staging site | `SYSTEM_DESIGN.md` section 9, `SECURITY.md` items 1, 4, 10, 12, 14 |
| P1-02 | Laravel 12 + Inertia + React + TypeScript + Tailwind project with brand theme, Open Sans and Lucide; copy the root logo masters into `public/brand/` | `SYSTEM_DESIGN.md` section 1, `BRAND_UI.md` sections 2 and 3 |
| P1-03 | Public website: home, about, salary advances, collateral-backed loans (information only), how to apply, employers, responsible lending, contact, footer, placeholder terms and privacy pages | `CONTENT.md` sections 1 to 10, `BRAND_UI.md` |
| P1-04 | Loan estimator on the public site, using the shared `LoanCalculator` (display only, nothing stored) | `SYSTEM_DESIGN.md` section 5.2, `CONTENT.md` |
| P1-05 | Borrower registration with NRC and phone OTP, login, password reset, rate limits | `SYSTEM_DESIGN.md` sections 3 and 8 (Identity), `SECURITY.md` items 2, 7, 9, 11 |
| P1-06 | KYC capture and document uploads (NRC, payslips, bank statements, proof of residence) on the private disk | `SYSTEM_DESIGN.md` sections 4 and 8 (KYC) |
| P1-07 | Borrower dashboard showing account status (pending employer, pending Dynamik, active, rejected) and KYC status | `BRAND_UI.md` section 5, `CONTENT.md` section 11 |
| P1-08 | Staff admin login with 2FA; KYC review and account approval or rejection after the employer confirms (account lifecycle in `SYSTEM_DESIGN.md` section 6.1) | `SYSTEM_DESIGN.md` sections 3 and 8, `SECURITY.md` items 2, 5, 13 |
| P1-09 | Staff accounts and roles (Admin, Loan officer, Accounts, Viewer) and activity log | `SYSTEM_DESIGN.md` section 8 (Access, Audit) |
| P1-10 | Audit foundation: activity log on all models, `ledger_entries` table with its no-update/no-delete triggers (no money actions yet) | `SYSTEM_DESIGN.md` section 4 |
| P1-11 | SMS gateway interface, the ExciteSMS adapter with `CheckSmsDelivery`, and OTP sending on the high-priority queue | `SYSTEM_DESIGN.md` sections 1 and 7 |
| P1-12 | Monitoring: `/health` endpoint, log rotation, disk alert | `SYSTEM_DESIGN.md` section 9 |

> **Note on P1-04:** the estimator was built on the earlier daily-interest rules. It is rebuilt on the confirmed rules under P1-C3. Keep the "Indicative only" label, as real advances depend on the employer's settings and the actual payout date.

### 1B. Extras (paid, unlocked)

| ID | Item | Design reference |
| --- | --- | --- |
| P1-X1 | Employer setup: employer records, MOU details, fixed payday, repayment method (payroll deduction or direct settlement), contract-expiry rule | `SYSTEM_DESIGN.md` sections 3 and 4 (Employers) |
| P1-X2 | Employer portal: two users per employer with 2FA, access only to their own staff, **confirm or reject new employees at registration**, advance schedules view | `SYSTEM_DESIGN.md` sections 3 and 8 (Employer portal, EmployerScope) |
| P1-X3 | Employer-specific rates and terms: per-employer application fee, monthly service fee and interest, limit share, maximum tenure and payroll cut-off, versioned by effective date | `SYSTEM_DESIGN.md` sections 3 and 4 (Pricing) |

### 1C. Change request DYN-CR-001 (approved 27 Nov 2026, K5,500)

Paid in full (K3,000 on 2 Dec 2026, K2,500 balance on 11 Dec 2026). C1 to C4 and C7 are unlocked; C5 and C6 started on 8 Dec 2026 (Innocent) and are built. Rules: `SYSTEM_DESIGN.md` sections 5 and 6.

| ID | Item | Design reference |
| --- | --- | --- |
| P1-C1 | Account approval flow: registration captures employer and employee number; employer confirms or rejects the employee; Dynamik staff then confirm the account; account statuses on the borrower dashboard | `SYSTEM_DESIGN.md` section 6.1 |
| P1-C2 | Loan engine rewrite (`LoanCalculator`): monthly rates, application fee, non-payroll per-day charges, payroll schedules with cut-off and first-period proration, rounding, early settlement, 40% rule on the monthly repayment | `SYSTEM_DESIGN.md` sections 5.1 to 5.7 |
| P1-C3 | Public estimator update: repayment type, amount, tenure in months or repayment date, summary (application fee, you receive, monthly repayment, total repayment) | `SYSTEM_DESIGN.md` section 5, `CONTENT.md` section 11 |
| P1-C4 | Employer settings: maximum tenure in months and payroll cut-off days (default 7, editable) | `SYSTEM_DESIGN.md` sections 4 and 5.4 |
| P1-C5 | Instalment schedules and multi-month deduction lists per employer (`instalments` table, `BuildDeductionSchedules`) | `SYSTEM_DESIGN.md` sections 4 and 7 |
| P1-C6 | Automatic rules, offers with OTP acceptance and 24-hour expiry, "Get paid" with the manual payout adapter, payout accounts with name check, staff notifications at every step | `SYSTEM_DESIGN.md` sections 6.2 to 6.5 |
| P1-C7 | Lenco (BroadPay Zambia) payout adapter for `PayoutGateway` (MTN, Airtel and Zamtel), signed webhooks, status check before retry, `ReconcilePayouts`, payout balance alert. Replaces the ZynlePay adapter at no change in price (decided 9 Dec 2026). Switched on only when Dynamik's Lenco merchant account is approved; until then payouts use the manual adapter | `SYSTEM_DESIGN.md` sections 6.5 and 7, `SECURITY.md` items 3 and 9 |

**Build order:** C2, C3 and C4 first, then C1, then C7. C5 and C6 depend on the advance model (P2-08); Innocent started them on 8 Dec 2026. Use Lenco's official API documentation; do not add a third-party SDK without Innocent's approval. API credentials live only in the server `.env`.

### 1D. DYN-CR-002: employer self-registration (no charge, 9 Dec 2026)

Offered to the client at no charge. It extends the existing employer setup and portal (P1-X1, P1-X2) and replaces staff-only employer creation for new partners. Staff can still create employers directly.

| ID | Item | Design reference |
| --- | --- | --- |
| P1-D1 | Employer signup on the public site: account, email and phone verification, 2FA, password reset | `SYSTEM_DESIGN.md` section 6.6 |
| P1-D2 | Partnership application form with the confirmed fields, saved as a draft and submitted for review | `SYSTEM_DESIGN.md` section 6.6 |
| P1-D3 | Company document uploads (KYB) on the private disk, with the same upload rules as borrower KYC, for the confirmed documents | `SYSTEM_DESIGN.md` section 6.6, `SECURITY.md` items 9 and 14 |
| P1-D4 | Review by the CEO or COO (`approve employers` permission): approve, reject, or request changes with a reason; the reviewer records the incorporation date from the certificate. Statuses: Draft, Submitted, Changes requested, Approved, Rejected | `SYSTEM_DESIGN.md` section 6.6 |
| P1-D5 | Activation once the signed MOU is uploaded: the HR and payroll contacts become the portal users (`max_portal_users`, default 2, editable by an admin); Dynamik sets the MOU, payday, cut-off, tenure, repayment method and rates | `SYSTEM_DESIGN.md` sections 4 and 6.6 |

**Not included:** online e-signatures (signed agreements and declarations are uploaded as documents), weekly or fortnightly payroll, and anything in the reporting add-ons in section 4.

### 1E. Corrections from the client's review (16 Dec 2026)

The client's points from his email of 16 December 2026, with Innocent's decisions of 18 December 2026. Corrections are part of Phase 1 at no charge.

| ID | Item | Status |
| --- | --- | --- |
| P1-R1 | Estimator wording: "Repayment date" for direct settlement advances; payroll advances keep "First repayment date" (point 4) | **Unlocked** |
| P1-R2 | An "Are you sure?" confirmation before every approval, rejection, block and hold (point 5) | **Unlocked** |
| P1-R3 | Automatic sign-out after inactivity: staff and employer users after 30 minutes, borrowers after 60 minutes, with a warning shortly before (point 9, as told to the client on 16 Dec 2026). The timeouts are already required by `SECURITY.md` item 2 but only the 60-minute limit is enforced; this adds the 30-minute limit and the warning | **Unlocked** |
| P1-R4 | Company wording under the new Bank of Zambia Act (point 7): "Dynamik Credit Solutions Limited is a Digital Financial Services Provider." (client, 19 Dec 2026). Use it in the About us text and the site footer (`CONTENT.md` sections 2 and 10), and remove "money lender", "money-lending" and "lender" from all text users see. No Bank of Zambia licence or registration number is shown; the PACRA company registration number stays in the footer (Innocent, 19 Dec 2026). The sentence also goes in the email footer (Innocent, 19 Dec 2026). Internal names such as the `pending_lender` status stay; their labels must not say "lender" | **Unlocked** (Innocent, 19 Dec 2026) |
| P1-R5 | Borrower email and email login codes (client point 1, 16 Dec 2026; added at no charge): borrowers give an email address at sign-up (required) and confirm it with its own code, sent at the same time as the phone's code; the phone can be confirmed later, but before the first application, and codes go by email only while SMS is failing (Innocent, 29 Dec 2026); after that every borrower code (login from a new device, password reset, offer acceptance) goes to the phone by SMS and to the email at the same time, and either copy works. Accounts made before this change add and confirm an email at their next login. Borrowers can log in and reset their password with either their phone number or their confirmed email, and each email belongs to one account across all portals (Innocent, 24 Dec 2026). Account messages (employer confirmed, active, not approved, paused, left) go by email as well as SMS (Innocent, 29 Dec 2026). Sending through Dynamik's Microsoft 365 account by Microsoft Graph (Innocent, 26 Dec 2026). Touches sign-up, `OtpService` or its equivalent, the `otp-send` and `otp-verify` limits and the borrower profile | **Unlocked** (Innocent, 22 Dec 2026). Behind `EMAIL_CODES_ENABLED`, off by default. The codes (24 Dec 2026) and Microsoft Graph sending (26 Dec 2026) are built. Email codes go live once the app is limited to `noreply@dynamik.co.zm` and sending is tested on staging. `SYSTEM_DESIGN.md` section 8, `SECURITY.md` item 2 |

Other points: duplicate NRC detection (point 2) is already in place, as each NRC can be registered only once. The collateral loan calculator (point 6) belongs to Phase 3. Email login codes (point 1) are P1-R5 (Innocent, 22 Dec 2026). The client answered points 3 and 8 on 19 Dec 2026: the application fee on interest-only payments is part of P2-X2 (`SYSTEM_DESIGN.md` section 5.9) and the pre-approval form is P2-18 (`SYSTEM_DESIGN.md` section 6.8). Both are Phase 2 work at no charge and stay locked until Phase 2 starts. Other wording changes (point 10) are kept for the combined review after Phase 2.

### Phase 1 is ready for client review when

- [ ] All unlocked items are built and pass the tests required in `CLAUDE.md` section 10.
- [ ] Every page passes the `BRAND_UI.md` section 8 checklist.
- [ ] All public text matches `CONTENT.md`.
- [ ] Staging is deployed and reachable, with test accounts for each role.
- [ ] The `SECURITY.md` section 15 sign-off table shows every item passing on staging.

### Before real borrowers register on production

Backups run on production only, so the restore test moved here from the list above (Innocent, 24 Dec 2026).

- [ ] Backups are switched on, and a restore from backup has been tested once on production with each private key (`deploy/RUNBOOK.md`, "Going live on production").

---

## 2. Phase 2: Payday advances, repayments and reporting

**Goal:** borrowers can apply for and receive payday salary advances, and Dynamik can approve, disburse, collect and report on them. At the end of Phase 2 the system is ready to launch and lend.

**Started:** 24 Dec 2026, on Innocent's instruction because of time (Phase 1 was accepted on 18 Dec 2026). The price in section 0 covers all of Phase 2: the core (2A), the extras (2B) and DYN-CR-003 (2C). **Requires** written answers to the open rules in `SYSTEM_DESIGN.md` section 10 (or Innocent's confirmation of the listed defaults).

### 2A. Core

| ID | Item | Design reference |
| --- | --- | --- |
| P2-01 | Payday Salary Advance product setup: K500 minimum, 40% rule on the monthly repayment | `SYSTEM_DESIGN.md` section 5.7 |
| P2-02 | Net pay assessment: borrower declares net pay and other loans; the employer confirms net pay when reviewing the advance (P2-X1) (Innocent, 24 Dec 2026) | `SYSTEM_DESIGN.md` sections 3 and 4 (Affordability) |
| P2-03 | Multiple active advances while the borrower stays within the limit | `SYSTEM_DESIGN.md` section 5.7 |
| P2-04 | Advance applications: the employer chosen at sign-up and its payday are filled in and locked (Innocent, 24 Dec 2026), with the documents ticked for that employer (P2-19) | `SYSTEM_DESIGN.md` section 3 (Applications), `CONTENT.md` section 6 |
| P2-05 | Repayment method shown per employer setup (payroll deduction locked, or a choice of mobile money or bank) | `SYSTEM_DESIGN.md` section 3 |
| P2-06 | Non-payroll repayment calendar (1st to 20th: up to the 10th of next month; 21st to month end: up to the last day of next month), capped by contract end; payroll tenure picker (1 month to the employer maximum) | `SYSTEM_DESIGN.md` sections 5.3 and 5.4 |
| P2-07 | Pricing snapshot on each advance (the loan engine itself moved to P1-C2) | `SYSTEM_DESIGN.md` section 5 |
| P2-08 | Advance state machine and action classes, as approved on 25 Nov 2026 | `SYSTEM_DESIGN.md` section 6 |
| P2-10 | Repayment recording and allocation (charges, then penalties, then the amount borrowed), arrears and overdue status, daily penalties after a 3-day grace, capped at the amount borrowed | `SYSTEM_DESIGN.md` sections 5.8, 5.11 and 6 |
| P2-11 | Deduction list delivery to employers (the list engine is P1-C5) | `SYSTEM_DESIGN.md` section 7 (`BuildDeductionSchedules`) |
| P2-12 | Borrower dashboard: active advances, amounts due, repayment dates, statements (PDF) | `BRAND_UI.md` section 5, `CONTENT.md` section 11 |
| P2-13 | SMS and email notifications: approval, disbursement, reminders 7, 3 and 1 day before and on the due date | `SYSTEM_DESIGN.md` section 7, `BRAND_UI.md` section 7 |
| P2-14 | Reports: disbursements, collections, arrears, per-employer summaries, Excel and PDF export | `SYSTEM_DESIGN.md` section 3 (Reporting) |
| P2-15 | Daily ledger reconciliation job | `SYSTEM_DESIGN.md` section 7 (`ReconcileLedger`) |
| P2-17 | Mark a borrower as Left (employer or Dynamik, with a reason): borrowing frozen, repayment still possible | `SYSTEM_DESIGN.md` section 6.1 |
| P2-16 | Loan closure letter (PDF): the borrower downloads it once an advance is fully repaid. No charge (agreed 9 Dec 2026). Wording and signatory from the client | To be added to `SYSTEM_DESIGN.md` with P2-12 statements |
| P2-18 | Pre-approval form: a "Pre-approval form required" tick on each employer; when on, a signed pre-approval form must be uploaded with every advance application. The approval process does not change. No charge (client point 8, 19 Dec 2026). Build with P2-04, not before. Since 29 Dec 2026 the tick also covers an employment confirmation letter (P2-19) | `SYSTEM_DESIGN.md` section 6.8 |
| P2-19 | Documents for each application: staff tick, for each employer, whether its employees upload payslips (2 months), bank statements (2 months) and an employment confirmation letter or pre-approval form. Borrowers see only the ticked ones when they apply. Bank statements are opened by Dynamik only, and files never submitted are deleted after 24 hours. No charge (client, 21 Dec 2026, Innocent, 29 Dec 2026). **Unlocked** | `SYSTEM_DESIGN.md` section 6.8 |

### 2B. Extras (included in the Phase 2 price)

| ID | Item | Design reference |
| --- | --- | --- |
| P2-X1 | Employer approval of every advance: confirm employment, amend net pay, accept the employer undertaking, approve or decline in the employer portal | `SYSTEM_DESIGN.md` sections 3 and 6 (Employer check) |
| P2-X2 | Repayment options: interest-only payments for non-payroll advances (staff alert after 3 in a row), each paying a new 5% application fee on the amount carried forward (client, 19 Dec 2026), and early or part repayment of payroll advances with keep or shorten tenure and the cut-off blackout. Replaces loan extensions at no extra cost (11 Dec 2026) | `SYSTEM_DESIGN.md` sections 5.9 and 5.10 |

### 2C. DYN-CR-003: employer payments (approved 11 Dec 2026, included in the Phase 2 price)

| ID | Item | Design reference |
| --- | --- | --- |
| P2-E1 | Employer confirms each payday's deductions in the portal (deducted, or not deducted with a reason); confirmed instalments show as paid | `SYSTEM_DESIGN.md` section 6.7 |
| P2-E2 | Employer balance: append-only record of what each employer owes | `SYSTEM_DESIGN.md` sections 4 and 6.7 |
| P2-E3 | Combined remittance within 3 days of payday: employer uploads proof of payment, accounts record it against the balance, including short and late payments | `SYSTEM_DESIGN.md` section 6.7 |
| P2-E4 | `CheckEmployerRemittances`: alerts on day 4 and day 7, automatic hold on day 10 | `SYSTEM_DESIGN.md` sections 6.7 and 7 |
| P2-E5 | Hold and reinstatement: hold blocks new advances only; reinstatement by the CEO or COO with a reason, logged | `SYSTEM_DESIGN.md` sections 6.3 and 6.7 |

### Phase 2 is ready for client review when

- [ ] `LoanCalculator` has the full test set in `CLAUDE.md` section 10, including month ends, February and leap years.
- [ ] Every money action has ledger tests and the reconciliation job reports zero mismatches on test data.
- [ ] Authorisation tests prove borrower, employer and staff isolation.
- [ ] A full advance has been run end to end on staging: register, employer confirms, Dynamik confirms, apply, employer approves, automatic rules, offer, accept with OTP, get paid (manual), remind, repay.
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
| Automatic mobile money and bank **collections** (taking repayments) | Not quoted. Repayments are recorded by staff. Lenco can collect by mobile money prompt; offered to the client as a separate quotation on 9 Dec 2026. Payout disbursements are in change request DYN-CR-001 (P1-C6, P1-C7). |
| Backup payout gateway and automatic switching between gateways | Not quoted. The `PayoutGateway` interface allows it later. |
| Bank direct debit integration | Quoted once the client's bank is confirmed. |
| Credit bureau integration | Not quoted. |
| Detailed reporting add-ons (offered to the client on 9 Dec 2026, quoted separately when he chooses) | Pack A management reports: portfolio summary, overdue loans by age, employer share of the loan book, income from fees and interest, approval funnel, returning borrowers, near-limit applications, staff actions download. Pack B: write-offs, and detailed reconciliation and exception reports (the core employer payments work is now DYN-CR-003). Pack C finance: cash flow forecast (the accounting software export was left out by the client on 11 Dec 2026). Pack D: credit bureau export. |
| Native Android or iOS apps | The PWA covers the app experience. |
| Business email setup (info@dynamik.co.zm and the other mailboxes) | Microsoft 365 through Infratel. Innocent now adds the mailboxes in the admin centre. Not part of the app build; the app only sends as `noreply@dynamik.co.zm` (P1-R5). |
| SMS credit | Supplied by Ostento Media Agency (ExciteSMS bundles, sender ID `DYNAMIK`); billed separately from the app build. The ExciteSMS adapter itself is part of P1-11. |
| Data Protection Commission registration | Dynamik's responsibility; Ostento may facilitate under a separate fee. Never the DPO role or legal review. |
| Terms and conditions, privacy notice and loan agreement text | Supplied by Dynamik. Claude never writes legal text. |

---

## 5. How phase work is reviewed

Applies to every phase (from the service agreement):

1. At the end of a phase, a working version goes to the client on staging.
2. The client has 5 working days to review and send feedback by email.
3. Each phase includes up to 2 rounds of corrections within the agreed scope.
4. Requests outside the listed items are change requests: Claude flags them, Innocent quotes them, and nothing is built until the client approves the quote in writing.
