# Server runbook: Dynamik loan app

How to set up the Infratel VM and put the app live on staging, then later on production (`PHASES.md` P1-01, `SYSTEM_DESIGN.md` section 9).

| Item | Value |
| --- | --- |
| Server | Infratel VM `DYNAMIK`, Ubuntu 24.04, public IP `102.210.97.164` |
| Staging | `https://staging.dynamik.co.zm` (behind a browser password) |
| Production | `https://dynamik.co.zm` |
| Data disk | 128 GB, mounted at `/data` by `setup.sh` |
| Scripts | `setup.sh` (once), `deploy.sh` (every release), `checks.sh` (security checks), `restore.sh` (backups) |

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
scp setup.sh deploy.sh checks.sh restore.sh ADMIN@102.210.97.164:~/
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

Borrowers get a login code by SMS on each new device, so replace each `09XXXXXXXX` with a phone a tester holds, in the order above. SMS must be working on staging for these borrowers to log in on a new device, unless their account has a confirmed email address. Running it again only resets the password. It refuses to run in production.

### Sample advances for the staff reports

```bash
sudo -iu deploy bash -c 'cd /var/www/dynamik-staging/current && php artisan app:create-report-samples'
```

Run `app:create-test-accounts` first. This adds 3 fake employers, 12 fake borrowers and up to 20 fake advances over the last four months, so the staff reports have data. The samples cannot log in and are never sent an SMS or email. Running it again changes nothing. They stay until the staging database is rebuilt, because ledger rows are never deleted. It refuses to run in production.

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

Client secret expiry date: **25 December 2028** (as shown in Entra, created 26 December 2026). Replace the secret before then, or all app emails stop.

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

## Backups

Backups run on production only. Staging holds test data, so it is not backed up.

Every night at 02:30, and before every production deploy, the server saves an encrypted copy of the database, the private documents and the settings in `/data/backups/dynamik/<date and time in UTC>/`. Copies are kept for 14 days. Two private keys open them, and either one is enough: the **developer key** and the **Dynamik key**, held by the company. **If both are lost, nobody can open the backups.**

### Switch backups on

**1. Make the developer key, on the developer's own computer.** Choose a strong passphrase when asked.

```bash
gpg --quick-generate-key "Dynamik backups developer" default default never
gpg --armor --export "Dynamik backups developer" > backup-developer.asc
gpg --armor --export-secret-keys "Dynamik backups developer" > backup-developer-PRIVATE.asc
```

Keep `backup-developer-PRIVATE.asc` on two USB drives in two different places, and the passphrase in a password manager. Then delete that file from the computer.

**2. Make the Dynamik key, with someone from Dynamik present.** They type the passphrase themselves, so the developer never knows it.

```bash
export GNUPGHOME="$(mktemp -d)"
gpg --quick-generate-key "Dynamik backups company" default default never
gpg --armor --export "Dynamik backups company" > backup-company.asc
gpg --armor --export-secret-keys "Dynamik backups company" > backup-company-PRIVATE.asc
```

Copy `backup-company-PRIVATE.asc` to two USB drives. Dynamik keeps them in two safe places, such as the CEO's safe and the bank, and the written passphrase in a sealed envelope somewhere else. Check that both drives open, then remove the key from the computer:

```bash
gpgconf --kill all
rm -r "$GNUPGHOME" backup-company-PRIVATE.asc
unset GNUPGHOME
```

**Never copy a PRIVATE file to the server or send it by email or WhatsApp.** Then copy the two public keys and the new scripts to the server:

```bash
scp backup-developer.asc backup-company.asc setup.sh deploy.sh checks.sh restore.sh ADMIN@102.210.97.164:~/
```

**3. On the server**, run setup again. It skips what is done and adds the backup folder and the restore test database for production. It restarts PostgreSQL and PHP, so the site pauses for a few seconds.

```bash
sudo bash setup.sh
sudo install -m 644 backup-developer.asc backup-company.asc /etc/dynamik/
```

**4. Turn them on**, before the first production deploy:

```bash
sudo -u deploy sed -i 's/^BACKUP_ENABLED=.*/BACKUP_ENABLED=true/' /data/apps/dynamik/shared/.env
```

Alerts go to `ALERT_EMAIL`, so they need working email. Until then, `/health` is the only alarm. The first restore test is in "Going live on production".

### Keep a copy of the settings off the server

Do this after the first backup and whenever `.env` changes. The file is already encrypted. Keep it in two places, away from the private keys.

```bash
ssh deploy@102.210.97.164 'cat $(ls -d /data/backups/dynamik/2*/ | tail -1)settings.tar.gpg' > dynamik-settings.tar.gpg
```

### Test a restore every month

On your own computer. It opens the newest backup with your key, restores it into the separate test database, prints the number of rows, then deletes the copy. The site is not touched.

