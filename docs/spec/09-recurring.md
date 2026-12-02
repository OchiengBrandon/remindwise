# 09 — Recurring Messages & Schedules

Recurring sends that don't need a full workflow (and can also start workflows). All recurrence is **RRULE (RFC 5545)** stored in DB, computed in the schedule's timezone.

## 1. Types (`recurring_schedules.kind`)
| kind | Example |
|---|---|
| `broadcast` | "Every Monday 08:00 send weekly tips to group *Diabetic patients*" |
| `per_person` | "Daily at 08:00 and 20:00 for 30 days: eye-drop reminder to this patient" (created from record, workflow node, or API) |
| `per_record` | "Every 3 months until policy end: premium reminder for this policy record" |
| `segment_enrol` | "1st of each month 09:00: enrol everyone in segment *No visit 12m* into workflow *Recall*" |
| `report` | "Every Friday 17:00 email *Weekly delivery report* to Clinic Admin role" |
| `internal` | "Every weekday 07:30 SMS the practitioner their schedule for today" (uses a template with a related list) |

## 2. Tables
### `recurring_schedules`
`id, tenant_id, branch_id null, name, kind, status (active|paused|ended|draft), rrule (text, e.g. FREQ=WEEKLY;BYDAY=MO;BYHOUR=8;BYMINUTE=0), dtstart, until null, count null, timezone, exdates json, rdates json, skip_holidays bool, holiday_policy (skip|shift_next_working_day|shift_previous_working_day|send_anyway), respect_quiet_hours bool, jitter_seconds, target json, action json, conditions json (JSON-logic evaluated per occurrence/recipient), max_occurrences_per_recipient null, end_when json (JSON-logic e.g. record stage = closed), next_run_at (indexed), last_run_at, occurrences_count, created_by, source_type/id (manual|workflow|api|pack)`
- `target`: `{type: person|contact|record|group|segment|list_view|role|users|phone_list, ids:[...], list_view_id, group_id}`
- `action`: `{type: send_sms|send_email|send_multichannel|start_workflow|send_report|create_task|http_request, template_key, channel_mode, workflow_id, report_id, category, sender, identity, variables}`

### `recurring_occurrences`
`id, schedule_id, occurrence_at, status (pending|running|done|skipped|failed), skipped_reason, recipients_count, messages_created, started_at, finished_at, error` — unique `(schedule_id, occurrence_at)` (idempotency).

## 3. Engine
- `remindwise:schedule-triggers` (every minute): claim schedules with `next_run_at <= now` → create occurrence row (unique) → `RunRecurringOccurrence` job → resolve target → evaluate conditions → create messages / enrol workflow / generate report with idempotency key `recurring:{schedule}:{occurrence_at}:{recipient}` → compute and save next `next_run_at` (using php-rrule, timezone-aware, after now, applying exdates & holiday policy).
- Downtime catch-up: occurrences missed within `recurring.catchup_window` (setting, default PT2H) run late; older are recorded `skipped (missed)`.
- DST-safe (in case of non-EAT tenants).
- `end_when` evaluated each run; schedule auto-ends.

## 4. UI
- **Recurring** screen: list (name, kind, next run in words + exact, target count, status), filters, pause/resume, duplicate, run now (test), history of occurrences with drill-down to messages.
- **RRULE builder** component (shared with composer & workflows): frequency (minutely disabled; hourly, daily, weekly, monthly, yearly), interval, weekdays chips, monthly by date or "2nd Tuesday", times (multiple per day), start/end (never, on date, after N), exceptions calendar, holiday policy, timezone; **preview next 20 occurrences** (TS `rrule` lib, server-confirmed), human description ("Every 2 weeks on Monday at 8:00 AM until 31 Mar 2027").
- From a record: "Set up recurring reminder…" (per_person/per_record) with template picker.
- Workflow node `create_recurring_schedule` and `stop_recurring_schedule`.

## 5. Events
`recurring.occurrence_started`, `recurring.occurrence_completed`, `recurring.ended`.

## 6. Acceptance
- Occurrence uniqueness under concurrent schedulers.
- Holiday shift and exdates verified against seeded KE holidays.
- "Twice daily for 30 days" produces exactly 60 messages, none in quiet hours unless exempt.
