# Remindwise — Build Progress

> Source of truth for where the build is. Updated in the same commit as every task.
> Checklist copied from `docs/spec/22-build-plan.md`.

## Current position
- **Milestone:** M02 — Settings & flags (branch `m02-settings`, stacked on `m01-foundation`, see D-028)
- **Last completed task:** M01 complete — review `docs/reviews/M01-review.md`, changelog v0.1.0; PR https://github.com/OchiengBrandon/remindwise/pull/1 awaiting CI
- **Next step:** M02-T01 — setting_definitions / setting_values / setting_history migrations + models (spec 02)

## Needs human
- **Merge M01 once CI runs:** after the billing lock is lifted and CI on PR #1 is green, merge `m01-foundation` → `main` (`--no-ff`), tag `v0.1.0` and publish the release (notes in `docs/CHANGELOG.md`). Later milestone PRs stack on it (D-028).
- **GitHub Actions cannot start**: every CI job fails before its first step with "The job was not started because your account is locked due to a billing issue." Fix billing on the GitHub account owning `OchiengBrandon/remindwise`, then re-run CI on PR #1. All gates (`composer lint`, `composer test`, `npm run check`, `npm run build`) are run locally before every commit meanwhile (`scripts/check-all.sh`).

## Carried forward (depends on later modules)
- Profile **notification preferences** (spec 01 §6 "My profile") land with the first module that sends staff notifications — M04 (task reminders, note mentions) — together with the category registry the preferences govern.
- Tenant **default locale** in ResolveTenant (spec 01 §4.4) reads the localisation settings from M02 (M02-T09); today the locale is the user's own or the platform default.
- Invitation email via the editable `system.user_invite` template (spec 01 §5) switches over when the email channel and templates exist (M07); today it is a Laravel mail notification.
- `deploy/cpanel/test-env/run-e2e.sh` gains the remaining spec 24 §9 assertions as their modules land: a scheduled SMS sent through the `log` driver (M06/M08), a workflow wake-up fired (M11), a DLR webhook processed (M06).
- `WalletChip` in the top bar lands with the wallet (M14-T04); sidebar/quick-create/mobile tab bar switch to DB `menus` in M03-T13 (same `NavEntry` shape).
- `remindwise:install` sets `platform.root_domain` (option `--root-domain`) once the Settings service exists (M02-T09); until then the root domain is the `remindwise.tenancy.root_domain` fallback.
- Settings/flag hooks (`useSetting`, `useFeature`, `FeatureGate`) land with the Settings service and Pennant driver (M02-T05/T07); terminology (`Term`, `useTerm`) with the terminology table (M03-T02) — both read data that does not exist before those tasks.

## Environment notes (cloud sessions)
- The cloud network policy blocks Debian mirrors, so `deploy/cpanel/test-env` cannot be built in a cloud session; the same flow (real release tarball → remote-deploy.sh → install → schedule:run → /health → deploy hook → rollback) was exercised on the VM with `php -S` + MySQL. The Docker job runs in GitHub Actions.
- The egress proxy blocks GitHub zipball downloads; `scripts/composer-install.sh` falls back to git sources automatically.
- MySQL 8 + bcmath are installed by `scripts/session-start.sh` when the environment image lacks them.

---

