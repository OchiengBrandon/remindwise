# 08 — Templates & Messaging Studio

## 1. Unified message model
### `messages` (outbox + log for all channels)
| col | notes |
|---|---|
| id (ulid), tenant_id, branch_id | |
| channel | sms, email |
| direction | outbound, inbound |
| idempotency_key | unique per tenant (`source:subject:context:node:occurrence`) |
| recipient_type/id | person, contact, user, raw |
| to_address | E.164 or email (encrypted + hash) |
| category | from `message_categories` (DB: transactional, reminder, marketing, survey, otp, system — with consent/quiet-hours/footer rules per category) |
| source_type/id | workflow_run_step, campaign, recurring_occurrence, manual, api, system, reply |
| template_id, template_version | |
| subject (email), body_rendered | encrypted at rest (setting) |
| encoding, segments (sms) | |
| provider_id, sender_id_id / email_identity_id | |
| status | engine enum: draft, scheduled, queued, deferred, sending, submitted, sent, delivered, failed, rejected, bounced, expired, unknown, skipped, cancelled |
| skip_reason | from `skip_reasons` catalogue: opted_out, no_consent, invalid_address, frequency_capped, quiet_hours_dropped, insufficient_credit, person_inactive, render_error, suppressed, paused, duplicate |
| scheduled_for, deferred_from, submitted_at, delivered_at, failed_at | |
| attempts, last_error_code, last_error_message | |
| provider_message_id (index), provider_status_raw | |
| cost_minor, currency, credits_reserved, credits_consumed | |
| conversation_id | |
| meta json | variables snapshot (non-PII), link ids |
| created_by | |

### `message_events` — append-only timeline: `message_id, type, at, data json` (queued, routed, submitted, dlr, opened, clicked, retry, failover, cancelled).

### `conversations` — `id, tenant_id, channel, address_hash, party_type/id, status (open|resolved|snoozed), assigned_user_id, last_message_at, unread_count, snoozed_until, labels json`.

## 2. Templates (SMS)
`sms_templates`: `id, tenant_id, key, name, category, language, body, variables_used json, segment_estimate, encoding, sender_id_id null, remote json ({provider_id, remote_id, approval_status, synced_at}), is_active, version, tags`.
- Multi-language variants share `key`; renderer picks person's `preferred_language` → tenant locale → first.
- **Versioning**: editing creates version N+1; messages store version; workflows pin to key (latest) or a version (option).

## 3. Variable system (shared SMS/email)
- Syntax `{{path|filter:arg}}`; safe custom renderer (no Blade/Twig execution of user input). Filters: `date:"fmt"`, `time`, `relative` ("tomorrow", "in 3 days" — localised), `money`, `upper/lower/title`, `default:"x"`, `truncate:n`, `first_word`, `phone_local`, `ordinal`, `plural:"one","many"`, `sw/en` locale-aware.
- Special tokens: `{{link:<link_key>}}` tracked short link from `link_destinations` table (booking page, map, payment instructions, review page, custom URL), `{{optout_link}}`, `{{preferences_link}}`, `{{reply_keywords.confirm}}` (from settings), `{{business.*}}`, `{{branch.*}}`, `{{practitioner.*}}`, `{{person.*}}`, `{{appointment.*}}`, `{{visit.*}}`, `{{record.*}}` (context custom record), `{{run.vars.*}}`, `{{integration.mpesa.paybill}}` etc.
- **VariableCatalog** built from field definitions + system providers; returns tree with type & sample for the picker; excludes `is_clinical` unless allowed.
- **Linter** (on save/publish/send): unknown variables, clinical fields, missing default for optional fields, segments > max, unexpected unicode, marketing w/o opt-out footer, untracked raw URLs, language variant missing, sender category mismatch.

## 4. Composer (React, shared)
Recipient picker (people, contacts, groups, list views/segments, paste numbers, file upload with personal columns) · channel selector (SMS / Email / Both / Fallback) · template or freeform · variable chips · SMS **segment meter** (encoding, parts, chars left, cost) · GSM fix button · email designer drawer · sender/identity picker · category · schedule: now / later / **recurring** (RRULE builder → creates a recurring schedule, see 09) · send test to self · **review step** with audience breakdown: will send / skipped by reason (opt-out, consent, invalid, duplicates, caps) / total cost / credit check.

## 5. Studio screens
1. **Quick Send** (single or few recipients; mobile-optimised).
2. **Campaigns**: `campaigns` table (`id, name, channel_mode, audience json, template refs, schedule, status draft|scheduled|sending|paused|completed|cancelled, stats json, ab_test json`) — wizard (Audience → Content → A/B optional → Schedule → Review), live progress, pause/resume/cancel remaining, results (delivered, failed by reason, replies, clicks, conversions = goal event within N days e.g. appointment booked).
3. **Scheduled**: calendar + list of everything that will send (campaigns, recurring occurrences, workflow sends with known wake time), cancel/reschedule/edit.
4. **Outbox / Log**: filters (channel, status, category, source, provider, date, recipient), message drawer with event timeline, retry, resend, cancel, export.
5. **Inbox**: conversation list (filters: unread, assigned to me, unknown numbers, label), thread view with person card, reply (SMS/email by channel), quick replies (templates), assign, label, snooze, resolve, create person from unknown, "convert to task", keyword auto-responses (`keyword_responses` table: keyword(s), match type, response template, action e.g. start workflow, set consent).
6. **Templates library** (SMS & email tabs, categories, languages, usage, performance: delivery %, reply %, click %).
7. **Suppression & consent**: per channel list (opt-out keyword, manual, bounce, complaint), import/export, re-subscribe with evidence.
8. **Short links**: `link_destinations` + `short_links` (`code, destination_id, message_id, clicks, first_click_at`), link analytics.
9. **Delivery analytics**: rate by provider/network/sender/template/hour, failure reasons (from status maps), cost trends, reply/click rates.

## 6. Dispatch pipeline
1. Producers (workflow node, campaign expander, recurring runner, manual, API) create `messages` with `scheduled_for` (default now) — **idempotency_key** unique; duplicates silently return existing.
2. `remindwise:outbox-dispatch` (every minute) + immediate dispatch for "now" messages: claim due rows (`FOR UPDATE SKIP LOCKED` / atomic claim), run **gates**, render, reserve credits, route, group into batches by provider+sender/identity, dispatch `SendBatchJob` on `sms`/`email` queue.
3. Driver result → status `submitted` (+ provider ids) or retry/failover.
4. DLR/webhook → `delivered/failed/...` → events (`message.delivered`, `message.failed`, …) → workflow waits resolve.
5. Sweeper → `unknown` after `sms.dlr_unknown_after`.
6. Inbound → normalise → conversation → keyword handling (opt-out/in, confirm/decline/reschedule, custom keywords) → `message.received` event → workflow reply waits.

## 7. Opt-out / keywords
- Keyword sets from settings (multi-language). Matching: trim, uppercase, strip punctuation; exact or first-word match (setting).
- STOP → withdraw consent for SMS marketing (+ all categories if `STOPALL`), add to suppression (scope per setting), send confirmation template `system.sms_optout_ack` (transactional; only once).
- START → re-grant with evidence.

## 8. Acceptance
- Idempotency: replaying any producer twice never duplicates a message.
- Gate order covered by tests; every skip has a reason visible in UI.
- 20k-recipient campaign batches correctly with provider batch limits and rate limits.
