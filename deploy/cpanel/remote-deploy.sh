#!/usr/bin/env bash
# Activates a release on a cPanel (or any shell) host with zero downtime (spec 24 §4).
#
#   remote-deploy.sh <release.tar.gz>        extract, verify (<tarball>.sha256 when present), activate
#   remote-deploy.sh --dir <path>            activate an already-extracted directory (cPanel Git deploys)
#   remote-deploy.sh --rollback              point `current` back to the previous release
#
# Layout under $REMINDWISE_ROOT (default ~/remindwise):
#   releases/<id>/   shared/.env   shared/storage/   current -> releases/<id>
# Environment: PHP_BIN (php CLI), REMINDWISE_ROOT, KEEP_RELEASES (default 5), RELEASE_ID.
set -euo pipefail

ROOT="${REMINDWISE_ROOT:-$HOME/remindwise}"
KEEP="${KEEP_RELEASES:-5}"
PHP="${PHP_BIN:-$(command -v ea-php84 || command -v ea-php83 || command -v php || echo /usr/local/bin/php)}"
RELEASES="$ROOT/releases"
SHARED="$ROOT/shared"
CURRENT="$ROOT/current"

log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }
artisan() { (cd "$1" && "$PHP" artisan "${@:2}"); }

env_value() { # env_value KEY — read a bootstrap value from the shared .env
  { grep -E "^$1=" "$SHARED/.env" 2>/dev/null || true; } | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

reset_opcache() {
  local url token
  url="$(env_value APP_URL)"
  token="$(env_value DEPLOY_HOOK_TOKEN)"
  if [[ -z "$url" || -z "$token" ]] || ! command -v curl >/dev/null; then
    log "OPcache reset skipped (APP_URL or DEPLOY_HOOK_TOKEN not set)"
    return 0
  fi
  if curl -fsS -m 15 -X POST -H "Authorization: Bearer $token" "$url/_ops/opcache-reset" >/dev/null; then
    log "OPcache reset"
  else
    log "OPcache reset skipped (endpoint unreachable)"
  fi
}

switch_current() { # atomic: new symlink renamed over the old one
  ln -sfn "$1" "$ROOT/current.tmp"
  mv -Tf "$ROOT/current.tmp" "$CURRENT"
  log "current -> $1"
}

prepare_shared() {
  mkdir -p "$RELEASES" "$SHARED"
  [[ -f "$SHARED/.env" ]] || die "$SHARED/.env is missing; create it from deploy/cpanel/.env.example"
  for dir in app/public framework/cache/data framework/sessions framework/views logs; do
    mkdir -p "$SHARED/storage/$dir"
  done
  chmod -R ug+rwX "$SHARED/storage"
}

link_shared() { # link_shared <release dir>
  rm -rf "$1/storage" "$1/.env"
  ln -s "$SHARED/storage" "$1/storage"
  ln -s "$SHARED/.env" "$1/.env"
  mkdir -p "$1/bootstrap/cache" && chmod -R ug+rwX "$1/bootstrap/cache"
}

fix_permissions() { # fix_permissions <release dir> — 755 dirs / 644 files: suexec/suPHP hosts reject group-writable code
  find "$1" -type d -exec chmod 755 {} +
  find "$1" -type f -exec chmod 644 {} +
  chmod 755 "$1/artisan" "$1"/deploy/*/*.sh 2>/dev/null || true
}

activate() { # activate <release dir>
  local release="$1" down=0
  fix_permissions "$release"
  link_shared "$release"

  # --pending=<code> exits with <code> when migrations are waiting.
  if ! artisan "$release" migrate:status --pending=3 --no-ansi >/dev/null 2>&1; then
    if [[ -L "$CURRENT" ]]; then
      artisan "$CURRENT" down --render="errors::503" --retry=15 || true
    fi
    down=1
  fi

  # --isolated needs the cache lock table, which a fresh database does not have yet.
  if [[ -L "$CURRENT" ]]; then
    artisan "$release" migrate --force --isolated
  else
    artisan "$release" migrate --force
  fi
  artisan "$release" remindwise:permissions-sync
  artisan "$release" remindwise:seed --mode=core --only-missing
  artisan "$release" optimize
  artisan "$release" storage:link --force || log "storage:link failed; files are served through the application"

  switch_current "$release"
  reset_opcache
  artisan "$CURRENT" queue:restart
  if [[ $down -eq 1 ]]; then
    artisan "$CURRENT" up
  fi
}

prune() {
  local keep_from active
  active="$(readlink -f "$CURRENT" 2>/dev/null || true)"
  # no process substitution: cron jobs on some shared hosts have no /dev/fd
  local listing
  listing="$(find "$RELEASES" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort)"
  local -a all=()
  [[ -n "$listing" ]] && mapfile -t all <<< "$listing"
  keep_from=$(( ${#all[@]} - KEEP ))
  for (( i = 0; i < keep_from; i++ )); do
    [[ "$RELEASES/${all[$i]}" == "$active" ]] && continue
    rm -rf "${RELEASES:?}/${all[$i]}"
    log "pruned ${all[$i]}"
  done
}

rollback() {
  local active previous
  active="$(readlink -f "$CURRENT" 2>/dev/null || true)"
  [[ -n "$active" ]] || die "no current release"
  previous="$(find "$RELEASES" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort | awk -v a="$(basename "$active")" '$0 < a' | tail -n1)"
  [[ -n "$previous" ]] || die "no earlier release to roll back to"

  link_shared "$RELEASES/$previous"
  artisan "$RELEASES/$previous" optimize
  switch_current "$RELEASES/$previous"
  reset_opcache
  artisan "$CURRENT" queue:restart
  artisan "$CURRENT" up || true
  log "rolled back to $previous"
}

main() {
  case "${1:-}" in
    --rollback) rollback ;;
    --dir)
      [[ -d "${2:-}" ]] || die "--dir needs an extracted release directory"
      prepare_shared
      local id="${RELEASE_ID:-$(date -u +%Y%m%d%H%M%S)}" target
      target="$RELEASES/$id"
      if [[ "$(readlink -f "$2")" != "$(readlink -f "$target")" ]]; then
        rm -rf "$target" && cp -a "$2" "$target"
      fi
      activate "$target"
      prune || log "pruning old releases failed (the new release is live)"
      ;;
    "" | -h | --help) sed -n '2,12p' "$0"; exit 64 ;;
    *)
      local tarball="$1" id target
      [[ -f "$tarball" ]] || die "release archive $tarball not found"
      if [[ -f "$tarball.sha256" ]]; then
        (cd "$(dirname "$tarball")" && sha256sum -c "$(basename "$tarball").sha256" >/dev/null) || die "checksum mismatch for $tarball"
        log "checksum verified"
      fi
      prepare_shared
      id="${RELEASE_ID:-$(date -u +%Y%m%d%H%M%S)}"
      target="$RELEASES/$id"
      rm -rf "$target" && mkdir -p "$target"
      tar -xzf "$tarball" -C "$target"
      log "extracted to $target"
      activate "$target"
      prune || log "pruning old releases failed (the new release is live)"
      ;;
  esac
  log "done"
}

main "$@"
