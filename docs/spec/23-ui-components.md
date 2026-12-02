# 23 — UI Component Library (detailed)

All components live in `resources/js/components/`, are written in TypeScript (strict), styled with Tailwind v4 tokens (spec 18), built on shadcn/ui + Radix primitives, and documented in a **component gallery page** (`/dev/components`, local + staging only) showing every variant, state and dark mode. Each component ships with: typed props, keyboard support, aria attributes, loading/disabled/error variants, dark mode, RTL-safe spacing (logical properties), and a Vitest test for logic-bearing behaviour.

**Speed rules:** no component library beyond shadcn/Radix; lazy-load heavy components (`React.lazy`) — Workflow canvas, Email designer, Charts, Calendar, RichText, Map; memoise list rows; virtualise any list > 100 rows; debounce search inputs 250 ms; use Inertia partial reloads (`only: [...]`), deferred props and prefetch on hover; images lazy with width/height; avoid layout shift (skeletons match final layout).

---

## 1. Foundations (`ui/`)
| Component | Details |
|---|---|
| `Button` | variants `primary, secondary, outline, ghost, destructive, link`; sizes `xs, sm, md, lg, icon`; `loading` (spinner + disabled + keeps width), `leftIcon/rightIcon`, `kbd` hint (e.g. ⌘S), tooltip when disabled explaining why |
| `IconButton` | required `label` (aria + tooltip) |
| `ButtonGroup`, `SplitButton` | primary action + dropdown of secondary actions |
| `Input`, `Textarea` | prefix/suffix slots, clear button, char counter, error text, help text, autosize textarea |
| `NumberInput` | step buttons, min/max, decimals, unit suffix, locale formatting, scrub-to-change on label drag |
| `MoneyInput` | minor-unit value, currency from settings, thousand separators |
| `PhoneInput` | country select (flag, dial code; default from settings), as-you-type formatting (libphonenumber-js), validity tick, **network badge** (Safaricom/Airtel/Telkom from `network_prefixes` shared prop), paste-normalise |
| `EmailInput` | validation, domain typo suggestion ("gmial.com → gmail.com") |
| `Select` | single, searchable when > 8 options, coloured option dots, icons, clearable, async options |
| `Combobox` / `AsyncCombobox` | server search (debounced), keyboard nav, "Create new …" action, recent selections, avatars |
| `MultiSelect` / `TagInput` | chips with colours, create on Enter, max count, paste comma-separated |
| `Checkbox`, `Switch`, `RadioGroup`, `SegmentedControl` | labelled, description text, indeterminate checkbox |
| `DatePicker`, `DateRangePicker` | presets (Today, Next 7 days, This month…), relative input ("+2d", "next mon"), tenant tz, min/max, disabled holidays from shared prop |
| `TimePicker`, `TimeRangePicker` | 12/24h by setting, step from settings, keyboard typing |
| `DateTimePicker` | combined, shows timezone abbreviation |
| `DurationInput` | "2 days 3 hours" ↔ ISO 8601, unit dropdown, humanised preview |
| `ColorPicker` | palette from theme + hex/OKLCH input, contrast warning |
| `FileDropzone` | drag/drop, multiple, type/size validation, progress per file, retry, image preview, paste-from-clipboard |
| `Avatar`, `AvatarGroup` | image or initials with deterministic colour |
| `Badge`, `StatusPill` | colour from data (stage/status colours) + icon + text |
| `Tooltip`, `Popover`, `HoverCard` | person hover card shows phone, next appointment, consent |
| `Dialog`, `Sheet` (side panel), `Drawer` (mobile bottom) | focus trap, ESC, sizes, sticky footer, `ConfirmDialog` with type-to-confirm for destructive bulk |
| `DropdownMenu`, `ContextMenu` | icons, shortcuts, submenus, danger items |
| `Tabs` | URL-synced (`?tab=`), overflow scroll, badges |
| `Accordion`, `Collapsible` | |
| `Card`, `StatCard` | StatCard: value, label, delta (↑ green/↓ red with semantic per metric), sparkline, loading skeleton |
| `Skeleton` set | text lines, avatar, table rows, card, chart — matching final layouts |
| `EmptyState` | original SVG illustration, title, description, primary CTA, secondary link |
| `ErrorState` | message, retry button, "copy error id" |
| `Toast` (sonner) | success/error/info/promise toasts, undo action support |
| `Kbd`, `Separator`, `ScrollArea`, `AspectRatio`, `Progress`, `Spinner` | |
| `Banner` | page-level info/warning (e.g. low credit, impersonation, messaging paused) |
| `CopyButton` | copies with check animation |
| `RelativeTime` | "in 2 days" with exact time tooltip, auto-refreshes |
| `Money`, `PhoneText`, `MaskedText` | formatting helpers; MaskedText for secrets/PII with reveal (permission + audit) |

