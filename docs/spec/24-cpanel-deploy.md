# 24 — cPanel Deployment (CI/CD from GitHub)

Remindwise must deploy and run fully on standard cPanel shared hosting (`REMINDWISE_RUNTIME_MODE=shared`) **and** on a VPS. This file covers cPanel. Implement every script/workflow below as real files in the repo (`deploy/cpanel/*`, `.github/workflows/*`) and document the human steps in `docs/RUNBOOK.md`.

## 1. Server requirements (check with `php artisan remindwise:doctor`)
- PHP **8.3 or 8.4** (app targets 8.3 minimum) (cPanel MultiPHP / EA-PHP), CLI path typically `/opt/cpanel/ea-php84/root/usr/bin/php` (or `/usr/local/bin/php`) — `doctor` prints the detected path for cron.
- Extensions: `bcmath, ctype, curl, dom, fileinfo, gd or imagick, intl, json, mbstring, openssl, pdo_mysql, sodium, tokenizer, xml, zip, exif`.
- MySQL 8.0+ (or MariaDB 10.6+ — run CI job against MariaDB too, since many cPanel hosts use it; avoid `SKIP LOCKED` dependency there by using the atomic-claim fallback path in the wake-up claimer).
- `memory_limit ≥ 256M`, `max_execution_time ≥ 60` for CLI, `upload_max_filesize ≥ 20M`.
- AutoSSL (HTTPS required for provider webhooks, passkeys, M-Pesa callbacks).
- `remindwise:doctor` command checks all of the above + writable dirs, storage link, cron heartbeat, queue backlog, app key, DB connectivity, timezone, outbound HTTPS to Onfon/AT/Daraja hosts, and prints fixes.

## 2. Directory layout on the server (zero-downtime with symlinks)
```
/home/<user>/remindwise/
  releases/<timestamp>-<sha>/      # each deploy
  shared/.env                      # bootstrap env only
  shared/storage/                  # persistent storage (app, logs, framework)
  current -> releases/<latest>     # symlink
/home/<user>/public_html  -> /home/<user>/remindwise/current/public   (main domain)
  or subdomain document root set to /home/<user>/remindwise/current/public
```
Each release symlinks `storage -> ../../shared/storage` and `.env -> ../../shared/.env`. `public/storage -> ../storage/app/public`.
If the host forbids symlinking `public_html`, use the documented fallback: set the (sub)domain document root to `current/public` in cPanel → Domains.

## 3. GitHub Actions — build once, deploy artefact
`.github/workflows/deploy-cpanel.yml` (trigger: push tag `v*` or manual `workflow_dispatch` with environment `staging|production`):
1. Checkout, setup PHP 8.4 (same extensions), Node 22.
2. `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`
3. `npm ci && npm run build` (Vite assets → `public/build`; **no Node needed on server**).
4. Run quick smoke tests (`php artisan test --testsuite=Smoke`).
5. Package release: exclude `node_modules, tests, .git, .github, storage/*, resources/js (source), docs` → `release.tar.gz` + `release.sha256`.
6. Deploy via **one of three transports** (chosen by repo variable `CPANEL_DEPLOY_MODE`):
   - **ssh** (preferred; most cPanel hosts offer SSH/"Terminal"): `appleboy/scp-action` uploads tarball → `appleboy/ssh-action` runs `deploy/cpanel/remote-deploy.sh <release>`.
   - **cpanel_git** (cPanel → Git™ Version Control): Action pushes the built release to an orphan branch `deploy/production` in the repo; cPanel repo pulls it and runs `.cpanel.yml` tasks (copy to `releases/…`, call `remote-deploy.sh`). Use cPanel UAPI `VersionControlDeployment/create` via API token to trigger deploy from the Action.
   - **ftp** (last resort): `SamKirkland/FTP-Deploy-Action` syncs to `releases/<id>/`; then calls the **deploy hook** endpoint (§5) to finish (migrate, cache, switch symlink is replaced by a `current` directory swap via PHP `rename()`).
7. Health check: `curl -fsS https://<domain>/up` and `/health` with token; on failure → automatic rollback step (`remote-deploy.sh --rollback`).
8. Post to GitHub deployment status & create release notes.

Secrets (GitHub → Settings → Secrets, per environment): `CPANEL_HOST, CPANEL_USER, CPANEL_SSH_KEY, CPANEL_SSH_PORT, CPANEL_APP_PATH, CPANEL_API_TOKEN, FTP_*`, `DEPLOY_HOOK_TOKEN`, `APP_URL`.

