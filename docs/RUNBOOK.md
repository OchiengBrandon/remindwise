# Runbook

Operational guide for developers and the people running the platform. Architecture is in
`docs/ARCHITECTURE.md`; decisions in `docs/DECISIONS.md`.

> **Configuration rule.** `.env` carries bootstrap infrastructure only: `APP_KEY`, `APP_URL`,
> `APP_ENV`, `APP_DEBUG`, database connection, `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER`,
> Redis credentials (vps), `REMINDWISE_RUNTIME_MODE`, optional `SENTRY_DSN`, optional
> `DEPLOY_HOOK_TOKEN`. Everything else — product name, branding, providers, sender IDs, mail
> identities, thresholds — is edited in the UI (platform or workspace settings).

---

## 1. Local development

Requirements: PHP 8.3+ (bcmath, intl, pdo_mysql, sodium, zip, gd), Composer 2, Node 22, MySQL 8.0+
(or MariaDB 10.6+). Redis only if you run vps mode locally.

```bash
composer setup
```

```bash
composer dev
```

`composer setup` installs dependencies, creates `.env`, generates the key, migrates and builds
assets. `composer dev` runs the web server, a queue listener and Vite together.

Seed the core catalogue plus local sign-ins (the development seeder never runs in production):

```bash
php artisan migrate:fresh --seed
```

Local sign-ins: workspace owner `demo@example.com` / `password` (two workspaces on different
business types); platform owner `ops@example.com` / `password` at `/platform/login`. The component gallery is at `/dev/components`
in local and staging only.

### Quality gates (run before every commit)

```bash
scripts/check-all.sh --fix
```

It runs `composer lint:fix`, `composer lint`, `composer test`, `npm run check` and
`npm run build`, and prints `ALL CHECKS GREEN` only when everything passes.

### Cloud (Claude Code on the web) sessions

`scripts/session-start.sh` runs as a SessionStart hook: it installs MySQL/bcmath when the image
lacks them, starts MySQL and Redis, creates the `remindwise` and `remindwise_test` databases (user
`remindwise` / `secret`), installs Composer and npm dependencies and writes a local `.env`.
GitHub zipball downloads are blocked by the egress proxy there; `scripts/composer-install.sh`
falls back to git sources automatically.

---

## 2. Runtime modes

| | `shared` (cPanel) | `vps` |
|---|---|---|
| Queue | `database`, drained by the scheduler every minute | Redis + Horizon (Supervisor) |
| Cache / session | `database` | Redis / `database` sessions |
| Live updates | Inertia polling (`notifications.live_poll_seconds`) | Laravel Reverb |
| PDF | dompdf | Browsershot (Chrome) |
| Monitoring | System Health screen | System Health + Horizon + Pulse |

Set with `REMINDWISE_RUNTIME_MODE` in `.env`, then clear caches:

```bash
php artisan optimize:clear
```

Feature code is identical in both modes; only service bindings change.

---

## 3. Scheduler and queues

Exactly one cron line in both modes:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

On cPanel use the full PHP path that `php artisan remindwise:doctor` prints, for example
`/opt/cpanel/ea-php84/root/usr/bin/php`.

What the scheduler runs (see `routes/console.php`; each module adds its own commands):

| Command | When | Purpose |
|---|---|---|
| `remindwise:heartbeat` | every minute | proves cron is alive (System Health alerts when stale) |
| `queue:work database --stop-when-empty --max-time=… --tries=…` | every minute, shared only | drains all queues in priority order |
| `horizon:snapshot` | every 5 min, vps only | Horizon metrics |
| `cache:prune-stale-tags` | hourly, vps only | Redis tag cleanup |
| `queue:prune-failed`, `queue:prune-batches`, `model:prune` | daily | housekeeping |

Queues, highest priority first: `critical, workflows, sms, email, default, integrations, imports, reports`.

List the schedule:

```bash
php artisan schedule:list
```

### VPS workers (Supervisor)

Horizon runs every queue with three supervisors (critical; workflows/sms/email; default and the
rest). Supervisor program files live in `deploy/supervisor/` (Horizon, Reverb). After a deploy:

```bash
php artisan horizon:terminate
```

Supervisor restarts Horizon with the new code.

---

## 4. Health and monitoring

* `GET /up` — liveness, no authentication; use for load balancers.
* `GET /health` — full JSON report; HTTP 503 when any check is failing. Authenticate with a
  platform operator session or `Authorization: Bearer <token>` where the token is the
  `ops.health_token` platform setting (falls back to `DEPLOY_HOOK_TOKEN`).

```bash
curl -fsS -H "Authorization: Bearer $DEPLOY_HOOK_TOKEN" https://app.example.com/health
```

* **Platform → System health** (`/platform/system`, operators with *health view*): database,
  cache, scheduler heartbeat, per-queue size and oldest-job age, failed jobs in the last 24 h,
  storage and disk. Refreshes automatically.

### Thresholds (platform settings `ops.*`)