## 2. Layout & navigation (`layout/`)
- `AppShell` — sidebar + topbar + content; remembers collapsed state; mobile tab bar.
- `Sidebar` — DB menu tree, icons, badges (live counts), favourites pinning (drag), collapse to icons with tooltips, keyboard (`g` then letter go-to shortcuts registered from menu keys).
- `Topbar` — breadcrumbs, `QuickCreate` menu, `NotificationsBell` (list, mark read, realtime/poll), `WalletChip`, `TenantBranchSwitcher`, `UserMenu` (theme, language, profile, logout).
- `CommandPalette` (cmdk) — global search across people/records/actions/settings/help; recent items; typed prefixes (`>` actions, `@` people, `#` records); runs actions directly (e.g. "Send SMS to Jane").
- `PageHeader` — title (terminology), description, primary/secondary actions, tabs slot, back link.
- `SplitView` — list on left, detail on right (Inbox, Outbox, Runs) with resizable panes.
- `ResponsiveDialogOrSheet` — Dialog on desktop, Drawer on mobile.

## 3. Data display (`data/`)
- `DataTable` (TanStack): server-side pagination/sort/filter; column chooser (drag reorder, pin left/right, resize, save to view); density; row selection (shift-range, select all matching query); sticky header & first column; virtualised rows; expandable rows; inline edit cells by field type with optimistic save & revert on error; row actions menu; keyboard nav (`j/k`, `x` select, `Enter` open, `e` edit); empty/loading/error states; export current view (CSV/XLSX async job with toast link).
- `FilterBar` — chip-based filters from field defs (per type operators), "Add filter" combobox, AND/OR groups (advanced mode), quick search, saved views tabs (create/rename/share/default), clear all, URL-synced state.
- `BulkActionBar` — slides up on selection: count, quick actions from metadata (send SMS/email, tag, group, stage, enrol workflow, export, delete) with confirm & progress.
- `KanbanBoard` — columns from pipeline stages (colour, WIP count, SLA indicator), virtualised cards, drag (dnd-kit) with optimistic move + required-fields modal, card template from metadata (title, subtitle, badges, avatar, due), column collapse, swimlanes (group by field), quick add per column.
- `Timeline` — grouped by day, icons per event type (message in/out with status, email open/click, appointment, stage change, note, task, workflow step, payment), filters by type, infinite scroll.
- `DescriptionList` — key/value grid from field defs (view mode).
- `RecordHeader` — avatar, title/subtitle templates, number, tags, status pill, quick actions, more menu.
- `ActivityFeed`, `AuditDiff` (old → new, JSON diff collapsible).
- `Calendar` (lazy) — day/week/month/resource/agenda views, drag move/resize with conflict feedback, now-line, colour legend, click-to-create, print view; built on a lightweight lib or custom (decide & log), performant at 500 events/week.
- `Charts` (lazy, Recharts wrappers): `LineChart, BarChart, StackedBar, AreaChart, Donut, Funnel, Sparkline, Heatmap (hour × weekday delivery)` with theme colours, accessible tooltips, legends, empty state, export PNG/CSV.
- `StatGrid`, `DashboardGrid` (react-grid-layout, drag/resize, edit mode toggle, widget picker).

