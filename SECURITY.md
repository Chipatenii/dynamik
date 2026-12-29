# Dynamik Loan Web App: Security Checklist

> This app holds NRC numbers, payslips, salaries and money balances. Every item below is **required before any phase goes to client review**, and must stay true after every change. `CLAUDE.md` section 6 holds the security rules; this file is the concrete checklist that proves they are in place.
>
> Each item has: **what to do** in this stack (Laravel 12, PostgreSQL 16, Nginx, Ubuntu 24.04 on the Infratel VM), and **how to check it**. Claude must not mark an item done without running its check and showing the result.

---

## 1. Add security headers

**What to do**

- Create `app/Http/Middleware/SecurityHeaders.php` and register it globally for web routes. It sets:

  | Header | Value |
  | --- | --- |
  | `Strict-Transport-Security` | `max-age=31536000; includeSubDomains` |
  | `Content-Security-Policy` | `default-src 'self'; script-src 'self' 'nonce-{nonce}'; style-src 'self' 'nonce-{nonce}'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'` |
  | `X-Frame-Options` | `DENY` |
  | `X-Content-Type-Options` | `nosniff` |
  | `Referrer-Policy` | `strict-origin-when-cross-origin` |
  | `Permissions-Policy` | `camera=(self), microphone=(), geolocation=(), payment=()` |
  | `Cross-Origin-Opener-Policy` | `same-origin` |

- Use `Vite::useCspNonce()` so the CSP nonce reaches Vite and Inertia scripts. No `unsafe-inline`, no `unsafe-eval`, no external script domains.
- Hide server details: `server_tokens off;` in Nginx, `expose_php = Off` in `php.ini`, remove `X-Powered-By`.
- Session cookies: `SESSION_SECURE_COOKIE=true`, `http_only=true`, `same_site=lax`.

**How to check**

```bash
curl -sI https://staging.dynamik.co.zm | grep -iE "strict-transport|content-security|x-frame|x-content-type|referrer-policy|permissions-policy|server|x-powered-by"
```

Expect every header above, `Server: nginx` with no version, and no `X-Powered-By`. A feature test asserts the headers on `/`, `/app/login`, `/employer/login` and `/admin/login`.

---

## 2. Add proper authentication

**What to do**

- Three separate guards and login pages: `borrower` (`/app`), `employer` (`/employer`), `staff` (`/admin`). A session for one guard never grants access to another.
- **Borrowers:** phone number or confirmed email address, and password. The lock after failed logins is per account, whichever was typed. At sign-up the phone and the email address are each sent a different code at the same time. The email's code creates the account. Until the number is confirmed too, it cannot log in, reset a password, receive an SMS or be used to apply for an advance (Innocent, 29 Dec 2026). After that, every code (password reset, login from a new device, offer acceptance) is sent by SMS and by email at the same time; it is one code, and either copy works. While SMS is failing, codes go by email only.
- **Staff and employer users:** email and password plus mandatory TOTP 2FA (authenticator app), with one-time recovery codes. No login without 2FA once enrolled.
- **Passwords:** `Password::min(10)->letters()->numbers()` plus a check against a list of common passwords kept on the server, as the default rule. Do not use `uncompromised()`: it sends part of each password's hash to a service outside Zambia, and password data must stay on the Zambian server.
- **OTP codes:** 6 digits, valid 10 minutes, single use, stored hashed, maximum 5 attempts, then a new code is required.
- **Sessions:** regenerate the session ID on login, invalidate on logout. Idle timeout 30 minutes for staff and employer users, 60 minutes for borrowers. Staff can see and end their other active sessions.
- **Lockout:** after 5 failed logins, lock the account for 15 minutes and notify the account holder.
- Password reset links expire in 30 minutes and are single use. Reset and lockout messages never reveal whether an account exists.

**How to check**

Pest tests for: wrong guard rejected, 2FA required for staff and employer, OTP expiry and attempt limit, lockout after 5 failures, session regenerated on login, idle timeout, reset link single use.

---

## 3. Hide your API keys

**What to do**

