# AGENTS.md: Dynamik Loan Web App

This repository is a lending app for Dynamik Credit Solutions Limited (Ndola, Zambia). It holds borrower identity documents, salary data and money balances, so correctness and security come before speed.

**Every AI coding agent working here (Codex, ChatGPT, Copilot, Cursor, Claude or any other) follows [`CLAUDE.md`](CLAUDE.md).** Read it in full before any task. It is the source of the rules; if this file and `CLAUDE.md` ever differ, `CLAUDE.md` wins.

## Reading order

| Order | File | Answers |
| --- | --- | --- |
| 1 | `CLAUDE.md` | How to work: guardrails, security, money, testing, workflow |
| 2 | `PHASES.md` | What to build now, what is locked, what is out of scope |
| 3 | `SYSTEM_DESIGN.md` | How the system is built: modules, data, loan engine, lifecycle, jobs, infrastructure |
| 4 | `BRAND_UI.md` | How it looks and how its text is written |
| 5 | `CONTENT.md` | What it says about the company, products and contacts |
| 6 | `SECURITY.md` | The security checklist, with how to implement and verify each item |

## The rules that matter most

1. **Check the phase first.** Build only items marked unlocked in `PHASES.md` section 0. No stubs or tables for locked work.
2. **Plan before editing.** Discovery is read-only. Give a short plan (task and phase item, scope, data flow, edge cases, risks, checks) and wait for Innocent's approval before writing files, installing packages, running migrations or changing outside services.
3. **Never invent business rules.** Rates, fees, limits, penalties and dates come only from `CLAUDE.md` section 7, `SYSTEM_DESIGN.md` section 5, the `pricing_plans` data or Innocent's explicit instruction. Open questions are in `CLAUDE.md` section 8.
4. **Money is integer ngwee and basis points,** calculated only in `LoanCalculator` with `brick/math`. No floats. The ledger is append-only.
5. **Keep the diff focused.** One feature or fix at a time. Leave unrelated files and other people's changes alone.
6. **Preserve the tests and the checks.** Never delete, skip, focus or weaken a test, and never change lint, static analysis, test configuration or security controls without approval.
7. **Verify before handover.** Run `./vendor/bin/pest`, `./vendor/bin/phpstan analyse`, `./vendor/bin/pint --test`, `npm run typecheck`, `npm run lint` and `git diff --check`, and report the actual results. Never claim a check passed without running it.
8. **Never push, deploy or merge** without Innocent's explicit instruction. Never commit secrets or `.env`.
9. **User-facing text** has no em dashes, en dashes, semicolons, arrows, emoji or exclamation marks, and no colons in headings (`BRAND_UI.md` section 4).
