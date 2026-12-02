# 13 — Integrations Hub

A generic integration runtime: **integration types are code connectors; connections, mappings, schedules and enablement are DB data**. Every integration exposes **triggers** (events into Remindwise), **actions** (callable from workflows/quick actions) and optional **sync jobs**.

## 1. Tables
- `integration_definitions` (registered by code, synced to DB): `key, name, category (payments, calendar, messaging, data_import, webhooks, productivity, accounting, clinical), description, icon, auth_type (none|api_key|basic|oauth2|custom), config_schema json, credentials_schema json, triggers json (event keys + payload schemas), actions json (action keys + input/output schemas), sync_jobs json, docs_url, is_beta`
- `integration_connections`: `id, tenant_id, definition_key, name, status (connected|error|disconnected|pending_auth), credentials (encrypted), config json, oauth_tokens (encrypted: access, refresh, expires_at, scopes), last_success_at, last_error, last_error_at, created_by`
- `integration_mappings`: `connection_id, direction (in|out), source_path, target (entity.field | event payload path), transform json (date format, value map, default), is_key`
- `integration_sync_runs`: `connection_id, job_key, started_at, finished_at, status, stats json, error, cursor json`
- `integration_logs`: request/response logs (secrets masked), retention setting.
- `webhook_endpoints_in`: `id, tenant_id, key, name, secret (encrypted), signature_mode (none|hmac_sha256_header|basic|token_query), header_name, event_key (custom or built-in), subject_lookup json (e.g. match person by phone path `$.patient.phone` else create), payload_mapping json, response_template, is_active` → URL `/hooks/{tenant_slug}/{key}`.
- `webhook_endpoints_out` & `webhook_deliveries` — see 16.

## 2. Built-in connectors (v1 — implement fully)
### 2.1 M-Pesa (Safaricom Daraja)
- Credentials: consumer key/secret, shortcode, passkey, environment (sandbox/live), initiator (optional), callback secret.
- **Actions**: `stk_push(phone, amount, account_ref, description)` (e.g. collect spectacle balance or top up credits), `transaction_status`.
- **Triggers**: `payment.received` (STK callback result 0; C2B confirmation), `payment.failed`.
- **C2B**: register URLs action (validation & confirmation); confirmation → `payment.received` with `{amount, phone, account_ref (BillRefNumber), trans_id, name}`; **match rule** (mapping): account_ref → record number (e.g. order number) or person number → update field `amount_paid` and emit event (workflow sends receipt SMS).
- Idempotency on `CheckoutRequestID` / `TransID`. Paybill/till numbers exposed as template vars `{{integration.mpesa.paybill}}`.

### 2.2 Google Calendar (OAuth2)
- Per-user or per-resource calendar link. Two-way sync of appointments (create/update/cancel ⇄ events) with `extendedProperties.private.remindwise_id`; push notifications (watch channels) on vps, polling on shared; conflict policy setting. Actions: `create_event`, `delete_event`.
### 2.3 Microsoft 365 / Outlook Calendar (OAuth2, Graph) — same contract as 2.2.
### 2.4 Inbound webhooks (generic) — any external system (EMR, POS, website form, Zapier/Make) posts JSON → mapped to custom/built-in event, creating/updating person/records via mapping. Test console with sample payload → mapping preview.
### 2.5 Outbound webhooks — see 16.
### 2.6 Scheduled file import (SFTP/FTP/HTTPS URL/Google Sheets CSV export URL)
- Connection: host, port, user, password/key, path pattern; schedule RRULE; uses saved Import template (04) for mapping; archives processed files; emits `record.imported` (optional triggers) — for clinics whose EMR can only export CSV nightly.
### 2.7 Google Sheets (OAuth2)
- Actions: `append_row` (e.g. log feedback scores), sync job: import a sheet range as people/appointments using mapping.
### 2.8 Slack / Microsoft Teams / Telegram (staff alerts)
- Incoming-webhook/bot token based; action `post_message`; usable by `send_staff_notification` as extra channel.
### 2.9 HTTP connection (generic REST)
- Base URL, auth (API key/bearer/basic/OAuth2 client credentials), default headers; used by `http_request` node by reference so secrets never live in workflow JSON; response mapping.
### 2.10 Zapier / Make / n8n
- No custom app needed in v1: documented use of REST API tokens + outbound webhooks + inbound endpoints (`docs/API.md` recipes).
### 2.11 FHIR R4 (clinical systems; feature flag, beta)
- Inbound: accept `Patient` and `Appointment` resources (JSON) at `/api/v1/fhir/{resource}` → mapped to people/appointments. Outbound: `GET /api/v1/fhir/Patient/{id}` minimal. Keep mapping DB-editable.

Future (documented in `docs/DECISIONS.md`, not v1): WhatsApp Business Cloud API as a third channel driver (channel abstraction already supports it), SMPP driver, QuickBooks/Xero.

## 3. Runtime
- `IntegrationConnector` interface: `test(connection)`, `actions()`, `execute(action, input, connection)`, `handleWebhook(request, connection)`, `sync(jobKey, connection, cursor)`, `refreshAuth(connection)`.
- OAuth2 flow generic controller `/integrations/oauth/{definition}/callback` with state + PKCE; token refresh job before expiry.
- All outbound calls through `IntegrationHttp` (timeouts, retries with backoff, circuit breaker, logging with masking, per-connection rate limit).
- Health: failures → connection `error`, staff notification (`integration.sync_failed` event).

## 4. UI
- **Integrations** catalogue (cards by category, connected badge, search) → connect wizard (credentials form from schema / OAuth button → test → configure → mappings → enable triggers).
- Connection detail: status, logs, sync history, mappings editor (source path picker from sample payload ↔ target field picker), actions tester (form from input schema → run → output), disconnect.
- **Inbound webhooks** manager: create endpoint, copy URL & secret, sample payload capture ("listen for next request"), mapping, event binding, logs, replay request.

## 5. Acceptance
- M-Pesa sandbox flows tested with recorded payloads: STK success/fail callbacks, C2B confirmation matching an order number → field updated → workflow receipt SMS.
- Inbound webhook with HMAC verification → custom event → workflow run.
- Credentials never appear in logs/UI/API responses.
