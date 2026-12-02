#!/usr/bin/env bash
# End-to-end cPanel deploy test (spec 24 §9) against the test-env image:
# first deploy over SSH → remindwise:install → simulated cron → health OK → second release through
# the FTP deploy hook → rollback in under 30 s → health OK again.
#
#   deploy/cpanel/test-env/run-e2e.sh dist/release.tar.gz
# Environment: IMAGE (remindwise-cpanel-test), HTTP_PORT (8080), SSH_PORT (2222),
#              CRON_RUNS (5), CRON_INTERVAL (60 seconds), KEEP_CONTAINER (unset = remove).
set -euo pipefail

TARBALL="$(readlink -f "${1:?usage: run-e2e.sh <release.tar.gz>}")"
IMAGE="${IMAGE:-remindwise-cpanel-test}"
HTTP_PORT="${HTTP_PORT:-8080}"
SSH_PORT="${SSH_PORT:-2222}"
CRON_RUNS="${CRON_RUNS:-5}"
CRON_INTERVAL="${CRON_INTERVAL:-60}"
NAME="rw-cpanel-e2e-$$"
WORK="$(mktemp -d)"
TOKEN="$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')"
APP="/home/cpuser/remindwise"
BASE="http://127.0.0.1:$HTTP_PORT"

log() { printf '\n==> %s\n' "$*"; }
fail() { printf '\nFAILED: %s\n' "$*" >&2; docker logs "$NAME" 2>&1 | tail -n 30 >&2 || true; exit 1; }
cleanup() {
  [[ -n "${KEEP_CONTAINER:-}" ]] || docker rm -f "$NAME" >/dev/null 2>&1 || true
  rm -rf "$WORK"
}
trap cleanup EXIT

ssh-keygen -q -t ed25519 -N '' -f "$WORK/key"
COMMON_OPTS=(-i "$WORK/key" -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null -o LogLevel=ERROR)
SSH_OPTS=("${COMMON_OPTS[@]}" -p "$SSH_PORT")
SCP_OPTS=("${COMMON_OPTS[@]}" -P "$SSH_PORT")
# shellcheck disable=SC2029 # commands are composed on the runner on purpose
remote() { ssh "${SSH_OPTS[@]}" cpuser@127.0.0.1 "$@"; }
current_release() { remote "basename \$(readlink $APP/current)"; }

log "starting hosting container"
docker run -d --name "$NAME" -p "$HTTP_PORT:80" -p "$SSH_PORT:22" \
  -e AUTHORIZED_KEY="$(cat "$WORK/key.pub")" -e DB_DATABASE=remindwise -e DB_USERNAME=remindwise -e DB_PASSWORD=secret \
  "$IMAGE" >/dev/null
for _ in $(seq 1 60); do remote true 2>/dev/null && break; sleep 2; done
remote true || fail "SSH did not come up"

log "bootstrap .env (spec 24 §7 step 4)"
remote "cat > $APP/shared/.env" <<ENV
APP_ENV=staging
APP_KEY=
APP_DEBUG=false
APP_URL=http://localhost
REMINDWISE_RUNTIME_MODE=shared
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=remindwise
DB_USERNAME=remindwise
DB_PASSWORD=secret
CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=database
DEPLOY_HOOK_TOKEN=$TOKEN
ENV

log "first deploy over SSH"
remote "mkdir -p $APP/incoming"
scp "${SCP_OPTS[@]}" "$TARBALL" "cpuser@127.0.0.1:$APP/incoming/release.tar.gz" >/dev/null
REL1="20000101000001-e2e"
remote "cd $APP/incoming && tar -xzf release.tar.gz -O ./deploy/cpanel/remote-deploy.sh > remote-deploy.sh \
  && REMINDWISE_ROOT=$APP RELEASE_ID=$REL1 bash remote-deploy.sh $APP/incoming/release.tar.gz"
[[ "$(current_release)" == "$REL1" ]] || fail "current does not point at $REL1"

log "remindwise:install"
remote "cd $APP/current && php artisan remindwise:install --no-interaction --owner-name=Owner --owner-email=owner@example.com --owner-password='E2e-Passw0rd!x'"

log "simulating cron: $CRON_RUNS runs, ${CRON_INTERVAL}s apart"
for i in $(seq 1 "$CRON_RUNS"); do
  remote "cd $APP/current && php artisan schedule:run" >/dev/null
  [[ $i -lt $CRON_RUNS ]] && sleep "$CRON_INTERVAL"
done

check_health() {
  curl -fsS -o /dev/null "$BASE/up" || fail "/up is not 200"
  curl -sS -H "Authorization: Bearer $TOKEN" "$BASE/health" > "$WORK/health.json"
  jq -e '.status != "failing"' "$WORK/health.json" >/dev/null || { cat "$WORK/health.json"; fail "/health reports failing"; }
  jq -e '.checks[] | select(.key == "scheduler") | .status == "ok"' "$WORK/health.json" >/dev/null || fail "scheduler heartbeat not ok"
  jq -e '.checks[] | select(.key == "queues") | .status == "ok"' "$WORK/health.json" >/dev/null || fail "queues not ok"
}

log "health after install + cron"
check_health
remote "cd $APP/current && php artisan remindwise:doctor" || fail "doctor reported failures"
curl -fsS -o /dev/null "$BASE/platform/login" || fail "platform login page does not render"

log "second release through the FTP deploy hook"
REL2="20000101000002-e2e"
remote "mkdir -p $APP/releases/$REL2 && tar -xzf $APP/incoming/release.tar.gz -C $APP/releases/$REL2"
curl -fsS --max-time 600 -X POST -H "Authorization: Bearer $TOKEN" --data-urlencode "release=$REL2" "$BASE/_ops/deploy" > "$WORK/hook.json" \
  || { cat "$WORK/hook.json" 2>/dev/null; fail "deploy hook failed"; }
jq -e '.ok == true' "$WORK/hook.json" >/dev/null || { cat "$WORK/hook.json"; fail "deploy hook reported failure"; }
[[ "$(current_release)" == "$REL2" ]] || fail "current does not point at $REL2"
check_health

log "rollback over SSH (must finish in under 30 s)"
started=$(date +%s)
remote "REMINDWISE_ROOT=$APP bash $APP/current/deploy/cpanel/remote-deploy.sh --rollback"
elapsed=$(( $(date +%s) - started ))
[[ "$(current_release)" == "$REL1" ]] || fail "rollback did not restore $REL1"
(( elapsed < 30 )) || fail "rollback took ${elapsed}s"
check_health

log "PASSED (rollback ${elapsed}s)"
