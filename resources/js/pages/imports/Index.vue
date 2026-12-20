<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    AlertCircle,
    CheckCircle2,
    CloudUpload,
    Download,
    FileSpreadsheet,
    Loader2,
    RefreshCw,
    Trash2,
    Unlink,
    Upload,
} from '@lucide/vue';
import { echo } from '@/echo';
import { getImportView, validPage } from './importView';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardHeader from '@/components/ui/card/CardHeader.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import Input from '@/components/ui/input/Input.vue';

type QuickBooksConnection = {
    connected: boolean;
    companyName: string | null;
    realmId: string;
    environment: string;
};

type ImportSummary = {
    id: string;
    filename: string;
    status: 'pending' | 'processing' | 'completed' | 'failed';
    totalRows: number;
    processedRows: number;
    successCount: number;
    failedCount: number;
    percentage: number;
    attemptCount: number;
    errorSummary: string | null;
    createdAt: string;
    completedAt: string | null;
    qboSyncStatus?:
        | 'not_synced'
        | 'syncing'
        | 'synced'
        | 'partially_synced'
        | 'failed';
    qboSyncedCount?: number;
    qboFailedCount?: number;
    qboTotalInvoices?: number;
    qboCurrentMessage?: string | null;
    qboLastSyncedAt?: string | null;
    qboSyncError?: string | null;
    parseDuration?: string | null;
    qboSyncDuration?: string | null;
    totalDuration?: string | null;
};

type ImportError = {
    rowNumber: number;
    errors: Record<string, string>;
    payload: Record<string, string | null>;
};
type InvoiceRecord = {
    rowNumber: number;
    docNumber: string;
    customer: string;
    txnDate: string;
    lineItem: string;
    lineAmount: string | null;
    qboInvoiceId?: string | null;
    qboSyncedAt?: string | null;
    qboSyncError?: string | null;
};
type ImportProgressEvent = Omit<
    ImportSummary,
    'id' | 'filename' | 'attemptCount' | 'createdAt' | 'completedAt'
> & { importId: string };

const props = defineProps<{
    imports: ImportSummary[];
    canManageImports: boolean;
    quickbooksConnection?: QuickBooksConnection | null;
}>();

const page = usePage<{
    currentTeam: { slug: string } | null;
    errors?: Record<string, string>;
}>();
const imports = ref<ImportSummary[]>([...props.imports]);
const selectedId = ref<string | null>(imports.value[0]?.id ?? null);
const selected = computed(
    () => imports.value.find((item) => item.id === selectedId.value) ?? null,
);
const selectedView = computed(() =>
    selected.value
        ? getImportView(
              selected.value,
              Boolean(props.quickbooksConnection?.connected),
              props.canManageImports,
          )
        : null,
);
const activeDetailView = ref<'records' | 'errors'>('records');
const detailLoading = ref(false);
const detailError = ref(false);
let detailRequest = 0;
const errors = ref<ImportError[]>([]);
const errorsMeta = ref<{ current_page: number; last_page: number } | null>(
    null,
);
const records = ref<InvoiceRecord[]>([]);
const recordsMeta = ref<{ current_page: number; last_page: number } | null>(
    null,
);
const file = ref<File | null>(null);
const fileInputKey = ref(0);
const uploading = ref(false);
const syncingQbo = ref(false);
const connectionAvailable = ref(Boolean(echo));
const subscriptionReady = ref(false);
let poller: ReturnType<typeof setInterval> | null = null;
let subscribedId: string | null = null;
const liveDurationSeconds = ref(0);
let timerInterval: ReturnType<typeof setInterval> | null = null;

function startLiveTimer(): void {
    if (timerInterval) return;
    liveDurationSeconds.value = 0;
    timerInterval = setInterval(() => {
        liveDurationSeconds.value++;
    }, 1000);
}

function stopLiveTimer(): void {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
}

const formattedLiveDuration = computed(() => {
    const s = liveDurationSeconds.value;
    return s >= 60
        ? `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s`
        : `${s}s`;
});