- All secrets (`APP_KEY`, database passwords, the ExciteSMS API key, the Lenco API token, the Microsoft Graph client secret) live only in `.env` on the server. Staging uses its own keys, never production ones.
- `.env` is in `.gitignore`. Commit only `.env.example` with empty values.
- Read secrets through `config()`, never call `env()` outside `config/*.php`, then run `php artisan config:cache` on deploy.
- **Never prefix a secret with `VITE_`.** Vite bakes every `VITE_` variable into the public JavaScript bundle.
- No secret in Inertia shared props, page props, HTML, logs, exception messages or error pages.
- Scan for leaked secrets with the built-in Pest test `tests/Unit/SecretScanTest.php`, which runs with every test run (before every commit and in CI). It checks every file Git tracks or would add for environment files, database dumps, key files, real-looking app keys, private keys, known token formats and secret values. It runs on the developer's machine and sends nothing anywhere. Chosen by Innocent on 26 November 2026 instead of installing `gitleaks`.
- If a key is ever exposed, rotate it immediately and record it.

**How to check**

```bash
git ls-files | grep -E "^\.env$"                 # must print nothing
grep -rn "env(" app/ routes/ resources/          # must print nothing
grep -rn "VITE_" .env.example                    # only non-secret values allowed
./vendor/bin/pest tests/Unit/SecretScanTest.php   # must pass
grep -rniE "key|secret|password|token" public/build/ | head   # must find no real values
```

---

## 4. Secure your database

**What to do**

- PostgreSQL listens on `localhost` only (`listen_addresses = 'localhost'`). Port 5432 is closed in UFW.
- Authentication `scram-sha-256` in `pg_hba.conf`. No `trust` entries.
- **Two database users:**
  - `dynamik_migrate`: owns the schema, used only by `php artisan migrate` during deploy.
  - `dynamik_app`: used by the running app. `SELECT, INSERT, UPDATE, DELETE` on app tables, **only `SELECT, INSERT` on `ledger_entries`**, no `CREATE`, `DROP`, `ALTER` or superuser rights.
- Triggers on `ledger_entries` reject `UPDATE` and `DELETE` (see `SYSTEM_DESIGN.md` section 4).
- Sensitive columns encrypted at the application level (`encrypted` cast): NRC, bank account and mobile money numbers.
- All queries through Eloquent or the query builder with bindings. No string-built SQL.
  - `dynamik_restore`: owns only the empty `dynamik_restore` database used for restore tests, and has no access to the real one. Production only.
- Nightly encrypted backups of production (staging holds test data only and is not backed up), copied to Infratel's backup site in Zambia once access is given. Encrypted to two public keys, the developer's and Dynamik's; the private keys are never on the server. Restore tested weekly by the app and monthly with a private key, and once on production before real borrowers register (`SYSTEM_DESIGN.md` section 9).

**How to check**

```bash
sudo ss -tlnp | grep 5432            # must show 127.0.0.1 only
sudo ufw status | grep 5432          # must print nothing
psql -U dynamik_app -c "UPDATE ledger_entries SET amount_ngwee = 0 WHERE false;"   # must fail: permission denied
```

A test asserts that `UPDATE` and `DELETE` on `ledger_entries` throw.

---

## 5. Limit user access

**What to do**

- **Every controller action is authorised** with a Policy or Gate. Use `$this->authorize()` or `Gate::authorize()`; never rely on hiding a button.
- **Borrowers** can only see their own profile, documents, advances and statements. Load records through the authenticated borrower (`$request->user()->borrower->advances()`), never by a raw ID from the URL.
- **Employer users** only see their own employer's staff and advances, enforced by the global `EmployerScope` on every employer-facing model.
- **Staff roles** (Spatie permissions), least privilege:

  | Role | Can |
  | --- | --- |
  | Admin | Manage staff, employers, pricing; view everything |
  | Loan officer | Review KYC and applications, approve or decline |
  | Accounts | Record disbursements and repayments |
  | Viewer | Read-only reports |

- **Segregation of duties:** the user who approves an advance cannot disburse it. Enforced in the action class.
- Use route model binding with scoping (`->scopeBindings()`) so nested IDs cannot cross owners.
- Disabled users are logged out immediately (check `is_active` in middleware).

**How to check**

Required Pest tests: borrower A gets 403 or 404 on borrower B's advance and document; employer X cannot list or open employer Y's staff; each staff role gets 403 on actions outside its permissions; approver cannot disburse the same advance; disabled user is logged out on the next request.

---

## 6. Protect against XSS

**What to do**

- React escapes output by default. **Never use `dangerouslySetInnerHTML`.**
- In Blade (emails, PDFs, error pages) use `{{ }}` only. Never `{!! !!}` on user data.
- The CSP from item 1 blocks inline and third-party scripts.
- Validate any URL a user can enter (scheme must be `https`), and never place user input in `href`, `src` or `style` without validation.
- Uploaded files are always served with `Content-Disposition: attachment` and the correct `Content-Type`, from the private disk. Never serve uploaded HTML or SVG inline.
- Escape user data in SMS and email templates.

