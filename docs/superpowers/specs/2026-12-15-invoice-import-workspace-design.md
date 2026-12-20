# Invoice import workspace redesign

## Intent

Make the invoice import page easy to scan when uploading a workbook or reviewing a previous import. A user should quickly see the import outcome, inspect imported invoices and row errors, and understand the next available action.

## Goals

- Present upload, import history, and the selected import as one coherent workspace.
- Show one primary QuickBooks action for the selected import, with wording that reflects whether it can be started or retried.
- Put the selected import's outcome and records ahead of secondary progress diagnostics.
- Keep parsing errors and QuickBooks errors visible and understandable.
- Preserve live updates, pagination, access rules, and current server behavior.

## Non-goals

- Change spreadsheet parsing, queue jobs, QuickBooks API behavior, or stored data.
- Add new filters, search, exports, or server endpoints.

## Anti-goals

- Duplicate actions or success messages in multiple sections.
- A tall empty history panel beside a crowded detail panel.
- A completed historical import that looks like an active job.
- Hiding actionable errors behind a generic success state.

## Constraints

The page is a Vue/Inertia component using the existing Laravel import and QuickBooks endpoints. Import summaries include parse and sync counts, status, durations, and timestamps. Records and row errors are fetched separately with pagination. The user can manage imports only when `canManageImports` is true. Existing working-tree changes in `compose.yaml` and `vite.config.ts` are unrelated.

## Approaches

1. **Compact history table:** Show all imports as rows and open details below. Easier to compare many imports, but the invoice records become less prominent and navigation is heavier.
2. **Focused workspace (chosen):** Keep a narrow, concise recent-history list and devote the main panel to the selected import. This fits the current selection and detail data flow, and makes review of one import fast.

## Proposed experience

```text
Invoice imports                                  QuickBooks: Connected
Upload workbook  [Choose .xlsx file]  [Import]  [Import + sync]

Recent imports       Selected: invoice_regenerated.xlsx  Completed
[filename  status]   24 rows parsed · 0 row errors · 23 of 23 invoices synced
[filename  status]   [Sync remaining invoices / Retry sync when applicable]
                     [Records] [Errors (0)]
                     Invoice records table with clear row-level sync status
                     Secondary details: parsing and sync timing, live connection
```

The selected import leads with its filename, date, overall outcome, and a compact breakdown of parsed rows, errors, and QuickBooks results. Historical completed imports show their final state; running imports show a single relevant progress indicator and live status. Records are the default detail view, with row errors available as a separate tab and count. A failed or partial sync exposes its error near the action. The history list displays filename, time, parse status, and sync status without repeating percentages when complete. On small screens, the sections stack.

The upload area offers two clearly named actions only when applicable: import the file, or import and sync after parsing when QuickBooks is connected. The selected-import area offers one contextual sync action, and a retry action for failed parsing. Disconnect remains in the connection control. Empty, loading, and failure states are written in plain language.

## Builder decisions

Use the existing Vue component, UI primitives, endpoints, and live update mechanism. Keep the server response format. Make the display and interaction changes in the page component, with focused tests for state-dependent actions and data presentation where useful. Treat QuickBooks sync counts as invoice counts, which can differ from spreadsheet row counts.
