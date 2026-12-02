#!/usr/bin/env bash
# VPS deploy (spec 20 §4): Ubuntu 24.04, Nginx + PHP-FPM 8.4, MySQL 8, Redis, Supervisor.
# Zero downtime: each deploy is built in releases/<id> from git and switched in atomically.
#
#   deploy/deploy.sh [git ref]          build and activate (default ref: main)
#   deploy/deploy.sh --rollback         return to the previous release
#
# Environment: REMINDWISE_ROOT (default /var/www/remindwise), REPO_URL (default: origin of the
# current release), PHP_BIN, KEEP_RELEASES (default 5), PHP_FPM_SERVICE (default php8.4-fpm).
set -euo pipefail

ROOT="${REMINDWISE_ROOT:-/var/www/remindwise}"
KEEP="${KEEP_RELEASES:-5}"
PHP="${PHP_BIN:-$(command -v php)}"
FPM="${PHP_FPM_SERVICE:-php8.4-fpm}"
CURRENT="$ROOT/current"
RELEASES="$ROOT/releases"
SHARED="$ROOT/shared"

log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }
artisan() { (cd "$1" && "$PHP" artisan "${@:2}"); }

restart_processes() {
  artisan "$CURRENT" horizon:terminate || true
  artisan "$CURRENT" reverb:restart || true
  if command -v systemctl >/dev/null; then sudo -n systemctl reload "$FPM" || log "reload $FPM manually to clear OPcache"; fi
}

switch_current() {
  ln -sfn "$1" "$ROOT/current.tmp"
  mv -Tf "$ROOT/current.tmp" "$CURRENT"
  log "current -> $1"
}

if [[ "${1:-}" == "--rollback" ]]; then
  active="$(readlink -f "$CURRENT")"
  previous="$(find "$RELEASES" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort | awk -v a="$(basename "$active")" '$0 < a' | tail -n1)"
  [[ -n "$previous" ]] || die "no earlier release"
  artisan "$RELEASES/$previous" optimize
  switch_current "$RELEASES/$previous"
  restart_processes
  log "rolled back to $previous"
  exit 0
fi

REF="${1:-main}"
REPO="${REPO_URL:-$(git -C "$CURRENT" remote get-url origin 2>/dev/null || true)}"
[[ -n "$REPO" ]] || die "set REPO_URL for the first deploy"
[[ -f "$SHARED/.env" ]] || die "$SHARED/.env is missing"

ID="$(date -u +%Y%m%d%H%M%S)"
TARGET="$RELEASES/$ID"
mkdir -p "$RELEASES" "$SHARED/storage"/{app/public,framework/cache/data,framework/sessions,framework/views,logs}

log "cloning $REF"
git clone --depth 1 --branch "$REF" "$REPO" "$TARGET"
ln -s "$SHARED/.env" "$TARGET/.env"
rm -rf "$TARGET/storage" && ln -s "$SHARED/storage" "$TARGET/storage"

log "building"
(cd "$TARGET" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction)
(cd "$TARGET" && npm ci --no-audit --no-fund && npm run build && rm -rf node_modules)

if [[ -L "$CURRENT" ]]; then
  artisan "$TARGET" migrate --force --isolated
else
  artisan "$TARGET" migrate --force # first deploy: no cache lock table yet
fi
artisan "$TARGET" remindwise:permissions-sync
artisan "$TARGET" remindwise:seed --mode=core --only-missing
artisan "$TARGET" optimize
artisan "$TARGET" storage:link --force

switch_current "$TARGET"
restart_processes

mapfile -t all < <(find "$RELEASES" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort)
for (( i = 0; i < ${#all[@]} - KEEP; i++ )); do rm -rf "${RELEASES:?}/${all[$i]}"; done
log "deployed $ID ($REF)"
