#!/usr/bin/env bash
# Restores a Dynamik backup (SYSTEM_DESIGN.md section 9, RUNBOOK.md "Backups").
#
# Reads the OPENED backup file from standard input, so the private key stays on
# Innocent's own computer and no plain copy is saved there. Run as the deploy user:
#
#   restore.sh staging|prod check                          < database.dump
#       Restores into the separate restore database, prints what is in it, then empties
#       it. Changes nothing on the site. This is the monthly test.
#   restore.sh staging|prod database  --replace=<database> < database.dump
#       Replaces the site's database. Takes a backup first. Leaves the site in
#       maintenance mode until you have checked it.
#   restore.sh staging|prod documents                      < documents.tar
#       Puts back missing private documents. Never overwrites one that exists.
#
# Add --without-backup to "database" only when the current database is already lost.
set -euo pipefail
umask 077

die() { printf '\033[31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }
step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
usage() { die "Usage: restore.sh prod|staging check|database|documents [--replace=<database>] [--without-backup]"; }

target="${1:-}"; mode="${2:-}"
[[ $# -ge 2 ]] || usage
shift 2
case "$target" in
  prod)    site="dynamik" ;;
  staging) site="dynamik-staging" ;;
  *) usage ;;
esac
replace=""; without_backup=no
for option in "$@"; do
  case "$option" in
    --replace=*) replace="${option#--replace=}" ;;
    --without-backup) without_backup=yes ;;
    *) usage ;;
  esac
done

[[ "$(id -un)" == "deploy" ]] || die "Run as the deploy user."
[[ ! -t 0 ]] || die "Nothing to restore. Send the opened backup file to this script (RUNBOOK.md)."

shared="${SHARED:-/var/www/$site/shared}"
current="${CURRENT:-/var/www/$site/current}"
env_file="$shared/.env"
[[ -f "$env_file" ]] || die "$env_file is missing."
env_value() { sed -n "s/^$1=//p" "$env_file" | tail -1 | sed 's/^"\(.*\)"$/\1/'; }

db="$(env_value DB_DATABASE)"
host="$(env_value DB_HOST)"
backups="$(env_value BACKUP_PATH)"
[[ -n "$db" && -n "$host" ]] || die "DB_DATABASE and DB_HOST must be set in $env_file."

if [[ "$mode" == "documents" ]]; then
  step "Putting back missing documents"
  tar --extract --file=- --directory="$shared/storage/app/private" --skip-old-files --no-same-permissions
  echo "Done. Documents that were already there were left as they are."
  exit 0
fi
[[ "$mode" == "check" || "$mode" == "database" ]] || usage
[[ -d "$backups" && -w "$backups" ]] || die "BACKUP_PATH in $env_file must be a folder the deploy user can write to."

if [[ "$mode" == "database" && "$replace" != "$db" ]]; then
  die "This deletes everything now in the $db database. To go ahead, add --replace=$db"
fi

work="$(mktemp -d "$backups/.restore-XXXXXXXX")"
cleanup() { rm -rf "$work"; }
trap cleanup EXIT

step "Reading the backup"
cat > "$work/database.dump"
pg_restore --list "$work/database.dump" > "$work/list" 2>/dev/null || die "This is not a complete, opened database backup."
grep -q 'TABLE DATA public migrations ' "$work/list" || die "This backup does not hold the Dynamik database."
# Turning it all into SQL first proves the whole file is readable before anything changes.
pg_restore --no-owner --no-privileges --file="$work/restore.sql" "$work/database.dump" 2>/dev/null \
  || die "The backup file is damaged or cut short. Nothing was changed."
rm -f "$work/database.dump"

contents_sql="SELECT format('SELECT %L AS \"table\", count(*) AS \"rows\" FROM public.%I', tablename, tablename) FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"

