#!/usr/bin/env bash
# The only cron job a host without SSH needs (DirectAdmin > Cron Jobs, every minute):
#     /bin/bash /home/<user>/remindwise/bin/cron.sh >/dev/null 2>&1
#
# Each run:
#   1. requests dropped in incoming/ by deploy.ps1 over FTP:
#        release.tar.gz + release.tar.gz.sha256  deploy once the checksum matches (upload finished)
#        check.request                            server checks -> incoming/check.log
#        rollback.request                         previous release
#      first deploy also applies incoming/env.new (-> shared/.env) and incoming/install.env
#      (platform owner + clinic, then deleted); results go to incoming/deploy.log and incoming/STATUS
#   2. php artisan schedule:run (reminders, outbox, recurring messages, queue)
set -uo pipefail

ROOT="${REMINDWISE_ROOT:-$HOME/remindwise}"
IN="$ROOT/incoming"
BIN="$ROOT/bin"
LOG="$IN/deploy.log"
STATUS="$IN/STATUS"
LOCK="$IN/.lock"
mkdir -p "$IN" "$BIN"

DOCROOT=""
PHP_BIN=""
# shellcheck source=/dev/null
[[ -f "$BIN/deploy.conf" ]] && . "$BIN/deploy.conf"

log() { printf '[%s] %s\n' "$(date -u '+%F %T')" "$*" >> "$LOG"; }

find_php() { # first PHP >= 8.3: configured, then the usual DirectAdmin / CloudLinux / cPanel paths
  local c
  for c in ${PHP_BIN:+"$PHP_BIN"} $(ls -d /usr/local/php8*/bin/php /opt/alt/php8*/usr/bin/php /opt/cpanel/ea-php8*/root/usr/bin/php 2>/dev/null | sort -r) $(command -v php 2>/dev/null); do
    if [[ -x "$c" ]] && "$c" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' 2>/dev/null; then
      echo "$c"
      return 0
    fi
  done
  return 1
}

take_lock() { # one deploy/check/rollback at a time; a lock older than 30 minutes is stale
  if [[ -d "$LOCK" ]] && [[ -n "$(find "$LOCK" -maxdepth 0 -mmin +30 2>/dev/null)" ]]; then rmdir "$LOCK"; fi
  mkdir "$LOCK" 2>/dev/null || return 1
  trap 'rmdir "$LOCK" 2>/dev/null' EXIT
}

set_status() { printf '%s %s\n' "$1" "$(date -u '+%F %T') UTC" > "$STATUS"; log "STATUS $1"; }

b64() { printf '%s' "${1:-}" | base64 -d 2>/dev/null; }

link_docroot() {
  [[ -n "$DOCROOT" ]] || return 0
  local doc="$HOME/$DOCROOT"
  if [[ -L "$doc" ]]; then
    [[ "$(readlink "$doc")" == "$ROOT/current/public" ]] && return 0
    rm -f "$doc"
  elif [[ -e "$doc" ]]; then
    mv "$doc" "$doc.old-$(date +%s)"
    log "moved the old $DOCROOT aside"
  fi
  ln -s "$ROOT/current/public" "$doc" && log "$DOCROOT -> $ROOT/current/public"
}

run_install() { # one-time: platform owner and the clinic workspace, from install.env (base64 values)
  local f="$IN/install.env"
  [[ -f "$f" ]] || return 0
  local OWNER_NAME="" OWNER_EMAIL="" OWNER_PASSWORD="" WS_NAME="" WS_TYPE="" WS_BRANCH="" WS_OWNER_NAME="" WS_OWNER_EMAIL="" WS_OWNER_PASSWORD=""
  # shellcheck source=/dev/null
  . "$f"
  log "installing platform owner"
  if ! (cd "$ROOT/current" && "$PHP" artisan remindwise:install --no-interaction --no-ansi \
        --owner-name="$(b64 "$OWNER_NAME")" --owner-email="$(b64 "$OWNER_EMAIL")" --owner-password="$(b64 "$OWNER_PASSWORD")") >> "$LOG" 2>&1; then
    log "remindwise:install failed (see above); install.env kept - upload a corrected one with deploy.ps1 -Setup"
    return 1
  fi
  if [[ -n "$WS_NAME" ]]; then
    log "creating workspace"
    if ! (cd "$ROOT/current" && "$PHP" artisan remindwise:create-workspace "$(b64 "$WS_NAME")" --no-interaction --no-ansi \
          --type="$(b64 "$WS_TYPE")" --branch="$(b64 "$WS_BRANCH")" --owner-name="$(b64 "$WS_OWNER_NAME")" \
          --owner-email="$(b64 "$WS_OWNER_EMAIL")" --owner-password="$(b64 "$WS_OWNER_PASSWORD")") >> "$LOG" 2>&1; then
      log "create-workspace failed (see above); install.env kept"
      return 1
    fi
  fi
  rm -f "$f"
  log "install done; install.env deleted"
}

