# Architecture & Implementation Decisions

Each entry: date · context · decision · consequences. Newest at the bottom of each milestone section.

## M01 — Foundation

### D-001 · Starter kit ships Inertia 3 (spec says Inertia 2)
- **Context:** CLAUDE.md §2 names "Inertia 2 + React 19". The official Laravel 13 React starter kit (`laravel/react-starter-kit@dev-main`, Dec 2026) ships `inertiajs/inertia-laravel ^3` and `@inertiajs/react ^3`.
- **Decision:** Use Inertia 3 as shipped by the official kit. The spec's intent ("official Laravel React starter kit") wins over the pinned major.
- **Consequences:** Deferred props, partial reloads, prefetch and polling used by later specs are all available in v3.

### D-002 · Standard Vite + ESLint + Prettier + Vitest instead of the kit's `vite-plus`
- **Context:** The kit now uses the `vite-plus` (`vp`) meta-toolchain. CLAUDE.md §2 requires ESLint, Prettier, Vitest and `tsc --noEmit`.
- **Decision:** Replaced `vite-plus` with Vite 8, ESLint 9 (typescript-eslint, react, react-hooks), Prettier 3 (+ tailwind plugin) and Vitest 5 (jsdom + Testing Library). `npm run check` = tsc + eslint + prettier --check + vitest.

### D-003 · Self-hosted variable fonts (Inter, Geist) via @fontsource
- **Context:** The kit downloads fonts from fonts.bunny.net at build time. Spec 18 lets tenants pick Inter or Geist; cPanel builds run in CI, and privacy rules discourage third-party font CDNs.
- **Decision:** `@fontsource-variable/inter` and `@fontsource-variable/geist` bundled by Vite; the active family is a CSS variable (`--app-font`) set from the `branding.font_family` setting.

### D-004 · Starter-kit auth features kept: 2FA, passkeys, password confirmation. Registration & email verification removed
- **Context:** Remindwise users join through invitations (spec 01 §5) or are created by the platform/onboarding flow; public self-registration is not in the spec screens list.
- **Decision:** Ran the kit's feature installer with `2fa, passkeys, password-confirmation`. Invitation acceptance verifies email ownership, so Fortify email verification is not needed.

### D-005 · Pest 4 with PHPUnit 12; tests run on MySQL
- **Decision:** `pestphp/pest ^4` + `pest-plugin-laravel`. `phpunit.xml` defaults to MySQL `remindwise_test` (overridable via env) so behaviour matches production; parallel runs use `remindwise_test_N` databases. A `Smoke` test suite exists for the deploy pipeline (spec 24 §3.4). Architecture tests enforce strict types, no debug calls and no `env()` outside config.

### D-006 · Proxy-safe composer installs in cloud sessions
- **Context:** The Claude Code cloud egress proxy rejects GitHub zipball downloads.
- **Decision:** `scripts/composer-install.sh` tries a normal dist install, then falls back to git sources, seeds dist-only packages (phpstan) into composer's cache from git, and prunes `export-ignore` paths so `vendor/` matches dist archives. CI and production use plain `composer install`.

### D-007 · `.env.example` limited to bootstrap keys (+ APP_DEBUG)
- **Decision:** Only the keys allowed by CLAUDE.md §1 plus `APP_DEBUG` (framework error display, infra-level). Mail, branding, product name etc. are DB settings.

### D-008 · One PDF library for both runtime modes: spatie/laravel-pdf v2
- **Context:** CLAUDE.md §2 lists spatie/laravel-pdf (Browsershot) for vps and barryvdh/laravel-dompdf for shared.
- **Decision:** spatie/laravel-pdf v2 ships both a Browsershot and a DomPDF driver behind one builder, so `barryvdh/laravel-dompdf` is not needed. `App\Support\Pdf\PdfRenderer` is bound by `RuntimeServiceProvider` with the driver from `RuntimeMode` (`browsershot` on vps, `dompdf` on shared). DomPDF remote fetching stays disabled (SSRF).

### D-009 · Runtime mode resolution
- **Decision:** `config/queue.php`, `cache.php`, `broadcasting.php` and `laravel-pdf.php` derive their defaults from `REMINDWISE_RUNTIME_MODE` (explicit `QUEUE_CONNECTION`/`CACHE_STORE` still win so tests can use `sync`/`array`). `App\Support\Runtime\RuntimeMode` exposes the mapping; only providers/bindings read it. The frontend receives `runtime.live.transport` (reverb|polling) as a shared prop.
- Horizon runs three supervisors (critical; workflows+sms+email; default+integrations+imports+reports) in vps mode.