## M01 — Foundation (`m01-foundation`) · spec 01, 18, 20
- [x] T01 `chore(repo): scaffold Laravel 13 + React starter kit, strict TS, Pint, Larastan 8, Rector, ESLint/Prettier`
- [x] T02 `chore(github): push main to the existing GitHub repo, open draft PR for m01 (gh api REST in cloud sessions)`
- [x] T02b `ci: GitHub Actions for lint, types, Pest on PHP 8.3 + 8.4 (MySQL 8 + MariaDB 10.6), Vitest, build, composer/npm audit`
- [x] T03 `chore(quality): add scripts/forbid-literals.php deny-list check and composer lint script`
- [x] T04 `feat(core): RuntimeMode (vps|shared) bindings for queue, cache, realtime, pdf`
- [x] T05 `feat(core): Clock service, ULID base model, Money value object, strict model settings`
- [x] T06 `feat(tenancy): tenants, branches, tenant_domains migrations, models, factories`
- [x] T07 `feat(tenancy): BelongsToTenant scope, CurrentTenant, ResolveTenant middleware (subdomain/path/custom domain)`
- [x] T08 `feat(tenancy): TenantAware job middleware and tenant context in logs`
- [x] T09 `test(tenancy): cross-tenant isolation dataset test harness`
- [x] T10 `feat(auth): users, tenant_user pivot, tenant switcher, last-tenant memory`
- [x] T11 `feat(auth): 2FA TOTP + recovery codes, passkeys, session management`
- [x] T12 `feat(acl): PermissionRegistry, spatie teams mode, permissions sync command`
- [x] T13 `feat(acl): roles CRUD with permission matrix UI`
- [x] T14 `feat(users): invitations (token, expiry), users & branches screens`
- [x] T15 `feat(platform): platform guard, platform users, tenants list, plans`
- [x] T16 `feat(platform): audited impersonation with banner`
- [x] T17 `feat(audit): activity log wiring and audit viewer with JSON diff`
- [x] T18a `feat(ui): theme tokens from settings (OKLCH scales, dark mode), fonts, base Tailwind config`
- [x] T18b `feat(ui): foundation components (spec 23 §1) + /dev/components gallery`
- [x] T18c `feat(ui): layout components (spec 23 §2): AppShell, Sidebar, Topbar, CommandPalette, PageHeader, SplitView`
- [x] T18d `feat(ui): feedback & system components + hooks (spec 23 §7–8)`
- [x] T19 `feat(ops): scheduler skeleton, heartbeat command, /health endpoint, system health screen`
- [x] T20 `docs: ARCHITECTURE.md, RUNBOOK.md, DECISIONS.md, PROGRESS.md`
- [x] T21 `feat(ops): remindwise:doctor and remindwise:install commands`
- [x] T22 `build(deploy): cPanel release packaging + remote-deploy.sh (deploy, rollback) + deploy hook endpoint`
- [x] T23 `ci(deploy): deploy-cpanel.yml (ssh | cpanel_git | ftp modes) with health check & auto-rollback`
- [x] T24 `test(deploy): cPanel-like Docker test env job (no Redis/Node/Supervisor) deploying the artefact`

## M02 — Settings & flags (`m02-settings`) · spec 02
- [ ] T01 `feat(settings): setting_definitions/values/history migrations + models`
- [ ] T02 `feat(settings): SettingsService resolution chain with typed casters`
- [ ] T03 `feat(settings): cache strategy per runtime mode with bust on write`
- [ ] T04 `feat(settings): secret handling (encrypt, mask, never serialise)`
- [ ] T05 `feat(settings): Pennant SettingsFeatureDriver + feature middleware`
- [ ] T06 `feat(settings): CoreSettingsSeeder with all platform/tenant definitions`
- [ ] T07 `feat(settings-ui): generic settings screen (groups, search, scope switcher, source badges, override/reset)`
- [ ] T08 `feat(settings-ui): history drawer, import/export JSON, test-action hooks`
- [ ] T09 `refactor(core): replace any config/literal usages with Settings reads (branding, locale, timezone, product name)`
- [ ] T10 `test(settings): precedence, scopes_allowed, secrets masking, cache bust`