const baseUrl = computed(() => `/${page.props.currentTeam?.slug}/imports`);
const qboUrl = computed(() => `/${page.props.currentTeam?.slug}/quickbooks`);
const isActive = computed(
    () =>
        selected.value?.status === 'pending' ||
        selected.value?.status === 'processing' ||
        selected.value?.qboSyncStatus === 'syncing',
);
const canRetry = computed(
    () =>
        props.canManageImports &&
        (selected.value?.status === 'failed' ||
            (selected.value?.status === 'completed' &&
                selected.value.failedCount > 0)),
);
const canDelete = computed(
    () =>
        props.canManageImports &&
        (selected.value?.status === 'completed' ||
            selected.value?.status === 'failed') &&
        selected.value?.qboSyncStatus !== 'syncing',
);
const qboPercentage = computed(() => {
    if (selected.value?.qboSyncStatus === 'synced') return 100;
    const total =
        Number(selected.value?.qboTotalInvoices) ||
        Number(selected.value?.successCount) ||
        Number(selected.value?.totalRows) ||
        0;
    if (total <= 0) return 0;
    const synced = Number(selected.value?.qboSyncedCount) || 0;
    return Math.min(100, Math.max(0, Math.round((synced / total) * 100)));
});

watch(
    () => props.imports,
    (nextImports) => {
        const newestImport = nextImports[0];
        const hasNewImport =
            newestImport !== undefined &&
            !imports.value.some((item) => item.id === newestImport.id);
        imports.value = [...nextImports];

        if (
            hasNewImport ||
            !selectedId.value ||
            !imports.value.some((item) => item.id === selectedId.value)
        ) {
            selectedId.value = newestImport?.id ?? null;
        }
    },
);

function formatStatus(status: string): string {
    return status.charAt(0).toUpperCase() + status.slice(1);
}
function formatQboStatus(status?: string): string {
    if (!status || status === 'not_synced') return 'Not Synced';
    if (status === 'syncing') return 'Syncing…';
    if (status === 'synced') return 'Synced';
    if (status === 'partially_synced') return 'Partially Synced';
    if (status === 'failed') return 'Sync Failed';
    return status;
}

function mergeImport(next: Partial<ImportSummary> & { id: string }): void {
    const index = imports.value.findIndex((item) => item.id === next.id);
    if (index === -1) return;
    imports.value[index] = {
        ...imports.value[index],
        ...next,
    } as ImportSummary;
    imports.value = [...imports.value];
}

function applyProgress(event: ImportProgressEvent): void {
    mergeImport({ ...event, id: event.importId });
}

async function loadImport(
    id = selectedId.value,
    errorPage = errorsMeta.value?.current_page ?? 1,
    recordPage = recordsMeta.value?.current_page ?? 1,
): Promise<void> {
    if (!id || id !== selectedId.value) return;
    const request = ++detailRequest;
    detailLoading.value = true;
    detailError.value = false;
    try {
        const response = await fetch(
            `${baseUrl.value}/${id}?errors_page=${errorPage}&records_page=${recordPage}`,
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        );
        if (!response.ok) throw new Error('Unable to load import details');
        const data = await response.json();
        if (request !== detailRequest || id !== selectedId.value) return;
        const validErrorPage = validPage(
            data.errors.current_page,
            data.errors.last_page,
        );
        const validRecordPage = validPage(
            data.records.current_page,
            data.records.last_page,
        );
        if (validErrorPage !== errorPage || validRecordPage !== recordPage) {
            void loadImport(id, validErrorPage, validRecordPage);
            return;
        }
        mergeImport(data.import);
        errors.value = data.errors.data;
        errorsMeta.value = data.errors;
        records.value = data.records.data;
        recordsMeta.value = data.records;
    } catch {
        if (request === detailRequest && id === selectedId.value)
            detailError.value = true;
    } finally {
        if (request === detailRequest) detailLoading.value = false;
    }
}

function subscribe(): void {
    if (!selectedId.value || !echo) return;
    if (subscribedId) echo.leave(`import.${subscribedId}`);
    subscribedId = selectedId.value;
    subscriptionReady.value = false;
    echo.private(`import.${selectedId.value}`)
        .subscribed(() => {
            subscriptionReady.value = true;
            connectionAvailable.value = true;
            void loadImport();
        })
        .listen('.import.started', (event: ImportProgressEvent) =>
            applyProgress(event),
        )
        .listen('.import.progress', (event: ImportProgressEvent) =>
            applyProgress(event),
        )
        .listen('.import.completed', (event: ImportProgressEvent) => {
            applyProgress(event);
            void loadImport(event.importId);
        })
        .listen('.import.failed', (event: ImportProgressEvent) => {
            applyProgress(event);
            void loadImport(event.importId);
        })
        .listen('.import.qbo_sync_started', (event: ImportProgressEvent) => {
            applyProgress(event);
            void loadImport(event.importId);
        })
        .listen('.import.qbo_sync_progress', (event: ImportProgressEvent) => {
            applyProgress(event);
            void loadImport(event.importId);
        })
        .listen('.import.qbo_sync_completed', (event: ImportProgressEvent) => {
            applyProgress(event);
            void loadImport(event.importId);
        })
        .listen('.import.qbo_sync_failed', (event: ImportProgressEvent) => {
            applyProgress(event);
            void loadImport(event.importId);
        })
        .error(() => {
            connectionAvailable.value = false;
            startPolling();
        });
}

