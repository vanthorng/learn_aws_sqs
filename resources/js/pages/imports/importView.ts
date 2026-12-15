export type ImportViewSource = {
    status: 'pending' | 'processing' | 'completed' | 'failed';
    totalRows: number;
    processedRows: number;
    successCount: number;
    failedCount: number;
    qboSyncStatus?:
        | 'not_synced'
        | 'syncing'
        | 'synced'
        | 'partially_synced'
        | 'failed';
    qboSyncedCount?: number;
    qboFailedCount?: number;
    qboTotalInvoices?: number;
};

export function getImportView(
    importItem: ImportViewSource,
    connected: boolean,
    canManage: boolean,
) {
    const parsing =
        importItem.status === 'pending' || importItem.status === 'processing';
    const syncing = importItem.qboSyncStatus === 'syncing';
    const syncFailures = importItem.qboFailedCount ?? 0;
    const syncTotal = importItem.qboTotalInvoices || importItem.successCount;
    const synced = importItem.qboSyncedCount ?? 0;
    const syncProblem =
        importItem.qboSyncStatus === 'failed' ||
        importItem.qboSyncStatus === 'partially_synced';

    let outcome = 'Completed';
    if (
        importItem.status === 'failed' ||
        syncProblem ||
        importItem.failedCount > 0
    )
        outcome = 'Needs attention';
    else if (importItem.status === 'pending') outcome = 'Queued';
    else if (importItem.status === 'processing') outcome = 'Processing';
    else if (syncing) outcome = 'Syncing';

    let syncSummary = 'Not synced to QuickBooks';
    if (syncing || importItem.qboSyncStatus === 'synced' || syncProblem) {
        syncSummary = `${synced} of ${syncTotal} invoices synced`;
        if (syncFailures > 0) syncSummary += ` · ${syncFailures} failed`;
    }

    let syncAction: string | null = null;
    if (
        canManage &&
        connected &&
        importItem.status === 'completed' &&
        !syncing
    ) {
        syncAction = syncProblem
            ? 'Retry QuickBooks sync'
            : importItem.qboSyncStatus === 'synced'
              ? 'Sync remaining invoices'
              : 'Sync to QuickBooks';
    }

    return {
        outcome,
        parseSummary: `${importItem.successCount} of ${importItem.totalRows} rows parsed`,
        syncSummary,
        syncAction,
        showParseProgress: parsing,
        showSyncProgress: syncing,
    };
}

export function validPage(currentPage: number, lastPage: number): number {
    return Math.max(1, Math.min(currentPage, lastPage));
}