**How to check**

```bash
grep -rn "dangerouslySetInnerHTML" resources/js/     # must print nothing
grep -rn "{!!" resources/views/                      # review every result; none may print user data
```

A test submits `<script>alert(1)</script>` as a borrower name and asserts it renders escaped in the admin and employer views.

---

## 7. Add rate limiting

**What to do**

Define limiters in `AppServiceProvider` and apply them to routes:

| Limiter | Limit | Keyed by |
| --- | --- | --- |
| `login` | 5 per minute | phone or email + IP |
| `otp-send` | 3 per 10 minutes, counting SMS and email together | borrower account (phone number before sign-up) |
| `otp-verify` | 5 attempts per code | borrower account (phone number before sign-up) |
| `password-reset` | 3 per hour | phone or email |
| `application-submit` | 5 per hour | borrower ID |
| `uploads` | 20 per hour | user ID |
| `web` (general) | 120 per minute | user ID or IP |

- Add Nginx `limit_req` on login and OTP paths as a second layer.
- Return a plain message when limited ("Too many attempts. Try again in 10 minutes."), following `BRAND_UI.md` section 4.

**How to check**

Pest tests hit each limited route past its limit and assert `429`. Confirm OTP SMS stops sending after 3 requests.

---

## 8. Update your dependencies

**What to do**

- Commit `composer.lock` and `package-lock.json`.
- Production installs use `composer install --no-dev --optimize-autoloader` and `npm ci`.
- Run audits before every deploy and weekly:
  ```bash
  composer audit
  npm audit --omit=dev
  ```
- Any high or critical finding blocks the deploy until fixed or explicitly accepted by Innocent in writing.
- Keep Laravel, PHP and PostgreSQL on supported versions. Server security patches via `unattended-upgrades`.
- New packages only with Innocent's approval (`CLAUDE.md` section 2).

**How to check**

`composer audit` and `npm audit --omit=dev` both report no high or critical issues, and output is pasted in the deploy notes.

---

## 9. Sanitize your forms

**What to do**

- Every form uses a **Form Request** class with strict rules. No `$request->all()` into `create()` or `update()`; use `$request->validated()`.
- Models use explicit `$fillable`. Never `$guarded = []`.
- Field rules used across the app:

  | Field | Rule |
  | --- | --- |
  | NRC | `regex:/^\d{6}\/\d{2}\/\d$/` |
  | Zambian mobile | Normalised to `+2609XXXXXXXX` or `+2607XXXXXXXX`, then `regex:/^\+260[79]\d{8}$/` |
  | Money input | Digits with at most two decimals, converted to integer ngwee on the server, min and max checked |
  | Dates | `date_format:Y-m-d`, then checked against the allowed repayment window on the server |
  | Status, method, role | `Rule::enum(...)` |
  | Uploads | `file`, `mimes:pdf,jpg,jpeg,png`, `max:10240` (10 MB), images re-encoded, PDFs size-checked |
  | Free text | `string`, `max` length, trimmed |

- Never trust hidden fields or client-calculated values (amounts, fees, dates, employer IDs). Recalculate and re-check everything on the server.
- CSRF protection stays on for all web routes.
- Payment webhooks (Lenco) are the one route without CSRF, because they come from Lenco's servers. Each call is accepted only after its `X-Lenco-Signature` (HMAC SHA-512 of the raw body, keyed with the SHA-256 hash of the API token) matches in a constant-time comparison. Anything else gets `401` and is logged without its body. The webhook never trusts the amount or status it carries: it looks up the payout by reference and confirms the status with Lenco before writing ledger entries.

**How to check**

Tests post invalid NRCs, phone numbers, amounts above the limit, dates outside the window, a `.exe` renamed to `.pdf`, and an extra `status=approved` field, and assert each is rejected or ignored.

---

## 10. Check env variables

**What to do**

Production `.env` must have:

