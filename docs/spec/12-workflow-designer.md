# 12 — Workflow Designer UI

A specialised, modern visual designer (React Flow). Target feel: Linear/Figma-level polish.

## 1. Layout
- **Left — Node palette**: search, grouped (Triggers, Wait, Logic, Messaging, Data, Integrations, Advanced); drag or click-to-insert; each item has icon, colour per group, one-line description; disabled items show why (feature off / no inbound route).
- **Centre — Canvas**: vertical top-to-bottom flow by default; **auto-layout** (elkjs) button; snap grid; minimap; zoom controls; fit view; multi-select (shift-drag), copy/paste (cross-workflow via clipboard JSON), duplicate, delete, undo/redo (zustand history), **"+" buttons on edges** to insert a node inline, branch labels on edges (YES / NO / timeout / 30%), sticky notes, frames (group & colour), comments with @mentions.
- **Right — Inspector**: node config form rendered from node JSON schema using DynamicForm primitives: template picker with **live phone/email preview** using a chosen sample record, variable picker, condition builder, duration inputs ("2 days before at 9:00"), RRULE builder, keyword-set editor, field pickers filtered by type, test buttons (render, send test).
- **Top bar**: workflow name (inline edit), category, status chip, version selector, **Validate** (issues panel with click-to-focus node), **Test run**, **Publish** (change note + migrate runs option), more menu (duplicate, export JSON, import JSON, archive, view history).
- **Bottom drawer — Issues / Test console / Runs**: tabs.

## 2. Condition builder
Visual: groups (ALL/ANY), rows `[field picker] [operator by type] [value input or another field or relative date]`; supports subject/context/run vars/event payload/computed helpers (has future appointment, in segment, has tag, consent). Toggle "JSON" view for power users. Two-way conversion with JSON-logic (Vitest round-trip tests).

## 3. Trigger setup panel
Pick trigger type → event catalogue search (with payload preview) → filters (entity, field, from/to values) → condition → re-entry policy → "Preview: matches N subjects in last 30 days / currently eligible N" (for date/segment triggers, show next 7 days of upcoming fires grouped by day).

## 4. Live analytics overlay (published versions)
Toggle shows on each node: entered / waiting now / succeeded / failed, edge thickness by volume, branch percentages; date range picker; click node → list of runs at that node.

## 5. Runs explorer
Table of runs (status, subject, started, current node, next wake time) with filters; run detail = canvas with path highlighted + step timeline (inputs/outputs/messages with delivery status) + actions: cancel, retry failed step, skip wait (wake now), move to node (admin, audited), view subject.

## 6. Test run (simulator)
Pick subject (search) or "sample data" + context record; choose trigger payload; controls: step, run to next wait, **fast-forward** clock (+1h/+1d/to next wake), inject event (e.g. simulate reply "YES", simulate DLR failed, simulate stage change); shows rendered messages in phone/email mockups; toggle "send real messages to my phone/email" (role-gated).

## 7. Library
Gallery of templates (from installed pack + platform library), categories, "Install" creates draft copy; tenant's workflows in folders with search, status filters, last-run stats sparkline, bulk pause/resume.

## 8. Versions & diff
History list; select two versions → visual diff (added green, removed red, changed amber with field-level config diff).

## 9. Accessibility & keyboard
`N` node palette search, `Del` delete, `⌘Z/⇧⌘Z`, `⌘D` duplicate, `⌘S` save draft, `⌘↵` validate, arrow keys move selection, `F` fit view. Screen-reader outline view (list of nodes & connections) for non-visual editing.

## 10. Autosave & collaboration
Autosave drafts every few seconds (debounced) with "saved" indicator; optimistic locking — if another user edits the same draft, show banner and offer merge/overwrite; presence avatars via Reverb in vps mode.

## 11. Acceptance
- Playwright: build "booking → wait until −1d → send SMS → wait for reply YES → update field" from scratch, validate, publish, fire via test appointment, see message in Dev Outbox.
