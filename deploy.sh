#!/usr/bin/env bash
# SimuWork deploy tool (Sprint 7.2). Run on the server, from the repository folder.
#
#   ./deploy.sh install            first time: settings, secrets, database, programmes, (demo), start, check
#   ./deploy.sh update             pull the latest code, build, back up, migrate, restart, check; rolls back on failure
#   ./deploy.sh update --tag TAG   deploy an image that is already built (for example after a manual build)
#   ./deploy.sh rollback           go back to the previous release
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
  ok "Built simuwork:$1"
}

artisan() { compose_tag "$(current_tag)" exec -T app php artisan "$@"; }

backup_db() { # backup_db LABEL: an encrypted dump before risky steps (full backups: Sprint 7.3)
  local file="backups/$(date +%Y%m%d-%H%M%S)-$1.sql.gz.enc"
  compose_tag "$(current_tag)" exec -T postgres pg_dump -U postgres -d "$(getenv DB_DATABASE)" --no-owner \
    | gzip | openssl enc -aes-256-cbc -pbkdf2 -salt -pass "pass:$(getenv BACKUP_PASSPHRASE)" > "$file"
  ok "Database backed up to $file"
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
  for k in DB_PASSWORD POSTGRES_ADMIN_PASSWORD REDIS_PASSWORD BACKUP_PASSPHRASE; do setenv "$k" "$(openssl rand -hex 24)"; done

  if [ -n "$tag" ]; then
    docker image inspect "simuwork:$tag" >/dev/null 2>&1 || fail "Image simuwork:$tag not found"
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

  ok "SimuWork is running."
  cat <<MSG

  HQ:        https://admin.$domain
  Providers: https://<provider>.$domain$([ -n "$demo" ] && echo "   (demo: https://ubuntu.$domain, password demo-password-2026)")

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
    tag="$(git rev-parse --short HEAD)"
    [ "$tag" = "$from" ] && { ok "Already on $tag. Nothing to do."; return; }
    build "$tag"
  else
    docker image inspect "simuwork:$tag" >/dev/null 2>&1 || fail "Image simuwork:$tag not found"
  fi
  backup_db "before-$tag"
  echo "$from" > "$STATE/previous"; echo "$tag" > "$STATE/current"
  say "Switching to $tag…"
  compose_tag "$tag" up -d app worker scheduler
  if healthy "$tag" && artisan migrate --force && artisan config:cache >/dev/null && artisan route:cache >/dev/null && artisan ops:check >/dev/null; then
    compose_tag "$tag" restart worker scheduler >/dev/null
    ok "Updated to $tag."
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
  compose_tag "$to" up -d app worker scheduler
  healthy "$to" || fail "The previous release $to is not healthy either. Check: ./deploy.sh logs app"
  artisan config:cache >/dev/null || true
  ok "Back on $to."
  echo "  If the failed release changed the database, restore the dump taken just before it:"
  echo "  ls backups/ (the newest *-before-$bad.sql.gz.enc). Restore steps: docs/deploy.md."
}

case "${1:-}" in
  install)  shift; cmd_install "$@";;
  update)   shift; cmd_update "$@";;
  rollback) cmd_rollback;;
  status)   compose_tag "$(current_tag)" ps; echo "Release: $(current_tag)   Previous: $(previous_tag)";;
  logs)     shift; compose_tag "$(current_tag)" logs --tail=200 -f "$@";;
  artisan)  shift; artisan "$@";;
  check)    artisan ops:check;;
  *) sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'; exit 1;;
esac
