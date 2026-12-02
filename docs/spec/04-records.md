# 04 — Records: People, Contacts, Address Book, Groups, Tags, Import/Export

## 1. `people` (the business's customers/patients/members — label from terminology)
| col | type | notes |
|---|---|---|
| id | ulid | |
| tenant_id, branch_id | | |
| number | string | from `records.person_number_format` per tenant sequence (`number_sequences` table: `tenant_id, entity_key, prefix, year, next_value` with row lock) |
| title, first_name, middle_name, last_name | string | |
| display_name | string | computed via entity `title_template` |
| gender | string null | choices from field def |
| date_of_birth | date null | |
| phone_primary | encrypted | E.164 |
| phone_primary_hash | char(64) index | HMAC blind index for search/dedupe |
| phone_secondary (+hash) | | |
| email (+hash) | encrypted | |
| national_id (+hash) | encrypted null | |
| preferred_language | string | `en`, `sw`… |
| preferred_channel | string | `sms|email|both` |
| preferred_contact_time | string null | `morning|afternoon|evening|any` — respected by `wait_until_window` |
| address_line, town, county, postal_code | | |
| guardian_person_id / guardian_contact_id | null | messages for minors can route to guardian (setting `records.minor_age`) |
| source | string | walk_in, referral, import, api, web_form, sms_keyword |
| referred_by_type/id | null | |
| status | string | `active, inactive, deceased, merged, archived` |
| merged_into_id | null | |
| last_visit_at, next_appointment_at, last_message_at, last_inbound_at | timestamp null | denormalised |
| lifetime_visits, no_show_count | int | denormalised |
| avatar_path | null | |
| attributes | json | pack fields |
| created_by, updated_by, timestamps, soft deletes | | |

### `consents` (per person, per channel, per category — not booleans on the row)
`id, tenant_id, person_id, channel (sms|email), category (transactional|reminder|marketing|survey), status (granted|denied|withdrawn), source (form|import|sms_keyword|email_link|api|verbal_staff), evidence json (ip, user, message id), recorded_by, recorded_at` — latest row per (person, channel, category) wins; history kept.
Category list and default consent per category are **settings** (`privacy.consent.defaults`).

## 2. Contacts (address book)
`contacts`: same contact fields as people (names, organisation, job_title, phones, emails, address, tags, attributes, notes) + `type` (choices from field def: supplier, lab, referrer, staff, corporate, next_of_kin, other). Contacts are messageable and can belong to groups.

## 3. Groups & tags
- `groups`: `id, tenant_id, name, description, type (static|dynamic), entity_scope json (people|contacts|both), list_view_id (dynamic), color, member_count_cached, remote_sync json ({provider_id, remote_group_id, last_synced_at}), is_archived`
- `group_members`: `group_id, member_type, member_id, added_by, added_at, source` (unique)
- `tags` + `taggables` (polymorphic, coloured tags, tag groups).
- Dynamic groups re-evaluate at use time; member count refreshed by `segments-sweep`.

## 4. Address-book tools
- Universal **People & Contacts search** (name, number, phone, email, national id hash) with ⌘K.
- **Duplicate finder**: rules from setting `records.duplicate_check_fields`; background scan screen listing likely duplicates with score; **Merge** wizard field-by-field pick → moves appointments, visits, custom records, messages, consents, workflow runs, group memberships, notes, files; audit + reversible within 7 days (`merge_snapshots`).
- **Paste numbers** box: parse mixed separators/formats, dedupe, validate, show network, create contacts/add to group.
- **vCard / CSV / XLSX import** (see §5). **Export** (permission `records.export`, audited).
- **Bulk edit** selected rows (any editable field), bulk tag, bulk group add/remove, bulk consent update (with evidence note), bulk archive.
- **Birthdays & anniversaries** list view seeded (any date field).
- **Contact cards** printable/QR (vCard of the business for customers to save).

## 5. Import wizard (generic for any entity)
1. Upload CSV/XLSX (streamed; max size setting).
2. Pick entity (people, contacts, appointments, visits, any custom entity).
3. Column mapping UI: auto-match by header ↔ field label/key; transform options per column (trim, title case, date format picker, phone default country, split full name, value mapping for selects with "create missing choice").
4. Duplicate strategy: skip / update existing / create anyway; match keys (phone, number, national id, email).
5. Consent options for imported records (channel × category + evidence note — required when marketing granted).
6. Dry run → preview first 50 + error count; download error report CSV.
7. Run as background job (`imports` queue) with progress bar (Reverb or polling), cancellable; `imports` table stores mapping for reuse ("Import template").
8. Emits `record.imported` per row (bulk-optimised) — workflows can opt in/out of triggering on imports (trigger flag `include_imports`, default false).

## 6. Notes, tasks, documents, timeline
- `notes` (polymorphic, rich text, pinned, mentions → in-app notification, visibility roles).
- `tasks`: `id, tenant_id, title, description, related_type/id, assignee_user_id | assignee_role, due_at, priority (choices), status (open, in_progress, done, cancelled), created_by (user|workflow run id), completed_at`. My Tasks screen, overdue badges, reminders to staff via notifications.
- Documents via medialibrary collections per entity (categories from field def), preview images/PDF.
- **Timeline**: merged chronological feed of record changes, messages (in/out, status), emails (opens/clicks), appointments, visits, workflow steps, notes, tasks, payments (integrations).

## 7. Screens
People list · Person record (tabs from `record_tabs`) · Contacts list/record · Groups (list, members, dynamic rule editor with live count) · Tags manager · Duplicates · Imports (history, templates) · My Tasks.

## 8. Events emitted (see 10)
`person.created/updated/deleted/merged/status_changed/field_changed/consent_changed/birthday` (via date trigger), `contact.*`, `group.member_added/removed`, `record.imported`, `task.created/completed/overdue`, `note.created`.

## 9. Acceptance
- Phone search works on encrypted data via blind index; no plaintext phone in DB.
- Merge moves every related row (tested per relation) and is reversible.
- Import of 50,000 rows completes in shared mode via chunked jobs without timeouts.