## 4. Forms (`forms/` & `dynamic/`)
- `Form` primitives (react-hook-form + zod): `FormField, FormLabel (required star, help tooltip), FormMessage, FormSection (title, description, collapsible), FormGrid (12-col responsive), StickyFormFooter (Save, Save & new, Cancel; shows dirty state)`, unsaved-changes guard on navigation.
- `DynamicForm`, `FieldRenderer` (per type: `display | edit | filter` modes), `CompositeField` (e.g. OD/OS Rx grid), `RelationField` (AsyncCombobox + quick create in sheet), `ConditionalVisibility` (evaluates show_if live).
- `ConditionBuilder` — groups, rows, operators by type, relative date values, field-to-field compare, JSON view toggle, validation, compact summary text ("Stage is Ready AND Balance > 0").
- `RRuleBuilder` — frequency, interval, weekdays, monthly mode, times list, end mode, exceptions, holiday policy, tz; human summary; next-20 preview list.
- `KeywordSetEditor` — chips per language, conflict detection with other keyword sets.
- `MappingEditor` (imports/integrations) — source columns/JSON paths ↔ target fields, transforms per row, sample preview, auto-match.
- `PermissionMatrix` — grouped capabilities × roles, select-all per group, search, diff highlight before save.
- `JsonEditor` (lazy, CodeMirror 6) — for advanced configs with schema validation.

## 5. Messaging (`messaging/`)
- `RecipientPicker` — tabs: People, Contacts, Groups, Segments/List views, Paste numbers, Upload file; shows running total, dedupe count, excluded preview.
- `SmsEditor` — TipTap with variable chips, emoji warning, GSM-fix suggestion inline, `SegmentMeter` (encoding pill, parts, chars left in current part, cost), language variant tabs.
- `VariablePicker` — tree by entity with search, type icons, sample values, inserts chip; clinical fields hidden unless allowed.
- `PhonePreview` — realistic phone frame, sender ID header, bubble(s) split by segment, sample-record switcher.
- `EmailDesigner` (lazy) — block palette, canvas, block inspector, layout picker, preview modes (desktop/mobile/dark), lint panel, test send.
- `EmailPreviewFrame` — sandboxed iframe render.
- `ChannelModeSelect` — SMS / Email / Both / Fallback with explanations.
- `SchedulePicker` — Now / Later / Recurring (embeds RRuleBuilder), quiet-hours warning.
- `AudienceReview` — breakdown cards (will send, skipped by reason with drill-down lists), cost & credit check, confirm button.
- `ConversationList`, `ConversationThread` (bubbles in/out with status ticks, timestamps, failed-retry), `ReplyBox` (templates, variables, channel), `PersonSidePanel`.
- `MessageStatusTimeline` — queued → routed → submitted → delivered/failed with provider info.
- `TemplateCard`, `TemplateLibrary` (grid/list, filters, performance mini-stats).

## 6. Workflow designer (`workflow/`, lazy-loaded bundle)
`WorkflowCanvas` (React Flow, custom node & edge types, minimap, controls, background grid), `NodePalette`, `NodeCard` (icon, colour by group, title, summary line from config, error/warn badges, live stats chip), `EdgeWithInsert` (+ button, branch label), `NodeInspector` (schema-driven), `TriggerPanel`, `ValidationPanel`, `TestRunConsole`, `RunPathOverlay`, `VersionDiffView`, `StickyNote`, `FrameGroup`, `OutlineView` (a11y list), `WorkflowToolbar`. Performance: memoised nodes, only re-render changed nodes, 300+ nodes smooth at 60 fps.

## 7. Feedback & system
`PageLoader` (top progress bar on Inertia navigation), `OfflineBanner`, `SessionExpiryModal`, `ImpersonationBanner`, `FeatureGate` (renders children only if feature + permission), `Can` (permission check), `Term` (terminology text), `PollingProvider`/`RealtimeProvider` (same hook API `useLive(channel, event)` — Reverb on vps, polling on shared).

## 8. Hooks (`hooks/`)
`useTerm, useSetting, useFeature, useCan, useTenant, useBranch, useLive, useDebounce, useHotkeys, useInfiniteInertia, useOptimistic (wrap Inertia router), useFilters (URL sync), useSelection, useClipboard, useMediaQuery, useLocalDraft (autosave drafts)`.

## 9. Design QA checklist (per screen, in the milestone review file)
Loading skeleton ✓ · empty ✓ · error ✓ · long text truncation + tooltip ✓ · 360px mobile ✓ · dark ✓ · keyboard-only ✓ · screen-reader labels ✓ · permission-denied view ✓ · large data (1k rows) smooth ✓ · Lighthouse ≥ 90 perf/a11y on key pages ✓.