### D-010 · One canonical route shape for every tenant resolution mode
- **Context:** Spec 01 §4 allows subdomain, path (`/t/{slug}`) and verified custom domains, chosen at runtime by a platform setting.
- **Decision:** Tenant routes are registered once under `/t/{tenant}`. A global `IdentifyTenantFromHost` middleware rewrites host-identified requests (custom domain first, then `{slug}.{root_domain}` in subdomain mode) to that canonical path; `ResolveTenant` (route middleware `tenant`) loads the tenant, rejects inaccessible ones (403), sets `CurrentTenant`, hides the route parameter and, for host-identified requests, strips the prefix from generated URLs via `URL::formatPathUsing`. Global paths (auth, platform, webhooks, API…) are never rewritten.
- **Consequences:** Feature code and route names are identical in every mode; switching `tenancy.resolution_mode` needs no redeploy. Until module 02 exists the mode/root domain come from `TenancyResolutionSettings` (config fallback).

### D-011 · Tenant scope is inert without a tenant context
- **Decision:** `TenantScope` filters by `tenant_id` only when `CurrentTenant` is set; platform screens and tenant-iterating commands run without context and use `acrossTenants()` explicitly. Writes with a foreign `tenant_id` while a tenant is active throw `TenantMismatch`; changing `tenant_id` on update always throws.

### D-012 · Tenant context in jobs and logs via Laravel Context
- **Decision:** `CurrentTenant` change listeners write `tenant_id` into Laravel's `Context`; `AssignCorrelationId` (global middleware) writes `correlation_id` (from a valid `X-Request-Id` or a new ULID) and echoes the header. Context is serialised into every queued job payload automatically, and `TenantAware` job middleware (applied by the `TenantQueuedJob` base class) restores the tenant before `handle()`; jobs for deleted tenants fail with `TenantContextLost`. Logs default to the `structured` daily JSON channel, which includes the Context.
- **Gotcha:** dispatch inside `CurrentTenant::runAs()` with `Bus::dispatch()`/`dispatch_sync()` or as a statement — a returned `PendingDispatch` pushes on destruct, after the context was restored.

### D-013 · Users are global, memberships are tenant data
- **Decision:** `users` (ULID) are global accounts; `tenant_user` rows are the `Membership` model (tenant-owned, `BelongsToTenant`) holding status, owner flag, title and branch restriction (`branch_ids = null` = all). Tenant routes run `web, auth, tenant, tenant.member`; `ResolveTenant` is prioritised before `SubstituteBindings` so bound models are tenant-scoped. `EnsureTenantMember` 403s non-members, logs out disabled users, and records `last_active_at` (at most every `activity_touch_minutes`) and `users.last_tenant_id`.
- After sign-in Fortify redirects to `/workspaces`, which opens the last workspace (or the only one) or shows the chooser; `?choose=1` always shows it.
- On global pages (profile, security) the user's last workspace is shared as `tenant` with `in_context = false`, so navigation keeps working.
- Wayfinder's `{tenant}` default is synced from the `tenant` prop (`setUrlDefaults`); client-built URLs use the canonical `/t/{slug}` form, which works on custom domains and subdomains too.

### D-014 · No self-service account deletion
- **Context:** The starter kit lets users delete their own account. Users belong to tenants (data controllers); deleting an owner would orphan a workspace, and erasure is a privacy-centre workflow (spec 17).
- **Decision:** Removed the profile "delete account" action. Admins disable memberships/users; data-subject erasure is handled by the privacy centre (M16).

### D-015 · UI chrome i18n via lang/*.json shared to React
- **Decision:** `lang/en.json` + `lang/sw.json` are shared as the `translations` prop; `useTrans()` returns `__()` for components. A unit test keeps both files' keys identical. Domain words never go through this (terminology, M03).

### D-016 · Security policy through a SecuritySettings contract; sessions always in the database
- **Decision:** Password rules (`Password::defaults()`), login and 2FA throttles, and the session lifetime read `SecuritySettings` (config fallback now; Settings-backed from M02-T09). Sessions use the `database` driver in both runtime modes so the "Browser sessions" list, per-session revoke and "log out other devices" (password-confirmed) always work.
- Per-role 2FA enforcement (`security.require_2fa_roles`) is implemented with roles in M01-T12.

