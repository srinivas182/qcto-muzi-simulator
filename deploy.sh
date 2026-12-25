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
  *) sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'; exit 1;;
esac
