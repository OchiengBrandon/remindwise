# Architecture

This document describes how the platform is put together as built. The product rules live in
`CLAUDE.md`; module behaviour lives in `docs/spec/*.md`; individual choices are recorded in
`docs/DECISIONS.md` (referenced below as D-nnn).

## 1. Principles in code

| Rule | How the code enforces it |
|---|---|
| Engine vs data | Business wording, fields, menus, workflows, providers, prices… are rows read through services (`Settings`, `Meta`, `Terminology`, `Catalog`). Code holds engines only. `scripts/forbid-literals.php` fails the lint step when deny-listed domain literals appear in PHP/TSX. |
| Bootstrap-only `.env` | `config/remindwise.php` holds infra wiring and *fallback* defaults. Each fallback sits behind a contract (`SecuritySettings`, `ThemeSettings`, `OpsSettings`, …) whose config implementation is replaced by the Settings service in M02 (D-016). |
| Tenant isolation | Every tenant-owned model uses `BelongsToTenant` (global `TenantScope` + automatic `tenant_id`, D-011). Writing a model into another tenant throws `TenantMismatch`. |
| Auditable | `Audited` trait + `Audit::record()`; every entry carries tenant, causer, impersonator, IP and correlation id (D-021). |
| Observable | `AssignCorrelationId` stamps each request; Laravel Context carries `correlation_id`, `tenant_id`, `impersonated_by` into logs and queued jobs; logs are daily JSON (D-012). |
| Same code on cPanel and VPS | `RuntimeMode` (`REMINDWISE_RUNTIME_MODE=shared|vps`) switches bindings only: queue/cache drivers, live transport (Reverb vs polling), PDF engine (Browsershot vs dompdf, D-008), scheduler worker (D-009). |

## 2. Request lifecycle

```
HTTP request
 ├─ AssignCorrelationId           (global, first)   X-Request-Id in/out, Context correlation_id
 ├─ IdentifyTenantFromHost        (global)          custom domain / subdomain → rewrite to /t/{slug}/…
 └─ web group
     ├─ ApplySessionLifetime      (prepend)         security.session_lifetime → session config
     ├─ StartSession, CSRF, …     (framework)
     ├─ HandleAppearance, TrackImpersonation, SetLocale, HandleInertiaRequests, AddLinkHeaders
     └─ tenant routes: auth:web → tenant (ResolveTenant, before SubstituteBindings)
                         → tenant.member (EnsureTenantMember) → tenant.2fa (RequireTwoFactor)
```

* **Canonical URLs** are path based: `/t/{tenant}/…` (D-010). Subdomains and custom domains are
  rewritten to the same routes, so one route table serves all resolution modes.
* `ResolveTenant` sets `CurrentTenant`; listeners then set the permission team id, the Context
  `tenant_id`, and reset the cached membership. It forgets the tenant on terminate so long-lived
  workers and tests never leak context.
* Route-model binding runs *after* tenant resolution (middleware priority), so a bound model from
  another tenant is a 404, never a leak.
* Wayfinder generates typed route helpers; the frontend keeps the `{tenant}` URL default in sync on
  every Inertia navigation (`lib/tenant-url-defaults.ts`).

## 3. Back-end layout

```
app/
  Domain/<Module>/
    Models/ Actions/ Services/ Support/ Data/ Events/ Listeners/ Jobs/ Policies/
    Enums/ (engine states only) Contracts/ Checks/ Http/{Controllers,Requests,Middleware}
  Http/Middleware/            cross-cutting web middleware (Inertia, appearance, locale)
  Console/Commands/           artisan commands (auto-discovered)
  Providers/                  one provider per module + runtime/theme/audit wiring
  Support/{Clock,Money,Runtime,Live,Pdf,Theme,Observability,Facades}
```

Modules present after M01:

| Module | Responsibility |
|---|---|
| `Tenancy` | `Tenant`, `Branch`, `TenantDomain`; `CurrentTenant`; host identification; `BelongsToTenant`/`TenantScope`; `TenantQueuedJob` + `TenantAware` job middleware. |
| `Identity` | Global users, `Membership` (tenant_user, branch restriction, owner flag), invitations, roles & permission matrix (spatie teams mode, `PermissionRegistry`, D-017), 2FA enforcement, password policy, browser sessions, workspace switcher, global search, preferences. |
| `Platform` | Separate `platform` guard and `PlatformUser`; `PlatformRole` → `PlatformAbility`; tenants, plans, operators, impersonation. |
| `Audit` | Activity model, `Audited`, `Audit::record()`, authentication listeners, tenant and platform audit viewers. |
| `Notifications` | In-app notifications stored per tenant (`TenantDatabaseChannel`), bell + list. |
| `Ops` | Scheduler heartbeat, health-check registry, `/health`, System Health screen, failed-job tools (D-024). |

