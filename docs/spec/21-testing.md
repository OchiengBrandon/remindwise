# 21 — Testing Strategy

## 1. Layers
- **Unit (Pest)**: SegmentCalculator, GSM fixer, template renderer & filters, linter, ExpressionEvaluator ops, RRULE next-occurrence with holidays/exdates, price resolution, phone normaliser, status map resolution, query definition compiler, pack diff.
- **Feature (Pest)**: every controller/action with authorisation matrix (allowed/denied per role), tenant isolation dataset test across **all** tenant models, settings precedence, metadata-driven validation, imports, merge, appointments & availability, outbox gates order, idempotency, routing/failover/circuit, each driver with `Http::fake` using documented payloads (Onfon send/balance/groups/templates/DLR GET; AT send/DLR/inbound; Generic HTTP preset), email drivers with fake transports + webhook signatures, tracking endpoints, unsubscribe, workflow node handlers (each), engine concurrency (two workers, one run), recompute on reschedule, date scanner (lookback, Feb 29, timezone), recurring occurrences uniqueness, triggers catalogue emission (every built-in event), custom events via API, integrations (M-Pesa recorded payloads, inbound webhook HMAC, OAuth token refresh with fake), wallet concurrency & reconciliation, API contract vs OpenAPI, outbound webhook signing/retry, privacy export/erase, SSRF guard, secret masking.
- **Pack simulator tests**: every seeded workflow in every pack runs in the simulator with virtual clock asserting exact path & rendered messages (en & sw).
- **Frontend (Vitest)**: DynamicForm schema generation, FieldRenderer types, condition builder ↔ JSON-logic round trip, RRULE builder output, segment meter, workflow graph serialise/deserialise, designer validation messages.
- **E2E (Playwright)**: onboarding wizard; booking → reminder in Scheduled; build/publish workflow on canvas & fire; mark order ready → SMS in Dev Outbox; campaign to group with review step; inbox reply YES confirms appointment (simulated inbound).
- **Load (scripted artisan command `remindwise:loadtest`)**: 50k people, 100k waiting runs, 20k campaign in shared mode within cron windows.

## 2. Tooling & rules
- Pest parallel; MySQL 8 in CI (plus a PostgreSQL job weekly); factories for every model with states; `Clock::fake()`; `Sms::fake()`, `Email::fake()`, `Integrations::fake()`.
- Coverage ≥ 85% for `app/Domain`, 100% for engine-critical classes (gates, engine executor, wake-up claimer, wallet).
- Tests live with the commit that introduces behaviour (see CLAUDE.md §5).