## 4. `deploy/cpanel/remote-deploy.sh` (idempotent bash; implement fully)
```
set -euo pipefail
PHP=${PHP_BIN:-$(command -v ea-php84 || echo /usr/local/bin/php)}
1. extract tarball to releases/<id>; verify sha256
2. link shared .env and storage; ensure storage subdirs exist with 0775
3. $PHP artisan down --render="errors::503" --retry=15 (only if migrations pending)
4. $PHP artisan migrate --force --isolated
5. $PHP artisan remindwise:permissions-sync && $PHP artisan remindwise:seed --mode=core --only-missing (catalog rows added by new releases; never overwrites tenant data)
6. $PHP artisan optimize (config, routes, views, events cache) && $PHP artisan storage:link --force
7. atomic switch: ln -sfn releases/<id> current.tmp && mv -Tf current.tmp current
8. $PHP artisan queue:restart && $PHP artisan up
9. keep last 5 releases; delete older
10. --rollback: point current to previous release, run optimize, queue:restart
```
Clear OPcache after switch via a tiny authenticated endpoint call (`/_ops/opcache-reset`) because CLI can't reset FPM OPcache on shared hosts.

## 5. Deploy hook (for FTP-only hosts)
Route `POST /_ops/deploy` guarded by `DEPLOY_HOOK_TOKEN` (env — bootstrap secret, allowed) + IP allowlist (GitHub Actions ranges optional) + rate limit: runs steps 3–8 in-process with a lock; returns JSON log. Disabled when token is empty.

## 6. Cron (cPanel → Cron Jobs) — exactly one line
```
* * * * * cd /home/<user>/remindwise/current && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```
In shared mode the scheduler also runs the database queue worker each minute (spec 20 §3) — no Supervisor needed. `doctor` and the System Health screen warn if the heartbeat is older than 3 minutes.

## 7. First-time setup (documented in RUNBOOK, with exact cPanel menu names)
1. cPanel → **MySQL® Databases**: create DB + user, grant all.
2. **MultiPHP Manager**: set domain to PHP 8.4; **MultiPHP INI Editor**: limits from §1; **Select PHP Version → Extensions** if CloudLinux.
3. **SSH Access**: add the deploy public key, authorise it.
4. Create `~/remindwise/shared/.env` from `deploy/cpanel/.env.example` (bootstrap keys only), run `php artisan key:generate --show` once to fill `APP_KEY`.
5. Point document root (§2), enable **AutoSSL**.
6. Run first deploy from GitHub Actions (`workflow_dispatch`).
7. `php artisan remindwise:install` (interactive or flags): runs migrations, core seed, creates platform owner, sets `platform.root_domain`, prints the cron line.
8. Add cron (§6). Verify `/health`.
9. Configure provider webhooks: Onfon DLR URL, AT callbacks, M-Pesa callback URLs — the platform shows exact URLs to copy on each provider/integration screen.
10. Subdomain-per-tenant: create wildcard subdomain `*.app-domain` in cPanel → Domains (if host supports wildcard + wildcard SSL); otherwise set `tenancy.resolution_mode=path`.

## 8. Shared-hosting constraints handled in code
- No long-running processes: all workers are cron-driven `--stop-when-empty --max-time=50`; long jobs chunked (imports 500 rows/job, campaigns 500 recipients/job, exports streamed to file in chunks).
- No Redis: database cache/queue/session; settings cache uses versioned keys.
- No Reverb/websockets: polling transport behind `useLive`.
- No Chrome: dompdf for PDFs.
- No Node on server: assets prebuilt in CI.
- Email: tenant/platform SMTP or API providers (cPanel's own mail server usable via SMTP preset `localhost:465`).
- Outbound HTTP timeouts kept under 25 s; provider webhooks answered < 1 s (queue the work).
- Storage symlink fallback: if `symlink()` disabled, serve public files via a controller route with caching headers.

## 9. Acceptance
- Fresh cPanel-like container (Docker image `deploy/cpanel/test-env/Dockerfile`: Apache + PHP-FPM 8.4 + MariaDB, no Redis, no Node, no Supervisor) — CI job deploys the built artefact via the ssh path, runs `remindwise:install`, simulates cron for 5 minutes, and asserts: health OK, a scheduled SMS via `log` driver was sent, a workflow wake-up fired, DLR webhook processed.
- Rollback job restores previous release in < 30 s.
