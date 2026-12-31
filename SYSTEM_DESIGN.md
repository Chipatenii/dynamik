# Dynamik Loan Web App: System Design

> Source of truth for architecture. Mirrors the Claude Doc "Dynamik Loan Web App: System Architecture" (last synced 27 Nov 2026; this file updated 9 to 11 Dec 2026 for Lenco, ExciteSMS, the server, DYN-CR-002, DYN-CR-003 and the final repayment rules, and the Claude Doc still needs the same changes). If you change the design, update this file in the same change and flag it.

One Laravel monolith on one Infratel server runs three portals (borrower, employer, staff) over one PostgreSQL database. Every kwacha movement is written to an append-only ledger, and balances are derived from it. Two outside services are used: ExciteSMS (hosted in Zambia) for SMS, which only receives phone numbers and message text, and Lenco for mobile money payouts, which receives the payout phone number, name and amount.

---

## 1. Stack decisions

| Layer | Choice | Why |
| --- | --- | --- |
| Language and framework | PHP 8.3, Laravel 12, `declare(strict_types=1)` everywhere | Auth, queues, scheduler and transactions built in |
| Database | PostgreSQL 16 | Exact `numeric` maths, check constraints, row locking for disbursements |
| Frontend | Inertia.js + React + TypeScript + Tailwind | React skills carry over, no separate API to secure, one deploy |
| Borrower app | Same Inertia app, mobile-first, installable as a PWA | Gives the "app feel" without Android and iOS builds |
| Money | Integers in ngwee (`bigint`) + `brick/money` and `brick/math` | No floats anywhere near a balance |
| Roles | `spatie/laravel-permission` | Staff roles and employer-user scoping |
| Audit | `spatie/laravel-activitylog` for record changes, own ledger for money | Two different questions: who changed what, and where the money went |
| Queues and schedules | Database queue driver + Supervisor, `schedule:run` from cron | No Redis needed on a 4 GB server at launch |
| Documents | `barryvdh/laravel-dompdf` for statements, `maatwebsite/excel` for exports | Light enough for the VM, no headless browser |
| Files | Private local disk on the server, served only through signed routes | KYC files stay in Zambia and never get a public URL |
| SMS | One `SmsGateway` interface, provider adapter behind it. Provider: ExciteSMS (Palnet Solutions, Lusaka), REST API with a Bearer key | Swap providers without touching loan code |
| Email | Microsoft Graph through Dynamik's Microsoft 365 account, with `symfony/microsoft-graph-mailer` and `symfony/http-client` | Works with the account's 2FA, which stops password SMTP |
| Payouts | One `PayoutGateway` interface, manual adapter and Lenco (BroadPay Zambia) adapter behind it | Swap or add providers without touching advance code |
| Quality | Pest tests, Larastan level 8, Laravel Pint | Loan maths is tested before it ships |

---

## 2. System overview

```mermaid
flowchart LR
    B["Borrowers<br/>phone browser, PWA"]
    E["Employer HR users<br/>two per employer"]
    S["Dynamik staff<br/>officers, accounts"]

    subgraph VM["Infratel VM, Zambia (4 GB RAM, 128 GB data disk)"]
        N["Nginx, HTTPS (Let's Encrypt)"]
        subgraph APP["Laravel 12 app (Inertia + React)"]
            P1["Borrower /app"]
            P2["Employer /employer"]
            P3["Staff /admin"]
            DM["Domain modules + LoanCalculator"]
        end
        PG[("PostgreSQL<br/>advances, money ledger")]
        FD[("Private file disk<br/>KYC files, application documents")]
        W["Workers<br/>queues, scheduler"]
    end

    SMS["SMS gateway<br/>phone + text only"]
    MAIL["Microsoft 365 (Graph)<br/>codes and notifications"]
    BK["Infratel backup<br/>in Zambia, nightly"]

    B --> N
    E --> N
    S --> N
    N --> APP
    APP --> PG
    APP --> FD
    APP --> W
    APP --> SMS
    APP --> MAIL
    W --> BK
```

All three user groups reach the same app through Nginx. Advances and the ledger sit in PostgreSQL, the source of truth for every balance. Disbursements by mobile money or bank are made by staff outside the system and recorded in it, so no payment provider is connected at launch. Instant mobile money payouts come later through the `PayoutGateway` and Lenco (section 6.5), once Dynamik's Lenco merchant account is approved.

---

## 3. Modules

What gets built in which phase, and what is locked, is defined in `PHASES.md`. The Phase column below is a summary; `PHASES.md` wins if they differ. Collateral-backed loans are Phase 3 (separate quotation) and have no module here yet.

Code lives in `app/Domain/<Module>`, each with its own models, actions and events. Controllers stay thin and call actions such as `ApproveAdvance` or `RecordRepayment`, so the same rule runs whether a staff member, an employer or a scheduled job triggers it. Modules talk through events, never by reaching into each other's tables.

| Module | Owns | Phase |
| --- | --- | --- |
| Identity | Borrower sign-up with NRC, phone and email, each confirmed by a code, login codes by SMS and email, staff and employer logins, roles, 2FA for staff and employers | 1 |
| KYC | Identity documents captured once at registration, KYC review and status | 1 |
| Employers | Employer records, MOU details, fixed payday, repayment method (payroll or direct) | 1 (extra) |
| Pricing | Default rates plus per-employer overrides of application fee, monthly service fee and interest, limit share, maximum tenure and payroll cut-off, all versioned by effective date | 1 (extra) |
| Employer portal | Two users per employer, access only to their own staff, confirming new employees at registration, advance schedules | 1 (extra) |
| Public site | Marketing pages and loan estimator, using the same Pricing code as the real engine | 1 |
| Affordability | Declared net pay, other loan commitments, officer-confirmed figures, available limit across all active advances | 2 |
| Applications | Advance request, uploads of the documents ticked for the employer (section 6.8), repayment-date choice, staff review queue | 2 |
| Employer verification | Employer approval of every advance: employment confirmation, net pay amendment, undertaking acceptance, approve or decline | 2 (extra) |
| Decisioning | `RunAdvanceRules` automatic checks, officer review queue for failures | 2 |
| Offers | Offer with exact charges, borrower acceptance by OTP, expiry | 2 |
| Payouts | `PayoutGateway` interface: manual accounts adapter and Lenco mobile money adapter | 1 (change request, P1-C6 and P1-C7) |
| Loan engine | Charges, payroll instalment schedules, early settlement quotes (section 5) | 1 (change request) |
| Disbursements | Recording payouts by mobile money or bank, 24-hour target tracking | 2 |
| Collections | Repayment recording and allocation, arrears, penalties, monthly employer deduction lists | 2 |
| Repayment options | Interest-only payments for non-payroll advances; early and part repayment of payroll advances with a choice of keeping or shortening the tenure (replaces the Extensions extra, 11 Dec 2026) | 2 (extra) |
| Employer payments | Employers confirm each payday's deductions, employer balance, proof of payment, combined remittances, late alerts and the automatic hold (DYN-CR-003) | 2 (change request) |
| Notifications | OTP by SMS and email (phase 1), approval, disbursement and reminder messages (phase 2) | 1 and 2 |
| Reporting | Disbursements, collections, arrears, per-employer summaries, Excel and PDF export | 2 |
| Ledger and audit | Append-only money ledger and activity log, used by every module above | 1 |

---

## 4. Data model

The advance row describes the agreement; the ledger records what actually happened to the money. An advance's balance is always the sum of its ledger entries, never a stored number that gets overwritten.

