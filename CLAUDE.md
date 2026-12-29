# CLAUDE.md: Dynamik Loan Web App

This file governs how Claude works in this repository. Read it fully before every task. If anything here conflicts with a request, stop and ask before acting.

This app holds borrower identity documents, salary data and money balances for a Zambian digital financial services provider. A bug here can cost a borrower money, leak an NRC number, or break the law. Correctness and security come before speed, every time.

---

## 1. Project context

- **Client:** Dynamik Credit Solutions Limited (Ndola, Zambia), a Digital Financial Services Provider offering payday salary advances to employees of MOU partner employers. User-facing text never calls Dynamik a money lender or lender (`CONTENT.md` section 0).
- **Built by:** Innocent Manda t/a Ostento Media Agency.
- **What it does:** borrowers register (NRC, phone and email, each confirmed with a code), complete KYC once, apply for advances against their net pay, and repay by payroll deduction or direct settlement. Employers verify their staff through a portal. Dynamik staff review, approve, disburse and collect.
- **Three portals, one Laravel app:** `/app` (borrowers), `/employer` (employer HR users), `/admin` (Dynamik staff).
- **Hosting:** one Infratel VM in Zambia (Ubuntu 24.04, 4 GB RAM, 30 GB OS disk and a 128 GB data disk at `/data`; CPU resize to 4 vCPU being agreed). Live site `dynamik.co.zm`, staging `staging.dynamik.co.zm`. All personal data and backups must stay in Zambia. Details in `SYSTEM_DESIGN.md` section 9.
- **Source of truth for design:** [`SYSTEM_DESIGN.md`](SYSTEM_DESIGN.md). See section 1A below.

## 0. Project documents and reading order

| Order | File | Answers |
| --- | --- | --- |
| 1 | `CLAUDE.md` (this file) | How to work: guardrails, security, money, testing, workflow |
| 2 | `PHASES.md` | What to build now, what is locked, what is out of scope |
| 3 | `SYSTEM_DESIGN.md` | How the system is built: modules, data, loan engine, lifecycle, jobs, infrastructure |
| 4 | `BRAND_UI.md` | How it looks and how its text is written |
| 5 | `CONTENT.md` | What it says about the company, products and contacts |
| 6 | `SECURITY.md` | The 14-point security checklist, with how to implement and verify each item |

`AGENTS.md` points other AI coding tools (Codex, ChatGPT, Copilot and others) to this file. This file is the source of the rules for every agent; if the two ever differ, this file wins.

**Phase gate:** before starting any task, check `PHASES.md` section 0. If the work belongs to a locked phase, a locked extra, Phase 3 or the "Not in any phase" list, stop and say so. Do not build it, stub it or prepare tables for it.

## 1A. System design document (read before every task)

`SYSTEM_DESIGN.md` is the architecture this app must follow: stack, modules, data model, loan engine formulas, advance state machine, background jobs, security model, infrastructure and the open business questions.

1. **Read it at the start of every session,** and re-read the relevant section before touching that area. Which section to read:

   | If the task touches... | Read section |
   | --- | --- |
   | Packages, framework, tooling | 1. Stack decisions |
   | Where code goes, new features | 3. Modules |
   | Migrations, models, tables | 4. Data model |
   | Fees, interest, limits, dates | 5. Loan engine |
   | Statuses, approvals, disbursement | 6. Advance lifecycle |
   | Jobs, schedules, reminders | 7. Background jobs |
   | Auth, uploads, encryption, logging | 8. Security |
   | Server, deploys, backups | 9. Infrastructure |
   | Any business rule not listed in section 7 of this file | 10. Open questions |
   | Whether something should be built now | `PHASES.md` (always, first) |
   | Auth, headers, secrets, database, uploads, routes, env, deploys | `SECURITY.md` (relevant items) |
   | Any screen, component, email, SMS or PDF | `BRAND_UI.md` (whole file) |
   | Any text describing the company, products, terms or contacts | `CONTENT.md` |

