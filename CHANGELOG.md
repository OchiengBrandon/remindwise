# Changelog

What changed in each release. Newest first.

## 2026-12-02 — Inbox, groups and a fresh look

### New
- **Inbox**: patient replies are now kept and shown in a two-way inbox. Read, reply (free text or a template), assign to a colleague, snooze, resolve and reopen. An unread counter sits beside *Inbox* in the menu.
- **Replies that act by themselves**: YES confirms the next appointment, NO marks it declined (or cancels it, if you choose that in Settings), R asks for a new time. Each sends an automatic acknowledgement in the patient's language.
- **Groups**: fixed lists you manage by hand, and smart groups that follow a rule (for example *Recall due in the next 30 days*). Send one SMS to a whole group, use a group in recurring messages, and see a patient's groups on their profile.
- **What's new**: this page, available from your user menu.

### Improved
- Modern sign-in screens that show your product name and logo from settings.
- Sidebar grouped into Workspace, Messaging and Administration; richer dashboard tiles.
- Switching the language now also translates patient, appointment and order wording, statuses and stages (wording you typed yourself stays as written).
- SMS providers screen shows when delivery reports and replies last arrived, and warns when messages are waiting for delivery reports. *Submitted* is now shown as *Sent to network*.

### Fixed
- The page no longer goes blank on the Branches and Users screens (branch switcher conflict).

## v0.2.0 — Eye clinic go-live

- Settings screen with search, scopes and per-workspace overrides; feature flags.
- Patients: list, search, profile, consent, CSV/Excel import and export.
- Appointments: types, booking, calendar, Today board, statuses, visits and recall dates.
- Spectacle orders on a board with stages from settings.
- SMS: Onfon and test drivers, provider screen (credentials, balance, sender ID, test SMS), delivery reports.
- Templates in English and Swahili with variables, part counter and preview.
- Quick and bulk send with a review step, message log, STOP/START opt-out, quiet hours.
- Reminder rules and recurring messages; dashboard; one-line cron for shared hosting.
- One-command deploy for DirectAdmin and cPanel hosts (FTP, no SSH needed).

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