| Table | Holds | Key columns |
| --- | --- | --- |
| `users` | Every login, with a `type` of borrower, staff or employer | email and phone (borrowers need both: email required and confirmed from 22 Dec 2026, P1-R5), password, active flag, 2FA secret (encrypted), 2FA recovery codes (hashed) |
| `borrowers` | Borrower profile | `nrc` (encrypted), `nrc_hash` (unique lookup), phone, employer_id, employee number (unique per employer), account status, account status reason (shown to the borrower when rejected or suspended), KYC status, employer_confirmed_by/at, lender_confirmed_by/at |
| `payout_accounts` | Where advances are paid | borrower_id, provider (MTN, Airtel or Zamtel), number (encrypted), registered name from the provider, name-match result, verified_at |
| `kyc_documents` | Uploaded identity files | type, private path, SHA-256 hash, review status, rejection reason shown to the borrower, reviewed_by, reviewed_at |
| `employers` | MOU partners | MOU reference and dates, signed MOU file, payday day-of-month, repayment method, `max_tenure_months`, `payroll_cutoff_days` (default 7), `remittance_due_days` (default 3), `hold_after_days` (default 10), `max_portal_users` (default 2), the documents each application needs (section 6.8): `payslips_required` (default true), `bank_statements_required` (default false) and `pre_approval_form_required` (default false), status (Active, On hold, Inactive), hold reason |
| `employer_users` | Portal logins | employer_id, user_id, role (HR or payroll), at most `max_portal_users` active per employer (default 2) |
| `employer_applications` | Self-registration (DYN-CR-002) | the fields in section 6.6, status (Draft, Submitted, Changes requested, Approved, Rejected), reviewer, decision reason, employer_id (set once, when the employer is set up) |
| `employer_documents` | KYB files | employer_application_id, type, private path, SHA-256 hash, review status |
| `deduction_confirmations` | Employer confirms a payday's deductions (DYN-CR-003) | deduction_schedule_id, instalment_id, deducted (yes or no), reason if not (or why Accounts corrected it), confirmed_by, confirmed_at, the repayment it made, and who corrected it and when. One answer counts per instalment; a corrected one is kept |
| `employer_remittances` | Combined payments from an employer | employer_id, payday, proof of payment (private file), who uploaded it and when, amount, reference, received_on, recorded_by, and who reversed it, when and why. Several per payday when one is short. One proof at a time waits for Accounts |
| `employer_balance_entries` | Append-only record of what each employer owes | employer_id, entry type (deduction_confirmed, remittance_received, reversal), amount, payday, deduction_confirmation_id or employer_remittance_id, created_by, reverses_entry_id. The database refuses changes and deletes |
| `pricing_plans` | Rates, default or per employer | employer_id (null = default), `application_fee_bps`, `service_fee_monthly_bps`, `interest_monthly_bps`, `limit_share_bps`, `min_amount_ngwee`, effective_from, effective_to |
| `affordability_assessments` | Net pay check behind each application | declared net pay, other commitments, confirmed net pay, confirmed_by, and the employer's answers from reviewing the advance: past probation (yes or no), employment type (permanent or fixed-term), contract end date (fixed-term only) and the version of the undertaking accepted |
| `advance_documents` | Files uploaded with an application (section 6.8) | borrower_id, advance_id (empty until the application is submitted), type (payslip, bank statement, or pre-approval form, which also covers the employment confirmation letter), private path, MIME type, size, SHA-256 hash. The payslip and pre-approval form columns on `affordability_assessments` were copied here on 29 Dec 2026 and are no longer used. They stay for one release so the previous version can still run, then a new migration drops them |
| `advances` | One row per advance | principal, application fee, rate snapshot, repayment method, tenure months, payout date, first deduction date, first period days, total repayment, status, payout reference (the one fixed key every payout attempt carries, section 6.5), application key (one per application form, unique per borrower) |
| `instalments` | Repayment schedule | advance_id, number, due date, amount, amount paid, status (due, paid, or settled when the advance was settled early) |
| `advance_events` | Every status change | from, to, actor, reason, timestamp |
| `advance_rule_results` | Each automatic rule run | advance_id, rule, passed, values checked, run_at |
| `offers` | Offer shown to the borrower | advance_id, charges snapshot, expires_at, accepted_at, OTP verified, IP, device |
| `payouts` | Each payout attempt | advance_id, idempotency key, channel, provider reference (unique per channel once confirmed), status, requested_at, confirmed_at, failure reason |
| `ledger_entries` | Append-only money record | advance_id, entry type, amount, effective date, created_by (empty only for automatic penalties), reverses_entry_id, idempotency key (penalties: advance and date, so a day is never charged twice) |
| `disbursements` | Payouts | advance_id, amount, channel, external reference, disbursed_at |
| `repayments` | Money received | advance_id, borrower_id, amount, channel (mobile money, bank transfer or employer deduction), external reference (unique per channel unless reversed), received on, kind (standard, interest only, part of a direct advance, keep or shorten the tenure), what it cleared (charges, penalties, amount borrowed, new application fee), its ledger entries, the new terms it started and the figures before it, recorded by, and who reversed it, when and why |
| `deduction_schedules` | Monthly list per employer | employer_id, payday, status, when the employer was emailed that it is ready, one line per instalment due |
| `repayment_requests` | Early or part repayment, and interest-only (section 5.9 and 5.10) | advance_id, requested_by, type (full, part or interest only), amount, tenure choice (keep or shorten), status (open, replaced or recorded), matched repayment_id |
| `notifications` | Every SMS and email sent | channel, template, recipient, status (sent, failed or delivered), provider reference, provider status and when it was checked |

**Storage rules**

- Money is a `bigint` in ngwee: K1,250.50 is stored as `125050`. Never `float`, never `decimal` maths in PHP.
- Rates are integers in basis points (1 bp = 0.01%), stored as **monthly** rates: 5% = `500`, 11% = `1100`, 4% = `400`, 40% = `4000`. Daily charges are worked out from them as exact fractions (section 5.1).
- An advance copies its pricing at approval (rate snapshot), so a later price change never alters an existing advance.
- Ledger entry types: `principal_disbursed`, `application_fee_charged`, `service_fee_charged`, `interest_charged`, `penalty_charged`, `repayment_received`, `settlement_adjustment`, `waiver`, `reversal`.
- When a payout is confirmed, the whole advance is posted at once (Innocent, 8 December 2026): `principal_disbursed` for the cash sent (the amount applied for less the application fee), `application_fee_charged` for the fee, and `service_fee_charged` and `interest_charged` for the full schedule's charges. A positive amount adds to what the borrower owes, so the balance after payout equals the total repayment. An early settlement later posts a `settlement_adjustment` for the charges not used.
- The ledger is never edited. A mistake is fixed with a `reversal` entry pointing at the original, and each entry can be reversed only once. PostgreSQL triggers reject `UPDATE`, `DELETE` and `TRUNCATE` on the table, and the app's database user has no rights to run them.
- `ledger_entries` is created in Phase 1 (P1-10) before the `advances` table exists, so its foreign key to `advances` is added in Phase 2 (P2-08).
- Money-moving actions run inside `DB::transaction` with the advance row locked (`lockForUpdate`), so two staff can't disburse the same advance twice.

---

## 5. Loan engine

> Rules confirmed by the client on 26 and 27 November 2026 (loan formula workbook and emails). They replace the earlier daily-interest rules.

All rules live in one `LoanCalculator` class with no database access, so the estimator, the application form, staff review, offers, schedules and payoff quotes all get the same answer. Every rule reads its numbers from the advance's pricing snapshot (or, for the public estimator, the default pricing), never from constants in code.

### 5.1 Pricing

Stored in `pricing_plans` (default row, plus optional per-employer rows). All rates are integer basis points.

| Setting | Column | Default |
| --- | --- | --- |
| Application fee, once, deducted at payout | `application_fee_bps` | `500` (5%) |
| Service fee per month, flat on the amount borrowed | `service_fee_monthly_bps` | `1100` (11%) |
| Interest per month, flat on the amount borrowed | `interest_monthly_bps` | `400` (4%) |
| Limit share of net pay, applied to the monthly repayment | `limit_share_bps` | `4000` (40%) |
| Minimum advance | `min_amount_ngwee` | `50000` (K500) |
| Maximum payroll tenure | `max_tenure_months` (on `employers`) | Set per employer |
| Payroll cut-off before payday | `payroll_cutoff_days` (on `employers`) | `7`, editable per employer |

The public estimator has no employer, so it asks for the borrower's payday and uses the default pricing in force, a 7-day cut-off and tenures of 1 to 12 months (Innocent, 2 December 2026).

The monthly charge rate is `r = service fee + interest = 15%` by default. **Daily charges are `r ÷ 30` per day, worked out as an exact fraction from the monthly rates.** Daily rates are never stored, because 11% ÷ 30 is not a whole number of basis points.

### 5.2 Every advance

```
Application fee = f × A          (deducted at payout)
You receive     = A − Application fee
Total repayment = A + Charges    (the application fee is not charged again)
```

- `A` = amount applied for
- `f` = application fee rate (5%)
- `Charges` = service fee plus interest, worked out as in 5.3 or 5.4

### 5.3 Non-payroll advances (direct settlement)

Charged by the day, repaid in one amount.

```
Charges = A × r × d ÷ 30
```

- `d` = days from payout to the chosen repayment date

| Applied on | Earliest repayment date | Latest repayment date |
| --- | --- | --- |
| 1st to 20th of the month | Tomorrow | 10th of the next month |
| 21st to the end of the month | Tomorrow | Last day of the next month |

The latest date is also capped by the end of the borrower's employment contract.

| Example: K1,000, repaid after 20 days | Value |
| --- | --- |
| Application fee (5%) | K50.00 |
| You receive | K950.00 |
| Charges (15% × 20 ÷ 30) | K100.00 |
| Total repayment | K1,100.00 |

### 5.4 Payroll-deducted advances (monthly instalments)

The borrower chooses a tenure of `n` whole months, from 1 to the employer's `max_tenure_months`. Inside the system, the first period is charged by the day and every later period as a full month.

1. **First deduction date:** the first employer payday that falls at least `payroll_cutoff_days` after the payout date. If the payday is closer than the cut-off, the first deduction moves to the following payday.
2. **First period:** `d1` = days from payout to the first deduction date, charged as `d1 ÷ 30` of a month. `d1` can be more than 30 when the cut-off pushes the first deduction to the following payday.
3. **Later periods:** each payday to the next payday is one full month, whatever the number of days in the month.
4. **Paydays:** if an employer's payday day-of-month does not exist in a month (for example the 31st in November), the payday is the last day of that month.

```
Charges     = A × r × (d1 ÷ 30 + (n − 1))
Total       = A + Charges
Instalment  = Total ÷ n     (equal instalments, one per payday)
```

