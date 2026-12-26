# Server runbook: Dynamik loan app

How to set up the Infratel VM and put the app live on staging, then later on production (`PHASES.md` P1-01, `SYSTEM_DESIGN.md` section 9).

| Item | Value |
| --- | --- |
| Server | Infratel VM `DYNAMIK`, Ubuntu 24.04, public IP `102.210.97.164` |
| Staging | `https://staging.dynamik.co.zm` (behind a browser password) |
| Production | `https://dynamik.co.zm` |
| Data disk | 128 GB, mounted at `/data` by `setup.sh` |
| Scripts | `setup.sh` (once), `deploy.sh` (every release), `checks.sh` (security checks) |

---

## Before you start

- DNS: `dynamik.co.zm` and `staging.dynamik.co.zm` both point to `102.210.97.164`. Check with `nslookup staging.dynamik.co.zm`.
- Azure portal, **Networking**: inbound ports 22, 80 and 443 are allowed. Limit 22 to your own IP if you can.
- Azure portal, **Connect**: note the admin username (called `ADMIN` below).

## 1. Log in with an SSH key

On your own computer, if you don't have a key yet:

```bash
ssh-keygen -t ed25519 -C "innocent@dynamik-server"
ssh-copy-id ADMIN@102.210.97.164
ssh ADMIN@102.210.97.164
```

`setup.sh` turns off password login only after it finds your key, so you can't be locked out.

## 2. Copy the scripts to the server

From the `deploy/` folder on your computer:

```bash
scp setup.sh deploy.sh checks.sh ADMIN@102.210.97.164:~/
```

## 3. Find the data disk

On the server:

```bash
lsblk
```

Pick the **128G disk with no mountpoint** (often `sdc`). Do not pick the small disk mounted at `/mnt`: that is Azure's temporary disk and is wiped on restart.

## 4. Run the setup (about 15 minutes)

```bash
sudo DATA_DISK=/dev/sdc CERT_EMAIL=growth@ostentomedia-agency.com bash setup.sh
```

Replace `/dev/sdc` with the disk from step 3. The script refuses the OS disk and any disk that already holds data. It is safe to run again; finished steps are skipped.

At the end it prints a **GitHub deploy key**. If a domain did not resolve to the server yet, it says so; run it again later to get that certificate.

## 5. Add the deploy key to GitHub

GitHub, repository `Chipatenii/dynamik`, **Settings, Deploy keys, Add deploy key**. Paste the key, name it `dynamik-server`, and leave **Allow write access unticked**.

## 6. Deploy staging

```bash
sudo -iu deploy /opt/dynamik/deploy.sh staging main
```

The first deploy takes a few minutes (it installs PHP and JavaScript packages and builds the site). It ends with `Deployed main (...) to https://staging.dynamik.co.zm`. If any step fails, the site is left as it was.

## 7. Create your staff account

```bash
sudo -iu deploy bash -c 'cd /var/www/dynamik-staging/current && php artisan app:create-staff growth@ostentomedia-agency.com "Innocent Manda" admin'
```

It prints a one-time link. Open it, set your password, then set up 2FA with an authenticator app. Staff roles are `admin`, `loan_officer`, `accounts` and `viewer`.

### Test accounts for the client review

```bash
sudo -iu deploy bash -c 'cd /var/www/dynamik-staging/current && php artisan app:create-test-accounts --borrower-phone=09XXXXXXXX --borrower-phone=09XXXXXXXX --borrower-phone=09XXXXXXXX --borrower-phone=09XXXXXXXX'
```

It asks for one password, twice, and gives it to every test account. Type the password from `deploy/TEST_ACCOUNTS.md`, the handout for the testers, which stays on your computer and is never committed. It makes five staff (admin, loan officer, accounts, viewer, and a CEO who approves employers), the HR and payroll users of "Test Employer Limited", and four borrowers waiting for the employer, waiting for Dynamik, active and rejected. It prints the list of logins, never the password. Staff and employer users set up 2FA at their first login.

Borrowers get a login code by SMS on each new device, so replace each `09XXXXXXXX` with a phone a tester holds, in the order above. SMS must be working on staging for borrowers to log in. Running it again only resets the password. It refuses to run in production.

## 8. Open staging in the browser

The browser password for staging is in a file only root can read:

```bash
sudo cat /root/dynamik-staging-login.txt
```

Share it with Ian for phase reviews. It is a second lock in front of the app, not the app login.

## 9. Run the security checks