```bash
ssh deploy@102.210.97.164 'cat $(ls -d /data/backups/dynamik/2*/ | tail -1)database.dump.gpg' \
  | gpg --decrypt \
  | ssh deploy@102.210.97.164 '/opt/dynamik/restore.sh prod check'
```

### Restore for real

This replaces the site's database. List the backups, choose one, and use its folder name in place of `FOLDER`:

```bash
ssh deploy@102.210.97.164 'ls /data/backups/dynamik'

ssh deploy@102.210.97.164 'cat /data/backups/dynamik/FOLDER/database.dump.gpg' \
  | gpg --decrypt \
  | ssh deploy@102.210.97.164 '/opt/dynamik/restore.sh prod database --replace=dynamik'

ssh deploy@102.210.97.164 'cat /data/backups/dynamik/FOLDER/documents.tar.gpg' \
  | gpg --decrypt \
  | ssh deploy@102.210.97.164 '/opt/dynamik/restore.sh prod documents'
```

It backs up the current database first and leaves the site in maintenance mode. Follow the three steps it prints to open the site.

**On a new server**, run `setup.sh`, then put back `APP_KEY` and `NRC_HASH_KEY` from the settings copy before restoring. Without the original two keys the restored data cannot be read. To see them on your own computer:

```bash
gpg --decrypt dynamik-settings.tar.gpg | tar -xO .env | grep -E '^(APP_KEY|NRC_HASH_KEY)='
```

---

## Changing developer

The old and new developer do this together if they can. If the old developer is not available, Dynamik can still open every backup with the Dynamik key.

1. **Give the new developer access:** GitHub (`Chipatenii/dynamik`), their SSH key on the server for `ADMIN` and `deploy`, the Azure portal, the domain, ExciteSMS and the email service, and a staff account in the app. They read `CLAUDE.md`, `PHASES.md` and `SYSTEM_DESIGN.md` first.
2. **New developer key:** the new developer makes their own key (step 1 of "Switch backups on") and sends only `backup-developer.asc`. Private keys are never handed over.
3. **Swap it on the server.** The Dynamik key stays as it is.

   ```bash
   sudo install -m 644 backup-developer.asc /etc/dynamik/backup-developer.asc
   sudo -iu deploy bash -c 'cd /var/www/dynamik/current && php artisan app:backup --check-restore'
   ```

4. **Prove it:** the new developer runs "Test a restore every month" with their own key.
5. **Settings copy:** save a new copy off the server, because the old copy opens only with the old developer key or the Dynamik key.
6. **Alerts:** change `ALERT_EMAIL` in both `.env` files and redeploy.
7. **Remove the old developer:** their SSH key from `/home/ADMIN/.ssh/authorized_keys` and `/home/deploy/.ssh/authorized_keys`, their accounts in GitHub, Azure, the domain, ExciteSMS and email, and their staff account.
8. **Change the secrets they have seen:** the database, email and SMS passwords and the staging browser password. **Do not change `APP_KEY` or `NRC_HASH_KEY`:** saved data could no longer be read and duplicate NRC checks would stop working. Changing those is a separate, planned job.

The old key still opens backups made before the swap. The server deletes those after 14 days. Delete any copies kept elsewhere by hand.

---

## Going live on production (later)

The server is already set up for production. Before the first `deploy.sh prod`:

1. **Mail and alerts set** in `/data/apps/dynamik/shared/.env`: the Microsoft Graph mail settings, `ALERT_EMAIL` and `EMAIL_CODES_ENABLED=true`. The app must already be limited to the no-reply mailbox (above).
2. **SMS working:** the ExciteSMS adapter built, `SMS_DRIVER` set and the API key added. The production deploy runs `php artisan app:check-env` first and stops if anything is missing.
3. **Backups switched on** (see "Backups"), with both public keys on the server and Infratel's backup site details known. The deploy stops if backups are off.
4. **Uptime monitor** watching `https://dynamik.co.zm/health`.
5. **Ian's sign-off** on Phase 1.

Then deploy, close the site to visitors, and make a backup that is also restored and compared:

```bash
sudo -iu deploy /opt/dynamik/deploy.sh prod main
sudo -iu deploy bash -c 'cd /var/www/dynamik/current && php artisan down && php artisan app:backup --check-restore'
```

The last line must say `Backup finished`. **Before real borrowers register:**

1. Run "Test a restore every month" twice, once with the developer key and once with the Dynamik key. Someone from Dynamik types their own passphrase.
2. Save the settings copy in two places.
3. Open the site and run the checks:

```bash
sudo -iu deploy bash -c 'cd /var/www/dynamik/current && php artisan up'
sudo /opt/dynamik/checks.sh prod
```

If a restore fails, leave the site closed until it is fixed.