### D-017 · Permissions: code registry + spatie teams (team = tenant)
- **Decision:** `PermissionRegistry` (singleton) collects capabilities from module providers (`CorePermissions` first). `remindwise:permissions-sync` upserts `permissions` and `permission_labels` (en/sw, operator-customisable — customised labels are never overwritten) and deletes permissions no longer registered. spatie/laravel-permission runs in teams mode with `tenant_id` as the team key (ULID columns); `CurrentTenant` changes call `setPermissionsTeamId()`. `Role` extends spatie's model with `BelongsToTenant`, `description`, `pack_key`, `is_locked`.
- Workspace owners (`tenant_user.is_owner`) pass every gate inside their tenant via `Gate::before`.
- `tenant.2fa` middleware enforces `security.require_2fa_roles`.
- Tenant-owned factories default `tenant_id` to the active tenant (`ResolvesTenant`).

### D-018 · Invitations, member access and branches
- **Decision:** `user_invitations` stores only a sha256 of the emailed 64-char token; resending issues a new token (old link dies) and extends the expiry (`security.invitation_ttl_hours`). Inviting an email that already has a pending invite revokes the old one. Accepting: new emails create a verified account (name + password per policy); existing accounts must sign in as the invited email. Acceptance creates/reactivates the membership with branch restriction and syncs roles by name within the tenant.
- The invitation email is a Laravel notification carrying the `system.user_invite` variable set; module 07 swaps rendering to the DB template.
- Members cannot disable themselves; owners cannot be disabled. The default branch can't be deleted, unset or deactivated; the first branch becomes default.
- Branch map pin: Leaflet (lazy chunk) with a configurable tile server (`map.tile_url` fallback → OSM), lat/lng inputs, "use my location".

### D-019 · Platform area
- **Decision:** Separate `platform` session guard over `platform_users` (ULID, role owner|support|billing|readonly, optional TOTP using Fortify's provider/actions). Abilities live in `PlatformRole::can()` (engine enum — operator roles are part of the product, not tenant data) and are enforced by `platform.can:<ability>` route middleware. Routes: `/platform/*`, names `platform.*`; guests are redirected to the matching login page per area.
- Creating a tenant puts it in `onboarding`, optionally on a plan/trial, and sends an owner invitation (`user_invitations.is_owner`). `business_type_key` is validated as a key until `business_types` exists (M03-T01 tightens it to `exists`).
- Plans are platform data (`plans`: name/description en+sw, limits JSON, Money price). Plans in use cannot be deleted; at least one active platform owner must remain.

### D-020 · Impersonation
- **Decision:** Operators with `platform.impersonate` pick an active member, give a reason (≥10 chars) and a duration (≤ `security.impersonation_max_minutes`). An `impersonations` row (platform-owned, marker `PlatformOwned`) records operator, tenant, user, reason, IP, start/expiry/end. The web guard signs in as the user; the session carries the impersonation id. `TrackImpersonation` (web middleware) tags every request's Context with `impersonated_by`/`impersonation_id` (audit + logs), ends the session on expiry, when the operator signs out, or on mismatch. A fixed red banner shows who is acting as whom with a stop button. Impersonated sign-ins don't touch `last_login_*` and skip 2FA enrolment enforcement.
- Tenant routes and workspace routes pin `auth:web` so the default guard is always `web` there.

### D-021 · Audit trail
- **Decision:** spatie/laravel-activitylog **4.x** (5.x requires PHP 8.4; the app must run on 8.3). Custom `Activity` model (ULID, `BelongsToTenant`, `tenant_id = null` for platform events) auto-captures `impersonated_by`, `impersonation_id`, IP and `correlation_id`. Models opt in with the `Audited` trait (only dirty attributes; hidden/secret/bookkeeping attributes excluded). Explicit `Audit::record()` entries cover what model events can't: sign-in/out/failed (masked email), password reset, 2FA changes, role permission syncs, user role changes, user joined, tenant status changes (with reason), impersonation start/end.
- Viewers: tenant `/audit` (`audit.view`) and platform `/platform/audit` (`platform.audit.view`) share one filterable table + drawer with a field-level `AuditDiff`. Retention: `privacy.retention.audit_days` (pruning job in M16).

### D-022 · Theme tokens computed server-side in OKLCH
- **Decision:** `ThemeTokens` converts the branding hex colours to OKLCH (`Oklch` value object: sRGB↔OKLab, gamut clamping by chroma, WCAG luminance/contrast), builds 50–950 scales (fixed lightness stops, bell-shaped chroma), and nudges the primary's lightness until its best foreground reaches 4.5:1. Light and dark variants are emitted as CSS variables in an inline `<style>` after the bundle (no flash, works before JS). Radius, font family (bundled Inter/Geist), density (`data-density="compact"` tightens Tailwind's spacing scale) and the default appearance come from `ThemeSettings` (config fallback → Settings in M02). Semantic success/warning/info colours are design constants in `app.css`.

