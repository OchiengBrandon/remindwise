# 05 — Scheduling: Appointments, Visits, Resources, Calendar, Holidays

## 1. Tables
- `appointment_types`: `id, tenant_id, key, name json, description, duration_minutes, buffer_before, buffer_after, color, icon, resource_types_required json, default_resource_id, price_minor null, requires_deposit bool, deposit_minor, prep_instructions json (shown in templates as {{appointment.prep}}), allow_online_booking, max_per_day null, is_active, sort_order, attributes json`
- `resources`: `id, tenant_id, branch_id, type (practitioner|room|equipment — choices in DB), name, user_id null, color, capacity, is_bookable, is_active`
- `availability_rules`: `id, resource_id, rrule (weekly pattern), start_time, end_time, valid_from, valid_to, type (available|unavailable)`; plus `availability_exceptions` (date, all_day, start, end, reason).
- `appointments`: `id, tenant_id, branch_id, person_id, appointment_type_id, resource_ids json, primary_user_id, starts_at, ends_at, status (pipeline key from `pipelines` where entity=appointment), confirmation_status (pending|confirmed|declined|no_response), confirmed_via (sms|email|call|online|staff), source, booked_by, rescheduled_from_id, recurrence_id null, cancellation_reason (choices), notes (encrypted), attributes json, checked_in_at, started_at, completed_at, no_show_marked_at`
- `appointment_series` (recurring bookings, e.g. weekly physio): `id, tenant_id, person_id, rrule, appointment_type_id, resource_ids, until/count, created_by` — generates appointments ahead (horizon setting `scheduling.series_horizon_days`).
- `visits`: `id, tenant_id, branch_id, person_id, appointment_id null, visit_type_key (choices), visited_at, primary_user_id, outcome_key (choices), follow_up_due_at, recall_interval (ISO8601 duration from choices), recall_due_at (computed), notes (encrypted), attributes json`
- `waitlist_entries`: `person_id, appointment_type_id, preferred_dates json, preferred_times, status, notified_at` — when a slot frees (cancellation), event `slot.released` → workflow can SMS the waitlist ("Reply 1 to take Tue 10:00").
- `holiday_calendars` & `holidays`: `calendar_key (KE, UG…), date, name json, is_half_day` — seeded with Kenya public holidays for current + next year; editable; tenant chooses calendar(s) in settings; also tenant closures (`tenant_closures`: date range, branch, reason).

## 2. Status pipeline (appointment) — seeded data, not enum
`booked → confirmed → arrived → in_progress → completed`; side stages `no_show, cancelled, rescheduled`. Transitions & required fields per pipeline definition.

## 3. Features
- **Calendar**: day / week / month / resource columns / agenda; drag to move/resize (conflict + availability check, holiday warning), click-to-book quick form (person search or quick-create), colour by type/status/practitioner, filter by branch/resource, print day sheet.
- **Today board** (reception): columns by status (Expected, Arrived, In progress, Done, No-show), one-tap check-in, walk-in quick add, waiting-time timers, SMS the person from the card.
- **Slot finder**: next available slots by type/resource/branch (used by UI, API, SMS "reply 1/2/3" offers).
- **Reschedule flow**: keeps history (`rescheduled_from_id`), emits `appointment.rescheduled` (workflows recompute waits).
- **No-show automation**: command marks `booked/confirmed` appointments past `starts_at + scheduling.no_show_grace` with no check-in as `no_show` (configurable: auto vs suggest) → event.
- **Visits**: created on appointment completion (setting: auto-create visit) or manually; drives `last_visit_at` and `recall_due_at` (= visited_at + recall_interval).
- **Online booking page** (public, per branch, feature flag): pick type → slot → details → OTP SMS verification → booked; branding from settings; emits `appointment.booked` with source `online`.
- **ICS**: appointment confirmation emails include `.ics`; per-user private iCal feed URL for staff calendars.
- **Recurring appointment series** with skip-holiday option.

## 4. Events
`appointment.booked, .confirmed, .declined, .rescheduled, .cancelled, .checked_in, .started, .completed, .no_show, .status_changed, .reminder_due` (via date trigger), `visit.created, .completed, visit.recall_due` (date trigger), `slot.released`, `waitlist.joined`.

## 5. Acceptance
- Double-booking prevented per resource capacity unless setting allows overbooking.
- Rescheduling an appointment moves pending reminder waits in all running workflow runs bound to it (integration test with module 11).
- Holidays from DB block booking and shift "skip holidays" waits.