Conventions: controllers stay thin (≤ 40 lines) and delegate to single-purpose Actions; FormRequests
validate; Policies and `platform.can` middleware authorise; IDs are ULIDs; money is integer minor
units + currency (`Support/Money`); time is stored in UTC and computed through the mockable `Clock`.

## 4. Identity & authorisation

* **Users are global**; a user joins tenants through memberships (D-013). `Gate::before` lets workspace
  owners pass every check; everyone else goes through spatie roles scoped to the tenant (team key
  `tenant_id`).
* Permissions are code-registered (`CorePermissions`, later each module registers its own) and
  synchronised with labels into the DB by `remindwise:permissions-sync`; roles and their permission
  maps are tenant data edited in the matrix UI.
* The platform area is a different guard with its own 2FA and session; operators never hold tenant
  permissions. Impersonation signs the operator in as a tenant user on the web guard while
  `TrackImpersonation` tags every request and audit row (D-020).

## 5. Queues, scheduler and jobs

* Queue names (priority order): `critical, workflows, sms, email, default, integrations, imports, reports`.
* **vps**: Redis + Horizon (three supervisors), Reverb, Pulse. **shared**: database queue drained by
  the scheduler every minute (`queue:work database --stop-when-empty --max-time --tries`).
* Every tenant job extends `TenantQueuedJob`; the dispatching tenant travels in the dehydrated
  Context and `TenantAware` restores it in the worker (and fails the job if the tenant is gone).
* `routes/console.php` holds the schedule. All events run `withoutOverlapping()` (and
  `onOneServer()` on vps). `remindwise:heartbeat` writes `system_heartbeats.scheduler` each minute.

## 6. Health and observability

* `/up` — framework liveness probe (no auth).
* `/health` — JSON report from every tagged `HealthCheck`; 503 when any check fails; operator
  session or bearer token (`ops.health_token`, falling back to `DEPLOY_HOOK_TOKEN`).
* `/platform/system` — checks, per-queue size and lag, failed jobs with retry/delete (audited).
* Logs: `storage/logs/remindwise.json-YYYY-MM-DD.log` (14 days), one JSON object per line with `correlation_id`,
  `tenant_id`, `impersonated_by` where present.

## 7. Front end

* Inertia + React 19 + TypeScript strict; pages under `resources/js/pages`, layouts chosen by page
  path in `app.tsx` (`platform/*` → platform layout, `settings/*` → app + settings, `auth/*` → auth).
* Component library: `components/ui` (shadcn/Radix, generated), `components/foundation` (inputs,
  display, states), `components/layout` (page header, split view, command palette, notifications,
  quick create, branch switcher, mobile tab bar), `components/system` (page loader, offline banner,
  session-expiry modal, `Can`), `components/data`, `components/forms`.
* Shared props: auth, tenant + workspaces, permissions (`can`), branches, runtime/live transport,
  translations (UI chrome from `lang/en.json` + `lang/sw.json`), impersonation, operator.
* Theme: branding colours are converted server-side to OKLCH scales and emitted as CSS variables
  after the bundle (D-022); density and default appearance are data attributes.
* Live updates: `useLive` hides the transport (Reverb on vps, Inertia polling on shared).

## 8. Testing & quality gates

* Pest (parallel, MySQL `remindwise_test`), Vitest + Testing Library (jsdom), Playwright click-through.
* `composer lint` = Pint + Rector (dry run) + Larastan level 8 + forbid-literals;
  `composer test`; `npm run check` = tsc + ESLint + Prettier check + Vitest; `npm run build`.
* `scripts/check-all.sh [--fix]` runs every gate locally; CI (`.github/workflows/ci.yml`) runs them
  on PHP 8.3/8.4 × MySQL 8.0/MariaDB 10.6 plus a frontend and dependency-audit job.