| Example from the client: K1,000, 2 months, payout 10 November, payday 25th | Value |
| --- | --- |
| Application fee (5%) | K50.00 |
| You receive | K950.00 |
| First period, 10 to 25 November, 15 days (15% × 15 ÷ 30) | K75.00 |
| Second period, 25 November to 25 December, full month | K150.00 |
| Total repayment | K1,225.00 |
| Instalments | 2 × K612.50, on 25 November and 25 December |

### 5.5 Rounding

- All maths runs on exact fractions and is rounded once per figure, half up, to the ngwee.
- Instalments: the first `n − 1` instalments are `Total ÷ n` rounded half up. The final instalment is `Total` minus the sum of the others, so the total is always exact. Example: K2,800 over 12 months is 11 × K233.33 and a final K233.37.

### 5.6 Early settlement

The borrower pays only for the days used. The application fee is not refunded.

```
Settlement amount on date t = A + Accrued charges to t − Payments received
```

- **Non-payroll:** `Accrued = A × r × days from payout to t ÷ 30`.
- **Payroll:** inside the first period, `Accrued = A × r × days from payout to t ÷ 30`. After `k` completed periods, `Accrued = A × r × (d1 ÷ 30 + (k − 1) + days since the last payday ÷ 30)`, with the part period capped at one month.
- Accrued charges never exceed the charges on the original schedule.

### 5.7 How much a borrower can take (40% rule)

The 40% limit applies to the **monthly repayment**.

```
New monthly repayment + Σ monthly repayments of active Dynamik advances ≤ s × (P_net − C_other)
```

- `s` = limit share (40%)
- `P_net` = net pay, confirmed by the employer
- `C_other` = monthly repayments on other loans
- For a non-payroll advance, its single repayment counts as its monthly repayment.
- An application is allowed only if `A ≥ K500` and the rule above holds.

There are **no other caps** (first-advance, per-employer or daily payout limits). The client chose "no limits" on 27 November 2026.

### 5.8 Late penalties (confirmed 10 and 11 Dec 2026)

- **Grace:** 3 days after the due date. No penalty for those days, even once the grace has passed.
- **From day 4:** a daily penalty of `A × r ÷ 30`, where `A` is the amount borrowed and `r` is the advance's snapshot monthly rate (service fee + interest). At standard pricing this is 0.5% of the amount borrowed per day.
- **While overdue, only the penalty applies.** The normal monthly service fee and interest stop at the due date, so the borrower is never charged twice for the same day.
- **Cap:** total penalties on one advance never exceed `A`.
- Each day's penalty is posted by `MarkOverdueAdvances` as a `penalty_charged` ledger entry, keyed on advance and date.

### 5.9 Interest-only payments (non-payroll advances only)

- On or before the due date, the borrower may pay only the charges due (service fee + interest), **plus a new application fee on the amount carried forward, paid upfront** (client, 16 and 19 Dec 2026). The fee is not deducted from anything, because no new money is paid out.
- The amount borrowed then moves to a new due date one month later (same day of the month, or the last day if that day does not exist), charged as one full month: `A × r`.

```
Interest-only payment = Charges due + f × A
Next amount due       = A + A × r
```

Client's example (19 Dec 2026): K1,000 borrowed, K950 received at payout. Interest-only payment = K150 + K50 = K200. The K1,000 moves a month, and K1,150 is due then.

- `f` is the advance's snapshotted `application_fee_bps`, never the current pricing.
- When the interest-only payment is recorded, the ledger gets the `repayment_received` entry, an `application_fee_charged` entry for `f × A`, and `service_fee_charged` and `interest_charged` entries for the new month. The payment clears the charges due first, then the new fee (section 5.11).
- A payment smaller than the charges due plus the fee is not interest-only. It is a part payment (section 5.11), and the due date does not move.
- There is no limit on how many times. After 3 interest-only payments in a row on the same advance, Dynamik staff are alerted for review. The borrower is not blocked.
- The new due date must still fall before the employment contract end date. If it would not, interest-only is not offered.
- Payroll-deducted advances cannot use interest-only.

**How it is recorded (P2-X2, 24 Dec 2026)**

- "Charges due" are the charges on the schedule to the due date, less those already paid, even when the payment comes before the due date. `A` is the amount still borrowed after any part payments.
- The payment must be the exact amount and received on or before the due date. Any other amount is recorded as an ordinary repayment.
- The charges of the new month run from the old due date by the day (section 5.6), and the whole month is due on the new due date, however long the month is.
- Interest-only is not offered to a borrower marked as left, as there is no contract for the new due date to fall in.
- Charges and fees paid with an interest-only payment are not refunded if the advance is then settled before the old due date.

### 5.10 Early and part repayment of payroll advances

- The borrower may repay part or all of the balance early, at any time **except** from the employer's payroll cut-off (`payroll_cutoff_days` before payday) until payday. The option reopens the day after payday. This stops a direct payment and a payroll deduction landing in the same month.
- **Minimum** part repayment: one instalment.
- Before confirming, the borrower sees the new repayments for both choices and picks one:
  - **Keep the tenure:** same number of remaining paydays, lower instalments.
  - **Shorten the tenure:** instalments stay at or below the current amount, over fewer paydays.
- The new schedule is calculated only when Dynamik records the payment as received, never at the request.
- At that point the payment clears, in order: charges for the days used so far, then penalties, then the amount borrowed (section 5.11). With `P'` the amount borrowed still owed, `d` the days to the next payday and `m` the remaining paydays:

```
Charges' = P' × r × (d ÷ 30 + (m − 1))
Instalment = (P' + Charges') ÷ m      (rounding as in section 5.5)
```

- For **shorten the tenure**, `m` is the smallest number of paydays for which the instalment does not exceed the current one.
- Future charges are always on the reduced amount still owed (confirmed 11 Dec 2026). The employer's next deduction schedule picks up the new instalment automatically.
- A full early repayment uses section 5.6 (days used only).

**How it is recorded (P2-X2, 24 Dec 2026)**

- Every instalment whose payday has passed must be recorded as paid first.
- The open instalments are replaced with the new ones, and the charges no longer due come off as a `settlement_adjustment`. The advance keeps its current figures; the repayment keeps the earlier ones, so a reversal puts them back. It cannot be reversed while a deduction list already uses the new amounts.
- On "Repay loan" the borrower sees the exact amounts for that day and picks one (`RequestRepayment`, one open request per advance). It tells Accounts what to expect and changes nothing. Recording any repayment closes the request, and the amounts are worked out again on the date received.

### 5.11 Payment allocation order (confirmed 10 and 11 Dec 2026)

Every payment, full or part, clears in this order:

1. Service fee and interest due.
2. Late penalties.
3. The amount borrowed.

For a non-payroll advance, a part payment that is not interest-only is treated as early repayment (client, 24 Dec 2026). The charges for the days left are worked out again on what is still borrowed, and the due date stays the same. With `P'` the amount still borrowed after the payment and `d` the days left to the due date:

```
Left to pay on the due date = P' + P' × r × d ÷ 30
```

Example: K1,000 for 30 days, K500 paid on day 10. It clears K50 of charges and K450 of the amount borrowed. K550 for 20 days costs K55, so K605 is due and the borrower repays K1,105 instead of K1,150.

- The charges stay as they are when the payment only covers charges already used, or comes on or after the due date.
- In the month after an interest-only payment, `d` is what is left of its 30 days (section 5.9). A part payment received before that month starts lowers the whole month.
- The charges no longer due come off as a `settlement_adjustment`. The due amount on the schedule, and in the 40% rule, becomes what is left to pay. A reversal puts the earlier figures back.
- Money received before the due date but recorded late still lowers the charges from the day it came. Penalties already charged stay, and are worked out on the original amount borrowed (section 10).

**Recording repayments (P2-10, Innocent, 24 Dec 2026)**

- Accounts record each repayment on the advance's page (`RecordRepayment`): amount, channel, reference and the date the money was received. Nobody else can. It counts from the date received, not the date recorded.
- "Service fee and interest due" means the charges for the days used up to the date received.
- An amount above what was owed that day is refused, and the message gives the most that can be recorded. An amount equal to it settles the advance: charges not used come off as a `settlement_adjustment`, penalties added after that day are reversed, and the ledger must add up to zero.
- If the nightly job has not run, late days are added before the repayment is recorded.
- Payroll advances: instalments whose payday has come can be paid at any time. Settling in full early is closed from the cut-off until payday (section 5.10); money received in that time is recorded after payday with its real date. An early part payment needs the borrower's choice to keep or shorten the tenure (section 5.10).
- A mistake is corrected with `ReverseRepayment`, by Accounts and with a reason, newest repayment first. It adds `reversal` entries, opens a settled advance again and charges any late days since.
- The overdue job covers non-payroll advances only. A payroll borrower is late only once the employer says an instalment was not deducted (DYN-CR-003). Penalties on payroll advances wait for the client's answer (section 10).

---

## 6. Account and advance lifecycle

> Flow approved by the client on 25 November 2026: the employer confirms each employee at registration and approves each advance; the system checks Dynamik's rules automatically; the borrower accepts the offer; approved advances are paid out by mobile money. Dynamik is notified at every step.

### 6.1 Borrower account

A borrower cannot apply until their account is **Active**.