### D-023 · Component layout
- **Decision:** shadcn/Radix primitives stay in `components/ui/` (generated style, excluded from lint); Remindwise-authored foundation components built on them live in `components/foundation/` (linted, tested). Pure formatting/parsing logic lives in `lib/format/*` with Vitest coverage. `Button` was extended in place to the spec API (primary/xs/md aliases, loading that keeps width, icons, kbd hint, disabled-reason tooltip) and stays backward compatible.

### D-024 · Health checks, heartbeat and /health
- **Decision:** System Health is a registry of `HealthCheck` implementations tagged `remindwise.health_checks` (database, cache, scheduler heartbeat, queue size + oldest-job lag per named queue, failed jobs in a window, storage/disk). `HealthReport` runs them with per-check exception isolation and timing; later modules tag their own (outbox lag M08, wake-up lag M11, provider status M06) without touching the screen. Thresholds come from the `OpsSettings` contract (config fallback → `ops.*` settings in M02).
- The scheduler writes `system_heartbeats.scheduler` every minute (`remindwise:heartbeat`) — a table rather than cache so the heartbeat survives cache flushes and is visible to `doctor`.
- `/health` returns the JSON report (503 if any check fails) to signed-in operators with `platform.health.view` **or** to a bearer token (`ops.health_token`, falling back to the `DEPLOY_HOOK_TOKEN` bootstrap secret so the cPanel deploy pipeline can probe it without another `.env` key). `/up` stays the bare liveness probe.
- Failed jobs are listed from the `database-uuids` failed-jobs table (tenant read from the job's dehydrated Context) and retried/deleted through `queue:retry` / `queue:forget` / `queue:flush`, gated by a new `platform.health.manage` ability (owner, support) and audit-logged.
- Shared mode drains the database queue from the scheduler every minute (`queue:work database --stop-when-empty --max-time --tries`, values from `OpsSettings`); vps mode snapshots Horizon metrics and prunes stale cache tags instead.

### D-025 · Seeder layout
- **Decision:** `database/seeders/Core` holds release-safe catalogue seeders (only add what is missing, never overwrite edits) run by `remindwise:seed --mode=core` on every deploy; `CoreSeeder` is the entry point each module appends to. `database/seeders/Demo/DevelopmentSeeder` creates local sign-ins only in `local`/`testing`. No default plans or prices are seeded: plans are commercial data the platform owner creates in Platform → Plans.
- Horizon's dashboard uses the same rule as System Health (`platform.health.view`, active operator) in every environment.

### D-026 · One activation script for every deploy transport
- **Decision:** `deploy/cpanel/remote-deploy.sh` is the only place that activates a release (link shared `.env`/`storage`, maintenance mode only when `migrate:status --pending` reports work, migrate `--isolated`, permissions sync, `remindwise:seed --mode=core --only-missing`, `optimize`, `storage:link`, atomic `current` switch via `ln -sfn` + `mv -T`, OPcache reset, `queue:restart`, keep five releases). SSH runs it on a tarball (sha256 verified), cPanel Git runs it with `--dir` from `.cpanel.yml`, and the FTP deploy hook (`POST /_ops/deploy`) runs the uploaded release's own copy through `Process` under a cache lock — "in-process" for FTP hosts means started by the web process, because migrations must run with the new release's code, not the code currently serving the hook.
- The hook and `/_ops/opcache-reset` sit in stateless `routes/ops.php` (no session/CSRF) behind `VerifyDeployToken` (404 when `DEPLOY_HOOK_TOKEN` is empty, constant-time bearer check, optional `ops.deploy_hook_ips` CIDR allowlist, throttle). CLI PHP for the hook is `ops.php_cli_binary` or auto-detected next to the FPM binary.
- Public-disk fallback: `GET /storage/{path}` serves files when the host forbids the symlink; the private `local` disk's signed-URL route moved to `/files` so the two never collide.
- VPS: `deploy/deploy.sh` (git clone per release, build on the server, same activation steps, Horizon/Reverb/FPM restart), Supervisor programs in `deploy/supervisor/`, Nginx site in `deploy/nginx/`.

### D-027 · cPanel deploy workflow uses native tools
- **Decision:** `deploy-cpanel.yml` uses `ssh`/`scp`, `lftp` (FTPS mirror) and `curl` against cPanel UAPI instead of the third-party `appleboy/*` and `SamKirkland/FTP-Deploy-Action` actions named in spec 24 §3: same behaviour, no third-party code holding deploy secrets. Release ids are `<UTC timestamp>-<sha>` so lexical order is deploy order (rollback and pruning rely on it). A `first_deploy` input skips the health gate and rollback for the run before `remindwise:install`. The FTP and cPanel Git transports roll back through `POST /_ops/rollback` (same token as the deploy hook). CI lint now runs shellcheck on every shell script; workflows are checked with actionlint locally.

### D-028 · Milestones stack while CI is blocked
- **Decision:** The process merges a milestone only after CI is green. While GitHub Actions cannot start jobs (account billing lock), finished milestones stay open as PRs and the next milestone branches from the previous milestone branch (`m02-settings` from `m01-foundation`, …). Once CI runs, the PRs are merged in order with `--no-ff`, tagged `v0.<nn>.0` and released; later PRs then rebase onto `main` automatically because they contain the earlier history.

### D-029 · Settings storage shape
- **Decision:** `setting_values.scope_id` is a non-null string with `''` for the platform scope (spec says NULL): a NULL would let duplicate platform rows past the `(definition_key, scope_type, scope_id)` unique index on MySQL, MariaDB and PostgreSQL. `Scope` hides the sentinel (`Scope::platform()->id === null`).
- Values carry no `tenant_id`: one table serves platform, tenant, branch and user scopes, and the tenant global scope would hide platform rows. Rows are reached only through the Settings service by explicit `Scope`; tenant isolation is enforced there (a tenant/branch/user scope is only ever built from the current context) and tested in M02-T10.
- History keeps who changed a value as `changed_by_type` (`user` | `platform_user` | `system`) + id, because operators and workspace users live in different tables. History rows are append-only at model level.

### D-030 · Settings service shape and new packages
- **Decision:** `SettingsService` (facade `Settings`, request-scoped) resolves through `ScopedSettings` contexts built from an explicit chain (`Settings::for($tenant, $branch, $user)`) or the request (`Settings::get()` → signed-in user, branch picked in the switcher if the membership allows it, current tenant). Values are loaded per scope once per context, then cast by `SettingCaster` (Time → `LocalTime`, time_range → `TimeRange`, weekdays → `WeekdaySet`, duration → `CarbonInterval`, rrule → `RRule`, keyword_list → uppercase unique list…). `set()` checks `scopes_allowed`, validates through `SettingValidator` (type, `options` choices/min/max/step/regex/nullable, extra `validation.rules`), normalises, writes history + audit in one transaction, and skips no-op writes. `reset()` removes the value at a scope. Storage sits behind `SettingStore` so caching (T03) and encryption (T04) wrap it.
- Packages (resolve on PHP 8.3 / Laravel 13): `rlanvin/php-rrule` ^3.0 (rrule casting, stack table), `propaganistas/laravel-phone` ^6.1 (phone validation, stack table).

### D-031 · Settings cache
- **Decision:** `CachedSettingStore` wraps the database store and is bound per request/job (`scoped`), so its in-memory catalogue never outlives one unit of work. vps uses cache tags (`settings`, `settings:{scope}`) flushed on write; shared mode — and any store without tag support — uses versioned keys `settings:v{n}:{scope}` where a write increments `settings:version:{scope}`, so every process sees the change on its next lookup without deleting keys (old versions expire by TTL, `remindwise.settings.cache_ttl_seconds`). Definitions are cached as raw attribute arrays (Laravel 13 caches refuse to unserialize objects) and invalidated by `SettingDefinition` saved/deleted events.

## Groups: smart groups use the named audience rules (2026-12-02)
Spec 04 §3 ties dynamic groups to a saved list view (`list_view_id`). List views arrive with the
metadata engine; until then a dynamic group stores `rule` = one of the engine's named audiences
(`Audience::ruleKeys()`), evaluated at use time. Bulk and recurring sends address a group as the
audience value `group:<id>`, so schedules keep working when members change.

## Changelog lives at the repository root (2026-12-02)
`docs/` is not shipped in releases, but the in-app *What's new* page reads the changelog on the
server, so it moved from `docs/CHANGELOG.md` to `CHANGELOG.md`. Entries are written for clinic
staff (plain language, no product name; the UI shows the name from settings).

## Integrations runtime (spec 13)
- Connector types are PHP classes tagged `remindwise.integration_connectors`; `remindwise:seed --mode=core` mirrors them into `integration_definitions` on every deploy.
- All outbound calls go through `IntegrationHttp`: settings-driven timeout/retries/backoff, a circuit breaker (`integrations.circuit.*`), SSRF guard (private/reserved IPs refused unless `integrations.http.allow_private_hosts`), and a masked log (`integrations.logs.mask_keys` + every stored credential value is replaced in URLs and errors).
- OAuth2 uses authorisation code + PKCE with a fixed redirect `/integrations/oauth/{definition}/callback`; client id/secret are platform settings (`integrations.google.*`, `integrations.microsoft.*`) so one registered app serves every workspace.
- Staff alerts (Slack, Teams, Telegram) receive every in-app staff notification once (deduplicated by notification id) when "Send staff notifications here" is on.

## UI redesign (shell and theme)
- Desktop navigation is a rail of section icons (Workspace, Messaging, Administration) plus pinned favourites; the active section's pages are pills in the top bar. Phones keep the slide-in full menu and the bottom tab bar.
- The theme now reads `branding.*` from the Settings service (`SettingsThemeSettings`, config fallback when settings are unavailable) and is resolved when the page renders, so a workspace's own colours apply inside it.
- Defaults: light appearance, teal `#00897B` primary, saffron `#E0A526` accent, 16px radius, new `branding.heading_font` (Oswald). The pair passes the colour-blind separation check for charts. A data migration moves only defaults that were never changed.
- Mid-tone brand colours get white text (deepened until 4.5:1); very light ones keep dark text.
- Earlier builds stored "system" as everyone's appearance in the browser; that stale value is cleared once so the workspace default applies. A choice the user makes is kept.

## Email channel, step 1 (spec 07)
- Email providers share `channel_providers` with SMS (`channel = 'email'`); drivers are classes tagged `remindwise.email_drivers` (SMTP, Postmark, Mailgun, Resend, SendGrid, SES, log). API drivers use the HTTP client directly instead of extra SDK packages, so nothing new had to be installed.
- SMTP transports are built per send from the workspace's own row through `EmailTransportFactory` (never a shared mailer), so one workspace's credentials can never send another's mail. A test proves it.
- `QueueMessage` stays the single producer for both channels. Email HTML is stored on the local disk (`email/{tenant}/{Ym}/{message}.html`), not in the database; `email_message_details` keeps the envelope (recipient encrypted).
- Template variables inside email HTML are HTML-escaped; the template's own markup is not.
- Quiet hours apply to email only when `email.respect_quiet_hours` is on (default off).
- DKIM values differ per provider and can't be derived, so the page shows the DKIM host and asks the user to copy the key from their provider; the status still checks the record exists.
- Sending domains are re-checked by `remindwise:email-domains-check` (hourly schedule, acts on domains older than `email.dns.recheck_hours`).
- The consent endpoint takes an optional `channel` (sms|email), default sms.

## Sidebar instead of the icon rail
- The owner found the icon rail + section pills hard to use, so the shell is back to the shadcn sidebar on every screen size: labelled groups, soft-tinted active item, collapsible to icons (`collapsible="icon"`, state kept in the `sidebar_state` cookie). The top bar shows the menu toggle and "Section / Page" instead of pills. Pinned favourites stay as a group at the top of the menu.

## Installable app (PWA)
- `/manifest.webmanifest` and `/sw.js` are stateless routes (routes/ops.php, no session cookie) and in the host passthrough list, so they work on workspace domains too; there the workspace name and colours are used. `pwa.*` settings: on/off, short name, splash colour, update check interval.
- The worker script is a template (`resources/pwa/sw.js`) stamped with a hash of the Vite manifest, so every deploy is a new worker. It is registered only in production builds.
- Privacy: only the offline page, icons and hashed build files are cached. HTML pages and Inertia/API responses are never stored on the device (they can contain patient data); a failed page load falls back to the offline page.
- Updates never take over on their own: a toast offers "Reload", which tells the waiting worker to skip waiting and reloads once it controls the page.
- The offline page is kept in the user's language: the worker is registered as `/sw.js?lang=xx` and re-registered quietly (no update prompt) when the language changes after sign-in.
- Inertia `networkError` is handled globally with a toast so a dropped connection never shows an error screen.
- No PWA package was added: the worker is ~100 lines and plain JS, so nothing extra to keep compatible.

## Instant sending and live screens
- `OutboxKick` replaces direct `DispatchDueMessages` dispatches. Inside a web request (flag set by the global `SendAfterResponse` middleware) and with `messaging.send_immediately` on, the SMS/email dispatchers run in a terminating callback, after the response is flushed (fastcgi/litespeed finish request), so staff don't wait and messages don't wait for the scheduler minute. Elsewhere (queue, commands, setting off) the job is queued as before; the minute scheduler and the dispatcher locks still cover leftovers and overlaps.
- Live screens use change stamps instead of websockets, so shared hosting gets the same behaviour: model hooks (Message, MessageEvent, Conversation, DatabaseNotification) write a new ULID to `live:t:{tenant}:{channel}` / `live:u:{user}:{channel}` (at most once a second per process, the rest flushed after the request/job/command). Pages call `GET /t/{tenant}/live?channels=…` every `notifications.live_check_seconds` (default 3) while visible and reload only the props of a channel whose stamp moved. One shared timer per tab.

## Shell restyle (sidebar + cards)
- Default heading font is now Inter (data migration `2026_12_08_000100_heading_font_inter` changes it only where it was never edited). Capitals, weight and tracking follow the heading font through `--app-heading-transform/-weight/-tracking`; only fonts in `ThemeTokens::CONDENSED_HEADING_FONTS` (Oswald) are drawn in capitals, so a tenant that picks Oswald keeps the old look.
- The fold button sits in the sidebar header on desktop; the top-bar trigger shows on phones only. The account menu moved from the sidebar footer to an avatar in the top bar, and the footer gained a direct Sign out.

## Provider batch limits, bulk retry, live balance
- Onfon refuses requests with more numbers than the account's `message_parameters` limit (20 by default). The driver default `batch_size` is 20 (data migration lowers saved providers above 20). When a refusal names a limit (`batch_limit_pattern` in provider config), `SendResult::batchLimit` carries it; the dispatcher saves it as the provider's `batch_size` and re-sends the same messages at once in smaller batches (one re-split, no attempt counted).
- "Retry all failed" (`RetryFailedMessages`) re-queues failed/rejected/expired/unknown outbound SMS matching the log's category/send filters, logs a `retry` event per message, audits the bulk action and kicks sending.
- Balance: `ProviderBalance` asks the provider after each successful send batch (forced) and when a page polls the `balance` live channel and the figure is older than `messaging.balance_refresh_seconds` (30); a 3-second per-provider lock stops duplicate calls. Saving the balance moves the `balance` live stamp, so the dashboard reloads just the provider card.

## Providers without delivery reports
- No Onfon v1 endpoint to pull delivery status could be confirmed (official docs host unreachable; the third-party SDK shows only a push `dlr-url` on another API surface). So provider config gets `dlr_mode` (`callback` | `none`, switch on the providers page) and `callback_url_field` (empty by default: when the account accepts a DLR URL per request, set the body field name and the URL is sent with every message).
- `dlr_mode = none`: accepted messages are stored as `sent` (not `submitted`), they don't count as awaiting a report, and switching it off moves messages still `submitted` for that provider to `sent` (audited).

## "Not received" and deleting failed messages
- A send is a `batch_id`. "Never got it" = a message of that send not in submitted/sent/delivered, with no reached outbound message to the same number carrying the same text (any send) or any text from a re-send of this send (`source_type = resend`, `source_id = batch`). Compared in SQL on `to_address_hash` + `body_rendered` (not encrypted).
- "Send again" is a new bulk send (SendBulk with `resend_of`) to those recipients with the edited text, so consent/opt-out checks, idempotency and personalisation work as for any send; needs `messages.send_bulk`.
- "Delete all failed" hard-deletes exactly the Failed set "Retry all failed" would take (same filters), timelines cascade, count audited; needs the new `messages.delete` permission (owners have it; other roles get it in Roles).

