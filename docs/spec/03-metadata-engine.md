# 03 — Metadata Engine (screens change per business type)

## 1. Purpose
Make every business-facing screen **data-driven**: what entities exist, what they're called, which fields they have, how forms/lists/record pages/menus/dashboards/pipelines look. A **Business Pack** is a bundle of this metadata (plus templates, workflows, recurring schedules, roles, settings defaults) applied to a tenant.

## 2. Core vs custom entities
| Core entity key | Physical table | Default terminology (generic pack) |
|---|---|---|
| `person` | `people` | Customer / Customers |
| `contact` | `contacts` | Contact / Contacts (address book, non-customers) |
| `appointment` | `appointments` | Booking / Bookings |
| `visit` | `visits` | Visit / Visits |
| `order` | `custom_records` (pack entity) | Order / Orders |

Core entities have physical columns for performance-critical fields (phone, names, dates, statuses) **plus** `attributes json` for pack-defined fields. All other entities (Rx, vehicles, pets, memberships, policies, loans, students…) are **custom entities** stored in `custom_records`.

## 3. Tables

### `business_types` (platform)
`id, key (generic, eye_clinic, general_clinic, dental, salon, gym, vet, school, garage, sacco, retail…), name json, description json, icon, color, is_active, sort_order`

### `business_packs` (platform, versioned)
`id, business_type_key, version (semver), name, changelog, manifest json, is_published, published_at, created_by`
`manifest` = complete JSON: `terminology, entities, fields, layouts, list_views, record_tabs, menus, dashboards, widgets, pipelines, roles, permissions_matrix, settings_defaults, templates (sms+email), workflows (graph JSON), recurring_schedules, trigger_definitions (custom events), report_definitions, holiday_calendars, sample_data`.
Packs are authored as PHP seeder classes that **emit a manifest** (`database/seeders/Packs/EyeClinicPack.php::manifest(): array`) and stored to DB; platform UI can also import/export manifests as JSON files.

### `tenant_pack_installs`
`id, tenant_id, business_pack_id, version, installed_at, installed_by, item_map json` (manifest item key → created row id + checksum at install, used for diff/merge).

### `terminology`
`id, tenant_id, key, singular json, plural json, article json null` — keys: `person, contact, appointment, visit, practitioner, branch, order, group` + pack-specific keys. Frontend helper `t.term('person', {plural:true})`; backend `Term::get('person')`.

### `entity_definitions`
`id, tenant_id, key, storage (core|custom), base_table, terminology_key, icon, color, title_template, subtitle_template, avatar_field, parent_entity_key null, belongs_to_person bool, is_messageable bool, phone_field_keys json, email_field_keys json, default_list_view_id, settings json (quick_actions, timeline_enabled, allow_attachments, numbering_format), is_active, sort_order`

### `field_definitions`
| col | notes |
|---|---|
| id, tenant_id, entity_key, key | key unique per entity; snake_case |
| label json, help json, placeholder json | |
| type | `text, textarea, number, decimal, currency, percent, date, datetime, time, duration, boolean, select, multiselect, radio, checkbox_group, phone, email, url, relation, relation_many, user, branch, tags, file, image, color, rating, slider, json, address, geo, signature, computed, composite` |
| storage | `column` (physical, name in `column_name`) or `attribute` (in `attributes` json) |
| options json | choices `[{value,label{en,sw},color,icon,is_active}]`, min/max/step/decimals/unit, mask, regex, `relation_entity`, `relation_display`, `composite_schema` (for composite types — e.g. eye Rx per eye), `computed_expression` (JSON-logic), `default_expression` |
| validation json | required_if, unique_scope, min/max dates relative (`today-120y`) |
| flags | `is_required, is_unique, is_searchable, is_filterable, is_sortable, is_pii, is_clinical, is_encrypted, show_in_timeline, is_system (cannot delete), is_active` |
| messaging json | `allow_in_templates` (default true unless clinical), `variable_label` |
| visibility_rules json | `{roles:[...], show_if: <jsonlogic>}` |
| group_key, sort_order | |

Index strategy for `attribute` fields used in filters/sorts: table `record_index (tenant_id, entity_key, record_id, field_key, v_string(191), v_number decimal(20,6), v_date datetime, v_bool)` maintained by an observer; indexed `(tenant_id, entity_key, field_key, v_*)`.

### `custom_records`
`id, tenant_id, branch_id, entity_key, number (per-entity sequence/format), person_id null, parent_record_id null, related json (other relations), title (rendered from title_template), stage_key null, pipeline_key null, status_changed_at, owner_user_id, attributes json, created_by, updated_by, timestamps, soft deletes`