```mermaid
stateDiagram-v2
    [*] --> PendingEmployer: borrower registers, uploads KYC
    PendingEmployer --> PendingLender: employer confirms employee
    PendingEmployer --> Rejected: employer says not our employee
    PendingLender --> Active: Dynamik staff confirm KYC
    PendingLender --> Rejected: Dynamik staff reject
    Active --> Suspended: staff suspend
    Suspended --> Active: staff reinstate
    Active --> Left: employer or Dynamik, employee has left
    Left --> Active: admin undoes a mistake
    Rejected --> [*]
```

**Left (P2-17, Innocent, 24 Dec 2026):** the borrower's own employer or an admin marks them as left, with a reason. They can still log in and repay. Every step up to the payout (`ApproveAdvance`, `AcceptOffer`, `RequestPayout`, `DisburseAdvance`) refuses a borrower whose account is not Active. A payout already sent on or before the day borrowing stopped can still be recorded. A loan officer closes an accepted or failed payout for such a borrower, as Declined with a reason. An admin can undo Left with a reason, kept in the activity log.

| State | Moved by | Notifies |
| --- | --- | --- |
| Pending employer | Borrower registers | Employer users (SMS and email), Dynamik staff |
| Pending lender | Employer user confirms employee | Dynamik staff, borrower |
| Active | Loan officer confirms KYC | Borrower, employer |
| Rejected | Employer or loan officer, with a reason | Borrower, Dynamik staff |
| Suspended | Admin | Borrower |
| Left | Employer user or Dynamik staff, with a reason, when the employee leaves | Borrower, Dynamik staff, employer |

- Dynamik staff are told by email: every active staff member who can review KYC (Innocent, 2 December 2026). Employer users are told by email, and by SMS when their mobile number is on file. Borrowers are told by SMS, by email and on their dashboard.
- **Account emails to borrowers (Innocent, 29 Dec 2026, P1-R5):** every account message in the table above that goes to the borrower by SMS also goes to their confirmed email address, even while their mobile number is not confirmed. The email has the text of the SMS. For an Active account it adds the next step: apply for a salary advance, or confirm the mobile number first. The line about applying is left out while the employer cannot take new advances. If the account has moved again before an email is sent, that email is dropped.
- Loan officers review documents only once the employer has confirmed the employee. Approving the documents is what moves the account to Active.
- Each move checks the status it starts from, so a loan officer cannot reject an account still waiting for its employer, and an employer cannot reject someone they already confirmed.
- Borrowers choose their employer from the list of active MOU employers at sign-up (Innocent, 2 December 2026).
- **Left (11 Dec 2026):** borrowing is frozen; the borrower can still see and repay their advances. Payroll advances are recovered from the final pay (leave pay, gratuity or other). Direct-payment advances are still collected as normal, with penalties if the due date is missed.
- Only employees on the employer's payroll who have finished probation can apply. The employer confirms both when reviewing each advance.

### 6.2 Advance

```mermaid
stateDiagram-v2
    [*] --> EmployerReview: borrower applies with the documents
    EmployerReview --> AutoCheck: employer approves
    EmployerReview --> Declined: employer declines
    AutoCheck --> Offered: all rules pass
    AutoCheck --> OfficerReview: any rule fails
    OfficerReview --> Offered: loan officer approves
    OfficerReview --> Declined: loan officer declines
    Offered --> Accepted: borrower accepts with OTP
    Offered --> Withdrawn: borrower rejects offer
    Offered --> Expired: offer not accepted in time
    Accepted --> PayingOut: borrower taps Get paid
    PayingOut --> Active: payout confirmed
    PayingOut --> PayoutFailed: payout fails
    PayoutFailed --> PayingOut: retry or accounts pays manually
    Accepted --> Declined: borrower suspended or left, closed by a loan officer
    PayoutFailed --> Declined: borrower suspended or left, closed by a loan officer
    Active --> Overdue: missed due date (daily job)
    Active --> Repaid: paid in full
    Overdue --> Repaid: paid
    Overdue --> Active: nothing is late any more
    Repaid --> Active: the repayment that settled it is reversed
    Declined --> [*]
    Withdrawn --> [*]
    Expired --> [*]
    Repaid --> [*]
```

| State | Moved by | Notifies |
| --- | --- | --- |
| Employer review | Borrower submits | Employer users, Dynamik staff |
| Auto check | Employer approves (system runs `RunAdvanceRules` immediately) | Dynamik staff |
| Officer review | Any rule fails | Loan officers, with the failed rule named |
| Offered | Rules pass, or officer approves | Borrower (amount, fee, you receive, interest, total, due date), Dynamik staff |
| Accepted | Borrower confirms with OTP and accepts the terms | Dynamik staff |
| Withdrawn | Borrower rejects the offer | Dynamik staff, employer |
| Expired | `ExpireOffers` job | Borrower, Dynamik staff |
| Paying out | Borrower taps "Get paid" | Dynamik staff |
| Active | Payout confirmed by the provider, or recorded by accounts | Borrower, employer, Dynamik staff |
| Payout failed | Provider error | Accounts, borrower |
| Declined | Employer or loan officer, with a reason | Borrower, Dynamik staff |
| Overdue, Repaid | Daily job, ledger | Borrower, Dynamik staff |

An interest-only payment (section 5.9) keeps the advance Active with a new due date, recorded as an `advance_events` row. There are no extensions (11 Dec 2026).

**Applying (P2-04, Innocent, 24 Dec 2026)**

- `ApplyForAdvance` creates the advance in Employer review, with its first `advance_events` row and the affordability assessment. No pricing is copied until the offer.
- The borrower must have an Active account with KYC approved, and the employer must pass the Employer rule in section 6.3. If the employer does not, the borrower sees only the message in section 6.7.
- The employer, payday and repayment method come from the employer chosen at sign-up, never from the form.
- The borrower declares net pay and other loan repayments. The minimum, the repayment window or tenure, and the 40% rule are checked on the declared figures, then again by `RunAdvanceRules` on the net pay the employer confirms.
- Direct settlement shows mobile money and bank transfer as ways to repay. Which one was used is recorded with the repayment.
- The contract end date is not known when applying, so the Contract rule checks it after the employer's review.
- The charges are shown before the application can be submitted. They are for a payout that day and nothing is stored.
- Each form carries a key made by the server. Sending the same form twice gives back the first advance.
- The documents each application needs, and who opens them, are in section 6.8. Among Dynamik staff, only those who review advances see the declared pay.

**Employer review (P2-X1, Innocent, 24 Dec 2026)**

- Any active portal user of the borrower's employer, HR or payroll, can approve or decline (`ApproveAsEmployer`, `DeclineAsEmployer`).
- To approve, they confirm the person is on their payroll, confirm or correct the net pay, say whether probation is finished and whether the contract is permanent or fixed-term with its end date, and accept the undertaking. Someone not on the payroll can only be declined. Declining needs a reason, which the borrower sees.
- The answers, the move to Auto check and `RunAdvanceRules` are saved in one transaction, so an advance never stays in Auto check.
- The declared and confirmed net pay are both kept, with who confirmed and when. The same user and time apply to the undertaking.
- The undertaking is in `lang/en/undertaking.php` with its version in `config/advances.php`. The deduction and payment part is shown to payroll employers only. The wording is a draft: until the client approves it (`advances.undertaking_approved`), production refuses approvals.
- The employer sees declared net pay and the documents only while the request waits for it. It never sees the other loan repayments the borrower declared, or what Dynamik or the borrower decided next, except in the notices listed above.

### 6.3 Automatic rules (`RunAdvanceRules`)

Runs after employer approval. Every rule reads its numbers from config or `pricing_plans`, never from constants. **All must pass** for the offer to go out without a loan officer.

| Rule | Passes when |
| --- | --- |
| Account | Borrower account is Active and KYC approved |
| Employer | Employer MOU is active and the employer is not suspended |
| Limit | The monthly repayment is within the 40% rule (section 5.7), using the employer-confirmed net pay |
| Arrears | Borrower has no Overdue advance |
| Contract | The final repayment date falls before the employment contract end date given by the employer when reviewing the advance. Permanent staff pass. No answer fails (Innocent, 11 December 2026) |
| Probation | The employer has confirmed the employee is past probation. No answer fails |
| Tenure | Payroll tenure is within the employer's `max_tenure_months` |
| Payout account | The mobile money number has not been found to be in another name. A missing or unchecked number passes, because Accounts check the name before they send the money (section 6.5; Innocent, 31 December 2026, replacing 8 December 2026) |

Every rule result (pass or fail, with values) is stored on the advance for audit. First-advance, per-employer and daily payout caps are **not** used (client: "no limits", 27 November 2026).

### 6.4 Rules for every transition

- Each arrow is one action class that locks the advance, checks the current state, writes an `advance_events` row and, where money moves, ledger entries, all in one transaction. Any other transition is refused.
- The offer shows the exact charges from `LoanCalculator` and is snapshotted. Accepting requires an OTP and stores the accepted terms, time, IP and device.
- "Get paid" is idempotent: one payout per advance, guarded by a unique key, so double taps never pay twice.
- Ledger entries for the principal and fee are written only when the payout is confirmed, not when it is requested.
- If payout happens on a later day than the offer was accepted, `LoanCalculator` recalculates the charges and schedule from the actual payout date (client, 27 November 2026). The rates stay as snapshotted.
- The offer says the figures are final on the day of payout. If a later payout changes them, the borrower is sent the new amounts (SMS and in the app) when the payout is confirmed, and the new figures are stored on the advance (Innocent, 27 November 2026).
- When a loan officer approves in Officer review, a different user must record any manual payout.

