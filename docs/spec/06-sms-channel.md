# 06 — Channel Core + SMS Providers

## 1. Channel abstraction (shared with Email, future WhatsApp)
```php
interface Channel { public function key(): string; /* sms|email */ }
interface ChannelDriver {
  public function key(): string;
  public function channel(): string;
  public function capabilities(): Capabilities;          // see below
  public function send(OutboundBatch $batch): SendResult; // N messages, personalised
  public function testConnection(): ConnectionTest;
}
// Optional interfaces:
interface ReportsBalance { public function balance(): Balance; }
interface ReceivesDeliveryReports { public function parseDeliveryReports(Request $r): array; }
interface PullsDeliveryReports { public function pullDeliveryReports(array $ids): array; }
interface ReceivesInbound { public function parseInbound(Request $r): array; }
interface ManagesRemoteTemplates { list/create/update/delete }
interface ManagesRemoteGroups { list/create/update/delete }
interface SupportsRemoteScheduling {}
```
`Capabilities` flags: `bulk_same_text, bulk_personalised, unicode, flash, remote_scheduling, balance, dlr_push, dlr_pull, inbound, remote_templates, remote_groups, sender_ids_remote, max_batch, max_rps`.

All drivers are registered in a `DriverRegistry`; **which drivers exist is code, which are used/configured is DB**.

## 2. Tables
- `channel_providers`: `id, tenant_id null (null = platform shared), channel (sms|email), driver_key, name, credentials (encrypted json), config json, is_active, is_default, priority, health_status (healthy|degraded|down), health_checked_at, circuit_state json, last_balance json, last_balance_at, price_overrides json, created_by`
- `provider_presets` (platform data): `driver_key, name, description, config_template json, credentials_schema json, docs_url, is_verified` — e.g. Onfon, Africa's Talking, plus Generic-HTTP presets for other aggregators.
- `sender_ids`: `id, tenant_id, provider_id, value (≤11 alnum or numeric shortcode), type (alphanumeric|shortcode|longcode), status (pending|approved|rejected|suspended), categories_allowed json, branch_id null, is_default, notes`
- `routing_rules`: `id, tenant_id, channel, priority, name, conditions json (JSON-logic over message: category, network, country, branch_id, source_type, workflow_id, segment_count, recipient tag), provider_id, sender_id_id null, fallback_provider_id null, is_active`
- `network_prefixes`: `country, network_key, network_name, prefix, is_active` (seed KE: Safaricom, Airtel, Telkom ranges — editable as ranges change)
- `provider_status_maps`: `driver_key, provider_id null (override), raw_status, raw_error_code null, normalised_status, is_retryable, is_permanent_failure, description json`
- `provider_balance_snapshots`: `provider_id, amount_minor, currency, raw json, taken_at`
- `webhook_logs`: `id, tenant_id null, provider_id null, kind (dlr|inbound|integration|payment), method, path, query json, headers json (filtered), body text, ip, received_at, processed_at, result, error` (pruned by retention)

## 3. SMS specifics
- **Phone normalisation**: libphonenumber, default region from settings; store E.164; each driver formats outbound (`format: e164|e164_no_plus|national`) per driver config.
- **SegmentCalculator**: GSM-7 basic + extension table (extension chars count 2); single 160 / concatenated 153; UCS-2 70 / 67. Returns encoding, parts, offending chars. Unit-tested at all boundaries. Limits themselves come from a `channel_limits` data row so they're not literals.
- **GSM fixer**: map smart quotes, en/em dashes, ellipsis, NBSP etc. to GSM equivalents (mapping table in DB).
- **Sender selection** via routing rules → default sender for branch → tenant default.
- **Rate limiting** per provider (`config.max_rps`) using Laravel RateLimiter; batches sized by `config.batch_size` ≤ `capabilities.max_batch`.
- **Circuit breaker** per provider: open after `config.circuit.failures` within `config.circuit.window`; half-open probe after `config.circuit.cooldown`.
- **Failover**: on transport errors/5xx/auth failures → retry per settings, then fallback provider in rule.

## 4. Onfon Media driver (`onfon`) — implement all REST features
Config (preset, editable): `base_url=https://api.onfonmedia.co.ke/v1/sms`, `paths` map (so doc inconsistencies are fixable in DB):
```json
{"send":"/SendBulkSMS","balance":"/Balance","groups":"/Group","group_item":"/Group?id={id}",
 "templates":"/Template","template_item":"/Template?id={id}"}
```
Credentials: `access_key` (header `AccessKey`), `api_key` (`ApiKey`), `client_id` (`ClientId`). Headers: `Content-Type: application/json`.

