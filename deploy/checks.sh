#!/usr/bin/env bash
# Runs the server-side checks from SECURITY.md items 1, 4, 10, 12 and 14 (the items in P1-01).
#
#   sudo /opt/dynamik/checks.sh staging
#   sudo /opt/dynamik/checks.sh prod
#
# Prints PASS or FAIL for each check. Paste the output into the SECURITY.md section 15 sign-off.
set -uo pipefail

target="${1:-}"
case "$target" in
  prod)    site="dynamik";         url="https://dynamik.co.zm" ;;
  staging) site="dynamik-staging"; url="https://staging.dynamik.co.zm" ;;
  *) echo "Usage: sudo checks.sh prod|staging"; exit 2 ;;
esac
[[ $EUID -eq 0 ]] || { echo "Run with sudo."; exit 2; }

base="/var/www/$site"
env_file="$base/shared/.env"
current="$base/current"
curl_auth=()
if [[ "$target" == "staging" ]]; then
  pw="$(awk -F': ' '/^Password/{print $2}' /root/dynamik-staging-login.txt)"
  curl_auth=(-u "dynamik:$pw")
fi

fails=0
pass() { printf '\033[32mPASS\033[0m  %s\n' "$*"; }
fail() { printf '\033[31mFAIL\033[0m  %s\n' "$*"; fails=$((fails + 1)); }
check() { local name="$1"; shift; if "$@" >/dev/null 2>&1; then pass "$name"; else fail "$name"; fi; }
env_value() { grep -E "^$1=" "$env_file" | head -1 | cut -d= -f2-; }

echo "Checks for $url"
echo

echo "Item 1: security headers"
headers="$(curl -sI "${curl_auth[@]}" "$url/")"
for h in strict-transport-security content-security-policy x-frame-options x-content-type-options \
         referrer-policy permissions-policy cross-origin-opener-policy; do
  check "header $h" grep -qi "^$h:" <<<"$headers"
done
check "Server header shows no version" grep -qiE '^server: nginx\s*$' <<<"$headers"
check "no X-Powered-By header" bash -c '! grep -qi "^x-powered-by:" <<<"$1"' _ "$headers"

echo
echo "Item 4: database"
check "PostgreSQL listens on localhost only" bash -c '! ss -tlnH "sport = :5432" | grep -vqE "127\.0\.0\.1:5432|\[::1\]:5432"'
check "port 5432 closed in UFW" bash -c '! ufw status | grep -q 5432'
check "no trust entries in pg_hba.conf" bash -c '! grep -Eq "^[^#].*\btrust\b" /etc/postgresql/16/main/pg_hba.conf'
db_user="$(env_value DB_USERNAME)"; db_name="$(env_value DB_DATABASE)"; db_pw="$(env_value DB_PASSWORD)"
if PGPASSWORD="$db_pw" psql -h 127.0.0.1 -U "$db_user" -d "$db_name" -tAc "SELECT to_regclass('public.ledger_entries')" 2>/dev/null | grep -q ledger_entries; then
  out="$(PGPASSWORD="$db_pw" psql -h 127.0.0.1 -U "$db_user" -d "$db_name" -c "UPDATE ledger_entries SET amount_ngwee = 0 WHERE false;" 2>&1)"
  check "app user cannot UPDATE ledger_entries" grep -q "permission denied" <<<"$out"
else
  fail "ledger_entries table not found (deploy first)"
fi

echo
echo "Item 4: backups"
if [[ "$target" == "prod" ]]; then
  backup_path="$(env_value BACKUP_PATH)"
  check "backups are switched on" test "$(env_value BACKUP_ENABLED)" = "true"
  check "backup folder is 700 and owned by deploy" test "$(stat -c '%a %U' "$backup_path" 2>/dev/null)" = "700 deploy"
  for holder in DEVELOPER COMPANY; do
    check "backup key on the server is the public half only (${holder,,})" bash -c 'grep -q "BEGIN PGP PUBLIC KEY BLOCK" "$1" && ! grep -q "PRIVATE KEY" "$1"' _ "$(env_value "BACKUP_${holder}_LOCK_FILE")"
  done
  check "the developer and company backup keys differ" bash -c '! cmp -s "$1" "$2"' _ "$(env_value BACKUP_DEVELOPER_LOCK_FILE)" "$(env_value BACKUP_COMPANY_LOCK_FILE)"
  check "no private key in the deploy user's keyring" bash -c '[ -z "$(sudo -iu deploy gpg --list-secret-keys 2>/dev/null)" ]'
  check "a finished backup from the last 26 hours" bash -c '[ -n "$(find "$1" -mindepth 2 -maxdepth 2 -name SHA256SUMS -not -path "*/.*" -mmin -1560 2>/dev/null)" ]' _ "$backup_path"
else
  # Staging holds test data only (SYSTEM_DESIGN.md section 9).
  echo "Not needed on staging."
fi

echo
echo "Item 10: environment"
check ".env is 600 and owned by deploy" test "$(stat -c '%a %U' "$env_file")" = "600 deploy"
check "APP_DEBUG is false" test "$(env_value APP_DEBUG)" = "false"
if [[ "$target" == "prod" ]]; then
  check "php artisan app:check-env" sudo -u deploy php "$current/artisan" app:check-env
fi
if [[ "$target" == "prod" ]]; then
  check "production APP_KEY differs from staging" bash -c \
    '[ "$(grep ^APP_KEY= /var/www/dynamik/shared/.env)" != "$(grep ^APP_KEY= /var/www/dynamik-staging/shared/.env)" ]'
fi

echo
echo "Item 12: debug mode"
body="$(curl -s "${curl_auth[@]}" "$url/this-page-does-not-exist")"
check "404 page shows no stack trace, SQL or paths" bash -c '! grep -qiE "stack|exception|vendor/|sql" <<<"$1"' _ "$body"
check "no dd(), dump() or ray() in app/ and routes/" bash -c "! grep -rnE '\bdd\(|\bdump\(|\bray\(' '$current/app' '$current/routes'"
check "no console.log in resources/js" bash -c "! grep -rn 'console.log' '$current/resources/js'"

echo
echo "Item 14: exposed files"
for p in .env .git/config composer.json composer.lock package.json artisan storage/logs/laravel.log \
         CLAUDE.md SYSTEM_DESIGN.md backup.sql phpinfo.php build/manifest.json.map; do
  code="$(curl -s -o /dev/null -w '%{http_code}' "${curl_auth[@]}" "$url/$p")"
  check "/$p returns $code" bash -c '[[ "$1" == 403 || "$1" == 404 ]]' _ "$code"
done
check "storage:link not used (no public/storage)" test ! -e "$current/public/storage"

echo
if [[ $fails -eq 0 ]]; then echo "All checks passed."; else echo "$fails check(s) failed."; fi
exit $(( fails > 0 ))
