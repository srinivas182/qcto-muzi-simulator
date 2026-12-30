#!/usr/bin/env bash
# SimuWork deploy tool (Sprint 7.2). Run on the server, from the repository folder.
#
#   ./deploy.sh install            first time: settings, secrets, database, programmes, (demo), start, check
#   ./deploy.sh update             pull the latest code, build, back up, migrate, restart, check; rolls back on failure
#   ./deploy.sh update --tag TAG   deploy an image that is already built (for example after a manual build)
#   ./deploy.sh rollback           go back to the previous release
#   ./deploy.sh backup             encrypted database + files backup (nightly by cron); off-site copy if set
#   ./deploy.sh restore FILE       put a database backup back (asks to confirm; --yes to skip)
#   ./deploy.sh monitor            containers, disk, backups, queue: emails ALERT_EMAIL about problems (cron, every 5 min)
#   ./deploy.sh cleanup            free disk: old release images, build cache, old pre-deploy dumps, long log files
#                                  (also after every update and every nightly backup)
#   ./deploy.sh status | logs [service] | artisan <command…> | check
#   ./deploy.sh drill [FILE]       SEC-7: restore the newest backup into a throwaway database and check it (live data untouched)
#   ./deploy.sh harden [--check]  SEC-6: firewall, SSH keys only, fail2ban, automatic security updates (--check: report only)
#
# Non-interactive install (CI or scripted): ./deploy.sh install --domain example.co.za --email you@example.co.za
#   [--demo] [--tls internal] [--tag TAG] [--yes]
set -euo pipefail
cd "$(dirname "$0")"

ENV_FILE=.env.production
STATE=.deploy
COMPOSE=(docker compose -f compose.prod.yml --env-file "$ENV_FILE")
mkdir -p "$STATE" backups

say()  { printf '\033[1;34m▸\033[0m %s\n' "$*"; }
ok()   { printf '\033[1;32m✓\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31m✗ %s\033[0m\n' "$*" >&2; exit 1; }
need() { command -v "$1" >/dev/null 2>&1 || fail "$1 is required: $2"; }
setenv() { # setenv KEY VALUE: replace or add a line in .env.production
  if grep -q "^$1=" "$ENV_FILE"; then sed -i "s#^$1=.*#$1=$(printf '%s' "$2" | sed 's/[#&]/\\&/g')#" "$ENV_FILE"; else echo "$1=$2" >> "$ENV_FILE"; fi
}
getenv() { grep -m1 "^$1=" "$ENV_FILE" | cut -d= -f2-; }
current_tag()  { cat "$STATE/current" 2>/dev/null || true; }
previous_tag() { cat "$STATE/previous" 2>/dev/null || true; }
compose_tag()  { SIMUWORK_IMAGE=simuwork SIMUWORK_TAG="$1" "${COMPOSE[@]}" "${@:2}"; }

healthy() { # healthy TAG: wait up to ~2 minutes for the app to answer its health check
  for _ in $(seq 1 40); do
    if compose_tag "$1" exec -T app curl -fsS http://127.0.0.1:9180/up >/dev/null 2>&1; then return 0; fi
    sleep 3
  done
  return 1
}

build() { # build TAG
  say "Building release $1 (a few minutes the first time)…"
  docker build --pull -t "simuwork:$1" --build-arg "APP_VERSION=$1" . >/dev/null
  # P2c: the code runner (no network, no secrets; see runner/Dockerfile).
  docker build --pull -t "simuwork-runner:$1" -f runner/Dockerfile . >/dev/null
  ok "Built simuwork:$1"
}