### 6.5 Payout channel

| Stage | How "Get paid" works |
| --- | --- |
| Until the mobile money integration is live | The request goes to the accounts queue. Accounts send the money from Dynamik's mobile money account and record the reference. 24-hour target applies. Before sending to a new number, Accounts type in the name it is registered to on the payout itself. The payout cannot be recorded until that name matches the borrower's. If it does not match, every payout waiting on that number is marked as failed at once and the borrower is asked for a number in their own name (Innocent, 31 December 2026). |
| After the Lenco account is approved (`PHASES.md` P1-C7) | The `ProcessPayout` job sends the money through Lenco's transfer to mobile money API (MTN, Airtel and Zamtel) and confirms it by webhook. Accounts handle failures only. |

One transfer pays one advance, so a payout reference that is already recorded for another advance is refused (Innocent, 27 December 2026).

The `PayoutGateway` interface is the same in both stages, so the integration replaces the manual adapter without changing advance code.

**Lenco adapter rules**

- Provider: Lenco (BroadPay Zambia), chosen 9 Dec 2026 over ZynlePay for its lower payout fees. Build against Lenco's official API documentation (`lenco-api.readme.io`). No third-party SDK without Innocent's approval.
- Every payout carries the advance's fixed idempotency key as its Lenco reference, including retries.
- Webhooks are accepted only after checking the `X-Lenco-Signature` header: an HMAC SHA-512 of the raw body, keyed with the SHA-256 hash of the API token, compared in constant time. Unsigned or mismatched calls are rejected and logged without their body.
- On a timeout, ask Lenco for the transfer status by reference before any retry, so an advance is never paid twice.
- Ledger entries are written only when Lenco confirms the transfer (webhook or status check).
- The API token and account ID live only in the server `.env`.
- Not in scope: a second (backup) gateway, automatic switching between gateways, and Lenco mobile money collections for repayments. Each needs a separate quotation (`PHASES.md` section 4).

### 6.6 Employer registration (DYN-CR-002, confirmed 9 and 10 Dec 2026)

| Section | Fields |
| --- | --- |
| Company | Legal name, PACRA number, TPIN, main line of business, physical address, official email (all compulsory); trading name and website (optional). The incorporation date is not asked: the reviewer reads it from the certificate and records it on approval |
| Contacts | HR contact and payroll or finance contact: full name, job title, phone and email (all compulsory) |
| Workforce and payroll | Total employees, split into permanent, fixed-term and casual or part-time; average monthly gross payroll (ngwee); payroll frequency; pay date (all compulsory). Only monthly payroll is supported |
| Preferences | Programme (repaid in 1 month, or over several months), preferred advance limit (ZMW per employee, stored in ngwee), minimum service (months), repayment method (payroll deduction or direct payment). Shown as preferences only and optional; Dynamik sets the final terms on approval |
| Documents | Certificate of incorporation, tax clearance or TPIN certificate, last 3 months' bank statements, sample payroll with names removed (compulsory); company profile or board resolution (optional) |

- **Sign-up (Innocent, 12 Dec 2026):** the applicant must be the HR or the payroll contact, and their name, email and mobile number fill in that contact. They confirm their mobile number with an SMS code (`employer_registration` OTP); only then are the employer-type user and the Draft application created. A one-time password link is emailed, which also confirms the email address, and 2FA is set up at the first login like every employer user. Until approval the applicant has no `employer_users` link, so the portal shows only their application and the employer scope gives them no employer data.
- **Draft and submit:** answers save at any time while the application is Draft or Changes requested. Submit checks every compulsory answer, the staff split adding up to the total, and the compulsory documents (`employers.documents` sets the minimum and maximum files per type), then moves it to Submitted, after which it is locked. Documents follow the KYC upload rules (section 8) and sit under `employer-documents/` on the private disk.
- **Approval:** the CEO or the COO (one approval is enough), through the `approve employers` staff permission, named like the other staff permissions (Innocent, 14 Dec 2026). An admin gives it with a "Can approve employers" tick on the staff account (Innocent, 12 Dec 2026).
- **Review (P1-D4, approved by Innocent on 14 Dec 2026):** submitted applications wait in a staff queue, oldest first; drafts are never shown to staff. Staff with `approve employers` decide; admins (who manage employers) can read applications but not decide, and an admin cannot give the approval right to themselves. The reviewer accepts each file, or does not accept it with a reason the applicant sees, then approves, sends the application back for changes, or rejects it. Sending back and rejecting need a reason. Approval needs every compulsory answer, no file waiting for review and enough accepted files of each compulsory document (a file not accepted does not count), and records the incorporation date (not in the future). Sending back reopens the application: files not accepted can be replaced, accepted files stay accepted, and resubmitting clears the reason. Rejection is final. Approvers are emailed when an application is submitted, and the applicant after each decision; the emails carry the company name only, and the reason shows when the applicant signs in.
- **Activation:** the signed partnership agreement (MOU) must be uploaded before the employer becomes Active and can confirm employees. Dynamik staff upload it when they set the terms (Innocent, 12 Dec 2026).
- **Set-up (P1-D5, Innocent, 14 Dec 2026):** approval only records the decision. Afterwards, staff who manage employers set the employer up from the approved application: the MOU reference and dates, payday, repayment method, tenure, cut-off and `max_portal_users`, prefilled from the answers where the application has them, plus the signed MOU file. Saving creates the `employers` row as Active, links it from `employer_applications.employer_id` (so an application is set up only once), and makes the contacts its portal users. There is no inactive employer in between. Rates are then set on the employer's page (`pricing_plans`); until then the default pricing applies. The signed MOU file is required at set-up and optional for employers that staff add directly; staff can upload, replace and download it on any employer's page through a short-lived signed link.
- **Portal users:** at set-up, the HR and payroll contacts become the two portal users (`employer_users.role` records which is which). The applicant keeps their login; the other contact gets a new one and an emailed link to set their password, and staff can correct that contact's details at set-up. If one person is both contacts, they have one login. `max_portal_users` (default 2) can be set from 2 to 10 per employer by an admin (Innocent, 14 Dec 2026).

### 6.7 Employer deductions and remittances (DYN-CR-003, approved 11 Dec 2026)

1. At the cut-off, `BuildDeductionSchedules` sends the employer the payday's deduction list.
2. After payday, an employer user confirms each line as deducted, or marks it not deducted with a reason.
3. A confirmed deduction marks the borrower's instalment as **paid** (a `repayment_received` ledger entry on the advance, source "employer deduction") and adds the same amount to what the employer owes (`employer_balance_entries`).
4. The employer pays Dynamik one combined amount within `remittance_due_days` (3) of payday and uploads the proof of payment.
5. Accounts record the payment against the employer's balance. Short and late payments leave the difference owing.
6. `CheckEmployerRemittances` alerts Dynamik and the employer on day 4 after payday (payment missed) and day 7 (hold in 3 days). On day `hold_after_days` (10), any balance still owing for that payday puts the employer **On hold** automatically.
7. **On hold** blocks new advances for the employer's staff (the Employer rule in section 6.3). Existing advances, schedules and the employer's balance carry on. Employees see "New applications are not available at the moment. Please contact your HR." with no details of the employer's payments.
8. Only the CEO or the COO can lift a hold, with a reason. Every hold and reinstatement is logged.

Lines marked not deducted stay owed by the borrower, whose advance becomes Overdue. No penalty is charged on payroll advances until the client answers (section 10).

**How deductions are recorded (P2-11, P2-E1 and P2-E2, Innocent, 25 Dec 2026)**

- The employer's portal users are emailed once per list, with no names or amounts. Someone added later is on the list when they open it.
- Answers are taken from payday on, one person at a time or everyone still waiting at once. The same answer twice changes nothing. The employer cannot change an answer.
- A deduction counts from payday, whatever day it is confirmed, and pays its own instalment, even when an earlier one is unpaid.
- While an unpaid listed instalment waits for an answer, early part repayment and early settlement in full are refused, so nothing is paid twice. Accounts can still record direct money for instalments already due. The employer can then only answer not deducted for one paid that way, and the borrower is not late.
- Accounts correct a wrong answer with a reason (`CorrectDeduction`). Changing to not deducted reverses the repayment and the employer's balance entry, newest repayment first. Changing to deducted is refused once the borrower has paid it another way. A deduction cannot be reversed as an ordinary repayment.
- `ReconcileLedger` also checks that confirmed deductions, their repayments and the employer's balance entries match.

**How employer payments and holds are recorded (P2-E3 to P2-E5, Innocent, 25 Dec 2026)**