| Setting | Default | Meaning |
|---|---|---|
| `ops.heartbeat_stale_minutes` | 3 | scheduler check fails when the heartbeat is older |
| `ops.queue_lag_warning_seconds` / `_failing_seconds` | 120 / 600 | oldest waiting job age per queue |
| `ops.failed_jobs_window_hours` | 24 | window for the failed-jobs check |
| `ops.failed_jobs_warning` / `_failing` | 1 / 50 | failed jobs in the window |
| `ops.disk_free_warning_percent` | 10 | free disk below this is a warning |

### Logs

`storage/logs/remindwise.json-YYYY-MM-DD.log`, one JSON object per line, kept 14 days. Every line
carries `correlation_id` (also returned to clients as `X-Request-Id`) and, inside a workspace,
`tenant_id`; actions taken while impersonating carry `impersonated_by`. Find everything for one
request:

```bash
grep '"correlation_id":"01J…"' storage/logs/remindwise.json-*.log
```

---

## 5. Common incidents

### Scheduler heartbeat stale
1. Check the cron entry exists (cPanel → **Advanced → Cron Jobs**, or `crontab -l`).
2. Run it by hand and read the output:
   ```bash
   php artisan schedule:run
   ```
3. Typical causes: wrong PHP binary in the cron line, `current` symlink pointing at a deleted
   release, storage not writable. `php artisan remindwise:doctor` checks all three.

### Queue backlog / lag
* shared: one worker per minute runs for at most `ops.shared_worker_max_time` seconds. A sustained
  backlog means jobs are slow or failing — look at the failed jobs list and the logs for the queue.
* vps: open Horizon (`/horizon`, platform operators) and check supervisor balance; restart with
  `php artisan horizon:terminate`.

### Failed jobs
Platform → System health → *Failed jobs*: filter by queue or text, **Retry** one, **Retry all**,
delete one or **Delete all** (type the count to confirm). Every action is in the platform audit log.
From the shell:

```bash
php artisan queue:retry all
```

### `/health` returns 503
Read the `checks[]` entry whose `status` is `failing`; its `summary` says what to do. Database or
cache failures are infrastructure (credentials, service down); scheduler failures follow the
heartbeat steps above.

### Disk almost full
Delete old releases (keep the last five), rotate logs, prune failed jobs:

```bash
php artisan queue:prune-failed --hours=168
```

---

## 6. cPanel — first-time setup

Menu names are as they appear in cPanel (Jupiter theme).

1. **Databases → MySQL® Databases**: create a database and a user, then *Add User To Database* with
   *ALL PRIVILEGES*.
2. **Software → MultiPHP Manager**: set the domain to PHP 8.4 (8.3 also works).
   **Software → MultiPHP INI Editor**: `memory_limit` ≥ 256M, `max_execution_time` ≥ 60,
   `upload_max_filesize` ≥ 20M. On CloudLinux: **Software → Select PHP Version → Extensions** and
   enable `bcmath, ctype, curl, dom, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, sodium,
   tokenizer, xml, zip, exif`.
3. **Security → SSH Access → Manage SSH Keys**: *Import Key* with the deploy public key, then
   *Manage → Authorize*.
4. Create the directory layout and the bootstrap environment file:
   ```bash
   mkdir -p ~/remindwise/releases ~/remindwise/shared/storage
   ```
   Copy `deploy/cpanel/.env.example` to `~/remindwise/shared/.env` and fill in the database
   credentials, `APP_URL`, `REMINDWISE_RUNTIME_MODE=shared` and `DEPLOY_HOOK_TOKEN`.
5. **Domains → Domains → Manage**: set the document root to `remindwise/current/public` (or
   symlink `public_html` to it). **Security → SSL/TLS Status**: run **AutoSSL** — HTTPS is required
   for provider webhooks, passkeys and payment callbacks.
6. Run the first deploy from GitHub: **Actions → Deploy (cPanel) → Run workflow**, choose the
   environment and tick **First deploy** (the app is not installed yet, so the health gate and
   automatic rollback are skipped for this run).
7. Install over SSH (**Advanced → Terminal** works too):
   ```bash
   cd ~/remindwise/current && php artisan remindwise:install
   ```
   It generates `APP_KEY` if empty, migrates, seeds the core catalogue, links public storage,
   creates the platform owner and prints the cron line. Non-interactive form:
   `php artisan remindwise:install --owner-name=… --owner-email=… --owner-password=…`.
   The root domain (for subdomain-per-workspace) is set in Platform → Settings.
8. **Advanced → Cron Jobs → Add New Cron Job**, *Once Per Minute*, with the command printed by the
   installer. Then open `/platform/system` and confirm the scheduler check turns green within a
   minute.
9. Provider webhooks: each provider/integration screen shows the exact callback URLs to paste into
   the provider's portal.
10. Subdomain per workspace (optional): **Domains → Create A New Domain** `*.app.example.com`
    pointing at the same document root, with wildcard SSL. Hosts without wildcard support keep
    `tenancy.resolution_mode = path`.

Check the server at any time:

```bash
php artisan remindwise:doctor
```

## 7. cPanel — deploys and rollback