# OPS-1 (25 Dec 2026, disk alert at 85%: the build cache had reached 22.9 GB). Keeps the running release and the one
# before it (for rollback), a recent build cache (so the next build stays quick), the last 5 pre-deploy dumps and the
# nightly backups (7 days). Never touches the database, uploads, volumes or running containers.
cmd_cleanup() {
  local keep_cur keep_prev before after
  keep_cur="$(current_tag)"; keep_prev="$(previous_tag)"
  before="$(df -P / | awk 'NR==2 {print $4}')"
  for repo in simuwork simuwork-runner; do
    docker image ls "$repo" --format '{{.Tag}}' 2>/dev/null | while read -r t; do
      [ -n "$t" ] && [ "$t" != "$keep_cur" ] && [ "$t" != "$keep_prev" ] && [ "$t" != "<none>" ] && docker image rm "$repo:$t" >/dev/null 2>&1 || true
    done
  done
  docker image prune -f >/dev/null 2>&1 || true                       # dangling layers only
  docker builder prune -a -f --filter "until=72h" >/dev/null 2>&1 || true # build cache older than 3 days
  { ls -1t backups/*-before-*.sql.gz.enc 2>/dev/null || true; } | tail -n +6 | xargs -r rm -f
  for log in backups/monitor.log backups/backup.log; do
    if [ -f "$log" ] && [ "$(stat -c %s "$log")" -gt 5242880 ]; then tail -n 2000 "$log" > "$log.tmp" && mv "$log.tmp" "$log"; fi
  done
  after="$(df -P / | awk 'NR==2 {print $4}')"
  ok "Clean-up done: $(( (after - before) / 1024 )) MB freed; disk $(df -P / | awk 'NR==2 {print $5}') used."
}

artisan() { compose_tag "$(current_tag)" exec -T app php artisan "$@"; }

backup_db() { # backup_db LABEL: an encrypted dump before risky steps (full backups: Sprint 7.3)
  local file="backups/$(date +%Y%m%d-%H%M%S)-$1.sql.gz.enc"
  compose_tag "$(current_tag)" exec -T postgres pg_dump -U postgres -d "$(getenv DB_DATABASE)" --no-owner \
    | gzip | openssl enc -aes-256-cbc -pbkdf2 -salt -pass "pass:$(getenv BACKUP_PASSPHRASE)" > "$file"
  ok "Database backed up to $file"
}

cmd_backup() {
  [ -f "$ENV_FILE" ] || fail "Not installed yet"
  local stamp pass; stamp="$(date +%Y%m%d-%H%M%S)"; pass="$(getenv BACKUP_PASSPHRASE)"
  backup_db nightly
  compose_tag "$(current_tag)" exec -T app tar czf - -C /app/api/storage app \
    | openssl enc -aes-256-cbc -pbkdf2 -salt -pass "pass:$pass" > "backups/$stamp-files.tar.gz.enc"
  ok "Files backed up to backups/$stamp-files.tar.gz.enc"
  find backups -name '*.enc' -mtime +7 -delete
  cmd_cleanup || true
  # Off-site copy to any S3-compatible storage (set BACKUP_S3_BUCKET, _ENDPOINT, _KEY, _SECRET). Keep it in South Africa.
  local bucket; bucket="$(getenv BACKUP_S3_BUCKET || true)"
  if [ -n "$bucket" ]; then
    docker run --rm -v "$PWD/backups:/backups:ro" -e AWS_ACCESS_KEY_ID="$(getenv BACKUP_S3_KEY)" -e AWS_SECRET_ACCESS_KEY="$(getenv BACKUP_S3_SECRET)" \
      amazon/aws-cli s3 sync /backups "s3://$bucket/simuwork/" --endpoint-url "$(getenv BACKUP_S3_ENDPOINT)" --exclude '*' --include "$stamp-*" --include "*-nightly.sql.gz.enc" >/dev/null
    ok "Copied off-site to $bucket"
  fi
  date +%s > "$STATE/last-backup"
}

cmd_restore() {
  local file="${1:-}" yes="${2:-}"
  [ -f "$file" ] || fail "Backup file not found: $file"
  [[ "$file" == *.sql.gz.enc ]] || fail "Choose a database backup (*.sql.gz.enc)"
  if [ "$yes" != "--yes" ]; then
    read -rp "This REPLACES the current database with $file. Type RESTORE to continue: " a; [ "$a" = RESTORE ] || fail "Cancelled"
  fi
  local tag db user; tag="$(current_tag)"; db="$(getenv DB_DATABASE)"; user="$(getenv DB_USERNAME)"
  say "Stopping the app, worker and scheduler…"
  compose_tag "$tag" stop app worker scheduler >/dev/null
  compose_tag "$tag" exec -T postgres psql -v ON_ERROR_STOP=1 -U postgres -c "DROP DATABASE IF EXISTS \"$db\" WITH (FORCE)" -c "CREATE DATABASE \"$db\" OWNER \"$user\"" >/dev/null
  # Restored as the app's own role, so it owns the tables again and row-level security still applies.
  openssl enc -d -aes-256-cbc -pbkdf2 -pass "pass:$(getenv BACKUP_PASSPHRASE)" -in "$file" | gunzip \
    | compose_tag "$tag" exec -T postgres psql -q -v ON_ERROR_STOP=1 -U "$user" -d "$db" >/dev/null
  compose_tag "$tag" start app worker scheduler >/dev/null
  healthy "$tag" || fail "The app did not come back. Check: ./deploy.sh logs app"
  artisan migrate --force
  artisan ops:check
  ok "Restored $file."
}

cmd_monitor() {
  [ -f "$ENV_FILE" ] || exit 0
  local tag problems=(); tag="$(current_tag)"
  local running; running="$(compose_tag "$tag" ps --status running --services 2>/dev/null | tr '\n' ' ')"
  for s in app worker scheduler postgres redis; do
    [[ " $running " == *" $s "* ]] || problems+=("The $s service is not running.")
  done
  local used; used="$(df -P / | awk 'NR==2 {gsub("%","",$5); print $5}')"
  [ "$used" -ge 85 ] && problems+=("The server disk is ${used}% full.")
  if [ -f "$STATE/last-backup" ]; then
    local age=$(( ($(date +%s) - $(cat "$STATE/last-backup")) / 3600 ))
    [ "$age" -ge 26 ] && problems+=("The last backup is ${age} hours old.")
  elif [ -f "$STATE/installed" ] && [ $(( $(date +%s) - $(cat "$STATE/installed") )) -ge 93600 ]; then
    problems+=("No backup has been made since installing.")
  fi
  if [[ " $running " == *" app "* ]] && ! compose_tag "$tag" exec -T app curl -fsS http://127.0.0.1:9180/up >/dev/null 2>&1; then
    problems+=("The app is running but not answering its health check.")
  fi
  local args=(); for p in "${problems[@]}"; do args+=("--extra=$p"); done
  # A one-off container sends the email, so alerts still go out when the app itself is down.
  if compose_tag "$tag" run --rm --no-deps -T worker php artisan ops:monitor --quiet-ok "${args[@]}"; then return 0; fi
  [ ${#problems[@]} -gt 0 ] && printf '%s\n' "${problems[@]}" >&2
  return 1
}

cmd_install() {
  local domain="" email="" demo="" tls="acme" yes="" tag=""
  while [ $# -gt 0 ]; do case "$1" in
    --domain) domain="$2"; shift 2;; --email) email="$2"; shift 2;; --demo) demo=1; shift;;
    --tls) tls="$2"; shift 2;; --yes) yes=1; shift;; --tag) tag="$2"; shift 2;; *) fail "Unknown option $1";; esac; done
  need docker "install Docker Engine (https://docs.docker.com/engine/install/)"
  docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required"
  need openssl "apt install openssl"
  [ -f "$ENV_FILE" ] && [ -z "$yes" ] && fail "$ENV_FILE already exists: this server is installed. Use ./deploy.sh update."

  [ -n "$domain" ] || read -rp "Platform domain (HQ will be admin.<domain>), e.g. muzhi.co.za: " domain
  [ -n "$email" ] || read -rp "Email for HTTPS certificates and alerts: " email
  if [ -z "$demo" ] && [ -z "$yes" ]; then read -rp "Is this a demo server with sample data? [y/N] " a; [[ "$a" =~ ^[Yy] ]] && demo=1; fi
  [[ "$domain" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || fail "That doesn't look like a domain: $domain"

  say "Writing $ENV_FILE with new secrets…"
  cp deploy/env.production.example "$ENV_FILE"; chmod 600 "$ENV_FILE"
  setenv APP_KEY "base64:$(openssl rand -base64 32)"
  setenv APP_URL "https://admin.$domain"
  setenv PLATFORM_DOMAIN "$domain"
  setenv ACME_EMAIL "$email"
  setenv ALERT_EMAIL "$email"
  setenv MAIL_FROM_ADDRESS "no-reply@$domain"
  setenv TLS_MODE "$tls"
  setenv APP_ENV "$([ -n "$demo" ] && echo staging || echo production)"
  for k in DB_PASSWORD POSTGRES_ADMIN_PASSWORD REDIS_PASSWORD BACKUP_PASSPHRASE RUNNER_TOKEN; do setenv "$k" "$(openssl rand -hex 24)"; done
  # A demo server is on the internet: its demo accounts (HQ included) get a private password, never the one in the docs.
  [ -n "$demo" ] && setenv DEMO_PASSWORD "demo-$(openssl rand -hex 6)"

  if [ -n "$tag" ]; then
    docker image inspect "simuwork:$tag" >/dev/null 2>&1 || fail "Image simuwork:$tag not found"
    docker image inspect "simuwork-runner:$tag" >/dev/null 2>&1 || fail "Image simuwork-runner:$tag not found (docker build -f runner/Dockerfile -t simuwork-runner:$tag .)"
  else
    tag="$(git rev-parse --short HEAD 2>/dev/null || date +%s)"
    build "$tag"
  fi
  echo "$tag" > "$STATE/current"
  say "Starting the database and cache…"
  compose_tag "$tag" up -d --wait postgres redis
  say "Starting SimuWork…"
  compose_tag "$tag" up -d
  healthy "$tag" || { compose_tag "$tag" logs --tail=80 app; fail "The app did not become healthy."; }
  artisan migrate --force
  artisan programmes:import --publish
  [ -n "$demo" ] && artisan db:seed --class=DemoSeeder --force
  artisan config:cache >/dev/null; artisan route:cache >/dev/null; artisan event:cache >/dev/null
  compose_tag "$tag" restart worker scheduler >/dev/null
  artisan ops:check
  date +%s > "$STATE/installed"
  if command -v crontab >/dev/null 2>&1; then
    local dir; dir="$(pwd)"
    ( crontab -l 2>/dev/null | grep -v '# simuwork-deploy' || true
      echo "30 1 * * * cd $dir && ./deploy.sh backup >> $dir/backups/backup.log 2>&1 # simuwork-deploy"
      echo "*/5 * * * * cd $dir && ./deploy.sh monitor >> $dir/backups/monitor.log 2>&1 # simuwork-deploy" ) | crontab -
    ok "Nightly backups (01:30) and monitoring (every 5 minutes) are scheduled."
  fi

  ok "SimuWork is running."
  cat <<MSG

  HQ:        https://admin.$domain
  Providers: https://<provider>.$domain$([ -n "$demo" ] && echo "   (demo: https://ubuntu.$domain)")
$([ -n "$demo" ] && printf '  Demo password for every demo account: %s   (also DEMO_PASSWORD in %s; share it privately)\n' "$(getenv DEMO_PASSWORD)" "$ENV_FILE")

  DNS (at your domain host), both pointing to this server's IP address:
    A  admin.$domain
    A  *.$domain
  HTTPS certificates are issued automatically on the first visit to each name.

  IMPORTANT: copy APP_KEY and BACKUP_PASSPHRASE from $ENV_FILE to a safe place off this server.
  Without them, encrypted learner details, the saved AI key and backups cannot be read.

  Next: sign in at HQ → Settings → AI provider and save the Anthropic key.
MSG
}

cmd_update() {
  [ -f "$ENV_FILE" ] || fail "Not installed yet: run ./deploy.sh install"
  local tag=""
  [ "${1:-}" = "--tag" ] && tag="${2:-}"
  local from; from="$(current_tag)"
  if [ -z "$tag" ]; then
    say "Getting the latest code…"
    git pull --ff-only
    # 13 Dec 2026: this script itself may have changed in the pull. Run the new copy, so new update steps (moving
    # classes to the newest version, content waves) happen on this deploy, not the next one.
    if [ "${DEPLOY_REEXEC:-}" != 1 ] && [ -n "$from" ]; then
      local changed=0
      git diff --quiet "$from" HEAD -- deploy.sh 2>/dev/null || changed=$?
      if [ "$changed" = 1 ]; then say "deploy.sh changed: running the new copy…"; DEPLOY_REEXEC=1 exec "$0" update; fi
    fi
    tag="$(git rev-parse --short HEAD)"
    [ "$tag" = "$from" ] && { ok "Already on $tag. Nothing to do."; return; }
    # P2c: servers installed before the code runner get its token once (never printed, never in git).
    [ -n "$(getenv RUNNER_TOKEN || true)" ] || setenv RUNNER_TOKEN "$(openssl rand -hex 24)"
    # 20 Dec 2026: emails and texts carry the platform's name (Julo Code Simulators), not the old working name.
    for k in APP_NAME MAIL_FROM_NAME; do
      case "$(getenv "$k" || true)" in SimuWork|'"SimuWork"') setenv "$k" '"Julo Code Simulators"' ;; esac
    done
    build "$tag"
    # PUSH-1: the web push key pair, made once on this server and written straight into the env file (never shown).
    if [ -z "$(getenv VAPID_PUBLIC_KEY || true)" ]; then
      local vapid; vapid="$(compose_tag "$tag" run --rm --no-deps -T worker php artisan push:keys --plain 2>/dev/null | tail -1 || true)"
      if [ "$(echo "$vapid" | wc -w)" = 2 ]; then setenv VAPID_PUBLIC_KEY "${vapid%% *}"; setenv VAPID_PRIVATE_KEY "${vapid##* }"; ok "Notification keys made"; else say "Notification keys not made (see above); notifications stay off, the update itself is fine."; fi
    fi
  else
    docker image inspect "simuwork:$tag" >/dev/null 2>&1 || fail "Image simuwork:$tag not found"
  fi
  backup_db "before-$tag"
  echo "$from" > "$STATE/previous"; echo "$tag" > "$STATE/current"
  say "Switching to $tag…"
  compose_tag "$tag" up -d runner app worker scheduler
  if healthy "$tag" && artisan migrate --force && artisan config:cache >/dev/null && artisan route:cache >/dev/null && artisan ops:check >/dev/null; then
    compose_tag "$tag" restart worker scheduler >/dev/null
    # New content waves load on every update (Srini, 13 Dec 2026: no commands to run by hand). Loading is idempotent:
    # anything already there, or edited by HQ, is left as it is. On a curriculum version the jobs link through the
    # expert-confirmed crosswalk (C6c). Question banks stay drafts until an SME reviews them; nothing is marked reviewed.
    artisan content:wave1 || say "Content wave not loaded (see above); the update itself is fine."
    # Every class follows the newest published version of its programme, keeping its learners' records (13 Dec 2026).
    artisan cohorts:move-to-latest || say "Classes not moved to the newest version (see above); the update itself is fine."
    # PE-2a: every practical module of a published programme has its observation checklist, copied from the curriculum.
    # Only missing checklists are added; nothing existing is changed (no hand-run step needed).
    artisan practical:checklists --apply || say "Practical checklists not filled in (see above); the update itself is fine."
    # Story runs (Srini, 30 Dec 2026): on a test server with STORY_RUNS=true, the demo academy is reset to a fresh copy
    # after each update, so the live story run that follows plays on clean data. Only the demo academy is touched, and
    # only with a private DEMO_PASSWORD (never the public demo password on a server people can reach).
    if [ "$(getenv STORY_RUNS || true)" = true ]; then
      if [ -n "$(getenv DEMO_PASSWORD || true)" ]; then
        artisan demo:reset --force || say "Demo academy not reset (see above); the update itself is fine."
      else
        say "STORY_RUNS=true but DEMO_PASSWORD is not set: demo academy not reset. Add DEMO_PASSWORD (docs/deploy.md)."
      fi
    fi
    ok "Updated to $tag."
    cmd_cleanup || say "Clean-up skipped (see above); the update itself is fine."
  else
    printf '\033[1;31m✗ Release %s failed its checks. Rolling back to %s…\033[0m\n' "$tag" "$from" >&2
    cmd_rollback
    exit 1
  fi
}