### `form_layouts`
`id, tenant_id, entity_key, context (create|edit|view|quick_create|public_form), name, layout json, is_default`
`layout` schema:
```json
{"sections":[{"key":"main","title":{"en":"Details"},"collapsible":false,"show_if":null,
  "rows":[{"columns":[{"span":6,"field":"first_name"},{"span":6,"field":"last_name"}]}]}]}
```

### `list_views`
`id, tenant_id, entity_key, name json, columns json [{field, width, pinned, format}], filters json (JSON-logic + UI chips), sort json, group_by, is_default, visibility (private|shared|roles), role_names json, owner_user_id, is_segment (usable as audience/workflow segment), icon, sort_order`

### `record_tabs`
`id, tenant_id, entity_key, key, label json, type (overview|related_list|timeline|messages|workflows|documents|notes|tasks|custom_component), config json (related_entity, list_view, permission), sort_order, is_active`

### `menus`
`id, tenant_id, location (sidebar|topbar_quick_create|record_actions|mobile_tabbar), items json` — tree of `{key, label_key|label, icon, type (route|list_view|dashboard|url|divider|group), target, permission, feature, badge {source: list_view_count|query, list_view_id}, children}`.

### `pipelines`
`id, tenant_id, entity_key, key, name json, stages json [{key, label{en,sw}, color, is_initial, is_terminal, is_won, sla (ISO8601 duration) , sla_warn_pct, allowed_next[], required_fields_on_enter[] }], is_default`
Stage change emits `record.stage_changed` (see 10).

### `quick_actions`
`id, tenant_id, entity_key, key, label json, icon, type (send_sms|send_email|change_stage|update_field|start_workflow|open_form|create_related|http_integration), config json, permission, show_if json, sort_order` — buttons on record pages & bulk bars.

## 4. Services
- `Meta::entity('person')`, `Meta::fields('person')`, `Meta::layout('person','create')`, `Meta::listView(id)` — cached per tenant with version bump on change.
- `DynamicValidator::rulesFor(entityKey, context, record?)` → Laravel rules from field definitions (incl. conditional `required_if` via JSON-logic evaluated server-side).
- `RecordRepository::query(entityKey)` → Eloquent builder unified over core table or `custom_records`, with filter translator (JSON-logic → where clauses, using `record_index` for attribute fields).
- `ExpressionEvaluator` (shared with workflows): JSON-logic subset, whitelisted ops.
- `PackInstaller::install(tenant, pack)`, `PackInstaller::diff(tenant, newVersion)`, `PackInstaller::merge(tenant, selections)`.

## 5. React components
- `DynamicForm` (zod from defs, `FieldRenderer` registry by type, `show_if`, composite fields, relation comboboxes with async search, file uploads with progress, autosave drafts).
- `DynamicTable` (server pagination/sort/filter, column chooser, saved views, inline edit, bulk bar with quick actions, export, keyboard nav, row virtualisation).
- `DynamicRecordPage` (header from templates, quick actions, tabs from `record_tabs`, right rail with key fields, active workflows, next appointment, consent status).
- `KanbanBoard` (pipelines; drag → stage change with required-fields modal; SLA badges).
- `FieldRenderer` types each with display/edit/filter variants.

## 6. Designers (admin UI, `settings.manage`)
- **Entity manager**: list entities, create custom entity (key, terminology, icon, belongs to person?, messageable?), enable/disable.
- **Field manager**: add/edit/reorder fields, type-specific options editor, choice list editor with colours, mark PII/clinical/encrypted, preview.
- **Form designer**: drag-and-drop sections/rows/columns, conditional visibility builder, live preview with sample data.
- **List view designer**: columns, filters (visual builder), sort, sharing.
- **Record page designer**: tabs order/visibility, quick actions.
- **Menu designer**: drag tree, icons picker, permission/feature gating, badges.
- **Pipeline designer**: stages, colours, SLA, allowed transitions, required fields.
- **Terminology editor**: singular/plural in en/sw with live preview of sidebar.
- **Pack manager**: installed pack/version, "Update available" diff screen (new/changed/removed items, tenant-modified flags, choose per item), export tenant setup as pack JSON.

## 7. Rules
- Deleting a field with data → soft-disable only; hard delete requires typing the field key and is audited.
- Changing a field type only allowed between compatible types (validated converter).
- `is_system` fields (e.g. `people.phone_primary`) can be relabelled but not deleted.

## 8. Acceptance
- Installing `generic`, `eye_clinic`, `general_clinic` on three tenants produces three different sidebars, person forms, list columns, dashboards (snapshot tests on Inertia props).
- Adding a custom attribute field makes it immediately available in forms, lists (filter/sort via `record_index`), templates (variable picker), workflow conditions, date triggers, imports, exports and the API.
