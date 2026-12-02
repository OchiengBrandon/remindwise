# 10 — Trigger Points & Event Catalogue

Every automation starts at a **trigger point**. Trigger points are discoverable in the designer from a DB catalogue — built-in events are registered by code modules, **custom events are pure data**.

## 1. Tables
### `event_definitions`
`id, tenant_id null (null = built-in/global), key (e.g. appointment.confirmed, custom.lab_result_ready), category (records, scheduling, messaging, email, workflows, recurring, integrations, billing, system, custom), label json, description json, subject_entity_key (whose run it starts — e.g. person), context_entity_key null, payload_schema json (JSON Schema → variables available in designer), source (builtin|custom|integration), is_active, sample_payload json`

### `domain_events` (event store / outbox for triggers)
`id, tenant_id, key, subject_type/id, context_type/id, payload json, occurred_at, source (ui|api|webhook|system|import|workflow), actor_type/id, correlation_id, processed_at, matched_triggers_count` — written in the same DB transaction as the change (transactional outbox), processed by `ProcessDomainEvent` job. Retained per retention setting.

## 2. Built-in trigger points (register all)
**People / contacts / records**: `person.created, person.updated, person.field_changed (field, from, to), person.status_changed, person.merged, person.consent_changed, person.tag_added, person.tag_removed, person.group_joined, person.group_left, contact.* (same), record.created/updated/field_changed/stage_changed/deleted (any entity, filter by entity), record.sla_breached, record.imported, task.created, task.overdue, task.completed, note.created`

**Scheduling**: `appointment.booked, .confirmed, .declined, .rescheduled, .cancelled, .checked_in, .started, .completed, .no_show, .status_changed, visit.created, visit.completed, slot.released, waitlist.joined`

**Date-relative (virtual, via scanner)**: any date/datetime field on any entity with offset & time-of-day, e.g. `appointment.starts_at −2d @09:00`, `person.date_of_birth anniversary @08:30`, `visit.recall_due_at −14d`, `record(order).promised_date +1d`, `record(policy).end_date −30d`. Options: `anniversary`, `only_future`, `business_days_only`, `skip_holidays`.

**Inactivity / absence (virtual)**: "no visit in N days", "no inbound reply in N days", "no appointment booked in N days after X" — implemented as date-relative on denormalised fields (`last_visit_at + N`).

**Messaging**: `message.sent, message.delivered, message.failed (reason), message.received (keyword, from known/unknown), message.keyword.<KEYWORD>` (from keyword table), `message.opted_out, message.opted_in, conversation.assigned, conversation.unanswered (N minutes)`

**Email**: `email.delivered, email.opened, email.clicked (link key), email.bounced, email.complained, email.unsubscribed, email.received`

**Workflows / recurring**: `workflow.run_started, workflow.run_completed, workflow.goal_met, workflow.run_failed, recurring.occurrence_completed`

**Segments**: `segment.entered (list_view), segment.exited`

**Integrations**: `payment.received (mpesa C2B / STK, amount, account ref)`, `payment.failed`, `calendar.event_synced`, `integration.sync_failed`, `webhook.received.<endpoint_key>` (inbound webhooks with payload mapping, see 13)

**Billing / system**: `credits.low, credits.depleted, provider.down, provider.recovered, import.completed, user.invited, user.joined`

**Schedule / manual**: `schedule.tick` (cron/RRULE trigger in workflow), `manual.enrolled` (bulk action / record button / API)

## 3. Custom trigger points (no code)
- Admin creates an **Event definition** (key `custom.*`, label, subject entity, payload schema via form builder).
- Fire it from: **API** `POST /api/v1/events {key, subject:{type,id|lookup}, context, payload}`; **inbound webhook endpoint** mapped to the event (13); **quick action** button on a record ("Lab results ready" button → fires `custom.lab_results_ready`); **workflow node** `emit_event`; **form submission** (public forms).
- Payload fields become variables in templates (`{{event.payload.lab_name}}`) and conditions.

## 4. Trigger configuration (in workflows; schema shared)
```json
{"type":"event","event_key":"record.stage_changed",
 "filters":{"entity":"spectacle_order","to_stage":"ready_for_collection"},
 "condition":{"and":[{"!=":[{"var":"person.status"},"deceased"]}]},
 "include_sources":["ui","api","webhook"],"include_imports":false,
 "reentry":"once_per_context","dedupe_key":"{{workflow.id}}:{{subject.id}}:{{context.id}}",
 "delay":null}
```
Re-entry policies: `once_ever, once_per_context, once_per_period (P30D), allow_concurrent, restart_if_running`.

## 5. Matching engine
`ProcessDomainEvent` → load active triggers indexed by `(tenant_id, event_key)` (cached) → apply filters + JSON-logic condition → re-entry/dedupe → create run → `AdvanceRun`. Also resolves `wait_for_event` waits and goal listeners for running runs bound to the same subject/context.

## 6. UI
- **Trigger Points** catalogue screen: searchable list of all events (built-in + custom), description, payload variables, "Used by N workflows", recent occurrences (last 50 from `domain_events`), "Create workflow from this trigger".
- **Event log** (debug): filter by key/subject/date → see which triggers matched or why not (stored match diagnostics).
- **Custom events** editor.

## 7. Acceptance
- Every built-in event has a definition row, a payload schema, and a test proving it's emitted.
- A custom event created in UI and fired via API starts a workflow with payload variables rendered in SMS.
