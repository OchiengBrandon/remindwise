# CLAUDE.md — Remindwise

> **Remindwise** — a multi-tenant, fully settings-driven **SMS + Email engagement and automation platform** for businesses that run on appointments, visits, orders and recalls. Visual workflow designer, recurring messages, trigger points, integrations, public API.
>
> **Business-agnostic:** clinics, salons, gyms, schools, garages, vets, SACCOs, retailers, service companies — any business type is a *Business Pack* (**data, not code**).
>
> **First client:** an eye clinic (optometry/ophthalmology), shipped as the `eye_clinic` pack. A `generic` pack (Customers/Bookings/Orders) is the default for any other business.
>
> **Even the product name is data:** platform settings `platform.product_name` (default "Remindwise"), `platform.product_logo`, `platform.support_email`. Never hardcode "Remindwise" in UI, emails or PDFs — read the setting.

This file is loaded in every Claude Code session. It holds the rules. Module detail lives in `docs/spec/*.md` — **read the relevant spec file in full before starting any milestone**, and re-read it before marking the milestone done.

---

## 1. Golden Rules (non-negotiable)

1. **ZERO HARDCODING of business behaviour.** Labels, entity names, fields, forms, list columns, filters, statuses, pipelines, menus, dashboards, widgets, templates, workflows, recurring schedules, trigger definitions, providers, sender IDs, email identities, quiet hours, retry/backoff, frequency caps, prices, roles and role→permission maps, feature flags, holidays, branding, number formats, keywords (STOP/YES/…), integration configs — **all live in the DB**, seeded as editable data, read via services (`Settings`, `Meta`, `Terminology`, `Catalog`).
   - `.env` holds **only** bootstrap infra: `APP_KEY`, `APP_URL`, `APP_ENV`, DB connection, `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, Redis creds (vps), `REMINDWISE_RUNTIME_MODE` (`vps|shared`), optional `SENTRY_DSN`, optional `DEPLOY_HOOK_TOKEN` (cPanel FTP deploys). Nothing else.
   - `config/*.php` = framework wiring + fallback defaults only.
   - Forbidden in PHP/TSX business code: domain strings (`'Patient'`, `'Spectacles ready'`), provider names in conditionals (`if ($driver === 'onfon')` outside the driver itself), magic numbers (`160`, `'08:00'`, `3` retries). Put them in seeders/catalog tables. A CI script (`scripts/forbid-literals.php`) greps for a deny-list and fails the build.
2. **Complete implementations only.** No stubs, no `TODO`, no placeholder methods, no `return [];` fakes, no "coming soon" screens. Every screen ships with validation, authorisation, loading/empty/error states, and tests.
3. **Commit step by step** (see §5). Small, green, conventional commits. Never a giant commit.
4. **Engine vs data.** Code = generic engines (metadata renderer, workflow engine, channel router, scheduler, integration runtime). Data = what the business sees and does. If a new business type needs code, the engine is wrong — fix the engine.
5. **Idempotent, auditable, observable.** Every outbound message has an idempotency key. Every change to records, settings, workflows, templates, integrations is audit-logged. Every job logs tenant + correlation id.
6. **Privacy by design** (Kenya Data Protection Act, 2019): clinical fields can't enter messages by default; PII encrypted at rest; consent per channel & category; export/erase tools.
7. **Works on cPanel and VPS** with identical feature code (`REMINDWISE_RUNTIME_MODE`).
8. **Beautiful, fast UI.** See `docs/spec/18-ui-design-system.md`.

---

## 2. Stack (best current, verified for Laravel 13)

| Layer | Choice |
|---|---|
| Backend | **Laravel 13.x**, **PHP 8.3+** (code must run on 8.3 — the Claude Code cloud VM and many cPanel hosts are 8.3; CI also tests 8.4), `declare(strict_types=1)` everywhere |
| Frontend | **Inertia 2 + React 19 + TypeScript (strict)** — official Laravel React starter kit |
| UI | **Tailwind CSS v4**, **shadcn/ui** (Radix), **lucide-react** icons, **sonner**, **cmdk**, **framer-motion** (subtle) |
| Data grid | **@tanstack/react-table** + **@tanstack/react-virtual** |
| Workflow canvas | **@xyflow/react** + **elkjs** auto-layout |
| Forms | **react-hook-form** + **zod** (schemas generated from DB field definitions) |
| Charts | **Recharts** |
| Rich text | **TipTap** (SMS/email variable chips); email designer = block JSON → server-rendered HTML |
| Dates | Carbon (PHP), date-fns + date-fns-tz (TS); RRULE: **rlanvin/php-rrule** (PHP) + **rrule** (TS, preview) |
| DB | **MySQL 8.0+** primary (cPanel-friendly); keep **PostgreSQL 16** compatible — no vendor-only SQL in app code |
| Queue/cache | vps: **Redis + Horizon**; shared: **database** queue + database cache |
| Realtime | vps: **Laravel Reverb**; shared: Inertia polling (same components, transport swapped) |
| Auth | Starter-kit auth + TOTP 2FA + passkeys (Laravel 13) |
| API | **Sanctum** tokens, OpenAPI 3.1 via **dedoc/scramble** |
| Permissions | **spatie/laravel-permission** (teams = tenant) |
| Feature flags | **Laravel Pennant** with a custom driver backed by the Settings service |
| Audit | **spatie/laravel-activitylog** |
| Phones | **propaganistas/laravel-phone** |
| Files | **spatie/laravel-medialibrary** |
| Import/export | **spatie/simple-excel** |
| PDF | **spatie/laravel-pdf** (Browsershot) on vps, **barryvdh/laravel-dompdf** on shared — chosen by runtime mode |
| CSS inlining (email) | **tijsverkoyen/css-to-inline-styles** |
| Monitoring | **Laravel Pulse** (vps), Telescope (local only), Sentry optional |
| Testing | **Pest**, Vitest + Testing Library, **Playwright** |
| Quality | **Larastan level 8**, **Pint**, **Rector**, ESLint, Prettier, `tsc --noEmit` |

Before adding any package: install it, confirm it resolves on Laravel 13/PHP 8.4, and log the choice (or the replacement if it doesn't resolve) in `docs/DECISIONS.md`.

---

## 3. Module Map (spec files)

| # | Module | Spec |
|---|---|---|
| 01 | Foundation, tenancy, auth, roles | `docs/spec/01-foundation-tenancy-auth.md` |
| 02 | Settings & feature flags | `docs/spec/02-settings.md` |
| 03 | Metadata engine (dynamic entities, forms, lists, menus, pipelines) | `docs/spec/03-metadata-engine.md` |
| 04 | Records: patients, contacts, address book, groups, tags, import/export | `docs/spec/04-records.md` |
| 05 | Scheduling: appointments, visits, resources, calendar, holidays | `docs/spec/05-scheduling.md` |
| 06 | Channel core + SMS providers (Onfon, Africa's Talking, Generic HTTP) | `docs/spec/06-sms-channel.md` |
| 07 | Email system | `docs/spec/07-email-channel.md` |
| 08 | Templates & Messaging Studio (composer, campaigns, inbox, outbox, suppression) | `docs/spec/08-messaging-studio.md` |
| 09 | Recurring messages & schedules | `docs/spec/09-recurring.md` |
| 10 | Trigger points & event catalogue | `docs/spec/10-trigger-points.md` |
| 11 | Workflow engine | `docs/spec/11-workflow-engine.md` |
| 12 | Workflow designer UI | `docs/spec/12-workflow-designer.md` |
| 13 | Integrations hub | `docs/spec/13-integrations.md` |
| 14 | Credits, wallet & billing | `docs/spec/14-billing.md` |
| 15 | Dashboards & reports | `docs/spec/15-dashboards-reports.md` |
| 16 | Public REST API & outbound webhooks | `docs/spec/16-public-api.md` |
| 17 | Security, privacy, compliance | `docs/spec/17-security-privacy.md` |
| 18 | UI design system & UX | `docs/spec/18-ui-design-system.md` |
| 19 | Eye Clinic Business Pack | `docs/spec/19-eye-clinic-pack.md` |
| 20 | Ops: scheduler, queues, runtime modes, deploy | `docs/spec/20-ops.md` |
| 21 | Testing strategy | `docs/spec/21-testing.md` |
| 22 | **Build plan & commit-by-commit checklist** | `docs/spec/22-build-plan.md` |
| 23 | **UI component library (detailed)** | `docs/spec/23-ui-components.md` |
| 24 | **cPanel deployment (CI/CD)** | `docs/spec/24-cpanel-deploy.md` |

---

## 4. Code Architecture

```
app/
  Domain/<Module>/
     Models/  Actions/  Services/  Data/ (readonly DTOs)  Events/  Listeners/
     Jobs/  Policies/  Enums/ (engine states only)  Contracts/  Support/
  Http/Controllers/{App,Platform,Api/V1,Webhooks,Public}/
  Http/Requests/  Http/Resources/  Http/Middleware/
  Console/Commands/
database/migrations/  database/seeders/{Core,Packs,Demo}/
resources/js/{pages,components/{ui,dynamic,workflow,messaging,email-designer,charts},hooks,lib,types}
docs/{spec,DECISIONS.md,PROGRESS.md,CHANGELOG.md,RUNBOOK.md,PROVIDERS.md,API.md}
scripts/forbid-literals.php
```
- Controllers thin (≤ 40 lines). Logic in single-purpose **Actions** and **Services**.
- Tenant-owned models use `BelongsToTenant` (global scope + auto `tenant_id`).
- IDs: ULIDs everywhere exposed. Money: integer minor units + currency. Time: store UTC; compute in tenant TZ through a mockable `Clock`.
- Events dispatched after commit. Jobs are idempotent and tenant-aware (`TenantAware` middleware restores tenant context).
- No `env()` outside config. No lazy loading in non-prod (`Model::preventLazyLoading()`).
- TS: no `any`; shared types generated from PHP DTOs/enums.

---

## 4b. Completeness Contract — NO SHALLOW WORK

You are building a **fully working production system**, not a demo or scaffold. A task is only "done" when **every** item below is true for it. If any is false, keep working — do not tick the task, do not move on.

**Backend**
- [ ] Migrations with correct types, FKs, indexes (`tenant_id` first), soft deletes where specified.
- [ ] Model with casts (incl. encrypted), relations, scopes, factory with realistic states.
- [ ] Actions/Services implement the **full** behaviour in the spec section — every listed field, option, branch, edge case and event. Re-read the spec section and diff it against your code before committing.
- [ ] FormRequest validation (server) mirroring client validation; Policy + permission checks.
- [ ] Domain events emitted exactly as listed in `10-trigger-points.md`.
- [ ] Audit logging for changes.
- [ ] Seed data (catalog/pack rows) for anything configurable — no literals.

**Frontend**
- [ ] Real page wired to real endpoints (no mock data, no hardcoded arrays).
- [ ] Uses the component library in `23-ui-components.md`; loading skeleton, empty state with CTA, error state with retry, success toast, optimistic update where listed.
- [ ] Responsive (≥ 360px), dark mode, keyboard accessible, permission-aware (hidden/disabled actions).
- [ ] All user-facing domain words via terminology / field labels; UI chrome via `lang/*.json` (en + sw).

**Quality**
- [ ] Pest feature + unit tests for happy path, validation failures, authorisation denial, tenant isolation, and every edge case named in the spec. Vitest for non-trivial components.
- [ ] `composer lint`, `composer test`, `npm run check`, `npm run build` all green.
- [ ] Manually exercised: run `php artisan serve` + `npm run dev` (or Playwright) and click through the feature once; fix anything broken.

**Forbidden outputs** (each one means the task is NOT done): `TODO`, `FIXME`, `// implement later`, `throw new \Exception('Not implemented')`, `return [];` placeholders, `console.log` debugging, lorem ipsum, fake/mock data outside seeders/tests, disabled buttons with "coming soon", commented-out code, skipped tests (`->skip()`, `it.todo`), `@phpstan-ignore` without a written reason.

**Self-review before each commit:** list (in the commit body) which spec bullets the commit implements. **At the end of each milestone:** walk the whole spec file line by line, write `docs/reviews/M<nn>-review.md` mapping every requirement → file/test that implements it. Any gap → implement it before merging.

**Never reduce scope on your own.** If something seems too big, split it into more commits — don't simplify it. If a third-party API detail is unknown, implement against the spec's documented behaviour, make the unknown parts DB-configurable, log it in `DECISIONS.md`, and keep going.

---

## 5. Git, GitHub & Commit Protocol (follow exactly)

0. **GitHub setup (first session):** in cloud sessions the repo already exists and `origin` is set — skip to step 1. Locally: `gh auth status` → if a token is available, `gh repo create <owner>/remindwise --private --source=. --remote=origin` (or add the remote the human provides). Protect nothing yet. If no GitHub auth is available, ask the human once for a repo URL/token, then continue — commit locally meanwhile and push when available.
1. `git init` at start if needed; default branch `main`. Create `docs/PROGRESS.md` from the checklist in `docs/spec/22-build-plan.md`.
2. **One branch per milestone**: `m01-foundation`, `m02-settings`, … Merge to `main` with `--no-ff` only when the milestone's Definition of Done is green. Tag `v0.<milestone>.0`.
3. **One commit per checklist task** in `22-build-plan.md` (typically 30–300 changed lines). If a task grows larger, split it into sub-commits that each pass tests.
4. **Before every commit:** `composer lint` (Pint + Larastan + forbid-literals), `composer test` (Pest, parallel), `npm run check` (tsc + eslint + vitest). Do not commit red. Do not use `--no-verify`.
5. **Message format — Conventional Commits**, scope = module:
   ```
   feat(workflows): add wait_for_reply node with keyword branches

   - NodeHandler + React node + inspector schema
   - reply matching via workflow_reply_waits
   - tests: branch YES/NO/timeout
   Refs: M11-T07
   ```
   Types: `feat, fix, refactor, test, docs, chore, perf, build, ci`.
6. Each commit that changes behaviour includes its tests in the **same** commit. Migrations and the code that uses them go in the same commit.
7. Tick the task in `docs/PROGRESS.md` in the same commit. Record non-obvious choices in `docs/DECISIONS.md`.
8. Never commit `.env`, credentials, dumps, `node_modules`, `vendor`, build output.
9. **Push after EVERY commit**: `git push -u origin <branch>`. Push failures must be resolved before the next task (rebase on remote if needed — never force-push `main`).
10. **Per milestone on GitHub** (in cloud sessions use the `gh api` REST equivalents in §5b): open a PR from the milestone branch at its first push (`gh pr create --draft --title "M03: Metadata engine" --body-file docs/reviews/M03-pr.md`), keep the PR body's checklist in sync with `PROGRESS.md`, wait for CI green (`gh pr checks --watch`), then `gh pr ready` → `gh pr merge --merge --delete-branch=false` → `git tag v0.<nn>.0 && git push --tags` → create a GitHub Release with the milestone changelog (`gh release create`).
11. CI (`.github/workflows/ci.yml`) runs on every push; a red CI on GitHub blocks starting the next task until fixed.
12. When delivering work offline, also produce a patch series (`git format-patch main..HEAD -o patches/`) and/or zip on request.

---

## 5b. Running in Claude Code on the web (cloud sessions)

Detect with `CLAUDE_CODE_REMOTE=true`. Differences from a local terminal:
- **Tooling**: PHP 8.3 + Composer, Node 22, MySQL 8 (installed by the environment setup script `scripts/cloud-environment-setup.sh`), Redis, PostgreSQL 16, Docker, Chrome at `$CHROME_PATH`. `scripts/session-start.sh` (SessionStart hook in `.claude/settings.json`) starts MySQL/Redis, creates `remindwise` + `remindwise_test` DBs (user `remindwise` / `secret`), installs composer/npm deps and writes a local `.env`. If an extension or service is missing, fix it in that script and commit — don't work around it in app code.
- **Repo**: the repository already exists (the human created it); never run `gh repo create`.
- **GitHub CLI**: the proxy rejects GraphQL-based commands (`gh pr …`, `gh issue …`, `gh release …`). Use the REST API via `gh api` instead, e.g.
  - open PR: `gh api repos/{owner}/{repo}/pulls -f title="M03: Metadata engine" -f head=m03-metadata -f base=main -f body="$(cat docs/reviews/M03-pr.md)" -F draft=true`
  - CI status: `gh api repos/{owner}/{repo}/commits/{sha}/check-runs`
  - merge: `gh api -X PUT repos/{owner}/{repo}/pulls/{n}/merge -f merge_method=merge`
  - release: `gh api repos/{owner}/{repo}/releases -f tag_name=v0.3.0 -f name="v0.3.0 — Metadata engine" -f body="…"`
  If a GitHub action is refused, commit + push anyway, note it in `docs/PROGRESS.md` under "Needs human", and continue.
- **Push** after every commit to the milestone branch (`git push -u origin <branch>`).
- **Playwright**: use the preinstalled Chrome (`launchOptions.executablePath = process.env.CHROME_PATH`) — don't download browsers. Browsershot (PDF) also uses `$CHROME_PATH` in dev.
- **Long commands**: run the test suite with `--parallel`; anything > 10 min should be split (e.g. per test directory).
- **Context**: sessions compact automatically. Before compaction-heavy work and at the end of every task, `docs/PROGRESS.md` must reflect exactly where you are (current milestone, task, next step) so a new session can resume.
- **Sessions end**: when a session stops, the next session starts by re-reading CLAUDE.md, the milestone spec, and `docs/PROGRESS.md`, then continues from the first unticked task.

## 6. How to Work Each Milestone

1. Read the milestone's spec file(s) and its section in `22-build-plan.md`.
2. Write/extend migrations + models + factories → services/actions → HTTP → React → tests → seed data, committing per task.
3. Run the full suite, update `docs/`, tick `PROGRESS.md`, merge, tag.
4. If the spec is ambiguous: choose the option most consistent with the Golden Rules, implement it fully, and log it in `DECISIONS.md`. Don't stop to ask about minor ambiguities.

---

## 7. Product Definition of Done
- A new tenant is onboarded as an **eye clinic** entirely in the UI: business pack applied, SMS (Onfon) and email connected and tested, patients imported, seeded workflows and recurring schedules live — **no code or `.env` changes**.
- A second tenant on the **Generic** pack (and a third on **General Clinic**) sees different terminology, menus, fields, dashboards and workflows.
- An admin can add a custom field (e.g. "frame warranty expiry"), build a new workflow on the canvas using it as a date trigger, publish, and see it fire — without a developer.
- A new SMS aggregator can be added via the Generic HTTP driver form; a new email provider via SMTP/API form.
- External systems can create patients/appointments and fire custom trigger points through the API and inbound webhooks.
- All CI checks green; all `docs/` complete.
