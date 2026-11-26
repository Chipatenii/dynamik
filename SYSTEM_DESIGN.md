# Dynamik Loan Web App: System Design

> Source of truth for architecture. Mirrors the Claude Doc "Dynamik Loan Web App: System Architecture" (last synced 23 Nov 2026; this file was updated on 26 Nov 2026 for P1-06 to P1-12 and the Claude Doc still needs the same changes). If you change the design, update this file in the same change and flag it.

One Laravel monolith on one Infratel server runs three portals (borrower, employer, staff) over one PostgreSQL database. Every kwacha movement is written to an append-only ledger, and balances are derived from it. Nothing in the stack needs a service outside Zambia except the SMS gateway, which only receives phone numbers and message text.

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
| SMS | One `SmsGateway` interface, provider adapter behind it | Swap providers without touching loan code |
| Quality | Pest tests, Larastan level 8, Laravel Pint | Loan maths is tested before it ships |

---

## 2. System overview

```mermaid
flowchart LR
    B["Borrowers<br/>phone browser, PWA"]
    E["Employer HR users<br/>two per employer"]
    S["Dynamik staff<br/>officers, accounts"]

    subgraph VM["Infratel VM, Zambia (4 vCPU, 4 GB RAM, 128 GB SSD)"]
        N["Nginx, HTTPS (Let's Encrypt)"]
        subgraph APP["Laravel 12 app (Inertia + React)"]
            P1["Borrower /app"]
            P2["Employer /employer"]
            P3["Staff /admin"]
            DM["Domain modules + LoanCalculator"]
        end
        PG[("PostgreSQL<br/>advances, money ledger")]
        FD[("Private file disk<br/>KYC files, payslips")]
        W["Workers<br/>queues, scheduler"]
    end

    SMS["SMS gateway<br/>phone + text only"]
    MAIL["Email (SMTP)<br/>notifications"]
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

All three user groups reach the same app through Nginx. Advances and the ledger sit in PostgreSQL, the source of truth for every balance. Disbursements by mobile money or bank are made by staff outside the system and recorded in it, so no payment provider is connected at launch.

---

## 3. Modules

What gets built in which phase, and what is locked, is defined in `PHASES.md`. The Phase column below is a summary; `PHASES.md` wins if they differ. Collateral-backed loans are Phase 3 (separate quotation) and have no module here yet.

Code lives in `app/Domain/<Module>`, each with its own models, actions and events. Controllers stay thin and call actions such as `ApproveAdvance` or `RecordRepayment`, so the same rule runs whether a staff member, an employer or a scheduled job triggers it. Modules talk through events, never by reaching into each other's tables.

| Module | Owns | Phase |
| --- | --- | --- |
| Identity | Borrower sign-up with NRC and phone OTP, staff and employer logins, roles, 2FA for staff and employers | 1 |
| KYC | Identity documents captured once at registration, KYC review and status | 1 |
| Employers | Employer records, MOU details, fixed payday, repayment method (payroll or direct), contract-expiry rules | 1 (extra) |
| Pricing | Default rates plus per-employer overrides of fee, daily rate, limit share and maximum term, all versioned by effective date | 1 (extra) |
| Employer portal | Two users per employer, access only to their own staff, advance schedules | 1 (extra) |
| Public site | Marketing pages and loan estimator, using the same Pricing code as the real engine | 1 |
| Affordability | Declared net pay, other loan commitments, officer-confirmed figures, available limit across all active advances | 2 |
| Applications | Advance request, payslip upload, repayment-date choice, staff review queue | 2 |
| Employer verification | Employment confirmation, net pay amendment, undertaking acceptance, employer approve or reject | 2 (extra) |
| Loan engine | Charge calculation, schedules, payoff quotes | 2 |
| Disbursements | Recording payouts by mobile money or bank, 24-hour target tracking | 2 |
| Collections | Repayment recording and allocation, arrears, penalties, monthly employer deduction lists | 2 |
| Extensions | Moving a non-payroll advance's repayment date and recalculating charges | 2 (extra) |
| Notifications | OTP (phase 1), approval, disbursement and reminder messages (phase 2) | 1 and 2 |
| Reporting | Disbursements, collections, arrears, per-employer summaries, Excel and PDF export | 2 |
| Ledger and audit | Append-only money ledger and activity log, used by every module above | 1 |

---

## 4. Data model

The advance row describes the agreement; the ledger records what actually happened to the money. An advance's balance is always the sum of its ledger entries, never a stored number that gets overwritten.

| Table | Holds | Key columns |
| --- | --- | --- |
| `users` | Every login, with a `type` of borrower, staff or employer | email or phone, password, active flag, 2FA secret (encrypted), 2FA recovery codes (hashed) |
| `borrowers` | Borrower profile | `nrc` (encrypted), `nrc_hash` (unique lookup), phone, employer_id, employee number, KYC status |
| `kyc_documents` | Uploaded identity files | type, private path, SHA-256 hash, review status, rejection reason shown to the borrower, reviewed_by, reviewed_at |
| `employers` | MOU partners | MOU reference and dates, payday day-of-month, repayment method, contract-expiry rule, status |
| `employer_users` | Portal logins | employer_id, user_id, at most two active per employer |
| `pricing_plans` | Rates, default or per employer | employer_id (null = default), fee, daily rate, limit share, min amount, max term days, effective_from, effective_to |
| `affordability_assessments` | Net pay check behind each application | declared net pay, other commitments, confirmed net pay, confirmed_by, payslip document |
| `advances` | One row per advance | principal, fee, rate snapshot, application date, repayment date, repayment method, status |
| `advance_events` | Every status change | from, to, actor, reason, timestamp |
| `ledger_entries` | Append-only money record | advance_id, entry type, amount, effective date, created_by, reverses_entry_id |
| `disbursements` | Payouts | advance_id, amount, channel, external reference, disbursed_at |
| `repayments` | Money received | borrower_id, amount, channel, external reference, received_at, allocations |
| `deduction_schedules` | Monthly list per employer | employer_id, period, status, lines per advance |
| `extensions` | Moved repayment dates | advance_id, old date, new date, extra charges, approved_by |
| `notifications` | Every SMS and email sent | channel, template, recipient, status, provider reference |

**Storage rules**

- Money is a `bigint` in ngwee: K1,250.50 is stored as `125050`. Never `float`, never `decimal` maths in PHP.
- Rates are integers in basis points (1 bp = 0.01%): 10% = `1000`, 0.83% = `83`, 40% = `4000`.
- An advance copies its pricing at approval (rate snapshot), so a later price change never alters an existing advance.
- Ledger entry types: `principal_disbursed`, `fee_charged`, `interest_accrued`, `penalty_charged`, `repayment_received`, `waiver`, `reversal`.
- The ledger is never edited. A mistake is fixed with a `reversal` entry pointing at the original, and each entry can be reversed only once. PostgreSQL triggers reject `UPDATE`, `DELETE` and `TRUNCATE` on the table, and the app's database user has no rights to run them.
- `ledger_entries` is created in Phase 1 (P1-10) before the `advances` table exists, so its foreign key to `advances` is added in Phase 2 (P2-08).
- Money-moving actions run inside `DB::transaction` with the advance row locked (`lockForUpdate`), so two staff can't disburse the same advance twice.

---

## 5. Loan engine

All rules live in one `LoanCalculator` class with no database access, so the estimator, the application form, staff review and the payoff quote all get the same answer. Every rule below reads its numbers from the advance's pricing snapshot, never from constants in code.

### 5.1 How much a borrower can take

Other loan repayments come off net pay first, then the limit share applies, then any active Dynamik advances are subtracted. A borrower can hold several advances as long as this stays above the minimum.

```
Available = s × (P_net − C_other) − Σ A_active
```

- `s` = limit share (40%, confirmed)
- `P_net` = officer-confirmed net pay
- `C_other` = monthly repayments on other loans
- `A_active` = principal outstanding on each active Dynamik advance

An application is allowed only if `K500 ≤ amount ≤ Available`.

### 5.2 Charges on an advance

```
Fee        = f × A
Disbursed  = A − Fee
Interest   = r_d × A × d
Repayable  = A + Interest
```

- `A` = amount applied for
- `f` = flat service fee (10%, deducted upfront, not prorated)
- `r_d` = daily interest rate (0.83%)
- `d` = days from disbursement to the repayment date

Interest is calculated once on the whole term and rounded half-up to the ngwee, never rounded day by day.

| Example | Value |
| --- | --- |
| Amount applied for | K2,000.00 |
| Service fee (10%, deducted upfront) | K200.00 |
| Borrower receives | K1,800.00 |
| Interest (0.83% × 20 days) | K332.00 |
| Repayable on the due date | K2,332.00 |

### 5.3 Repayment dates the calendar offers

| Applied on | Earliest date | Latest date |
| --- | --- | --- |
| 1st to 20th of the month | Tomorrow | 10th of the next month |
| 21st to the end of the month | Tomorrow | Last day of the next month |

The latest date is capped by the employer's maximum term and by the end of the borrower's employment contract, whichever comes first. For payroll-deducted advances the dates offered are the employer's paydays only.

### 5.4 Extensions (non-payroll advances)

An extension moves the repayment date forward and charges interest on the extra days at the same daily rate, posted as a new ledger entry. The original fee and interest stay as they were.

---

## 6. Advance lifecycle

```mermaid
stateDiagram-v2
    [*] --> Submitted: borrower applies
    Submitted --> EmployerCheck: payroll-deducted
    Submitted --> OfficerReview: direct settlement
    EmployerCheck --> OfficerReview: employer verifies
    EmployerCheck --> Declined: employer rejects
    OfficerReview --> Approved: loan officer approves
    OfficerReview --> Declined: loan officer declines
    Approved --> Active: accounts disburses
    Active --> Extended: extension (non-payroll only)
    Extended --> Active
    Active --> Overdue: missed due date (daily job)
    Active --> Repaid: paid in full
    Overdue --> Repaid: paid
    Declined --> [*]
    Repaid --> [*]