| Feature | Implementation |
|---|---|
| Send | `POST send` JSON `{SenderId, IsUnicode, IsFlash, ScheduleDateTime?, MessageParameters:[{Number, Text}], ApiKey, ClientId}`; Number formatted `2547XXXXXXXX`. Response `ErrorCode` (0 = success), `ErrorDescription`, `Data[]: {MobileNumber, MessageId}` → map each recipient's `MessageId`. Non-zero → status map. Personalised batches native (different Text per number). |
| Balance | `GET balance?ApiKey&ClientId` → `Data[0].Credits` string like `"KSh7578560.8000"` → tolerant parse (strip non-numeric prefix, keep decimals) → minor units. |
| Templates (remote) | list/create/update/delete. List fields: `TemplateId, CompanyId, TemplateName, MessageTemplate, IsApproved, IsActive, CreatededDate` *(sic)*, `ApprovedDate`. UI: sync, push local template, pull remote into local library, show approval status. |
| Groups (remote) | list (`GroupId, GroupName, ContactCount`), create `{GroupName}`, rename (PUT with id), delete (DELETE with id). UI: mirror a local group to Onfon. |
| DLR push | Onfon sends **GET** with `doneDate, submitDate, errorCode, shortMessage, status, messageId, mobile`. Times out after ~10 s and **does not retry** if we're down → endpoint stores to `webhook_logs`, dispatches job to `critical` queue, returns 200 immediately. Enable "HTTP Web push DLR" in Onfon portal with URL `https://{app}/webhooks/sms/onfon/dlr/{provider_ulid}/{path_secret}`. |
| Remote scheduling | `ScheduleDateTime` (`yyyy-MM-dd HH:mm`) supported but **off by default**; Remindwise schedules internally. Allowed only for campaigns with `use_remote_scheduling=true`; such messages marked non-cancellable. |
| Unicode / Flash | `IsUnicode` from SegmentCalculator; `IsFlash` only if setting allows + per-message toggle. |
| Test connection | Balance call; shows credits and latency. |
| SMPP | Onfon also offers SMPP v3.4 via VPN — documented in `docs/PROVIDERS.md` as a future driver; not in v1. |
| Inbound | Not in Onfon REST docs → capability `inbound=false`. Two-way flows need another inbound-capable route (see §5) or Onfon two-way arrangement configured as Generic HTTP inbound mapping. |

**Onfon admin tabs**: Overview (balance, spend & delivery 30d, health, circuit state) · Sender IDs · Remote Templates · Remote Groups · DLR log · Status mapping · Test send · Settings.

**Honest assessment to keep in `PROVIDERS.md`**: Onfon's REST API is fine for one-way bulk/personalised SMS and balance, but docs are inconsistent (path segments, HTTP verbs), DLR status values aren't documented (hence the editable status map and raw logging), DLR push has no auth and no retry (hence secret path + `unknown_after` sweeper), and there's no documented inbound API. Therefore: ship a second driver (Africa's Talking) for inbound/two-way and failover.

## 5. Africa's Talking driver (`africastalking`)
- Send `POST {host}/version1/messaging` (live `api.africastalking.com`, sandbox `api.sandbox.africastalking.com`), headers `apiKey`, `Accept: application/json`, form: `username, to (comma list), message, from, enqueue=1`. Personalised batches: group recipients by identical rendered text, one call per group.
- Response `SMSMessageData.Recipients[]: number, status, statusCode, messageId, cost`.
- DLR callback (POST form): `id, status, phoneNumber, networkCode, failureReason, retryCount`.
- Inbound callback (POST form): `from, to, text, date, id, linkId`.
- Balance: `GET /version1/user?username=`.
- **Verify field names against current AT docs before finalising**; keep raw payloads.

## 6. Generic HTTP driver (`generic_http`) — any other aggregator via DB config
Config schema (form-driven, with JSON preview):
- `auth`: `none|header|query|basic|bearer` + fields (secrets in credentials)
- `send`: `method, url, body_format (json|form|query), batching (single|same_text_many|personalised_array), max_batch, body_template` (Twig-like safe placeholders `{{to}} {{to_list}} {{text}} {{sender}} {{unicode}} {{flash}} {{batch_json}} {{ref}}`), `phone_format`
- `response`: `success_path` + `success_values`, `message_id_path` (per recipient with array path), `error_code_path`, `error_message_path`
- `dlr`: `method`, field paths for `message_id, status, error_code, delivered_at, phone`, `ack_body`
- `inbound`: field paths for `from, to, text, received_at, external_id`, `ack_body`
- `balance`: optional request + `amount_path`, `currency`
- **Test console**: render request (secrets masked), send to sandbox number, show raw response and parsed result.

## 7. Log & Fake drivers
`log` → "Dev Outbox" phone-mockup screen (local default). `fake` → tests with `Sms::assertSent(fn…)`.

## 8. Screens
Providers list (channel filter) · Add provider (choose preset → credentials → test → save) · Provider detail (tabs per capability) · Sender IDs · Routing rules (ordered list, condition builder, simulate: "which provider would send to 0722… for a reminder?") · Network prefixes · Status maps · Webhook logs.

## 9. Acceptance
- Each driver: HTTP fakes using documented payloads; DLR idempotency (same DLR twice = one status change); status map edits take effect without deploy.
- Failover test: primary 500s → message sent via fallback, both attempts logged.
