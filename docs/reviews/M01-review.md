# M01 — Foundation review

Walk of `docs/spec/01-foundation-tenancy-auth.md` line by line, plus the M01 parts of specs 18, 20,
21, 23 and 24 and every M01 task in `22-build-plan.md`. Each requirement → implementation → test.
Status: ✅ done · ➡️ carried forward to the named task (listed in `docs/PROGRESS.md`).

## Spec 01 §2–3 Concepts and tables

| Requirement | Implementation | Tests |
|---|---|---|
| Platform area, separate `platform` guard | `config/auth.php` guard `platform`, `app/Domain/Platform/Models/PlatformUser.php`, `routes/platform.php` | `Platform/PlatformAreaTest` › keeps platform and tenant guards separate |
| `tenants` table (slug, name, business_type_key, status enum, plan_id, timezone, onboarding_state, trial/suspended/closed, data_region, soft deletes) | `database/migrations/2026_12_01_000100_create_tenancy_tables.php`, `Tenancy/Models/Tenant.php`, `Tenancy/Enums/TenantStatus.php` | `Tenancy/TenancyModelsTest` › creates tenants…, knows tenant lifecycle transitions |
| `business_type_key` FK → `business_types.key` | validated as a key now; `business_types` table and FK arrive with packs | ➡️ M03-T01 (D-019) |
| `branches` (code unique per tenant, geo, timezone inherit, default, active, attributes, soft deletes) | same migration, `Tenancy/Models/Branch.php` | `TenancyModelsTest` › single default branch, unique codes per tenant |
| `users` (ULID, phone, 2FA cols, locale, avatar, last login, status, soft deletes) | `0001_01_01_000000_create_users_table.php`, `app/Models/User.php` | `Core/ModelConventionsTest`, `WorkspaceSwitchingTest` › blocks disabled users |
| `tenant_user` (owner, title, branch_ids, status, invited/joined/last_active, preferences) | tenant_user migration, `Identity/Models/Membership.php` | `WorkspaceSwitchingTest` › records membership activity…, knows branch restrictions |
| `user_invitations` (role_names, branch_ids, token_hash, expiry, accepted, invited_by) | `Identity/Models/Invitation.php`, `Identity/Actions/InviteUser.php`, `AcceptInvitation.php` | `Identity/InvitationsTest` (all 7 cases) |
| `platform_users` (role, status, 2FA) | platform tables migration, `PlatformRole`, `PlatformAbility` | `PlatformAreaTest` › signs operators in with password and TOTP, enforces platform roles |
| `plans` (key, name, description, limits json, price minor units, currency, period, public, sort) | `Platform/Models/Plan.php`, `PlanController`, `pages/platform/plans` | `PlatformAreaTest` › manages plans and refuses deleting plans in use |
| Permissions: code registry, `remindwise:permissions-sync`, translatable labels | `Identity/Permissions/{PermissionRegistry,CorePermissions,SyncPermissions}`, `permission_labels` | `Identity/PermissionsTest` › syncs…, keeps customised labels…, rejects malformed |
| Initial permission set (34 keys) | `CorePermissions.php` | `PermissionsTest` › syncs the registered permissions |
| Roles are tenant data, teams mode | spatie teams (`tenant_id`), `Identity/Models/Role.php` | `PermissionsTest` › scopes roles and permissions to the tenant |
| Business packs seed default roles | packs | ➡️ M03 (pack apply) |

## Spec 01 §4 Tenant resolution

| Requirement | Implementation | Tests |
|---|---|---|
| Mode `subdomain | path` from setting | `TenancyResolutionSettings` contract (config fallback, Settings in M02), `IdentifyTenantFromHost` | `TenantResolutionTest` › resolves subdomains…, ignores subdomains in path mode |
| Path `/t/{slug}`; subdomain `{slug}.{root}` | `bootstrap/app.php`, `ResolveTenant`, `TenantHostResolver` | `TenantResolutionTest` › resolves tenants from the path… |
| Custom domains table + DNS TXT verification | `TenantDomain`, `VerifyTenantDomain`, `DnsResolver`, `TenantDomainController`, `pages/domains`, `remindwise:domains-verify` (hourly) | `Tenancy/CustomDomainsTest` (6 cases), `TenantResolutionTest` › resolves verified custom domains only |
| Sets `CurrentTenant`, permission team id, timezone context (not global) | `CurrentTenant::set/onChange/timezone()`, `TenancyServiceProvider` listeners, `Clock` | `TenantResolutionTest`, `TenantAwareJobsTest` › adds the tenant id to the log context |
| Tenant default locale | user locale today (`SetLocale`) | ➡️ M02-T09 (localisation settings) |
| Jobs carry tenant and restore it (`TenantAware`) | `TenantQueuedJob`, `TenantAware`, Laravel Context | `TenantAwareJobsTest` › restores the dispatching tenant…, fails when the tenant no longer exists |

