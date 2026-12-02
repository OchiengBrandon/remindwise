# 01 — Foundation, Tenancy, Auth, Roles

## 1. Purpose
Multi-tenant base: platform operator manages tenants; each tenant (a business) has branches, users, roles. Everything else depends on this module.

## 2. Concepts
- **Platform** — the operator running Remindwise (`/platform` area). Platform users are separate from tenant users (guard `platform`).
- **Tenant** — a business (e.g. "Eldoret Eye Centre"). Holds settings, business pack, wallet.
- **Branch** — physical location of a tenant. Records can be branch-scoped; users can be limited to branches.
- **User** — a person; may belong to several tenants with different roles.

## 3. Tables

### `tenants`
| col | type | notes |
|---|---|---|
| id | ulid pk | |
| slug | string(60) unique | used in subdomain/path |
| name | string | |
| business_type_key | string fk→business_types.key | |
| status | string | `onboarding, active, suspended, closed` (engine enum `TenantStatus`) |
| plan_id | ulid fk→plans nullable | |
| timezone | string | copied from settings at creation; settings remain source of truth |
| onboarding_state | json | wizard progress |
| trial_ends_at, suspended_at, closed_at | timestamp null | |
| data_region | string null | future |
| timestamps, soft deletes | | |

### `branches`
`id, tenant_id, code (unique per tenant), name, phone, email, address_line, town, county, latitude, longitude, map_url, timezone null (inherits), is_default, is_active, attributes json, timestamps, soft deletes`

### `users`
`id, name, email unique, phone (E.164) null, password, two_factor_secret (enc), two_factor_recovery_codes (enc), two_factor_confirmed_at, locale, avatar_path, last_login_at, last_login_ip, status (active|disabled), timestamps, soft deletes`

### `tenant_user`
`id, tenant_id, user_id, is_owner, title, branch_ids json null (null = all), status (invited|active|disabled), invited_by, invited_at, joined_at, last_active_at, preferences json`

### `user_invitations`
`id, tenant_id, email, role_names json, branch_ids json, token_hash, expires_at, accepted_at, invited_by`

### `platform_users`
`id, name, email, password, 2FA cols, role (owner|support|billing|readonly), status`

### `plans` (platform data)
`id, key, name, description, limits json (users, branches, patients, monthly_sms_included, email_included, workflows, api_access bool, integrations json), price_minor, currency, billing_period, is_public, sort_order`

### Permissions (spatie, teams mode with `team_id = tenant_id`)
- **Permissions** are capabilities the code checks; registered by each module via `PermissionRegistry::register('patients.view', group: 'records', label_key: 'perm.patients.view')`. A sync command `remindwise:permissions-sync` writes them to the DB (labels translatable via `permission_labels` table).
- **Roles** are tenant data. Business packs seed default roles + matrices; tenants can create/edit roles.

Initial permission set (each module adds more): `dashboard.view, records.view, records.create, records.edit, records.delete, records.export, records.import, records.merge, clinical.view, clinical.edit, appointments.manage, messages.send, messages.send_bulk, messages.view_log, inbox.manage, templates.manage, workflows.view, workflows.edit, workflows.publish, workflows.runs.manage, recurring.manage, integrations.manage, providers.manage, email.manage, settings.manage, users.manage, roles.manage, billing.view, billing.manage, reports.view, reports.manage, audit.view, api_tokens.manage, privacy.manage`.

## 4. Tenant resolution
Middleware `ResolveTenant`:
1. Mode from platform setting `tenancy.resolution_mode` = `subdomain | path`.
2. Subdomain: `{slug}.{root_domain}` (root domain from platform setting). Path: `/t/{slug}/...`.
3. Custom domains: table `tenant_domains (tenant_id, domain, verified_at, is_primary)`; DNS TXT verification.
4. Sets `CurrentTenant` singleton, `setPermissionsTeamId()`, app timezone context (not global `date_default_timezone_set`), locale.
5. Queue jobs carry `tenant_id` and restore context via `TenantAware` job middleware.

## 5. Auth features
- Login (email + password), remember me, rate limited (setting `security.login_max_attempts`, `security.login_decay`).
- 2FA TOTP + recovery codes; enforcement per role (setting `security.require_2fa_roles`).
- Passkeys (Laravel 13 support) as optional sign-in.
- Password policy from settings (`security.password.min_length`, `require_mixed`, `require_numbers`, `require_symbols`, `uncompromised`).
- Session timeout (setting), "log out other devices", active sessions list.
- Invitations by email (via email channel, template `system.user_invite` editable) with role + branches.
- Tenant switcher for multi-tenant users; last tenant remembered.
- Platform impersonation of tenant user: requires reason, time-boxed, audit-logged, persistent red banner, every action tagged `impersonated_by`.

## 6. Screens
- `/login`, `/two-factor-challenge`, `/forgot-password`, `/reset-password`, `/invitations/{token}`
- Tenant: **Users** (list, invite, edit roles/branches, disable, resend invite), **Roles** (list, create, permission matrix grid grouped by module with select-all per group, clone role), **Branches** (CRUD, map pin, default branch), **My profile** (details, password, 2FA, passkeys, sessions, notification prefs).
- Platform: **Tenants** (list, create, suspend, impersonate, plan, usage), **Plans**, **Platform users**, **Business packs** (see 03), **Global providers** (see 06/07), **Platform settings**, **System health** (queues, scheduler heartbeat, failed jobs).

## 7. Audit
`activity_log` for: user/role/branch changes, login success/failure, 2FA changes, impersonation start/stop, tenant status changes. Audit viewer screen with filters (actor, subject type, event, date) and JSON diff view.

## 8. Acceptance
- Cross-tenant access to any tenant model returns 404 (tested for every model via a shared dataset test).
- A user in two tenants sees only the active tenant's data and permissions.
- Branch-restricted user can't list records of other branches.
- Impersonation is fully logged and visibly bannered.