| Variable | Production value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://dynamik.co.zm` |
| `APP_KEY` | set, unique, never shared with staging |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_ENCRYPT` | `true` |
| `SESSION_LIFETIME` | `60` |
| `LOG_LEVEL` | `warning` |
| `DB_HOST` | `127.0.0.1` |
| `DB_USERNAME` | `dynamik_app` |

- Create `php artisan app:check-env` that fails if any value above is wrong or missing. The deploy script runs it and stops on failure.
- `.env` file permissions `600`, owned by the deploy user.
- Staging has its own `.env`, its own `APP_KEY`, its own database and test SMS credentials.

**How to check**

```bash
php artisan app:check-env
stat -c "%a %U" .env        # must print: 600 <deploy user>
```

---

## 11. Hash passwords

**What to do**

- Passwords are stored only through Laravel's `Hash` facade, with the `hashed` cast on the `password` attribute. Use `argon2id` (set in `config/hashing.php`).
- Rehash on login if the algorithm settings change (`Hash::needsRehash`).
- OTP codes, recovery codes and password reset tokens are stored hashed, never in plain text.
- Never log, email, SMS or display a password. Staff never set or see a borrower's password; borrowers reset their own.

**How to check**

```bash
psql -U dynamik_app -c "SELECT password FROM users LIMIT 3;"   # must show $argon2id$ hashes only
```

A test asserts OTP and recovery code columns never contain the raw code.

---

## 12. Turn off debug mode

**What to do**

- `APP_DEBUG=false` in production (checked by `app:check-env`).
- Debug tools are dev-only: Laravel Debugbar, Telescope and Ray must be in `require-dev` and never registered in production. `composer install --no-dev` keeps them off the server.
- Custom error pages (403, 404, 419, 429, 500, 503) in the brand style. They show a plain message and a reference ID, never a stack trace, SQL, file path or environment value.
- No `dd()`, `dump()`, `ray()` or `console.log` of data left in committed code.

**How to check**

```bash
curl -s https://staging.dynamik.co.zm/this-page-does-not-exist | grep -iE "stack|exception|vendor/|sql" # must print nothing
grep -rnE "\bdd\(|\bdump\(|\bray\(" app/ routes/       # must print nothing
grep -rn "console.log" resources/js/                   # must print nothing
```

---

## 13. Protect admin routes

**What to do**

- All staff routes sit under `/admin` in one route group with: `auth:staff`, `verified 2FA`, `active user`, and permission middleware per route.
- Employer routes under `/employer` with: `auth:employer`, `verified 2FA`, `active user`, `EmployerScope`.
- No admin or employer links on the public site. Admin and employer pages send `X-Robots-Tag: noindex, nofollow` and are blocked in `robots.txt`.
- Every admin action that changes data is logged in the activity log (who, what, before, after, IP).
- Staging (`staging.dynamik.co.zm`) is behind HTTP basic auth on top of the app login.
- Run a route audit: no route under `/admin` or `/employer` without its guard.

**How to check**

```bash
php artisan route:list --path=admin --columns=uri,middleware
php artisan route:list --path=employer --columns=uri,middleware
```

Every route must show its guard and 2FA middleware. A test loops over all `/admin` and `/employer` routes and asserts a guest is redirected or gets 401/403.

---

## 14. Check for exposed files

**What to do**

- Nginx `root` points to `/var/www/dynamik/current/public`. Nothing outside `public/` is reachable.
- Nginx denies hidden files and sensitive types:
  ```nginx
  location ~ /\.(?!well-known) { deny all; }
  location ~* \.(env|log|sql|bak|zip|tar|gz|sh|lock|md|yml|yaml|ini)$ { deny all; }
  autoindex off;
  ```
- KYC files and payslips live on the **private** disk (`storage/app/private`), never in `public/` and never linked by `storage:link`.
- No database dumps, backups, exports or test files are ever written inside `public/`.
- Source maps are not published in production builds (`build.sourcemap: false` in Vite).

**How to check**

Each of these must return `403` or `404`:

```bash
for p in .env .git/config composer.json composer.lock package.json artisan storage/logs/laravel.log \
         CLAUDE.md SYSTEM_DESIGN.md backup.sql phpinfo.php build/manifest.json.map; do
  echo "$p $(curl -s -o /dev/null -w '%{http_code}' https://staging.dynamik.co.zm/$p)"
done
```

A test requests a KYC document URL without a valid signature or as another user and asserts `403`.

---

## 15. Pre-review sign-off

Before each phase goes to the client, Claude runs every **How to check** above on staging and reports the results in a table:

| # | Item | Result | Evidence |
| --- | --- | --- | --- |
| 1 | Security headers | Pass / Fail | command output or test name |
| ... | ... | ... | ... |

Any **Fail** blocks the phase review until fixed. Claude never reports a pass it did not run.
