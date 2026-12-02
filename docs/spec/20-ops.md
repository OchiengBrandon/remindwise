# 20 — Ops: Scheduler, Queues, Runtime Modes, Deploy

## 1. Single cron line (both modes)
```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

## 2. Schedule (`routes/console.php`; intervals read from settings where marked *)
| Command | Freq | Purpose |
|---|---|---|
| `remindwise:wakeups` | 1 min | claim due workflow wake-ups |
| `remindwise:outbox-dispatch` | 1 min | dispatch due/deferred messages |
| `remindwise:schedule-triggers` | 1 min | recurring schedules + cron/RRULE workflow triggers |
| `remindwise:date-triggers` | 5 min* | date-relative trigger scanner |
| `remindwise:domain-events` | 1 min | safety net: process any unprocessed domain events |
| `remindwise:segments-sweep` | 60 min* | segment entry/exit, dynamic group counts |
| `remindwise:no-show-sweep` | 5 min | auto/suggest no-shows |
| `remindwise:dlr-sweep` | 15 min | unknown status, DLR pull |
| `remindwise:provider-health` | 10 min | balances, health, circuit reset, alerts |
| `remindwise:integrations-sync` | 1 min | due sync jobs (SFTP import, calendar polling, token refresh) |
| `remindwise:webhooks-retry` | 1 min | outbound webhook retries |
| `remindwise:stats-rollup` | 15 min | rollup tables |
| `remindwise:wallet-reconcile` | daily 01:00 | ledger check |
| `remindwise:retention-prune` | daily 02:00 | retention |
| `remindwise:heartbeat` | 1 min | writes scheduler heartbeat (platform health screen alerts if stale) |
| `queue:prune-failed`, `model:prune`, `sanctum:prune-expired`, `cache:prune-stale-tags` (vps) | daily | housekeeping |

All: `withoutOverlapping()`, `onOneServer()` (vps), tenant iteration in chunks with per-tenant exception isolation, structured logs (`tenant_id`, `correlation_id`).

## 3. Queues
Names: `critical` (webhooks in: DLR, inbound, payments), `workflows`, `sms`, `email`, `default`, `integrations`, `imports`, `reports`.
- **vps**: Redis + Horizon (supervisors per queue, balance auto), Supervisor configs in `deploy/supervisor/`, Reverb process, Pulse.
- **shared (cPanel)**: `database` queue; scheduler also runs `queue:work database --queue=critical,workflows,sms,email,default,integrations,imports,reports --stop-when-empty --max-time=50 --tries=3` every minute `withoutOverlapping()`; heavy imports chunked into many small jobs; no Reverb (polling); cache `database`.
- Mode switch lives only in service providers/bindings (`RuntimeMode` enum); feature code identical.

## 4. Deploy
- **VPS** (Ubuntu 24.04): Nginx + PHP-FPM 8.4, MySQL 8, Redis, Supervisor; zero-downtime deploy script `deploy/deploy.sh` (git pull, composer install --no-dev, npm ci && npm run build, migrate --force, optimize, horizon:terminate, reverb restart). GitHub Actions workflow for CI and optional deploy.
- **cPanel**: PHP 8.3/8.4 via MultiPHP, document root → `public` (or symlink `public_html` → `public`), `storage:link`, cron entry, build assets locally/CI and upload `public/build` (no Node on server), `.env` minimal; documented step-by-step in `docs/RUNBOOK.md` with screenshots placeholders replaced by exact menu paths text.
- Health endpoint `/up` + `/health` (auth) showing DB, queue lag, scheduler heartbeat, provider health.

## 5. Observability
Structured JSON logs (daily), Sentry optional, Pulse (vps), platform System Health screen (queue sizes, failed jobs with retry, scheduler heartbeat, wake-up lag, outbox lag, provider status).
