# 02 — Settings & Feature Flags

## 1. Purpose
Single source for every configurable value. Hierarchical: **user → branch → tenant → platform → definition default**.

## 2. Tables

### `setting_definitions` (platform catalogue; seeded; editable by platform owner)
| col | type | notes |
|---|---|---|
| id | ulid | |
| key | string unique | dot path e.g. `messaging.quiet_hours.start` |
| group | string | `general, branding, localisation, messaging, sms, email, workflows, recurring, scheduling, records, privacy, security, billing, notifications, integrations, features, api` |
| section | string null | sub-heading within group |
| label | json | `{en, sw}` |
| description | json | |
| type | string | `string, text, int, decimal, bool, enum, multi_enum, time, time_range, weekdays, duration (ISO8601), date, json, color, file, image, secret, phone, email, url, timezone, currency, locale, rrule, cron, keyword_list, entity_ref, template_ref, provider_ref, role_ref` |
| options | json | enum options, min/max, step, regex, entity for `entity_ref` |
| default_value | json | |
| scopes_allowed | json | e.g. `["platform","tenant","branch"]` |
| is_secret | bool | encrypted, masked, never sent to client |
| is_public | bool | can be exposed to frontend shared props |
| requires_permission | string | default `settings.manage` |
| requires_feature | string null | hidden unless feature on |
| validation | json | extra rules |
| ui_hint | json | `{component, placeholder, help_url, unit, rows}` |
| sort_order | int | |
| is_active | bool | |

### `setting_values`
`id, definition_key, scope_type (platform|tenant|branch|user), scope_id (ulid|null for platform), value json (encrypted string when secret), updated_by, updated_at` — unique `(definition_key, scope_type, scope_id)`.

### `setting_value_history`
Append-only: `definition_key, scope_type, scope_id, old_value (masked if secret), new_value (masked), changed_by, changed_at, reason`.

## 3. Service API
```php
Settings::for($tenant, $branch = null, $user = null)->get('messaging.quiet_hours.start'); // resolved typed value
Settings::get('sms.max_segments')->int();
Settings::set('branding.primary_color', '#0EA5E9', scope: Scope::tenant($tenant));
Settings::reset('...', scope); Settings::explain('...') // returns chain showing where value came from
```
- Typed casters per `type` (`Duration` → `CarbonInterval`, `time` → `LocalTime` value object, `rrule` → `RRule`, `weekdays` → `WeekdaySet`, `keyword_list` → normalised uppercase array, etc.).
- Cache: vps → Redis tags per scope; shared → versioned keys (`settings:v{n}:{scope}`) where `n` is bumped on write.
- Validation on set uses definition `type/options/validation`.

## 4. Feature flags
- Pennant custom driver `SettingsFeatureDriver`: `Feature::active('workflows')` → `Settings::get('features.workflows')` at tenant scope, AND plan limit allows it.
- Middleware `feature:workflows` on routes; menus/widgets hide when off.

## 5. Settings UI (`/settings`)
- Generated entirely from definitions. Left: groups + sections; top: global search over labels/descriptions/keys.
- Each row: control by type, help text, **source badge** ("Default", "Platform", "Tenant", "Branch: Westlands", "You"), **Override here** / **Reset to inherited**, history drawer.
- Scope switcher at top (Tenant / Branch ▼ / Personal) shows only settings allowing that scope.
- Secrets: masked, "Replace" button, "Test" button when `ui_hint.test_action` present (e.g. test SMTP).
- Dirty-state bar with Save / Discard; save is atomic per page.
- Import/export settings JSON (secrets excluded) — used for cloning clinic setups.

## 6. Seeded definitions (minimum; modules add their own in their seeders)
- **platform** (platform scope only): `platform.product_name=Remindwise, platform.product_logo, platform.product_favicon, platform.support_email, platform.support_phone, platform.root_domain, platform.legal_footer, platform.default_business_type=generic, tenancy.resolution_mode`
- **general**: `business_name, legal_name, logo, favicon, support_phone, support_email, website, address, kra_pin`
- **localisation**: `timezone=Africa/Nairobi, locale=en, secondary_locale=sw, country=KE, currency=KES, date_format=d M Y, time_format=H:i, first_day_of_week=1, number_format`
- **branding**: `primary_color, accent_color, radius, font_family, density, dark_mode_default, login_background`
- **records**: `patient_number_format={PREFIX}-{YYYY}-{SEQ:5}, patient_number_prefix, duplicate_check_fields, merge_requires_permission`
- **messaging** (channel-agnostic): `quiet_hours.enabled/window/days/behaviour`, `frequency_cap.daily/weekly_marketing`, `opt_out.keywords`, `opt_in.keywords`, `confirm.keywords (YES,Y,NDIO,CONFIRM)`, `decline.keywords (NO,N,HAPANA)`, `reschedule.keywords (R,RESCHEDULE,BADILISHA)`, `retry.max_attempts=3`, `retry.backoff=[60,300,1800]`, `paused`
- **sms**: `default_sender_id, max_segments=3, allow_unicode=true, gsm_fix_on_save=true, flash_allowed=false, dlr_unknown_after=PT72H, link_shortener.enabled, link_shortener.domain, marketing_footer`
- **email**: see 07
- **workflows**: `max_steps_per_run=200, date_scan_interval=5, date_scan_lookback=PT6H, default_reentry=once_per_context, simulator_real_send_allowed_roles`
- **recurring**: `skip_public_holidays=true, holiday_calendar=KE, max_occurrences_preview=20`
- **scheduling**: `slot_minutes=15, working_hours (weekdays json), no_show_grace=PT30M, allow_overbooking=false`
- **privacy**: `clinical_fields_in_messages=false, retention.messages_days=730, retention.webhook_logs_days=30, retention.audit_days=2555, consent.marketing_required=true, dpa_notice_text`
- **security**: password policy, `require_2fa_roles`, `session_lifetime`, `ip_allowlist`
- **billing**: `low_balance_threshold, block_when_insufficient, refund_on_reject`
- **notifications**: `staff_channels (in_app,email,sms), digest_time`
- **api**: `rate_limit_per_minute=120, token_default_ttl_days=365`
- **features**: `workflows, recurring, campaigns, inbox, email, link_tracking, surveys, integrations, api, mpesa_topup, custom_entities, google_calendar`

## 7. Acceptance
- Precedence test across all 5 levels; `scopes_allowed` enforced.
- Secret never appears in Inertia props, API, logs, history (masked).
- Changing a setting reflects immediately in a running app (cache bust) in both runtime modes.