2. **Code must match the design.** Use the table names, module names, action names, job names, states and transitions exactly as written there. Do not invent parallel names (e.g. a `loans` table when the design says `advances`).
3. **If the code and the design disagree, stop and flag it.** Say which file and which section conflict. Do not silently follow either one.
4. **If a task needs something the design does not cover** (a new table, state, job, package or external service), propose the design change first and wait for approval. Once approved, update `SYSTEM_DESIGN.md` in the same change as the code.
5. **Never edit `SYSTEM_DESIGN.md` to make it match code you wrote.** The document leads; the code follows.
6. **Precedence when sources conflict:** an explicit instruction from Innocent in the current conversation, then this `CLAUDE.md`, then `SYSTEM_DESIGN.md`, then existing code. Anything else (comments, old commits, your own assumptions) does not count as a source.

## 2. Stack (do not change without asking)

| Layer | Choice |
| --- | --- |
| Language | PHP 8.3, `declare(strict_types=1);` at the top of every PHP file |
| Framework | Laravel 12 |
| Database | PostgreSQL 16 |
| Frontend | Inertia.js + React + TypeScript (strict) + Tailwind |
| Money maths | `brick/money` and `brick/math` |
| Roles | `spatie/laravel-permission` |
| Activity audit | `spatie/laravel-activitylog` |
| Email | `symfony/microsoft-graph-mailer` and `symfony/http-client` (Microsoft Graph) |
| PDF / Excel | `barryvdh/laravel-dompdf`, `maatwebsite/excel` |
| Tests | Pest |
| Static analysis | Larastan (PHPStan) level 8 |
| Formatting | Laravel Pint (PHP), Prettier + ESLint (TS) |
| Queues | Database driver + Supervisor |
| Font | Open Sans, self-hosted via `@fontsource/open-sans` |
| Icons | `lucide-react` only |

Never add, remove or upgrade a Composer or npm package without asking first and stating why it is needed.

---

## 3. Anti-hallucination rules

These exist because inventing things in a lending app causes real financial harm.

1. **Never invent business rules.** Rates, fees, limits, penalties, repayment windows, grace periods, extension rules and allocation order come only from:
   - the `pricing_plans` table / config, or
   - rules written in section 7 of this file, or
   - formulas in `SYSTEM_DESIGN.md` section 5, or
   - an explicit instruction from Innocent in the current conversation.

   If a rule is missing or ambiguous, **stop and ask**. Do not "assume a sensible default" in code. Section 8 of this file and section 10 of the design doc list rules that are still open.
2. **Never invent APIs, packages, methods, config keys or artisan commands.** Before using any Laravel, package or PHP function you are not certain exists in the installed version, check `composer.json`, `vendor/`, or the existing codebase. If you cannot verify it, say so.
3. **Read before you write.** Before editing a file, read it. Before calling a class, read its signature. Before writing a migration, read the existing migrations for that table. Never edit from memory of what a file "probably" contains.
4. **Never claim something works without running it.** Do not say "tests pass", "this is fixed" or "this is secure" unless you ran the tests or checks in this session and saw the result. If you could not run them, say exactly that.
5. **Say when you are unsure.** "I don't know" or "I couldn't verify X" is always acceptable. A confident wrong answer is not.
6. **No placeholder logic in money or security paths.** No `// TODO: calculate interest`, no hard-coded test rates, no `return true;` in a policy "for now". If a piece cannot be finished, stop and report it as unfinished.
7. **Quote real file paths and line numbers** when explaining existing behaviour. Do not describe code you have not opened.
8. **Do not fabricate test data that looks real.** Use obviously fake NRCs (e.g. `000000/00/0`), fake phone numbers and fake names in seeders, factories and tests.

---

## 4. Money rules (non-negotiable)