```

| State | Moved by |
| --- | --- |
| Submitted | Borrower |
| Employer check | Employer user |
| Officer review | Loan officer |
| Approved | Loan officer (awaiting payout) |
| Active | Accounts (disbursed) |
| Extended | Staff, non-payroll only |
| Overdue | `MarkOverdueAdvances` job |
| Repaid | Ledger balance reaches zero |
| Declined | Officer or employer |

Each arrow is one action class that checks the current state, writes an `advance_events` row and, where money moves, ledger entries, all in one transaction. Any other transition is refused. The approver of an advance cannot be its disburser.

---

## 7. Background jobs and schedules

Scheduled jobs only find the work and queue it; queued jobs do the work one advance at a time. Every job is idempotent, keyed on advance and date, so a rerun after a crash never sends a reminder twice or posts a charge twice. All times are Africa/Lusaka.

| Job | Runs | Does |
| --- | --- | --- |
| `MarkOverdueAdvances` | Daily, 00:15 | Moves advances past their repayment date to Overdue and posts penalties per the Client's rules |
| `SendRepaymentReminders` | Daily, 08:00 | SMS and email 7, 3 and 1 day before the repayment date, and on the day |
| `FlagDisbursementSla` | Hourly | Alerts staff about approved advances not disbursed within 24 hours |
| `BuildDeductionSchedules` | Daily, emits on each employer's cut-off | Builds the month's deduction list per payroll employer and notifies its portal users |
| `ExpireStaleApplications` | Daily, 01:00 | Closes applications left incomplete or unverified after a set number of days |
| `ReconcileLedger` | Daily, 02:00 | Checks every advance's ledger sums against its expected state and alerts on any mismatch |
| `BackupDatabase` | Daily, 02:30 | `pg_dump`, encrypted, copied to Infratel's backup site |
| `RecordHeartbeat` | Every minute, in the scheduler | Records that the scheduler is alive and sends a `QueueHeartbeat` through each queue, so `/health` can tell if the scheduler or a queue stopped |
| `CheckDiskUsage` | Hourly | Emails the alert address when the disk is 80% full, at most once a day while it stays full |
| `SendSms` / `SendEmail` | Queued on demand | Talks to the provider, retries with back-off, logs to `notifications` |
| `GenerateStatement` | Queued on demand | Builds a PDF statement from the ledger |

OTP codes go out on a separate high-priority queue so a batch of reminders never delays someone trying to log in.

---

## 8. Security, audit and data protection

**Access**

- Three login surfaces on separate route groups and guards: `/app` for borrowers, `/employer` for employer users, `/admin` for staff.
- Borrowers log in with phone and password, with OTP on sign-up, password reset and new devices. Staff and employer users must use 2FA.
- Staff roles: Admin, Loan officer, Accounts, Viewer. Approving and disbursing are separate permissions, so one person can't do both on the same advance.
- Employer users are scoped by a global query scope on `employer_id`, with a test that tries to read another employer's staff and must fail.
- Rate limits on login, OTP and application endpoints.

**Sensitive data**

- NRC numbers, bank account and mobile money numbers use Laravel's `encrypted` cast. A separate keyed hash of the NRC allows duplicate checks without decrypting.
- KYC files and payslips sit on a private disk outside the web root, named by random ID, and are served only through an authorised controller with short-lived signed links.
- The app key and database password live only in the server's `.env`, never in Git.

**Audit**

- Every change to borrowers, employers, pricing and advances is written to the activity log with actor, before and after values, and IP address.
- Every money movement is a ledger entry. Reports read the ledger, not cached balances.

**Data protection (Data Protection Act, 2021)**

- All borrower data and backups stay on Infratel infrastructure in Zambia.
- The SMS provider receives only a phone number and message text, never NRC or financial details.
- A borrower can download their data and statements from their dashboard.
- Dynamik is the data controller and remains responsible for its registration, privacy notice and data protection officer. The system supports these duties but doesn't replace them.

---

## 9. Infrastructure and deployment

Everything runs on one Infratel VM hosted in Zambia: 4 vCPU, 4 GB RAM, 128 GB SSD, Ubuntu 24.04, with backups to Infratel's backup site.

| Component | Setup |
| --- | --- |
| Web server | Nginx with HTTPS from Let's Encrypt (Certbot, auto-renew) |
| PHP | PHP 8.3-FPM with OPcache |
| Database | PostgreSQL 16 on the same server, listening on localhost only |
| Workers | Supervisor running two default queue workers and one high-priority worker for OTP |
| Scheduler | One cron line running `php artisan schedule:run` every minute |
| Firewall | UFW open on 22, 80 and 443 only; Fail2ban on SSH |
| SSH | Key-only login, root login disabled, a separate deploy user |
| Updates | `unattended-upgrades` for security patches |

**Domains**

- `dynamik.co.zm`: public site, borrower app, employer portal and staff admin, split by path.
- `staging.dynamik.co.zm`: a staging copy on the same server with its own database, behind a password, for phase reviews.

**Deploying**

- Code in a private Git repository. A deploy script pulls a release into its own folder, installs dependencies, builds assets, runs migrations, then switches a `current` symlink, so a failed deploy never takes the live site down.
- Migrations are backward-compatible, so the previous release still works during a rollback.

**Backups and recovery**

- Nightly encrypted `pg_dump` plus a copy of the private file disk, kept on Infratel's backup site within Zambia.
- A restore to staging once a month, to prove the backups work.

**Monitoring**

- A `/health` endpoint checked by an uptime monitor, alerting if the site, queue or scheduler stops. It reports ok or fail for the database, the scheduler and each queue, from the heartbeats written every minute, and starts no session.
- Alerts from the app itself, such as the disk alert, go by email to the address in `ALERT_EMAIL` (confirmed by Innocent on 26 November 2026).
- Laravel logs on the server with daily rotation. Error tracking stays on the server, so no borrower data is sent abroad.
- Alert at 80% disk usage.

**Scaling path (when needed, in order)**

1. Upgrade the VM (more vCPU and RAM).
2. Move PostgreSQL to its own VM.
3. Add app servers behind a load balancer, with sessions and cache in Redis and files on shared storage. The app keeps no important state in one server's memory, so this needs no redesign.

---

## 10. Open questions for the client

These change the loan engine's numbers. They need written answers before Phase 2 starts. Build behind config; the default applies only if confirmed.

| # | Question | Why it matters | Default if unanswered |
| --- | --- | --- | --- |
| 1 | Is the daily rate exactly 0.83%, or 25% ÷ 30 (0.8333%)? | On K2,000 for 20 days the difference is K1.33 | 0.83% exactly, as stated |
| 2 | Does the 40% limit cap the amount applied for, or the total repayable? | Changes how much each borrower qualifies for | Amount applied for |
| 3 | Do interest days count from the application date or the disbursement date? | Up to 24 hours of interest per advance | Disbursement date |
| 4 | On early repayment, is interest charged only for the days used? | Payoff quotes and borrower trust | Days used only, fee not refunded |
| 5 | Are payroll-deducted advances of up to 365 days needed at launch? | Needs monthly instalments and multi-month deduction lists, outside current scope | Single-payday advances at launch; longer terms quoted separately |
| 6 | What is the late penalty: rate, grace days and any cap? | `MarkOverdueAdvances` can't post anything without it | No penalty until confirmed |
| 7 | Extensions: how many per advance, how long, any extension fee? | Limits on the Extensions module | One extension, up to the same calendar window, no fee |
| 8 | In what order do repayments clear: penalty, interest, then principal? | Allocation on part payments | Penalty, interest, principal |
| 9 | Must every application be verified by the employer, or only payroll-deducted ones? | Decides when an advance waits on the employer portal | Payroll-deducted only |
| 10 | What exactly is the contract-expiry rule? | Caps the repayment date for contract staff | Repayment date must fall before the contract end date |
