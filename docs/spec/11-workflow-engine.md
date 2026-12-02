# 11 — Workflow Engine

Durable, versioned, event-driven state machine executing designer graphs. Business logic of reminders/recalls/follow-ups exists **only** as workflow data.

## 1. Tables
- `workflows`: `id, tenant_id, key, name, description, category (from message_categories), folder, icon, color, status (draft|active|paused|archived), current_version_id, owner_user_id, tags, timestamps`
- `workflow_versions`: `id, workflow_id, version_no, state (draft|published|archived), graph json (nodes, edges, viewport, notes), compiled json, depends_on json (entities/fields/templates/events used), validation json, published_by, published_at, change_note`
- `workflow_triggers`: `id, tenant_id, workflow_id, version_id, type (event|date|schedule|segment|keyword|manual|webhook|api), event_key, config json, next_fire_at null (schedule), is_active` — index `(tenant_id, type, event_key, is_active)`
- `workflow_trigger_cursors`: `trigger_id, last_scanned_until`
- `workflow_runs`: `id, tenant_id, workflow_id, version_id, trigger_id, subject_type/id, context_type/id, status (running|waiting|completed|goal_met|cancelled|failed|paused), current_node_ids json (parallel branches), vars json, dedupe_key, started_at, finished_at, cancel_reason, error, is_test bool, virtual_clock_at null`
  - unique `(tenant_id, dedupe_key)` where status in active set (enforced in code + partial index on PG; MySQL via `active_dedupe_key` nullable unique column set null on finish)
- `workflow_run_steps`: `id, run_id, node_id, node_type, branch, attempt, status (ok|waiting|skipped|failed), input json, output json, message_id null, error, started_at, finished_at`
- `workflow_wakeups`: `id, tenant_id, run_id, node_id, wake_at (index), kind (delay|until|window|timeout|retry|recompute), payload json, claimed_at, claimed_by, attempts`
- `workflow_waits`: `id, run_id, node_id, kind (event|reply|email_event|delivery), match json (event_key, subject id, message id, keywords, phone_hash), expires_at` — indexed for matcher lookups
- `workflow_stats_daily`: `workflow_id, version_id, node_id, date, entered, completed, failed, waiting, branch_counts json`

## 2. Node catalogue
Each node = **PHP `NodeHandler`** (validate config, execute, resume) + **TS node component** + **inspector JSON schema**; registered in `NodeRegistry`; availability toggled per tenant/pack via `workflow_node_availability` (data). Document every node in `docs/WORKFLOW_NODES.md`.

### Triggers (start nodes) — see 10
`trigger_event, trigger_date, trigger_schedule, trigger_segment, trigger_keyword, trigger_manual, trigger_webhook` (a workflow may have several triggers).

### Flow
| node | behaviour |
|---|---|
| `wait_duration` | e.g. P2D; options: business days only, skip holidays/closures |
| `wait_until` | until expression time (e.g. `context.starts_at − PT2H`); if past: run now / skip / end (config) |
| `wait_window` | until next allowed window (weekday/time ranges, person `preferred_contact_time`, quiet hours) |
| `wait_for_event` | until event matching filter for subject/context; branches `event`, `timeout` |
| `wait_for_reply` | inbound SMS/email from subject; keyword sets → branches; `other`, `timeout`; captures reply text to var |
| `wait_for_delivery` | after a send node: `delivered`, `failed`, `timeout` |
| `wait_for_email_event` | `opened`, `clicked(link)`, `bounced`, `timeout` |
| `condition` | JSON-logic → `true/false` |
| `switch` | value → N branches + default |
| `split_percent` | A/B/n random (seeded by run id) |
| `split_parallel` + `join` | run branches concurrently; join waits for all/any |
| `goal` | global listener condition; when met at any time → jump to goal node path (e.g. stop reminders once confirmed) |
| `loop` | repeat sub-path N times / until condition / per RRULE, with max iterations |
| `rate_guard` | per-subject cap (count per period) → `pass` / `blocked` |
| `go_to` | jump to labelled node (cycle-safe with loop counter) |
| `end` | complete (optional outcome label) |