1. **No floats, ever,** in any variable, column, cast, JSON field or calculation that touches money or rates. `float`, `double`, `round()` on money, and PHP arithmetic on money are forbidden.
2. **Money is stored as integer ngwee** (`bigint`). K1,250.50 is `125050`. Columns are named with an `_ngwee` suffix (e.g. `principal_ngwee`).
3. **Rates are stored as integer basis points** (1 bp = 0.01%), as **monthly** rates: 5% = `500`, 11% = `1100`, 4% = `400`, 40% = `4000`. Columns end in `_bps`. Daily charges are worked out from the monthly rate ÷ 30 as exact `BigRational` fractions; never store or round a daily rate.
4. **All money maths goes through `brick/money` / `brick/math`,** wrapped in the `LoanCalculator` class. No money maths in controllers, models, Blade/React views or migrations.
5. **Rounding:** use `RoundingMode::HALF_UP` to the ngwee, applied once at the end of a calculation. Never round intermediate daily amounts. Instalments: the first `n − 1` are `Total ÷ n` rounded half up, and the final instalment is the remainder, so the total is always exact.
6. **The frontend never calculates anything that is stored or charged.** The estimator may display figures, but they must come from the same `LoanCalculator` via a backend endpoint, not duplicated in TypeScript.
7. **Currency is always ZMW.** Do not add multi-currency handling.

## 5. Ledger and transaction rules (non-negotiable)

1. **`ledger_entries` is append-only.** Never write `UPDATE` or `DELETE` against it, in code, migrations, seeders or tinker. Corrections are new `reversal` entries that reference the original via `reverses_entry_id`.
2. **Balances are derived, never stored as the source of truth.** An advance's balance is the sum of its ledger entries. A cached balance column is allowed only if it is recalculated from the ledger and verified by `ReconcileLedger`.
3. **Every money-moving action** (disbursement, repayment, fee, interest, penalty, interest-only rollover, early repayment, employer deduction, waiver, reversal) must:
   - run inside `DB::transaction()`,
   - lock the advance row with `lockForUpdate()` before reading its state,
   - check the current state allows the transition,
   - write the ledger entries and an `advance_events` row in the same transaction,
   - be idempotent where it can be retried (use a unique idempotency key).
4. **State changes go through action classes only** (e.g. `ApproveAdvance`, `DisburseAdvance`, `RecordRepayment`). Never set `$advance->status = ...` directly in a controller, job or model event.
5. **Allowed transitions** are defined in one place (the advance state machine). Any transition not listed there must throw.
6. **Segregation of duties:** the user who approves an advance cannot be the user who disburses it. Enforce this in the action, not only in the UI.
7. **Pricing is snapshotted.** An advance copies its fee, rate and limit at approval. Never recalculate an existing advance from current `pricing_plans`.

## 6. Security rules (non-negotiable)

The rules below are the minimum. `SECURITY.md` is the full checklist: security headers, authentication, secrets, database, access control, XSS, rate limiting, dependencies, form validation, environment variables, password hashing, debug mode, admin routes and exposed files. Every item there must be implemented and its check run before a phase goes to review.

### Authentication and authorisation
1. Three guards / route groups: borrower, employer, staff. Never share a route between portals without explicit authorisation checks for each.
2. **Every controller action that reads or changes data must authorise** via a Policy or Gate. No exceptions for "internal" or "admin only" routes.
3. **Employer users see only their own employer's data.** All employer-portal queries go through the global `EmployerScope`. Every new employer-facing feature needs a test proving another employer's data cannot be read or changed.
4. **Borrowers see only their own records.** Never load a borrower, advance or document by ID from the request without checking ownership.
5. Staff and employer users require 2FA. Do not add a bypass, even for development, unless it is gated to the `local` environment and covered by a test.
6. Rate-limit login, OTP send, OTP verify, password reset and application submission.

### Input and output
7. All input is validated with **Form Request classes**. No `$request->all()` passed to `create()` or `update()`.
8. Models use explicit `$fillable`. Never `$guarded = []`.
9. Never build SQL with string concatenation or interpolation. Use Eloquent or query builder bindings. `DB::raw()` only with bound parameters and a comment explaining why.
10. Never output unescaped user content in React (`dangerouslySetInnerHTML`) or Blade (`{!! !!}`).
11. CSRF protection stays on for all web routes.