function startPolling(): void {
    if (poller || !isActive.value) return;
    poller = setInterval(() => {
        if (!detailLoading.value) void loadImport();
    }, 1500);
}
function stopPolling(): void {
    if (poller) clearInterval(poller);
    poller = null;
}

function upload(autoSyncQbo = false): void {
    if (!file.value) return;
    uploading.value = true;
    router.post(
        baseUrl.value,
        { file: file.value, auto_sync_qbo: autoSyncQbo },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                file.value = null;
                fileInputKey.value++;
            },
            onFinish: () => {
                uploading.value = false;
            },
        },
    );
}

function retry(): void {
    if (!selected.value) return;
    router.post(
        `${baseUrl.value}/${selected.value.id}/retry`,
        {},
        { preserveScroll: true },
    );
}

function deleteImport(): void {
    if (!selected.value || !canDelete.value) return;
    if (
        !confirm(
            `Delete ${selected.value.filename} and its import records? This cannot be undone.`,
        )
    )
        return;
    router.delete(`${baseUrl.value}/${selected.value.id}`, {
        preserveScroll: true,
    });
}

function connectQuickBooks(): void {
    window.location.href = `${qboUrl.value}/connect`;
}

function disconnectQuickBooks(): void {
    if (confirm('Are you sure you want to disconnect QuickBooks Online?')) {
        router.delete(`${qboUrl.value}/disconnect`, { preserveScroll: true });
    }
}

function syncToQuickBooks(): void {
    if (!selected.value) return;
    syncingQbo.value = true;
    router.post(
        `${baseUrl.value}/${selected.value.id}/sync-qbo`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                syncingQbo.value = false;
            },
        },
    );
}

watch(selectedId, (id) => {
    detailRequest++;
    stopPolling();
    subscriptionReady.value = false;
    activeDetailView.value = 'records';
    detailError.value = false;
    errors.value = [];
    errorsMeta.value = null;
    records.value = [];
    recordsMeta.value = null;
    if (id) {
        void loadImport(id);
        subscribe();
        startPolling();
    }
});
watch(
    isActive,
    (active) => {
        if (active) {
            startPolling();
            startLiveTimer();
        } else {
            stopPolling();
            stopLiveTimer();
        }
    },
    { immediate: true },
);

onMounted(() => {
    if (echo) {
        const connection = (
            echo.connector as {
                pusher?: {
                    connection?: {
                        bind: (name: string, callback: () => void) => void;
                    };
                };
            }
        ).pusher?.connection;
        connection?.bind('connected', () => {
            connectionAvailable.value = true;
            void loadImport();
        });
        connection?.bind('unavailable', () => {
            connectionAvailable.value = false;
            startPolling();
        });
    }
    if (selectedId.value) {
        void loadImport();
        subscribe();
        if (isActive.value) {
            startPolling();
            startLiveTimer();
        }
    }
});
onBeforeUnmount(() => {
    stopPolling();
    stopLiveTimer();
    if (subscribedId && echo) echo.leave(`import.${subscribedId}`);
});
</script>