## M03 — Metadata engine (`m03-metadata`) · spec 03
- [ ] T01 `feat(meta): business_types, business_packs, tenant_pack_installs`
- [ ] T02 `feat(meta): terminology table, Term service, frontend t.term helper`
- [ ] T03 `feat(meta): entity_definitions & field_definitions with type registry`
- [ ] T04 `feat(meta): custom_records + record_index maintenance observer`
- [ ] T05 `feat(meta): ExpressionEvaluator (JSON-logic subset) shared PHP + TS mirror`
- [ ] T06 `feat(meta): DynamicValidator from field definitions`
- [ ] T07 `feat(meta): RecordRepository unified query + filter translator`
- [ ] T08 `feat(meta): form_layouts, list_views, record_tabs, menus, pipelines, quick_actions`
- [ ] T08b `feat(ui): data components (spec 23 §3): DataTable, FilterBar, BulkActionBar, Timeline, DescriptionList, RecordHeader, AuditDiff`
- [ ] T08c `feat(ui): form components (spec 23 §4): Form primitives, ConditionBuilder, MappingEditor, PermissionMatrix, JsonEditor`
- [ ] T09 `feat(ui-dynamic): FieldRenderer registry (all field types: display/edit/filter)`
- [ ] T10 `feat(ui-dynamic): DynamicForm (zod, show_if, composite, relations, uploads, drafts)`
- [ ] T11 `feat(ui-dynamic): DynamicTable (server ops, saved views, bulk bar, inline edit, export)`
- [ ] T12 `feat(ui-dynamic): DynamicRecordPage and KanbanBoard`
- [ ] T13 `feat(ui): dynamic sidebar & quick-create from menus`
- [ ] T14 `feat(meta-admin): entity & field managers`
- [ ] T15 `feat(meta-admin): form, list view, record page, menu, pipeline designers; terminology editor`
- [ ] T16 `feat(packs): PackInstaller install/diff/merge + pack manager UI + manifest import/export`
- [ ] T17 `feat(packs): generic pack manifest (metadata parts)`
- [ ] T18 `feat(packs): general_clinic minimal pack manifest (metadata parts)`
- [ ] T19 `test(meta): packs produce different menus/forms; custom field flows everywhere`

## M04 — Records (`m04-records`) · spec 04
- [ ] T01 `feat(records): people table, encryption casts, blind indexes, numbering sequences`
- [ ] T02 `feat(records): consents model & service with history`
- [ ] T03 `feat(records): contacts`
- [ ] T04 `feat(records): groups (static/dynamic) & members, tags`
- [ ] T05 `feat(records): people & contacts screens via dynamic components + universal search`
- [ ] T06 `feat(records): duplicate finder and reversible merge`
- [ ] T07 `feat(records): import wizard (mapping, transforms, dedupe, consent, dry-run, background, error report, templates)`
- [ ] T08 `feat(records): export with audit; paste-numbers tool; vCard import`
- [ ] T09 `feat(records): notes, tasks (My Tasks), documents, unified timeline`
- [ ] T10 `feat(events): domain_events transactional outbox + event_definitions registry + record events`
- [ ] T11 `test(records): encryption search, merge relations, 50k import in shared mode`

## M05 — Scheduling (`m05-scheduling`) · spec 05
- [ ] T01 `feat(scheduling): appointment_types, resources, availability rules/exceptions`
- [ ] T02 `feat(scheduling): holidays & closures with KE seed`
- [ ] T03 `feat(scheduling): appointments + pipeline + slot finder + conflict checks`
- [ ] T04 `feat(scheduling): appointment series (recurring bookings)`
- [ ] T05 `feat(scheduling): visits, recall computation, denormalised last/next fields`
- [ ] T06 `feat(scheduling-ui): calendar (day/week/month/resource/agenda, drag)`
- [ ] T07 `feat(scheduling-ui): Today board (check-in, walk-in)`
- [ ] T08 `feat(scheduling): no-show sweep, waitlist & slot.released`
- [ ] T09 `feat(scheduling): public booking page with OTP, ICS, staff iCal feed`
- [ ] T10 `test(scheduling): availability, double booking, holidays, events emitted`