### Messaging
`send_sms, send_email, send_multichannel (prefer channel / fallback rules), send_to_group, send_staff_notification (users/roles; in-app/SMS/email), send_survey (question template + valid answers → var + branches by range), send_reply (in conversation context)`.
Common config: template key/version or inline, variables override, category, sender/identity override, recipient field (person phone, guardian, custom field), schedule-into-window, require consent (default per category), attach links, store message id in var.

### Data & actions
`update_field (subject|context|related; expression values), change_stage, create_record (any entity), create_appointment (slot finder), cancel_appointment, add_tag, remove_tag, add_to_group, remove_from_group, set_consent, set_variable, create_task, assign_conversation, create_recurring_schedule, stop_recurring_schedule, start_workflow, cancel_runs (of workflow X for subject), emit_event (custom event), http_request (integration connection or raw; response mapping to vars; secrets by reference), integration_action (any action exposed by an integration — e.g. mpesa_stk_request, google_calendar_create_event), generate_document (PDF template → attach/store), log_note`.

All nodes: `label, notes, on_error (retry N with backoff | continue | error branch | fail run), timeout`.

## 3. Execution model
1. **Start**: trigger match → create run (vars initialised from trigger payload) → `AdvanceRun` (`workflows` queue).
2. **AdvanceRun**: acquire run lock (`Cache::lock("wf-run:{id}", 30)`) → for each active node: `handler->execute(ctx)` returns `Next(edgeKey)`, `Wait(wakeup|wait)`, `End(outcome)`, `Fail(error)` → persist step → continue until wait/end or `workflows.max_steps_per_run`.
3. **Resume**: wake-up scanner (every minute) or matcher (events/replies/DLR) → `ResumeRun(run, node, signal)`.
4. **Context binding & recompute**: compiled `depends_on` lists context fields used by waits. On `appointment.rescheduled` / field change, `RecomputeRunWaits` recalculates `wake_at` for runs waiting on those fields. On context cancelled/deleted → per-trigger policy (`cancel_run` default).
5. **Person safety**: before any messaging node, re-check person status (deceased/merged → cancel run), consent, suppression.
6. **Versioning**: runs pinned to version. Publish dialog: "Migrate N waiting runs to v{n}" — only for runs whose current node id exists in the new version.
7. **Pause**: workflow pause → wakeups deferred (not lost); tenant-wide pause → same for all.
8. **Errors**: failed runs appear in Runs explorer with retry-from-node.
9. **Simulator**: same engine with `is_test=true`, `VirtualClock`, `log` driver unless "real send to my number" (role-gated). Step-by-step or run-to-end; shows path and rendered messages.

## 4. Compiler & validator (on save & publish)
Single trigger-or-more; all nodes reachable; every output edge connected or explicitly ends; waits have timeouts where required; loops bounded; templates exist and render with sample data in all languages; referenced fields/entities/events exist & active; reply nodes require an inbound-capable route for that channel (warn/block per setting); category vs consent; no clinical variables; estimated messages per subject (warn if > threshold). Produces `compiled` (adjacency map, node configs normalised, `depends_on`).

## 5. Expressions
JSON-logic subset + custom ops: `var, ==, !=, <, <=, >, >=, and, or, not, in, contains, starts_with, ends_with, is_empty, between, add (dates/durations), sub, now, today, days_between, age, field_changed, previous (old value), count_related (entity, filter), exists_future_appointment, in_segment (list_view_id), has_tag, consent (channel, category), last_message_status`. Evaluated server-side; TS mirror for designer previews.

## 6. Performance & safety
- Wake-up claim: `UPDATE … SET claimed_at=now, claimed_by=:worker WHERE id IN (SELECT … WHERE wake_at<=now AND claimed_at IS NULL ORDER BY wake_at LIMIT n FOR UPDATE SKIP LOCKED)`; MySQL 8 supports SKIP LOCKED; stale claims reset after 10 min.
- 100k waiting runs supported; indexes on `wake_at`, waits match keys.
- Per-tenant fairness: scanner round-robins tenants.

## 7. Acceptance
- Every node handler has unit tests; each seeded pack workflow has a simulator test asserting exact path & messages.
- Rescheduling moves waits; cancelling ends runs; duplicate trigger events never create duplicate runs.
