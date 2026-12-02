# M01 — Foundation

Milestone branch `m01-foundation` · specs 01, 18, 20, 23, 24.

This PR stays in draft until every task below is ticked, CI is green and `docs/reviews/M01-review.md` maps every spec requirement to code and tests.

### Tasks — Foundation (`m01-foundation`) · spec 01, 18, 20
- [x] T01 `chore(repo): scaffold Laravel 13 + React starter kit, strict TS, Pint, Larastan 8, Rector, ESLint/Prettier`
- [x] T02 `chore(github): push main to the existing GitHub repo, open draft PR for m01 (gh api REST in cloud sessions)`
- [ ] T02b `ci: GitHub Actions for lint, types, Pest on PHP 8.3 + 8.4 (MySQL 8 + MariaDB 10.6), Vitest, build, composer/npm audit`
- [ ] T03 `chore(quality): add scripts/forbid-literals.php deny-list check and composer lint script`
- [ ] T04 `feat(core): RuntimeMode (vps|shared) bindings for queue, cache, realtime, pdf`
- [ ] T05 `feat(core): Clock service, ULID base model, Money value object, strict model settings`
- [ ] T06 `feat(tenancy): tenants, branches, tenant_domains migrations, models, factories`
- [ ] T07 `feat(tenancy): BelongsToTenant scope, CurrentTenant, ResolveTenant middleware (subdomain/path/custom domain)`
- [ ] T08 `feat(tenancy): TenantAware job middleware and tenant context in logs`
- [ ] T09 `test(tenancy): cross-tenant isolation dataset test harness`
- [ ] T10 `feat(auth): users, tenant_user pivot, tenant switcher, last-tenant memory`
- [ ] T11 `feat(auth): 2FA TOTP + recovery codes, passkeys, session management`
- [ ] T12 `feat(acl): PermissionRegistry, spatie teams mode, permissions sync command`
- [ ] T13 `feat(acl): roles CRUD with permission matrix UI`
- [ ] T14 `feat(users): invitations (token, expiry), users & branches screens`
- [ ] T15 `feat(platform): platform guard, platform users, tenants list, plans`
- [ ] T16 `feat(platform): audited impersonation with banner`
- [ ] T17 `feat(audit): activity log wiring and audit viewer with JSON diff`
- [ ] T18a `feat(ui): theme tokens from settings (OKLCH scales, dark mode), fonts, base Tailwind config`
- [ ] T18b `feat(ui): foundation components (spec 23 §1) + /dev/components gallery`
- [ ] T18c `feat(ui): layout components (spec 23 §2): AppShell, Sidebar, Topbar, CommandPalette, PageHeader, SplitView`
- [ ] T18d `feat(ui): feedback & system components + hooks (spec 23 §7–8)`
- [ ] T19 `feat(ops): scheduler skeleton, heartbeat command, /health endpoint, system health screen`
- [ ] T20 `docs: ARCHITECTURE.md, RUNBOOK.md, DECISIONS.md, PROGRESS.md`
- [ ] T21 `feat(ops): remindwise:doctor and remindwise:install commands`
- [ ] T22 `build(deploy): cPanel release packaging + remote-deploy.sh (deploy, rollback) + deploy hook endpoint`
- [ ] T23 `ci(deploy): deploy-cpanel.yml (ssh | cpanel_git | ftp modes) with health check & auto-rollback`
- [ ] T24 `test(deploy): cPanel-like Docker test env job (no Redis/Node/Supervisor) deploying the artefact`

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_01WWBspeqie8qKgJQt1rpsXv
