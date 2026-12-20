import assert from 'node:assert/strict';
import test from 'node:test';
import {
    getImportView,
    validPage,
} from '../../resources/js/pages/imports/importView.ts';

const base = {
    status: 'completed',
    totalRows: 24,
    processedRows: 24,
    successCount: 24,
    failedCount: 0,
    qboSyncStatus: 'synced',
    qboSyncedCount: 23,
    qboFailedCount: 0,
    qboTotalInvoices: 23,
};

void test('completed import distinguishes spreadsheet rows from QuickBooks invoices', () => {
    const view = getImportView(base, true, true);
    assert.equal(view.outcome, 'Completed');
    assert.equal(view.parseSummary, '24 of 24 rows parsed');
    assert.equal(view.syncSummary, '23 of 23 invoices synced');
    assert.equal(view.syncAction, 'Sync remaining invoices');
    assert.equal(view.showParseProgress, false);
    assert.equal(view.showSyncProgress, false);
});

void test('partial sync offers retry and preserves failure visibility', () => {
    const view = getImportView(
        {
            ...base,
            qboSyncStatus: 'partially_synced',
            qboSyncedCount: 18,
            qboFailedCount: 5,
        },
        true,
        true,
    );
    assert.equal(view.outcome, 'Needs attention');
    assert.equal(view.syncSummary, '18 of 23 invoices synced · 5 failed');
    assert.equal(view.syncAction, 'Retry QuickBooks sync');
});

void test('read-only users have no mutation action', () => {
    const view = getImportView(base, true, false);
    assert.equal(view.syncAction, null);
});

void test('running spreadsheet import shows only parse progress', () => {
    const view = getImportView(
        {
            ...base,
            status: 'processing',
            processedRows: 8,
            qboSyncStatus: 'not_synced',
        },
        true,
        true,
    );
    assert.equal(view.outcome, 'Processing');
    assert.equal(view.showParseProgress, true);
    assert.equal(view.showSyncProgress, false);
    assert.equal(view.syncAction, null);
});

void test('a stale pagination page returns to the last available page', () => {
    assert.equal(validPage(3, 1), 1);
    assert.equal(validPage(2, 3), 2);
});
