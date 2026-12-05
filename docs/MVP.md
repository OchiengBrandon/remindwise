# Eye-clinic go-live track

Fast track for the first clinic (single workspace, `eye_clinic` business type). Built in the planned
architecture (domain modules, tenancy, Settings service, audit) and in the spec's table shapes, but
without the metadata engine and the visual workflow designer: reminders run on `reminder_rules`,
recurring sends on `recurring_schedules`. Lists, stages, wording and message bodies are settings or
seeded rows, editable in the UI.

| # | Feature | Status |
|---|---|---|
| 0 | Settings screen (M02-T07), merged to main | done |
| 1 | Data layer: people, consents, appointment types, appointments, visits, orders, providers, templates, messages, reminder rules, recurring schedules | done |
| 2 | Patients: list/search, form, profile page, consent, CSV import, export | done |
| 3 | Appointments: types, calendar, Today board, statuses, last/next visit, recall | done |
| 4 | Spectacle orders: form + Kanban (stages from settings) | done |
| 5 | SMS: Onfon + Log drivers, provider screen (credentials, test, balance, sender ID), DLR webhook | done |
| 6 | Templates: variables, segment counter, preview; en/sw seeds | done |
| 7 | Outbox, Quick Send, bulk send with review, log, STOP opt-out, quiet hours | done |
| 8 | Reminder rules engine + Reminders screen | done |
| 9 | Recurring schedules | done |
| 10 | Scheduler (one cron line) + database queue worker | done |
| 11 | Dashboard | done |
| 12 | Demo seeder | done |
| 13 | docs/DEPLOY_CPANEL.md | done |
| 15 | Groups: fixed lists and smart groups, members, person profile, send/recurring to a group | done |
| 16 | Inbox: two-way SMS, YES/NO/R replies update appointments with auto-acknowledgement, assign, snooze, resolve | done |
| 14 | Fresh migrate --seed + click-through | ✅ login → patient → appointment → reminders → order ready → SMS log → send → today/providers/settings, mobile, no console errors |

- [x] Sign-in code by SMS after the password (phone required; prompt to add one; trusted browser for `security.sms_code.trust_days`).
- [x] Integrations hub core: catalogue, connect form from schema, test, actions tester, sync runs, masked logs, circuit breaker, SSRF guard, OAuth2+PKCE; HTTP, Slack, Teams, Telegram connectors.
- [x] Google Calendar + Outlook two-way appointment sync (push on change, pull every 5 min or push notifications on vps, conflict policy, private titles by default).
- [x] UI redesign: icon rail + section pills shell, rounded/pill components, display heading font, branding settings wired to the theme (light default, teal/saffron), dashboard charts (stat trends, capsule chart, dot matrix, pill timeline).
- [x] Email step 1: providers (SMTP, Postmark, Mailgun, Resend, SendGrid, SES, log), sending domains with DNS check + scheduled re-check, sender identities, email through `QueueMessage` + `EmailDispatcher`.
- [x] Back to a full labelled sidebar (owner feedback: the rail + pills shell was hard to use); folds to icons.
- [ ] Email step 2: templates, layouts, block designer, preview, lint, .ics.
- [ ] Email step 3: tracking, unsubscribe + preference centre, provider webhooks, auto-suppression.
- [ ] Email step 4: email in reminders/recurring/send, SMS fallback, system emails, platform provider.
- [x] Robust PWA: manifest from branding (workspace name/colour on its own domain), versioned service worker (offline page, build-asset cache, no page/data caching), update prompt, install item + iOS help, offline handling for in-app clicks.
- [x] Shell restyle: sidebar header with workspace + fold button, footer with install/What's new/theme/sign out, avatar account menu in the top bar, KPI cards with icon/value/change, sentence-case headings (Inter default).
- [x] Onfon batch limit (20, auto-adapts), Retry all failed on the message log, live SMS balance on the dashboard.
- [x] Not received page (who never got a send, edit and resend, CSV), Delete all failed on the message log.
- [x] Instant SMS sending (after-response dispatch) and live screens (change stamps: outbox, inbox, dashboard, person messages, menu badges).