cmd_rollback() {
  local to; to="$(previous_tag)"
  [ -n "$to" ] || fail "There is no previous release to go back to."
  local bad; bad="$(current_tag)"
  echo "$to" > "$STATE/current"; echo "$bad" > "$STATE/previous"
  # P2c: the runner goes back too, when that release had one.
  if docker image inspect "simuwork-runner:$to" >/dev/null 2>&1; then compose_tag "$to" up -d runner app worker scheduler; else compose_tag "$to" up -d app worker scheduler; fi
  healthy "$to" || fail "The previous release $to is not healthy either. Check: ./deploy.sh logs app"
  artisan config:cache >/dev/null || true
  ok "Back on $to."
  echo "  If the failed release changed the database, restore the dump taken just before it:"
  echo "  ls backups/ (the newest *-before-$bad.sql.gz.enc). Restore steps: docs/deploy.md."
}

# SEC-7: a restore drill. A backup only counts once it has been restored. This decrypts the newest database backup
# into a throwaway database container with no network, checks that the tables and rows are there, checks that the
# newest files backup decrypts and lists, then removes the throwaway container. The live database is never touched.
cmd_drill() {
  local file="${1:-}" files name tag db user pass tables rows live
  [ -n "$file" ] || file="$(ls -1t backups/*.sql.gz.enc 2>/dev/null | head -1 || true)"
  [ -f "$file" ] || fail "No database backup found. Run ./deploy.sh backup first."
  tag="$(current_tag)"; db="$(getenv DB_DATABASE)"; user="$(getenv DB_USERNAME)"; pass="$(getenv BACKUP_PASSPHRASE)"
  name="simuwork-drill-$(date +%s)"
  say "Restore drill with $file (in a throwaway database; the live one is not touched)…"
  docker run -d --rm --name "$name" --network none -e POSTGRES_PASSWORD=drill postgres:16 >/dev/null
  trap 'docker rm -f "$name" >/dev/null 2>&1 || true' RETURN EXIT
  for _ in $(seq 1 30); do docker exec "$name" pg_isready -U postgres >/dev/null 2>&1 && break; sleep 2; done
  docker exec "$name" psql -q -U postgres -c "CREATE ROLE \"$user\" LOGIN" -c "CREATE DATABASE \"$db\" OWNER \"$user\"" >/dev/null
  openssl enc -d -aes-256-cbc -pbkdf2 -pass "pass:$pass" -in "$file" | gunzip \
    | docker exec -i "$name" psql -q -v ON_ERROR_STOP=1 -U "$user" -d "$db" >/dev/null || fail "The backup did not restore. Keep the previous backups and check the passphrase."
  tables="$(docker exec "$name" psql -tA -U postgres -d "$db" -c "select count(*) from information_schema.tables where table_schema='public'")"
  rows="$(docker exec "$name" psql -tA -U postgres -d "$db" -c "select (select count(*) from tenants)||' academies, '||(select count(*) from users)||' people, '||(select count(*) from enrolments)||' enrolments, '||(select count(*) from audit_logs)||' audit entries'")"
  [ "${tables:-0}" -gt 50 ] || fail "The restored database has only ${tables:-0} tables."
  ok "Database restored: $tables tables; $rows"
  live="$(compose_tag "$tag" exec -T postgres psql -tA -U postgres -d "$db" -c "select (select count(*) from tenants)||' academies, '||(select count(*) from users)||' people'" 2>/dev/null || true)"
  [ -n "$live" ] && echo "  Live now: $live (the backup is from $(date -r "$file" '+%d %b %H:%M'))"
  files="$(ls -1t backups/*-files.tar.gz.enc 2>/dev/null | head -1 || true)"
  if [ -n "$files" ]; then
    local count; count="$(openssl enc -d -aes-256-cbc -pbkdf2 -pass "pass:$pass" -in "$files" | tar tzf - | wc -l)" || fail "The files backup $files did not decrypt."
    ok "Files backup $files decrypts: $count entries"
  else
    printf '\033[1;33m! No files backup found.\033[0m\n'
  fi
  date +%s > "$STATE/last-drill"
  ok "Drill passed. Next one in three months (./deploy.sh harden --check reminds you)."
}

