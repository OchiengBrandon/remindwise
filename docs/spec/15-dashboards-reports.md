# 15 — Dashboards & Reports

## 1. Dashboards (data-driven)
- `dashboards`: `id, tenant_id, key, name json, layout json (grid items {widget_id, x, y, w, h}), visibility (roles|users|all), is_default_for_roles json, owner_user_id`
- `dashboard_widgets`: `id, tenant_id, type, title json, config json, refresh_seconds`
- Widget types: `kpi` (value + delta vs previous period + sparkline), `line`, `bar`, `stacked_bar`, `donut`, `funnel` (workflow nodes or pipeline stages), `table` (list view), `kanban_summary`, `calendar_today`, `list_due` (date field within range), `credit_balance`, `provider_health`, `delivery_rate`, `inbox_unread`, `tasks_mine`, `recent_activity`, `text/markdown`, `quick_actions`.
- `config.query` = **safe query definition**: `{source: entity|messages|workflow_runs|appointments|wallet_ledger|events, filters (JSON-logic), date_field, date_range (relative: today, last_7d, this_month…), group_by (field|date:day|week|month), metric (count|sum|avg|min|max of field), compare_previous: bool, limit}` → `QueryDefinitionCompiler` (whitelisted fields from metadata; no raw SQL).
- UI: drag/resize grid (react-grid-layout), add widget wizard with live preview, per-user personal dashboards, role defaults from pack, full-screen TV mode for reception.

## 2. Reports
- `report_definitions`: `id, tenant_id, key, name, category, query json (same compiler, with columns & groupings), chart json, filters_exposed json (user-adjustable at run time), permissions, is_system`
- `report_runs`: cached results & exports (`csv|xlsx|pdf`), requested_by, status, file path, expires_at.
- Scheduled report emails via Recurring (`kind=report`).
- Seeded (generic): messages by status/day, delivery by provider/network, cost by month/category, campaign results, workflow performance funnel, reply & opt-out rates, appointment confirmation/no-show rates, recall conversion (recall sent → booked within N days, attribution window setting), inactivity list, wallet statement, top templates, email engagement.
- Report builder UI for admins (pick source → columns → filters → group/aggregate → chart) with save & share.

## 3. Performance
Aggregations over messages/runs use rollup tables (`message_stats_daily`, `workflow_stats_daily`, `appointment_stats_daily`) maintained every 15 min; widgets read rollups when grouping by day.

## 4. Acceptance
- Query compiler rejects non-whitelisted fields and cross-tenant access (tests).
- Dashboard of 12 widgets loads < 1.5 s on 1M messages (rollups).
