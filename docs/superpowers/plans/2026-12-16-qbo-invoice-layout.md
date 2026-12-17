# QBO Invoice Layout Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the QBO invoice page easier to browse, export from, and manage without changing its backend behavior.

**Architecture:** Reorganize the existing `resources/js/pages/quickbooks/Data.vue` template around a search-first flow. Keep the existing Vue state, fetch calls, Inertia operations, dialogs, and 100-row pagination. Use current UI components and responsive Tailwind classes.

**Tech Stack:** Vue 3, TypeScript, Inertia, Tailwind, Reka UI, Lucide.

**Spec:** `docs/superpowers/specs/2026-12-16-qbo-invoice-layout-design.md`

## Global Constraints

- Preserve existing QuickBooks fetch and operation endpoints, confirmation dialogs, and selection semantics.
- Keep the 100-row page size.
- Keep keyboard access, clear labels, loading and empty states, and responsive behavior.

## Review Focus

- No selected invoices: Void and Delete actions are absent.
- Selected invoices: the action bar states the count and exposes both confirmed actions.
- Filter or page change: existing selection clearing behavior remains intact.
- Export with filters: the current filter values reach the existing export action.
- Narrow viewport: filters stack in reading order and the invoice table remains usable by horizontal scrolling.

---

### Task 1: Search and results hierarchy

**Files:**

- Modify: `resources/js/pages/quickbooks/Data.vue`

**Interfaces:**

- Consumes: existing `searchInvoices`, `exportInvoices`, filter refs, `browseMeta`, and `loadingInvoices`.
- Produces: the same controls in a search-first layout; no new public interface.

- [x] **Step 1: Reorganize the page header and filter card.** Use a compact title and connected-company context. Place date range, customer, invoice number, and status in reading order; put Search and Reset together and Export XLSX separately. Add `resetFilters(): void` to restore the initial date range and all statuses, clear text fields, then call `searchInvoices(1)`.
- [x] **Step 2: Move the result count and refresh affordance to the top of the invoice browser.** Use `browseMeta.total`; retain the current refresh request and loading indication.
- [x] **Step 3: Keep the existing table, empty/error/loading states, pagination, and 100-row size.** Ensure table can scroll horizontally at narrow widths.
- [x] **Step 4: Verify.** Run `npm run types:check` and `npm run check`; both pass. Inspect desktop and narrow layouts in the browser.

### Task 2: Contextual management and operation visibility

**Files:**

- Modify: `resources/js/pages/quickbooks/Data.vue`

**Interfaces:**

- Consumes: existing `selectedIds`, `voidDialogOpen`, `deleteDialogOpen`, `operations`, and `hasActiveOperations`.
- Produces: contextual selection bar and compact active operation status; no new public interface.

- [x] **Step 1: Move Void and Delete into a toolbar above the table shown only when `selectedIds.length > 0`.** Show the selection count, keep Delete visually distinct, and retain both existing confirmation dialogs.
- [x] **Step 2: Surface queued or processing operations near the results.** Keep the complete Recent activity list and download links below the table.
- [x] **Step 3: Verify the five Review Focus conditions manually in the browser.** Check keyboard navigation and narrow viewport behavior.
- [x] **Step 4: Run final checks.** `npm run types:check`, `npm run check`, and `git diff --check` all pass.

## Verification

Chromium checks with fixture data covered desktop and 390 px layouts, 100-row
pagination, selection clearing on page changes and searches, filtered export
payloads, filter reset, and active operations alongside completed download links.

Both confirmation dialogs require fresh input on each opening. Cancel and Escape
return keyboard focus to the action that opened the dialog. Browser checks used
local fixtures for requests and operations.