## M06 — Channel core & SMS (`m06-sms`) · spec 06
- [ ] T01 `feat(channels): channel driver contracts, capabilities, DriverRegistry`
- [ ] T02 `feat(channels): channel_providers, provider_presets, sender_ids, routing_rules, network_prefixes, status maps, webhook_logs`
- [ ] T03 `feat(sms): phone formatting per driver, SegmentCalculator, GSM fixer (data tables)`
- [ ] T04 `feat(sms): log & fake drivers + Dev Outbox screen`
- [ ] T05 `feat(sms): Onfon driver send/balance/test`
- [ ] T06 `feat(sms): Onfon remote templates & groups management`
- [ ] T07 `feat(sms): Onfon DLR GET webhook (fast ack, queue processing)`
- [ ] T08 `feat(sms): Africa's Talking driver send/balance/DLR/inbound`
- [ ] T09 `feat(sms): Generic HTTP driver with config schema, test console, presets`
- [ ] T10 `feat(channels): router with rules, rate limit, circuit breaker, failover`
- [ ] T11 `feat(channels-ui): providers, add-provider wizard, sender IDs, routing simulator, status maps, webhook logs`
- [ ] T12 `docs: PROVIDERS.md incl. Onfon assessment & portal setup`
- [ ] T13 `test(sms): drivers with documented payloads, DLR idempotency, failover`

## M07 — Email (`m07-email`) · spec 07
- [ ] T01 `feat(email): email drivers (smtp, ses, postmark, mailgun, resend, sendgrid, log) via Mail::build in job`
- [ ] T02 `feat(email): domains with DNS checker, identities`
- [ ] T03 `feat(email): layouts & templates tables, block compiler (Blade components, CSS inline, text part)`
- [ ] T04 `feat(email-ui): drag-and-drop block designer with preview (desktop/mobile/dark) & lint`
- [ ] T05 `feat(email): attachments (static, generated PDF, ICS)`
- [ ] T06 `feat(email): open/click tracking, List-Unsubscribe one-click, preference centre`
- [ ] T07 `feat(email): provider webhooks normalised (delivered, bounce, complaint…) + auto-suppress`
- [ ] T08 `feat(email): inbound (provider webhooks + IMAP polling) into conversations`
- [ ] T09 `feat(email): system emails as DB templates overriding framework notifications`
- [ ] T10 `test(email): tenant transport isolation, unsubscribe, bounce stops workflow sends`

## M08 — Messaging studio (`m08-messaging`) · spec 08
- [ ] T01 `feat(messaging): messages, message_events, conversations, message_categories, skip_reasons`
- [ ] T02 `feat(templates): SMS templates with languages & versions`
- [ ] T03 `feat(templates): VariableCatalog, safe renderer & filters, linter`
- [ ] T04 `feat(messaging): outbox dispatcher, gates, credit hooks (interface), batching`
- [ ] T05 `feat(messaging): keyword engine (opt-out/in, confirm/decline/reschedule, custom keyword responses)`
- [ ] T05b `feat(ui): messaging components (spec 23 §5): RecipientPicker, SmsEditor, SegmentMeter, VariablePicker, PhonePreview, SchedulePicker, AudienceReview, Conversation components`
- [ ] T06 `feat(messaging-ui): Composer (recipients, channel modes, segment meter, preview, review step)`
- [ ] T07 `feat(messaging-ui): Quick Send and Outbox/Log with event timeline`
- [ ] T08 `feat(messaging): campaigns (audience expansion, A/B, pause/resume, results)`
- [ ] T09 `feat(messaging-ui): Scheduled view, Inbox, Suppressions, Templates library`
- [ ] T10 `feat(messaging): short links & link destinations + analytics`
- [ ] T11 `feat(messaging-ui): delivery analytics`
- [ ] T12 `test(messaging): idempotency, gate order, 20k campaign batching`

## M09 — Trigger points (`m09-triggers`) · spec 10
- [ ] T01 `feat(triggers): register all built-in event definitions with payload schemas`
- [ ] T02 `feat(triggers): ProcessDomainEvent pipeline + match diagnostics`
- [ ] T03 `feat(triggers): custom event definitions editor + POST events API (internal)`
- [ ] T04 `feat(triggers-ui): Trigger Points catalogue & event log`
- [ ] T05 `test(triggers): every built-in event emitted; custom event end-to-end`