<template>
    <Head title="Invoice imports" />
    <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 md:p-8">
        <header
            class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="flex items-start gap-3">
                <FileSpreadsheet class="mt-1 size-6 shrink-0" />
                <div>
                    <h1 class="text-2xl font-semibold">Invoice imports</h1>
                    <p class="text-muted-foreground text-sm">
                        Upload a workbook and review its invoices and QuickBooks
                        status.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span
                    v-if="quickbooksConnection?.connected"
                    class="inline-flex items-center gap-2 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-300"
                >
                    <CheckCircle2 class="size-4" /> QuickBooks connected<span
                        v-if="quickbooksConnection.companyName"
                    >
                        · {{ quickbooksConnection.companyName }}</span
                    >
                </span>
                <Button
                    v-if="quickbooksConnection?.connected && canManageImports"
                    variant="ghost"
                    size="sm"
                    @click="disconnectQuickBooks"
                >
                    <Unlink class="mr-1.5 size-4" /> Disconnect
                </Button>
                <Button
                    v-else-if="
                        !quickbooksConnection?.connected && canManageImports
                    "
                    variant="outline"
                    size="sm"
                    @click="connectQuickBooks"
                >
                    Connect QuickBooks
                </Button>
            </div>
        </header>

        <Card v-if="canManageImports">
            <CardContent class="space-y-2 py-5">
                <label for="invoice-workbook" class="block text-sm font-medium"
                    >New import</label
                >
                <div class="flex flex-col gap-2 md:flex-row md:items-center">
                    <Input
                        id="invoice-workbook"
                        :key="fileInputKey"
                        class="w-full md:max-w-xl"
                        type="file"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        @change="
                            file =
                                ($event.target as HTMLInputElement)
                                    .files?.[0] ?? null
                        "
                    />
                    <div class="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            :disabled="!file || uploading"
                            @click="upload(false)"
                        >
                            <Upload class="mr-1.5 size-4" />
                            {{ uploading ? 'Uploading…' : 'Import workbook' }}
                        </Button>
                        <Button
                            v-if="quickbooksConnection?.connected"
                            :disabled="!file || uploading"
                            @click="upload(true)"
                        >
                            <CloudUpload class="mr-1.5 size-4" /> Import and
                            sync
                        </Button>
                    </div>
                </div>
                <p class="text-muted-foreground text-xs">
                    Choose a QuickBooks Excel workbook (.xlsx).
                    <a
                        href="/samples/invoice-import-template.xlsx"
                        download="invoice-import-template.xlsx"
                        class="text-primary ml-1 inline-flex items-center gap-1 font-medium underline-offset-4 hover:underline"
                    >
                        <Download class="size-3" /> Download sample file
                    </a>
                </p>
                <p
                    v-if="page.props.errors?.file"
                    class="text-destructive text-xs"
                    role="alert"
                >
                    {{ page.props.errors.file }}
                </p>
            </CardContent>
        </Card>

        <div class="grid min-w-0 gap-5 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <Card class="h-fit min-w-0">
                <CardHeader class="pb-3"
                    ><CardTitle class="text-base"
                        >Recent imports</CardTitle
                    ></CardHeader
                >
                <CardContent class="max-h-[36rem] space-y-1 overflow-y-auto">
                    <p
                        v-if="imports.length === 0"
                        class="text-muted-foreground pb-3 text-sm"
                    >
                        No imports yet. Upload a workbook to get started.
                    </p>
                    <button
                        v-for="item in imports"
                        :key="item.id"
                        type="button"
                        class="w-full rounded-md border px-3 py-2.5 text-left transition-colors"
                        :class="
                            selectedId === item.id
                                ? 'border-primary bg-muted'
                                : 'hover:bg-muted/50 border-transparent'
                        "
                        :aria-current="
                            selectedId === item.id ? 'true' : undefined
                        "
                        @click="selectedId = item.id"
                    >
                        <span
                            class="block truncate text-sm font-medium"
                            :title="item.filename"
                            >{{ item.filename }}</span
                        >
                        <span
                            class="text-muted-foreground mt-1 block text-xs"
                            >{{
                                new Date(item.createdAt).toLocaleString()
                            }}</span
                        >
                        <span class="mt-1 flex flex-wrap gap-x-2 text-xs">
                            <span
                                >{{ formatStatus(item.status)
                                }}<template v-if="item.status === 'processing'">
                                    {{ item.percentage }}%</template
                                ></span
                            >
                            <span
                                v-if="
                                    item.qboSyncStatus &&
                                    item.qboSyncStatus !== 'not_synced'
                                "
                                :class="
                                    item.qboSyncStatus === 'failed' ||
                                    item.qboSyncStatus === 'partially_synced'
                                        ? 'text-destructive'
                                        : 'text-emerald-700 dark:text-emerald-300'
                                "
                                >QBO
                                {{ formatQboStatus(item.qboSyncStatus) }}</span
                            >
                        </span>
                    </button>
                </CardContent>
            </Card>

            <Card v-if="selected && selectedView" class="min-w-0">
                <CardHeader class="space-y-4">
                    <div
                        class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div class="min-w-0">
                            <CardTitle class="text-lg break-all">{{
                                selected.filename
                            }}</CardTitle>
                            <p class="text-muted-foreground mt-1 text-xs">
                                Uploaded
                                {{
                                    new Date(
                                        selected.createdAt,
                                    ).toLocaleString()
                                }}
                            </p>
                        </div>
                        <span
                            class="w-fit rounded-full px-2.5 py-1 text-xs font-medium"
                            :class="
                                selectedView.outcome === 'Needs attention'
                                    ? 'bg-destructive/10 text-destructive'
                                    : selectedView.outcome === 'Completed'
                                      ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                      : 'bg-muted text-foreground'
                            "
                            >{{ selectedView.outcome }}</span
                        >
                    </div>
                    <div
                        class="grid gap-3 border-y py-4 text-sm sm:grid-cols-3"
                    >
                        <div>
                            <span class="text-muted-foreground block text-xs"
                                >Spreadsheet</span
                            ><strong class="font-medium">{{
                                selectedView.parseSummary
                            }}</strong>
                        </div>
                        <div>
                            <span class="text-muted-foreground block text-xs"
                                >Row errors</span
                            ><strong
                                class="font-medium"
                                :class="
                                    selected.failedCount
                                        ? 'text-destructive'
                                        : ''
                                "
                                >{{ selected.failedCount }}</strong
                            >
                        </div>
                        <div>
                            <span class="text-muted-foreground block text-xs"
                                >QuickBooks</span
                            ><strong
                                class="font-medium"
                                :class="
                                    selected.qboSyncStatus === 'failed' ||
                                    selected.qboSyncStatus ===
                                        'partially_synced'
                                        ? 'text-destructive'
                                        : ''
                                "
                                >{{ selectedView.syncSummary }}</strong
                            >
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-if="selectedView.syncAction"
                            size="sm"
                            :variant="
                                selected.qboSyncStatus === 'synced'
                                    ? 'outline'
                                    : 'default'
                            "
                            :disabled="syncingQbo"
                            @click="syncToQuickBooks"
                        >
                            <CloudUpload class="mr-1.5 size-4" />
                            {{
                                syncingQbo
                                    ? 'Starting sync…'
                                    : selectedView.syncAction
                            }}
                        </Button>
                        <Button
                            v-if="canRetry"
                            size="sm"
                            variant="outline"
                            @click="retry"
                            ><RefreshCw class="mr-1.5 size-4" /> Retry
                            import</Button
                        >
                        <Button
                            v-if="canDelete"
                            size="sm"
                            variant="destructive"
                            @click="deleteImport"
                            ><Trash2 class="mr-1.5 size-4" /> Delete
                            import</Button
                        >
                        <span
                            v-if="
                                !quickbooksConnection?.connected &&
                                selected.status === 'completed'
                            "
                            class="text-muted-foreground text-xs"
                            >Connect QuickBooks to sync this import.</span
                        >
                    </div>
                </CardHeader>

                <CardContent class="space-y-5">
                    <div
                        v-if="
                            selectedView.showParseProgress ||
                            selectedView.showSyncProgress
                        "
                        class="bg-muted/30 space-y-3 rounded-md border p-4"
                        role="status"
                        aria-live="polite"
                    >
                        <div v-if="selectedView.showParseProgress">
                            <div
                                class="mb-1 flex justify-between gap-3 text-sm"
                            >
                                <span>Parsing workbook</span
                                ><span>{{ selected.percentage }}%</span>
                            </div>
                            <div
                                class="bg-muted h-2 overflow-hidden rounded-full"
                            >
                                <div
                                    class="bg-primary h-full transition-all"
                                    :style="{
                                        width: `${selected.percentage}%`,
                                    }"
                                />
                            </div>
                        </div>
                        <div v-if="selectedView.showSyncProgress">
                            <div
                                class="mb-1 flex justify-between gap-3 text-sm"
                            >
                                <span>Syncing invoices to QuickBooks</span
                                ><span
                                    >{{ selected.qboSyncedCount ?? 0 }} /
                                    {{
                                        selected.qboTotalInvoices ||
                                        selected.successCount
                                    }}
                                    · {{ qboPercentage }}%</span
                                >
                            </div>
                            <div
                                class="bg-muted h-2 overflow-hidden rounded-full"
                            >
                                <div
                                    class="h-full bg-emerald-600 transition-all"
                                    :style="{ width: `${qboPercentage}%` }"
                                />
                            </div>
                        </div>
                        <p
                            v-if="
                                selected.qboCurrentMessage &&
                                selectedView.showSyncProgress
                            "
                            class="text-muted-foreground text-xs"
                        >
                            {{ selected.qboCurrentMessage }}
                        </p>
                        <p
                            class="text-muted-foreground flex items-center gap-1 text-xs"
                        >
                            <Loader2 class="size-3 animate-spin" />
                            {{
                                subscriptionReady
                                    ? 'Live updates'
                                    : connectionAvailable
                                      ? 'Connecting…'
                                      : 'Refreshing automatically'
                            }}
                            · {{ formattedLiveDuration }}
                        </p>
                    </div>

                    <div
                        v-if="selected.errorSummary || selected.qboSyncError"
                        class="border-destructive/30 bg-destructive/5 text-destructive space-y-1 rounded-md border p-3 text-sm"
                        role="alert"
                    >
                        <p v-if="selected.errorSummary">
                            {{ selected.errorSummary }}
                        </p>
                        <p v-if="selected.qboSyncError">
                            QuickBooks: {{ selected.qboSyncError }}
                        </p>
                    </div>
                    <div
                        v-if="detailError"
                        class="border-destructive/30 bg-destructive/5 text-destructive flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm"
                        role="alert"
                    >
                        <span
                            >Could not load this import's records. Try
                            again.</span
                        >
                        <Button
                            variant="outline"
                            size="sm"
                            @click="loadImport()"
                            >Reload</Button
                        >
                    </div>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-b"
                    >
                        <div
                            class="flex gap-1"
                            role="tablist"
                            aria-label="Import details"
                        >
                            <button
                                type="button"
                                role="tab"
                                class="border-b-2 px-3 py-2 text-sm"
                                :class="
                                    activeDetailView === 'records'
                                        ? 'border-primary font-medium'
                                        : 'text-muted-foreground border-transparent'
                                "
                                :aria-selected="activeDetailView === 'records'"
                                @click="activeDetailView = 'records'"
                            >
                                Records
                            </button>
                            <button
                                type="button"
                                role="tab"
                                class="border-b-2 px-3 py-2 text-sm"
                                :class="
                                    activeDetailView === 'errors'
                                        ? 'border-primary font-medium'
                                        : 'text-muted-foreground border-transparent'
                                "
                                :aria-selected="activeDetailView === 'errors'"
                                @click="activeDetailView = 'errors'"
                            >
                                Row errors ({{ selected.failedCount }})
                            </button>
                        </div>
                        <span
                            v-if="activeDetailView === 'records' && recordsMeta"
                            class="text-muted-foreground pb-2 text-xs"
                            >Page {{ recordsMeta.current_page }} of
                            {{ recordsMeta.last_page }}</span
                        >
                    </div>

                    <div
                        v-if="activeDetailView === 'records'"
                        role="tabpanel"
                        class="space-y-3"
                    >
                        <p
                            v-if="detailLoading && records.length === 0"
                            class="text-muted-foreground py-8 text-center text-sm"
                        >
                            Loading records…
                        </p>
                        <p
                            v-else-if="records.length === 0"
                            class="text-muted-foreground py-8 text-center text-sm"
                        >
                            {{
                                selected.status === 'pending' ||
                                selected.status === 'processing'
                                    ? 'Records will appear when parsing finishes.'
                                    : 'No imported records in this workbook.'
                            }}
                        </p>
                        <div v-else class="overflow-x-auto rounded-md border">
                            <table
                                class="w-full min-w-[47rem] text-left text-sm"
                            >
                                <thead class="bg-muted text-muted-foreground">
                                    <tr>
                                        <th class="p-3">Row</th>
                                        <th class="p-3">Document</th>
                                        <th class="p-3">Customer</th>
                                        <th class="p-3">Date</th>
                                        <th class="p-3">Line item</th>
                                        <th class="p-3 text-right">Amount</th>
                                        <th class="p-3">QuickBooks</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="record in records"
                                        :key="record.rowNumber"
                                        class="border-t"
                                    >
                                        <td class="p-3">
                                            {{ record.rowNumber }}
                                        </td>
                                        <td class="p-3 font-medium">
                                            {{ record.docNumber }}
                                        </td>
                                        <td class="p-3">
                                            {{ record.customer }}
                                        </td>
                                        <td class="p-3 whitespace-nowrap">
                                            {{ record.txnDate }}
                                        </td>
                                        <td class="p-3">
                                            {{ record.lineItem }}
                                        </td>
                                        <td class="p-3 text-right font-mono">
                                            {{ record.lineAmount ?? '—' }}
                                        </td>
                                        <td class="p-3">
                                            <span
                                                v-if="record.qboInvoiceId"
                                                class="text-emerald-700 dark:text-emerald-300"
                                                >Synced #{{
                                                    record.qboInvoiceId
                                                }}</span
                                            ><span
                                                v-else-if="record.qboSyncError"
                                                class="text-destructive"
                                                :title="record.qboSyncError"
                                                >Failed</span
                                            ><span
                                                v-else
                                                class="text-muted-foreground"
                                                >Not synced</span
                                            >
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div
                            v-if="recordsMeta && recordsMeta.last_page > 1"
                            class="flex gap-2"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="
                                    detailLoading ||
                                    recordsMeta.current_page <= 1
                                "
                                @click="
                                    loadImport(
                                        selected.id,
                                        errorsMeta?.current_page ?? 1,
                                        recordsMeta!.current_page - 1,
                                    )
                                "
                                >Previous</Button
                            ><Button
                                variant="outline"
                                size="sm"
                                :disabled="
                                    detailLoading ||
                                    recordsMeta.current_page >=
                                        recordsMeta.last_page
                                "
                                @click="
                                    loadImport(
                                        selected.id,
                                        errorsMeta?.current_page ?? 1,
                                        recordsMeta!.current_page + 1,
                                    )
                                "
                                >Next</Button
                            >
                        </div>
                    </div>

                    <div v-else role="tabpanel" class="space-y-3">
                        <p
                            v-if="detailLoading && errors.length === 0"
                            class="text-muted-foreground py-8 text-center text-sm"
                        >
                            Loading row errors…
                        </p>
                        <p
                            v-else-if="errors.length === 0"
                            class="text-muted-foreground py-8 text-center text-sm"
                        >
                            No row errors for this import.
                        </p>
                        <div
                            v-for="error in errors"
                            :key="error.rowNumber"
                            class="rounded-md border p-3 text-sm"
                        >
                            <strong>Row {{ error.rowNumber }}</strong>
                            <ul class="text-destructive mt-1 list-disc pl-5">
                                <li
                                    v-for="(message, field) in error.errors"
                                    :key="field"
                                >
                                    {{ field }}: {{ message }}
                                </li>
                            </ul>
                        </div>
                        <div
                            v-if="errorsMeta && errorsMeta.last_page > 1"
                            class="flex gap-2"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="
                                    detailLoading ||
                                    errorsMeta.current_page <= 1
                                "
                                @click="
                                    loadImport(
                                        selected.id,
                                        errorsMeta!.current_page - 1,
                                        recordsMeta?.current_page ?? 1,
                                    )
                                "
                                >Previous</Button
                            ><Button
                                variant="outline"
                                size="sm"
                                :disabled="
                                    detailLoading ||
                                    errorsMeta.current_page >=
                                        errorsMeta.last_page
                                "
                                @click="
                                    loadImport(
                                        selected.id,
                                        errorsMeta!.current_page + 1,
                                        recordsMeta?.current_page ?? 1,
                                    )
                                "
                                >Next</Button
                            >
                        </div>
                    </div>

                    <p
                        v-if="
                            selected.parseDuration ||
                            selected.qboSyncDuration ||
                            selected.totalDuration
                        "
                        class="text-muted-foreground border-t pt-3 text-xs"
                    >
                        Duration:
                        <span v-if="selected.parseDuration"
                            >parse {{ selected.parseDuration }}</span
                        ><span v-if="selected.qboSyncDuration">
                            · QuickBooks {{ selected.qboSyncDuration }}</span
                        ><span v-if="selected.totalDuration">
                            · total {{ selected.totalDuration }}</span
                        >
                    </p>
                </CardContent>
            </Card>
            <Card v-else class="min-w-0"
                ><CardContent
                    class="text-muted-foreground py-16 text-center text-sm"
                    >Select an import to review its records.</CardContent
                ></Card
            >
        </div>
    </div>
</template>