```bash
sudo /opt/dynamik/checks.sh staging
```

Every line should say PASS. Keep the output for the `SECURITY.md` section 15 sign-off.

---

## Updating staging

Each time new work is merged:

```bash
sudo -iu deploy /opt/dynamik/deploy.sh staging main
```

To try a branch before merging, use its name instead of `main`.

## What staging cannot do yet

| Feature | Why | Fix |
| --- | --- | --- |
| OTP codes for borrower sign-up | SMS is set to `unconfigured` | Build the ExciteSMS adapter (P1-11) and add its API key to `.env` |
| Emails, and borrower email codes | Mail is set to `array`, so emails are discarded, and `EMAIL_CODES_ENABLED` is off | Limit the app to the no-reply mailbox (below). In `.env` set `MAIL_MAILER=microsoft-graph`, the three `MICROSOFT_GRAPH_*` settings and `MAIL_FROM_ADDRESS=noreply@dynamik.co.zm`, removing the old `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME` and `MAIL_PASSWORD` lines. Redeploy, check that a staff password email arrives, then set `EMAIL_CODES_ENABLED=true` and redeploy |

Staff login, the employer portal and the public site work.

## Limit the app to the no-reply mailbox

Do this once, before the Microsoft client secret goes on any server. Until it is done, the app's key can send as every Dynamik mailbox.

You need an admin login and the two IDs of `Dynamik web app` from **Entra > Enterprise applications** (not App registrations, where the Object ID is a different one).

```powershell
Install-Module ExchangeOnlineManagement -Scope CurrentUser
Connect-ExchangeOnline

Set-Mailbox noreply@dynamik.co.zm -CustomAttribute1 "dynamik-app"
New-ServicePrincipal -AppId <application id> -ObjectId <enterprise application object id> -DisplayName "Dynamik web app"
New-ManagementScope -Name "Dynamik app mailbox" -RecipientRestrictionFilter "CustomAttribute1 -eq 'dynamik-app'"
New-ManagementRoleAssignment -App <enterprise application object id> -Role "Application Mail.Send" -CustomResourceScope "Dynamik app mailbox"
```

If Exchange says the organisation must be customised first, run `Enable-OrganizationCustomization`, wait and try again.

Then **remove the Mail.Send permission in Entra** (App registrations > Dynamik web app > API permissions, revoke the admin consent and remove it). The two add up, so leaving it there cancels the limit.

Check it. The first must show `InScope` as True and the second False:

```powershell
Test-ServicePrincipalAuthorization -Identity "Dynamik web app" -Resource noreply@dynamik.co.zm | Format-Table
Test-ServicePrincipalAuthorization -Identity "Dynamik web app" -Resource info@dynamik.co.zm | Format-Table
```

This check does not see permissions left in Entra, so look there as well. Changes can take from 30 minutes to 2 hours to reach the app.

Client secret expiry date: not recorded yet. Replace the secret before it expires, or all app emails stop.

## Where things are

| What | Where |
| --- | --- |
| Live code (staging) | `/var/www/dynamik-staging/current` |
| Settings | `/data/apps/dynamik-staging/shared/.env` (edit with `sudo -u deploy nano ...`, then redeploy) |
| App logs | `/data/apps/dynamik-staging/shared/storage/logs/` |
| Queue workers | `sudo supervisorctl status` |
| Web server errors | `sudo tail -50 /var/log/nginx/error.log` |
| Database | PostgreSQL 16, data in `/data/postgresql/16/main`, localhost only |

Production uses the same paths with `dynamik` instead of `dynamik-staging`.

---

## Going live on production (later)

The server is already set up for production. Before the first `deploy.sh prod`:

1. **Mail and alerts set** in `/data/apps/dynamik/shared/.env`: the Microsoft Graph mail settings, `ALERT_EMAIL` and `EMAIL_CODES_ENABLED=true`. The app must already be limited to the no-reply mailbox (above).
2. **SMS working:** the ExciteSMS adapter built, `SMS_DRIVER` set and the API key added. The production deploy runs `php artisan app:check-env` first and stops if anything is missing.
3. **Nightly backups working:** the `BackupDatabase` job built, and Infratel's backup site details known.
4. **Uptime monitor** watching `https://dynamik.co.zm/health`.
5. **Ian's sign-off** on Phase 1.

Then:

```bash
sudo -iu deploy /opt/dynamik/deploy.sh prod main
sudo /opt/dynamik/checks.sh prod
```
