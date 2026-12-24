#!/usr/bin/env bash
# Deploys a release of the Dynamik loan app (SYSTEM_DESIGN.md section 9, "Deploying").
#
# Run as the deploy user:
#   /opt/dynamik/deploy.sh staging [branch-or-tag]    (default: main)
#   /opt/dynamik/deploy.sh prod    [branch-or-tag]
#
# Each release goes into its own folder. The live site only switches to it after
# every step has passed, so a failed deploy never takes the site down.
set -euo pipefail
umask 027

REPO_URL="git@github.com:Chipatenii/dynamik.git"
KEEP_RELEASES=5

die() { printf '\033[31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }
step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }

target="${1:-}"
ref="${2:-main}"
case "$target" in
  prod)    site="dynamik";         db="dynamik";         url="https://dynamik.co.zm" ;;
  staging) site="dynamik-staging"; db="dynamik_staging"; url="https://staging.dynamik.co.zm" ;;
  *) die "Usage: deploy.sh prod|staging [branch-or-tag]" ;;
esac

[[ "$(id -un)" == "deploy" ]] || die "Run as the deploy user: sudo -iu deploy /opt/dynamik/deploy.sh $target $ref"

base="/var/www/$site"
shared="$base/shared"
release="$base/releases/$(date -u +%Y%m%d%H%M%S)"

[[ -f "$shared/.env" ]] || die "$shared/.env is missing. Run setup.sh first."
[[ -f "$shared/.env.migrate" ]] || die "$shared/.env.migrate is missing. Run setup.sh first."
[[ "$(stat -c '%a' "$shared/.env")" == "600" ]] || die "$shared/.env must have permissions 600 (SECURITY.md item 10)."

# shellcheck source=/dev/null
source "$shared/.env.migrate"

cleanup_failed() {
  local status=$?
  if [[ $status -ne 0 && -d "$release" && "$(readlink -f "$base/current" 2>/dev/null)" != "$release" ]]; then
    rm -rf "$release"
    printf '\n\033[31mDeploy failed. The live site was not changed.\033[0m\n' >&2
  fi
}
trap cleanup_failed EXIT

step "Fetching $ref"
git clone --quiet --depth 1 --branch "$ref" "$REPO_URL" "$release"
commit="$(git -C "$release" rev-parse --short HEAD)"
rm -rf "$release/.git"

step "Linking shared .env and storage"
rm -rf "$release/storage"
ln -s "$shared/storage" "$release/storage"
ln -s "$shared/.env" "$release/.env"

cd "$release"

step "Installing PHP dependencies"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress

step "Building assets"
npm ci --no-audit --no-fund --loglevel=error
npm run build
rm -rf node_modules

if ! grep -q '^APP_KEY=base64:' "$shared/.env"; then
  step "Generating APP_KEY (first deploy only)"
  php artisan key:generate --force
fi

if [[ "$target" == "prod" ]]; then
  # Before migrations, so a wrong setting stops the deploy before the database changes.
  step "Checking production settings (SECURITY.md item 10)"
  php artisan app:check-env
fi

# The old release keeps running until the switch below, so a failed backup stops the deploy
# with the live site and its database untouched. The first deploy has nothing to back up yet.
first_deploy=no
[[ -L "$base/current" ]] || first_deploy=yes
if [[ "$first_deploy" == "no" ]]; then
  step "Backing up before the database changes"
  php artisan app:backup
fi

step "Running migrations as $MIGRATE_DB_USERNAME"
# Real environment variables win over .env, so only this command uses the schema owner.
DB_USERNAME="$MIGRATE_DB_USERNAME" DB_PASSWORD="$MIGRATE_DB_PASSWORD" php artisan migrate --force

step "Applying database permissions"
# The app user reads and writes app tables, but may only read and add ledger rows (SECURITY.md item 4).
PGPASSWORD="$MIGRATE_DB_PASSWORD" psql -h 127.0.0.1 -U "$MIGRATE_DB_USERNAME" -d "$db" -v ON_ERROR_STOP=1 -q <<SQL
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO $APP_DB_USERNAME;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO $APP_DB_USERNAME;
DO \$\$ BEGIN
  IF to_regclass('public.ledger_entries') IS NOT NULL THEN
    EXECUTE 'REVOKE UPDATE, DELETE, TRUNCATE ON public.ledger_entries FROM $APP_DB_USERNAME';
  END IF;
END \$\$;
SQL

step "Caching config, routes and views"
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

step "Switching to the new release"
ln -sfn "$release" "$base/current.new"
mv -Tf "$base/current.new" "$base/current"
sudo /usr/bin/systemctl reload php8.3-fpm
php artisan queue:restart

step "Removing old releases"
find "$base/releases" -mindepth 1 -maxdepth 1 -type d | sort | head -n -"$KEEP_RELEASES" | xargs -r rm -rf

if [[ "$first_deploy" == "yes" ]]; then
  step "Taking the first backup"
  php artisan app:backup || printf '\033[33mWARNING: the site is up but the first backup failed. Fix it before real borrowers register.\033[0m\n'
fi

step "Checking the site responds"
code="$(curl -s -o /dev/null -w '%{http_code}' "$url/health" || true)"
if [[ "$target" == "staging" && "$code" == "401" ]]; then
  echo "Staging is up (behind its password)."
elif [[ "$code" == "200" ]]; then
  echo "Health check passed."
else
  echo "Health check returned HTTP $code. Check $shared/storage/logs."
fi

printf '\n\033[32mDeployed %s (%s) to %s\033[0m\n' "$ref" "$commit" "$url"
