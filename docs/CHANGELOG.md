# Changelog

All notable changes per milestone. Versions follow `v0.<milestone>.0`.

## v0.1.0 — Foundation (M01)

### Platform base
- Laravel 13 + Inertia/React 19 + TypeScript strict, Tailwind v4, shadcn/ui; quality gates (Pint, Rector, Larastan 8, forbid-literals, Pest, Vitest, ESLint, Prettier) and CI on PHP 8.3/8.4 × MySQL 8.0/MariaDB 10.6.
- Runtime modes `shared` (cPanel) and `vps` switch queue, cache, live transport and PDF engine through bindings only.
- Clock service, ULID models, Money value object, strict models, structured JSON logs with correlation and tenant ids.

### Tenancy, identity and access
- Tenants, branches (map pin, default branch), custom domains with DNS TXT verification; path, subdomain and custom-domain resolution with tenant-scoped models and a cross-tenant isolation test over every model.
- Global users with workspace memberships, workspace switcher with last-workspace memory, branch restrictions and active branch.
- Fortify sign-in with rate limiting, TOTP 2FA (enforced per role), passkeys, password policy, session lifetime, browser sessions, session-expiry warning.
- Invitations with roles and branches; users, roles (permission matrix, clone, locked roles) and branches screens.
- Code-registered permissions synced to the database; roles as tenant data (spatie teams mode).

### Platform area
- Separate operator guard with roles and abilities, 2FA; workspaces (create, suspend with reason, plan), plans, operators.
- Time-boxed, audited impersonation with a persistent banner and `impersonated_by` on every action.
- System health: database, cache, scheduler heartbeat, queue size and lag, failed jobs (retry/delete), storage; `/health` for monitors; Horizon gated to operators.

### Audit
- Activity log for model changes, sign-ins, 2FA, permissions, impersonation, tenant status and domains; tenant and platform viewers with filters and field diff.

### UI
- OKLCH theme tokens from branding settings, dark mode, density; foundation, layout and system components (command palette, notifications bell, quick create, mobile tab bar, page loader, offline banner); English and Swahili UI strings.

### Operations and deployment
- Scheduler with heartbeat and housekeeping; shared-mode queue draining from cron.
- `remindwise:doctor`, `remindwise:install`, `remindwise:seed`, `remindwise:permissions-sync`, `remindwise:domains-verify`.
- cPanel deploys: release packaging, `remote-deploy.sh` (atomic switch, rollback), deploy hook and rollback endpoints for FTP-only hosts, storage-symlink fallback, `deploy-cpanel.yml` (ssh, cPanel Git, FTP) with health gate and automatic rollback, cPanel-like Docker e2e job.
- VPS: deploy script, Supervisor programs, Nginx site.