if [[ "$mode" == "check" ]]; then
  restore_db="$(env_value BACKUP_RESTORE_DATABASE)"
  restore_user="$(env_value BACKUP_RESTORE_USERNAME)"
  [[ "$restore_db" == *_restore && "$restore_db" != "$db" ]] || die "BACKUP_RESTORE_DATABASE must be a separate database whose name ends in _restore."
  restore_pw="$(env_value BACKUP_RESTORE_PASSWORD)"
  sql() { PGPASSWORD="$restore_pw" psql -X -q -v ON_ERROR_STOP=1 -h "$host" -U "$restore_user" -d "$restore_db" "$@"; }
  empty() { sql -c 'SET client_min_messages = warning' -c 'DROP SCHEMA IF EXISTS public CASCADE' -c 'CREATE SCHEMA public'; }
  # The copy holds borrower data, so it goes whatever happens.
  trap 'empty || true; cleanup' EXIT

  step "Restoring into $restore_db"
  empty
  sql -1 -f "$work/restore.sql" > /dev/null
  step "Rows in the backup"
  sql -At -F ' ' -c "$contents_sql" | sed 's/$/;/' > "$work/count.sql"
  sql -At -F '  ' -f "$work/count.sql"
  step "Ledger totals in ngwee"
  sql -At -F '  ' -c "SELECT entry_type, count(*), sum(amount_ngwee) FROM public.ledger_entries GROUP BY entry_type ORDER BY entry_type"
  printf '\n\033[32mThe backup opens and restores. The test copy is being deleted.\033[0m\n'
  exit 0
fi

# --- database: replaces the real one ---------------------------------------
[[ -f "$shared/.env.migrate" ]] || die "$shared/.env.migrate is missing."
# shellcheck source=/dev/null
source "$shared/.env.migrate"
[[ -n "${MIGRATE_DB_USERNAME:-}" && -n "${APP_DB_USERNAME:-}" ]] || die "$shared/.env.migrate is not complete."

if [[ "$without_backup" == "no" ]]; then
  [[ "$(env_value BACKUP_ENABLED)" == "true" ]] || die "Backups are switched off, so the current database cannot be saved first. Turn them on, or add --without-backup."
fi

step "Putting the site in maintenance mode"
php "$current/artisan" down

if [[ "$without_backup" == "no" ]]; then
  step "Backing up the current database first"
  php "$current/artisan" app:backup || die "The backup failed, so nothing was replaced. The site is still in maintenance mode: php $current/artisan up"
fi

step "Replacing $db"
cat > "$work/before.sql" <<SQL
DROP SCHEMA IF EXISTS public CASCADE;
CREATE SCHEMA public;
SQL
# The same permissions as setup.sh and deploy.sh (SECURITY.md item 4).
cat > "$work/after.sql" <<SQL
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO $APP_DB_USERNAME;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO $APP_DB_USERNAME;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO $APP_DB_USERNAME;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO $APP_DB_USERNAME;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO $APP_DB_USERNAME;
REVOKE UPDATE, DELETE, TRUNCATE ON public.ledger_entries FROM $APP_DB_USERNAME;
SQL
# One transaction: if any line fails, the database is exactly as it was.
PGOPTIONS='-c client_min_messages=warning' PGPASSWORD="$MIGRATE_DB_PASSWORD" \
  psql -X -q -1 -v ON_ERROR_STOP=1 -h "$host" -U "$MIGRATE_DB_USERNAME" -d "$db" \
  -f "$work/before.sql" -f "$work/restore.sql" -f "$work/after.sql" > /dev/null \
  || die "The restore failed and the database was left as it was. The site is still in maintenance mode: php $current/artisan up"

waiting="$(PGPASSWORD="$MIGRATE_DB_PASSWORD" psql -X -At -h "$host" -U "$MIGRATE_DB_USERNAME" -d "$db" -c 'SELECT count(*) FROM public.jobs')"

printf '\n\033[32mRestored %s.\033[0m\n' "$db"
cat <<EOF
The site is still in maintenance mode. Before opening it:
  1. $waiting job(s) from the time of the backup are waiting and will run when the site opens.
     Some may send an SMS or email again.
  2. If the site is newer than the backup, run deploy.sh to apply the missing migrations.
  3. Open the site:  php $current/artisan up
EOF