deploy() {
  local tarball="$IN/release.tar.gz"
  [[ -f "$tarball" && -f "$tarball.sha256" ]] || return 0
  (cd "$IN" && sha256sum -c release.tar.gz.sha256 >/dev/null 2>&1) || return 0 # still uploading
  take_lock || return 0

  log "=== deploy $(cut -c1-12 "$tarball.sha256")"
  set_status RUNNING
  if ! PHP="$(find_php)"; then
    log "no PHP 8.3+ found; set PHP_BIN in deploy.conf (deploy.ps1 -Setup)"
    mv -f "$tarball" "$IN/release.failed.tar.gz"; rm -f "$tarball.sha256"
    set_status FAILED; return 1
  fi
  log "PHP $("$PHP" -r 'echo PHP_VERSION;') at $PHP"

  mkdir -p "$ROOT/releases" "$ROOT/shared/storage"
  chmod 755 "$ROOT"
  if [[ ! -f "$ROOT/shared/.env" && -f "$IN/env.new" ]]; then
    mv "$IN/env.new" "$ROOT/shared/.env" && chmod 600 "$ROOT/shared/.env" && log "shared/.env created"
  fi
  rm -f "$IN/env.new"
  link_docroot

  tar -xzf "$tarball" -O ./deploy/directadmin/preflight.sh > "$BIN/preflight.sh" 2>/dev/null
  tar -xzf "$tarball" -O ./deploy/cpanel/remote-deploy.sh > "$BIN/remote-deploy.sh" 2>/dev/null
  if ! PHP_BIN="$PHP" APP_ROOT="$ROOT" DOCROOT="$DOCROOT" MODE=deploy bash "$BIN/preflight.sh" >> "$LOG" 2>&1; then
    log "server checks failed; release not activated"
    mv -f "$tarball" "$IN/release.failed.tar.gz"; rm -f "$tarball.sha256"
    set_status FAILED; return 1
  fi

  if REMINDWISE_ROOT="$ROOT" PHP_BIN="$PHP" bash "$BIN/remote-deploy.sh" "$tarball" >> "$LOG" 2>&1; then
    rm -f "$tarball" "$tarball.sha256" "$IN/release.failed.tar.gz"
    run_install || { set_status FAILED; return 1; }
    # self-update this runner from the new release (rename, so the running copy is untouched)
    if [[ -f "$ROOT/current/deploy/directadmin/cron.sh" ]]; then
      cp "$ROOT/current/deploy/directadmin/cron.sh" "$BIN/cron.sh.new" && mv -f "$BIN/cron.sh.new" "$BIN/cron.sh"
    fi
    set_status "OK $(cat "$ROOT/current/REVISION" 2>/dev/null || echo release)"
  else
    log "activation failed; the previous release is still live"
    mv -f "$tarball" "$IN/release.failed.tar.gz"; rm -f "$tarball.sha256"
    set_status FAILED; return 1
  fi
}

check() {
  [[ -f "$IN/check.request" ]] || return 0
  take_lock || return 0
  rm -f "$IN/check.request"
  local php
  php="$(find_php || echo php)"
  if [[ -f "$BIN/preflight.sh" ]]; then
    PHP_BIN="$php" APP_ROOT="$ROOT" DOCROOT="$DOCROOT" MODE=check bash "$BIN/preflight.sh" > "$IN/check.log" 2>&1
  else
    echo "preflight.sh not uploaded yet: run deploy.ps1 -Setup" > "$IN/check.log"
  fi
  rmdir "$LOCK" 2>/dev/null; trap - EXIT
}

rollback() {
  [[ -f "$IN/rollback.request" ]] || return 0
  take_lock || return 0
  rm -f "$IN/rollback.request"
  PHP="$(find_php)" || { log "rollback: no PHP 8.3+"; return 1; }
  log "=== rollback"
  if REMINDWISE_ROOT="$ROOT" PHP_BIN="$PHP" bash "$BIN/remote-deploy.sh" --rollback >> "$LOG" 2>&1; then
    set_status "OK rollback"
  else
    set_status FAILED
  fi
  rmdir "$LOCK" 2>/dev/null; trap - EXIT
}

# keep the log small
if [[ -f "$LOG" ]] && (( $(wc -c < "$LOG") > 1048576 )); then tail -n 2000 "$LOG" > "$LOG.tmp" && mv -f "$LOG.tmp" "$LOG"; fi

check
rollback
deploy

# 2. the application's own scheduler
if [[ -f "$ROOT/current/artisan" ]] && PHP="$(find_php)"; then
  cd "$ROOT/current" && "$PHP" artisan schedule:run >> /dev/null 2>&1
fi