### Sensitive data
12. NRC numbers, bank account numbers and mobile money numbers use Laravel's `encrypted` cast. Duplicate checks use the keyed `nrc_hash`, never a decrypted comparison loop.
13. **Never log, dump, print or send to any external service:** NRC numbers, full phone numbers in bulk, bank or mobile money numbers, passwords, OTP codes, salary figures, payslips or tokens. This includes `Log::`, `dd()`, `dump()`, `ray()`, exception messages and queue job payloads.
14. KYC documents and payslips are stored on the **private** disk only, with random filenames. They are served only through an authorised controller using short-lived signed URLs. Never `public` disk, never a predictable path.
15. Validate uploads: allowed MIME types (PDF, JPEG, PNG), maximum size, and re-encode images. Never trust the client-supplied filename or extension.
16. SMS and email messages contain no NRC, account numbers or balances beyond what the borrower needs. OTP SMS and OTP emails contain the code only.
17. Do not send personal data to any service hosted outside Zambia. Before integrating any third-party service, ask. **One exception:** the app's emails go through Dynamik's Microsoft 365 account, which is not hosted in Zambia (approved by the client, confirmed by Innocent on 26 Dec 2026). It covers sending email only, never documents, exports or backups, and rule 16 still limits what an email may say.

### Secrets and environment
18. Secrets live only in `.env` on the server. Never commit `.env`, keys, passwords, API tokens or database dumps. Never paste real secrets into code, tests, comments or chat output.
19. `APP_DEBUG=false` in production. Never enable debug output in production code paths.
20. Never run commands against the production database or server unless Innocent explicitly asks in the current conversation and confirms the environment.

## 6A. Brand, UI and content rules (non-negotiable)

Reference files:

| File | What it governs |
| --- | --- |
| `BRAND_UI.md` | Colours, typography, logo use, layout, components, copy and punctuation rules |
| `CONTENT.md` | Every piece of text about the company, products, terms, leadership and contacts |
| `reference-brand-guide.pdf` | Original brand guide (source for BRAND_UI.md) |
| `reference-company-profile.pdf` | Original company profile (source for CONTENT.md) |
| `dynamik-logo-primary.png`, `dynamik-mark-colour.png`, `dynamik-mark-white-on-emerald.png` | Master logo files. Copied unchanged into `public/brand/`, the only place the app loads logos from |

