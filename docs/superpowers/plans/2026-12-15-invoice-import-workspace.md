# Invoice Import Workspace Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make upload, previous imports, records, errors, and QuickBooks status clear in one invoice import workspace.

**Architecture:** Keep the existing Vue/Inertia page and Laravel endpoints. Derive compact display states from current import summaries, then reorganize the template around one primary action and a records/errors view. Preserve live subscription and polling behavior.

**Tech Stack:** Vue 3, TypeScript, Inertia, Tailwind, Laravel.

**Spec:** `docs/superpowers/specs/2026-12-15-invoice-import-workspace-design.md`

## Global Constraints

- Keep the current server response format, endpoints, access rules, and queue behavior.
- Do not edit unrelated `compose.yaml` or `vite.config.ts` changes.
- QuickBooks sync counts are invoice counts and may differ from spreadsheet row counts.

## Review Focus

- A completed import with synced invoices shows final status, with no active progress or duplicate action.
- A partially synced or failed import shows the error and a contextual retry action.
- A user without import management permission can view history and records but sees no upload or mutation action.
- Switching imports during an in-flight fetch never displays the previous import's records.
- Empty, loading, and paginated records/errors remain understandable.

---

### Task 1: Make selected-import state reliable

**Files:**

- Modify: `resources/js/pages/imports/Index.vue`

**Interfaces:**

- Consumes: `ImportSummary`, `InvoiceRecord`, `ImportError`, existing `loadImport` endpoint response.
- Produces: `activeDetailView`, selected import presentation values, and `loadImport` guarded against stale responses.

- [ ] Add a selected-import presentation model for outcome, status, counts, sync action wording, and the current detail view (`records` or `errors`).
- [ ] Guard `loadImport` so a response is applied only when it still belongs to the selected import and latest request. Preserve the current page of the other detail view during pagination.
- [ ] Reset view state when selecting a different import; keep live updates and polling.
- [ ] Run `npm run types:check`; expect exit 0.

### Task 2: Rebuild the workspace layout

**Files:**

- Modify: `resources/js/pages/imports/Index.vue`

**Interfaces:**

- Consumes: Task 1 selected-import state and existing upload/retry/sync actions.
- Produces: upload header, concise history, selected summary, one sync action, records/errors views.

- [ ] Replace duplicate QuickBooks actions and repeated progress blocks with one contextual action and one status section.
- [ ] Put records/errors directly after the selected summary; preserve separate pagination and row-level sync status.
- [ ] Add clear empty and loading states; retain responsive stacking and permission gates.
- [ ] Run `npm run types:check` and `npm run build`; expect exit 0.
- [ ] Review the page in a browser at desktop and narrow widths, if the local app is available.
