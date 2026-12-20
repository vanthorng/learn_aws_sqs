# QBO invoice page layout

## Intent

Make browsing, exporting, and managing invoices from the connected QuickBooks company easier to scan and use. The current page puts filters, export, and destructive actions at similar visual weight, and its 100-row table pushes operation progress far below the working area.

## Goals and boundaries

- Keep the existing single-page QBO data workflow and existing backend actions.
- Give search and browsing a clear primary path; keep export close to the current filters.
- Show Void and Delete only after invoice selection, with the existing confirmation dialogs.
- Make queued or running operation status visible without scrolling through the invoice table.
- Preserve keyboard access, clear labels, loading and empty states, and responsive behavior.
- This is a layout and interaction update. It does not change what QuickBooks data is fetched or how Void and Delete work.

## Approaches

1. **Single-page search-first layout (chosen).** Put filters in a calm toolbar, show a contextual selection toolbar above the invoice table, and surface recent operation status near the results. Keeps the current workflow in one place and reduces visual competition.
2. **Browse and Operations tabs.** Gives operations more space but adds a click to monitor an export or deletion.
3. **Keep the existing card stack and adjust spacing only.** Lowest effort, but does not solve the competing actions or hidden operation status.

## Proposed screen

```text
QBO invoices                              Back to imports
Connected QuickBooks company · Live data

Date range     Customer     Invoice number     Status
Search   Reset                              Export XLSX

176 matching invoices                      Last refreshed …
3 selected: Void selected · Delete selected   (shown only with selection)
Invoice table
Previous                 Page 1 of N                 Next

Recent activity: export, void, and delete progress
```

At desktop widths, filters may share two rows with actions aligned separately. At narrow widths, controls stack in reading order and the table may scroll horizontally. Search is the primary action. Export uses the current filter values and remains available without selecting rows. Selection actions appear above the table only when at least one eligible invoice is selected. Delete remains visually distinct from Void. Active operations appear in a compact status area near the results; completed operations and download links remain in Recent activity. Keep invoice selection scoped to the visible page, as it is today, and clear selection when results change.

## Builder calls

Reuse the Vue, Inertia, and existing UI components. Retain the current fetch and operation endpoints. Choose exact spacing, responsive breakpoints, and status wording while implementing. Do not change the default result size without separate agreement, since that affects browsing behavior rather than layout alone.