## Spec 01 §5 Auth features

| Requirement | Implementation | Tests |
|---|---|---|
| Login, remember me, rate limit from settings | Fortify + `FortifyServiceProvider` limiter from `SecuritySettings` | `Auth/AuthenticationTest`, `SecurityPolicyTest` › throttles logins… |
| 2FA TOTP + recovery codes; enforcement per role | Fortify 2FA, `RequireTwoFactor` (`tenant.2fa`) | `Auth/TwoFactorChallengeTest`, `PermissionsTest` › forces two-factor for configured roles |
| Passkeys (optional sign-in) | starter-kit passkeys (D-004), `settings/security` page | `Settings/SecurityTest` |
| Password policy from settings | `PasswordPolicy` → `Password::defaults()` | `SecurityPolicyTest` › builds the password rule… |
| Session timeout, log out other devices, sessions list | `ApplySessionLifetime`, `BrowserSessionController`, `components/browser-sessions.tsx`, session-expiry modal + `/session/keepalive` | `SecurityPolicyTest` › applies the session lifetime…, lists, revokes and logs out other sessions; `SessionKeepaliveTest` |
| Invitations with role + branches | `InviteUser`, `InvitationController`, `pages/users`, `pages/auth/accept-invitation` | `InvitationsTest` |
| Invitation mail via editable template `system.user_invite` | Laravel mail notification `UserInvited` today | ➡️ M07 (email channel + templates) |
| Tenant switcher, last tenant remembered | `WorkspaceController`, `tenant-switcher.tsx`, `users.last_tenant_id` | `WorkspaceSwitchingTest` › lets a multi-workspace user choose and remembers… |
| Impersonation: reason, time-boxed, audited, red banner, `impersonated_by` on every action | `StartImpersonation`, `TrackImpersonation`, `impersonation-banner.tsx`, Context `impersonated_by` | `ImpersonationTest` (4 cases), `AuditTrailTest` › tags actions performed during impersonation |

## Spec 01 §6 Screens

| Screen | Implementation | Tests |
|---|---|---|
| `/login`, `/two-factor-challenge`, `/forgot-password`, `/reset-password`, `/invitations/{token}` | Fortify views in `pages/auth/*` | `Auth/*Test`, `InvitationsTest` |
| Users: list, invite, edit roles/branches, disable, resend | `pages/users/index.tsx`, `UserController`, `InvitationController` | `InvitationsTest` › lists members…, resends… |
| Roles: list, create, matrix grouped by module with select-all, clone | `pages/roles/*`, `components/forms/permission-matrix.tsx` | `RoleManagementTest` (6 cases), Vitest `permission-matrix-state.test` |
| Branches: CRUD, map pin, default branch | `pages/branches/index.tsx`, `LocationPicker` | `BranchManagementTest` (4 cases) |
| My profile: details, password, 2FA, passkeys, sessions | `pages/settings/{profile,security}` | `Settings/ProfileUpdateTest`, `Settings/SecurityTest`, `SecurityPolicyTest` |
| My profile: notification prefs | — | ➡️ M04 (first staff notifications: tasks, mentions) |
| Platform: Tenants (list, create, suspend, impersonate, plan, usage) | `pages/platform/tenants/index.tsx` (members/branches usage; message usage with wallet) | `PlatformAreaTest` › lists tenants with usage…, suspends…; `ImpersonationTest` |
| Platform: Plans, Platform users | `pages/platform/{plans,users}` | `PlatformAreaTest` › manages plans…, manages platform users… |
| Platform: Business packs / Global providers / Platform settings | — | ➡️ M03 / M06–M07 / M02-T07 |
| Platform: System health (queues, heartbeat, failed jobs) | `pages/platform/system/index.tsx`, `Ops/*` | `SystemHealthTest`, `HealthChecksTest`, Vitest `system.test.ts` |

