#!/usr/bin/env bash
# Server readiness and permission checks, run by deploy.ps1 before -Setup and every deploy
# (or alone with -Check). Prints one line per check; exits 1 when a blocking check fails.
#
# Environment: PHP_BIN (php CLI), APP_ROOT (e.g. ~/remindwise), DOCROOT (path under $HOME),
#              MODE (setup | deploy | check)
set -uo pipefail

PHP="${PHP_BIN:-php}"
ROOT="${APP_ROOT:-$HOME/remindwise}"
DOC="${DOCROOT:-}"
MODE="${MODE:-check}"
fail=0

ok()   { printf '  [ OK ]  %s\n' "$*"; }
warn() { printf '  [WARN]  %s\n' "$*"; }
bad()  { printf '  [FAIL]  %s\n' "$*"; fail=1; }

echo "Server checks ($MODE) on $(hostname) as $(id -un)"

# --- PHP binary and version -------------------------------------------------------------
if [[ -x "$PHP" ]] || command -v "$PHP" >/dev/null 2>&1; then
  ver="$("$PHP" -r 'echo PHP_VERSION;' 2>/dev/null)"
  if "$PHP" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' 2>/dev/null; then
    ok "PHP $ver at $PHP"
  else
    bad "PHP $ver at $PHP is too old: need 8.3 or 8.4 (set php_bin in deploy.config.json)"
  fi
else
  bad "PHP not found at $PHP (list them: ls /usr/local/php8*/bin/php /opt/alt/php8*/usr/bin/php)"
fi

# --- PHP extensions and functions ---------------------------------------------------------
if [[ $fail -eq 0 ]]; then
  missing="$("$PHP" -r '
    $need = ["bcmath","ctype","curl","dom","fileinfo","intl","mbstring","openssl","pdo_mysql","sodium","tokenizer","xml","zip"];
    echo implode(" ", array_filter($need, fn ($e) => ! extension_loaded($e)));')"
  [[ -z "$missing" ]] && ok "required PHP extensions" || bad "missing PHP extensions: $missing (enable them in DirectAdmin PHP settings / Select PHP Version)"

  optional="$("$PHP" -r 'echo implode(" ", array_filter(["gd","exif"], fn ($e) => ! extension_loaded($e)));')"
  [[ -z "$optional" ]] || warn "optional PHP extensions missing: $optional (images in PDFs)"

  disabled="$("$PHP" -r '
    $off = array_map("trim", explode(",", (string) ini_get("disable_functions")));
    echo implode(" ", array_intersect(["proc_open","proc_close","escapeshellarg","symlink","putenv"], $off));')"
  [[ -z "$disabled" ]] && ok "PHP functions needed by the scheduler are enabled" \
    || bad "disabled PHP functions: $disabled (ask the host to enable them for the CLI; the cron scheduler needs proc_open)"

  mem="$("$PHP" -r 'echo ini_get("memory_limit");')"
  ok "CLI memory_limit $mem"
fi

# --- tools used by remote-deploy.sh --------------------------------------------------------
for tool in tar sha256sum find readlink mv ln; do
  command -v "$tool" >/dev/null 2>&1 || bad "command '$tool' is not available"
done
mv --help 2>&1 | grep -q -- '-T' || warn "'mv -T' unsupported: release switching may not be atomic"

# --- write permissions in the app folder ----------------------------------------------------
if mkdir -p "$ROOT/incoming" 2>/dev/null && touch "$ROOT/incoming/.write-test" 2>/dev/null; then
  rm -f "$ROOT/incoming/.write-test"
  ok "can write to $ROOT"
else
  bad "cannot write to $ROOT (check ownership: ls -ld $ROOT)"
fi

if [[ -d "$ROOT/shared/storage" ]]; then
  if touch "$ROOT/shared/storage/.write-test" 2>/dev/null; then
    rm -f "$ROOT/shared/storage/.write-test"
    ok "shared/storage is writable"
  else
    bad "shared/storage is not writable: chmod -R u+rwX $ROOT/shared/storage"
  fi
