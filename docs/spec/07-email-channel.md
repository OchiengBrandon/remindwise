# 07 — Email System

Email is a **first-class channel** alongside SMS: same outbox, consent, quiet hours, workflows, recurring, campaigns, inbox, analytics. It also carries system mail (invites, password resets, reports, staff alerts).

## 1. Providers (drivers, configured in `channel_providers` with `channel=email`)
| driver_key | Transport | Webhooks (bounce/complaint/delivery/open/click) |
|---|---|---|
| `smtp` | Symfony SMTP (host, port, encryption, username, password, timeout, local_domain) | none (rely on own tracking + bounce mailbox optional, see §6) |
| `ses` | Amazon SES API | SNS notifications |
| `postmark` | Postmark API (server token, message stream) | Postmark webhooks |
| `mailgun` | Mailgun API (domain, secret, region) | Mailgun webhooks (signature verified) |
| `resend` | Resend API | Resend webhooks (svix signature) |
| `sendgrid` | SendGrid API | Event webhook (signed) |
| `log` / `fake` | dev/test | — |

- Mailers are built **at send time inside the job** with `Mail::build([...config from DB])` (do **not** queue a Mailable bound to an on-demand mailer — build inside `SendEmailJob::handle()` to avoid "Mailer [ondemand] is not defined").
- Platform shared provider used for system mail and tenants without their own provider (setting `email.use_platform_provider`).
- Routing rules & failover reuse module 06 (`channel=email`).

## 2. Sender identities & domains
- `email_domains`: `id, tenant_id, domain, provider_id, spf_status, dkim_status, dmarc_status, return_path_status, mx_status, verification_records json (what to add in DNS), last_checked_at, verified_at`. **DNS checker** uses `dns_get_record` to verify SPF/DKIM/DMARC records and shows copy-paste DNS instructions.
- `email_identities`: `id, tenant_id, domain_id, from_name, from_email, reply_to, branch_id null, categories_allowed json, is_default, signature_html` (e.g. `bookings@clinic.co.ke` for reminders, `news@` for marketing).

## 3. Email templates & designer
- `email_templates`: `id, tenant_id, key, name, category, language, subject, preheader, design json (blocks), html_compiled, text_compiled, layout_id, variables_used json, attachments_rules json, is_active, version`
- `email_layouts`: header/footer wrappers (logo, colours from branding settings, address, unsubscribe block, social links) — editable.
- **Block designer** (React, drag & drop): blocks `heading, text (TipTap with variable chips), button (tracked link), image, divider, spacer, columns(2/3), appointment_card ({{appointment.*}} with add-to-calendar links), record_table (render a related list, e.g. order items), qr_code, map_link, social, footer`. Each block: padding, alignment, colours, show_if (JSON-logic) for conditional content.
- **Compilation**: server-side Blade components per block → HTML → CSS inlined (`css-to-inline-styles`) → plain-text alternative generated → stored compiled; re-rendered with variables at send.
- **Preview**: desktop/mobile/dark-mode toggle, sample-record picker, "send test to me", **spam/quality lint**: missing text part, image-only, too large (>100 KB HTML), missing unsubscribe on marketing, unresolved variables, links not tracked, missing alt text.
- **Attachments**: static files, generated PDFs (invoice, prescription, statement from report/PDF templates), `.ics` for appointments. Rules per template; size limit setting.

## 4. Sending pipeline
Same Outbox as SMS (`messages` table with `channel=email`, see 08) + `email_message_details`: `message_id, from, to, cc, bcc, reply_to, subject, html_path (storage, not DB, for large bodies), text_body, provider_message_id, smtp_message_id, open_count, first_opened_at, click_count, first_clicked_at, bounce_type (hard|soft), complaint_at, unsubscribed_at, attachments json`.
Gates: tenant paused → person status → suppression (email) → consent (email × category) → frequency cap → quiet hours (setting `email.respect_quiet_hours`, default false) → render → identity allowed for category → credits (if email is billed: setting) → route.

## 5. Tracking
- **Opens**: 1×1 pixel `/e/o/{token}.gif` (setting to disable per tenant; note Apple MPP inflates opens — show "opens (approx.)").
- **Clicks**: links rewritten to `/e/c/{token}/{link_hash}` → 302 to destination; records click (ip hash, UA family).
- **Unsubscribe**: `List-Unsubscribe` + `List-Unsubscribe-Post: List-Unsubscribe=One-Click` headers (RFC 8058) for marketing category; footer link `/u/{token}` → preference centre (per-category toggles for email & SMS).
- Provider webhooks normalise to events: `delivered, deferred, bounced(hard|soft), complained, opened, clicked, unsubscribed`; hard bounce/complaint → auto-suppress (thresholds in settings).

## 6. Inbound email (optional, feature `email_inbound`)
- Postmark/Mailgun/SES inbound webhooks, or IMAP polling for SMTP setups (`email_mailboxes`: host, port, encryption, username, password, folder, poll interval) via `webklex/php-imap` (verify L13).
- Parsed into Inbox conversations (thread by `In-Reply-To`/`References` + our `Reply-To` token address `reply+{token}@domain`). Bounce mailbox parsing for SMTP-only tenants (DSN parsing).

## 7. System emails (also templates in DB, editable)
`system.user_invite, system.password_reset, system.two_factor_enabled, system.login_alert, system.report_ready, system.low_balance, system.import_completed, system.workflow_failed_alert, system.daily_digest, system.provider_down`. Laravel's built-in notifications (password reset etc.) must be overridden to render these DB templates.

## 8. Workflow & studio integration
- Workflow nodes: `send_email`, `send_email_to_group`, `wait_for_email_event` (opened/clicked/bounced with timeout), condition vars `message.last_email.opened`.
- Campaigns can be SMS, Email, or **multi-channel** ("SMS if no email", "both", "email then SMS fallback if not opened in 24h").
- Composer for email = designer in a drawer with template picker.

## 9. Screens
Email providers · Domains (DNS wizard + live check) · Identities · Templates (list, designer, versions, performance) · Layouts · Email log (with per-message timeline: queued, sent, delivered, opened, clicked, bounced) · Suppressions (shared screen with SMS, channel filter) · Preference centre (public) · Inbound mailboxes.

## 10. Acceptance
- Tenant A's SMTP creds never used for tenant B (test with two fake transports).
- One-click unsubscribe works without login and updates consent + suppression.
- Hard bounce webhook suppresses address and stops pending emails in workflows (they take the "failed" branch).