## Spec 01 §7 Audit

| Requirement | Implementation | Tests |
|---|---|---|
| user/role/branch changes, login success/failure, 2FA changes, impersonation start/stop, tenant status | `Audited` trait, `AuditAuthenticationEvents`, `Audit::record()` call sites | `AuditTrailTest` (7 cases) |
| Viewer with filters (actor, subject type, event, date) and JSON diff | `components/data/audit-log.tsx`, `audit-diff.tsx`, tenant `/audit`, `/platform/audit` | `AuditTrailTest` › shows the audit viewer with filters…, restricts the audit viewers; Vitest `audit-diff-state.test` |

## Spec 01 §8 Acceptance

| Requirement | Tests |
|---|---|
| Cross-tenant access to any tenant model → 404, shared dataset over every model | `Security/TenantIsolationTest` (dataset from `tests/Support/TenantModelCatalog.php`, plus "every tenant_id table uses BelongsToTenant" and "every model has a factory") |
| User in two tenants sees only the active tenant's data and permissions | `WorkspaceSwitchingTest` › keeps a user in two tenants scoped…; `PermissionsTest` › scopes roles… |
| Branch-restricted user can't list other branches' records | membership restriction + active branch: `WorkspaceSwitchingTest` › knows branch restrictions, `ShellFeaturesTest` › selects the active branch…; record listing ➡️ M04 (records are the first branch-scoped lists) |
| Impersonation fully logged and bannered | `ImpersonationTest`, `AuditTrailTest` |

## Spec 20 (M01 scope) — scheduler, queues, runtime modes, health

| Requirement | Implementation | Tests |
|---|---|---|
| One cron line; schedule in `routes/console.php`; withoutOverlapping, onOneServer (vps) | `routes/console.php` | `SystemHealthTest` › schedules the heartbeat and the shared-mode worker |
| `remindwise:heartbeat` every minute | `Console/Commands/HeartbeatCommand.php`, `system_heartbeats` | `HealthChecksTest` › records/grades the heartbeat |
| Housekeeping daily (`queue:prune-failed`, `model:prune`, cache tags on vps) | `routes/console.php`; `sanctum:prune-expired` joins with Sanctum | ➡️ M16 (API tokens) |
| Queue names; shared mode drains database queue each minute | `config/remindwise.php` `queues`, schedule | same test |
| Runtime mode switch in bindings only | `RuntimeMode`, `RuntimeServiceProvider` | `RuntimeBindingsTest`, `RuntimeModeTest` |
| `/up` + `/health` (auth) with DB, queue lag, heartbeat (provider health later) | `HealthController`, tagged `HealthCheck`s | `SystemHealthTest` › /health cases; provider check ➡️ M06 |
| VPS deploy script, Supervisor configs, Nginx | `deploy/deploy.sh`, `deploy/supervisor/*`, `deploy/nginx/remindwise.conf` | shellcheck in CI |
| Structured JSON logs with tenant + correlation id | `config/logging.php` `structured`, `AssignCorrelationId` | `TenantAwareJobsTest` › assigns and echoes correlation ids |
| System Health screen: queue sizes, failed jobs with retry, heartbeat (wake-up/outbox lag, provider status later) | `pages/platform/system` | `SystemHealthTest`; extra checks ➡️ M08/M11/M06 via the `HealthCheck` tag |

## Spec 24 (M01 scope) — cPanel deployment

