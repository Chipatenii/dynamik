#!/usr/bin/env bash
# One-time server setup for the Dynamik loan app (PHASES.md P1-01, SYSTEM_DESIGN.md section 9).
#
# Run on the Infratel VM as a sudo user, from the folder that holds this script:
#   sudo DATA_DISK=/dev/sdc bash setup.sh
#
# DATA_DISK is the empty 128 GB data disk. Find it with `lsblk` (the 128G disk with no
# mountpoint). The script refuses the OS disk and refuses any disk that already holds data.
#
# Safe to run again: every step checks what is already done.
set -euo pipefail

PROD_DOMAIN="dynamik.co.zm"
STAGING_DOMAIN="staging.dynamik.co.zm"
DEPLOY_USER="deploy"
DATA_MOUNT="/data"
PHP="8.3"
PG="16"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

log()  { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[33mWARNING: %s\033[0m\n' "$*"; }
die()  { printf '\033[31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

# ---------------------------------------------------------------------------
preflight() {
  [[ $EUID -eq 0 ]] || die "Run with sudo."
  . /etc/os-release
  [[ "${ID}" == "ubuntu" && "${VERSION_ID}" == "24.04" ]] || die "Ubuntu 24.04 is required (found ${PRETTY_NAME})."
  export DEBIAN_FRONTEND=noninteractive
}

# ---------------------------------------------------------------------------
# The 128 GB data disk holds the database, private uploads, logs and backups,
# so they can never fill the 30 GB OS disk. Azure's temporary disk (/mnt) is
# wiped on resize or restart and is never used.
mount_data_disk() {
  log "Data disk"
  if mountpoint -q "$DATA_MOUNT"; then
    echo "$DATA_MOUNT is already mounted."
    return
  fi
  [[ -n "${DATA_DISK:-}" ]] || { lsblk; die "Set DATA_DISK to the empty 128 GB disk shown above, e.g. DATA_DISK=/dev/sdc."; }
  [[ -b "$DATA_DISK" ]] || die "$DATA_DISK is not a block device."

  local root_src root_disk
  root_src="$(findmnt -no SOURCE /)"
  root_disk="/dev/$(lsblk -no PKNAME "$root_src" 2>/dev/null || true)"
  [[ "$DATA_DISK" != "$root_disk" && "$DATA_DISK" != "$root_src" ]] || die "$DATA_DISK is the OS disk."
  [[ -z "$(lsblk -no MOUNTPOINT "$DATA_DISK" | tr -d '[:space:]')" ]] || die "$DATA_DISK or one of its partitions is mounted. Check lsblk."
  [[ "$(lsblk -no TYPE "$DATA_DISK" | wc -l)" -eq 1 ]] || die "$DATA_DISK has partitions. Refusing to touch it."

  local fstype
  fstype="$(blkid -o value -s TYPE "$DATA_DISK" || true)"
  if [[ -z "$fstype" ]]; then
    echo "Formatting empty disk $DATA_DISK as ext4."
    mkfs.ext4 -q -L dynamik-data "$DATA_DISK"
  elif [[ "$(blkid -o value -s LABEL "$DATA_DISK" || true)" != "dynamik-data" ]]; then
    die "$DATA_DISK already has a $fstype filesystem that this script did not create. Refusing to format it."
  fi

  local uuid
  uuid="$(blkid -o value -s UUID "$DATA_DISK")"
  mkdir -p "$DATA_MOUNT"
  grep -q "UUID=$uuid" /etc/fstab || echo "UUID=$uuid $DATA_MOUNT ext4 defaults,nofail,noatime 0 2" >> /etc/fstab
  mount "$DATA_MOUNT"
  mountpoint -q "$DATA_MOUNT" || die "Mounting $DATA_MOUNT failed."
}

# ---------------------------------------------------------------------------
install_packages() {
  log "Packages"
  apt-get update -q
  apt-get install -yq ca-certificates curl gnupg

  # Vite 7 needs Node 20.19+ and Ubuntu 24.04 ships Node 18, so use NodeSource's signed repo.
  if [[ ! -f /etc/apt/sources.list.d/nodesource.list ]]; then
    install -d -m 0755 /etc/apt/keyrings
    curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor -o /etc/apt/keyrings/nodesource.gpg
    echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_22.x nodistro main" \
      > /etc/apt/sources.list.d/nodesource.list
    apt-get update -q
  fi

  apt-get install -yq \
    nginx \
    "postgresql-$PG" "postgresql-client-$PG" \
    "php$PHP-fpm" "php$PHP-cli" "php$PHP-pgsql" "php$PHP-mbstring" "php$PHP-xml" "php$PHP-curl" \
    "php$PHP-zip" "php$PHP-intl" "php$PHP-bcmath" "php$PHP-gd" "php$PHP-opcache" \
    gnupg nodejs supervisor ufw fail2ban unattended-upgrades certbot \
    git unzip acl rsync apache2-utils

  if ! command -v composer >/dev/null; then
    local expected actual
    expected="$(curl -fsSL https://composer.github.io/installer.sig)"
    curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
    actual="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
    [[ "$expected" == "$actual" ]] || die "Composer installer checksum mismatch."
    php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
  fi
}

# ---------------------------------------------------------------------------
# 4 GB RAM runs two sites plus asset builds, so add swap as a safety margin.
add_swap() {
  log "Swap"
  if swapon --show | grep -q /swapfile; then echo "Swap already on."; return; fi
  fallocate -l 2G /swapfile
  chmod 600 /swapfile
  mkswap /swapfile >/dev/null
  swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
}

# ---------------------------------------------------------------------------
create_deploy_user() {
  log "Deploy user"
  id "$DEPLOY_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos "" "$DEPLOY_USER"
  usermod -aG www-data "$DEPLOY_USER"

  local home="/home/$DEPLOY_USER"
  install -d -m 700 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "$home/.ssh"

  # Let the person running setup log in as deploy with the same SSH key.
  if [[ -n "${SUDO_USER:-}" && -s "/home/$SUDO_USER/.ssh/authorized_keys" && ! -s "$home/.ssh/authorized_keys" ]]; then
    install -m 600 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "/home/$SUDO_USER/.ssh/authorized_keys" "$home/.ssh/authorized_keys"
  fi

  # Read-only GitHub deploy key, so the server can pull the private repo.
  if [[ ! -f "$home/.ssh/github_deploy" ]]; then
    sudo -u "$DEPLOY_USER" ssh-keygen -q -t ed25519 -N "" -C "dynamik-server-deploy" -f "$home/.ssh/github_deploy"
  fi
  cat > "$home/.ssh/config" <<EOF
Host github.com
  IdentityFile ~/.ssh/github_deploy
  IdentitiesOnly yes
EOF
  chown "$DEPLOY_USER:$DEPLOY_USER" "$home/.ssh/config"; chmod 600 "$home/.ssh/config"
  sudo -u "$DEPLOY_USER" sh -c "ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2>/dev/null; sort -u -o ~/.ssh/known_hosts ~/.ssh/known_hosts"

  # Files the deploy user creates are readable by Nginx (group www-data) and by nobody else.
  grep -q '^umask 027' "$home/.profile" 2>/dev/null || echo 'umask 027' >> "$home/.profile"

  # The deploy script reloads PHP-FPM after switching releases. Nothing else.
  echo "$DEPLOY_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload php$PHP-fpm" > /etc/sudoers.d/dynamik-deploy
  chmod 440 /etc/sudoers.d/dynamik-deploy
  visudo -cf /etc/sudoers.d/dynamik-deploy >/dev/null

  install -d -m 755 /opt/dynamik
  install -m 755 "$SCRIPT_DIR/deploy.sh" /opt/dynamik/deploy.sh
  install -m 755 "$SCRIPT_DIR/checks.sh" /opt/dynamik/checks.sh
  install -m 755 "$SCRIPT_DIR/restore.sh" /opt/dynamik/restore.sh
}

# ---------------------------------------------------------------------------
# PostgreSQL 16 with its data on the data disk, localhost only, scram-sha-256.
setup_postgres() {
  log "PostgreSQL"
  local target="$DATA_MOUNT/postgresql/$PG/main"
  local conf="/etc/postgresql/$PG/main"

  if [[ ! -f "$target/PG_VERSION" ]]; then
    systemctl stop postgresql
    install -d -m 700 -o postgres -g postgres "$DATA_MOUNT/postgresql" "$DATA_MOUNT/postgresql/$PG" "$target"
    rsync -a "/var/lib/postgresql/$PG/main/" "$target/"
    sed -i "s|^data_directory = .*|data_directory = '$target'|" "$conf/postgresql.conf"
  fi

  cat > "$conf/conf.d/dynamik.conf" <<'EOF'
listen_addresses = 'localhost'
password_encryption = scram-sha-256
shared_buffers = 512MB
effective_cache_size = 2GB
work_mem = 8MB
maintenance_work_mem = 128MB
EOF
  grep -Eq '^[^#].*\btrust\b' "$conf/pg_hba.conf" && die "pg_hba.conf has a trust entry. Remove it and run again."
  systemctl restart postgresql
  grep -q "$target" <(sudo -u postgres psql -tAc 'SHOW data_directory') || die "PostgreSQL is not using $target."
}

# Creates one database with two users: <prefix>_migrate owns the schema and runs
# migrations; <prefix>_app is what the running app uses (SECURITY.md item 4).
create_database() {
  local db="$1" prefix="$2" shared="$3"
  local app_role="${prefix}_app" migrate_role="${prefix}_migrate"

  if [[ -f "$shared/.env" ]]; then
    echo "Database $db already set up (found $shared/.env)."
    return
  fi

  local app_pw migrate_pw
  app_pw="$(openssl rand -hex 24)"
  migrate_pw="$(openssl rand -hex 24)"

  sudo -u postgres psql -v ON_ERROR_STOP=1 -q <<EOF
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$migrate_role') THEN CREATE ROLE $migrate_role LOGIN; END IF;
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$app_role') THEN CREATE ROLE $app_role LOGIN; END IF;
END \$\$;
ALTER ROLE $migrate_role PASSWORD '$migrate_pw';
ALTER ROLE $app_role PASSWORD '$app_pw';
SELECT 'CREATE DATABASE $db OWNER $migrate_role' WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = '$db')\gexec
EOF

  sudo -u postgres psql -v ON_ERROR_STOP=1 -q -d "$db" <<EOF
REVOKE ALL ON DATABASE $db FROM PUBLIC;
GRANT CONNECT ON DATABASE $db TO $app_role;
ALTER SCHEMA public OWNER TO $migrate_role;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO $app_role;
ALTER DEFAULT PRIVILEGES FOR ROLE $migrate_role IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO $app_role;
ALTER DEFAULT PRIVILEGES FOR ROLE $migrate_role IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO $app_role;
EOF

  # Passwords go straight into files only the deploy user can read. They are never printed.
  DB_APP_PASSWORD="$app_pw"
  DB_MIGRATE_PASSWORD="$migrate_pw"
}

# ---------------------------------------------------------------------------
# /var/www/<site>/{releases,current} with shared/ (on the data disk) holding .env and storage.
create_site_dirs() {
  local site="$1"
  local base="/var/www/$site" shared="$DATA_MOUNT/apps/$site/shared"

  install -d -m 2750 -o "$DEPLOY_USER" -g www-data "$base" "$base/releases"
  install -d -m 2750 -o "$DEPLOY_USER" -g www-data "$DATA_MOUNT/apps" "$DATA_MOUNT/apps/$site" "$shared"
  for d in storage storage/app storage/app/private storage/app/public storage/framework \
           storage/framework/cache storage/framework/cache/data storage/framework/sessions \
           storage/framework/views storage/logs; do
    install -d -m 2770 -o "$DEPLOY_USER" -g www-data "$shared/$d"
  done
  [[ -L "$base/shared" ]] || ln -s "$shared" "$base/shared"
}

write_env() {
  local site="$1" app_env="$2" url="$3" db="$4" prefix="$5" log_level="$6"
  local shared="$DATA_MOUNT/apps/$site/shared"
  [[ -f "$shared/.env" ]] && return

  local nrc_key
  nrc_key="base64:$(openssl rand -base64 32)"

  umask 077
  cat > "$shared/.env" <<EOF
APP_NAME="Dynamik Credit Solutions"
APP_ENV=$app_env
APP_KEY=
APP_DEBUG=false
APP_URL=$url
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_MAINTENANCE_DRIVER=file

HASH_DRIVER=argon2id

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=$log_level

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=$db
DB_USERNAME=${prefix}_app
DB_PASSWORD=$DB_APP_PASSWORD

SESSION_DRIVER=database
SESSION_LIFETIME=60
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_PATH=/
SESSION_DOMAIN=null

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
CACHE_STORE=database

# Fill these in before the first deploy (RUNBOOK.md step 5).
# Limit the app to the no-reply mailbox before adding the secret (RUNBOOK.md).
MAIL_MAILER=microsoft-graph
MICROSOFT_GRAPH_TENANT_ID=
MICROSOFT_GRAPH_CLIENT_ID=
MICROSOFT_GRAPH_CLIENT_SECRET=
MAIL_FROM_ADDRESS=noreply@dynamik.co.zm
MAIL_FROM_NAME="\${APP_NAME}"

# unconfigured refuses to send. Set to excitesms and add the ExciteSMS API token to go live.
SMS_DRIVER=unconfigured
EXCITESMS_API_KEY=
# Empty leaves the sender name out until ExciteSMS approves DYNAMIK. Then remove this line.
SMS_SENDER_ID=

# Generated once for this environment. Never change it once borrowers exist.
NRC_HASH_KEY=$nrc_key

ALERT_EMAIL=

VITE_APP_NAME="\${APP_NAME}"
EOF

  cat > "$shared/.env.migrate" <<EOF
# Used only by deploy.sh to run migrations as the schema owner (SECURITY.md item 4).
MIGRATE_DB_USERNAME=${prefix}_migrate
MIGRATE_DB_PASSWORD=$DB_MIGRATE_PASSWORD
APP_DB_USERNAME=${prefix}_app
EOF
  umask 022
  if [[ "$app_env" == "staging" ]]; then
    # Discard emails until the Microsoft Graph settings are filled in, rather than fail or log
    # them (logs must never hold password links). RUNBOOK.md says how to switch.
    sed -i 's/^MAIL_MAILER=microsoft-graph$/MAIL_MAILER=array/' "$shared/.env"
  fi
  chown "$DEPLOY_USER:$DEPLOY_USER" "$shared/.env" "$shared/.env.migrate"
  chmod 600 "$shared/.env" "$shared/.env.migrate"
  unset DB_APP_PASSWORD DB_MIGRATE_PASSWORD
}

# ---------------------------------------------------------------------------
# Encrypted backups (SYSTEM_DESIGN.md section 9): a folder only the deploy user can open,
# and a separate, empty database for restore tests. Its user cannot reach the real database.
# Also adds the settings to a .env written before backups existed, switched off.
setup_backups() {
  local site="$1" prefix="$2"
  local env_file="$DATA_MOUNT/apps/$site/shared/.env" role="${prefix}_restore"

  log "Backups for $site"
  # Others may pass through /data/backups but not list it.
  install -d -m 711 -o root -g root "$DATA_MOUNT/backups"
  install -d -m 700 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "$DATA_MOUNT/backups/$site"
  install -d -m 755 /etc/dynamik

  if grep -q '^BACKUP_ENABLED=' "$env_file"; then echo "Already set up."; return; fi

  local restore_pw
  restore_pw="$(openssl rand -hex 24)"
  sudo -u postgres psql -v ON_ERROR_STOP=1 -q <<EOF
SELECT 'CREATE ROLE $role LOGIN' WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$role')\gexec
ALTER ROLE $role PASSWORD '$restore_pw';
SELECT 'CREATE DATABASE $role OWNER $role' WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = '$role')\gexec
REVOKE ALL ON DATABASE $role FROM PUBLIC;
EOF

  cat >> "$env_file" <<EOF

# Encrypted backups. Set BACKUP_ENABLED=true once both public keys are in place (RUNBOOK.md).
BACKUP_ENABLED=false
BACKUP_PATH=$DATA_MOUNT/backups/$site
BACKUP_DEVELOPER_LOCK_FILE=/etc/dynamik/backup-developer.asc
BACKUP_COMPANY_LOCK_FILE=/etc/dynamik/backup-company.asc
BACKUP_RESTORE_DATABASE=$role
BACKUP_RESTORE_USERNAME=$role
BACKUP_RESTORE_PASSWORD=$restore_pw
EOF
}

# ---------------------------------------------------------------------------
setup_php() {
  log "PHP-FPM"
  for sapi in fpm cli; do
    cat > "/etc/php/$PHP/$sapi/conf.d/99-dynamik.ini" <<'EOF'
expose_php = Off
upload_max_filesize = 10M
post_max_size = 12M
memory_limit = 256M
opcache.enable = 1
opcache.memory_consumption = 128
opcache.max_accelerated_files = 20000
; Releases switch by symlink and deploy.sh reloads PHP-FPM, so no file checks are needed.
opcache.validate_timestamps = 0
EOF
  done
  # The CLI must see code changes without a reload.
  sed -i 's/^opcache.validate_timestamps = 0/opcache.validate_timestamps = 1/' "/etc/php/$PHP/cli/conf.d/99-dynamik.ini"

  [[ -f "/etc/php/$PHP/fpm/pool.d/www.conf" ]] && mv "/etc/php/$PHP/fpm/pool.d/www.conf" "/etc/php/$PHP/fpm/pool.d/www.conf.disabled"

  # Pools run as the deploy user so .env can stay 600 (SECURITY.md item 10).
  write_pool dynamik dynamic 10
  write_pool dynamik-staging ondemand 4
  systemctl restart "php$PHP-fpm"
}

write_pool() {
  local name="$1" pm="$2" max="$3"
  cat > "/etc/php/$PHP/fpm/pool.d/$name.conf" <<EOF
[$name]
user = $DEPLOY_USER
group = www-data
listen = /run/php/$name.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = $pm
pm.max_children = $max
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
pm.process_idle_timeout = 30s
pm.max_requests = 500
EOF
}

# ---------------------------------------------------------------------------
setup_nginx() {
  log "Nginx"
  rm -f /etc/nginx/sites-enabled/default
  install -d -m 755 /var/www/letsencrypt
  cat > /etc/nginx/conf.d/dynamik-base.conf <<'EOF'
server_tokens off;
client_max_body_size 12m;
EOF

  if [[ ! -f /etc/nginx/dynamik-staging.htpasswd ]]; then
    local pw
    pw="$(openssl rand -base64 18 | tr -d '/+=')"
    htpasswd -bcB /etc/nginx/dynamik-staging.htpasswd dynamik "$pw" >/dev/null 2>&1
    chown root:www-data /etc/nginx/dynamik-staging.htpasswd; chmod 640 /etc/nginx/dynamik-staging.htpasswd
    umask 077
    printf 'Staging site login\nURL: https://%s\nUser: dynamik\nPassword: %s\n' "$STAGING_DOMAIN" "$pw" > /root/dynamik-staging-login.txt
    umask 022
  fi

  write_site dynamik "$PROD_DOMAIN" no
  write_site dynamik-staging "$STAGING_DOMAIN" yes
  nginx -t
  systemctl reload nginx
}

# Writes the HTTPS site once a certificate exists, otherwise HTTP only.
write_site() {
  local site="$1" domain="$2" staging="$3"
  local cert="/etc/letsencrypt/live/$domain/fullchain.pem"
  local auth="" acme
  acme="location ^~ /.well-known/acme-challenge/ { root /var/www/letsencrypt; auth_basic off; default_type text/plain; }"
  [[ "$staging" == "yes" ]] && auth=$'auth_basic "Dynamik staging";\n    auth_basic_user_file /etc/nginx/dynamik-staging.htpasswd;'

  local app_block
  app_block=$(cat <<EOF
    root /var/www/$site/current/public;
    index index.php;
    charset utf-8;
    autoindex off;
    $auth

    # SECURITY.md item 14: nothing hidden or sensitive is ever served.
    location ~ /\.(?!well-known) { deny all; }
    location ~* \.(env|log|sql|bak|zip|tar|gz|sh|lock|md|yml|yaml|ini|map)\$ { deny all; }

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/index\.php(/|\$) {
        fastcgi_pass unix:/run/php/$site.sock;
        fastcgi_split_path_info ^(.+\.php)(/.*)\$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_hide_header X-Powered-By;
        internal;
    }
    location ~ \.php\$ { return 404; }
EOF
)

  if [[ -f "$cert" ]]; then
    cat > "/etc/nginx/sites-available/$site" <<EOF
server {
    listen 80;
    server_name $domain;
    $acme
    location / { return 301 https://\$host\$request_uri; }
}

server {
    listen 443 ssl http2;
    server_name $domain;

    ssl_certificate     /etc/letsencrypt/live/$domain/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/$domain/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;

    $acme
$app_block
}
EOF
  else
    cat > "/etc/nginx/sites-available/$site" <<EOF
# HTTP only until the certificate is issued (run setup.sh again after DNS points here).
server {
    listen 80;
    server_name $domain;
    $acme
$app_block
}
EOF
  fi
  ln -sf "/etc/nginx/sites-available/$site" "/etc/nginx/sites-enabled/$site"
}

# Let's Encrypt by webroot, so it also works behind the staging password.
issue_certificates() {
  log "HTTPS certificates"
  local ip email="${CERT_EMAIL:-}"
  ip="$(curl -fsS4 https://ifconfig.me || true)"
  local issued=0
  for domain in "$PROD_DOMAIN" "$STAGING_DOMAIN"; do
    if [[ -f "/etc/letsencrypt/live/$domain/fullchain.pem" ]]; then echo "$domain: certificate exists."; continue; fi
    local resolved
    resolved="$(getent ahostsv4 "$domain" | awk 'NR==1{print $1}' || true)"
    if [[ -z "$ip" || "$resolved" != "$ip" ]]; then
      warn "$domain resolves to '${resolved:-nothing}', not this server ($ip). Point the A record here, then run setup.sh again."
      continue
    fi
    local who=(--register-unsafely-without-email)
    [[ -n "$email" ]] && who=(--email "$email")
    certbot certonly --webroot -w /var/www/letsencrypt -d "$domain" --agree-tos --non-interactive "${who[@]}"
    issued=1
  done

  install -d /etc/letsencrypt/renewal-hooks/deploy
  printf '#!/bin/sh\nsystemctl reload nginx\n' > /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
  chmod 755 /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh

  if [[ $issued -eq 1 ]]; then
    write_site dynamik "$PROD_DOMAIN" no
    write_site dynamik-staging "$STAGING_DOMAIN" yes
    nginx -t && systemctl reload nginx
  fi
}

# ---------------------------------------------------------------------------
# Production: two default workers and one high-priority worker for OTP codes.
# Staging: one worker for both queues, to save memory.
setup_supervisor() {
  log "Queue workers"
  write_worker dynamik-high    dynamik         high         1
  write_worker dynamik-default dynamik         default      2
  write_worker dynamik-staging dynamik-staging high,default 1
  supervisorctl reread >/dev/null
  supervisorctl update >/dev/null
}

write_worker() {
  local name="$1" site="$2" queues="$3" n="$4"
  cat > "/etc/supervisor/conf.d/$name.conf" <<EOF
[program:$name]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php /var/www/$site/current/artisan queue:work database --queue=$queues --sleep=3 --tries=3 --max-time=3600
user=$DEPLOY_USER
numprocs=$n
autostart=true
autorestart=true
startsecs=5
stopasgroup=true
killasgroup=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=$DATA_MOUNT/apps/$site/shared/storage/logs/worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
EOF
}

setup_cron() {
  log "Scheduler"
  cat > /etc/cron.d/dynamik <<EOF
# Laravel scheduler, every minute (SYSTEM_DESIGN.md section 7).
* * * * * $DEPLOY_USER [ -f /var/www/dynamik/current/artisan ] && cd /var/www/dynamik/current && php artisan schedule:run >> /dev/null 2>&1
* * * * * $DEPLOY_USER [ -f /var/www/dynamik-staging/current/artisan ] && cd /var/www/dynamik-staging/current && php artisan schedule:run >> /dev/null 2>&1
EOF
  chmod 644 /etc/cron.d/dynamik
}

# ---------------------------------------------------------------------------
setup_security() {
  log "Firewall, Fail2ban, updates"
  ufw default deny incoming >/dev/null
  ufw default allow outgoing >/dev/null
  ufw allow OpenSSH >/dev/null
  ufw allow 80/tcp >/dev/null
  ufw allow 443/tcp >/dev/null
  ufw --force enable >/dev/null

  cat > /etc/fail2ban/jail.d/sshd.local <<'EOF'
[sshd]
enabled = true
maxretry = 5
findtime = 10m
bantime = 1h
EOF
  systemctl enable --now fail2ban >/dev/null
  systemctl restart fail2ban

  cat > /etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF
}

# Key-only SSH, no root login. Only applied once the deploy user and the person
# running setup both have a key, so nobody gets locked out.
harden_ssh() {
  log "SSH"
  if [[ ! -s "/home/$DEPLOY_USER/.ssh/authorized_keys" ]]; then
    warn "No SSH key for $DEPLOY_USER yet, so password login stays on. Add your key (RUNBOOK.md step 1) and run setup.sh again."
    return
  fi
  if [[ -n "${SUDO_USER:-}" && ! -s "/home/$SUDO_USER/.ssh/authorized_keys" ]]; then
    warn "$SUDO_USER has no SSH key, so password login stays on to avoid locking you out."
    return
  fi
  # 00- so it wins over cloud-init's 50- file (sshd uses the first value it reads).
  cat > /etc/ssh/sshd_config.d/00-dynamik.conf <<'EOF'
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
PubkeyAuthentication yes
EOF
  sshd -t
  systemctl reload ssh
}

# ---------------------------------------------------------------------------
summary() {
  log "Done"
  cat <<EOF
Next steps (RUNBOOK.md):
  1. Add this read-only deploy key to GitHub (repo Settings, Deploy keys):
     $(cat "/home/$DEPLOY_USER/.ssh/github_deploy.pub")
  2. Fill in MICROSOFT_GRAPH_* and ALERT_EMAIL in:
     $DATA_MOUNT/apps/dynamik-staging/shared/.env
     $DATA_MOUNT/apps/dynamik/shared/.env
  3. Deploy staging:  sudo -iu $DEPLOY_USER /opt/dynamik/deploy.sh staging main
  Staging login for the browser is in /root/dynamik-staging-login.txt
EOF
}

main() {
  preflight
  mount_data_disk
  install_packages
  add_swap
  create_deploy_user
  setup_postgres

  create_site_dirs dynamik
  create_site_dirs dynamik-staging

  DB_APP_PASSWORD="" DB_MIGRATE_PASSWORD=""
  create_database dynamik dynamik "$DATA_MOUNT/apps/dynamik/shared"
  [[ -n "$DB_APP_PASSWORD" ]] && write_env dynamik production "https://$PROD_DOMAIN" dynamik dynamik warning
  create_database dynamik_staging dynamik_staging "$DATA_MOUNT/apps/dynamik-staging/shared"
  [[ -n "$DB_APP_PASSWORD" ]] && write_env dynamik-staging staging "https://$STAGING_DOMAIN" dynamik_staging dynamik_staging info

  # Production only: staging holds test data (SYSTEM_DESIGN.md section 9).
  setup_backups dynamik dynamik

  setup_php
  setup_nginx
  issue_certificates
  setup_supervisor
  setup_cron
  setup_security
  harden_ssh
  summary
}

main "$@"