fi

# --- the web server must be able to reach public/ ---------------------------------------
home_mode="$(stat -c '%a' "$HOME")"
if (( (8#$home_mode & 8#001) != 0 )); then
  ok "home folder can be traversed by the web server ($home_mode)"
else
  warn "home folder mode $home_mode: if the site shows 403, run: chmod 711 ~"
fi
if [[ -d "$ROOT" ]]; then
  root_mode="$(stat -c '%a' "$ROOT")"
  if (( (8#$root_mode & 8#001) != 0 )); then
    ok "$ROOT can be traversed by the web server ($root_mode)"
  else
    bad "$ROOT mode $root_mode blocks the web server: chmod 755 $ROOT"
  fi
fi

# --- domain folder --------------------------------------------------------------------------
if [[ -n "$DOC" ]]; then
  doc_path="$HOME/$DOC"
  if [[ -d "$(dirname "$doc_path")" ]]; then
    ok "domain folder $(dirname "$doc_path") exists"
  else
    bad "domain folder $(dirname "$doc_path") not found: create the domain in DirectAdmin or fix docroot in deploy.config.json"
  fi
  if [[ -L "$doc_path" ]]; then
    target="$(readlink "$doc_path")"
    [[ "$target" == "$ROOT/current/public" ]] && ok "$DOC -> $target" || warn "$DOC points to $target (expected $ROOT/current/public)"
  elif [[ "$MODE" == deploy ]]; then
    bad "$DOC is not linked to the app yet: run deploy.ps1 -Setup"
  fi
fi

# --- settings file and database (deploy) ---------------------------------------------------
if [[ "$MODE" == deploy || "$MODE" == check ]]; then
  envf="$ROOT/shared/.env"
  if [[ ! -f "$envf" ]]; then
    [[ "$MODE" == deploy ]] && bad "$envf is missing: run deploy.ps1 -Setup" || warn "$envf not created yet (deploy.ps1 -Setup)"
  else
    env_mode="$(stat -c '%a' "$envf")"
    (( (8#$env_mode & 8#077) == 0 )) && ok ".env permissions $env_mode" || warn ".env is readable by others ($env_mode): chmod 600 $envf"
    if [[ $fail -eq 0 ]] || command -v "$PHP" >/dev/null 2>&1; then
      db="$(ENVF="$envf" "$PHP" -r '
        $v = [];
        foreach (file(getenv("ENVF"), FILE_IGNORE_NEW_LINES) as $l) {
            if (preg_match("/^([A-Z0-9_]+)=(.*)$/", $l, $m)) { $v[$m[1]] = trim($m[2], "\"'"'"'"); }
        }
        foreach (["APP_KEY","APP_URL","DB_DATABASE","DB_USERNAME"] as $k) { if (($v[$k] ?? "") === "") { echo "$k is empty in .env"; exit; } }
        try {
            new PDO(sprintf("mysql:host=%s;port=%s;dbname=%s", $v["DB_HOST"] ?? "localhost", $v["DB_PORT"] ?? "3306", $v["DB_DATABASE"]), $v["DB_USERNAME"], $v["DB_PASSWORD"] ?? "", [PDO::ATTR_TIMEOUT => 5]);
            echo "OK";
        } catch (Throwable $e) { echo "database: ".$e->getMessage(); }' 2>&1)"
      [[ "$db" == OK ]] && ok "database connection" || bad "$db"
    fi
  fi
fi

# --- disk space -----------------------------------------------------------------------------
free_mb="$(df -Pm "$HOME" | awk 'NR==2 {print $4}')"
if [[ -n "$free_mb" ]] && (( free_mb < 300 )); then
  warn "only ${free_mb} MB free disk space (each release is ~60 MB, 5 are kept)"
else
  ok "disk space ${free_mb:-?} MB free"
fi

if [[ $fail -ne 0 ]]; then
  echo "Fix the [FAIL] items above, then run again."
  exit 1
fi
echo "All checks passed."