- The employer uploads one proof per payday, only while they owe for it. A new proof replaces the old one until Accounts record the money. After a short payment they can upload another. A proof changes no balance.
- Accounts record the amount, reference and date received (`RecordRemittance`), with or without a proof. More than is owed for that payday, or the same reference twice for it, is refused. A mistake is reversed with a reason (`ReverseRemittance`).
- If Accounts change an answer to not deducted after the employer paid, the employer has a credit, shown as an amount paid above what is owed. How a credit is returned is not decided.
- `CheckEmployerRemittances` queues each unpaid or unanswered payday for `ChaseRemittance`. The first alert is the day after `remittance_due_days` and the second is `hold_warning_days` (3, in config) before `hold_after_days`. Each alert and the hold happen once per payday, marked on `deduction_schedules`. Emails go to Accounts, the CEO and the COO, and the employer's portal users, with no amounts.
- An employer who has not answered the list gets both alerts but no hold, as the amount is not known. Once they answer, the day 10 rule applies from the next morning. (To be confirmed by the client.)
- During a hold, the Employer rule fails and a loan officer cannot approve either. Offers already made carry on.
- `LiftEmployerHold` needs the approve employers permission, meant for the CEO and the COO, and a reason. Paydays that reached day 10 before the hold is lifted cannot cause another. A later unpaid one can. Paying does not lift a hold by itself, and the employer form can neither start nor end one.
- `ReconcileLedger` also checks that every payment that counts matches its balance entry.

### 6.8 Documents for each application (client, 16, 19 and 21 Dec 2026, no charge)

Dynamik staff tick, for each employer, the documents its employees upload every time they apply. The borrower sees only the ticked ones and cannot submit without them. This changes only the uploads: the approval process, the automatic rules and the money stay as agreed.

| Tick on the employer | At the start | Files needed |
| --- | --- | --- |
| Payslips (`payslips_required`) | On | 2, one for each of the last 2 months |
| Bank statements (`bank_statements_required`) | Off | 1 or 2, for the last 2 months |
| Employment confirmation letter or pre-approval form (`pre_approval_form_required`) | Off | 1, either document |

The numbers of files are in `advances.documents`. The third tick covers either document because the employer gives one or the other. Some employers, such as the civil service, ZAF, ZNS and the Zambia Army, give their staff a signed pre-approval form instead of approving in the portal themselves.

- **Setting:** staff who manage employers set the ticks at set-up (section 6.6) or later on the employer's page. Any employer, private or government, can have any of them, or none, and then no documents section is shown. Changes are logged.
- **Uploading:** one file at a time, as for KYC, because the server takes 12 MB in one request and a file may be 10 MB. What the borrower typed stays on the page. A file can be removed until the application is submitted. The same file cannot be used twice in one application, and every application needs its own files.
- **Submitting:** `ApplyForAdvance` checks the ticks again, as they may have changed after the form was opened, and attaches the files to the advance in the same transaction.
- **Files never submitted** are deleted after 24 hours (`advances.unsent_documents_hours`) by `DeleteUnsentDocuments` (section 7). Files sent with an application are never deleted by it.
- **File rules:** the same as KYC (section 8): PDF, JPEG or PNG, size limit, images re-encoded, private disk under a random name in `advance-documents/`, served only through a short-lived signed link to the people allowed to see the advance.
- **Who opens them:** the employer's portal users open payslips and the letter or form, only while the request waits for them. Bank statements are for Dynamik only, because they show other loans, which the employer never sees (section 6.2). Among Dynamik staff, payslips and bank statements are for those who review advances, and the letter or form is for everyone who sees the advance.
- **When Dynamik acts for the employer:** for an employer that does not approve in the portal itself, Dynamik staff use the employer portal on its behalf. Each such staff member gets their own named employer user (within `max_portal_users`), never a shared login, so the activity log shows who confirmed or approved and each login keeps its own 2FA.

### 6.9 Statements and closure letters (P2-12 and P2-16)

Both are PDFs made at the moment the borrower taps download, and no copy is stored (Innocent, 25 Dec 2026), so there is no background job for them. Only the borrower whose advance it is can download them, at most 10 a minute. Neither shows an NRC, phone number, payout account or salary.

- **Statement:** for any advance that has been paid out. It lists the ledger entries in the order they were written, with the balance after each. Reversed entries and their reversals are left out, as they cancel out, so the closing balance is always the sum of the whole ledger.
- **Closure letter:** only while the advance is Repaid and its ledger balance is zero, so it is withdrawn as soon as the last repayment is reversed. Issued by Dynamik Credit Solutions Limited with the CEO's name, title and scanned signature, which is kept on the private disk at `advances.signature_path`.
- **Client approval:** production gives no closure letters until `advances.closure_letter_approved` is true and the signature is on the server. Elsewhere the letter is marked as a draft.

### 6.10 Staff reports (P2-14)

Four reports on screen, each with Excel and PDF downloads. Admin, Accounts and Viewer have the `view reports` permission; loan officers do not (Innocent, 25 Dec 2026).

| Report | Shows | Dates choose by |
| --- | --- | --- |
| Disbursements | Advances paid out, with the amount applied for, application fee and amount paid out | Payout date |
| Collections | Money received from borrowers and from employers. What employers deducted but have not paid over is only a total | Day received, and payday for the deductions |
| Arrears | Overdue advances as they are now, with the first repayment missed, the overdue amount and the balance | Due date of that first missed repayment. Empty by default |
| Employer summary | One row per employer: paid out, repaid by borrowers, deducted, paid over, still owed, overpaid, overdue now | Payout date, day received and payday |

- **Sources:** ledger entries and employer balance entries, never a stored balance. Reversed entries are left out with their reversals, so a report for a past period changes if one of its payments is reversed later.
- **Employers who overpaid one payday:** what they still owe for another is not lowered by it. The two are shown separately.
- **Deductions waiting for the employer's answer** are not in arrears.
- **Personal data:** names and employee numbers only. No NRC, phone number, salary or payout account.
- **Downloads:** made on demand and not stored, at most 10 a minute per person. The row limits are `reports.max_rows`. Each is logged with who, which report, the filters and the number of rows.
- **Excel:** all text is written as text, so a name can never run as a formula.

---

## 7. Background jobs and schedules

Scheduled jobs only find the work and queue it; queued jobs do the work one advance at a time. Every job is idempotent, keyed on advance and date, so a rerun after a crash never sends a reminder twice or posts a charge twice. All times are Africa/Lusaka.

| Job | Runs | Does |
| --- | --- | --- |
| `MarkOverdueAdvances` | Daily, 00:15 | Moves non-payroll advances past their repayment date to Overdue and, from day 4, posts the daily penalty up to the cap (section 5.8) |
| `CheckEmployerRemittances` | Daily, 07:00 | Day 4 and day 7 alerts, and the automatic hold on day 10 for unpaid employer balances (section 6.7) |
| `SendRepaymentReminders` | Daily, 08:00 | SMS and email 7, 3 and 1 day before the repayment date, and on the day. At most one per repayment a day (`instalments.last_reminded_on`), never sent late. The email waits until borrower email is switched on (P1-R5) |
| `FlagDisbursementSla` | Hourly | Emails Accounts once about each payout still not recorded 24 hours after "Get paid" (`payouts.late_alert_at`) |
| `BuildDeductionSchedules` | Daily, emits on each employer's cut-off | Builds the month's deduction list per payroll employer and notifies its portal users |
| `ExpireStaleApplications` | Daily, 01:00 | Closes applications left incomplete or unverified after a set number of days |
| `ReconcileLedger` | Daily, 02:00 | Runs `php artisan app:reconcile-ledger`: checks every advance's ledger against its status, figures, repayments and instalments, and emails the alert address the numbers of any that do not match. Changes nothing |
| `BackupDatabase` | Daily, 02:30, and before every deploy, on production only | Runs `php artisan app:backup`: an encrypted copy of the database, private documents and settings (section 9). On Sundays it also restores the copy into a separate database and compares it. Runs in the scheduler, not a queue, because the workers stop a job after 60 seconds |
| `RecordHeartbeat` | Every minute, in the scheduler | Records that the scheduler is alive and sends a `QueueHeartbeat` through each queue, so `/health` can tell if the scheduler or a queue stopped |
| `CheckDiskUsage` | Hourly | Emails the alert address when the disk is 80% full, at most once a day while it stays full |
| `ExpireOffers` | Every 15 minutes | Expires offers not accepted in time and notifies the borrower |
| `DeleteUnsentDocuments` | Hourly | Deletes files uploaded for an application that was not submitted within 24 hours (section 6.8). Never touches a file sent with an application |
| `ProcessPayout` | Queued on "Get paid" | Sends the payout through the `PayoutGateway`; manual adapter places it in the accounts queue |
| `ReconcilePayouts` | Daily, 03:00 | Matches payouts against Lenco's transaction records (once the integration is live) and flags mismatches |
| `SendSms` / `SendEmail` | Queued on demand | Talks to the provider, retries with back-off, logs to `notifications` |
| `CheckSmsDelivery` | Queued 5 and 30 minutes after each SMS, until delivered (`sms.delivery_checks_after_minutes`, Innocent, 11 Dec 2026) | Asks ExciteSMS for the message status by its `uid` (the provider has no delivery callbacks) and updates the `notifications` row. Only "Delivered" is documented; any other word is kept as given |