## M10 — Workflow engine (`m10-workflow-engine`) · spec 11
- [ ] T01 `feat(workflows): tables (workflows, versions, triggers, runs, steps, wakeups, waits, stats)`
- [ ] T02 `feat(workflows): NodeRegistry, NodeHandler contract, node availability data`
- [ ] T03 `feat(workflows): compiler & validator`
- [ ] T04 `feat(workflows): trigger matcher, re-entry & dedupe`
- [ ] T05 `feat(workflows): AdvanceRun/ResumeRun executor with locks & step log`
- [ ] T06 `feat(workflows): wake-up claimer (SKIP LOCKED) & stale reclaim`
- [ ] T07 `feat(workflows): flow nodes (waits, condition, switch, split, parallel/join, goal, loop, rate_guard, go_to, end)`
- [ ] T08 `feat(workflows): wait_for_reply / wait_for_event / wait_for_delivery / wait_for_email_event`
- [ ] T09 `feat(workflows): messaging nodes (sms, email, multichannel, group, staff, survey, reply)`
- [ ] T10 `feat(workflows): data/action nodes (fields, stage, records, appointments, tags, groups, consent, vars, tasks, recurring, start/cancel workflow, emit_event, http_request, generate_document, note)`
- [ ] T11 `feat(workflows): date trigger scanner with cursors & lookback`
- [ ] T12 `feat(workflows): schedule & segment triggers`
- [ ] T13 `feat(workflows): context recompute on reschedule/cancel; person safety checks`
- [ ] T14 `feat(workflows): versions publish & run migration; pause/kill switches`
- [ ] T15 `feat(workflows): simulator with VirtualClock and event injection`
- [ ] T16 `feat(workflows): stats rollups`
- [ ] T17 `docs: WORKFLOW_NODES.md`
- [ ] T18 `test(workflows): node handlers, concurrency, recompute, dedupe`

## M11 — Workflow designer (`m11-designer`) · spec 12
- [ ] T01 `feat(designer): canvas shell, palette, React Flow nodes/edges, elk auto-layout`
- [ ] T02 `feat(designer): inspector from node schemas, previews, variable picker`
- [ ] T03 `feat(designer): condition builder ↔ JSON-logic, duration & RRULE inputs, keyword editor`
- [ ] T04 `feat(designer): trigger setup panel with audience/fire preview`
- [ ] T05 `feat(designer): undo/redo, copy/paste, notes, frames, shortcuts, outline view`
- [ ] T06 `feat(designer): validate panel, publish dialog, versions & visual diff`
- [ ] T07 `feat(designer): test run console (step, fast-forward, inject events, mockups)`
- [ ] T08 `feat(designer): runs explorer & run detail with path highlight`
- [ ] T09 `feat(designer): analytics overlay`
- [ ] T10 `feat(designer): library, folders, import/export JSON, autosave & optimistic locking`
- [ ] T11 `test(designer): Vitest + Playwright build-publish-fire flow`

## M12 — Recurring (`m12-recurring`) · spec 09
- [ ] T01 `feat(recurring): schedules & occurrences tables, next-run computation with holidays/exdates`
- [ ] T02 `feat(recurring): occurrence runner for all kinds with idempotency & catch-up`
- [ ] T03 `feat(recurring-ui): RRULE builder component with preview & human text`
- [ ] T04 `feat(recurring-ui): Recurring screen, history, run-now, record-level setup`
- [ ] T05 `test(recurring): uniqueness, holiday policy, twice-daily × 30 days`