# SEC-6 (Srini, 26 Dec 2026): harden the server itself. Shows what it will change and asks first; --check only reports.
# Never deletes anything. Keeps SSH open for the address you are connected from, so you cannot lock yourself out.
# Optional in .env.production: SSH_ALLOW_IPS (comma-separated; only these may use SSH and the CloudPanel admin).
# Not done on purpose: limiting ports 80/443 to Cloudflare. Academies' own domains and Let's Encrypt reach the server
# directly, so that would break their sites and certificates. Cloudflare's side is in docs/security/cloudflare.md.
cmd_harden() {
  local check=0 me allow sshd_changes=() plan=() warn=()
  [ "${1:-}" = "--check" ] && check=1
  [ "$(id -u)" = "0" ] || fail "Run as root (sudo ./deploy.sh harden)."
  me="$(printf '%s' "${SSH_CLIENT:-}" | awk '{print $1}')"
  allow="$(getenv SSH_ALLOW_IPS 2>/dev/null || true)"

  say "Checking the server…"
  # 1. Firewall: only web (80, 443) and SSH (from SSH_ALLOW_IPS, else anyone but rate-limited) come in.
  if command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active"; then ok "Firewall (ufw) is on"; else plan+=("Turn on the firewall: deny incoming except 80/443 and SSH"); fi
  # Docker's published ports go around ufw: only the app may publish, and only 80 and 443.
  local published; published="$(docker ps --format '{{.Names}} {{.Ports}}' 2>/dev/null | grep -oE '0\.0\.0\.0:[0-9]+' | cut -d: -f2 | sort -u | grep -vE '^(80|443)$' || true)"
  [ -z "$published" ] && ok "Containers publish only ports 80 and 443" || warn+=("Containers publish other ports to the internet: $(echo $published). Remove them from the compose file.")
  # 2. SSH: keys only, root by key only.
  if [ -s /root/.ssh/authorized_keys ]; then
    local cfg; cfg="$(sshd -T 2>/dev/null || true)"
    grep -qx 'passwordauthentication no' <<<"$cfg" && ok "SSH passwords are off (keys only)" || sshd_changes+=("PasswordAuthentication no")
    grep -qE '^permitrootlogin (prohibit-password|without-password|no)$' <<<"$cfg" && ok "Root signs in by key only" || sshd_changes+=("PermitRootLogin prohibit-password")
    grep -qE '^maxauthtries [1-4]$' <<<"$cfg" && ok "SSH allows few tries per connection" || sshd_changes+=("MaxAuthTries 4")
  else
    warn+=("No SSH key in /root/.ssh/authorized_keys: SSH passwords stay on. Add your key first, then run this again.")
  fi
  [ ${#sshd_changes[@]} -gt 0 ] && plan+=("SSH: ${sshd_changes[*]}")
  # 3. fail2ban for SSH; 4. automatic security updates.
  systemctl is-active --quiet fail2ban 2>/dev/null && ok "fail2ban is watching SSH" || plan+=("Install fail2ban (blocks SSH password guessing)")
  [ -f /etc/apt/apt.conf.d/20auto-upgrades ] && grep -q 'Unattended-Upgrade "1"' /etc/apt/apt.conf.d/20auto-upgrades && ok "Automatic security updates are on" || plan+=("Turn on automatic security updates (unattended-upgrades)")
  # 5. Secrets file readable by root only.
  [ "$(stat -c %a "$ENV_FILE" 2>/dev/null)" = "600" ] && ok "$ENV_FILE is readable by root only" || plan+=("chmod 600 $ENV_FILE")
  # 6. Things only you can do (reported every time).
  [ -n "$(getenv SECURITY_ALERT_EMAIL)" ] && ok "SECURITY_ALERT_EMAIL is set" || warn+=("Set SECURITY_ALERT_EMAIL in $ENV_FILE (attack alerts go there).")
  [ -n "$(getenv CLAMAV_HOST)" ] && ok "Virus scan of uploads is on" || warn+=("Virus scan of uploads is off: COMPOSE_PROFILES=antivirus and CLAMAV_HOST=clamav (needs ~1.5 GB free memory).")
  # SEC-7: a restore drill every three months.
  if [ -f "$STATE/last-drill" ] && [ $(( $(date +%s) - $(cat "$STATE/last-drill") )) -lt 7776000 ]; then ok "Restore drill done in the last three months"; else warn+=("No restore drill in the last three months: run ./deploy.sh drill."); fi
  [ -n "$allow" ] || warn+=("SSH_ALLOW_IPS is empty: SSH stays open to everyone (rate-limited, keys only) and so does the CloudPanel admin (8443).")

  for w in "${warn[@]}"; do printf '\033[1;33m! %s\033[0m\n' "$w"; done
  if [ ${#plan[@]} -eq 0 ]; then ok "Nothing to change."; return 0; fi
  echo; say "To change:"; for p in "${plan[@]}"; do echo "  - $p"; done
  [ $check = 1 ] && { echo "(--check: nothing changed)"; return 0; }
  read -r -p "Make these changes? [y/N] " yn; [ "$yn" = "y" ] || [ "$yn" = "Y" ] || { echo "Nothing changed."; return 0; }

  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq >/dev/null
  apt-get install -y -qq ufw fail2ban unattended-upgrades >/dev/null
  # Firewall. SSH stays open for the address you are on now, whatever else happens.
  ufw default deny incoming >/dev/null; ufw default allow outgoing >/dev/null
  ufw allow 80/tcp >/dev/null; ufw allow 443/tcp >/dev/null; ufw allow 443/udp >/dev/null
  if [ -n "$allow" ]; then
    for ip in ${allow//,/ } $me; do ufw allow from "$ip" to any port 22 proto tcp >/dev/null; ufw allow from "$ip" to any port 8443 proto tcp >/dev/null; done
  else
    ufw limit 22/tcp >/dev/null
    ufw status | grep -q '^8443' || ufw allow 8443/tcp >/dev/null # CloudPanel admin stays reachable; set SSH_ALLOW_IPS to close it
  fi
  ufw --force enable >/dev/null && ok "Firewall on"
  # SSH, checked before it is applied.
  if [ ${#sshd_changes[@]} -gt 0 ]; then
    { echo "# SEC-6 (deploy.sh harden)"; printf '%s\n' "${sshd_changes[@]}"; } > /etc/ssh/sshd_config.d/10-simuwork-harden.conf
    if sshd -t; then systemctl reload ssh 2>/dev/null || systemctl reload sshd; ok "SSH: ${sshd_changes[*]}"; else rm -f /etc/ssh/sshd_config.d/10-simuwork-harden.conf; warn+=("SSH settings not applied: sshd -t refused them."); fi
  fi
  printf '[sshd]\nenabled = true\nmaxretry = 5\nfindtime = 10m\nbantime = 1h\nignoreip = 127.0.0.1/8 ::1 %s %s\n' "${allow//,/ }" "$me" > /etc/fail2ban/jail.d/simuwork.local
  systemctl enable --now fail2ban >/dev/null 2>&1 && systemctl restart fail2ban && ok "fail2ban watching SSH"
  printf 'APT::Periodic::Update-Package-Lists "1";\nAPT::Periodic::Unattended-Upgrade "1";\n' > /etc/apt/apt.conf.d/20auto-upgrades && ok "Automatic security updates on"
  chmod 600 "$ENV_FILE" && ok "$ENV_FILE readable by root only"
  echo; ok "Done. Keep this SSH session open and check you can open a new one before closing it."
}

case "${1:-}" in
  install)  shift; cmd_install "$@";;
  update)   shift; cmd_update "$@";;
  backup)   cmd_backup;;
  cleanup)  cmd_cleanup;;
  restore)  shift; cmd_restore "$@";;
  monitor)  cmd_monitor;;
  rollback) cmd_rollback;;
  status)   compose_tag "$(current_tag)" ps; echo "Release: $(current_tag)   Previous: $(previous_tag)";;
  logs)     shift; compose_tag "$(current_tag)" logs --tail=200 -f "$@";;
  artisan)  shift; artisan "$@";;
  check)    artisan ops:check;;
  harden)   shift; cmd_harden "$@";;
  drill)    shift; cmd_drill "$@";;
  *) sed -n '2,15p' "$0" | sed 's/^# \{0,1\}//'; exit 1;;
esac