Deploys are built once in GitHub Actions (`.github/workflows/deploy-cpanel.yml`) and shipped as a
tarball; the server never needs Node. Pushing a `v*` tag deploys to *production*; **Run workflow**
deploys to *staging* or *production*. Create the environments under **Settings → Environments**
(add required reviewers to *production* if wanted). Transport is chosen by the variable
`CPANEL_DEPLOY_MODE` (repository or environment): `ssh` (preferred), `cpanel_git` (cPanel →
Git™ Version Control clone at `<app path>/repository` tracking `deploy/<environment>`), or `ftp`
(FTPS upload, then the deploy hook).

Secrets per GitHub environment: `CPANEL_HOST`, `CPANEL_USER`, `CPANEL_SSH_KEY`,
`CPANEL_SSH_PORT`, `CPANEL_APP_PATH`, `CPANEL_API_TOKEN`, `FTP_SERVER`, `FTP_USERNAME`,
`FTP_PASSWORD`, `DEPLOY_HOOK_TOKEN`, `APP_URL`.

On the server `deploy/cpanel/remote-deploy.sh` extracts the release, links the shared `.env` and
`storage`, migrates (maintenance mode only when migrations are pending), syncs permissions and core
catalogue rows, caches config/routes/views, switches the `current` symlink atomically, restarts
queue workers and keeps the last five releases. The pipeline then probes `/up` and `/health`
(up to six attempts) and rolls back automatically on failure — over SSH, or through
`POST /_ops/rollback` for the cPanel Git and FTP transports. Each run records a GitHub deployment
status; tag runs also create the GitHub release with generated notes.

Build a release locally (needs `composer install --no-dev` and `npm run build` first):

```bash
deploy/cpanel/package.sh dist
```

**FTP-only hosts.** The pipeline uploads the extracted release to `releases/<id>/`, then calls the
deploy hook, which runs that release's `remote-deploy.sh --dir` from the web
process (the host must allow PHP to start processes):

```bash
curl -fsS -X POST -H "Authorization: Bearer $DEPLOY_HOOK_TOKEN" -d release=<id> https://app.example.com/_ops/deploy
```

The hook is disabled while `DEPLOY_HOOK_TOKEN` is empty, accepts one deploy at a time, can be
limited to IP ranges with the `ops.deploy_hook_ips` setting, and is audit-logged. After every
switch the script calls `/_ops/opcache-reset` (same token) because the CLI cannot clear PHP-FPM's
OPcache on shared hosts.

**No symlinks for `public/storage`.** If `storage:link` fails, public files are still served at
`/storage/…` by the application (with cache headers). Private signed URLs use `/files/…`.

Manual rollback to the previous release:

```bash
~/remindwise/current/deploy/cpanel/remote-deploy.sh --rollback
```

### End-to-end deploy test

`.github/workflows/cpanel-e2e.yml` builds the artefact and `deploy/cpanel/test-env` (Apache +
PHP-FPM 8.4 + MariaDB + SSH; no Redis, Node or Supervisor), then `run-e2e.sh` deploys over SSH,
runs `remindwise:install`, simulates cron for five minutes, checks `/up`, `/health` and the doctor,
deploys a second release through the FTP hook and rolls back in under 30 s. Run it locally with
Docker:

```bash
docker build -t remindwise-cpanel-test deploy/cpanel/test-env
```

```bash
deploy/cpanel/test-env/run-e2e.sh dist/release.tar.gz
```

On networks that intercept TLS, build a base image that trusts the proxy CA and pass it with
`--build-arg BASE_IMAGE=…`.

## 8. VPS — setup and deploy

Ubuntu 24.04 with Nginx, PHP-FPM 8.4, MySQL 8, Redis and Supervisor.

1. Create the database and a `.env` with `REMINDWISE_RUNTIME_MODE=vps`,
   `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` and Redis credentials.
2. Install the Supervisor programs from `deploy/supervisor/` (Horizon, Reverb) and reload
   Supervisor.
3. Add the cron line from §3.
4. Use `deploy/nginx/remindwise.conf` as the site (document root `current/public`, Reverb proxy,
   wildcard subdomains), then deploy:
   ```bash
   REPO_URL=git@github.com:owner/repo.git deploy/deploy.sh main
   ```
   Each deploy clones into `releases/<id>`, builds (`composer install --no-dev`, `npm ci && npm
   run build`), migrates, syncs permissions and core rows, caches, switches `current` atomically,
   terminates Horizon (Supervisor restarts it), restarts Reverb and reloads PHP-FPM. Roll back with
   `deploy/deploy.sh --rollback`.

---

## 9. Routine operations

| Task | How |
|---|---|
| Create a workspace | Platform → Workspaces → *New workspace* (owner receives an invitation). |
| Suspend / reactivate a workspace | Platform → Workspaces → status menu (reason required, audited). |
| Act as a user for support | Platform → Workspaces → *Impersonate*; reason and duration required; red banner while active; ends automatically. |
| Add a platform operator | Platform → Platform users (owners only). |
| Re-sync permissions after a release | `php artisan remindwise:permissions-sync` (the deploy script runs it). |
| Review who changed what | Workspace → Audit log, or Platform → Audit log for operator actions. |
| Sign out other devices | User menu → Settings → Security → *Browser sessions*. |