1. **Every screen follows `BRAND_UI.md`.** Read it before building or changing any UI, email, SMS or PDF, and run its section 8 checklist before saying a screen is done.
2. **Colours:** only the brand tokens and the approved functional tokens in `BRAND_UI.md` section 2. Never use Tailwind's default palette classes, hex values written inline in components, or new colours. Sky blue is never used for text.
3. **Typography:** Open Sans only, using the type scale in `BRAND_UI.md` section 3. Nothing below 14 px.
4. **Logo:** use only the master logo files in the project root, served from unchanged copies in `public/brand/`. Never redraw, recolour, stretch, rotate or crop the logo, and keep the clear space and minimum sizes.
5. **Content mirrors the company profile.** Company facts, product descriptions, amounts, tenures, requirements, turnaround times, leadership and contact details come from `CONTENT.md` only. Never write new marketing claims, invent statistics, testimonials or partner names, or show a Bank of Zambia licence or registration number (the PACRA company registration number in the footer stays). Dynamik is described only as "a Digital Financial Services Provider", never a money lender.
6. **Headings are plain, normal words.** Sentence case in the app. No em dashes, en dashes, colons, semicolons, pipes, arrows, emoji, exclamation marks, slashes or ALL CAPS sentences in any heading, label, button, message, email or SMS. Ranges use "to" ("1 to 12 months"). Full list in `BRAND_UI.md` section 4.
7. **Money is always shown as `ZMW 0,000.00`** with a plain-language label beside it. One shared formatter (PHP and TypeScript) is the only place this formatting happens.
8. **Buttons start with a verb** in sentence case ("Apply for a loan", "Repay loan") and show a loading state while working.
9. **Accessibility:** meet the contrast table in `BRAND_UI.md`, label every input, keep touch targets at least 44 px, never show status by colour alone, and respect `prefers-reduced-motion`.
10. **If the brand guide or profile does not cover something** (a new colour, a new page's copy, legal text), ask. Do not fill the gap with generic design or copy.
11. **Where the profile and the app scope differ** (for example, multi-month payroll advances or collateral loans), follow the scope notes in `CONTENT.md`. The website shows the profile wording; the app only offers what the loan engine supports.

## 7. Confirmed business rules

Only these are confirmed. The formulas are in `SYSTEM_DESIGN.md` section 5. Everything else is in section 8.

**Product and flow**
- **Launch product:** Payday Salary Advance, for employees of MOU employers only. Two repayment types: payroll-deducted (monthly instalments) and non-payroll (direct settlement, one repayment).
- **Account approval (25 Nov 2026):** a borrower registers and uploads KYC; their employer confirms they are an employee; Dynamik staff then confirm the account. Only Active accounts can apply.
- **Advance approval (25 Nov 2026):** the employer approves every advance; the system runs the automatic rules (`SYSTEM_DESIGN.md` section 6.3); if all pass, the offer goes to the borrower without a loan officer; if any fail, a loan officer reviews it.
- **Offer and payout:** the borrower accepts or rejects the offer with an OTP, then taps "Get paid". Payouts go through Lenco (BroadPay Zambia) once Dynamik's Lenco merchant account is approved; until then they go to the accounts queue and are recorded manually. Lenco replaced ZynlePay on 9 Dec 2026 for its lower payout fees (Innocent).
- **Offer expiry:** 24 hours.
- **Late payout (27 Nov 2026):** if payout happens on a later day than the offer was accepted, the charges and repayment schedule are recalculated from the actual payout date. The rates stay as snapshotted. The offer says the figures are final on the day of payout, and if they change, the borrower gets a message with the new amounts when the payout is confirmed (Innocent, 27 Nov 2026).
- **Notifications:** Dynamik staff are notified at every step of the account and advance flow.
- **Email login codes (22 Dec 2026, Phase 1, no charge):** borrowers give an email address at sign-up (required) and confirm it with its own code; after that every borrower code (login from a new device, password reset, offer acceptance) goes to the phone by SMS and to the email at the same time, and either copy works. Email goes through Dynamik's Microsoft 365 account by Microsoft Graph, from `noreply@dynamik.co.zm` (26 Dec 2026, `SYSTEM_DESIGN.md` section 8, `PHASES.md` P1-R5).
- **KYC:** captured once at registration. Each application needs only the documents ticked for the borrower's employer (21 and 29 Dec 2026, no charge): payslips for the last 2 months (2 files, ticked at the start), bank statements for the last 2 months (1 or 2 files, opened by Dynamik only, never the employer), and an employment confirmation letter or pre-approval form (1 file). Files never submitted are deleted after 24 hours (`SYSTEM_DESIGN.md` section 6.8).
- **Reminders:** 7, 3 and 1 day before each repayment date, and on the day.
- **SMS provider (4 Dec 2026):** ExciteSMS (Palnet Solutions, Lusaka, hosted in Zambia), behind `SmsGateway`. Sender ID `DYNAMIK`. OTP and transactional messages only, never promotional. Until MTN approves the sender ID, MTN numbers receive nothing; Airtel and Zamtel use a temporary sender name.
- **Employer self-registration (9 Dec 2026):** added at no charge as DYN-CR-002 (`PHASES.md` section 1D). Fields and documents follow the client's answers only.
- **Loan closure letter (9 Dec 2026):** added to Phase 2 at no charge (`PHASES.md` P2-16).

**Pricing and charges (27 Nov 2026)**
- **Minimum advance:** K500.
- **Application fee:** 5% of the amount applied for, charged once, deducted at payout.
- **Service fee:** 11% per month, flat on the amount applied for.
- **Interest:** 4% per month, flat on the amount applied for.
- **Daily charging:** (service fee + interest) ÷ 30 per day.
- **Total repayment:** amount applied for + service fee + interest. The application fee is not charged again.
- **Per-employer configuration:** rates, maximum tenure and payroll cut-off can differ per employer.

**Non-payroll advances**
- Charged per day from payout to the chosen repayment date, repaid in one amount.
- Repayment window: applying on the 1st to 20th, repay up to the 10th of the next month; applying on the 21st to month end, up to the last day of the next month. Capped by the employment contract end date.

**Payroll-deducted advances**
- The borrower chooses a whole-month tenure, from 1 month to the employer's maximum.
- First deduction is on the first payday at least the employer's cut-off (default 7 days, editable per employer) after payout; otherwise the following payday.
- First period (payout to first deduction) is charged by the day; each payday to payday after that is a full month, whatever its length.
- Total repayment is split into equal instalments, one per payday.

**Limits, settlement and rounding**
- **40% rule:** the new monthly repayment plus the monthly repayments of active Dynamik advances may not exceed 40% of net pay after other loan repayments. Multiple advances are allowed within this rule.
- **No other caps:** no first-advance, per-employer or daily payout limits.
- **Early settlement:** charges for the days used only. The application fee is not refunded.

**Repayments, penalties and employers (10 and 11 Dec 2026, `SYSTEM_DESIGN.md` sections 5.8 to 5.11, 6.6 and 6.7)**
- **Late penalties:** 3-day grace; from day 4 a daily penalty of (service fee + interest) ÷ 30 on the amount borrowed; the normal monthly charges stop while overdue; total penalties capped at the amount borrowed.
- **Allocation order:** service fee and interest, then penalties, then the amount borrowed.
- **No extensions.** Non-payroll advances can pay interest-only (no limit; staff alerted after 3 in a row), which moves the amount borrowed to a due date one month later with a new month of charges.
- **Interest-only fee (19 Dec 2026):** each interest-only payment also pays, upfront, a new application fee of 5% on the amount carried forward. On K1,000: K150 charges plus K50 fee, so K200 paid now, and K1,150 due a month later (`SYSTEM_DESIGN.md` section 5.9).
- **Pre-approval form (19 Dec 2026, no charge):** a per-employer setting chosen when Dynamik sets up the employer. When it is on, the borrower must upload a signed pre-approval form with every advance application; when it is off, the upload is not shown. The approval process does not change (`SYSTEM_DESIGN.md` section 6.8).
- **Company wording (19 Dec 2026):** "Dynamik Credit Solutions Limited is a Digital Financial Services Provider." No Bank of Zambia licence or registration number is shown. The PACRA company registration number stays in the footer (Innocent, 19 Dec 2026).
- **Payroll advances** can be repaid early, in part or in full, except from the employer's cut-off until payday. Minimum one instalment. The borrower chooses to keep or shorten the tenure; future charges are on the reduced amount. The new schedule applies only once Dynamik records the payment.
- **Eligibility:** everyone on the employer's payroll except staff on probation. Payroll is monthly only.
- **Contract end:** the final repayment must fall before the contract end date, never on it, that the employer gives when reviewing each advance.
- **Employee leaves:** the employer or Dynamik marks the borrower as Left, with a reason. Borrowing is frozen; repayment stays open. Payroll advances are recovered from the final pay.
- **Non-payroll part payments (24 Dec 2026):** treated as early repayment. The charges for the days left are worked out on what is still borrowed, and the due date stays (`SYSTEM_DESIGN.md` section 5.11).
- **Employer payments (DYN-CR-003):** once the employer confirms a deduction, the instalment is paid and the employer owes Dynamik. One combined payment within 3 days of payday, with proof of payment. Alerts on days 4 and 7; automatic hold on day 10, all counted from payday (blocks new advances only); only the CEO or COO can lift a hold.
- **Employer registration (DYN-CR-002):** approved by the CEO or COO; the signed MOU must be uploaded before the employer can confirm employees; the HR and payroll contacts become the portal users (default 2).
- **Closure letter:** issued by Dynamik Credit Solutions Limited with the CEO's name, title and scanned signature.
- **Uneven instalments:** the final instalment is adjusted so the total is exact.

## 8. Open rules: do NOT implement as final without confirmation

If a task touches any of these, implement behind config or a clearly named setting, use the default only if Innocent confirms it, and flag it in your summary. Details in `SYSTEM_DESIGN.md` section 10.

1. Lenco live payouts wait for Dynamik's licence.

---

## 9. Code standards

- Domain code lives in `app/Domain/<Module>/` (Models, Actions, Events, Policies, Data). Controllers are thin: validate, authorise, call one action, return.
- One action class = one business operation, with a single public `handle()` / `__invoke()` method.
- Use enums for statuses, entry types, repayment methods and roles. No magic strings.
- Use typed properties, return types and DTOs. No `mixed` unless unavoidable and commented.
- Dates: store in UTC, display in `Africa/Lusaka`. Use `CarbonImmutable`. Date-window logic must be tested across month ends, February and leap years.
- Migrations: never edit a migration that has been run in staging or production. Create a new one. Every migration must have a working `down()` unless it is destructive by design, in which case say so.
- No N+1 queries in lists and reports: eager-load, and add a test or query-count assertion for heavy pages.
- Keep functions small and named for what they do. Comments explain *why*, not *what*.
- Controllers pass explicit fields from `$request->validated()` or `$request->safe()->only([...])` to the action. Request and response objects stay at the HTTP boundary.
- Related writes that must succeed together run in one `DB::transaction()`. Jobs, emails, SMS and webhooks that depend on saved data are dispatched after commit (`afterCommit()`), never from inside a transaction that may roll back.
- `Model::shouldBeStrict()` is on outside production (`AppServiceProvider`). Keep it on: it catches lazy loading, missing attributes and silently discarded fields.
- Every list screen and endpoint is paginated, with a default page size, a maximum page size and a fixed sort order. Bulk work runs in bounded batches.
- Fetch only the columns a screen needs. Check query count when changing a heavy page, a report or a filter that may need an index.
- Background jobs, webhooks and payouts must be safe to run twice: idempotency keys, unique constraints or state checks before acting.
- Verify every incoming webhook signature before reading its content (Lenco: `SECURITY.md` item 9).
- Migrations are additive and backward-compatible. When a change alters stored data or a public contract, write the rollout and rollback steps in the summary.
- **Tailwind:** brand tokens only (`BRAND_UI.md` section 2). No arbitrary values such as `w-[347px]` or `text-[#1a2b3c]`; add a named token when the approved design needs a new value. Map variants to complete class strings (never build class names like `text-${color}`). Extract repeated class groups into a React component; do not use `@apply` to hide them. Write base classes first, then responsive overrides from small to large. `clsx` and `tailwind-merge` are not installed: do not add them without asking (section 2).
- **React screens:** every data screen has loading, empty, success and error states. Keep keyboard access, focus order and accessible names on every interactive element.

## 10. Testing requirements

A change is not done until its tests exist and pass.

1. **`LoanCalculator` must have exhaustive unit tests:** minimum amount; application fee; non-payroll charges for 1 day and the longest window; payroll schedules for 1 month and the maximum tenure; the client's example (K1,000, 2 months, payout 10 Nov, payday 25th = K75 + K150, 2 × K612.50); penalties on grace days 3 and 4, at the cap, and with charges stopped while overdue; interest-only rollovers, including the application fee charged again on the amount carried forward (K1,000: K150 + K50 paid, K1,150 next due); part repayment with keep and shorten tenure, on and either side of the cut-off; the allocation order; the cut-off on, one day before and one day after; paydays on the 29th to 31st in short months; final-instalment rounding (K2,800 over 12 months = 11 × K233.33 + K233.37); early settlement inside the first period and after later paydays; the 40% rule boundary (exactly at, one ngwee over) with other loans and active advances; month ends, February and leap years.
2. **Every action class** has tests for: the happy path, every disallowed state transition, authorisation failure, and idempotent retry.
3. **Every money action** has a test asserting the exact ledger entries written and that the ledger sum equals the expected balance.
4. **Authorisation tests:** borrower A cannot see borrower B; employer X cannot see employer Y's staff; a user without permission gets 403; approver cannot disburse the same advance.
5. **Upload tests:** wrong MIME type rejected, oversized file rejected, file not reachable by public URL.
6. Use factories with fake data only. Never copy production data into tests.
7. **Never delete, skip, focus or weaken an existing test** to make a build pass. No `->skip()`, `->only()`, `->todo()` or loosened assertions. If expected behaviour really changes, get Innocent's approval first and update the test to cover the approved behaviour.
8. A bug fix starts with a test that reproduces the bug.

## 11. Workflow for every task

### Plan first, then wait for approval

1. Run `git status --short` and check for changes already in progress. Read this file, `PHASES.md` and the `SYSTEM_DESIGN.md` sections the task touches.
2. **Discovery is read-only.** Inspect code, migrations, tests and config. Do not write files, install packages, run migrations or change any outside service until Innocent approves the plan.
3. Trace the feature from its entry point through validation, authorisation, business logic and storage. Check schema claims against the migrations, and package APIs against the installed version in `vendor/` or `node_modules/`.
4. Give a short plan:

   | Plan item | What to include |
   | --- | --- |
   | Task | The request in one or two sentences, its phase item ID (e.g. `P1-05`) and confirmation that it is unlocked |
   | Scope | The `SYSTEM_DESIGN.md` sections touched and the files likely to change |
   | Data flow | Entry point, validation and authorisation, the action, and the data or screen it produces |
   | Edge cases | Failure, empty, permission, retry, concurrency and month-end cases that apply |
   | Risks | Anything touching money, the ledger, auth, KYC or an open rule (section 8), stated plainly |
   | Checks | The exact checks you will run, and any new focused test |

5. Label important findings **confirmed** (seen in code or docs), **assumed** or **open**. Open product, permission or schema questions go to Innocent before any code.
6. Approval of a plan covers its implementation. Ask again if the work grows into a different feature, package, public contract, permission model or data migration.
7. For questions and reviews, inspect and report. Do not change files.

### Build

8. Make the smallest change that does the job, one feature or fix at a time. Reuse the existing structure. Leave unrelated files, formatting and other people's changes alone.
9. Fix problems where they start, in the layer that owns them.
10. Write or update tests (section 10).

### Check and hand over

11. Run, and report the actual results of:
    ```bash
    ./vendor/bin/pest
    ./vendor/bin/phpstan analyse
    ./vendor/bin/pint --test
    npm run typecheck
    npm run lint
    git diff --check
    ```
    Run them one by one so one failure does not hide the others. If a check fails, fix it when it is in scope; otherwise report it with the evidence. If a command could not run, name it and say why.
12. Read the full diff and compare it with the approved plan before handing over.
13. Summarise: what changed, what was tested and the exact results, what could not be verified, open questions, whether `SYSTEM_DESIGN.md` needed an update, the branch or commit, and the next unfinished step.
14. When resuming earlier work, check `git status` and the diff first, and recheck any earlier finding that later changes may have affected.

### Protect the checks

15. Do not change `CLAUDE.md`, `AGENTS.md`, `phpstan.neon`, `pint.json`, `phpunit.xml`, `eslint.config.js`, `tsconfig.json`, the test suite set-up or any security control without Innocent's approval. Use the existing checks while investigating failures.

## 12. Never do these

- Never use floats for money or rates.
- Never update or delete ledger rows.
- Never bypass a Policy, Gate, scope or 2FA.
- Never log or expose NRCs, account numbers, OTPs, salaries or documents.
- Never store uploads on the public disk.
- Never invent a business rule, package, method or config value.
- Never edit an already-run migration.
- Never commit secrets or `.env`.
- Never run destructive commands (`migrate:fresh`, `db:wipe`, `DROP`, `rm -rf`, `git push --force`) unless explicitly asked in this conversation, and never against production.
- Never push, deploy or merge without Innocent's explicit instruction.
- Never mark work as complete when tests were not run or are failing.
- Never delete, skip, focus or weaken a test, and never change lint, static analysis or test configuration, without Innocent's approval.
- Never write files or change project state before the plan is approved (section 11).
- Never deviate from `SYSTEM_DESIGN.md` without flagging it and getting approval first.
- Never report a `SECURITY.md` item as passing without running its check and showing the output.
- Never build, stub or prepare anything from a locked phase, Phase 3 (collateral-backed loans) or the "Not in any phase" list in `PHASES.md`.
- Never use colours, fonts or logo files other than those defined in `BRAND_UI.md` and the root logo masters.
- Never write company or product copy that is not in `CONTENT.md`.
- Never use em dashes, en dashes, colons in headings, semicolons, arrows, emoji or exclamation marks in any user-facing text.