## M13 — Integrations (`m13-integrations`) · spec 13
- [ ] T01 `feat(integrations): definitions registry, connections, mappings, logs, IntegrationHttp`
- [ ] T02 `feat(integrations): OAuth2 generic flow + token refresh`
- [ ] T03 `feat(integrations): inbound webhook endpoints with signatures, mapping, listen mode, replay`
- [ ] T04 `feat(integrations): M-Pesa Daraja (STK, C2B register/confirm, status, matching rules)`
- [ ] T05 `feat(integrations): Google Calendar two-way sync`
- [ ] T06 `feat(integrations): Microsoft 365 calendar sync`
- [ ] T07 `feat(integrations): scheduled file import (SFTP/FTP/URL)`
- [ ] T08 `feat(integrations): Google Sheets append & import`
- [ ] T09 `feat(integrations): Slack/Teams/Telegram staff alerts`
- [ ] T10 `feat(integrations): generic HTTP connections for http_request node`
- [ ] T11 `feat(integrations): FHIR R4 Patient/Appointment (flagged beta)`
- [ ] T12 `feat(integrations-ui): catalogue, connect wizard, mapping editor, action tester`
- [ ] T13 `test(integrations): recorded M-Pesa payloads, HMAC hooks, OAuth refresh`

## M14 — Billing (`m14-billing`) · spec 14
- [ ] T01 `feat(billing): wallets, ledger, price lists, payments, invoices`
- [ ] T02 `feat(billing): reserve/consume/release/refund wired into outbox`
- [ ] T03 `feat(billing): top-ups (M-Pesa STK/C2B, manual), receipts, low balance events`
- [ ] T04 `feat(billing-ui): wallet, ledger, usage, invoices, platform price list & margins`
- [ ] T05 `test(billing): concurrency & reconciliation`

## M15 — Dashboards, reports, API, webhooks (`m15-insights-api`) · spec 15, 16
- [ ] T01 `feat(insights): query definition compiler & rollup tables`
- [ ] T02 `feat(insights): dashboards & widgets with grid editor, TV mode`
- [ ] T03 `feat(insights): report definitions, builder, runs & exports, scheduled via recurring`
- [ ] T04 `feat(api): conventions (auth abilities, idempotency, cursor pagination, Problem Details, rate limits, request id)`
- [ ] T05 `feat(api): meta, people, contacts, groups, records endpoints`
- [ ] T06 `feat(api): scheduling, messaging, campaigns, workflows, events, recurring, reports endpoints`
- [ ] T07 `feat(api): outbound webhooks (signing, retries, auto-disable, redeliver UI)`
- [ ] T08 `feat(api): API tokens UI, OpenAPI via Scramble, docs/API.md recipes (Zapier/Make, signature verify)`
- [ ] T09 `test(api): contract tests against OpenAPI`

## M16 — Packs content, onboarding, hardening (`m16-packs-hardening`) · spec 17, 19, 20, 21
- [ ] T01 `feat(packs): generic pack templates, workflows, recurring, dashboards`
- [ ] T02 `feat(packs): general_clinic pack content`
- [ ] T03 `feat(packs): eye_clinic metadata (entities, fields, pipelines, views, menu, roles)`
- [ ] T04 `feat(packs): eye_clinic templates en/sw (SMS + email)`
- [ ] T05 `feat(packs): eye_clinic workflows (13) + recurring + dashboards + PDF templates`
- [ ] T06 `feat(packs): demo data seeders (--mode=full)`
- [ ] T07 `test(packs): simulator tests for every pack workflow`
- [ ] T08 `feat(onboarding): wizard end-to-end`
- [ ] T09 `feat(privacy): privacy centre (export, erase, restrict), clinical access log, retention jobs`
- [ ] T10 `feat(security): headers/CSP, SSRF guard, rate limits review, log masking`
- [ ] T11 `perf: indexes, query budgets, code splitting, load test command`
- [ ] T12 `docs: RUNBOOK (cPanel & VPS), PROVIDERS, API, CHANGELOG`
- [ ] T13 `chore(release): full-spec audit (every spec file → docs/reviews/FINAL-review.md), fix gaps, Lighthouse/a11y pass`
- [ ] T14 `release: v1.0.0 — tag, GitHub Release, deploy to cPanel staging via Actions, smoke test, deploy production`