| Requirement | Implementation | Tests |
|---|---|---|
| §1 `remindwise:doctor` (PHP, extensions, ini, writable, storage link, heartbeat, backlog, key, DB, timezone, outbound HTTPS) | `DoctorCommand`, `Ops/Doctor/*`, `OutboundEndpoints` tag | `Ops/CommandsTest` (doctor + requirement cases) |
| §2 releases / shared / current layout | `remote-deploy.sh` | `RemoteDeployScriptTest` |
| §3 deploy-cpanel.yml: build once, smoke tests, package, ssh/cpanel_git/ftp, health check, rollback, deployment status, release notes | `.github/workflows/deploy-cpanel.yml`, `deploy/cpanel/package.sh`, `.cpanel.yml` | actionlint; packaging verified on a synthetic tree and on the real release |
| §4 remote-deploy.sh steps 1–10 incl. OPcache reset endpoint | `deploy/cpanel/remote-deploy.sh`, `POST /_ops/opcache-reset` | `RemoteDeployScriptTest` (6 cases), `DeployHookTest` › resets OPcache… |
| §5 deploy hook: token, IP allowlist, rate limit, lock, JSON log, disabled without token | `routes/ops.php`, `VerifyDeployToken`, `ActivateRelease` | `DeployHookTest` (9 cases) |
| §6 cron line, heartbeat older than 3 min warns | `CronLine`, `SchedulerCheck`, `ops.heartbeat_stale_minutes` | `CommandsTest` › builds the cron line…; `HealthChecksTest` › grades the scheduler… |
| §7 first-time setup in RUNBOOK with exact menu names; `remindwise:install` | `docs/RUNBOOK.md` §6, `InstallCommand` | `CommandsTest` › install cases |
| §8 shared-hosting constraints: cron-driven workers, database drivers, polling, dompdf, no Node, storage symlink fallback | schedule worker, `RuntimeMode`, `useLive`, `/storage/{path}` fallback | `RuntimeBindingsTest`, `DeployHookTest` › serves public files… |
| §8 chunked imports/campaigns/exports | those modules | ➡️ M04 / M08 / M15 |
| §9 cPanel-like container e2e; rollback < 30 s | `deploy/cpanel/test-env/*`, `.github/workflows/cpanel-e2e.yml` | `run-e2e.sh` (CI); same flow exercised on the VM; scheduled SMS, wake-up and DLR assertions ➡️ M06/M08/M11 |

## Specs 18 and 23 (M01 scope) — UI system and components

| Requirement | Implementation | Tests |
|---|---|---|
| Theme tokens from settings: OKLCH scales, dark mode, density, radius, fonts | `Support/Theme/*`, `ThemeServiceProvider`, `resources/css/app.css` | `ThemeTokensTest`, `ThemeRenderingTest` |
| §1 foundation components + `/dev/components` gallery | `components/foundation/*`, `pages/dev/components.tsx` | Vitest `foundation.test.tsx`, `multi-select.test.ts`, `ComponentGalleryTest` |
| §2 layout: AppShell, Sidebar (favourites), Topbar, CommandPalette (prefixes, recent, search), PageHeader, SplitView, NotificationsBell, QuickCreate, branch switcher, mobile tab bar | `components/layout/*`, `app-sidebar.tsx` | Vitest `layout.test.ts`, `ShellFeaturesTest` |
| §2 WalletChip | — | ➡️ M14-T04 |
| §7–8 PageLoader, OfflineBanner, SessionExpiryModal, ImpersonationBanner, `Can`, live transport hook | `components/system/*`, `impersonation-banner.tsx`, `hooks/use-live.ts` | Vitest `system.test.tsx`, `SessionKeepaliveTest` |
| §8 `FeatureGate`, `useSetting`, `useFeature` | — | ➡️ M02-T05/T07 (Settings + Pennant) |
| §8 `Term`, `useTerm` | — | ➡️ M03-T02 (terminology) |
| Hooks: useTenant, useBranch, useDebounce, useHotkeys, useInfiniteInertia, useOptimistic, useFilters, useSelection, useClipboard, useMediaQuery, useLocalDraft | `hooks/*` | Vitest `system.test.tsx`, `layout.test.ts` |
| UI chrome via `lang/*.json` (en + sw) | `lang/en.json`, `lang/sw.json`, `lib/i18n.ts` | `TranslationFilesTest` |
| Responsive ≥ 360 px, dark mode, no console errors | every M01 page | Playwright click-throughs at 1280 and 375 px recorded in the task commits |

## Build plan M01 tasks

All tasks T01–T24 are ticked in `docs/PROGRESS.md`, each with its own commit and tests. Gaps the
review found and closed in this pass: custom-domain verification flow (commit
`feat(tenancy): custom domains with DNS TXT verification`). Gaps found during the deploy work and
fixed in their task commits: first-deploy migrations without `--isolated`, config-cache refresh
after `install` generates the key, VCS directories excluded from release archives.

## Quality gates

`scripts/check-all.sh` green at the last commit: Pint, Rector, Larastan level 8, forbid-literals,
Pest (233 tests), tsc, ESLint, Prettier, Vitest (45 tests), `npm run build`. GitHub Actions cannot
start jobs on this account (billing lock, see "Needs human" in `docs/PROGRESS.md`); the same gates
run locally before every commit.
