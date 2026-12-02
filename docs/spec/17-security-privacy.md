# 17 — Security, Privacy, Compliance

## 1. Kenya Data Protection Act, 2019 posture
- Tenant = **data controller**; platform operator = **data processor**. Configurable DPA text, privacy notice and consent wording (settings, en/sw).
- **Lawful basis & consent**: per person × channel × category (04). Transactional/reminder default per tenant setting; marketing requires explicit consent with evidence.
- **Sensitive data**: health data flagged `is_clinical`; excluded from messages by default; access to clinical fields requires `clinical.view` and every read is logged (`clinical_access_log`: user, person, fields, at, ip).
- **Data subject rights** (Privacy centre screen, `privacy.manage`): export a person's full data package (JSON + PDFs + messages CSV, ZIP, signed URL expiring); rectification via normal edit with audit; **erasure/anonymisation** (replace PII with tokens, delete files, keep aggregate stats & ledger, cancel runs, suppress addresses by hash so they are not re-imported); restriction (freeze messaging).
- **Retention** jobs per settings (messages, webhook logs, domain events, audit, files of deleted records).
- **Breach support**: audit export by date range; admin alert on anomalous exports (> N records).

## 2. Application security
- Encrypted casts for PII; blind indexes (HMAC with a key derived from APP_KEY + per-tenant salt) for lookup.
- Secrets in DB encrypted; never serialised to frontend/API/logs (`#[SensitiveParameter]`, log processors masking keys like `password, secret, token, api_key, access_key`).
- Policies for every model; FormRequests for every write; mass-assignment guarded.
- CSRF on web; webhooks exempt but authenticated by secret path/signature.
- Headers: CSP (nonce-based for Vite), HSTS (setting), X-Frame-Options DENY (except embeddable booking widget domain allowlist), Referrer-Policy, Permissions-Policy.
- Rate limits: login, 2FA, password reset, API, public booking, OTP, inbound hooks.
- Upload validation (mime sniffing, size, image re-encoding), private storage for documents with signed URLs.
- SSRF protection for `http_request`/Generic HTTP/webhooks: block private IP ranges unless platform setting allows; DNS-rebinding safe resolver.
- Template rendering sandboxed (custom renderer, no code execution).
- Dependency audit in CI (`composer audit`, `npm audit --omit=dev`).
- Backups: documented (DB dump + storage) with encryption; restore drill in RUNBOOK.

## 3. Acceptance
- Security test suite: tenant isolation for every model, SSRF blocklist, secret masking in logs, clinical access logging, export/erase completeness.
