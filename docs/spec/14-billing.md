# 14 — Credits, Wallet & Billing

## 1. Model
- Tenants pay for usage via a **credit wallet** (currency per tenant, default KES). SMS (per segment) and optionally email (per message) consume credits at prices from DB.
- Plans (01) include monthly allowances; overage from wallet.

## 2. Tables
- `wallets`: `tenant_id, currency, balance_minor, reserved_minor, low_threshold_minor, updated_at`
- `wallet_ledger` (append-only, double-entry style): `id, tenant_id, type (topup|allowance|reserve|release|consume|refund|adjustment|expiry), amount_minor (signed), balance_after_minor, reserved_after_minor, reference_type/id (message, campaign, payment, admin), description, created_by, created_at`
- `price_lists`: `id, scope (platform|tenant), tenant_id null, channel, provider_id null, network_key null, category null, unit (segment|message), price_minor, currency, valid_from, valid_to` — most specific match wins.
- `payments`: `id, tenant_id, method (mpesa_stk|mpesa_c2b|bank|card|manual), amount_minor, currency, status, external_ref, payer_phone, raw json, confirmed_at, recorded_by`
- `invoices` & `invoice_lines`: monthly statements (allowance, usage by channel/category, top-ups), numbering format from settings, PDF.

## 3. Flows
- **Reserve** at queue time (segments × price), **consume** on submit, **release** on skip/cancel/expire, **refund** on provider rejection (setting). Atomic with row lock on wallet.
- **Insufficient credit**: per setting — block (message skipped `insufficient_credit`) or allow negative to limit (`billing.overdraft_limit`).
- **Low balance**: event `credits.low` → staff notification + banner; `credits.depleted`.
- **Top-up**: M-Pesa STK from wallet screen (uses platform's M-Pesa connection), C2B paybill with account = tenant code, manual entry by platform billing user (with receipt upload). Receipt SMS/email via system templates.
- **Platform view**: provider cost vs tenant price → margin report; platform provider balance alerts (Onfon balance from 06).

## 4. UI
Wallet (balance, reserved, burn rate, projected days left, top-up button), Ledger (filters, export), Usage (by channel/category/workflow/campaign/branch), Invoices (PDF), Price list (platform admin), Plan & limits.

## 5. Acceptance
- Concurrency test: 50 parallel reservations never overdraw.
- Ledger always reconciles: `sum(ledger) == balance` (nightly check command alerts on mismatch).
