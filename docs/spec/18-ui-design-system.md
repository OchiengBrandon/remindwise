# 18 — UI Design System & UX

## 1. Visual language
- Clean, calm, premium SaaS look: generous whitespace, 1px hairline borders, soft shadows only on overlays, radius from setting (default 12px cards / 8px inputs), Inter or Geist (setting), tabular numbers in tables/KPIs.
- **Theme tokens** (CSS variables) generated from branding settings: `--primary` + auto-generated 50–950 scale (OKLCH), accent, success/warning/danger/info, surfaces for light & dark. Contrast-checked; if a tenant picks a low-contrast primary, adjust foreground automatically.
- Dark mode first-class (system/light/dark per user).
- Motion: 150–200 ms ease-out, `prefers-reduced-motion` respected; no gratuitous animation.
- Illustrations for empty states: simple original line-art SVGs (no stock).
- Status colours always paired with text/icon (not colour alone).

## 2. App shell
- Sidebar from DB menus (collapsible to icons, pinned favourites, badges), branch & tenant switcher at top, global search (⌘K) with sections: People, Records, Actions ("New booking", "Send SMS", "Create workflow"), Settings, Help.
- Top bar: breadcrumbs, quick-create (+), notifications (in-app; realtime/poll), wallet chip (balance, colour when low), help menu, user menu.
- Mobile: bottom tab bar (menu location `mobile_tabbar`), full-screen sheets for forms.

## 3. Patterns
- Lists: sticky header, filter chips, saved views tabs, density toggle, bulk action bar slides up, row hover actions, infinite scroll or pagination (setting), skeleton loading, optimistic row updates.
- Record pages: header card (avatar/initials, name, number, tags, status pill, key facts), quick actions, tabs, right rail (next appointment, consent badges per channel, active workflows, last message), activity timeline with icons per type.
- Forms: sections, inline validation, sticky footer actions, unsaved-change guard, keyboard submit, autosave drafts for long forms.
- Phone input with flag, formatting, network badge; date pickers localised; relative time tooltips with exact time.
- Toasts (sonner) for success; dialogs only for destructive actions (type-to-confirm for bulk deletes).
- Message previews: realistic phone bubble (SMS) & email client frame.
- Charts: consistent palette from theme, accessible tooltips, empty/no-data states.

## 4. Key screens list (all must exist and be polished)
Onboarding wizard · Dashboard · Today board · Calendar · People list/record · Contacts · Groups · Any custom entity list/Kanban/record · Messaging: Quick send, Campaigns, Scheduled, Outbox, Inbox, Templates (SMS/Email designer), Suppressions, Short links, Analytics · Workflows: library, designer, runs · Recurring · Trigger points & event log · Integrations · Providers (SMS/Email), Sender IDs, Domains/Identities, Routing · Wallet & billing · Reports & builder · Settings (generic) + designers (entities, fields, forms, lists, menus, pipelines, terminology, packs) · Users, roles, branches · Audit log · Privacy centre · API tokens & webhooks · Platform area.

## 5. Onboarding wizard
Business details → Business type (cards with preview of terminology/menu) → Branding (logo upload, colour picker with live preview) → Branches → SMS provider (preset picker: Onfon / Africa's Talking / Other → credentials → test → sender ID) → Email (platform provider or own SMTP/API → domain DNS wizard) → Import customers (or skip) → Review automations (seeded workflows & recurring schedules with toggles + edit links) → Go live checklist. Resumable; progress in `tenants.onboarding_state`.

## 6. i18n & a11y
- UI chrome strings in `lang/*.json` (en, sw); domain labels from DB.
- WCAG 2.2 AA: focus visible, keyboard everything, aria on custom widgets (canvas outline mode), 44px touch targets on mobile.

## 7. Performance budgets
- First load JS < 250 KB gzip for shell (code-split designer, charts, email designer).
- Inertia partial reloads & deferred props for heavy panels; prefetch on hover for nav links.
- Lists respond < 300 ms server time at 100k rows (indexes, `record_index`).