OTP codes go out on a separate high-priority queue so a batch of reminders never delays someone trying to log in. A borrower code is sent as two jobs, one SMS and one email, so a slow or failed channel never holds up the other. While SMS is failing, codes go by email only (section 8).

---

## 8. Security, audit and data protection

**Access**

- Three login surfaces on separate route groups and guards: `/app` for borrowers, `/employer` for employer users, `/admin` for staff.
- Borrowers log in with their phone number or confirmed email address and a password (Innocent, 24 Dec 2026), with OTP on sign-up, password reset, new devices and offer acceptance. Staff and employer users must use 2FA.
- **Borrower email and email codes (Innocent, 22 Dec 2026, P1-R5):** sign-up asks for an email address (required, stored in `users.email`, unique) and sends the phone and the email a different code each at the same time, so each one is proven. The email's code creates the account and the phone's code comes next (see Unconfirmed mobile numbers below). After that, each borrower code is one code, stored hashed, sent by SMS and by email at the same time; either copy can be entered, and the usual expiry, single use and attempt limits apply to the code, not to each copy. The email holds the code only, like the SMS. Borrower accounts made before this change are asked to add and confirm an email at their next login. Email is sent as described under Email sending below.
- **Email sending (Innocent, 26 Dec 2026):** every app email goes through Dynamik's Microsoft 365 account (supplied by Infratel) by Microsoft Graph, from `noreply@dynamik.co.zm`. SMTP is not used: the account asks for 2FA at sign-in, which stops password sending, and Microsoft is turning password SMTP off.
  - The app signs in as its own Entra app registration (`Dynamik web app`) with a tenant ID, client ID and client secret, kept only in the server `.env`. The secret expires, so its expiry date is noted in the runbook and it is replaced before then.
  - The app may send as `noreply@dynamik.co.zm` only. The limit is set in Exchange Online (RBAC for Applications). The unlimited Entra `Mail.Send` permission must be removed, because the two add up and leaving it would cancel the limit.
  - Sent emails are not saved in the mailbox's Sent Items, so codes and password links do not pile up there.
  - Microsoft 365 is not hosted in Zambia. The client approved this for the app's emails (confirmed by Innocent, 26 Dec 2026).
  - It needs `symfony/microsoft-graph-mailer` and `symfony/http-client` (7.4, both from Symfony, like the mailer Laravel already uses; approved by Innocent on 26 Dec 2026). Settings: `MAIL_MAILER=microsoft-graph` and `MICROSOFT_GRAPH_TENANT_ID`, `MICROSOFT_GRAPH_CLIENT_ID` and `MICROSOFT_GRAPH_CLIENT_SECRET`.
- **Login by phone or email (Innocent, 24 Dec 2026, part of P1-R5):** the login and password reset pages take a mobile number or an email address in one field. Only a confirmed number or address finds an account. Failed logins count per account, whichever was typed, so an email address gives no extra tries. The reset page shows only what was typed, never the account's other details. Each email address belongs to one account across all three portals, so an employer user who borrows needs a different address for the borrower account. The field is labelled "Login ID" once email codes are on (Innocent, 29 Dec 2026).
- **Unconfirmed mobile numbers (Innocent, 29 Dec 2026, part of P1-R5):** a sign-up never waits for an SMS. After the email code, the borrower enters the phone's code or chooses "Confirm later", with a reminder on their dashboard. `users.phone_verified_at` stays empty until then. Until it is set:
  - the number cannot log in or reset a password, and gets no SMS, because a mistyped number may be somebody else's. Codes and account messages go to the email only
  - the borrower can correct the number. The new one is saved only once its own code is right
  - the borrower cannot apply for an advance. They can upload documents and have the account approved
  - the number is held by the account, so nobody else can register with it. The borrower can release it by confirming a different one
- **When SMS is not working (Innocent, 29 Dec 2026):** after 3 failed sends in a row (`sms.pause_codes`), borrower codes go by email only for 10 minutes, and the screens say so. Then SMS is tried again, and one more failure starts the next pause. Any SMS that goes through ends it. Accounts with no confirmed email address are always sent the SMS. A message the provider accepts but never delivers does not count as a failure. Employer sign-up still needs its SMS code.
- **Waiting for a new code (Innocent, 29 Dec 2026):** the message counts down on the page and "Send a new code" works again at zero. The server still decides when a code can be sent.
- **Show or hide a password (Innocent, 29 Dec 2026):** every password field on the borrower, employer and staff screens has a button to show what was typed. It starts hidden and hides again when the form is sent.
- **How a code is made:** each code is worked out from the app key and the challenge's random ID, so the SMS and email jobs send the same code while only its keyed hash is stored. No code is ever in a queue payload, table or log.
- **Switch:** `EMAIL_CODES_ENABLED` (`identity.email_codes`) is off until Microsoft Graph sending is limited to the no-reply mailbox and tested on staging. While off, sign-up asks for no email and borrowers log in by phone with SMS codes. The app refuses to start with it on unless the mailer is Microsoft Graph with all its settings filled in.
- Staff roles: Admin, Loan officer, Accounts, Viewer. Approving and disbursing are separate permissions, so one person can't do both on the same advance. Admins also manage employers and pricing and suspend accounts; loan officers review documents and confirm or reject accounts.
- Employer users are scoped by a global query scope on `employer_id`, with a test that tries to read another employer's staff and must fail.
- Rate limits on login, OTP and application endpoints.

**Sensitive data**

- NRC numbers, bank account and mobile money numbers use Laravel's `encrypted` cast. A separate keyed hash of the NRC allows duplicate checks without decrypting.
- KYC files and application documents sit on a private disk outside the web root, named by random ID, and are served only through an authorised controller with short-lived signed links.
- The app key and database password live only in the server's `.env`, never in Git.

**Audit**

- Every change to borrowers, employers, pricing and advances is written to the activity log with actor, before and after values, and IP address.
- Every money movement is a ledger entry. Reports read the ledger, not cached balances.

**Data protection (Data Protection Act, 2021)**

- All borrower data and backups stay on Infratel infrastructure in Zambia.
- The SMS provider (ExciteSMS, hosted in Zambia) receives only a phone number and message text, never NRC or financial details.
- Lenco receives only what a payout needs: the borrower's mobile money number, the registered name and the amount. Where Lenco processes and stores this must be confirmed in writing before go-live.
- A borrower can download their data and statements from their dashboard.
- Dynamik is the data controller and remains responsible for its registration, privacy notice and data protection officer. The system supports these duties but doesn't replace them.

---

## 9. Infrastructure and deployment

Everything runs on one Infratel VM hosted in Zambia (Azure Stack Hub, location "zambia"), with backups to Infratel's backup site.

| Item | Value |
| --- | --- |
| VM size | Standard F2s v2: 2 vCPU, 4 GB RAM. The quote (012024--P002) was for 4 vCPU; the resize (for example to F4s v2) is being agreed with Infratel |
| OS disk | 30 GB Premium SSD: the operating system and installed software only |
| Data disk | 128 GB Premium SSD, mounted at `/data`: PostgreSQL data, private uploads, logs and local backups |
| Temporary disk | Azure's temporary disk (usually `/mnt`) is wiped on resize or restart. Nothing is ever stored there |
| OS | Ubuntu 24.04 |

| Component | Setup |
| --- | --- |
| Web server | Nginx with HTTPS from Let's Encrypt (Certbot, auto-renew) |
| PHP | PHP 8.3-FPM with OPcache |
| Database | PostgreSQL 16 on the same server, listening on localhost only |
| Workers | Supervisor running two default queue workers and one high-priority worker for OTP |
| Scheduler | One cron line running `php artisan schedule:run` every minute |
| Firewall | UFW open on 22, 80 and 443 only; Fail2ban on SSH |
| SSH | Key-only login, root login disabled, a separate deploy user. Inbound ports also limited in Infratel's network security group |
| Updates | `unattended-upgrades` for security patches |

**Domains**

- `dynamik.co.zm`: public site, borrower app, employer portal and staff admin, split by path.
- `staging.dynamik.co.zm`: a staging copy on the same server with its own database, behind a password, for phase reviews.

**Deploying**

- Code in a private Git repository. A deploy script pulls a release into its own folder, installs dependencies, builds assets, runs migrations, then switches a `current` symlink, so a failed deploy never takes the live site down.
- Migrations are backward-compatible, so the previous release still works during a rollback.

**Backups and recovery**

Approved by Innocent on 24 December 2026.

- **Where:** production only. Staging holds test data and is not backed up (Innocent, 24 December 2026). The production deploy stops if backups are off.
- **What:** each backup is one folder in `/data/backups/<site>` holding the database (`pg_dump`), the private documents, the settings files (`.env` and `.env.migrate`, which hold `APP_KEY` and `NRC_HASH_KEY`) and checksums. Kept for 14 days.
- **Encryption:** every file is encrypted with GnuPG to two public keys, and either private key opens it: one held by the developer, one by Dynamik, so the company can always recover its data. The app refuses to run a backup without both. The private keys are never on the server, so a stolen backup cannot be opened.
- **Keys kept elsewhere:** without `APP_KEY` and `NRC_HASH_KEY` a restored database cannot be read. A copy of the encrypted settings file is kept off the server in two places, apart from the private keys.
- **When:** nightly at 02:30, and before the migrations of every production deploy. A failed backup stops the deploy.
- **Before real borrowers register:** straight after the first production deploy, a backup is made and restored into the separate database, once by the app and once with each private key.
- **Weekly restore test:** on Sundays the fresh dump is restored into `<database>_restore`, and the rows in every table and the ledger totals are compared with the real database at the same moment. The copy is deleted straight after. Its database user has no access to the real database. While the last test has failed, no old backup is deleted.
- **Monthly test with a private key:** `restore.sh prod check` opens a real backup file and restores it into the same separate database, then empties it. Real borrower data is not put on staging, where testers could see it and waiting messages could be sent.
- **Alerts:** a failure is emailed to `ALERT_EMAIL`, and `/health` fails when there is no good backup from the last 26 hours or the last restore test failed. Logs and alerts give the step that failed and the reason in plain words, chosen from a list of known errors, with a short technical detail. They never include the output of the tools, which can quote borrower data.
- **Changing developer:** the new developer's public key replaces the old one and the Dynamik key stays (`deploy/RUNBOOK.md`, "Changing developer").
- **Copy to Infratel's backup site:** to be added once Infratel gives the address and access method, in a form where the server can add copies but not delete them. Until then backups are on the same server only, and do not protect against losing the server.
- **Before the first real payout:** continuous database backup, so a failure loses minutes and not a day.

**Monitoring**

- A `/health` endpoint checked by an uptime monitor, alerting if the site, queue or scheduler stops. It reports ok or fail for the database, the scheduler, each queue and, where backups are switched on, the last backup, from the heartbeats written every minute, and starts no session.
- Alerts from the app itself, such as the disk alert, go by email to the address in `ALERT_EMAIL` (confirmed by Innocent on 26 November 2026).
- Laravel logs on the server with daily rotation. Error tracking stays on the server, so no borrower data is sent abroad.
- Alert at 80% disk usage.

**Scaling path (when needed, in order)**

1. Upgrade the VM (more vCPU and RAM).
2. Move PostgreSQL to its own VM.
3. Add app servers behind a load balancer, with sessions and cache in Redis and files on shared storage. The app keeps no important state in one server's memory, so this needs no redesign.

---

## 10. Open questions for the client

### Still open

| # | Question | Affects |
| --- | --- | --- |
| 1 | When Dynamik's licence is issued (Lenco live payouts wait for it) | P1-C7 |
| 2 | Employer undertaking: approve the draft wording in `lang/en/undertaking.php`. Production refuses employer approvals until then | P2-X1 |
| 3 | Payroll advances: whether late penalties apply when an instalment is missed. None are charged until the client answers | P2-10, DYN-CR-003 |
| 4 | Late penalties after a part payment: on the original amount borrowed or on what is still borrowed? Taken as the original amount (section 5.8) until the client answers | P2-10 |
| 5 | Bank statements: should a loan officer always read them before the offer goes out? Today the offer goes out when every automatic rule passes (section 6.3), so nobody has to open them first | P2-19 |

### Resolved

| Topic | Answer | Date |
| --- | --- | --- |
| Rates | 5% application fee once (deducted at payout), 11% service fee and 4% interest per month, flat | 27 Nov 2026 |
| Non-payroll charging | Per day, monthly rate ÷ 30 | 27 Nov 2026 |
| Payroll charging | Whole-month tenure chosen by the borrower; first period by days, later periods full months | 27 Nov 2026 |
| Payroll cut-off | Default 7 days before payday, editable per employer | 27 Nov 2026 |
| Full months | Payday to payday is one month, whatever its length | 27 Nov 2026 |
| 40% limit | Applies to the monthly repayment | 26 Nov 2026 |
| Early settlement | Charges for days used only | 27 Nov 2026 |
| Uneven instalments | Final instalment adjusted so the total is exact | 27 Nov 2026 |
| Rule limits | No first-advance, per-employer or daily payout caps | 27 Nov 2026 |
| Late payout | Charges and schedule are recalculated from the actual payout date. The offer says figures are final at payout, and the borrower is sent the new amounts if they change | 27 Nov 2026 |
| Offer expiry | 24 hours | 26 Nov 2026 |
| Employer verification | The employer approves every advance | 25 Nov 2026 |
| Payout provider | Lenco (BroadPay Zambia), replacing ZynlePay for lower payout fees; manual payouts until Dynamik's Lenco account is approved | 9 Dec 2026 (ZynlePay chosen 25 Nov 2026) |
| SMS provider | ExciteSMS (Palnet Solutions), hosted in Zambia. Sender ID `DYNAMIK`, OTP and transactional messages only. SMS credit is supplied by Ostento Media Agency | 4 Dec 2026 |
| Employer self-registration | Added at no charge (DYN-CR-002); design in section 6.6 | 9 Dec 2026 |
| Loan closure letter | Added to Phase 2 at no charge (P2-16) | 9 Dec 2026 |
| Ledger at payout | The cash sent, the application fee, the service fee and the interest are all posted when the payout is confirmed, so the balance equals the total repayment | 8 Dec 2026 |
| Payout name check before Lenco is live | Accounts type in the registered name when they are about to send the money, and the system compares it with the borrower's name. The borrower never waits for it before the offer or "Get paid" | 8 and 31 Dec 2026 |
| C5 and C6 before Phase 2 | Built with the advance model and state machine they need (P2-07, P2-08). Advances are made only by tests and a local demo command until applying (P2-04) and employer approval (P2-X1) are built | 8 Dec 2026 |
| Multi-month payroll advances | In scope, tenure set per employer | 25 Nov 2026 |
| Late penalties | 3-day grace; from day 4 a daily penalty of `A × r ÷ 30` on the amount borrowed; normal charges stop while overdue; capped at the amount borrowed | 10 and 11 Dec 2026 |
| Extensions | None. Replaced by interest-only payments (non-payroll, no limit, staff alert after 3 in a row) and early or part repayment of payroll advances | 10 and 11 Dec 2026 |
| Allocation order | Service fee and interest, then penalties, then the amount borrowed | 10 and 11 Dec 2026 |
| Interest-only fee | Each interest-only payment also pays, upfront, a new 5% application fee on the amount carried forward (K1,000: K150 + K50 now, K1,150 next due) | 16 and 19 Dec 2026 |
| Company wording | "Dynamik Credit Solutions Limited is a Digital Financial Services Provider." No licence or registration number shown; "money lender" and "lender" are not used in text users see | 16 and 19 Dec 2026 |
| Pre-approval form | Per-employer setting. When on, a signed pre-approval form is required with every advance application. The approval process does not change. No charge (section 6.8) | 16 and 19 Dec 2026 |
| Documents for each application | Ticks for each employer: payslips for 2 months, bank statements for 2 months, and an employment confirmation letter or pre-approval form. Borrowers see only the ticked ones. Bank statements are for Dynamik only, and files never submitted are deleted after 24 hours. No charge (section 6.8) | 21 and 29 Dec 2026 |
| Email login codes | Added to Phase 1 at no charge (P1-R5). Email required at sign-up; every borrower code goes by SMS and email at the same time. Replaces the 18 Dec 2026 decision to leave it out | 22 Dec 2026 |
| Email sending and hosting | App emails go through Dynamik's Microsoft 365 account by Microsoft Graph, not SMTP. It is hosted outside Zambia; the client approved this for the app's emails (confirmed by Innocent) | 26 Dec 2026 |
| Contract expiry | The final repayment must fall before the contract end date the employer gives when reviewing each advance | 10 Dec 2026 |
| Employee leaves | Employer or Dynamik marks the borrower as Left with a reason; borrowing frozen, repayment still possible; payroll advances recovered from final pay | 10 and 11 Dec 2026 |
| Eligibility | Everyone on the employer's payroll except staff on probation | 10 Dec 2026 |
| Payroll frequency | Monthly only | 10 Dec 2026 |
| Early repayment (payroll) | Part or full; closed from the cut-off until payday; minimum one instalment; keep or shorten tenure; future charges on the reduced amount | 11 Dec 2026 |
| Employer remittance | One combined payment within 3 days of payday with proof of payment; employee shows paid once deducted, employer owes; alerts on days 4 and 7; automatic hold on day 10; reinstated by the CEO or COO | 10 and 11 Dec 2026 (DYN-CR-003, K5,000) |
| Employer registration | Fields and documents in section 6.6; approved by the CEO or COO (`approve employers` permission); review rules in section 6.6; the employer is set up after approval with the signed MOU, then Active; two portal users by default, 2 to 10 | 9 and 10 Dec 2026, review and set-up 14 Dec 2026 |
| Closure letter | Issued by Dynamik Credit Solutions Limited with the CEO's name, title and scanned signature (stored privately, used only on the letters) | 10 and 11 Dec 2026 |
| Non-payroll part payments | Treated as early repayment: the charges for the days left are worked out on what is still borrowed, and the due date stays (section 5.11) | 24 Dec 2026 |
| Employer alert days | Days 4, 7 and 10 are counted from payday | 24 Dec 2026 |
| Contract end date | The final repayment falls before the contract end date, never on it | 24 Dec 2026 |
| Accounting software link | Left out; the app's reports are enough for now | 11 Dec 2026 |
